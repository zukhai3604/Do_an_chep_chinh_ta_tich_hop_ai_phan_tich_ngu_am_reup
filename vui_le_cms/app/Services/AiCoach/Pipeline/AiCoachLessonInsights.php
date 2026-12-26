<?php

namespace App\Services\AiCoach\Pipeline;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

class AiCoachLessonInsights
{
    public function __construct(
        private readonly AiCoachPatternDetector $patternDetector,
        private readonly AiCoachLearningValue $learningValueService,
    ) {}

    public function enrichFeedback(
        array $feedback,
        array $errorStats,
        array $tokens,
        array $positionIndexes,
        float $accuracy,
    ): array {
        $errors = $errorStats['errors'] ?? [];

        if ($errors === []) {
            return $feedback;
        }

        $patterns = $this->resolvePatterns($feedback, $errorStats, $errors);
        $feedback['listening_patterns'] = $patterns;

        if ($this->listIsEmpty($feedback['key_errors'] ?? null)) {
            $typedErrors = $this->buildTypedErrors($errors, (int) config('ai_coach.report.max_errors_per_bucket', 10));
            $feedback['key_errors'] = $typedErrors;
            $feedback['misheard_analysis'] = $typedErrors;
        } elseif ($this->listIsEmpty($feedback['misheard_analysis'] ?? null)) {
            $feedback['misheard_analysis'] = $feedback['key_errors'];
        }

        if ($this->listIsEmpty($feedback['blank_word_analysis'] ?? null)) {
            $feedback['blank_word_analysis'] = $this->buildBlankWordAnalysis($errors, 6);
        }

        $learning = $this->learningValueService->buildLearningSections(
            $tokens,
            $errors,
            $patterns,
            $errorStats['correct_words'] ?? [],
            $positionIndexes,
            $accuracy
        );

        $feedback['vocabulary_highlights'] = $this->resolveLearningSection(
            $feedback['vocabulary_highlights'] ?? [],
            $learning['vocabulary_highlights'] ?? [],
            $tokens,
            'vocabulary',
        );

        foreach (['grammar_highlights'] as $key) {
            $feedback[$key] = $this->resolveLearningSection(
                $feedback[$key] ?? [],
                $learning[$key] ?? [],
                $tokens,
                $key,
            );
        }

        $feedback['sentence_patterns'] = [];

        $codeStrengths = $errorStats['listening_strengths']
            ?? $this->patternDetector->detectListeningStrengths($errorStats['correct_words'] ?? []);
        $feedback['strengths'] = $this->mergeStrengths($feedback['strengths'] ?? [], $codeStrengths);

        if ($this->listIsEmpty($feedback['practice_plan'] ?? null)) {
            $feedback['practice_plan'] = $this->mergePracticePlan(
                [],
                $patterns,
                $feedback['blank_word_analysis'] ?? [],
            );
        } else {
            $feedback['practice_plan'] = array_slice(
                array_values(array_filter(
                    array_map('trim', $feedback['practice_plan']),
                    fn (string $step) => $step !== '' && ! $this->isGenericPracticeStep($step),
                )),
                0,
                3,
            );
        }

        $feedback['sentence_patterns'] = [];
        $feedback['learning_recommendation'] = '';

        return $feedback;
    }

    private function resolveLearningSection(
        array $fromLlm,
        array $fromCode,
        array $tokens,
        string $kind,
    ): array {
        $fromLlm = $this->filterLearningSectionToTranscript(
            is_array($fromLlm) ? array_values(array_filter($fromLlm, 'is_array')) : [],
            $tokens,
            $kind,
        );

        if ($fromLlm !== []) {
            return $fromLlm;
        }

        return $this->filterLearningSectionToTranscript(
            is_array($fromCode) ? array_values(array_filter($fromCode, 'is_array')) : [],
            $tokens,
            $kind,
        );
    }

