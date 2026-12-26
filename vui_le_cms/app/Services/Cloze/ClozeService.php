<?php

namespace App\Services\Cloze;

use App\Models\ClozeAttempt;
use App\Models\ClozeExercise;
use App\Models\AudioSnapshot;
use App\Models\Audio;
use App\Models\UserClozeProgress;
use App\Services\Cloze\ClozeBlankGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\AiCoach\Pipeline\AiCoachService;
use App\Services\Notification\NotificationService;
use App\Support\Cloze\ClozeLevel;
use App\Support\Notification\AppNotificationTypes;

class ClozeService
{
    public function __construct(
        private readonly ClozeExerciseResolver $exerciseResolver,
    ) {
    }

    private function resolveExerciseId(string $id, ?string $userId = null): string
    {
        return $this->exerciseResolver->resolve($userId, $id);
    }
    private function normalizeTokens(array $raw): array
    {
        if (isset($raw['ids']) && isset($raw['o'])) {
            $tokens = [];
            foreach ($raw['ids'] as $index => $id) {
                $word = $raw['o'][$index] ?? '';
                preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $word, $m);

                $tokens[] = [
                    'id' => $id,
                    'index' => $index,
                    'word' => $word,
                    'prefix' => $m[1] ?? '',
                    'core' => $m[2] ?? $word,
                    'suffix' => $m[3] ?? '',
                    'p' => $raw['p'][$index] ?? null,
                ];
            }

            return $tokens;
        }

        if ($raw !== [] && isset($raw[0]) && is_array($raw[0])) {
            $tokens = [];
            foreach ($raw as $index => $token) {
                $word = (string) ($token['o'] ?? $token['word'] ?? $token['text'] ?? $token['t'] ?? '');
                preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $word, $m);

                $tokens[] = [
                    'id' => $token['id'] ?? $token['word_id'] ?? "w_$index",
                    'index' => $index,
                    'word' => $word,
                    'prefix' => $m[1] ?? '',
                    'core' => $m[2] ?? $word,
                    'suffix' => $m[3] ?? '',
                    'p' => $token['p'] ?? null,
                ];
            }

