<?php

namespace App\Services\AiCoach\Pipeline;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;
use App\Services\AiCoach\Validation\AiCoachPhoneticsAnalyzer;

class AiCoachLearningValue
{
    public function __construct(
        private readonly AiCoachPatternDetector $patternDetector = new AiCoachPatternDetector(),
    ) {}

    public function buildLearningSections(
        array $tokens,
        array $errors,
        array $patterns,
        array $correctWords,
        array $blankIndexes,
        float $accuracy
    ): array {
        $sentences = $this->buildSentences($tokens);
        if ($sentences === []) {
            return [
                'grammar_highlights' => [],
                'sentence_patterns' => [],
                'vocabulary_highlights' => [],
            ];
        }

        $topPatternId = (string) ($patterns[0]['id'] ?? '');
        $errorWords = $this->collectErrorExpectedWords($errors);

        $grammar = $this->detectGrammarHighlights($sentences, $topPatternId, $errorWords, $errors);
        $sentencePatterns = $this->detectSentencePatterns($sentences, $errorWords, $blankIndexes, $tokens);
        $vocabulary = $this->detectVocabularyHighlights($tokens, $sentences, $blankIndexes, $errors);

        return [
            'grammar_highlights' => array_slice($grammar, 0, 5),
            'sentence_patterns' => array_slice($sentencePatterns, 0, 4),
            'vocabulary_highlights' => array_slice($vocabulary, 0, 5),
        ];
    }

    public function buildPerfectAssessment(
        array $tokens,
        array $blankIndexes,
        array $correctWords,
        array $learningSections
    ): string {
        $hardWords = $this->pickHardWordsFromBlanks($tokens, $blankIndexes);
        $handled = $this->describeHandledStructures($tokens, $blankIndexes);

        $parts = ['Xuất sắc! Bạn hoàn thành bài này trọn vẹn — mình thấy tai bạn bắt rất chuẩn.'];

        if ($hardWords !== []) {
            $sample = implode(', ', array_slice($hardWords, 0, 5));
            $parts[] = "Điểm đáng khen là bạn vẫn nhận diện chính xác các từ khó như: {$sample}.";
        }

        if ($handled !== []) {
            $parts[] = 'Ngoài ra bạn cũng xử lý tốt: ' . implode(', ', $handled) . '.';
        }

        $parts[] = 'Điều này cho thấy khả năng nghe chi tiết đang rất ổn — level cao rồi.';

        $vocabCount = count($learningSections['vocabulary_highlights'] ?? []);
        if ($vocabCount > 0) {
            $parts[] = "Bên dưới có {$vocabCount} từ vựng và vài cấu trúc đáng note từ chính audio này.";
        }

        return implode(' ', $parts);
    }

    private function buildSentences(array $tokens): array
    {
        $sentences = [];
        $current = [];

        foreach ($tokens as $token) {
            $raw = (string) ($token['word'] ?? '');

            if ($raw === "\n") {
                if ($current !== []) {
                    $sentences[] = $this->joinWords($current);
                    $current = [];
                }

                continue;
            }

            if (trim($raw) === '') {
                continue;
            }

            $current[] = trim((string) ($token['core'] ?? $raw));

            if (preg_match('/[.!?]$/u', $raw)) {
                $sentences[] = $this->joinWords($current);
                $current = [];
            }
        }

        if ($current !== []) {
            $sentences[] = $this->joinWords($current);
        }

        return array_values(array_filter(
            $sentences,
            fn (string $s) => mb_strlen($s) >= 12 && preg_match('/[a-zA-Z]/', $s)
        ));
    }

    private function joinWords(array $words): string
    {
        $text = implode(' ', $words);
        $text = preg_replace('/\s+([,.;:!?])/u', '$1', $text) ?? $text;

        return trim(preg_replace('/\s{2,}/u', ' ', $text) ?? $text);
    }