    private function filterLearningSectionToTranscript(array $items, array $tokens, string $kind): array
    {
        $blob = $this->transcriptBlob($tokens);
        $filtered = [];

        foreach ($items as $item) {
            if ($kind === 'vocabulary') {
                $word = mb_strtolower(trim((string) ($item['word'] ?? '')));
                if ($word === '' || ! $this->wordInTranscript($word, $blob)) {
                    continue;
                }
                if (trim((string) ($item['meaning'] ?? '')) === '') {
                    continue;
                }
            } else {
                if ($kind === 'grammar_highlights' && ! $this->shouldIncludeGrammarHighlight($item)) {
                    continue;
                }
                $example = trim((string) ($item['example_in_audio'] ?? ''));
                if ($example === '' || ! $this->phraseInTranscript($example, $blob)) {
                    continue;
                }
            }

            $filtered[] = $item;
        }

        $limit = $kind === 'vocabulary' ? 5 : ($kind === 'grammar_highlights' ? 3 : 4);

        return array_slice($filtered, 0, $limit);
    }

    private function shouldIncludeGrammarHighlight(array $item): bool
    {
        if (($item['linked_to_error'] ?? false) !== true) {
            return false;
        }

        if (trim((string) ($item['error_link_note'] ?? '')) === '') {
            return false;
        }

        $formula = trim((string) ($item['formula'] ?? ''));
        if ($formula === '' || $this->isWeakGrammarFormula($formula)) {
            return false;
        }

        return ! $this->isGenericGrammarHighlight($item);
    }

    private function isGenericGrammarHighlight(array $item): bool
    {
        $title = mb_strtolower(trim((string) ($item['title'] ?? '')));
        $linkNote = trim((string) ($item['error_link_note'] ?? ''));
        $genericNeedles = [
            'passive voice',
            'present perfect',
            'present continuous',
            'past tense',
            'past simple',
            'modal verb',
            'contraction',
            'bị động',
            'hiện tại hoàn thành',
            'hiện tại tiếp diễn',
        ];

        $titleIsGeneric = false;
        foreach ($genericNeedles as $needle) {
            if (str_contains($title, $needle)) {
                $titleIsGeneric = true;
                break;
            }
        }

        if (! $titleIsGeneric) {
            return false;
        }

        if ($linkNote !== '') {
            return false;
        }

        return true;
    }

    private function isWeakGrammarFormula(string $formula): bool
    {
        $formula = mb_strtolower(trim($formula));
        if ($formula === '' || mb_strlen($formula) < 4) {
            return true;
        }

        if (preg_match('/^-?(ing|ed)\b/u', $formula) === 1) {
            return true;
        }

        if (str_contains($formula, 'quá trình') && str_contains($formula, 'quá khứ')) {
            return true;
        }

        return preg_match('/^(?:-ing|-ed|ing|ed)\s*[\(,]/u', $formula) === 1;
    }

    private function transcriptBlob(array $tokens): string
    {
        $parts = [];
        foreach ($tokens as $token) {
            if (! is_array($token)) {
                continue;
            }
            $core = trim((string) ($token['core'] ?? ''));
            if ($core === '' || $core === "\n") {
                continue;
            }
            $parts[] = mb_strtolower($core);
        }

        return preg_replace('/\s+/u', ' ', implode(' ', $parts)) ?? '';
    }

    private function wordInTranscript(string $word, string $blob): bool
    {
        $word = mb_strtolower(trim($word));
        if ($word === '') {
            return false;
        }

        return preg_match('/\b' . preg_quote($word, '/') . '\b/u', $blob) === 1;
    }

