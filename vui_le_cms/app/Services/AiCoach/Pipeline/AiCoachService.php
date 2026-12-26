<?php

namespace App\Services\AiCoach\Pipeline;

use App\Services\AiCoach\Analysis\AiCoachErrorAnalyzer;
use App\Services\AiCoach\Analysis\AiCoachPatternDetector;
use App\Services\AiCoach\Pipeline\AiCoachBlankStatsContext;
use App\Services\AiCoach\Pipeline\AiCoachLearnerContext;
use App\Services\AiCoach\Pipeline\AiCoachLearningValue;
use App\Services\AiCoach\Pipeline\AiCoachLessonInsights;
use App\Services\AiCoach\Llm\AiCoachPromptBuilder;
use App\Services\AiCoach\Llm\AiCoachResponseNormalizer;

use App\Models\AttemptAiFeedback;

use App\Models\ClozeAttempt;

use App\Support\Cloze\ClozeLevel;
use App\Jobs\GenerateAiCoachFeedback;

use App\Services\AiCoach\Support\AiCoachAttemptTokenNormalizer;

use App\Services\AiCoach\Enrichment\AiCoachFeedbackEnricher;

use App\Services\AiCoach\Validation\AiCoachLegacyContentDetector;

use App\Services\AiCoach\Validation\AiCoachNarrativeValidator;

use App\Services\AiCoach\Llm\AiCoachPromptService;

use App\Services\Cloze\ClozeAnswerResolver;