    private function detectGrammarHighlights(array $sentences, string $topPatternId, array $errorWords, array $errors = []): array
    {
        if ($this->errorsAreTypingDominant($errors, $topPatternId)) {
            return [];
        }

        $candidates = [];
        $scanners = [
            'third_person_s' => fn () => $this->scanThirdPersonSingular($sentences, $topPatternId, $errorWords),
            'plural_noun' => fn () => $this->scanPluralNoun($sentences, $topPatternId, $errorWords),
            'past_simple' => fn () => $this->scanPastSimple($sentences, $topPatternId, $errorWords),
            'past_continuous' => fn () => $this->scanPastContinuous($sentences, $topPatternId, $errorWords),
            'present_simple' => fn () => $this->scanPresentSimple($sentences, $topPatternId, $errorWords),
            'present_continuous' => fn () => $this->scanPresentContinuous($sentences, $topPatternId, $errorWords),
            'present_perfect' => fn () => $this->scanPresentPerfect($sentences, $topPatternId, $errorWords),
            'present_perfect_continuous' => fn () => $this->scanPresentPerfectContinuous($sentences, $topPatternId, $errorWords),
            'past_perfect' => fn () => $this->scanPastPerfect($sentences, $topPatternId, $errorWords),
            'future_simple_will' => fn () => $this->scanFutureWill($sentences, $errorWords),
            'future_going_to' => fn () => $this->scanGoingTo($sentences, $errorWords),
            'future_continuous' => fn () => $this->scanFutureContinuous($sentences, $errorWords),
            'passive_voice' => fn () => $this->scanPassiveVoice($sentences, $topPatternId, $errorWords),
            'modal_verb' => fn () => $this->scanModalVerb($sentences, $errorWords),
            'contraction' => fn () => $this->scanContractions($sentences, $topPatternId, $errorWords),
            'possessive_s' => fn () => $this->scanPossessive($sentences, $topPatternId, $errorWords),
            'gerund_after_verb' => fn () => $this->scanGerundAfterVerb($sentences, $topPatternId, $errorWords),
            'infinitive_to' => fn () => $this->scanInfinitiveTo($sentences, $errorWords),
            'there_is_are' => fn () => $this->scanThereIsAre($sentences, $errorWords),
            'wh_question' => fn () => $this->scanWhQuestion($sentences, $errorWords),
            'yes_no_question' => fn () => $this->scanYesNoQuestion($sentences, $errorWords),
            'comparative' => fn () => $this->scanComparative($sentences, $errorWords),
            'superlative' => fn () => $this->scanSuperlative($sentences, $errorWords),
            'relative_clause' => fn () => $this->scanRelativeClause($sentences, $errorWords),
            'used_to' => fn () => $this->scanUsedTo($sentences, $errorWords),
            'conditional_first' => fn () => $this->scanConditionalFirst($sentences, $errorWords),
            'conditional_second' => fn () => $this->scanConditionalSecond($sentences, $errorWords),
            'reported_speech' => fn () => $this->scanReportedSpeech($sentences, $errorWords),
            'quantifiers' => fn () => $this->scanQuantifiers($sentences, $errorWords),
            'article' => fn () => $this->scanArticle($sentences, $errorWords),
            'preposition_phrase' => fn () => $this->scanPrepositionPhrase($sentences, $errorWords),
            'adverb_ly' => fn () => $this->scanAdverbLy($sentences, $topPatternId, $errorWords),
            'tag_question' => fn () => $this->scanTagQuestion($sentences, $errorWords),
        ];

        foreach ($scanners as $key => $scanner) {
            $hit = $scanner();
            if ($hit !== null) {
                $hit['priority'] = $this->grammarPriority($key, $topPatternId, $hit['linked_to_error'] ?? false);
                $candidates[] = $hit;
            }
        }

        usort($candidates, function ($a, $b) {
            $linkedCmp = (($b['linked_to_error'] ?? false) ? 1 : 0) <=> (($a['linked_to_error'] ?? false) ? 1 : 0);
            if ($linkedCmp !== 0) {
                return $linkedCmp;
            }

            return ($b['priority'] ?? 0) <=> ($a['priority'] ?? 0);
        });

        $seen = [];
        $result = [];
        foreach ($candidates as $item) {
            $title = (string) ($item['title'] ?? '');
            if ($title === '' || isset($seen[$title])) {
                continue;
            }
            $seen[$title] = true;
            unset($item['priority']);
            $result[] = $item;
        }

        if ($errorWords !== []) {
            $linked = array_values(array_filter($result, fn (array $item) => ! empty($item['linked_to_error'])));
            if ($linked !== []) {
                return $linked;
            }

            return [];
        }

        return $result;
    }

    private function grammarPriority(string $key, string $topPatternId, bool $linked): int
    {
        $score = $linked ? 100 : 40;

        return $score + match ($key) {
            'third_person_s' => $topPatternId === 'missing_third_person' ? 55 : 12,
            'plural_noun' => $topPatternId === 'missing_plural' ? 55 : 12,
            'past_simple' => in_array($topPatternId, ['missing_past_tense', 'missing_final_consonants', 'missing_plural'], true) ? 50 : 10,
            'past_continuous' => $topPatternId === 'missing_ing' ? 42 : 8,
            'present_continuous' => $topPatternId === 'missing_ing' ? 45 : 8,
            'gerund_after_verb' => $topPatternId === 'missing_ing' ? 40 : 7,
            'contraction' => in_array($topPatternId, ['contraction_spelling', 'contraction_writing', 'apostrophe_grammar', 'blank_contractions'], true) ? 45 : 5,
            'possessive_s' => in_array($topPatternId, ['apostrophe_grammar', 'contraction_spelling'], true) ? 38 : 4,
            'adverb_ly' => in_array($topPatternId, ['spelling', 'spelling_errors', 'final_letter_typo'], true) ? 35 : 4,
            'passive_voice' => 15,
            'present_perfect' => 12,
            'present_perfect_continuous' => 11,
            'past_perfect' => 10,
            'modal_verb' => 8,
            'future_simple_will' => 8,
            'future_going_to' => 8,
            default => 0,
        };
    }

