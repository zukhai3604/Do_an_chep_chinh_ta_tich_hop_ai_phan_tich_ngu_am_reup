<?php

namespace App\Services\AiCoach\Analysis;

use App\Services\Audio\AlignmentConfidenceHelper;

class AiCoachErrorAnalyzer
{
    public function __construct(
        private readonly AiCoachPatternDetector $patternDetector = new AiCoachPatternDetector(),
    ) {}

    public function analyzeErrors(array $answers, array $normalizedTokens, array $positionIndexes): array
    {
        $errorStats = [
            'correct_count' => 0,
            'incorrect_count' => 0,
            'missing_count' => 0,
            'errors' => [],
            'correct_words' => [],
            'error_patterns' => [],
            'severity_distribution' => ['HIGH' => 0, 'MEDIUM' => 0, 'LOW' => 0],
        ];

        foreach ($positionIndexes as $posIdx) {
            $userWord = trim((string) ($answers[$posIdx] ?? ''));
            $token = $normalizedTokens[$posIdx] ?? null;
            $correctWord = $token['core'] ?? $token['word'] ?? '';

            $status = $this->checkWordStatus($userWord, $correctWord);

            if ($status === 'correct' || $status === 'capitalization') {
                $errorStats['correct_count']++;
                $errorStats['correct_words'][] = [
                    'word' => mb_strtolower(trim($correctWord)),
                    'original' => trim($correctWord),
                ];
                continue;
            }

            $pVal = isset($token['p']) ? (float) $token['p'] : null;
            $category = $status === 'missing'
                ? $this->classifyMissingCategory(mb_strtolower(trim($correctWord)), $pVal)
                : $this->classifyError($userWord, $correctWord, $pVal);

            $severity = $status === 'missing'
                ? (($pVal !== null && $pVal < (float) config('ai_coach.confidence.missing_severity_threshold', 0.40)) ? 'LOW' : 'MEDIUM')
                : $this->determineSeverity($category, $correctWord, $pVal);

            $contextPhrase = $this->buildContextPhrase($normalizedTokens, (int) $posIdx);

            $errorStats['errors'][] = [
                'expected' => $correctWord,
                'actual' => $status === 'missing' ? '' : $userWord,
                'status' => $status,
                'token_index' => (int) $posIdx,
                'p' => $pVal,
                'confidence' => $pVal !== null ? round($pVal * 100) . '%' : 'unknown',
                'low_confidence' => AlignmentConfidenceHelper::shouldFlagLowConfidence($correctWord, $pVal),
                'category' => $category,
                'grammar_rule' => $status === 'missing'
                    ? null
                    : $this->patternDetector->detectGrammarRule($userWord, $correctWord, $contextPhrase),
                'severity' => $severity,
                'context_phrase' => $contextPhrase,
                'reason' => $this->buildReason($correctWord, $status === 'missing' ? '' : $userWord, $category, $contextPhrase, $pVal, $status === 'missing'),
            ];

            $errorStats['severity_distribution'][$severity]++;
            if ($status === 'missing') {
                $errorStats['missing_count']++;
            }
            $errorStats['incorrect_count']++;
        }

        $errorStats['listening_patterns'] = $this->patternDetector->detectAllPatterns($errorStats['errors'], 5);
        $errorStats['blank_word_analysis'] = [];
        $errorStats['listening_strengths'] = $this->patternDetector->detectListeningStrengths($errorStats['correct_words']);
        $errorStats['error_patterns'] = array_map(fn (array $p) => [
            'pattern' => $p['title'] ?? '',
            'category' => $p['id'] ?? '',
            'count' => $p['count'] ?? 0,
            'examples' => $p['examples'] ?? [],
        ], $errorStats['listening_patterns']);

        return $errorStats;
    }

