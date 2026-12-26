<?php

namespace App\Services\AiCoach\Pipeline;

use App\Models\ClozeAttempt;
use App\Models\ClozeBlankStatistic;
use App\Services\Cloze\AudioClozeBlankStatsService;
use App\Services\Cloze\ClozeAnswerResolver;

class AiCoachBlankStatsContext
{
    public function __construct(
        private readonly AudioClozeBlankStatsService $blankStatsService,
    ) {}

    public function buildForAttempt(
        ClozeAttempt $attempt,
        array $positionIndexes,
        array $normalizedTokens,
        array $answers,
    ): ?array {
        $attempt->loadMissing('exercise');
        $exercise = $attempt->exercise;

        if ($exercise === null || $positionIndexes === []) {
            return null;
        }

        $exerciseId = $exercise->id;
        $audioId = $exercise->audio_id;

        $summary = $this->blankStatsService->summaryForAudio($audioId, $exerciseId);

        if (($summary['tracked_blanks'] ?? 0) === 0) {
            return null;
        }

        $userWrongBlanks = $this->userWrongBlanks(
            $attempt,
            $positionIndexes,
            $normalizedTokens,
            $answers,
            $exerciseId,
        );

        $hardestBlanks = $this->blankStatsService
            ->detailedRowsForAudio(
                $audioId,
                5,
                $exerciseId,
                AudioClozeBlankStatsService::SORT_RATE_DESC,
            )
            ->map(fn (array $row): array => $this->formatCommunityBlank($row))
            ->values()
            ->all();

        return [
            'summary' => $summary,
            'user_wrong_blanks' => $userWrongBlanks,
            'hardest_blanks' => $hardestBlanks,
        ];
    }

    private function userWrongBlanks(
        ClozeAttempt $attempt,
        array $positionIndexes,
        array $normalizedTokens,
        array $answers,
        string $exerciseId,
    ): array {
        $resolvedAnswers = ClozeAnswerResolver::resolve($answers, $positionIndexes);
        $wrongBlanks = [];

        foreach ($positionIndexes as $pos => $tokenIdx) {
            $userWord = trim((string) ($resolvedAnswers[(int) $tokenIdx] ?? ''));
            $correct = mb_strtolower(trim((string) ($normalizedTokens[$tokenIdx]['core'] ?? '')));

            if ($userWord !== '' && mb_strtolower($userWord) === $correct) {
                continue;
            }

            $stat = ClozeBlankStatistic::query()
                ->where('cloze_exercise_id', $exerciseId)
                ->where('blank_index', (int) $tokenIdx)
                ->first();

            if ($stat === null) {
                continue;
            }

            $stat->loadMissing('exercise.audioSnapshot');
            $row = [
                'stat' => $stat,
                'context' => $this->blankStatsService->contextSnippet($stat),
                'position_label' => $this->blankStatsService->blankPositionLabel($stat),
                'correct_count' => AudioClozeBlankStatsService::correctCount($stat),
                'error_rate' => AudioClozeBlankStatsService::errorRate($stat),
            ];

            $formatted = $this->formatCommunityBlank($row);
            $formatted['user_answer'] = $userWord === '' ? '(trống)' : $userWord;
            $wrongBlanks[] = $formatted;
        }

        usort($wrongBlanks, fn (array $a, array $b) => ($b['community_error_rate'] ?? 0) <=> ($a['community_error_rate'] ?? 0));

        return array_slice($wrongBlanks, 0, 8);
    }

    private function formatCommunityBlank(array $row): array
    {

        $stat = $row['stat'];
        $errorRate = (float) ($row['error_rate'] ?? 0);

        return [
            'blank_index' => (int) $stat->blank_index,
            'word' => (string) $stat->correct_answer,
            'context' => (string) ($row['context'] ?? ''),
            'position_label' => (string) ($row['position_label'] ?? ''),
            'attempt_count' => (int) $stat->attempt_count,
            'wrong_count' => (int) $stat->wrong_count,
            'community_error_rate' => $errorRate,
            'community_success_rate' => round(100 - $errorRate, 1),
            'difficulty_label' => $this->difficultyLabel($errorRate, (int) $stat->attempt_count),
        ];
    }

    private function difficultyLabel(float $errorRate, int $attemptCount): string
    {
        if ($attemptCount < 5) {
            return 'chưa đủ dữ liệu cộng đồng';
        }

        return match (true) {
            $errorRate >= 60 => 'rất khó với cộng đồng',
            $errorRate >= 40 => 'khá khó với cộng đồng',
            $errorRate >= 20 => 'trung bình',
            default => 'dễ với cộng đồng',
        };
    }

    private function answersUseTokenIndexes(array $answers, array $positionIndexes): bool
    {
        foreach (array_keys($answers) as $key) {
            if (in_array((int) $key, $positionIndexes, true)) {
                return true;
            }
        }

        return false;
    }
}
