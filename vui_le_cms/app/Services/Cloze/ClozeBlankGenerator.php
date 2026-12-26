<?php

namespace App\Services\Cloze;

class ClozeBlankGenerator
{
    public function generate(array $tokens, int $percentage): array
    {
        $percentage = max(1, min(100, $percentage));
        $lines = $this->tokenizeIntoLines($tokens);

        if (empty($lines)) return [];

        $eligibleIds = [];
        foreach ($lines as $lineIndex => $lineTokens) {
            $lastIndex = count($lineTokens) - 1;
            foreach ($lineTokens as $wordIndex => $token) {
                $word = $token['core'] ?? '';

                if ($percentage <= 50 && ($wordIndex === 0 || $wordIndex === $lastIndex)) continue;

                $normalized = $this->normalizeWord($word);
                if ($normalized === '' || mb_strlen($normalized) <= 2 || preg_match('/^\d+$/', $normalized)) continue;
                if (mb_strtoupper($normalized) === $normalized && mb_strlen($normalized) > 1) continue;
                if (ctype_upper(mb_substr($normalized, 0, 1))) continue;

                $eligibleIds[] = $token['id'] ?? null;
            }
        }

        $eligibleIds = array_filter($eligibleIds);
        if (empty($eligibleIds)) return [];

        $targetCount = (int) ceil(count($eligibleIds) * ($percentage / 100));
        $targetCount = min($targetCount, count($eligibleIds));

        shuffle($eligibleIds);
        $selected = array_slice($eligibleIds, 0, $targetCount);

        return array_values(array_unique($selected));
    }

    public function deriveIndexes(array $blankMap, array $tokens): array
    {
        if (empty($blankMap)) return [];

        $idToIdxMap = [];
        foreach ($tokens as $index => $token) {
            if (isset($token['id'])) {
                $idToIdxMap[$token['id']] = $index;
            }
        }

        $indexes = [];
        foreach ($blankMap as $item) {
            if (is_numeric($item)) {
                $indexes[] = (int) $item;
            }
            elseif (is_string($item) && isset($idToIdxMap[$item])) {
                $indexes[] = (int) $idToIdxMap[$item];
            }
        }

        sort($indexes);
        return array_values(array_unique($indexes));
    }

    public function deriveWordIds(array $blankMap, array $tokens): array
    {
        if (empty($blankMap)) return [];

        $wordIds = [];
        foreach ($blankMap as $item) {
            if (is_string($item) && str_starts_with($item, 'w_')) {
                $wordIds[] = $item;
            } elseif (is_numeric($item) && isset($tokens[(int)$item])) {
                $wordIds[] = $tokens[(int)$item]['id'];
            }
        }

        return array_values(array_unique(array_filter($wordIds)));
    }

    private function tokenizeIntoLines(array $tokens): array
    {
        $lines = [];
        $currentLine = [];
        foreach ($tokens as $token) {
            $text = $token['word'] ?? '';
            if (str_contains($text, "\n")) {
                if (!empty($currentLine)) { $lines[] = $currentLine; $currentLine = []; }
                continue;
            }
            $currentLine[] = $token;
        }
        if (!empty($currentLine)) $lines[] = $currentLine;
        return $lines;
    }

    private function normalizeWord(string $word): string
    {
        return trim(preg_replace('/^[\p{P}\p{S}]+|[\p{P}\p{S}]+$/u', '', $word));
    }
}
