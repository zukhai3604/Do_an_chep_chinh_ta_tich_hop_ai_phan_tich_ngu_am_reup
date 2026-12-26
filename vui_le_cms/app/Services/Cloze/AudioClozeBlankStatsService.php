<?php

namespace App\Services\Cloze;

use App\Support\Cloze\ClozeLevel;
use App\Models\Audio;
use App\Models\ClozeAttempt;
use App\Models\ClozeBlankStatistic;
use Illuminate\Support\Collection;

class AudioClozeBlankStatsService
{
    public const PREVIEW_LIMIT = 10;

    public const SORT_WRONG_DESC = 'wrong_desc';

    public const SORT_WRONG_ASC = 'wrong_asc';

    public const SORT_RATE_DESC = 'rate_desc';

    public const SORT_RATE_ASC = 'rate_asc';


    public static function sortOptions(): array
    {
        return [
            self::SORT_WRONG_DESC => 'Lượt sai: nhiều → ít',
            self::SORT_WRONG_ASC  => 'Lượt sai: ít → nhiều',
            self::SORT_RATE_DESC  => 'Tỷ lệ sai: cao → thấp',
            self::SORT_RATE_ASC   => 'Tỷ lệ sai: thấp → cao',
        ];
    }

    public static function normalizeSort(?string $sort): string
    {
        return array_key_exists($sort ?? '', self::sortOptions())
            ? $sort
            : self::SORT_WRONG_DESC;
    }


    public function forAudio(
        string $audioId,
        ?int $limit = null,
        ?string $exerciseId = null,
        ?string $sort = null,
        bool $allExercises = false,
        bool $wrongOnly = false,
    ): Collection {
        $query = $this->buildStatsQuery($audioId, $allExercises, $wrongOnly, $exerciseId);

        $this->applySort($query, $sort);

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }


    public function forAudioAllExercises(
        string $audioId,
        ?int $limit = null,
        ?string $sort = null,
        bool $wrongOnly = false,
    ): Collection {
        return $this->forAudio($audioId, $limit, null, $sort, true, $wrongOnly);
    }

    public function ensureStatsRecordedForAudio(string $audioId): void
    {
        ClozeAttempt::query()
            ->whereHas('exercise', fn ($q) => $q->where('audio_id', $audioId))
            ->whereNull('blank_stats_recorded_at')
            ->with('exercise')
            ->orderBy('created_at')
            ->each(function (ClozeAttempt $attempt): void {
                app(ClozeBlankStatsRecorder::class)->recordAttempt($attempt);
            });
    }


    public function summaryForAudioAllExercises(string $audioId, bool $wrongOnly = false): array
    {
        $rows = $this->buildStatsQuery($audioId, true, $wrongOnly)
            ->get(['attempt_count', 'wrong_count', 'success_rate']);

        return $this->formatSummary($rows);
    }


    public function detailedRowsForAudioAllExercises(
        string $audioId,
        ?int $limit = null,
        ?string $sort = null,
        bool $wrongOnly = true,
    ): Collection {
        return $this->detailedRowsForAudio($audioId, $limit, null, $sort, true, $wrongOnly);
    }


    public function detailedRowsForAudio(
        string $audioId,
        ?int $limit = null,
        ?string $exerciseId = null,
        ?string $sort = null,
        bool $allExercises = false,
        bool $wrongOnly = false,
    ): Collection {
        if (! $allExercises) {
            $exerciseId ??= $this->resolveExerciseIdForAudio($audioId);
        }

        return $this->forAudio($audioId, $limit, $exerciseId, $sort, $allExercises, $wrongOnly)
            ->loadMissing(['exercise.audioSnapshot'])
            ->map(fn (ClozeBlankStatistic $stat): array => [
                'stat'            => $stat,
                'context'         => $this->contextSnippet($stat),
                'position_label'  => $this->blankPositionLabel($stat),
                'correct_count'   => self::correctCount($stat),
                'error_rate'      => self::errorRate($stat),
                'difficulty'      => self::difficultyLevel($stat),
            ]);
    }


    public function summaryForAudio(string $audioId, ?string $exerciseId = null, bool $wrongOnly = false): array
    {
        $exerciseId ??= $this->resolveExerciseIdForAudio($audioId);

        $rows = $this->buildStatsQuery($audioId, false, $wrongOnly, $exerciseId)
            ->get(['attempt_count', 'wrong_count', 'success_rate']);

        return $this->formatSummary($rows);
    }

    public function resolveExerciseIdForAudio(string $audioId): ?string
    {
        return Audio::query()->find($audioId)?->currentPublicClozeExercise()?->id;
    }

    public function blankPositionLabel(ClozeBlankStatistic $stat): string
    {
        $exercise = $stat->relationLoaded('exercise') ? $stat->exercise : $stat->exercise()->first();

        if (! $exercise) {
            return '—';
        }

        $labels = [];

        foreach ([ClozeLevel::EASY => 'Dễ', ClozeLevel::HARD => 'Khó'] as $level => $label) {
            $indexes = collect($exercise->blank_map[$level] ?? [])
                ->map(fn ($value) => (int) $value)
                ->sort()
                ->values();

            $pos = $indexes->search((int) $stat->blank_index);

            if ($pos !== false) {
                $labels[] = "{$label} #" . ($pos + 1);
            }
        }

        return $labels !== [] ? implode(' · ', $labels) : '—';
    }

