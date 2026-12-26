<?php

namespace App\Services\AiCoach\Support;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

class AiCoachRuleExplanationService
{
    private const INDEFINITE_PRONOUNS = [
        'something', 'anything', 'everything', 'nothing',
    ];

    private const AUXILIARY_VERBS = [
        'is', 'am', 'are', 'was', 'were', 'have', 'has', 'had', 'do', 'does', 'did',
    ];

    public function __construct(
        private readonly AiCoachPatternDetector $patternDetector,
    ) {}

    public function generateFromCandidate(array $candidate): array
    {
        $word = trim((string) ($candidate['word'] ?? ''));
        $actual = trim((string) ($candidate['actual'] ?? ''));
        $context = trim((string) ($candidate['context'] ?? $candidate['context_phrase'] ?? ''));
        $category = (string) ($candidate['category'] ?? 'unknown');

        if ($actual === '(trống)') {
            $actual = '';
        }

        $classification = $this->classify($word, $actual, $context, $category);
        $ctxSuffix = $context !== '' ? " (cụm: \"{$context}\")" : '';

        return [
            'error_type' => $classification['type'],
            'reason' => $this->buildReason($classification, $word, $actual, $ctxSuffix),
            'grammar_note' => $this->buildGrammarNote($classification, $word, $actual, $context),
            'note' => $this->buildListeningHint($classification, $word, $actual, $context),
        ];
    }

    private function classify(string $expected, string $actual, string $context, string $category): array
    {
        $expectedLower = mb_strtolower($expected);
        $actualLower = mb_strtolower($actual);
        $grammarRule = $actual !== ''
            ? $this->patternDetector->detectGrammarRule($actual, $expected, $context)
            : null;

        if ($actual === '') {
            return [
                'type' => 'missing',
                'grammar_rule' => $grammarRule,
                'missing' => '',
                'suffix_kind' => '',
            ];
        }

        if ($this->isAuxiliaryTruncation($expectedLower, $actualLower, $grammarRule)) {
            return [
                'type' => 'auxiliary_truncation',
                'grammar_rule' => $grammarRule,
                'missing' => mb_substr($expectedLower, mb_strlen($actualLower)),
                'suffix_kind' => 'auxiliary',
            ];
        }

        if ($this->patternDetector->isTruncatedTyping($actualLower, $expectedLower)) {
            $missing = mb_substr($expectedLower, mb_strlen($actualLower));
            $grammarRule = $grammarRule ?? $this->inferTruncationGrammarRule($expectedLower, $actualLower, $missing);

            return [
                'type' => 'truncated_typing',
                'grammar_rule' => $grammarRule,
                'missing' => $missing,
                'suffix_kind' => $this->suffixKind($missing, $grammarRule, $expectedLower),
            ];
        }

        if ($grammarRule === 'plural_s') {
            return [
                'type' => 'plural_missing_s',
                'grammar_rule' => $grammarRule,
                'missing' => 's',
                'suffix_kind' => 'plural_s',
            ];
        }

        if ($grammarRule === 'past_ed') {
            return [
                'type' => 'past_ed_missing',
                'grammar_rule' => $grammarRule,
                'missing' => 'ed',
                'suffix_kind' => 'past_ed',
            ];
        }

        if ($grammarRule === 'present_participle') {
            return [
                'type' => 'missing_ing',
                'grammar_rule' => $grammarRule,
                'missing' => 'ing',
                'suffix_kind' => 'present_participle',
            ];
        }

        if ($grammarRule === 'third_person_s') {
            return [
                'type' => 'third_person_s',
                'grammar_rule' => $grammarRule,
                'missing' => 's',
                'suffix_kind' => 'third_person_s',
            ];
        }

        if (in_array($category, ['reduced_pronunciation', 'function_word'], true)) {
            return [
                'type' => 'reduced_pronunciation',
                'grammar_rule' => $grammarRule,
                'missing' => '',
                'suffix_kind' => '',
            ];
        }

        return [
            'type' => 'near_sound',
            'grammar_rule' => $grammarRule,
            'missing' => '',
            'suffix_kind' => '',
        ];
    }

    private function isAuxiliaryTruncation(string $expected, string $actual, ?string $grammarRule): bool
    {
        if (! in_array($expected, self::AUXILIARY_VERBS, true)) {
            return false;
        }

        if ($actual === '' || ! str_starts_with($expected, $actual)) {
            return false;
        }

        return $grammarRule !== null && str_starts_with($grammarRule, 'auxiliary_');
    }

