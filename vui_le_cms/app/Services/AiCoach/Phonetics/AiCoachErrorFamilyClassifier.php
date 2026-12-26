<?php

namespace App\Services\AiCoach\Phonetics;

use App\Services\AiCoach\Support\AiCoachLinkingThresholds;

class AiCoachErrorFamilyClassifier
{
    
    public function classify(array $fact): string
    {
        $diffType = (string) ($fact['diff_type'] ?? '');
        $word = mb_strtolower(trim((string) ($fact['word'] ?? '')));
        $actual = mb_strtolower(trim((string) ($fact['actual'] ?? '')));
        $missing = trim((string) ($fact['missing_segment'] ?? ''));
        $focus = (string) ($fact['phonetic_focus'] ?? '');
        $category = (string) ($fact['category'] ?? '');
        $gap = isset($fact['gap_to_next_ms']) && is_numeric($fact['gap_to_next_ms'])
            ? (int) $fact['gap_to_next_ms']
            : null;
        $p = isset($fact['whisper_confidence']) ? (float) $fact['whisper_confidence'] : null;

        if (in_array($diffType, ['typing_slip', 'char_insertion'], true)) {
            return 'typing_slip';
        }

        if ($diffType === 'formatting') {
            return 'formatting';
        }

        if (in_array($category, ['reduced_pronunciation', 'function_word', 'blank_weak_forms'], true)) {
            return 'weak_form';
        }

        if ($diffType === 'suffix_truncation' && $this->isLySpellingSlip($word, $actual, $missing)) {
            return 'spelling_suffix';
        }

        if ($diffType === 'suffix_truncation') {
            $isFinalEd = $this->isPastTenseEdTruncation($word, $actual, $missing, $focus);
            $isFinalConsonant = $this->isFinalConsonantTruncation($word, $actual, $missing, $focus);
            $highP = $p !== null && $p >= (float) config('ai_coach.confidence.high', 0.90);

            if ($highP) {
                if (AiCoachLinkingThresholds::isSeparateGap($gap)) {
                    return 'typing_truncation';
                }
                if (AiCoachLinkingThresholds::isBlurredGap($gap)
                    && in_array($category, ['truncated_typing', 'final_letter_typo', 'spelling'], true)) {
                    return 'typing_truncation';
                }
            }

            if (AiCoachLinkingThresholds::isTightGap($gap)) {
                if ($missing === 'ing' || $focus === 'ing_suffix') {
                    return 'listening_linked_suffix';
                }
                if ($missing === 's' || $focus === 'plural_s') {
                    return 'listening_linked_suffix';
                }
                if ($isFinalEd) {
                    return 'listening_linked_suffix';
                }
                if ($isFinalConsonant) {
                    return 'listening_linked_final';
                }

                return 'listening_linked';
            }
            if (AiCoachLinkingThresholds::isBlurredGap($gap)) {
                return $isFinalConsonant || $isFinalEd ? 'listening_blurred' : 'listening_blurred';
            }
            if ($p !== null && $p >= (float) config('ai_coach.confidence.high', 0.90)) {
                return 'typing_truncation';
            }

            return 'mixed_suffix';
        }

        if (in_array($diffType, ['char_substitution', 'whole_word_substitution'], true)) {
            if ((bool) ($fact['homophone_near'] ?? false) || (bool) ($fact['confusable_phoneme'] ?? false)) {
                return 'homophone_near';
            }

            return ($p !== null && $p >= (float) config('ai_coach.confidence.high', 0.90))
                ? 'typing_substitution'
                : 'listening_substitution';
        }

        if ($diffType === 'missing_word') {
            return 'listening_miss';
        }

        return 'unknown';
    }

    public function resolveListeningVsTyping(array $fact): string
    {
        $family = (string) ($fact['error_family'] ?? $this->classify($fact));

        if (in_array($family, [
            'listening_linked',
            'listening_linked_suffix',
            'listening_linked_final',
            'listening_blurred',
            'weak_form',
            'homophone_near',
            'listening_substitution',
            'listening_miss',
        ], true)) {
            return 'listening';
        }

        if (in_array($family, [
            'typing_slip',
            'typing_truncation',
            'spelling_suffix',
            'formatting',
            'typing_substitution',
        ], true)) {
            return 'typing';
        }

        return app(AiCoachPhoneticFocusService::class)->inferListeningVsTyping(
            isset($fact['whisper_confidence']) ? (float) $fact['whisper_confidence'] : null,
        );
    }

    private function isLySpellingSlip(string $word, string $actual, string $missing): bool
    {
        if ($missing === 'y' || $missing === 'ly') {
            return true;
        }

        return str_ends_with($word, 'ly')
            && str_ends_with($actual, 'l')
            && ! str_ends_with($actual, 'ly');
    }

    private function isPastTenseEdTruncation(string $word, string $actual, string $missing, string $focus): bool
    {
        if ($focus === 'final_ed') {
            return true;
        }

        if ($missing !== 'ed' && $missing !== 'd') {
            return false;
        }

        $wordLower = mb_strtolower($word);
        $actualLower = mb_strtolower($actual);
        if (! str_starts_with($wordLower, $actualLower)) {
            return false;
        }

        $dropLen = mb_strlen($wordLower) - mb_strlen($actualLower);

        return $dropLen === 2 && str_ends_with($wordLower, 'ed') && mb_strlen($actualLower) >= 4;
    }

    private function isFinalConsonantTruncation(string $word, string $actual, string $missing, string $focus): bool
    {
        if ($focus === 'final_consonant') {
            return true;
        }

        if ($this->isPastTenseEdTruncation($word, $actual, $missing, $focus)) {
            return false;
        }

        $wordLower = mb_strtolower($word);
        $actualLower = mb_strtolower($actual);
        if (! str_starts_with($wordLower, $actualLower)) {
            return false;
        }

        $dropLen = mb_strlen($wordLower) - mb_strlen($actualLower);

        return $dropLen === 1
            || ($dropLen === 2 && str_ends_with($wordLower, 'ed') && mb_strlen($actualLower) < 4);
    }
}