    public static function correctCount(ClozeBlankStatistic $stat): int
    {
        return max(0, (int) $stat->attempt_count - (int) $stat->wrong_count);
    }

    public static function errorRate(ClozeBlankStatistic $stat): float
    {
        if ($stat->attempt_count <= 0) {
            return 0.0;
        }

        return round(((float) $stat->wrong_count / (float) $stat->attempt_count) * 100, 1);
    }


    public static function difficultyLevel(ClozeBlankStatistic $stat): array
    {
        if ((int) $stat->wrong_count <= 0) {
            return ['label' => '—', 'badge' => 'cms-badge--gray'];
        }

        $errorRate = self::errorRate($stat);

        if ($errorRate >= 50) {
            return ['label' => 'Rất khó', 'badge' => 'cms-badge--danger'];
        }

        if ($errorRate >= 20) {
            return ['label' => 'Cần luyện', 'badge' => 'cms-badge--warning'];
        }

        return ['label' => 'Thỉnh thoảng sai', 'badge' => 'cms-badge--info'];
    }

    public static function completionThreshold(): int
    {
        return (int) config('learning.cloze.completion_threshold', 80);
    }

    public function contextSnippet(ClozeBlankStatistic $stat): string
    {
        $tokens = $this->resolveTokenWords($stat);
        $index  = (int) $stat->blank_index;

        if ($tokens === []) {
            return $stat->correct_answer ?: '—';
        }

        $before = collect(range(max(0, $index - 4), $index - 1))
            ->map(fn (int $i) => $tokens[$i] ?? null)
            ->filter(fn (?string $word) => filled($word) && $word !== "\n")
            ->implode(' ');

        $target = $tokens[$index] ?? $stat->correct_answer;
        $target = preg_replace('/^[\p{P}\p{S}]*(.*?)[\p{P}\p{S}]*$/u', '$1', (string) $target) ?: $stat->correct_answer;

        $after = collect(range($index + 1, min(count($tokens) - 1, $index + 4)))
            ->map(fn (int $i) => $tokens[$i] ?? null)
            ->filter(fn (?string $word) => filled($word) && $word !== "\n")
            ->implode(' ');

        $snippet = trim(collect([$before, "[{$target}]", $after])->filter()->implode(' '));

        return $snippet !== '' ? '… ' . $snippet . ' …' : (string) $stat->correct_answer;
    }


    private function resolveTokenWords(ClozeBlankStatistic $stat): array
    {
        $exercise = $stat->exercise;
        $raw = $exercise?->frozen_tokens;

        if (! is_array($raw) || $raw === []) {
            $snapshot = $exercise?->audioSnapshot;
            $raw = $snapshot?->getCachedTokens() ?? [];
        }

        if (isset($raw['o']) && is_array($raw['o'])) {
            return array_values($raw['o']);
        }

        if (isset($raw[0]['o'])) {
            return collect($raw)->pluck('o')->all();
        }

        $audio = Audio::query()->find($stat->audio_id);
        $snapshot = $audio?->resolvedSnapshot();
        $fallback = $snapshot?->getCachedTokens() ?? [];

        if (isset($fallback['o']) && is_array($fallback['o'])) {
            return array_values($fallback['o']);
        }

        return [];
    }


    private function applySort($query, ?string $sort): void
    {
        match (self::normalizeSort($sort)) {
            self::SORT_WRONG_ASC => $query
                ->orderBy('wrong_count')
                ->orderByDesc('success_rate'),
            self::SORT_RATE_DESC => $query
                ->orderByRaw('(wrong_count / NULLIF(attempt_count, 0)) DESC')
                ->orderByDesc('wrong_count'),
            self::SORT_RATE_ASC => $query
                ->orderByRaw('(wrong_count / NULLIF(attempt_count, 0)) ASC')
                ->orderBy('wrong_count'),
            default => $query
                ->orderByDesc('wrong_count')
                ->orderBy('success_rate'),
        };

        $query->orderByDesc('attempt_count');
    }


    private function buildStatsQuery(
        string $audioId,
        bool $allExercises,
        bool $wrongOnly,
        ?string $exerciseId = null,
    ) {
        $query = ClozeBlankStatistic::query()
            ->where('audio_id', $audioId)
            ->where('attempt_count', '>', 0);

        if ($wrongOnly) {
            $query->where('wrong_count', '>', 0);
        }

        if (! $allExercises) {
            $exerciseId ??= $this->resolveExerciseIdForAudio($audioId);

            if ($exerciseId !== null) {
                $query->where('cloze_exercise_id', $exerciseId);
            }
        }

        return $query;
    }


    private function formatSummary(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [
                'tracked_blanks'   => 0,
                'wrong_blanks'     => 0,
                'total_attempts'   => 0,
                'total_wrong'      => 0,
                'avg_success_rate' => null,
            ];
        }

        $totalAttempts = (int) $rows->sum('attempt_count');
        $totalWrong = (int) $rows->sum('wrong_count');

        return [
            'tracked_blanks'   => $rows->count(),
            'wrong_blanks'     => $rows->where('wrong_count', '>', 0)->count(),
            'total_attempts'   => $totalAttempts,
            'total_wrong'      => $totalWrong,
            'avg_success_rate' => $totalAttempts > 0
                ? round((($totalAttempts - $totalWrong) / $totalAttempts) * 100, 1)
                : null,
        ];
    }
}