    private function inferTruncationGrammarRule(string $expected, string $actual, string $missing): ?string
    {
        if ($missing === 'ing' || str_ends_with($missing, 'ing')) {
            return 'present_participle';
        }

        if (preg_match('/^(.+)(ed)$/', $expected, $matches) && ($matches[1] === $actual || rtrim($matches[1], 'e') === $actual)) {
            return 'past_ed';
        }

        if (preg_match('/^(.+)(s)$/', $expected, $matches)
            && $matches[1] === $actual
            && ! in_array($expected, ['was', 'has', 'is', 'does', 'as', 'this', 'thus', 'yes', 'us'], true)) {
            return 'plural_s';
        }

        return null;
    }

    private function suffixKind(string $missing, ?string $grammarRule, string $expected): string
    {
        if ($grammarRule === 'plural_s') {
            return 'plural_s';
        }
        if ($grammarRule === 'past_ed') {
            return 'past_ed';
        }
        if ($grammarRule === 'present_participle' || $missing === 'ing' || str_ends_with($missing, 'ing')) {
            return 'truncated_ing';
        }
        if ($grammarRule === 'third_person_s') {
            return 'third_person_s';
        }

        return 'truncated_chars';
    }

    private function buildReason(array $classification, string $word, string $actual, string $ctxSuffix): string
    {
        if ($actual === '') {
            return "Bạn bỏ trống \"{$word}\"{$ctxSuffix} — âm có thể bị lướt khi nghe nhanh.";
        }

        return match ($classification['type']) {
            'auxiliary_truncation' => "Bạn gõ \"{$actual}\" thiếu chữ cuối của \"{$word}\"{$ctxSuffix}. Đây là lỗi chép/gõ thiếu ký tự, không phải thêm đuôi -s số nhiều.",
            'truncated_typing' => $this->buildTruncatedReason($classification, $word, $actual, $ctxSuffix),
            'plural_missing_s' => "Bạn gõ \"{$actual}\" thiếu hậu tố số nhiều \"-s\" của \"{$word}\"{$ctxSuffix}.",
            'past_ed_missing' => "Bạn gõ \"{$actual}\" thiếu đuôi quá khứ \"-ed\" của \"{$word}\"{$ctxSuffix}.",
            'missing_ing' => "Bạn gõ \"{$actual}\" thiếu phần cuối của \"{$word}\"{$ctxSuffix}.",
            'third_person_s' => "Bạn gõ \"{$actual}\" thiếu đuôi -s ngôi thứ ba số ít của \"{$word}\"{$ctxSuffix}.",
            'reduced_pronunciation' => "Bạn gõ \"{$actual}\" thay vì \"{$word}\"{$ctxSuffix} — âm có thể bị nuốt khi nói nhanh.",
            default => "Bạn cần \"{$word}\" nhưng đã gõ \"{$actual}\"{$ctxSuffix}.",
        };
    }

    private function buildTruncatedReason(array $classification, string $word, string $actual, string $ctxSuffix): string
    {
        $missing = $classification['missing'];
        if ($missing !== '') {
            return "Bạn gõ \"{$actual}\" thiếu \"{$missing}\" ở cuối từ \"{$word}\"{$ctxSuffix}.";
        }

        return "Bạn gõ \"{$actual}\" — thiếu phần cuối của \"{$word}\"{$ctxSuffix}.";
    }

    private function buildGrammarNote(array $classification, string $word, string $actual, string $context): string
    {
        $wordLower = mb_strtolower($word);

        if (in_array($wordLower, self::INDEFINITE_PRONOUNS, true)
            && in_array($classification['type'], ['truncated_typing', 'near_sound'], true)) {
            return "Đây là lỗi gõ thiếu ký tự cuối — {$word} là một từ hoàn chỉnh, không tách thành some + thing.";
        }

        return match ($classification['type']) {
            'auxiliary_truncation' => match ($wordLower) {
                'was' => 'was là động từ tobe ở thì quá khứ — bạn cần gõ đủ cả từ was.',
                'has' => 'has là trợ động từ hiện tại hoàn thành (has + V3).',
                'have' => 'have là trợ động từ hiện tại hoàn thành (have + V3).',
                'is' => 'is là động từ tobe ngôi thứ ba số ít.',
                'does' => 'does là trợ động từ nhấn mạnh ở thì hiện tại đơn.',
                default => "\"{$word}\" là trợ động từ — gõ đủ cả từ, không cắt chữ cuối.",
            },
            'plural_missing_s' => "\"{$word}\" là danh từ số nhiều — cần đuôi -s hoặc -es.",
            'past_ed_missing' => "Từ \"{$word}\" là dạng quá khứ — cần đuôi -ed.",
            'third_person_s' => "Từ \"{$word}\" là ngôi thứ ba số ít — cần đuôi -s.",
            'truncated_typing' => $this->buildTruncatedGrammar($classification, $word, $context),
            'missing_ing' => $this->buildIngGrammar($word, $context),
            'reduced_pronunciation' => "\"{$word}\" là hư từ/âm yếu — dễ bị lướt trong câu nói nhanh.",
            'missing' => '',
            default => '',
        };
    }

