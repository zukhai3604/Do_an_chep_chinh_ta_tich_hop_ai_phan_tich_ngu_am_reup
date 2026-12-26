<?php

namespace App\Services\Audio;

use App\Services\Audio\Whisper\LocalWhisperClient;
use App\Models\Audio;
use App\Models\AudioSnapshot;
use App\Models\WhisperJob;
use Exception;
use Illuminate\Support\Str;

class WhisperPipeline
{
    public function __construct(
        protected LocalWhisperClient $whisperClient,
        protected AudioLineService $audioLineService
    ) {}

    public function run(string $audioId, string $snapshotId): void
    {
        $audio = Audio::findOrFail($audioId);
        $snapshot = AudioSnapshot::findOrFail($snapshotId);

        WhisperJob::where('audio_snapshot_id', $snapshotId)
            ->where('status', 'processing')
            ->where('started_at', '<', now()->subMinutes(20))
            ->update([
                'status' => 'failed',
                'error_message' => 'Job timed out (stale processing lock cleared).',
                'completed_at' => now(),
            ]);

        $existingJob = WhisperJob::where('audio_snapshot_id', $snapshotId)
            ->where('status', 'processing')
            ->first();

        if ($existingJob) {
            throw new Exception("A transcription job is already running for this snapshot.");
        }

        $jobLog = WhisperJob::create([
            'audio_id' => $audio->id,
            'audio_snapshot_id' => $snapshot->id,
            'user_id' => auth()->id() ?? $audio->user_id,
            'job_id' => (string) Str::uuid(),
            'status' => 'processing',
            'model_used' => config('services.whisper.model', 'base'),
            'started_at' => now(),
        ]);

        $tempDownloaded = null;
        try {
            $audioUrl = $audio->audio_url;

            if (Str::startsWith($audioUrl, ['http://', 'https://'])) {
                $tempDir = storage_path('app/temp');
                if (!file_exists($tempDir)) {
                    mkdir($tempDir, 0755, true);
                }
                $extension = pathinfo(parse_url($audioUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'mp3';
                $tempPath = $tempDir . '/' . uniqid('whisper_remote_') . '.' . $extension;

                $contents = file_get_contents($audioUrl);
                if ($contents === false) {
                    throw new Exception("Không thể tải tập tin audio từ URL: " . $audioUrl);
                }
                file_put_contents($tempPath, $contents);
                $filePath = $tempPath;
                $tempDownloaded = $tempPath;
            } else {
                $filePath = storage_path('app/public/' . str_replace('storage/', '', ltrim($audioUrl, '/')));
            }

            $result = $this->whisperClient->transcribe($filePath);

            $lines = $this->audioLineService->refineKaraokeLines($result->lines);
            $this->audioLineService->syncForSnapshot($snapshotId, $lines);

            $validationCacheKey = 'whisper_trans_v2_' . $audio->id . '_' . md5((string) $audio->audio_url);
            \Illuminate\Support\Facades\Cache::put($validationCacheKey, $result, 86400 * 30);

            $jobLog->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

        } catch (Exception $e) {
            $jobLog->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            throw $e;
        } finally {
            if ($tempDownloaded && file_exists($tempDownloaded)) {
                @unlink($tempDownloaded);
            }
        }
    }
}
