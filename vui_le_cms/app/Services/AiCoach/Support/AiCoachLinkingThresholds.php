<?php

namespace App\Services\AiCoach\Support;

final class AiCoachLinkingThresholds
{
    public static function gapTightMs(): int
    {
        return max(1, (int) config('ai_coach.linking.gap_tight_ms', 50));
    }

    public static function gapBlurredMaxMs(): int
    {
        return max(self::gapTightMs() + 1, (int) config('ai_coach.linking.gap_blurred_max_ms', 150));
    }

    public static function isTightGap(?int $gapMs): bool
    {
        return $gapMs !== null && $gapMs < self::gapTightMs();
    }

    public static function isBlurredGap(?int $gapMs): bool
    {
        return $gapMs !== null && $gapMs >= self::gapTightMs() && $gapMs < self::gapBlurredMaxMs();
    }

    public static function isSeparateGap(?int $gapMs): bool
    {
        return $gapMs === null || $gapMs >= self::gapBlurredMaxMs();
    }

    public static function weakFormWords(): array
    {
        $words = config('ai_coach.lexicon.weak_forms', []);

        return is_array($words) ? $words : [];
    }

    public static function isWeakFormWord(string $word): bool
    {
        return in_array(mb_strtolower(trim($word)), self::weakFormWords(), true);
    }
}