    private function makeGrammarHighlight(
        string $key,
        string $sentence,
        string $focusPoint,
        bool $linked,
        ?string $errorLinkNote = null,
    ): array {
        $def = AiCoachGrammarCatalog::get($key);
        if ($def === null) {
            return [];
        }

        return $this->finalizeGrammarHighlight([
            'title' => $def['title'],
            'formula' => AiCoachGrammarCatalog::composeFormula($key, $focusPoint),
            'example_in_audio' => $sentence,
            'focus_point' => $focusPoint,
            'meaning_in_context' => $def['meaning'],
            'linked_to_error' => $linked,
            'error_link_note' => $linked
                ? ($errorLinkNote ?? $def['error_note'])
                : '',
        ]);
    }

    private function linkedOrSkip(bool $linked, array $errorWords): bool
    {
        return $errorWords !== [] && ! $linked;
    }

    private function scanPastSimple(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b((?:I|you|he|she|it|we|they|who|which|that|[A-Z][a-z]{2,})\s+[A-Za-z]{3,}ed)\b/u', $sentence, $m)) {
                continue;
            }
            $focus = $m[1];
            if (preg_match('/-(?:' . preg_quote($focus, '/') . ')|(?:' . preg_quote($focus, '/') . ')-/u', $sentence)) {
                continue;
            }
            if (preg_match('/\b(red|bed|fed|led|med|wed)\b/i', $focus)) {
                continue;
            }

