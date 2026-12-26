<?php

namespace App\Services\Audio;

use App\Models\AudioSnapshot;

class SnapshotTokenTimingMerger
{
    public function mergeIntoNormalized(array $normalizedTokens, AudioSnapshot $snapshot): array
    {
        $lookup = $this->buildTimingLookup($snapshot->getCachedTokens());
        if ($lookup['by_id'] === [] && $lookup['by_index'] === []) {
            return $normalizedTokens;
        }

        foreach ($normalizedTokens as $index => $token) {
            if (! is_array($token)) {
                continue;
            }

            $timing = $this->resolveTimingForToken($token, $lookup);
            if ($timing === null) {
                continue;
            }

            $normalizedTokens[$index] = $this->applyTiming($token, $timing);
        }

        return $normalizedTokens;
    }

    public function resolveAttemptSnapshot(
        ?string $attemptSnapshotId,
        ?AudioSnapshot $attemptSnapshot,
        ?AudioSnapshot $fallbackSnapshot,
    ): ?AudioSnapshot {
        if ($attemptSnapshotId !== null && $attemptSnapshotId !== '') {
            if ($attemptSnapshot !== null && $attemptSnapshot->id === $attemptSnapshotId) {
                return $attemptSnapshot;
            }

            $loaded = AudioSnapshot::query()->find($attemptSnapshotId);
            if ($loaded instanceof AudioSnapshot) {
                return $loaded;
            }
        }

        return $attemptSnapshot ?? $fallbackSnapshot;
    }

    private function buildTimingLookup(array $snapshotTokens): array
    {
        $byId = [];
        $byIndex = [];

        if (isset($snapshotTokens['ids'], $snapshotTokens['o'])) {
            foreach ($snapshotTokens['ids'] as $index => $id) {
                $row = $this->timingRowFromParts(
                    word: (string) ($snapshotTokens['o'][$index] ?? ''),
                    start: $snapshotTokens['start'][$index] ?? null,
                    end: $snapshotTokens['end'][$index] ?? null,
                    p: $snapshotTokens['p'][$index] ?? null,
                    timingSource: null,
                );
                $byId[(string) $id] = $row;
                $byIndex[(int) $index] = $row;
            }

            return ['by_id' => $byId, 'by_index' => $byIndex];
        }

        if (! is_array($snapshotTokens)) {
            return ['by_id' => [], 'by_index' => []];
        }

        foreach ($snapshotTokens as $index => $token) {
            if (! is_array($token)) {
                continue;
            }

            $row = $this->timingRowFromParts(
                word: (string) ($token['o'] ?? $token['word'] ?? ''),
                start: $token['start'] ?? null,
                end: $token['end'] ?? null,
                p: $token['p'] ?? null,
                timingSource: $token['timing_source'] ?? null,
            );
            $id = (string) ($token['id'] ?? "w_{$index}");
            $byId[$id] = $row;
            $byIndex[(int) $index] = $row;
        }

        return ['by_id' => $byId, 'by_index' => $byIndex];
    }

    private function timingRowFromParts(
        string $word,
        mixed $start,
        mixed $end,
        mixed $p,
        mixed $timingSource,
    ): array {
        $core = $this->extractCore($word);

        return [
            'word' => $word,
            'core' => $core,
            'start' => is_numeric($start) ? (int) $start : null,
            'end' => is_numeric($end) ? (int) $end : null,
            'p' => is_numeric($p) ? (float) $p : null,
            'timing_source' => is_string($timingSource) ? $timingSource : null,
        ];
    }

    private function resolveTimingForToken(array $token, array $lookup): ?array
    {
        $id = (string) ($token['id'] ?? '');
        if ($id !== '' && isset($lookup['by_id'][$id])) {
            $row = $lookup['by_id'][$id];
            if ($this->tokenWordsMatch($token, $row)) {
                return $row;
            }
        }

        $index = $token['index'] ?? null;
        if ($index !== null && isset($lookup['by_index'][(int) $index])) {
            $row = $lookup['by_index'][(int) $index];
            if ($this->tokenWordsMatch($token, $row)) {
                return $row;
            }
        }

        return null;
    }

    private function applyTiming(array $token, array $timing): array
    {
        if ($timing['start'] !== null) {
            $token['start'] = $timing['start'];
        }
        if ($timing['end'] !== null) {
            $token['end'] = $timing['end'];
        }
        if ($timing['p'] !== null) {
            $token['p'] = $timing['p'];
        }
        if (($timing['timing_source'] ?? null) !== null) {
            $token['timing_source'] = $timing['timing_source'];
        }

        return $token;
    }

    private function tokenWordsMatch(array $token, array $timing): bool
    {
        $leftCore = mb_strtolower(trim((string) ($token['core'] ?? $this->extractCore((string) ($token['word'] ?? '')))));
        $rightCore = mb_strtolower(trim((string) ($timing['core'] ?? '')));

        if ($leftCore === '' || $rightCore === '') {
            return false;
        }

        return $leftCore === $rightCore;
    }

    private function extractCore(string $word): string
    {
        preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $word, $matches);

        return trim((string) ($matches[2] ?? $word));
    }
}
