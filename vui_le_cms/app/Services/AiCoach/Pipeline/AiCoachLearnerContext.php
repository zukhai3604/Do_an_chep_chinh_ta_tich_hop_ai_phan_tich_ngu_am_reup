<?php

namespace App\Services\AiCoach\Pipeline;

use App\Services\AiCoach\Analysis\AiCoachErrorAnalyzer;

use App\Models\Audio;
use App\Models\ClozeAttempt;
use App\Services\AiCoach\Support\AiCoachAttemptTokenNormalizer;
use App\Services\Cloze\ClozeAnswerResolver;

use App\Support\Cloze\ClozeLevel;

class AiCoachLearnerContext
{
    
    private const RECENT_ATTEMPT_LIMIT = 4;

    public function __construct(
        private readonly AiCoachErrorAnalyzer $errorAnalyzer,
        private readonly AiCoachAttemptTokenNormalizer $tokenNormalizer,
    ) {}

    public function buildForAttempt(ClozeAttempt $attempt): ?array
    {
        $attempt->loadMissing(['exercise.audio', 'user', 'audioSnapshot']);
        $exercise = $attempt->exercise;

        if ($exercise === null) {
            return null;
        }

        $audio = $exercise->audio;
        $userName = $this->displayName($attempt->user?->name);

        $journey = $this->buildJourneySummary($attempt);

        return [
            'user_display_name' => $userName,
            'audio' => $this->buildAudioContext($audio, ClozeLevel::normalize($attempt->level)),
            'journey' => $journey,
        ];
    }

    private function buildAudioContext(?Audio $audio, string $level): array
    {
        if ($audio === null) {
            return [
                'title' => '',
                'description_excerpt' => '',
                'duration_label' => '',
                'level' => $level,
            ];
        }

        $description = trim(strip_tags((string) ($audio->description ?? '')));
        if (mb_strlen($description) > 140) {
            $description = mb_substr($description, 0, 137) . '...';
        }

        $duration = (int) ($audio->duration ?? 0);
        $durationLabel = $duration > 0
            ? (int) round($duration / 60) . ' phút'
            : '';

        return [
            'title' => trim((string) ($audio->title ?? '')),
            'description_excerpt' => $description,
            'duration_label' => $durationLabel,
            'level' => $level,
        ];
    }

    private function buildJourneySummary(ClozeAttempt $current): array
    {
        $recent = ClozeAttempt::query()
            ->where('user_id', $current->user_id)
            ->where('id', '!=', $current->id)
            ->whereNotNull('completed_at')
            ->latest('completed_at')
            ->limit(self::RECENT_ATTEMPT_LIMIT)
            ->with(['exercise.audioSnapshot', 'audioSnapshot'])
            ->get();

        if ($recent->isEmpty()) {
            return [
                'recent_attempt_count' => 0,
                'recent_avg_accuracy' => null,
                'recurring_pattern_titles' => [],
                'recurring_line' => '',
                'victory_line' => '',
            ];
        }

        $avgAccuracy = round((float) $recent->avg('accuracy_score'), 1);
        $currentAccuracy = (float) $current->accuracy_score;

        $patternCounts = [];
        foreach ($recent as $pastAttempt) {
            $title = $this->topPatternTitleForAttempt($pastAttempt);
            if ($title !== null && $title !== '') {
                $patternCounts[$title] = ($patternCounts[$title] ?? 0) + 1;
            }
        }

        arsort($patternCounts);
        $recurringTitles = [];
        $recurringLine = '';

        foreach ($patternCounts as $title => $count) {
            if ($count >= 2) {
                $recurringTitles[] = $title;
            }
        }

        if ($recurringTitles !== []) {
            $sample = $recurringTitles[0];
            $recurringLine = "Mình thấy vài bài gần đây bạn cũng hay vấp nhóm \"{$sample}\" — lần này mình cùng tập trung nhóm đó nhé.";
        }

        $victoryLine = '';
        if ($avgAccuracy !== null && $currentAccuracy > $avgAccuracy + 3) {
            $victoryLine = 'So với vài bài trước, lần này bạn nghe tốt hơn rõ — cứ giữ nhịp này nha.';
        } elseif ($avgAccuracy !== null && $currentAccuracy >= 80) {
            $victoryLine = 'Điểm lần này ổn áp so với nhịp học gần đây của bạn.';
        }

        return [
            'recent_attempt_count' => $recent->count(),
            'recent_avg_accuracy' => $avgAccuracy,
            'recurring_pattern_titles' => array_slice($recurringTitles, 0, 3),
            'recurring_line' => $recurringLine,
            'victory_line' => $victoryLine,
        ];
    }

    private function topPatternTitleForAttempt(ClozeAttempt $attempt): ?string
    {
        $exercise = $attempt->exercise;
        $snapshot = $this->tokenNormalizer->resolveSnapshot(
            $attempt->audio_snapshot_id,
            $attempt->audioSnapshot,
            $exercise?->audioSnapshot,
        );
        if ($exercise === null || $snapshot === null) {
            return null;
        }

        $level = ClozeLevel::normalize($attempt->level);
        $positionIndexes = collect(array_map('intval', $exercise->blank_map[$level] ?? []))
            ->sort()
            ->values()
            ->all();

        if ($positionIndexes === []) {
            return null;
        }

        $tokens = $this->tokenNormalizer->normalizeFromExercise($exercise, $snapshot);
        $resolvedAnswers = ClozeAnswerResolver::resolve($attempt->answers_json ?? [], $positionIndexes);

        $errorStats = $this->errorAnalyzer->analyzeErrors(
            $resolvedAnswers,
            $tokens,
            $positionIndexes,
        );

        $patterns = $errorStats['listening_patterns'] ?? [];
        if ($patterns === []) {
            return null;
        }

        $title = (string) ($patterns[0]['title'] ?? '');

        return trim(preg_replace('/[\p{Extended_Pictographic}\p{Emoji_Presentation}]/u', '', $title) ?? $title);
    }

    private function displayName(?string $fullName): ?string
    {
        $fullName = trim((string) $fullName);
        if ($fullName === '') {
            return null;
        }

        $parts = preg_split('/\s+/u', $fullName) ?: [];

        return $parts[0] !== '' ? $parts[0] : null;
    }
}
