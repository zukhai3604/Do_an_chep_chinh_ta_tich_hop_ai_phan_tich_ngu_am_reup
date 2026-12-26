<?php

namespace App\Services\Audio;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

/**
 * Ngưỡng "nuốt âm" khi quét script — tách function word vs content word.
 * Function word (the, to, of…) chỉ đếm khi p rất thấp; tránh ~40 từ vàng giả.
 */
final class AlignmentConfidenceHelper
{
    private static ?AiCoachPatternDetector $patternDetector = null;

    public static function shouldFlagLowConfidence(string $word, ?float $p): bool
    {
        if ($p === null) {
            return false;
        }

        $normalized = mb_strtolower(trim($word));
        if ($normalized === '') {
            return false;
        }

        self::$patternDetector ??= new AiCoachPatternDetector();

        if (self::$patternDetector->isStrictFunctionWord($normalized)) {
            $threshold = self::$patternDetector->isWeakFormEligible($normalized)
                ? (float) config('ai_coach.confidence.weak_form', 0.55)
                : (float) config('ai_coach.confidence.function_word', 0.65);

            return (float) $p < $threshold;
        }

        return (float) $p < (float) config('ai_coach.confidence.acoustic_low', 0.60);
    }
}
