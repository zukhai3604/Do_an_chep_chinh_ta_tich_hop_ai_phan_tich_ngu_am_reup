<?php

namespace App\Services\Cloze;

use App\Support\Cloze\ClozeLevel;
use App\Models\Audio;
use App\Models\ClozeAttempt;
use App\Models\ClozeBlankStatistic;
use App\Models\ClozeExercise;

class ClozeBlankStatsRecorder
{

    public function recordAttempt(ClozeAttempt $attempt, bool $force = false): bool
    {
        $attempt->loadMissing('exercise');
        $exercise = $attempt->exercise;

        if (! $exercise) {
            return false;
        }

        if (! $force && $attempt->blank_stats_recorded_at !== null) {
            return false;
        }

        $level = ClozeLevel::normalize($attempt->level ?? null);
        $positionIndexes = $this->sortedBlankTokenIndexes($exercise, $level);

        if ($positionIndexes === []) {
            $this->markRecorded($attempt);

            return false;
        }

        $tokens = $this->tokenList($exercise);
        $wrongIdxs = array_map('intval', $attempt->wrong_indexes ?? []);
        $audioId = $exercise->audio_id;

        foreach ($positionIndexes as $pos => $tokenIdx) {
            $token = $tokens[$tokenIdx] ?? null;
            $correctWord = is_array($token)
                ? ($token['core'] ?? $token['word'] ?? $token['o'] ?? '')
                : (is_string($token) ? $token : '');
            $correctWord = preg_replace('/^[\p{P}\p{S}]*(.*?)[\p{P}\p{S}]*$/u', '$1', (string) $correctWord);

            $isWrong = in_array($pos, $wrongIdxs, true);

            $stat = ClozeBlankStatistic::firstOrNew([
                'cloze_exercise_id' => $exercise->id,
                'blank_index'       => $tokenIdx,
            ], [
                'audio_id'       => $audioId,
                'correct_answer' => $correctWord,
            ]);

            $stat->audio_id       = $audioId;
            $stat->correct_answer = $correctWord;
            $stat->attempt_count  = (int) $stat->attempt_count + 1;

            if ($isWrong) {
                $stat->wrong_count = (int) $stat->wrong_count + 1;
            }

            $stat->success_rate = $stat->attempt_count > 0
                ? round((($stat->attempt_count - $stat->wrong_count) / $stat->attempt_count) * 100, 2)
                : 100.00;

            $stat->save();
        }

        $this->markRecorded($attempt);

        return true;
    }

    public function rebuildForExercise(string $exerciseId, bool $deleteExisting = true): int
    {
        if ($deleteExisting) {
            ClozeBlankStatistic::query()
                ->where('cloze_exercise_id', $exerciseId)
                ->delete();
        }

        ClozeAttempt::query()
            ->where('cloze_exercise_id', $exerciseId)
            ->update(['blank_stats_recorded_at' => null]);

        $processed = 0;

        ClozeAttempt::query()
            ->where('cloze_exercise_id', $exerciseId)
            ->orderBy('created_at')
            ->each(function (ClozeAttempt $attempt) use (&$processed): void {
                if ($this->recordAttempt($attempt, force: true)) {
                    $processed++;
                }
            });

        return $processed;
    }

    public function rebuildForAudio(string $audioId): int
    {
        $audio = Audio::query()->find($audioId);

        if (! $audio) {
            return 0;
        }


        ClozeBlankStatistic::query()->where('audio_id', $audioId)->delete();

        $exercise = $audio->currentPublicClozeExercise();

        if ($exercise) {
            return $this->rebuildForExercise($exercise->id, deleteExisting: false);
        }

        $processed = 0;

        ClozeExercise::query()
            ->where('audio_id', $audioId)
            ->pluck('id')
            ->each(function (string $exerciseId) use (&$processed): void {
                $processed += $this->rebuildForExercise($exerciseId, deleteExisting: false);
            });

        return $processed;
    }


    private function sortedBlankTokenIndexes(ClozeExercise $exercise, string $level): array
    {
        return collect($exercise->blank_map[$level] ?? [])
            ->map(fn ($value) => (int) $value)
            ->sort()
            ->values()
            ->all();
    }


    private function tokenList(ClozeExercise $exercise): array
    {
        $raw = $exercise->frozen_tokens ?? [];

        if (isset($raw['o']) && is_array($raw['o'])) {
            return array_values($raw['o']);
        }

        if (isset($raw[0]) && is_array($raw[0])) {
            return $raw;
        }

        $snapshot = $exercise->audioSnapshot;
        $fallback = $snapshot?->getCachedTokens() ?? [];

        if (isset($fallback['o']) && is_array($fallback['o'])) {
            return array_values($fallback['o']);
        }

        return is_array($raw) ? $raw : [];
    }

    private function markRecorded(ClozeAttempt $attempt): void
    {
        $attempt->forceFill(['blank_stats_recorded_at' => now()])->saveQuietly();
    }
}
