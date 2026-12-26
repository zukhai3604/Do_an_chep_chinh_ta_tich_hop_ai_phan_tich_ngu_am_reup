<?php

namespace App\Services\AiCoach\Support;

use App\Models\AudioSnapshot;
use App\Services\Audio\SnapshotTokenTimingMerger;

class AiCoachAttemptTokenNormalizer
{
    public function __construct(
        private readonly SnapshotTokenTimingMerger $timingMerger,
    ) {}

    public function resolveSnapshot(
        ?string $attemptSnapshotId,
        ?AudioSnapshot $attemptSnapshot,
        ?AudioSnapshot $fallbackSnapshot,
    ): ?AudioSnapshot {
        return $this->timingMerger->resolveAttemptSnapshot(
            $attemptSnapshotId,
            $attemptSnapshot,
            $fallbackSnapshot,
        );
    }

    public function normalizeFromExercise(mixed $exercise, AudioSnapshot $snapshot): array
    {
        $rawTokens = $exercise->frozen_tokens ?? $snapshot->getCachedTokens();

        return $this->timingMerger->mergeIntoNormalized(
            $this->normalizeRaw($rawTokens),
            $snapshot,
        );
    }

    public function normalizeRaw(array $rawTokens): array
    {
        $normalized = [];

        if (isset($rawTokens['ids'], $rawTokens['o'])) {
            foreach ($rawTokens['ids'] as $index => $id) {
                $word = $rawTokens['o'][$index] ?? '';
                preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $word, $m);
                $normalized[] = [
                    'id' => $id,
                    'index' => $index,
                    'word' => $word,
                    'core' => $m[2] ?? $word,
                    'p' => $rawTokens['p'][$index] ?? null,
                    'start' => $rawTokens['start'][$index] ?? null,
                    'end' => $rawTokens['end'][$index] ?? null,
                ];
            }

            return $normalized;
        }

        foreach ($rawTokens as $index => $t) {
            if (! is_array($t)) {
                continue;
            }
            $word = $t['word'] ?? $t['o'] ?? '';
            preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $word, $m);
            $normalized[] = [
                'id' => $t['id'] ?? "w_$index",
                'index' => (int) ($t['index'] ?? $index),
                'word' => $word,
                'core' => $m[2] ?? $word,
                'p' => $t['p'] ?? null,
                'start' => $t['start'] ?? null,
                'end' => $t['end'] ?? null,
            ];
        }

        return $normalized;
    }
}