use App\Services\OllamaService;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AiCoachService
{
    
    public const SYSTEM_MODELS = [
        'system_fast',              
        'system_fallback_rule',     
        'system_perfect_rule',      
    ];

    public static function logicVersion(): int
    {
        return (int) config('ai_coach.logic_version', 70);
    }

    public function __construct(
        private readonly OllamaService $ollamaService,                         
        private readonly AiCoachErrorAnalyzer $errorAnalyzer,       
        private readonly AiCoachPromptBuilder $promptBuilder,       
        private readonly AiCoachResponseNormalizer $normalizer,             
        private readonly AiCoachLearningValue $learningValueService,
        private readonly AiCoachBlankStatsContext $blankStatsContext,
        private readonly AiCoachLearnerContext $learnerContextService,
        private readonly AiCoachLessonInsights $lessonInsights,     
        private readonly AiCoachFeedbackEnricher $feedbackEnricher,           
        private readonly AiCoachNarrativeValidator $narrativeValidator,      
        private readonly AiCoachAttemptTokenNormalizer $tokenNormalizer,     
        private readonly AiCoachLegacyContentDetector $legacyDetector,         
    ) {}

    public function getActiveModel(): string
    {
        $override = app(AiCoachPromptService::class)->activeModel(); 

        if ($override !== null) {
            return $override; 
        }

        return (string) config('ollama.model', 'qwen2.5:7b'); 
    }

    public function isSystemModel(string $model): bool
    {
        return in_array($model, self::SYSTEM_MODELS, true); 
    }

    public function isAiEnhancedModel(string $model): bool
    {
        return ! $this->isSystemModel($model);
    }

    public function resolveForApi(ClozeAttempt $attempt, bool $forceRefresh = false): array
    {
        $activeModel = $this->getActiveModel(); 

        if ($forceRefresh) {
            $this->invalidateAttemptCache($attempt->id); 
        }

        if ($aiEntry = $this->getAiCacheEntry($attempt->id)) {
            return $this->wrapCachedFeedbackResponse($aiEntry); 
        }

        if ($this->shouldGenerateSynchronously()) {
            if ($this->isSyncGenerationInProgress($attempt->id)) {
                return $this->buildPendingApiResponse($activeModel);
            }

            return $this->resolveWithSyncGeneration($attempt, $activeModel);
        }

        self::dispatchEnhancementJob($attempt);

        if ($aiEntry = $this->getAiCacheEntry($attempt->id)) {
            return $this->wrapCachedFeedbackResponse($aiEntry);
        }

        return $this->buildPendingApiResponse($activeModel);
    }

    public function invalidateAttemptCache(string $attemptId): void
    {
        AttemptAiFeedback::query()->where('attempt_id', $attemptId)->delete();
    }

    private function resolveWithSyncGeneration(ClozeAttempt $attempt, string $activeModel): array
    {
        $lockKey = $this->syncGenerationLockKey($attempt->id);
        $ownsLock = Cache::add($lockKey, now()->timestamp, 600);

        if (! $ownsLock) {
            return $this->buildPendingApiResponse($activeModel);
        }

        try {
            @set_time_limit(300); 
            $this->generateFeedback($attempt); 
        } catch (\Throwable $e) {
            
            Log::warning('AI Coach sync generation failed: ' . $e->getMessage(), [
                'attempt_id' => $attempt->id,
            ]);
            self::dispatchEnhancementJob($attempt, allowInSyncMode: true);
        } finally {
            @set_time_limit(0); 
            Cache::forget($lockKey);
        }

        if ($aiEntry = $this->getAiCacheEntry($attempt->id)) {
            return $this->wrapCachedFeedbackResponse($aiEntry); 
        }

        self::dispatchEnhancementJob($attempt, allowInSyncMode: true);

        return $this->buildPendingApiResponse($activeModel);
    }

    private function syncGenerationLockKey(string $attemptId): string
    {
        return 'ai-coach-sync:' . $attemptId;
    }

    private function isSyncGenerationInProgress(string $attemptId): bool
    {
        return Cache::has($this->syncGenerationLockKey($attemptId));
    }

    private function shouldGenerateSynchronously(): bool
    {
        return (bool) config('ai_coach.sync', false);
    }

    private function getAiCacheEntry(string $attemptId): ?AttemptAiFeedback
    {
        $activeModel = $this->getActiveModel();

        $active = AttemptAiFeedback::query()
            ->where('attempt_id', $attemptId)
            ->where('model', $activeModel)
            ->first();

        if ($active !== null) {
            return $this->rejectIfStaleCache($active); 
        }

        $fallback = AttemptAiFeedback::query()
            ->where('attempt_id', $attemptId)
            ->whereNotIn('model', self::SYSTEM_MODELS)
            ->orderByDesc('updated_at')
            ->first();

        return $fallback !== null ? $this->rejectIfStaleCache($fallback) : null;
    }

    public function isCacheStale(?array $analysisJson): bool
    {
        if ($analysisJson === null || $analysisJson === []) {
            return true;
        }

        $version = (int) ($analysisJson['_coach_version'] ?? 0);

        if ($version < self::logicVersion()) {
            return true;
        }

        $promptVersion = (int) ($analysisJson['_prompt_version'] ?? 0);
        $currentPrompt = app(\App\Services\AiCoach\Llm\AiCoachPromptService::class)->activePromptVersionNumber();

        if ($promptVersion > 0 && $promptVersion < $currentPrompt) {
            return true;
        }

        return $this->isLegacyFeedbackContent($analysisJson);
    }

    public function isLegacyFeedbackContent(array $analysisJson): bool
    {
        return $this->legacyDetector->isLegacyFeedback($analysisJson);
    }

    private function rejectIfStaleCache(AttemptAiFeedback $entry): ?AttemptAiFeedback
    {
        if (! $this->isCacheStale($entry->analysis_json)) {
            return $entry; 
        }

        Log::info('AI Coach stale cache invalidated', [
            'attempt_id' => $entry->attempt_id,
            'cached_version' => $entry->analysis_json['_coach_version'] ?? 0,
            'cached_prompt_version' => $entry->analysis_json['_prompt_version'] ?? 0,
            'current_version' => self::logicVersion(),
            'current_prompt_version' => app(\App\Services\AiCoach\Llm\AiCoachPromptService::class)->activePromptVersionNumber(),
        ]);

        $this->invalidateAttemptCache($entry->attempt_id); 

        return null; 
    }

    public function purgeStaleCaches(): int
    {
        $purged = 0; 

        AttemptAiFeedback::query()
            ->orderBy('attempt_id')
            ->chunkById(200, function ($entries) use (&$purged): void {
                foreach ($entries as $entry) {
                    if ($this->isCacheStale($entry->analysis_json)) {
                        $entry->delete();
                        $purged++;
                    }
                }
            });

        return $purged;
    }

    
    private function wrapCachedFeedbackResponse(AttemptAiFeedback $entry): array
    {
        $version = (int) ($entry->analysis_json['_coach_version'] ?? 0);

        return [
            'feedback' => $this->stripInternalMeta($entry->analysis_json), 
            'meta' => [
                'source' => 'ai',                    
                'model' => $entry->model,            
                'is_enhanced' => true,               
                'enhancement_pending' => false,      
                'coach_version' => $version,         
                'logic_version' => self::logicVersion(), 
            ],
        ];
    }

    private function buildPendingApiResponse(string $activeModel): array
    {
        return [
            'feedback' => null, 
            'meta' => [
                'source' => 'pending',
                'model' => $activeModel,
                'is_enhanced' => false,
                'enhancement_pending' => true, 
            ],
        ];
    }

    public function generateFeedback(ClozeAttempt $attempt): array
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        try {
            return $this->runGenerateFeedback($attempt); 
        } finally {
            @set_time_limit(0);
        }
    }

    private function runGenerateFeedback(ClozeAttempt $attempt): array
    {
        $activeModel = $this->getActiveModel();

        $cached = AttemptAiFeedback::where('attempt_id', $attempt->id)
            ->where('model', $activeModel)
            ->first();
        if ($cached !== null && ! $this->isCacheStale($cached->analysis_json)) {
            return $cached->analysis_json; 
        }
        if ($cached !== null) {
            AttemptAiFeedback::query()
                ->where('attempt_id', $attempt->id)
                ->where('model', $activeModel)
                ->delete();
        }

        try {
            
            $context = $this->resolveAttemptContext($attempt);
            if ($context === null) {
                throw new \RuntimeException('Audio snapshot not found for this attempt.');
                
            }

            $errorStats = $context['errorStats'];   
            $topErrors = $context['topErrors'];     
            $accuracy = (float) $attempt->accuracy_score; 
            $level = ClozeLevel::normalize($attempt->level);       
            $isPerfect = (bool) $context['isPerfect']; 

            if (! app(AiCoachPromptService::class)->isAiEnabled()) {
                throw new \RuntimeException('AI Coach is disabled (AI_COACH_ENABLED=false).');
            }

            
            $ollamaData = $isPerfect
                ? $this->callOllamaForPerfect(
                    $errorStats,
                    $accuracy,
                    $level,
                    $context['blankStatistics'] ?? null,
                    $context['learnerContext'] ?? null,
                )
                : $this->callOllama(
                    $errorStats,
                    $topErrors,
                    $accuracy,
                    $level,
                    $context['blankStatistics'] ?? null,
                    $context['learnerContext'] ?? null,
                    $context,
                );

            $usable = $isPerfect
                ? $this->hasUsablePerfectAiOutput($ollamaData ?? [])
                : ($ollamaData !== null && $this->hasUsableKeyErrors($ollamaData, $topErrors));

            if ($usable && $ollamaData !== null) {
                
                $feedback = $this->normalizer->normalize($ollamaData, $context['topErrors'], $accuracy);

                $feedback = $this->narrativeValidator->validate($feedback, $context['topErrors']);

                $feedback = $this->appendLearningIfMissing($feedback, $context, $accuracy);

                if ($isPerfect) {
                    $feedback = array_merge($this->buildPerfectFeedback($context), $feedback);
                }

                $feedback = $this->applyPhoneticsEnrichment($feedback, $context, $accuracy);

                return $this->cacheFeedback($attempt->id, $feedback, $activeModel);
            }

            throw new \RuntimeException(
                'Ollama did not return usable AI Coach output for attempt ' . $attempt->id
            );
        } catch (\Throwable $e) {
            Log::error('AiCoachService failed: ' . $e->getMessage(), [
                'attempt_id' => $attempt->id,
                'exception' => $e,
            ]);

            throw $e; 
        }
    }

    private function resolveAttemptContext(ClozeAttempt $attempt): ?array
    {
        
        $attempt->loadMissing(['audioSnapshot', 'exercise.audioSnapshot']);
        $exercise = $attempt->exercise;

        $snapshot = $this->tokenNormalizer->resolveSnapshot(
            $attempt->audio_snapshot_id,
            $attempt->audioSnapshot,
            $exercise?->audioSnapshot,
        );
        if (!$snapshot) {
            return null; 
        }

        $normalizedTokens = $this->tokenNormalizer->normalizeFromExercise($exercise, $snapshot);
        $level = ClozeLevel::normalize($attempt->level);       
        $positionIndexes = $this->positionIndexes($exercise->blank_map ?? [], $level); 
        $resolvedAnswers = ClozeAnswerResolver::resolve($attempt->answers_json ?? [], $positionIndexes);
        $isPerfect = $this->isPerfectAttempt($resolvedAnswers, $normalizedTokens, $positionIndexes);

        $errorStats = $this->errorAnalyzer->analyzeErrors(
            $resolvedAnswers,
            $normalizedTokens,
            $positionIndexes
        );
        $topErrors = $this->errorAnalyzer->getTopErrorsForLLM(
            $errorStats['errors'],
            (int) config('ai_coach.report.max_errors_per_bucket', 10),
        );

        $blankStatistics = $this->blankStatsContext->buildForAttempt(
            $attempt,
            $positionIndexes,
            $normalizedTokens,
            $resolvedAnswers,
        );

        $learnerContext = $this->learnerContextService->buildForAttempt($attempt);

        return [
            'errorStats' => $errorStats,
            'topErrors' => $topErrors,
            'isPerfect' => $isPerfect,
            'normalizedTokens' => $normalizedTokens,
            'positionIndexes' => $positionIndexes,
            'blankStatistics' => $blankStatistics,
            'learnerContext' => $learnerContext,
        ];
    }

    public static function dispatchEnhancementJob(ClozeAttempt $attempt, bool $allowInSyncMode = false): void
    {
        if (! app(AiCoachPromptService::class)->isAiEnabled()) {
            return; 
        }

        if (! $allowInSyncMode && (bool) config('ai_coach.sync', false)) {
            return; 
        }

        $coach = app(self::class); 
        $activeModel = $coach->getActiveModel();
        $existing = AttemptAiFeedback::query()
            ->where('attempt_id', $attempt->id)
            ->where('model', $activeModel)
            ->first();

        if ($existing !== null && ! $coach->isCacheStale($existing->analysis_json)) {
            return; 
        }

        if ($existing !== null) {
            AttemptAiFeedback::query()->where('attempt_id', $attempt->id)->delete(); 
        }

        try {
            GenerateAiCoachFeedback::dispatch($attempt); 
            Log::info("AI Coach job dispatched for attempt {$attempt->id}");
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch AI Coach enhancement job: ' . $e->getMessage());
        }
    }

    private function callOllamaForPerfect(
        array $errorStats,
        float $accuracy,
        string $level,
        ?array $blankStatistics = null,
        ?array $learnerContext = null,
    ): ?array {
        if (! $this->ollamaService->healthCheck()) {
            Log::warning('AI Coach skipped Ollama perfect call: service unavailable');
            return null; 
        }

        $payload = $this->promptBuilder->buildLeanPayload($errorStats, $accuracy, $level);
        $payload .= "\n\nPERFECT ATTEMPT: User scored 100% on all blanks. No error groups.";
        $payload = $this->promptBuilder->appendCorrectWordsContext(
            $payload,
            $errorStats['correct_words'] ?? [],
        );

        if ($blankStatistics !== null) {
            $payload = $this->promptBuilder->appendBlankStatistics($payload, $blankStatistics);
        }

        if ($learnerContext !== null) {
            $payload = $this->promptBuilder->appendLearnerContext($payload, $learnerContext);
        }

        $schema = <<<'SCHEMA'
Return compact JSON only (no markdown):
{
  "overall_assessment": "string (2-3 câu tiếng Việt, khen cụ thể từ đúng trong bài)",
  "strengths": ["string"],
  "weaknesses": [],
  "listening_patterns": [],
  "practice_plan": ["string"],
  "learning_recommendation": "string",
  "recurring_mistakes_assessment": "string",
  "learning_victories_assessment": "string"
}
SCHEMA;

        $fullPrompt = $this->promptBuilder->buildCompactSystemPrompt() 
            . "\n\n"
            . $payload
            . "\n\n"
            . $schema;

        try {
            $promptService = app(AiCoachPromptService::class);
            $raw = $this->ollamaService->generate($fullPrompt, 'json', [
                'temperature' => 0.15,  
                'num_predict' => $promptService->activeNumPredict(), 
            ]);

            return $raw ? $this->decodeOllamaJson($raw) : null;
        } catch (\Throwable $e) {
            Log::warning('AI Coach Ollama perfect call failed: ' . $e->getMessage());
            return null;
        }
    }

    private function hasUsablePerfectAiOutput(array $data): bool
    {
        if (! $this->isVietnameseOutput($data)) {
            return false; 
        }

        return mb_strlen(trim((string) ($data['overall_assessment'] ?? ''))) >= 40;
    }

    private function callOllama(
        array $errorStats,
        array $topErrors,
        float $accuracy,
        string $level,
        ?array $blankStatistics = null,
        ?array $learnerContext = null,
        ?array $coachContext = null,
    ): ?array {
        if (empty($topErrors)) {
            return null; 
        }

        $tokens = $coachContext['normalizedTokens'] ?? [];
        $positionIndexes = $coachContext['positionIndexes'] ?? [];
        $errors = $errorStats['errors'] ?? [];

        $payload = $this->promptBuilder->buildLeanPayload($errorStats, $accuracy, $level);
        $payload = $this->promptBuilder->addErrorDetails($payload, $topErrors);
        $payload = $this->promptBuilder->appendPhoneticFactsContext($payload, $topErrors, $tokens); 
        $payload = $this->promptBuilder->appendLessonLexiconContext($payload, $tokens, $positionIndexes, $errors);
        $payload = $this->promptBuilder->appendListeningPatterns(
            $payload,
            $errorStats['listening_patterns'] ?? [] 
        );
        $payload = $this->promptBuilder->appendPrimaryPatternFocus(
            $payload,
            $errorStats['listening_patterns'] ?? []
        );

        if ($blankStatistics !== null) {
            $payload = $this->promptBuilder->appendBlankStatistics($payload, $blankStatistics);
        }

        if ($learnerContext !== null) {
            $payload = $this->promptBuilder->appendLearnerContext($payload, $learnerContext);
        }

        $payload = $this->promptBuilder->appendCorrectWordsContext(
            $payload,
            $errorStats['correct_words'] ?? [],
        );
        $payload = $this->promptBuilder->appendLearningSectionCandidates(
            $payload,
            $tokens,
            $errors,
            $positionIndexes,
        );

        if (! $this->ollamaService->healthCheck()) {
            Log::warning('AI Coach skipped Ollama call: service unavailable');
            return null;
        }

        $fullPrompt = $this->promptBuilder->buildCompactSystemPrompt()
            . "\n\n"
            . $payload
            . "\n\n"
            . $this->promptBuilder->getJsonSchema(); 

        try {
            $promptService = app(AiCoachPromptService::class);
            $raw = $this->ollamaService->generate($fullPrompt, 'json', [
                'temperature' => 0.15,
                'num_predict' => $promptService->activeNumPredict(),
            ]);

            if (!$raw) {
                return null;
            }

            $decoded = $this->decodeOllamaJson($raw);
            if ($decoded === null) {
                
                Log::info('AI Coach retrying Ollama with higher token limit');
                $raw = $this->ollamaService->generate($fullPrompt, 'json', [
                    'temperature' => 0.15,
                    'num_predict' => $promptService->activeNumPredictRetry(),
                ]);
                $decoded = $raw ? $this->decodeOllamaJson($raw) : null;
            }

            if ($decoded === null) {
                return null;
            }

            return $this->mergeOllamaPatternsWithCode(
                $decoded,
                $errorStats['listening_patterns'] ?? [],
                $errorStats['errors'] ?? [],
            );
        } catch (\Throwable $e) {
            Log::warning('AI Coach Ollama call failed: ' . $e->getMessage());
            return null;
        }
    }

    private function decodeOllamaJson(string $raw): ?array
    {
        $clean = trim($raw);

        if (preg_match('/```(?:json)?\s*(.*?)\s*```/s', $clean, $m)) {
            $clean = trim($m[1]);
        }

        $first = strpos($clean, '{');
        $last = strrpos($clean, '}');
        if ($first !== false && $last !== false && $last > $first) {
            $clean = substr($clean, $first, $last - $first + 1);
        }

        $decoded = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            Log::warning('AI Coach Ollama JSON invalid: ' . json_last_error_msg(), [
                'raw_length' => strlen($raw),
                'raw_tail' => substr($clean, -160), 
            ]);

            return null;
        }

        return $decoded;
    }

    private function mergeOllamaPatternsWithCode(array $decoded, array $codePatterns, array $errors = []): array
    {
        if ($codePatterns === []) {
            return $decoded;
        }

        $detector = app(\App\Services\AiCoach\Analysis\AiCoachPatternDetector::class);
        $merged = $detector->mergeWithLlmNarratives(
            $codePatterns,
            is_array($decoded['listening_patterns'] ?? null) ? $decoded['listening_patterns'] : [],
        );
        $decoded['listening_patterns'] = $detector->alignListeningDominantTitles($merged, $errors);

        return $decoded;
    }

    private function hasUsableKeyErrors(array $data, array $topErrors): bool
    {
        if (!$this->isVietnameseOutput($data)) {
            Log::warning('AI Coach rejected: non-Vietnamese Ollama output');
            return false;
        }

        $patterns = $data['listening_patterns'] ?? [];
        if (is_array($patterns) && count($patterns) >= 1) {
            foreach ($patterns as $pattern) {
                if (!is_array($pattern)) {
                    continue;
                }
                $why = trim((string) ($pattern['why_it_happens'] ?? ''));
                if (mb_strlen($why) >= 40) {
                    return true; 
                }
            }
        }

        $keyErrors = $data['key_errors'] ?? [];
        if (!is_array($keyErrors) || count($keyErrors) === 0) {
            return false;
        }

        $valid = 0;
        foreach ($keyErrors as $item) {
            if (!is_array($item)) {
                continue;
            }
            $expected = trim((string) ($item['expected'] ?? ''));
            $reason = trim((string) ($item['reason'] ?? ''));
            if ($expected !== '' && mb_strlen($reason) >= 20) {
                $valid++;
            }
        }

        return $valid >= min(1, count($topErrors)); 
    }

    private function isVietnameseOutput(array $data): bool
    {
        $chunks = [
            (string) ($data['overall_assessment'] ?? ''),
        ];

        foreach ($data['listening_patterns'] ?? [] as $pattern) {
            if (is_array($pattern)) {
                $chunks[] = (string) ($pattern['why_it_happens'] ?? '');
            }
        }

        foreach ($data['key_errors'] ?? [] as $item) {
            if (is_array($item)) {
                $chunks[] = (string) ($item['reason'] ?? '');
            }
        }

        $text = implode(' ', $chunks);

        if (trim($text) === '') {
            return false;
        }

        if (preg_match('/[\x{4e00}-\x{9fff}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u', $text)) {
            return false;
        }

        if (preg_match('/[ăâđêôơưáàảãạắằẳẵặấầẩẫậéèẻẽẹếềểễệíìỉĩịóòỏõọốồổỗộớờởỡợúùủũụứừửữựýỳỷỹỵ]/ui', $text)) {
            return true;
        }

        return (bool) preg_match('/\b(bạn|nghe|lỗi|bài|nhóm|điểm|cộng|VuiLe|ngữ|pháp|từ|vựng)\b/ui', $text);
    }

    private function positionIndexes(array $blankMap, string $level): array
    {
        $indexes = [];
        foreach ($blankMap[$level] ?? [] as $key) {
            if (is_string($key) && preg_match('/^w_(\d+)$/', $key, $m)) {
                $indexes[] = (int) $m[1];
            } else {
                $indexes[] = (int) $key;
            }
        }

        return collect($indexes)->sort()->values()->toArray();
    }

    private function isPerfectAttempt(array $resolvedAnswers, array $tokens, array $positionIndexes): bool
    {
        foreach ($positionIndexes as $posIdx) {
            $userWord = trim((string) ($resolvedAnswers[$posIdx] ?? ''));
            $correct = mb_strtolower((string) ($tokens[$posIdx]['core'] ?? ''));
            if ($userWord === '' || mb_strtolower($userWord) !== $correct) {
                return false; 
            }
        }

        return !empty($positionIndexes); 
    }

    private function buildPerfectFeedback(array $context): array
    {
        $errorStats = $context['errorStats'] ?? [];
        $tokens = $context['normalizedTokens'] ?? [];
        $positionIndexes = $context['positionIndexes'] ?? [];
        $correctWords = $errorStats['correct_words'] ?? [];

        $learning = $this->learningValueService->buildLearningSections(
            $tokens,
            [],
            [],
            $correctWords,
            $positionIndexes,
            100.0
        );

        $assessment = $this->learningValueService->buildPerfectAssessment(
            $tokens,
            $positionIndexes,
            $correctWords,
            $learning
        );

        $hardWords = [];
        foreach ($positionIndexes as $idx) {
            $w = trim((string) ($tokens[$idx]['core'] ?? ''));
            if ($w !== '' && mb_strlen($w) >= 7) {
                $hardWords[] = $w;
            }
        }
        $hardSample = array_slice(array_unique($hardWords), 0, 5);

        $strengths = ['Điền đúng 100% — level cao, đáng khen.'];
        if ($hardSample !== []) {
            $strengths[] = 'Bắt chuẩn các từ khó: ' . implode(', ', $hardSample) . '.';
        }

        return array_merge([
            'overall_assessment' => $assessment,
            'listening_patterns' => [],
            'blank_word_analysis' => [],
            'error_patterns' => [],
            'key_errors' => [],
            'misheard_analysis' => [],
            'connected_speech_notes' => [],
            'pronunciation_notes' => [],
            'grammar_notes' => [],
            'vocabulary_notes' => [],
            'strengths' => $strengths,
            'weaknesses' => [],
            'practice_plan' => [
                'Thử Hard mode cùng bài để ép tai bắt đuôi ngữ pháp nhỏ hơn.',
                'Note lại từ vựng và mẫu câu bên dưới — đúng từ transcript bài này.',
            ],
            'learning_recommendation' => 'Giữ phong độ này — chọn bài cùng chủ đề hoặc nâng level trong thư viện VuiLe.',
            'recurring_mistakes_assessment' => '',
            'learning_victories_assessment' => '',
        ], $learning);
    }

    private function appendLearningIfMissing(array $feedback, array $context, float $accuracy): array
    {
        $errorStats = $context['errorStats'] ?? [];

        return $this->lessonInsights->enrichFeedback(
            $feedback,
            $errorStats,
            $context['normalizedTokens'] ?? [],
            $context['positionIndexes'] ?? [],
            $accuracy
        );
    }

    private function stripInternalMeta(array $feedback): array
    {
        unset($feedback['_coach_version'], $feedback['_prompt_version']);

        return $feedback;
    }

    private function applyPhoneticsEnrichment(array $feedback, array $context, float $accuracy): array
    {
        return $this->feedbackEnricher->enrich(
            $feedback,
            $context['errorStats'] ?? [],
            $context['normalizedTokens'] ?? [],
            $context['positionIndexes'] ?? [],
            $accuracy,
        );
    }

    private function cacheFeedback(string $attemptId, array $feedback, string $model): array
    {
        $feedback['_coach_version'] = self::logicVersion();
        $feedback['_prompt_version'] = app(AiCoachPromptService::class)->activePromptVersionNumber();

        if ($this->isLegacyFeedbackContent($feedback)) {
            Log::warning('AI Coach refused to cache legacy-style output', [
                'attempt_id' => $attemptId,
                'legacy_fields' => $this->legacyDetector->describeLegacyFields($feedback),
            ]);
            throw new \RuntimeException('AI Coach refused to cache legacy-style output for attempt ' . $attemptId);
            
        }

        $existing = AttemptAiFeedback::query()
            ->where('attempt_id', $attemptId)
            ->where('model', $model)
            ->first();

        if ($existing !== null && ! $this->isCacheStale($existing->analysis_json)) {
            $existingVersion = (int) ($existing->analysis_json['_coach_version'] ?? 0);
            if ($existingVersion >= self::logicVersion()) {
                return $existing->analysis_json;
            }
        }

        try {
            AttemptAiFeedback::updateOrCreate(
                ['attempt_id' => $attemptId, 'model' => $model], 
                ['analysis_json' => $feedback]
            );

            if ($this->isAiEnhancedModel($model)) {
                AttemptAiFeedback::query()
                    ->where('attempt_id', $attemptId)
                    ->where('model', 'system_fast')
                    ->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to cache AI Coach feedback: ' . $e->getMessage());
        }

        return $feedback;
    }
}