    public function getTopErrorsForLLM(array $errors, int $limit = 8): array
    {
        $limit = max(1, min($limit, (int) config('ai_coach.report.max_errors_per_bucket', 10)));
        $patterns = $this->patternDetector->detectAllPatterns($errors, 5);
        $matched = [];
        $seen = [];

        foreach ($patterns as $pattern) {
            if (count($matched) >= $limit) {
                break;
            }
            $fromPattern = $this->errorsMatchingPattern(
                $errors,
                $pattern,
                $limit - count($matched),
            );
            foreach ($fromPattern as $error) {
                $key = mb_strtolower(trim((string) ($error['expected'] ?? '')))
                    . '|' . mb_strtolower(trim((string) ($error['actual'] ?? '')));
                if ($key === '|' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $matched[] = $error;
                if (count($matched) >= $limit) {
                    break 2;
                }
            }
        }

        if ($matched !== []) {
            return $matched;
        }

        $representative = $this->patternDetector->representativeKeyErrors($patterns);
        if ($representative !== []) {
            return array_slice($representative, 0, $limit);
        }

        return array_slice($errors, 0, $limit);
    }

    private function errorsMatchingPattern(array $errors, array $pattern, int $limit): array
    {
        $examples = $pattern['all_examples'] ?? $pattern['examples'] ?? [];
        $pairs = [];
        foreach ($examples as $example) {
            if (preg_match('/^(.+?)\s*→\s*(.+)$/u', (string) $example, $m)) {
                $pairs[] = [
                    'expected' => mb_strtolower(trim($m[1])),
                    'actual' => trim($m[2]) === '(trống)' ? '' : mb_strtolower(trim($m[2])),
                ];
            }
        }

        if ($pairs === []) {
            return [];
        }

        $matched = [];
        foreach ($errors as $error) {
            $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            $actual = mb_strtolower(trim((string) ($error['actual'] ?? '')));
            foreach ($pairs as $pair) {
                if ($expected === $pair['expected'] && $actual === $pair['actual']) {
                    $matched[] = $error;
                    break;
                }
            }
            if (count($matched) >= $limit) {
                break;
            }
        }

        return $matched;
    }

    private function errorPriorityScore(array $error): int
    {
        $score = trim((string) ($error['actual'] ?? '')) !== '' ? 1000 : 0;
        $score += match ($error['severity'] ?? 'MEDIUM') {
            'HIGH' => 100,
            'MEDIUM' => 50,
            default => 10,
        };
        $score += match ($error['category'] ?? '') {
            'vocabulary', 'academic_vocabulary', 'multi_syllable_vocabulary', 'unfamiliar_vocabulary' => 40,
            'grammar' => 35,
            'reduced_pronunciation' => 30,
            'spelling' => 20,
            'missing', 'weak_form', 'function_word' => 5,
            default => 15,
        };

        return $score;
    }

    private function classifyMissingCategory(string $word, ?float $pVal): string
    {
        if ($this->patternDetector->isStrictFunctionWord($word)) {
            return $this->patternDetector->isWeakFormEligible($word) ? 'weak_form' : 'function_word';
        }

        if ($this->patternDetector->classifyMissingVocabularyKey($word) === 'academic_vocabulary') {
            return 'academic_vocabulary';
        }

        if ($this->patternDetector->classifyMissingVocabularyKey($word) === 'multi_syllable_vocabulary') {
            return 'multi_syllable_vocabulary';
        }

        return 'unfamiliar_vocabulary';
    }

    private function isFunctionWord(string $word): bool
    {
        return $this->patternDetector->isStrictFunctionWord($word);
    }

    private function checkWordStatus(string $actual, string $expected): string
    {
        $actual = str_replace(["\u{2019}", "\u{2018}", '`'], "'", trim($actual));
        $expected = str_replace(["\u{2019}", "\u{2018}", '`'], "'", trim($expected));

        if ($actual === '') {
            return 'missing';
        }

        preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $expected, $m);
        $expectedCore = $m[2] ?? $expected;

        if ($actual === $expectedCore) {
            return 'correct';
        }

        if (mb_strtolower($actual) === mb_strtolower($expectedCore)) {
            return 'capitalization';
        }

        return 'wrong';
    }

