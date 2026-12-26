<?php

namespace App\Services\AiCoach\Phonetics;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;
use App\Services\AiCoach\Support\AiCoachLinkingThresholds;

class AiCoachPronunciationAnalysisGate
{
    
    private const TYPING_FAMILIES = [
        'typing_slip',
        'typing_truncation',
        'spelling_suffix',
        'typing_substitution',
        'formatting',
    ];

    private const LISTENING_FAMILIES = [
        'listening_linked',
        'listening_linked_suffix',
        'listening_linked_final',
        'listening_blurred',
        'weak_form',
        'homophone_near',
        'listening_substitution',
        'listening_miss',
        'mixed_suffix',
    ];

    public function __construct(
        private readonly AiCoachPhoneticFocusService $phoneticFocus,
        private readonly AiCoachPatternDetector $patternDetector,
    ) {}

    public function isEligible(array $item): bool
    {
        if ($this->phoneticFocus->isExcludedFromPhoneticAnalysis([
            'expected' => $item['word'] ?? $item['expected'] ?? '',
            'category' => $item['category'] ?? 'unknown',
        ])) {
            return false;
        }

        $actual = trim((string) ($item['actual'] ?? ''));
        if ($actual === '' || $actual === '(trống)') {
            return false;
        }

        $lvt = (string) ($item['listening_vs_typing'] ?? 'unknown');

        if ($lvt === 'typing') {
            return false;
        }

        if ($lvt === 'listening') {
            return true;
        }

        if ($lvt === 'mixed') {
            return $this->hasListeningEvidence($item);
        }

        return $this->hasListeningEvidence($item);
    }

    public function isTypingDominant(array $item): bool
    {
        $family = (string) ($item['error_family'] ?? '');
        if (in_array($family, self::TYPING_FAMILIES, true)) {
            return true;
        }

        $diffType = (string) ($item['diff_type'] ?? '');
        if (in_array($diffType, ['typing_slip', 'char_insertion'], true)) {
            return true;
        }

        $category = (string) ($item['category'] ?? '');
        if ($this->patternDetector->isTypingOnlyCategory($category)) {
            $p = $this->resolveWhisperP($item);
            $high = (float) config('ai_coach.confidence.high', 0.90);

            return $p === null || $p >= $high;
        }

        return false;
    }

    public function hasListeningEvidence(array $item): bool
    {
        $family = (string) ($item['error_family'] ?? '');
        if (in_array($family, self::LISTENING_FAMILIES, true)) {
            return true;
        }

        if (trim((string) ($item['missing_phoneme'] ?? '')) !== '') {
            return true;
        }

        foreach (['sentence_linking_note', 'connected_speech_hint', 'ipa_linking_phrase'] as $field) {
            if (trim((string) ($item[$field] ?? '')) !== '') {
                return true;
            }
        }

        $gap = isset($item['gap_to_next_ms']) && is_numeric($item['gap_to_next_ms'])
            ? (int) $item['gap_to_next_ms']
            : null;
        if (AiCoachLinkingThresholds::isTightGap($gap) || AiCoachLinkingThresholds::isBlurredGap($gap)) {
            return true;
        }

        $p = $this->resolveWhisperP($item);
        if ($p !== null && $p < (float) config('ai_coach.confidence.high', 0.90)) {
            return true;
        }

        if ((bool) ($item['homophone_near'] ?? false) || (bool) ($item['confusable_phoneme'] ?? false)) {
            return true;
        }

        return false;
    }

    public function isTypingLearnerCopy(string $text): bool
    {
        $text = mb_strtolower(trim($text));
        if ($text === '') {
            return false;
        }

        $patterns = config('ai_coach.report.typing_copy_patterns', [
            'bạn gõ thiếu',
            'gõ thiếu chữ',
            'gõ nhầm',
            'viết sai chính tả',
            'bấm thiếu',
            'đánh máy',
            'hay gõ nhầm phím',
            'không phải do nghe kém',
            'lỗi này thường do gõ',
            'chủ yếu là gõ',
            'gõ/chính tả',
            'rà lại đuôi từ trước khi nộp',
        ]);

        foreach ($patterns as $needle) {
            if (is_string($needle) && $needle !== '' && str_contains($text, mb_strtolower($needle))) {
                return true;
            }
        }

        return false;
    }

    private function resolveWhisperP(array $item): ?float
    {
        foreach (['whisper_confidence', 'whisper_p', 'p'] as $key) {
            if (isset($item[$key]) && is_numeric($item[$key])) {
                return (float) $item[$key];
            }
        }

        return null;
    }
}
