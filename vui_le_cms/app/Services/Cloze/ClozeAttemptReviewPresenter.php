<?php

namespace App\Services\Cloze;

use App\Models\ClozeAttempt;
use App\Models\UserClozeProgress;
use Illuminate\Support\HtmlString;

use App\Support\Cloze\ClozeLevel;

class ClozeAttemptReviewPresenter
{

    public function forAttempt(ClozeAttempt $attempt): array
    {
        $attempt->loadMissing(['user', 'exercise.audio', 'exercise.audioSnapshot', 'audioSnapshot']);

        $exercise = $attempt->exercise;
        $snapshot = $attempt->audioSnapshot ?: $exercise?->audioSnapshot;
        $rawTokens = $exercise?->frozen_tokens ?? ($snapshot?->getCachedTokens() ?? []);
        $normalizedTokens = $this->normalizeTokens($rawTokens);

        $level = ClozeLevel::normalize($attempt->level);
        $blankMap = ClozeLevel::normalizeBlankMap($exercise?->blank_map ?? []);
        $positionIndexes = collect($blankMap[$level] ?? [])->sort()->values()->all();
        $answers = $this->normalizeAnswers($attempt->answers_json ?? []);
        $wrongIndexes = array_map('intval', $attempt->wrong_indexes ?? []);
        $isTokenIndexed = $this->answersAreTokenIndexed($answers, $positionIndexes);

        $rows = [];
        $stats = [
            'correct'   => 0,
            'incorrect' => 0,
            'missing'   => 0,
            'total'     => count($positionIndexes),
        ];

        foreach ($positionIndexes as $index => $posIdx) {
            $userWord = trim((string) ($isTokenIndexed
                ? ($answers[$posIdx] ?? '')
                : ($answers[$index] ?? '')));

            $token = $normalizedTokens[$posIdx] ?? null;
            $wordRaw = $token['core'] ?? $token['o'] ?? $token['word'] ?? '';
            preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', (string) $wordRaw, $matches);
            $coreOriginal = $matches[2] ?? $wordRaw;

            if ($userWord === '') {
                $status = 'missing';
                $stats['missing']++;
            } elseif (in_array((int) $index, $wrongIndexes, true)) {
                $status = 'incorrect';
                $stats['incorrect']++;
            } else {
                $status = 'correct';
                $stats['correct']++;
            }

            $rows[] = [
                'blank_number'    => $index + 1,
                'user_answer'     => $userWord !== '' ? $userWord : '—',
                'correct_answer'  => (string) $coreOriginal,
                'status'          => $status,
                'is_correct'      => $status === 'correct',
            ];
        }

        return [
            'audio_title'     => $exercise?->audio?->title ?? '—',
            'exercise_title'  => $exercise?->title ?? '—',
            'user_name'       => $attempt->user?->name ?? '—',
            'user'            => $attempt->user,
            'audio'           => $exercise?->audio,
            'level'           => $level,
            'level_label'     => ClozeLevel::label($level),
            'accuracy'        => (float) ($attempt->accuracy_score ?? 0),
            'correct_words'   => $stats['correct'],
            'total_words'     => $stats['total'],
            'stats'           => $stats,
            'completed_at'    => $attempt->completed_at?->format('d/m/Y H:i'),
            'rows'            => $rows,
            'is_draft'        => false,
            'status_label'    => 'Hoàn thành',
        ];
    }