            return $tokens;
        }

        return $raw;
    }

    private function normalizeUnicodeQuotes(string $text): string
    {
        return str_replace(['’', '‘', '`'], "'", $text);
    }

    private function normalizeAnswer(?string $text): string
    {
        return trim($text ?? '');
    }

    private function isValidInput(string $input): bool
    {
        return preg_match("/^[\p{L}\p{N}]+(?:'[\p{L}\p{N}]+)*$/u", $input) === 1;
    }

    private function checkAnswer(string $input, string $core): array
    {
        $input = $this->normalizeAnswer($this->normalizeUnicodeQuotes($input));
        $core = $this->normalizeAnswer($this->normalizeUnicodeQuotes($core));

        if (!$this->isValidInput($input)) {
            return ['correct' => false, 'error' => 'Không nhập dấu câu'];
        }

        if ($input === $core) {
            return ['correct' => true];
        }

        if (mb_strtolower($input) === mb_strtolower($core)) {
            return ['correct' => false, 'error' => 'case'];
        }

        return ['correct' => false, 'error' => 'wrong_word'];
    }
    public function create(string $userId, array $data): ClozeExercise
    {
        $startTime = microtime(true);
        $result = DB::transaction(function () use ($userId, $data) {

            $snapId = $data['audio_snapshot_id'] ?? null;
            if ($snapId) {
                $audioSnapshot = \App\Models\AudioSnapshot::findOrFail($snapId);
            } else {
                $audio = Audio::findOrFail($data['audio_id']);
                $audioSnapshot = $audio->resolvedSnapshot();
            }

            if (!$audioSnapshot) {
                throw new \Exception("Audio chưa có snapshot hợp lệ để tạo Cloze.");
            }


            $rawTokens = $audioSnapshot->getCachedTokens();
            $tokens = $this->normalizeTokens($rawTokens);
            $generator = new ClozeBlankGenerator();


            $incoming = $data['selectedByLevel'] ?? [];

            $blankMap = ClozeLevel::normalizeBlankMap([
                ClozeLevel::EASY => $this->normalizeIdsToIndexes($incoming[ClozeLevel::EASY] ?? $incoming['hint'] ?? []),
                ClozeLevel::HARD => $this->normalizeIdsToIndexes($incoming[ClozeLevel::HARD] ?? []),
            ]);


            $cloze = ClozeExercise::create([
                'audio_id' => $data['audio_id'],
                'audio_snapshot_id' => $audioSnapshot->id,
                'creator_id' => $userId,
                'frozen_tokens' => !empty($tokens) ? $tokens : [],
                'blank_map' => $blankMap,
                'snapshot_version' => $audioSnapshot->version,
            ]);


            $cloze->update([
                'masked_text' => [
                    ClozeLevel::EASY => $cloze->generateMaskedTextForLevel(ClozeLevel::EASY),
                    ClozeLevel::HARD => $cloze->generateMaskedTextForLevel(ClozeLevel::HARD),
                ]
            ]);

            return $cloze;
        });

        return $result;
    }

    public function update(ClozeExercise $cloze, string $userId, array $data): ClozeExercise
    {
        return DB::transaction(function () use ($cloze, $userId, $data) {
            $snapshot = $cloze->audioSnapshot ?: AudioSnapshot::findOrFail($cloze->audio_snapshot_id);


            if ($snapshot->status !== 'draft') {
                throw new \DomainException('⚠️ Phiên bản này đã bị khóa (Immutable). Vui lòng tạo bản Draft mới để chỉnh sửa.');
            }
            $rawTokens = $snapshot->getCachedTokens();
            $tokens = $this->normalizeTokens($rawTokens);


            $incoming = $data['selectedByLevel'] ?? null;

            if ($incoming === null) {
                throw new \InvalidArgumentException('selectedByLevel is required for update');
            }

            $blankMap = ClozeLevel::normalizeBlankMap([
                ClozeLevel::EASY => $this->normalizeIdsToIndexes($incoming[ClozeLevel::EASY] ?? $incoming['hint'] ?? []),
                ClozeLevel::HARD => $this->normalizeIdsToIndexes($incoming[ClozeLevel::HARD] ?? []),
            ]);

            $cloze->forceFill([
                'frozen_tokens' => $tokens,
                'blank_map' => $blankMap,
            ])->save();


            $cloze->forceFill([
                'masked_text' => [
                    ClozeLevel::EASY => $cloze->generateMaskedTextForLevel(ClozeLevel::EASY),
                    ClozeLevel::HARD => $cloze->generateMaskedTextForLevel(ClozeLevel::HARD),
                ]
            ])->save();

            return $cloze->refresh();
        });
    }

    private function normalizeIdsToIndexes(array $ids): array
    {
        return array_values(array_unique(array_map(function ($id) {
            if (is_numeric($id)) return (int) $id;
            if (is_string($id) && str_starts_with($id, 'w_')) {
                return (int) str_replace('w_', '', $id);
            }
            return (int) $id;
        }, $ids)));
    }


    protected function buildMapFromWordIds(array $wordIds, array $tokens): array
    {

        return array_values(array_unique(array_filter($wordIds)));
    }


    public function complete(string $userId, string $exerciseId, array $answers): array
    {
        $exerciseId = $this->resolveExerciseId($exerciseId, $userId);


        $level = ClozeLevel::normalize(request()->get('level', ClozeLevel::EASY));

        if (! in_array($level, ClozeLevel::all(), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'level' => 'Level không hợp lệ. Chỉ chấp nhận easy hoặc hard.',
            ]);
        }

        $exercise = ClozeExercise::with(['audioSnapshot', 'audio'])->findOrFail($exerciseId);
        $snapshot = $exercise->audioSnapshot;

        $rawTokens = $exercise->frozen_tokens ?? $snapshot->getCachedTokens();
        $normalizedTokens = $this->normalizeTokens($rawTokens);

        $blankMap = ClozeLevel::normalizeBlankMap($exercise->blank_map ?? []);
        $activeIndexes = $blankMap[$level] ?? [];


        $positionIndexes = collect($activeIndexes)->sort()->values()->toArray();
        $totalBlanks = count($positionIndexes);

        if ($totalBlanks === 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'level' => 'Bài tập chưa có ô trống cho mức độ này. Không thể nộp bài.',
            ]);
        }

        $correctCount = 0;
        $wrongIndexes = [];


        $answerKeys = array_map('intval', array_keys($answers));
        if (!empty($answerKeys)) {

            if (!in_array(0, $answerKeys, true) && min($answerKeys) === 1) {
                $normalized = [];
                foreach ($answers as $k => $v) {
                    $normalized[(int)$k - 1] = $v;
                }
                $answers = $normalized;
            }
        }


        $isTokenIndexed = false;
        foreach (array_keys($answers) as $key) {
            if (in_array((int) $key, $positionIndexes, true)) {
                $isTokenIndexed = true;
                break;
            }
        }

        foreach ($positionIndexes as $index => $posIdx) {
            $userWord = $isTokenIndexed
                ? ($answers[$posIdx] ?? "")
                : ($answers[$index] ?? "");
            $token = $normalizedTokens[$posIdx] ?? null;
            $wordRaw = $token['core'] ?? $token['o'] ?? $token['word'] ?? '';
            preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $wordRaw, $m);
            $coreOriginal = $m[2] ?? $wordRaw;

            $check = $this->checkAnswer($userWord, $coreOriginal);

            if ($check['correct']) {
                $correctCount++;
            } else {
                $wrongIndexes[] = $index;
            }
        }

        $accuracyScore = ($totalBlanks > 0) ? ($correctCount / $totalBlanks) * 100 : 0;

        return DB::transaction(function () use ($userId, $exercise, $accuracyScore, $wrongIndexes, $answers, $level, $correctCount) {
            $exercise->updateAggregatedStats($accuracyScore);


            UserClozeProgress::where('user_id', $userId)
                ->where('exercise_id', $exercise->id)
                ->delete();


            $attempt = ClozeAttempt::create([
                'user_id' => $userId,
                'cloze_exercise_id' => $exercise->id,
                'audio_snapshot_id' => $exercise->audio_snapshot_id,
                'level' => $level,
                'accuracy_score' => $accuracyScore,
                'wrong_indexes' => $wrongIndexes,
                'answers_json' => $answers,
                'completed_at' => now(),
            ]);

            DB::afterCommit(function () use ($attempt, $exercise, $accuracyScore, $level) {
                event(new \App\Events\ClozeAttemptSubmitted($attempt));

                \App\Events\UserActivityCompleted::dispatch(
                    $attempt->user_id,
                    \App\Events\UserActivityCompleted::TYPE_EXERCISE,
                    $attempt->cloze_exercise_id,
                    request()->header('X-Timezone')
                );

                $audio = $exercise->audio;
                $audioId = $audio?->id ?? $exercise->audio_id;
                $audioTitle = $audio?->title ?? 'Bài nghe';
                $levelLabel = ClozeLevel::label($level);

                app(NotificationService::class)->notifyUser($attempt->user_id, [
                    'title' => "Hoàn thành bài chép chính tả · Mức {$levelLabel}",
                    'content' => sprintf(
                        'Bạn đã hoàn thành bài chép chính tả mức %s "%s" với %.0f%% độ chính xác.',
                        $levelLabel,
                        $audioTitle,
                        $accuracyScore,
                    ),
                    'type' => AppNotificationTypes::CLOZE_COMPLETED,
                    'target_url' => $audioId ? "audio://{$audioId}" : null,
                    'metadata' => [
                        'audio' => ['id' => $audioId, 'title' => $audioTitle],
                        'attempt_id' => $attempt->id,
                        'level' => $level,
                        'level_label' => $levelLabel,
                        'accuracy' => round($accuracyScore, 1),
                    ],
                ]);

                try {
                    if ((bool) config('ai_coach.pregenerate_on_submit', false)) {
                        AiCoachService::dispatchEnhancementJob($attempt);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning(
                        'AI Coach dispatch failed after complete: ' . $e->getMessage()
                    );
                }
            });

            return [
                'id'             => $attempt->id,
                'attempt_id'     => $attempt->id,
                'level'          => $level,
                'accuracy_score' => (float) round($accuracyScore, 2),
                'accuracy'       => (float) round($accuracyScore, 2),
                'wrong_indexes'  => $wrongIndexes,
                'score'          => $correctCount,
                'correct_words'  => $correctCount,
            ];
        });
    }

    public function getProgress(string $userId, string $exerciseId): ?UserClozeProgress
    {
        $exerciseId = $this->resolveExerciseId($exerciseId, $userId);
        return UserClozeProgress::where('user_id', $userId)
            ->where('exercise_id', $exerciseId)
            ->first();
    }

    public function start(string $userId, string $exerciseId): array
    {
        $exerciseId = $this->resolveExerciseId($exerciseId, $userId);
        $exercise = ClozeExercise::findOrFail($exerciseId);

        $progress = UserClozeProgress::updateOrCreate(
            ['user_id' => $userId, 'exercise_id' => $exerciseId],
            [
                'started_at' => now(),
            ]
        );

        return [
            'progress' => $progress,
            'exercise' => $exercise,
        ];
    }

    public function saveProgress(string $userId, string $exerciseId, array $answers, int $currentBlankIndex, ?string $level = null): UserClozeProgress
    {
        $exerciseId = $this->resolveExerciseId($exerciseId, $userId);

        $updateData = [
            'draft_answers' => $answers,
            'current_blank_index' => $currentBlankIndex,
        ];

        if ($level !== null) {
            $updateData['level'] = ClozeLevel::normalize($level);
        }

        $progress = UserClozeProgress::updateOrCreate(
            ['user_id' => $userId, 'exercise_id' => $exerciseId],
            $updateData
        );

        return $progress;
    }

    public function getAttempts(string $userId, string $exerciseId, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $exerciseId = $this->resolveExerciseId($exerciseId, $userId);
        return ClozeAttempt::where('user_id', $userId)
            ->where('cloze_exercise_id', $exerciseId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getUserAttempts(string $userId, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return ClozeAttempt::query()
            ->where('user_id', $userId)
            ->whereNotNull('completed_at')
            ->with(['exercise.audio'])
            ->orderByDesc('completed_at')
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    public function findAttempt(string $userId, string $attemptId): ClozeAttempt
    {
        return ClozeAttempt::where('user_id', $userId)
            ->findOrFail($attemptId);
    }

    public function getLatestAttempt(string $userId, string $exerciseId): ?ClozeAttempt
    {
        $exerciseId = $this->resolveExerciseId($exerciseId, $userId);
        return ClozeAttempt::where('user_id', $userId)
            ->where('cloze_exercise_id', $exerciseId)
            ->orderBy('created_at', 'desc')
            ->first();
    }


    public function getExercises(array $filters, int $limit = 15)
    {
        $query = ClozeExercise::query();

        if (!empty($filters['audio_id'])) {
            $audio = Audio::find($filters['audio_id']);
            if (!$audio || !$audio->current_snapshot_id) {

                return collect([]);
            }


            $query->where('audio_snapshot_id', $audio->current_snapshot_id);
        } else {

            $query->whereHas('audioSnapshot', function ($q) {
                $q->where('status', 'published');
            });
        }


        return $query->orderBy('created_at', 'desc')->paginate($limit);
    }
}