    private function buildContextPhrase(array $tokens, int $posIdx): string
    {
        $parts = [];
        $start = max(0, $posIdx - 2);
        $end = min(count($tokens) - 1, $posIdx + 2);

        for ($i = $start; $i <= $end; $i++) {
            $core = trim((string) ($tokens[$i]['core'] ?? $tokens[$i]['word'] ?? ''));
            if ($core === '') {
                continue;
            }
            $parts[] = $i === $posIdx ? "[{$core}]" : $core;
        }

        return implode(' ', $parts);
    }

    private function acousticLevel(?float $confidence): string
    {
        if ($confidence === null) {
            return '';
        }

        if ($confidence < 0.4) {
            return 'âm rất yếu/nuốt';
        }
        if ($confidence < 0.6) {
            return 'âm lướt/nhẹ';
        }
        if ($confidence >= 0.85) {
            return 'âm khá rõ';
        }

        return 'âm vừa';
    }

    private function shouldExplainMissing(array $error): bool
    {
        return $this->patternDetector->shouldExplainMissing($error);
    }

    private function buildReason(
        string $expected,
        string $actual,
        string $category,
        string $context,
        ?float $confidence,
        bool $isMissing
    ): string {
        $contextPart = $context !== '' ? " (cụm: \"{$context}\")" : '';

        $baseReason = '';
        if ($isMissing) {
            $baseReason = $this->buildMissingReason($expected, $contextPart, $confidence, $category);
        }

        if ($confidence !== null && $confidence < 0.75) {
            $baseReason .= ' Đoạn này hơi khó nghe — nghe lại cả cụm thử, đừng lo quá nhé!';
        }

        return $baseReason;
    }

    private function buildMissingReason(string $expected, string $contextPart, ?float $confidence, string $category): string
    {
        if (!$this->shouldExplainMissing(['expected' => $expected, 'p' => $confidence])) {
            return "Bạn bỏ trống \"{$expected}\"{$contextPart} — đoạn này nghe khá ổn, có thể do tốc độ gõ hoặc bỏ qua.";
        }

        $word = mb_strtolower($expected);

        if ($category === 'academic_vocabulary' || $this->patternDetector->classifyMissingVocabularyKey($word) === 'academic_vocabulary') {
            return "Bạn bỏ trống \"{$expected}\"{$contextPart}. "
                . "Đây là từ vựng học thuật/chuyên ngành — dài, nhiều âm tiết, ít gặp trong hội thoại thường ngày. "
                . "Não dễ bỏ qua toàn bộ từ khi nghe lần đầu, dù đã nghe thấy một phần âm thanh.";
        }

        if ($category === 'multi_syllable_vocabulary' || $this->patternDetector->classifyMissingVocabularyKey($word) === 'multi_syllable_vocabulary') {
            return "Bạn bỏ trống \"{$expected}\"{$contextPart}. "
                . "Đây là từ dài nhiều âm tiết — khi người bản xứ nói nhanh, các âm tiết phụ thường bị lướt qua.";
        }

        if (str_ends_with($word, 'ed')) {
            return "Bạn bỏ trống \"{$expected}\"{$contextPart}. Đuôi -ed (/t/, /d/, /ɪd/) rất ngắn sau từ trước — âm yếu, tai dễ bỏ qua nếu không nghe theo cụm.";
        }

        if ($this->patternDetector->isWeakFormEligible($word) || $category === 'weak_form') {
            return "Bạn bỏ trống \"{$expected}\"{$contextPart}. Đây là từ ngữ pháp ngắn được phát âm rất nhẹ — thường bị nuốt giữa các từ nội dung khi nghe nhanh.";
        }

        if ($this->patternDetector->isStrictFunctionWord($word) || $category === 'function_word') {
            return "Bạn bỏ trống \"{$expected}\"{$contextPart}. Đây là từ ngữ pháp ngắn — không mang nghĩa độc lập nên người bản xứ phát âm rất nhanh và nhẹ.";
        }

        if ($confidence !== null && $confidence < (float) config('ai_coach.confidence.missing_reason_threshold', 0.45)) {
            return "Bạn bỏ trống \"{$expected}\"{$contextPart} — {$this->acousticLevel($confidence)}, khó tách khi nghe tốc độ thường.";
        }

        return "Bạn bỏ trống \"{$expected}\"{$contextPart}. "
            . "Từ này có thể chưa quen trong vốn từ nghe — đây là lỗi nhận diện, không phải do bạn không biết từ trên giấy.";
    }

