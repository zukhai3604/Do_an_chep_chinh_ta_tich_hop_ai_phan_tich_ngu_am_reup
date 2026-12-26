<?php

namespace App\Services\Cloze;


class ClozeAnswerResolver
{

    public static function resolve(array $answers, array $positionIndexes): array
    {
        if ($positionIndexes === []) {
            return [];
        }

        $normalized = [];
        foreach ($answers as $key => $value) {
            $numKey = $key;
            if (is_string($key) && preg_match('/^w_(\d+)$/', $key, $m)) {
                $numKey = (int) $m[1];
            }
            if (is_int($numKey) || (is_string($numKey) && ctype_digit($numKey))) {
                $normalized[(int) $numKey] = trim((string) $value);
            }
        }

        $isTokenIndexed = false;
        foreach (array_keys($normalized) as $key) {
            if (in_array($key, $positionIndexes, true)) {
                $isTokenIndexed = true;
                break;
            }
        }

        $resolved = [];
        foreach ($positionIndexes as $pos => $tokenIdx) {
            $tokenIdx = (int) $tokenIdx;
            $resolved[$tokenIdx] = $isTokenIndexed
                ? ($normalized[$tokenIdx] ?? '')
                : ($normalized[$pos] ?? '');
        }

        return $resolved;
    }
}
