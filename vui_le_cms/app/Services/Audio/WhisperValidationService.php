<?php

namespace App\Services\Audio;

use App\Services\Audio\Whisper\LocalWhisperClient;
use App\Services\Audio\DTOs\WhisperResult;
use App\Models\Audio;
use App\Support\WhisperPaths;

class WhisperValidationService
{
    private const ALIGNMENT_CACHE_VERSION = 12;

    protected static array $requestCache = [];

    public function __construct(
        protected LocalWhisperClient $whisperClient,
        protected \App\Services\Audio\AudioAlignmentService $alignmentService
    ) {}

    public function validate(Audio $audio, string $scriptText, bool $refreshTranscription = false): array
    {
        if ($refreshTranscription) {
            $this->clearTranscriptionCache($audio);
        }

        if (! $this->shouldRunTranscriptionSynchronously()) {
            $this->ensureTranscriptionQueued($audio);

            return $this->previewFromCache($audio, $scriptText);
        }

        $cacheKey = $this->validationCacheKey($audio, $scriptText);
        if (isset(self::$requestCache[$cacheKey])) {
            return self::$requestCache[$cacheKey];
        }

        WhisperPaths::extendExecutionTime();

        [$filePath, $tempDownloaded] = $this->resolveAudioFile($audio);
        if (is_array($filePath)) {
            return $filePath;
        }

        try {
            $result = $this->transcribeWithCache($audio, $filePath);
            $validation = $this->buildValidationResult($scriptText, $result);
            self::$requestCache[$cacheKey] = $validation;

            return $validation;
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'message' => 'Whisper Engine failed: ' . $e->getMessage(),
            ];
        } finally {
            if ($tempDownloaded && file_exists($tempDownloaded)) {
                @unlink($tempDownloaded);
            }
        }
    }

    public function ensureTranscriptionQueued(Audio $audio, ?string $snapshotId = null): bool
    {
        if (\Illuminate\Support\Facades\Cache::has($this->transcriptionCacheKey($audio))) {
            return false;
        }

        $active = \App\Models\WhisperJob::query()
            ->where('audio_id', $audio->id)
            ->whereIn('status', ['pending', 'processing'])
            ->exists();

        if ($active) {
            return false;
        }

        $job = \App\Models\WhisperJob::create([
            'audio_id' => $audio->id,
            'audio_snapshot_id' => $snapshotId,
            'user_id' => auth()->id() ?? $audio->user_id,
            'job_id' => (string) \Illuminate\Support\Str::uuid(),
            'status' => 'pending',
            'model_used' => \App\Support\WhisperPaths::modelLabel(),
            'started_at' => now(),
        ]);

        \App\Jobs\ProcessWhisperTranscription::dispatch($audio->id, $snapshotId, $job->id);

        return true;
    }

    public function runTranscriptionForQueue(Audio $audio): void
    {
        WhisperPaths::extendExecutionTime();

        [$filePath, $tempDownloaded] = $this->resolveAudioFile($audio);
        if (is_array($filePath)) {
            throw new \RuntimeException($filePath['message'] ?? 'Audio file not found');
        }

        try {
            $result = $this->whisperClient->transcribe($filePath);
            \Illuminate\Support\Facades\Cache::put(
                $this->transcriptionCacheKey($audio),
                $result,
                86400 * 30
            );
        } finally {
            if ($tempDownloaded && file_exists($tempDownloaded)) {
                @unlink($tempDownloaded);
            }
        }

        $this->invalidateRequestCache((string) $audio->id);
    }

    protected function shouldRunTranscriptionSynchronously(): bool
    {
        return app()->runningInConsole() && ! app()->runningUnitTests();
    }

    public function previewFromCache(
        Audio $audio,
        string $scriptText,
        ?string $snapshotId = null,
        bool $forceQueue = false,
    ): array {
        $cacheKey = $this->validationCacheKey($audio, $scriptText);
        if (isset(self::$requestCache[$cacheKey])) {
            return self::$requestCache[$cacheKey];
        }

        $persisted = \Illuminate\Support\Facades\Cache::get($this->alignmentPreviewCacheKey($cacheKey));
        if (is_array($persisted)) {
            self::$requestCache[$cacheKey] = $persisted;

            return $persisted;
        }

        if (trim($scriptText) === '') {
            return [
                'status' => 'empty',
                'message' => 'Chưa có lời thoại. Hãy nhập chữ bên trái.',
            ];
        }

        $transcriptionKey = $this->transcriptionCacheKey($audio);
        $result = \Illuminate\Support\Facades\Cache::get($transcriptionKey);

        if (!$result instanceof WhisperResult) {
            if ($this->hasActiveTranscriptionJob($audio, $snapshotId)) {
                return [
                    'status' => 'pending',
                    'message' => 'Đang xử lý file audio (có thể mất vài phút với file dài).',
                ];
            }

            $latestJob = \App\Models\WhisperJob::query()
                ->where('audio_id', $audio->id)
                ->latest('started_at')
                ->first();

            if (!$forceQueue && $latestJob?->status === 'failed') {
                return [
                    'status' => 'error',
                    'message' => $latestJob->error_message ?? 'Không thể xử lý file audio.',
                ];
            }

            $this->ensureTranscriptionQueued($audio, $snapshotId);

            return [
                'status' => 'pending',
                'message' => 'Đang xử lý file audio (có thể mất vài phút với file dài).',
            ];
        }

        $validation = $this->buildValidationResult($scriptText, $result);
        self::$requestCache[$cacheKey] = $validation;
        $this->rememberAlignmentPreview($cacheKey, $validation);

        return $validation;
    }

    protected function alignmentPreviewCacheKey(string $validationCacheKey): string
    {
        return 'whisper_align_preview_' . $validationCacheKey;
    }

    protected function rememberAlignmentPreview(string $validationCacheKey, array $validation): void
    {
        if (($validation['status'] ?? '') !== 'success') {
            return;
        }

        \Illuminate\Support\Facades\Cache::put(
            $this->alignmentPreviewCacheKey($validationCacheKey),
            $validation,
            300
        );
    }

    protected function resolveAudioFile(Audio $audio): array
    {
        $audioUrl = $audio->audio_url;
        $tempDownloaded = null;

        if (\Illuminate\Support\Str::startsWith($audioUrl, ['http://', 'https://'])) {
            $tempDir = storage_path('app/temp');
            if (!file_exists($tempDir)) {
                mkdir($tempDir, 0755, true);
            }
            $extension = pathinfo(parse_url($audioUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'mp3';
            $tempPath = $tempDir . '/' . uniqid('whisper_remote_validation_') . '.' . $extension;

            $contents = @file_get_contents($audioUrl);
            if ($contents === false) {
                return [[
                    'status' => 'error',
                    'message' => 'Không thể tải tập tin audio từ URL: ' . $audioUrl,
                ], null];
            }

            file_put_contents($tempPath, $contents);

            return [$tempPath, $tempPath];
        }

        $filePath = storage_path('app/public/' . str_replace('storage/', '', ltrim($audioUrl, '/')));
        if (!file_exists($filePath)) {
            return [[
                'status' => 'error',
                'message' => 'Audio file not found for processing: ' . $filePath,
            ], null];
        }

        return [$filePath, $tempDownloaded];
    }

    protected function transcribeWithCache(Audio $audio, string $filePath): WhisperResult
    {
        $cacheKey = $this->transcriptionCacheKey($audio);

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 86400 * 30, function () use ($filePath, $audio) {
            $jobLog = \App\Models\WhisperJob::create([
                'audio_id' => $audio->id,
                'user_id' => auth()->id() ?? $audio->user_id,
                'job_id' => (string) \Illuminate\Support\Str::uuid(),
                'status' => 'validation',
                'model_used' => WhisperPaths::modelLabel(),
                'started_at' => now(),
            ]);

            try {
                $result = $this->whisperClient->transcribe($filePath);

                $jobLog->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);

                return $result;
            } catch (\Exception $ex) {
                $jobLog->update([
                    'status' => 'failed',
                    'error_message' => $ex->getMessage(),
                    'completed_at' => now(),
                ]);

                throw $ex;
            }
        });
    }

    protected function buildValidationResult(string $scriptText, WhisperResult $result): array
    {
        $scriptText = \App\Models\Audio::sanitizeUtf8($scriptText);
        $aiText = \App\Models\Audio::sanitizeUtf8($result->fullText);
        $scriptNorm = $this->normalize($scriptText);
        $aiNorm = $this->normalize($aiText);

        similar_text($scriptNorm, $aiNorm, $percent);

        $alignedTokens = \App\Models\Audio::sanitizeAlignedTokens(
            $this->alignmentService->align($scriptText, $result->rawOutput)
        );
        $alignmentStats = $this->summarizeAlignment($alignedTokens);
        $textSimilarity = round($percent, 2);
        $syncPercent = $alignmentStats['sync_percent'];
        $displayPercent = min($textSimilarity, $syncPercent);

        return [
            'status' => 'success',
            'match_percent' => $displayPercent,
            'text_similarity_percent' => $textSimilarity,
            'sync_percent' => $syncPercent,
            'alignment_stats' => $alignmentStats,
            'ai_text' => $aiText,
            'differences' => $this->calculateDiff($scriptNorm, $aiNorm),
            'confidence' => $this->getConfidenceLevel($displayPercent),
            'aligned_tokens' => $alignedTokens,
        ];
    }

    protected function summarizeAlignment(array $alignedTokens): array
    {
        $wordCount = 0;
        $contentMismatchCount = 0;
        $interpolatedTimingCount = 0;
        $whisperTimedCount = 0;
        $lowConfidenceCount = 0;

        foreach ($alignedTokens as $token) {
            $type = (string) ($token['t'] ?? '');
            $original = (string) ($token['o'] ?? '');

            if ($type === 'space' || $original === "\n" || $type === 'punctuation') {
                continue;
            }

            $wordCount++;

            if (($token['content_match'] ?? '') === 'mismatch') {
                $contentMismatchCount++;
            }

            if (($token['timing_source'] ?? '') === 'interpolated') {
                $interpolatedTimingCount++;
            } elseif (($token['timing_source'] ?? '') === 'whisper') {
                $whisperTimedCount++;
            }

            $p = $token['p'] ?? null;
            $core = trim((string) ($token['core'] ?? $original));
            if (AlignmentConfidenceHelper::shouldFlagLowConfidence($core, $p !== null ? (float) $p : null)) {
                $lowConfidenceCount++;
            }
        }

        $syncPercent = $wordCount > 0
            ? round(($whisperTimedCount / $wordCount) * 100, 2)
            : 0.0;

        return [
            'word_count' => $wordCount,
            'mismatch_count' => $contentMismatchCount + $interpolatedTimingCount,
            'content_mismatch_count' => $contentMismatchCount,
            'interpolated_timing_count' => $interpolatedTimingCount,
            'low_confidence_count' => $lowConfidenceCount,
            'sync_percent' => $syncPercent,
        ];
    }

    public function clearTranscriptionCache(Audio $audio): void
    {
        \Illuminate\Support\Facades\Cache::forget($this->transcriptionCacheKey($audio));
        $this->invalidateRequestCache((string) $audio->id);
    }

    public function invalidateRequestCache(?string $audioId = null): void
    {
        if ($audioId === null) {
            self::$requestCache = [];

            return;
        }

        foreach (array_keys(self::$requestCache) as $key) {
            if (str_starts_with($key, $audioId . '_')) {
                unset(self::$requestCache[$key]);
            }
        }
    }

    public function invalidatePreviewCache(Audio $audio, string $scriptText): void
    {
        $cacheKey = $this->validationCacheKey($audio, $scriptText);
        \Illuminate\Support\Facades\Cache::forget($this->alignmentPreviewCacheKey($cacheKey));
        unset(self::$requestCache[$cacheKey]);
    }

    public function hasTranscriptionCache(Audio $audio): bool
    {
        return \Illuminate\Support\Facades\Cache::get($this->transcriptionCacheKey($audio)) instanceof WhisperResult;
    }

    public function hasActiveTranscriptionJob(Audio $audio, ?string $snapshotId = null): bool
    {
        return \App\Models\WhisperJob::query()
            ->where('audio_id', $audio->id)
            ->whereIn('status', ['pending', 'processing'])
            ->exists();
    }

    protected function transcriptionCacheKey(Audio $audio): string
    {
        return 'whisper_trans_v2_' . $audio->id . '_' . md5((string) $audio->audio_url);
    }

    protected function validationCacheKey(Audio $audio, string $scriptText): string
    {
        return $audio->id . '_' . md5($scriptText) . '_align_v' . self::ALIGNMENT_CACHE_VERSION;
    }

    protected function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', '', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    protected function calculateDiff(string $original, string $ai): array
    {
        $origWords = explode(' ', $original);
        $aiWords = explode(' ', $ai);

        $missing = array_diff($origWords, $aiWords);
        $extra = array_diff($aiWords, $origWords);

        return [
            'missing' => array_values(array_unique(array_slice($missing, 0, 5))),
            'extra' => array_values(array_unique(array_slice($extra, 0, 5))),
        ];
    }

    protected function getConfidenceLevel(float $percent): string
    {
        if ($percent >= 90) {
            return 'high';
        }
        if ($percent >= 75) {
            return 'medium';
        }

        return 'low';
    }
}