    private function buildTruncatedGrammar(array $classification, string $word, string $context): string
    {
        $wordLower = mb_strtolower($word);

        if (in_array($wordLower, self::INDEFINITE_PRONOUNS, true)) {
            return '';
        }

        return match ($classification['suffix_kind']) {
            'plural_s' => "\"{$word}\" là danh từ số nhiều — cần đuôi -s hoặc -es.",
            'past_ed' => "\"{$word}\" là dạng quá khứ — cần đuôi -ed.",
            'truncated_ing' => $this->buildIngGrammar($word, $context),
            'third_person_s' => "\"{$word}\" là ngôi thứ ba số ít — cần đuôi -s.",
            default => 'Đây là lỗi gõ thiếu phần cuối từ — kiểm tra lại trước khi nộp.',
        };
    }

    private function buildIngGrammar(string $word, string $context): string
    {
        $wordLower = mb_strtolower($word);
        $ctx = mb_strtolower($context);

        if (in_array($wordLower, self::INDEFINITE_PRONOUNS, true)) {
            return '';
        }

        if (preg_match('/\b(be|been|being)\b/u', $ctx) || preg_match('/\bis\s+' . preg_quote($wordLower, '/') . '\b/u', $ctx)) {
            return "\"{$word}\" có đuôi -ing (dạng tính từ/V-ing) — gõ đủ cả từ, không cắt đuôi.";
        }

        if ($this->patternDetector->detectClausePattern($context) === 'present_perfect') {
            return "\"{$word}\" có đuôi -ing trong cụm thì hiện tại hoàn thành — gõ đủ đuôi -ing.";
        }

        if (str_ends_with($wordLower, 'ing')) {
            return "\"{$word}\" kết thúc bằng -ing — đây là dạng từ có sẵn đuôi -ing, không phải ghép từ khác.";
        }

        return "\"{$word}\" cần đuôi -ing — gõ đủ phần cuối từ.";
    }

    private function buildListeningHint(array $classification, string $word, string $actual, string $context): string
    {
        if ($actual === '') {
            return "Nghe lại chậm đoạn có \"{$word}\" và đếm âm tiết.";
        }

        return match ($classification['type']) {
            'auxiliary_truncation' => match (mb_strtolower($word)) {
                'was' => 'Âm /z/ cuối was rất nhẹ — nhưng lần này bạn chủ yếu gõ thiếu chữ s.',
                'has' => 'Âm /z/ cuối has dính từ sau (has + V3) — dễ nghe như chỉ còn /hæ/.',
                default => "Âm cuối của \"{$word}\" rất nhẹ khi nói nhanh.",
            },
            'plural_missing_s' => 'Âm /s/ hoặc /z/ cuối từ số nhiều rất nhẹ — nghe lại phần đuôi cụm từ.',
            'past_ed_missing' => 'Đuôi -ed (/t/, /d/, /ɪd/) rất ngắn sau động từ — nghe lại chậm phần cuối.',
            'truncated_typing', 'missing_ing' => $this->buildTruncatedListeningHint($classification, $word),
            'third_person_s' => 'Đuôi -s ngôi thứ ba rất nhẹ — tập trung nghe âm cuối.',
            'reduced_pronunciation' => "Âm \"{$word}\" bị nuốt/nối trong câu — nghe lại ở 0.75x.",
            default => "Nghe lại chậm để so sánh \"{$word}\" với \"{$actual}\".",
        };
    }

    private function buildTruncatedListeningHint(array $classification, string $word): string
    {
        if (in_array(mb_strtolower($word), self::INDEFINITE_PRONOUNS, true)) {
            return "Từ \"{$word}\" là một từ đơn — lần này bạn gõ thiếu phần cuối, không phải nghe nhầm some + thing.";
        }

        return match ($classification['suffix_kind']) {
            'plural_s' => 'Âm /s/ cuối thường rất nhẹ khi nói nhanh.',
            'truncated_ing' => 'Đuôi -ing (/ɪŋ/) dính âm trước — nhưng lần này chủ yếu là gõ thiếu ký tự cuối.',
            'past_ed' => 'Đuôi -ed rất ngắn — nghe lại phần cuối động từ.',
            default => "Kiểm tra phần cuối của \"{$word}\" trước khi nộp.",
        };
    }
}