    public function forDraft(UserClozeProgress $progress): array
    {
        $progress->loadMissing(['user', 'exercise.audio', 'exercise.audioSnapshot']);

        $exercise = $progress->exercise;
        $snapshot = $exercise?->audioSnapshot;
        $rawTokens = $exercise?->frozen_tokens ?? ($snapshot?->getCachedTokens() ?? []);
        $normalizedTokens = $this->normalizeTokens($rawTokens);

        $level = ClozeLevel::normalize($progress->level);
        $blankMap = ClozeLevel::normalizeBlankMap($exercise?->blank_map ?? []);
        $positionIndexes = collect($blankMap[$level] ?? [])->sort()->values()->all();
        $answers = $this->normalizeAnswers($progress->draft_answers ?? []);
        $isTokenIndexed = $this->answersAreTokenIndexed($answers, $positionIndexes);

        $rows = [];
        $stats = [
            'correct'   => 0,
            'incorrect' => 0,
            'missing'   => 0,
            'total'     => count($positionIndexes),
        ];

        foreach ($positionIndexes as $index => $posIdx) {
            $userWord = trim((string) ($isTokenIndexed
                ? ($answers[$posIdx] ?? '')
                : ($answers[$index] ?? '')));

            $token = $normalizedTokens[$posIdx] ?? null;
            $wordRaw = $token['core'] ?? $token['o'] ?? $token['word'] ?? '';
            preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', (string) $wordRaw, $matches);
            $coreOriginal = $matches[2] ?? $wordRaw;

            if ($userWord === '') {
                $status = 'missing';
                $stats['missing']++;
            } elseif (mb_strtolower($userWord) === mb_strtolower((string) $coreOriginal)) {
                $status = 'correct';
                $stats['correct']++;
            } else {
                $status = 'incorrect';
                $stats['incorrect']++;
            }

            $rows[] = [
                'blank_number'    => $index + 1,
                'user_answer'     => $userWord !== '' ? $userWord : '—',
                'correct_answer'  => (string) $coreOriginal,
                'status'          => $status,
                'is_correct'      => $status === 'correct',
            ];
        }

        $answered = $stats['correct'] + $stats['incorrect'];
        $partialAccuracy = $stats['total'] > 0
            ? round(($stats['correct'] / $stats['total']) * 100, 1)
            : 0.0;

        return [
            'audio_title'     => $exercise?->audio?->title ?? '—',
            'exercise_title'  => $exercise?->title ?? '—',
            'user_name'       => $progress->user?->name ?? '—',
            'user'            => $progress->user,
            'audio'           => $exercise?->audio,
            'level'           => $level,
            'level_label'     => ClozeLevel::label($level),
            'accuracy'        => $partialAccuracy,
            'correct_words'   => $stats['correct'],
            'total_words'     => $stats['total'],
            'stats'           => $stats,
            'completed_at'    => null,
            'rows'            => $rows,
            'is_draft'        => true,
            'status_label'    => 'Đang làm dở',
            'answered_count'  => $answered,
            'last_updated_at' => $progress->updated_at?->format('d/m/Y H:i'),
        ];
    }

    public function toHtmlForDraft(UserClozeProgress $progress): HtmlString
    {
        return new HtmlString(
            view('filament.components.cloze-attempt-review', [
                'review' => $this->forDraft($progress),
            ])->render()
        );
    }

    public function toHtml(ClozeAttempt $attempt): HtmlString
    {
        return new HtmlString(
            view('filament.components.cloze-attempt-review', [
                'review' => $this->forAttempt($attempt),
            ])->render()
        );
    }


    private function answersAreTokenIndexed(array $answers, array $positionIndexes): bool
    {
        foreach (array_keys($answers) as $key) {
            if (in_array((int) $key, $positionIndexes, true)) {
                return true;
            }
        }

        return false;
    }


    private function normalizeAnswers(array $answers): array
    {
        if ($answers === []) {
            return [];
        }

        $keys = array_map('intval', array_keys($answers));
        if (! in_array(0, $keys, true) && min($keys) === 1) {
            $normalized = [];
            foreach ($answers as $key => $value) {
                $normalized[(int) $key - 1] = $value;
            }

            return $normalized;
        }

        return $answers;
    }


    private function normalizeTokens(array $raw): array
    {
        if (! isset($raw['ids'], $raw['o'])) {
            return array_values($raw);
        }

        $tokens = [];
        foreach ($raw['ids'] as $index => $id) {
            $word = $raw['o'][$index] ?? '';
            preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', (string) $word, $matches);

            $tokens[] = [
                'id'     => $id,
                'index'  => (int) $index,
                'word'   => $word,
                'prefix' => $matches[1] ?? '',
                'core'   => $matches[2] ?? $word,
                'suffix' => $matches[3] ?? '',
                'o'      => $word,
            ];
        }

        return $tokens;
    }
}