    private function classifyError(string $actual, string $expected, ?float $confidence): string
    {
        $expectedLower = mb_strtolower(trim($expected));
        $actualLower = mb_strtolower(trim($actual));

        if ($this->patternDetector->isContractionSpellingError($actualLower, $expectedLower)) {
            return 'contraction_spelling';
        }

        if ($this->patternDetector->isContractionHomophone($actualLower, $expectedLower)) {
            return 'vocabulary';
        }

        if ($this->patternDetector->isTruncatedTyping($actualLower, $expectedLower)) {
            return 'truncated_typing';
        }

        if ($this->patternDetector->isFinalLetterTypo($actualLower, $expectedLower)) {
            return 'final_letter_typo';
        }

        if ($this->isApostropheConfusion($actualLower, $expectedLower)) {
            return 'apostrophe_grammar';
        }

        if ($this->patternDetector->detectGrammarRule($actualLower, $expectedLower) !== null) {
            return 'grammar';
        }

        if ($this->isHomophone($expectedLower, $actualLower)) {
            return 'vocabulary';
        }

        if (levenshtein($expectedLower, $actualLower) <= 2) {
            return 'spelling';
        }

        if ($this->isGrammarVariant($expectedLower, $actualLower)) {
            return 'grammar';
        }

        if ($confidence !== null && $confidence < (float) config('ai_coach.confidence.reduced_pronunciation_threshold', 0.55)) {
            return 'reduced_pronunciation';
        }

        return 'vocabulary';
    }

    private function isApostropheConfusion(string $actual, string $expected): bool
    {
        $pairs = [
            ['its', "it's"], ['your', "you're"], ['their', "they're"],
            ['there', "they're"], ['were', "we're"],
        ];

        foreach ($pairs as [$w1, $w2]) {
            if (($actual === $w1 && $expected === $w2) || ($actual === $w2 && $expected === $w1)) {
                return true;
            }
        }

        return false;
    }

    private function determineSeverity(string $category, string $word, ?float $confidence): string
    {
        $isContent = !$this->isFunctionWord($word);

        if ($category === 'spelling') {
            return 'LOW';
        }

        if (in_array($category, ['final_letter_typo', 'truncated_typing'], true)) {
            return 'MEDIUM';
        }

        if ($category === 'missing' && $isContent && $confidence !== null && $confidence >= 0.8) {
            return 'HIGH';
        }

        if (in_array($category, ['vocabulary', 'grammar'], true) && $isContent) {
            return 'HIGH';
        }

        if ($category === 'missing' && !$isContent) {
            return 'LOW';
        }

        if (in_array($category, ['academic_vocabulary', 'multi_syllable_vocabulary', 'unfamiliar_vocabulary'], true) && $isContent) {
            return 'HIGH';
        }

        return 'MEDIUM';
    }

    private function isGrammarVariant(string $expected, string $actual): bool
    {
        foreach (['s', 'es', 'ed', 'd', 'ing', 'ly'] as $suffix) {
            if ($expected . $suffix === $actual || $actual . $suffix === $expected) {
                return true;
            }
        }

        return false;
    }

    private function isHomophone(string $expected, string $actual): bool
    {
        $sets = config('ai_coach.lexicon.homophone_sets', []);

        foreach ($sets as $set) {
            if (in_array($expected, $set, true) && in_array($actual, $set, true)) {
                return true;
            }
        }

        return false;
    }
}