            $linked = $this->linksToPastError($topPatternId, $errorWords, $focus);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('past_simple', $sentence, $focus, $linked);
        }

        return null;
    }

    private function finalizeGrammarHighlight(array $item): array
    {
        $sentence = trim((string) ($item['example_in_audio'] ?? ''));
        $focus = trim((string) ($item['focus_point'] ?? ''));
        $item['grammar_clause'] = $this->extractGrammarClause($sentence, $focus);

        return $item;
    }

    private function extractGrammarClause(string $sentence, string $focusPoint): string
    {
        $sentence = trim(preg_replace('/\s+/u', ' ', $sentence) ?? $sentence);
        $focus = trim($focusPoint);

        if ($sentence === '') {
            return '';
        }
        if ($focus === '') {
            return $sentence;
        }

        $pos = mb_stripos($sentence, $focus);
        if ($pos === false) {
            return $sentence;
        }

        $before = mb_substr($sentence, 0, $pos);
        $start = 0;
        if (preg_match_all('/[.!?]\s+/u', $before, $matches, PREG_OFFSET_CAPTURE)) {
            $last = end($matches[0]);
            $start = $last[1] + mb_strlen($last[0]);
        }

        $fromFocus = mb_substr($sentence, $pos);
        $end = mb_strlen($sentence);
        if (preg_match('/\s+and\s+[A-Z][a-z]/u', $fromFocus, $match, PREG_OFFSET_CAPTURE, mb_strlen($focus))) {
            $end = $pos + mb_strlen($focus) + $match[0][1];
        } elseif (preg_match('/[.!?]/u', $fromFocus, $match, PREG_OFFSET_CAPTURE, mb_strlen($focus))) {
            $end = $pos + mb_strlen($focus) + $match[0][1] + mb_strlen($match[0][0]);
        }

        $clause = trim(mb_substr($sentence, $start, max(0, $end - $start)));

        return $clause !== '' ? $clause : $sentence;
    }

    private function scanPassiveVoice(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(am|is|are|was|were|been|being)\s+([A-Za-z]+(?:ed|en))\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('passive_voice', $sentence, trim($m[0]), $linked);
        }

        return null;
    }

    private function scanPresentPerfect(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(has|have|had)\s+([A-Za-z]+(?:ed|en|own|been|done|seen|gone|made|taken|written))\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('present_perfect', $sentence, $m[1] . ' ' . $m[2], $linked);
        }

        return null;
    }

    private function scanPresentContinuous(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(am|is|are)\s+([A-Za-z]+ing)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $topPatternId === 'missing_ing'
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('present_continuous', $sentence, $m[1] . ' ' . $m[2], $linked);
        }

        return null;
    }

    private function scanModalVerb(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(can|could|will|would|should|may|might|must)\s+([A-Za-z]+)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('modal_verb', $sentence, $m[1] . ' ' . $m[2], $linked);
        }

        return null;
    }

    private function scanContractions(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match("/\b([A-Za-z]+'(?:ll|re|ve|d|s|m|t))\b/u", $sentence, $m)) {
                continue;
            }

            $linked = in_array($topPatternId, [
                'contraction_spelling', 'contraction_writing', 'apostrophe_grammar', 'blank_contractions', 'contractions',
            ], true) || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('contraction', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanThirdPersonSingular(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(he|she|it|this|that|each|every|everyone|someone|anyone|nobody)\s+([A-Za-z]+(?:s|es|ies))\b/i', $sentence, $m)) {
                continue;
            }
            if (preg_match('/\b(is|was|has|does|goes)\b/i', $m[2])) {
                
            }

            $linked = $topPatternId === 'missing_third_person'
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('third_person_s', $sentence, $m[1] . ' ' . $m[2], $linked);
        }

        return null;
    }

    private function scanPluralNoun(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b([A-Za-z]{3,}(?:ies|es|s))\b/u', $sentence, $m)) {
                continue;
            }
            $word = $m[1];
            if (preg_match('/\b(is|are|was|were|has|have|had|does|goes|this|his|its|us|as|yes)\b/i', $word)) {
                continue;
            }
            if (preg_match('/ing$/i', $word)) {
                continue;
            }

            $linked = $topPatternId === 'missing_plural'
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('plural_noun', $sentence, $word, $linked);
        }

        return null;
    }

    private function scanPastContinuous(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(was|were)\s+([A-Za-z]+ing)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $topPatternId === 'missing_ing'
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('past_continuous', $sentence, $m[1] . ' ' . $m[2], $linked);
        }

        return null;
    }

    private function scanPresentSimple(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(I|you|we|they|[A-Z][a-z]{2,})\s+([A-Za-z]+)\b/u', $sentence, $m)) {
                continue;
            }
            if (preg_match('/\b(am|is|are|was|were|have|has|had|will|would|can|could|should|may|might|must|do|does|did)\b/i', $m[2])) {
                continue;
            }
            if (preg_match('/ing$|ed$/i', $m[2])) {
                continue;
            }

            $linked = in_array($topPatternId, ['missing_third_person', 'missing_plural'], true)
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('present_simple', $sentence, $m[1] . ' ' . $m[2], $linked);
        }

        return null;
    }

    private function scanPresentPerfectContinuous(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(has|have|had)\s+been\s+([A-Za-z]+ing)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $topPatternId === 'missing_ing'
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight(
                'present_perfect_continuous',
                $sentence,
                $m[1] . ' been ' . $m[2],
                $linked,
            );
        }

        return null;
    }

    private function scanPastPerfect(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\bhad\s+([A-Za-z]+(?:ed|en|own|been|done|seen|gone|made|taken|written))\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('past_perfect', $sentence, 'had ' . $m[1], $linked);
        }

        return null;
    }

    private function scanFutureWill(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match("/\b('ll|will)\s+([A-Za-z]+)\b/i", $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            $focus = str_starts_with(strtolower($m[1]), "'") ? "will {$m[2]}" : "{$m[1]} {$m[2]}";

            return $this->makeGrammarHighlight('future_simple_will', $sentence, $focus, $linked);
        }

        return null;
    }

    private function scanGoingTo(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(am|is|are|was|were)\s+going\s+to\s+([A-Za-z]+)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight(
                'future_going_to',
                $sentence,
                $m[1] . ' going to ' . $m[2],
                $linked,
            );
        }

        return null;
    }

    private function scanFutureContinuous(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match("/\b('ll|will)\s+be\s+([A-Za-z]+ing)\b/i", $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('future_continuous', $sentence, 'will be ' . $m[2], $linked);
        }

        return null;
    }

    private function scanPossessive(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match("/\b([A-Za-z]+'s)\b/u", $sentence, $m)) {
                continue;
            }
            if (preg_match("/'(?:re|ve|ll|d|m|t)\b/u", $m[1])) {
                continue;
            }
            if (preg_match("/\b(it|he|she|that|what|there|here|where|who|let|us)'s\b/iu", $m[0])) {
                continue;
            }

            $linked = in_array($topPatternId, ['apostrophe_grammar', 'contraction_spelling'], true)
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('possessive_s', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanGerundAfterVerb(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        $triggers = 'enjoy|finish|avoid|mind|suggest|keep|consider|practice|miss|quit|delay|postpone|deny|risk';

        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(' . $triggers . ')\s+([A-Za-z]+ing)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $topPatternId === 'missing_ing'
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('gerund_after_verb', $sentence, $m[1] . ' ' . $m[2], $linked);
        }

        return null;
    }

    private function scanInfinitiveTo(array $sentences, array $errorWords): ?array
    {
        $triggers = 'want|need|decide|plan|hope|expect|agree|refuse|learn|try|afford|promise|offer|choose|prepare|fail|manage';

        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(' . $triggers . ')\s+to\s+([A-Za-z]+)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('infinitive_to', $sentence, $m[1] . ' to ' . $m[2], $linked);
        }

        return null;
    }

    private function scanThereIsAre(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match("/\b(there's|there're|there\s+is|there\s+are|there\s+was|there\s+were)\b/i", $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('there_is_are', $sentence, trim($m[1]), $linked);
        }

        return null;
    }

    private function scanWhQuestion(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/^\s*(what|where|when|why|how|who|which)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('wh_question', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanYesNoQuestion(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/^\s*(do|does|did|is|are|am|was|were|can|could|will|would|should|have|has|had)\s+[A-Za-z]/i', $sentence, $m)) {
                continue;
            }
            if (preg_match('/^\s*(what|where|when|why|how|who|which)\b/i', $sentence)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('yes_no_question', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanComparative(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (preg_match('/\b(more|less)\s+([A-Za-z]+)\s+than\b/i', $sentence, $m)) {
                $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
                if ($this->linkedOrSkip($linked, $errorWords)) {
                    continue;
                }

                return $this->makeGrammarHighlight('comparative', $sentence, $m[1] . ' ' . $m[2] . ' than', $linked);
            }
            if (preg_match('/\b([A-Za-z]+er)\s+than\b/i', $sentence, $m)) {
                $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
                if ($this->linkedOrSkip($linked, $errorWords)) {
                    continue;
                }

                return $this->makeGrammarHighlight('comparative', $sentence, $m[1] . ' than', $linked);
            }
        }

        return null;
    }

    private function scanSuperlative(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (preg_match('/\bthe\s+most\s+([A-Za-z]+)\b/i', $sentence, $m)) {
                $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
                if ($this->linkedOrSkip($linked, $errorWords)) {
                    continue;
                }

                return $this->makeGrammarHighlight('superlative', $sentence, 'the most ' . $m[1], $linked);
            }
            if (preg_match('/\bthe\s+([A-Za-z]+est)\b/i', $sentence, $m)) {
                $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
                if ($this->linkedOrSkip($linked, $errorWords)) {
                    continue;
                }

                return $this->makeGrammarHighlight('superlative', $sentence, 'the ' . $m[1], $linked);
            }
        }

        return null;
    }

    private function scanRelativeClause(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(who|which|that|whose)\s+[A-Za-z]/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('relative_clause', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanUsedTo(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\bused\s+to\s+([A-Za-z]+)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('used_to', $sentence, 'used to ' . $m[1], $linked);
        }

        return null;
    }

    private function scanConditionalFirst(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\bif\b/i', $sentence) || ! preg_match("/\b('ll|will)\s+[A-Za-z]/i", $sentence)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('conditional_first', $sentence, 'if ... will', $linked);
        }

        return null;
    }

    private function scanConditionalSecond(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\bif\b/i', $sentence) || ! preg_match('/\bwould\s+[A-Za-z]/i', $sentence)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('conditional_second', $sentence, 'if ... would', $linked);
        }

        return null;
    }

    private function scanReportedSpeech(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(said|told)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('reported_speech', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanQuantifiers(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(many|much|few|little|several|some|any|a lot of|lots of|plenty of)\s+[A-Za-z]/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('quantifiers', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanArticle(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(a|an|the)\s+[A-Za-z]/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('article', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanPrepositionPhrase(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b(in|on|at|to|from|into|onto|with|without|by|for|about|of|over|under|between|through|during|before|after)\s+[A-Za-z]/i', $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('preposition_phrase', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanAdverbLy(array $sentences, string $topPatternId, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match('/\b([A-Za-z]{4,}ly)\b/i', $sentence, $m)) {
                continue;
            }

            $linked = in_array($topPatternId, ['spelling', 'spelling_errors', 'final_letter_typo'], true)
                || $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('adverb_ly', $sentence, $m[1], $linked);
        }

        return null;
    }

    private function scanTagQuestion(array $sentences, array $errorWords): ?array
    {
        foreach ($this->orderSentencesByFocus($sentences, $errorWords) as $sentence) {
            if (! preg_match("/,\s*(isn't|aren't|wasn't|weren't|don't|doesn't|didn't|won't|can't|shouldn't|haven't|hasn't|will you|would you|do you|does he|does she|did they)\s*\?/i", $sentence, $m)) {
                continue;
            }

            $linked = $this->sentenceContainsErrorWord($sentence, $errorWords);
            if ($this->linkedOrSkip($linked, $errorWords)) {
                continue;
            }

            return $this->makeGrammarHighlight('tag_question', $sentence, trim($m[1]), $linked);
        }

        return null;
    }

    private function detectSentencePatterns(
        array $sentences,
        array $errorWords,
        array $blankIndexes,
        array $tokens
    ): array {
        if ($errorWords === [] && $blankIndexes === []) {
            return [];
        }

        $found = [];
        $seenTitles = [];

        foreach ($sentences as $index => $sentence) {
            if (! $this->sentenceTouchesLearnerFocus($sentence, $errorWords, $blankIndexes, $tokens)) {
                continue;
            }

            $focusWord = $this->firstFocusWordInSentence($sentence, $errorWords, $blankIndexes, $tokens);
            $derived = $this->deriveFocusSentencePattern($sentence, $focusWord, $index);
            if ($derived === null) {
                continue;
            }

            $title = (string) ($derived['title'] ?? '');
            if ($title === '' || isset($seenTitles[$title])) {
                continue;
            }

            $seenTitles[$title] = true;
            $found[] = $derived;

            if (count($found) >= 4) {
                break;
            }
        }

        usort($found, fn (array $a, array $b) => ($a['sentence_index'] ?? 0) <=> ($b['sentence_index'] ?? 0));

        return array_map(function (array $item): array {
            unset($item['sentence_index']);

            return $item;
        }, $found);
    }

    private function deriveFocusSentencePattern(string $sentence, string $focusWord, int $sentenceIndex): ?array
    {
        $focusWord = trim($focusWord);
        if ($focusWord === '') {
            return null;
        }

        $clause = $this->extractGrammarClause($sentence, $focusWord);
        $title = 'Cụm cần nghe kỹ quanh "' . $focusWord . '"';
        $pattern = $clause;
        $usage = 'Trong bài này bạn trượt ở từ "' . $focusWord . '" — nghe lại cả cụm để bắt đúng âm và ngữ cảnh.';

        if (preg_match('/\b(is|are|was|were)\s+([a-z]+ing)\b/i', $sentence, $m)) {
            $title = 'Cấu trúc be + V-ing (hiện tại tiếp diễn)';
            $pattern = 'S + ' . strtolower($m[1]) . ' + V-ing';
            $usage = 'Từ "' . $focusWord . '" nằm trong cụm "' . $m[1] . ' ' . $m[2] . '" — hai từ thường nối liền khi nghe.';
        } elseif (preg_match('/\b([a-z]+ed)\b/i', $sentence) && (str_ends_with(mb_strtolower($focusWord), 'ed') || str_ends_with(mb_strtolower($focusWord), 'd'))) {
            $title = 'Đuôi -ed (quá khứ)';
            $pattern = 'S + V-ed';
            $usage = 'Bạn trượt ở "' . $focusWord . '" — chú ý đuôi /t/, /d/ hoặc /ɪd/ khi nghe.';
        } elseif (preg_match("/\b([a-z]+'(?:ll|re|ve|d|s|m|t))\b/ui", $sentence, $m)) {
            $title = 'Dạng rút gọn (contraction)';
            $pattern = $m[1];
            $usage = 'Từ "' . $focusWord . '" có thể là phần của dạng rút gọn — nghe cả khối âm.';
        } elseif (preg_match('/\b(has|have|had)\s+([a-z]+(?:ed|en))\b/i', $sentence, $m)) {
            $title = 'Cấu trúc have/has + V3';
            $pattern = strtolower($m[1]) . ' + ' . $m[2];
            $usage = 'Present perfect trong câu chứa "' . $focusWord . '" — nghe cả cụm auxiliary + V3.';
        }

        return [
            'title' => $title,
            'example_in_audio' => $sentence,
            'pattern' => $pattern,
            'usage' => $usage,
            'sentence_index' => $sentenceIndex,
        ];
    }

    private function orderSentencesByFocus(array $sentences, array $errorWords): array
    {
        if ($errorWords === []) {
            return $sentences;
        }

        $focused = [];
        $rest = [];
        foreach ($sentences as $sentence) {
            if ($this->sentenceContainsErrorWord($sentence, $errorWords)) {
                $focused[] = $sentence;
            } else {
                $rest[] = $sentence;
            }
        }

        return array_merge($focused, $rest);
    }

    private function sentenceContainsErrorWord(string $sentence, array $errorWords): bool
    {
        foreach ($errorWords as $word) {
            if ($word !== '' && preg_match('/\b' . preg_quote($word, '/') . '\b/i', $sentence)) {
                return true;
            }
        }

        return false;
    }

    private function sentenceTouchesLearnerFocus(
        string $sentence,
        array $errorWords,
        array $blankIndexes,
        array $tokens
    ): bool {
        if ($this->sentenceContainsErrorWord($sentence, $errorWords)) {
            return true;
        }

        foreach ($blankIndexes as $idx) {
            $core = mb_strtolower(trim((string) ($tokens[$idx]['core'] ?? '')));
            if ($core !== '' && preg_match('/\b' . preg_quote($core, '/') . '\b/i', $sentence)) {
                return true;
            }
        }

        return false;
    }

    private function firstFocusWordInSentence(
        string $sentence,
        array $errorWords,
        array $blankIndexes,
        array $tokens
    ): string {
        foreach ($errorWords as $word) {
            if ($word !== '' && preg_match('/\b' . preg_quote($word, '/') . '\b/i', $sentence)) {
                return $word;
            }
        }

        foreach ($blankIndexes as $idx) {
            $core = trim((string) ($tokens[$idx]['core'] ?? ''));
            if ($core !== '' && preg_match('/\b' . preg_quote($core, '/') . '\b/i', $sentence)) {
                return $core;
            }
        }

        return '';
    }

    private function detectVocabularyHighlights(
        array $tokens,
        array $sentences,
        array $blankIndexes,
        array $errors
    ): array {
        $candidates = [];
        $errorExpected = array_flip(array_map(
            fn ($e) => mb_strtolower((string) ($e['expected'] ?? '')),
            $errors
        ));
        $errorsByWord = [];
        foreach ($errors as $error) {
            $key = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            if ($key !== '') {
                $errorsByWord[$key] = $error;
            }
        }

        foreach ($tokens as $idx => $token) {
            $core = trim((string) ($token['core'] ?? ''));
            $lower = mb_strtolower($core);
            if ($lower === '' || mb_strlen($lower) < 5 || !preg_match('/^[a-zA-Z\-]+$/', $core)) {
                continue;
            }
            if (! $this->patternDetector->isHardVocabularyWord($lower)) {
                continue;
            }
            if (preg_match('/\.(com|org|net|edu|gov)$/i', $lower) || str_contains($lower, 'http')) {
                continue;
            }
            if ($this->patternDetector->isStrictFunctionWord($lower)) {
                continue;
            }

            $score = 0;
            $tokenP = isset($token['p']) ? (float) $token['p'] : null;
            $linkedError = $errorsByWord[$lower] ?? null;
            if (isset($errorExpected[$lower])) {
                $linkedCategory = (string) ($linkedError['category'] ?? '');
                $score += $this->patternDetector->isTypingOnlyCategory($linkedCategory) ? 10 : 50;
            }
            if (in_array((int) $idx, $blankIndexes, true)) {
                $score += 20;
            }
            if ($this->patternDetector->classifyMissingVocabularyKey($lower) === 'academic_vocabulary') {
                $score += 40;
            }
            if ($this->patternDetector->classifyMissingVocabularyKey($lower) === 'multi_syllable_vocabulary') {
                $score += 30;
            }
            if (mb_strlen($lower) >= 11) {
                $score += 15;
            }
            if (preg_match('/(tion|sion|ment|ity|ness|ology|phobia|ically|isation|ization)$/i', $lower)) {
                $score += 25;
            }
            $lowConfidence = (float) config('ai_coach.confidence.low', 0.50);
            if ($tokenP !== null && $tokenP < $lowConfidence) {
                $score += 15;
            }

            if ($score < 35) {
                continue;
            }

            $sentence = $this->findSentenceContaining($sentences, $core);
            if ($sentence !== '' && (mb_strlen($sentence) < 20 || substr_count($sentence, ' ') < 3)) {
                $sentence = $this->wordInContext($tokens, (int) $idx);
            }
            if ($sentence === '') {
                $sentence = $this->wordInContext($tokens, (int) $idx);
            }

            $linkedError = $errorsByWord[$lower] ?? null;
            $userTyped = trim((string) ($linkedError['actual'] ?? ''));
            $whyHard = trim((string) ($linkedError['listening_tip'] ?? ''));
            if ($whyHard === '' && $linkedError !== null) {
                $whyHard = trim((string) ($linkedError['reason'] ?? ''));
            }

            $candidates[$lower] = [
                'word' => $core,
                'meaning' => '',
                'example_in_audio' => $sentence,
                'collocation' => $this->extractCollocation($tokens, (int) $idx),
                'user_typed' => $userTyped,
                'why_hard_to_hear' => $this->summarizeWhyHard($lower, $whyHard, $linkedError),
                'word_type_label' => $this->wordTypeLabel($lower),
                'pronunciation' => '',
                'whisper_confidence' => $tokenP,
                'syllables' => $this->patternDetector->estimateSyllableCount($lower),
                'score' => $score,
            ];
        }

        usort($candidates, fn ($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));

        return array_map(function (array $item) {
            unset($item['score']);

            return $item;
        }, array_values($candidates));
    }

    private function pickHardWordsFromBlanks(array $tokens, array $blankIndexes): array
    {
        $words = [];
        foreach ($blankIndexes as $idx) {
            $core = trim((string) ($tokens[$idx]['core'] ?? ''));
            if ($core === '') {
                continue;
            }
            $lower = mb_strtolower($core);
            if (mb_strlen($lower) >= 7
                || $this->patternDetector->classifyMissingVocabularyKey($lower) !== 'unfamiliar_vocabulary') {
                $words[] = $core;
            }
        }

        return array_values(array_unique($words));
    }

    private function describeHandledStructures(array $tokens, array $blankIndexes): array
    {
        $notes = [];
        $text = mb_strtolower(implode(' ', array_map(
            fn ($idx) => (string) ($tokens[$idx]['core'] ?? ''),
            $blankIndexes
        )));

        if (preg_match('/\w+ed\b/', $text)) {
            $notes[] = 'đuôi quá khứ';
        }
        if (preg_match("/\w+'(?:ll|re|ve|s|d|m|t)\b/", $text)) {
            $notes[] = 'dạng viết tắt';
        }
        if (preg_match('/\w+ing\b/', $text)) {
            $notes[] = 'dạng -ing';
        }
        if (preg_match('/\w+s\b/', $text)) {
            $notes[] = 'đuôi số nhiều';
        }
        if (count($blankIndexes) >= 5) {
            $notes[] = 'các từ bị nối âm khi nói nhanh';
        }

        return $notes;
    }

    private function collectErrorExpectedWords(array $errors): array
    {
        return array_values(array_filter(array_map(
            fn ($e) => mb_strtolower(trim((string) ($e['expected'] ?? ''))),
            $errors
        )));
    }

    private function errorsAreTypingDominant(array $errors, string $topPatternId): bool
    {
        if (in_array($topPatternId, ['final_letter_typo', 'spelling_errors', 'spelling'], true)) {
            return true;
        }

        if ($errors === []) {
            return false;
        }

        $typing = 0;
        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $category = (string) ($error['category'] ?? '');
            if ($this->patternDetector->isTypingOnlyCategory($category)) {
                $typing++;
            }
        }

        return $typing > 0 && $typing === count(array_filter($errors, 'is_array'));
    }

    private function linksToPastError(string $topPatternId, array $errorWords, string $focus): bool
    {
        if (!in_array($topPatternId, ['missing_past_tense', 'missing_final_consonants'], true)) {
            return false;
        }

        foreach ($errorWords as $word) {
            if (str_ends_with($word, 'ed') || str_ends_with($word, 'd')) {
                return true;
            }
        }

        return str_ends_with(mb_strtolower($focus), 'ed');
    }

    private function findSentenceContaining(array $sentences, string $word): string
    {
        foreach ($sentences as $sentence) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $sentence)) {
                return $sentence;
            }
        }

        return '';
    }

    private function wordInContext(array $tokens, int $index): string
    {
        $parts = [];
        for ($i = max(0, $index - 4); $i <= min(count($tokens) - 1, $index + 4); $i++) {
            $parts[] = (string) ($tokens[$i]['word'] ?? $tokens[$i]['core'] ?? '');
        }

        return $this->joinWords(array_filter($parts, fn ($p) => trim($p) !== '' && $p !== "\n"));
    }

    private function extractCollocation(array $tokens, int $index): string
    {
        $before = trim((string) ($tokens[$index - 1]['core'] ?? ''));
        $word = trim((string) ($tokens[$index]['core'] ?? ''));
        $after = trim((string) ($tokens[$index + 1]['core'] ?? ''));

        $parts = array_filter([$before, $word, $after], fn ($p) => $p !== '');

        return implode(' ', $parts);
    }

    private function summarizeWhyHard(string $word, string $tip, ?array $error): string
    {
        $phonetics = app(\App\Services\AiCoach\Validation\AiCoachPhoneticsAnalyzer::class);

        if ($tip !== '' && ! $phonetics->isPseudoIpa($tip)) {
            return $phonetics->stripIpaPrefixForSummary($tip) ?: $tip;
        }

        if ($error !== null) {
            $reason = trim((string) ($error['reason'] ?? ''));
            if ($reason !== '' && mb_strlen($reason) >= 30) {
                return $reason;
            }
        }

        return '';
    }

    private function wordTypeLabel(string $word): string
    {
        $pos = match (true) {
            str_ends_with($word, 'ly') => 'Trạng từ',
            str_ends_with($word, 'ous') || str_ends_with($word, 'ive') || str_ends_with($word, 'ful') || str_ends_with($word, 'less') => 'Tính từ',
            str_ends_with($word, 'tion') || str_ends_with($word, 'sion') || str_ends_with($word, 'ment') || str_ends_with($word, 'ity') || str_ends_with($word, 'ness') || str_ends_with($word, 'phobia') || str_ends_with($word, 'ology') => 'Danh từ',
            str_ends_with($word, 'ing') => 'Danh động từ / Danh từ',
            default => '',
        };

        $level = match ($this->patternDetector->classifyMissingVocabularyKey($word)) {
            'academic_vocabulary' => 'Học thuật',
            'multi_syllable_vocabulary' => 'Nhiều âm tiết',
            default => 'Khó nghe',
        };

        if ($pos !== '') {
            return "{$pos} · {$level}";
        }

        return $level;
    }
}