    private function phraseInTranscript(string $phrase, string $blob): bool
    {
        $phrase = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $phrase) ?? $phrase));
        if ($phrase === '') {
            return false;
        }

        if (str_contains($blob, $phrase)) {
            return true;
        }

        $stripped = preg_replace('/[^\p{L}\p{N}\s]/u', '', $phrase) ?? $phrase;

        return $stripped !== '' && str_contains($blob, trim($stripped));
    }

    private function mergeStrengths(array $aiStrengths, array $codeStrengths): array
    {
        $merged = [];

        foreach ($aiStrengths as $line) {
            $line = trim($line);
            $line = $this->formatWordListAsStrength($line);

            if ($line === '' || $this->isShallowStrength($line)) {
                continue;
            }
            if ($this->isRedundantStrengthLine($line, $merged)) {
                continue;
            }
            if (! in_array($line, $merged, true)) {
                $merged[] = $line;
            }
        }

        foreach ($codeStrengths as $line) {
            $line = trim($line);
            if ($line === '' || $this->isShallowStrength($line)) {
                continue;
            }
            if ($this->isRedundantStrengthLine($line, $merged)) {
                continue;
            }
            $maxItems = (int) config('ai_coach.strengths.max_items', 3);
            if (! in_array($line, $merged, true) && count($merged) < $maxItems) {
                $merged[] = $line;
            }
        }

        return array_slice($merged, 0, (int) config('ai_coach.strengths.max_items', 3));
    }

    private function formatWordListAsStrength(string $text): string
    {
        $trimmed = trim($text, " \t\n\r\0\x0B.");
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^[a-zA-Z\s,.\-\'\"&()]+$/u', $trimmed)) {
            $hasMultipleWords = str_contains($trimmed, ',') || str_contains($trimmed, ' ') || preg_match('/\band\b/i', $trimmed);
            $isLongSingleWord = !$hasMultipleWords && mb_strlen($trimmed) >= 7;

            if ($hasMultipleWords || $isLongSingleWord) {
                return "Bạn đã nghe và viết đúng các từ khó như: {$trimmed}.";
            }
        }

        return $text;
    }

    private function mergePracticePlan(array $aiPlan, array $patterns, array $blankAnalysis): array
    {
        $aiSteps = array_values(array_filter(
            array_map('trim', $aiPlan),
            fn (string $step) => $step !== '' && ! $this->isGenericPracticeStep($step),
        ));

        $merged = array_slice($aiSteps, 0, 2);
        foreach ($this->buildConcretePracticePlan($patterns, $blankAnalysis) as $step) {
            if (! in_array($step, $merged, true) && count($merged) < 3) {
                $merged[] = $step;
            }
        }

        if ($merged !== []) {
            return $merged;
        }

        return array_slice($aiSteps, 0, 3);
    }

    private function buildConcretePracticePlan(array $patterns, array $blankAnalysis): array
    {
        $plan = [];

        $detector = $this->patternDetector;
        foreach (array_slice($patterns, 0, 2) as $pattern) {
            $title = trim((string) ($pattern['title'] ?? ''));
            $examples = array_values(array_filter(
                array_map('strval', $pattern['representative_examples'] ?? $pattern['examples'] ?? []),
                fn (string $ex) => $detector->isUsableExamplePair($ex),
            ));
            $examples = array_slice($examples, 0, 2);
            if ($title === '' || $examples === []) {
                continue;
            }

            $plan[] = "Nhóm \"{$title}\": nghe lại đoạn có {$examples[0]}"
                . (isset($examples[1]) ? " và {$examples[1]}" : '')
                . ' — lần 1 không nhìn chữ, lần 2 gõ lại riêng nhóm này.';
        }

        if ($blankAnalysis !== [] && count($plan) < 3) {
            $hardest = trim((string) ($blankAnalysis[0]['expected'] ?? ''));
            if ($hardest !== '') {
                $plan[] = "Từ \"{$hardest}\" bạn bỏ trống — nghe chậm đoạn có từ đó 3 lần, vỗ tay theo âm tiết rồi gõ lại.";
            }
        }

        return $plan;
    }

    private function isShallowStrength(string $text): bool
    {
        if (preg_match('/\b(lowkey|slay|ổn áp nè|very ngon)\b/ui', $text)) {
            return true;
        }

        if (preg_match('/Từ khóa chính \(this|programme|about|that|talking/ui', $text)) {
            return true;
        }

        if (preg_match('/\b(differently|inherently|coriander|umeboshi)\b/ui', $text)) {
            return true;
        }

        if (preg_match('/^\s*(Bạn đã làm rất tốt|Phần này bạn xử lý)/ui', $text)) {
            return true;
        }

        return (bool) preg_match('/^[a-zA-Z][a-zA-Z\-]{0,24}$/u', trim($text));
    }

    private function extractStrengthMentionedWords(array $lines): array
    {
        $words = [];
        foreach ($lines as $line) {
            if (preg_match_all('/\b[a-zA-Z][a-zA-Z\-]{2,}\b/u', $line, $m)) {
                foreach ($m[0] as $word) {
                    $words[mb_strtolower($word)] = true;
                }
            }
        }

        return array_keys($words);
    }

    private function isRedundantStrengthLine(string $line, array $mergedLines): bool
    {
        if ($this->isRedundantStrengthBullet($line, $this->extractStrengthMentionedWords($mergedLines))) {
            return true;
        }

        $threshold = (int) config('ai_coach.strengths.dedupe_word_overlap', 2);
        if ($threshold < 1) {
            return false;
        }

        foreach ($mergedLines as $existing) {
            if ($this->strengthEnglishWordOverlap($line, $existing) >= $threshold) {
                return true;
            }
        }

        return false;
    }

    private function strengthEnglishWordOverlap(string $lineA, string $lineB): int
    {
        $wordsA = $this->extractEnglishWordsFromStrength($lineA);
        $wordsB = $this->extractEnglishWordsFromStrength($lineB);

        return count(array_intersect($wordsA, $wordsB));
    }

    private function extractEnglishWordsFromStrength(string $line): array
    {
        if (! preg_match_all('/\b[a-zA-Z][a-zA-Z\-]{2,}\b/u', $line, $matches)) {
            return [];
        }

        $words = [];
        foreach ($matches[0] as $word) {
            $lower = mb_strtolower($word);
            if (strlen($lower) >= 3) {
                $words[$lower] = true;
            }
        }

        return array_keys($words);
    }

    private function isRedundantStrengthBullet(string $line, array $mentionedWords): bool
    {
        $trimmed = trim($line);
        if (! preg_match('/^[a-zA-Z][a-zA-Z\-]{0,24}$/u', $trimmed)) {
            return false;
        }

        return in_array(mb_strtolower($trimmed), $mentionedWords, true);
    }

    private function isGenericPracticeStep(string $text): bool
    {
        if (str_contains($text, '(trống)') || preg_match('/→\s*$/u', $text)) {
            return true;
        }

        $generic = [
            'Nghe ở tốc độ chậm hơn',
            'thử ngay với bài này nhé',
            'Làm lại bài, mỗi lần chỉ sửa một nhóm lỗi',
            'Nghe lại đoạn có từ bỏ trống 2 lần',
        ];

        foreach ($generic as $fragment) {
            if (str_contains($text, $fragment)) {
                return true;
            }
        }

        return false;
    }

    public function buildTypedErrors(array $errors, int $limit = 8): array
    {
        $typed = array_values(array_filter(
            $errors,
            fn (array $e) => trim((string) ($e['actual'] ?? '')) !== ''
        ));

        usort($typed, function (array $a, array $b): int {
            $scoreCmp = $this->errorDisplayScore($b) <=> $this->errorDisplayScore($a);
            if ($scoreCmp !== 0) {
                return $scoreCmp;
            }

            return ((int) ($a['token_index'] ?? 0)) <=> ((int) ($b['token_index'] ?? 0));
        });

        $result = [];
        $seen = [];
        $shapeCounts = [];

        foreach ($typed as $error) {
            $expected = trim((string) ($error['expected'] ?? ''));
            $actual = trim((string) ($error['actual'] ?? ''));
            if ($expected === '' || $actual === '') {
                continue;
            }

            $key = mb_strtolower($expected) . '|' . mb_strtolower($actual);
            if (isset($seen[$key])) {
                continue;
            }

            $shape = (string) ($error['category'] ?? 'unknown');
            if ($shape === 'final_letter_typo' && ($shapeCounts['final_letter_typo'] ?? 0) >= 5) {
                continue;
            }
            if ($shape === 'spelling' && ($shapeCounts['spelling'] ?? 0) >= 3) {
                continue;
            }

            $seen[$key] = true;
            $shapeCounts[$shape] = ($shapeCounts[$shape] ?? 0) + 1;

            $result[] = [
                'expected' => $expected,
                'actual' => $actual,
                'reason' => '',
                'grammar_note' => '',
                'category' => (string) ($error['category'] ?? 'unknown'),
                'category_label' => $this->categoryLabel((string) ($error['category'] ?? 'unknown')),
                'phonetic_note' => '',
                'context_phrase' => trim((string) ($error['context_phrase'] ?? '')),
                'low_confidence' => !empty($error['low_confidence']),
            ];

            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    public function buildBlankWordAnalysis(array $errors, int $limit = 6): array
    {
        $blanks = array_values(array_filter(
            $errors,
            fn (array $e) => trim((string) ($e['actual'] ?? '')) === ''
                && trim((string) ($e['expected'] ?? '')) !== ''
        ));

        usort($blanks, function (array $a, array $b): int {
            $scoreCmp = $this->blankDisplayScore($b) <=> $this->blankDisplayScore($a);
            if ($scoreCmp !== 0) {
                return $scoreCmp;
            }

            return ((int) ($a['token_index'] ?? 0)) <=> ((int) ($b['token_index'] ?? 0));
        });

        $result = [];
        foreach ($blanks as $error) {
            if (! $this->patternDetector->shouldIncludeInBlankAnalysis($error)) {
                continue;
            }

            $expected = trim((string) ($error['expected'] ?? ''));
            $lower = mb_strtolower($expected);
            $subKey = $this->patternDetector->classifyMissingVocabularyKey($lower);
            if (in_array($subKey, ['academic_vocabulary', 'multi_syllable_vocabulary', 'unfamiliar_vocabulary'], true)
                && ! $this->patternDetector->isHardVocabularyWord($lower)) {
                continue;
            }

            $category = (string) ($error['category'] ?? 'unknown');

            $result[] = [
                'expected' => $expected,
                'actual' => '(trống)',
                'reason' => '',
                'grammar_note' => '',
                'category' => $category,
                'category_label' => $this->blankCategoryLabel($expected, $category),
                'phonetic_note' => '',
                'context_phrase' => trim((string) ($error['context_phrase'] ?? '')),
                'low_confidence' => !empty($error['low_confidence']),
            ];

            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    private function errorDisplayScore(array $error): int
    {
        $score = match ($error['severity'] ?? 'LOW') {
            'HIGH' => 80,
            'MEDIUM' => 50,
            default => 20,
        };

        $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));
        if ($this->patternDetector->classifyMissingVocabularyKey($expected) === 'academic_vocabulary') {
            $score += 40;
        }
        if ($this->patternDetector->classifyMissingVocabularyKey($expected) === 'multi_syllable_vocabulary') {
            $score += 25;
        }
        if (! $this->patternDetector->isHardVocabularyWord($expected)) {
            $score -= 60;
        }
        if (($error['grammar_rule'] ?? null) !== null) {
            $score += 30;
        }
        if (($error['category'] ?? '') === 'spelling') {
            $score += 5;
        }
        if (in_array($error['category'] ?? '', ['contraction_spelling', 'vocabulary', 'grammar', 'truncated_typing'], true)) {
            $score += 45;
        }
        if (in_array($error['category'] ?? '', ['final_letter_typo'], true)) {
            $score += 10;
        }
        if (mb_strlen($expected) >= 10) {
            $score += 20;
        }

        return $score;
    }

    private function blankDisplayScore(array $error): int
    {
        $score = $this->errorDisplayScore($error);
        $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));

        if ($this->patternDetector->isWeakFormEligible($expected)) {
            $score += 20;
        }
        if ($this->patternDetector->isStrictFunctionWord($expected)) {
            $score += 15;
        }

        $p = isset($error['p']) ? (float) $error['p'] : null;
        if ($p !== null && $p < 0.5) {
            $score += 25;
        }

        return $score;
    }

    private function blankCategoryLabel(string $expected, string $category): string
    {
        $lower = mb_strtolower($expected);

        return match ($this->patternDetector->classifyMissingVocabularyKey($lower)) {
            'academic_vocabulary' => 'Từ học thuật / chuyên ngành — khó nghe',
            'multi_syllable_vocabulary' => 'Từ dài nhiều âm tiết — khó nghe',
            default => match ($category) {
                'weak_form', 'function_word' => 'Hư từ phát âm nhẹ — dễ bỏ sót',
                'grammar' => 'Đuôi ngữ pháp — dễ bỏ sót',
                default => $this->categoryLabel($category),
            },
        };
    }

    private function categoryLabel(string $category): string
    {
        return $this->patternDetector->humanCategoryLabel($category);
    }

    private function resolvePatterns(array $feedback, array $errorStats, array $errors): array
    {
        $existing = is_array($feedback['listening_patterns'] ?? null)
            ? array_values(array_filter($feedback['listening_patterns'], 'is_array'))
            : [];

        if ($existing !== []) {
            return $this->patternDetector->sortListeningPatterns($existing);
        }

        $fromStats = is_array($errorStats['listening_patterns'] ?? null)
            ? array_values(array_filter($errorStats['listening_patterns'], 'is_array'))
            : [];

        if ($fromStats !== []) {
            return $this->patternDetector->sortListeningPatterns($fromStats);
        }

        return $this->patternDetector->detectAllPatterns($errors, 5);
    }

    private function listIsEmpty(mixed $value): bool
    {
        return ! is_array($value) || $value === [];
    }
}
