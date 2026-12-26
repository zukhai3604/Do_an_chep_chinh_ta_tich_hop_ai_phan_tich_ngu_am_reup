<?php

namespace App\Services\AiCoach\Validation;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;
use App\Services\AiCoach\Phonetics\AiCoachFactsEngine;
use App\Services\AiCoach\Phonetics\AiCoachPhoneticFocusService;
use App\Services\AiCoach\Phonetics\AiCoachPronunciationAnalysisGate;
use App\Services\AiCoach\Phonetics\IpaLookupService;
use App\Services\AiCoach\Support\AiCoachAcademicWordHelper;

class AiCoachFeedbackIntegrityService
{
    
    private const ERROR_LIST_KEYS = [
        'key_errors',
        'listening_errors',
        'typing_errors',
        'misheard_analysis',
        'blank_word_analysis',
    ];

    public function __construct(
        private readonly AiCoachPronunciationAnalysisGate $pronunciationGate,
        private readonly AiCoachPatternDetector $patternDetector,
        private readonly AiCoachPhoneticFocusService $phoneticFocus,
        private readonly AiCoachFactsEngine $factsEngine,
        private readonly IpaLookupService $ipaLookup,
        private readonly AiCoachAcademicWordHelper $academicWordHelper,
    ) {}

    public function apply(array $feedback, array $errorStats = []): array
    {
        $errors = is_array($errorStats['errors'] ?? null) ? $errorStats['errors'] : [];

        foreach (self::ERROR_LIST_KEYS as $key) {
            if (! isset($feedback[$key]) || ! is_array($feedback[$key])) {
                continue;
            }
            $feedback[$key] = array_map(
                fn (mixed $row) => is_array($row) ? $this->stampAndNormalizeErrorItem($row) : $row,
                $feedback[$key],
            );
        }

        $feedback['pronunciation_analysis'] = $this->ensurePronunciationAnalysis(
            is_array($feedback['pronunciation_analysis'] ?? null) ? $feedback['pronunciation_analysis'] : [],
            $feedback,
        );

        $errorWords = $this->collectErrorWords($feedback, $errors);

        if (isset($feedback['academic_words']) && is_array($feedback['academic_words'])) {
            $feedback['academic_words'] = $this->filterAcademicWords($feedback['academic_words'], $errorWords);
        }

        if (isset($feedback['grammar_highlights']) && is_array($feedback['grammar_highlights'])) {
            $feedback['grammar_highlights'] = $this->filterGrammarHighlights($feedback['grammar_highlights'], $errorWords);
        }

        if (isset($feedback['listening_patterns']) && is_array($feedback['listening_patterns'])) {
            $feedback['listening_patterns'] = $this->alignPatternsToErrors($feedback['listening_patterns'], $feedback, $errors);
        }

        if (isset($feedback['diagnosis_summary']) && is_array($feedback['diagnosis_summary'])) {
            $feedback['diagnosis_summary'] = $this->sanitizeDiagnosisSummary($feedback['diagnosis_summary'], $feedback);
        }

        return $this->validateAndRepair($feedback);
    }

    public function finalize(array $feedback): array
    {
        return $this->validateAndRepair($feedback);
    }

    public function refineDiagnosisOnly(array $summary, array $feedback, array $errors): array
    {
        $summary = $this->refineDiagnosisSummary($summary, $feedback, $errors);

        return $this->sanitizeDiagnosisSummary($summary, $feedback);
    }

    private function stampAndNormalizeErrorItem(array $item): array
    {
        $item = $this->stampListeningVsTypingIfMissing($item);

        return $this->resolveLvt($item) === 'typing'
            ? $this->normalizeTypingErrorItem($item)
            : $this->normalizeListeningErrorItem($item);
    }

    private function stampListeningVsTypingIfMissing(array $item): array
    {
        $lvt = $this->resolveLvt($item);
        if ($lvt !== '' && $lvt !== 'unknown') {
            $item['listening_vs_typing'] = $lvt;

            return $item;
        }

        $fact = $this->buildFactFromErrorItem($item);
        if (($fact['listening_vs_typing'] ?? '') !== '') {
            $item['listening_vs_typing'] = (string) $fact['listening_vs_typing'];
        }

        return $item;
    }

    private function normalizeTypingErrorItem(array $item): array
    {
        unset($item['missing_phoneme'], $item['missing_segment'], $item['ipa_gb'], $item['ipa_us']);

        $item['phonetic_focus'] = 'typing_error';
        $item['phonetic_note'] = '';
        $item['category_label'] = $item['category_label'] ?? $this->patternDetector->humanCategoryLabel(
            (string) ($item['category'] ?? 'final_letter_typo'),
        );

        if ($this->containsPhonemeLanguage((string) ($item['reason'] ?? ''))
            || $this->containsPhonemeLanguage((string) ($item['summary'] ?? ''))) {
            $item = $this->rewriteTypingCopy($item);
        }

        return $item;
    }

    private function normalizeListeningErrorItem(array $item): array
    {
        if ($this->containsTypingCopy((string) ($item['reason'] ?? ''))
            || $this->containsTypingCopy((string) ($item['summary'] ?? ''))
            || ($item['phonetic_focus'] ?? '') === 'typing_error') {
            $item = $this->rewriteListeningCopy($item);
        }

        return $item;
    }

    private function rewriteTypingCopy(array $item): array
    {
        $expected = trim((string) ($item['expected'] ?? ''));
        $actual = trim((string) ($item['actual'] ?? ''));
        $ctx = trim((string) ($item['context_phrase'] ?? ''));
        $ctxPart = $ctx !== '' ? " ({$ctx})" : '';
        $line = "Gõ sai — «{$actual}» thay vì «{$expected}». Kiểm tra ký tự cuối trước khi nộp{$ctxPart}.";
        $item['reason'] = "{$expected} → {$actual}: {$line}";
        $item['summary'] = $line;

        return $item;
    }

    private function rewriteListeningCopy(array $item): array
    {
        $fact = $this->buildFactFromErrorItem($item);
        $expected = trim((string) ($item['expected'] ?? $fact['word'] ?? ''));
        $actual = trim((string) ($item['actual'] ?? ''));
        $ctx = trim((string) ($item['context_phrase'] ?? ''));
        $ctxPart = $ctx !== '' ? ' (' . $this->shortContext($ctx) . ')' : '';

        $analysis = $this->phoneticFocus->buildListeningCoachingAnalysis($fact);
        if ($analysis === '') {
            $seed = $this->phoneticFocus->buildAnalysisSeed($fact);
            $analysis = $this->phoneticFocus->stripAnalysisArrowPrefix($seed);
        }

        if ($analysis !== '') {
            $item['reason'] = "{$expected} → {$actual}: {$analysis}{$ctxPart}";
            $item['summary'] = $analysis . $ctxPart;
        }

        if (($fact['missing_phoneme'] ?? '') !== '') {
            $item['missing_phoneme'] = (string) $fact['missing_phoneme'];
        }
        if (($fact['missing_segment'] ?? '') !== '') {
            $item['missing_segment'] = (string) $fact['missing_segment'];
        }
        if (($fact['phonetic_focus'] ?? '') !== '' && ($fact['phonetic_focus'] ?? '') !== 'typing_error') {
            $item['phonetic_focus'] = (string) $fact['phonetic_focus'];
        } elseif (($fact['missing_phoneme'] ?? '') !== '') {
            $item['phonetic_focus'] = 'confusable_phoneme';
        } elseif (trim((string) ($item['phonetic_focus'] ?? '')) === 'typing_error') {
            unset($item['phonetic_focus']);
        }
        if (($fact['ipa_gb'] ?? null) !== null) {
            $item['ipa_gb'] = $fact['ipa_gb'];
        }
        if (($fact['ipa_us'] ?? null) !== null) {
            $item['ipa_us'] = $fact['ipa_us'];
        }

        $item['listening_vs_typing'] = 'listening';

        return $item;
    }

    private function buildFactFromErrorItem(array $item): array
    {
        $whisperP = null;
        foreach (['p', 'whisper_p', 'whisper_confidence'] as $key) {
            if (isset($item[$key]) && is_numeric($item[$key])) {
                $whisperP = (float) $item[$key];
                break;
            }
        }

        $fact = $this->factsEngine->buildErrorFact([
            'expected' => trim((string) ($item['expected'] ?? $item['word'] ?? '')),
            'actual' => trim((string) ($item['actual'] ?? '')),
            'category' => (string) ($item['category'] ?? 'unknown'),
            'context_phrase' => trim((string) ($item['context_phrase'] ?? '')),
            'p' => $whisperP,
            'token_index' => (int) ($item['token_index'] ?? -1),
        ], []);

        foreach (['missing_phoneme', 'missing_segment', 'phonetic_focus', 'error_family', 'diff_type'] as $field) {
            if (trim((string) ($item[$field] ?? '')) !== '') {
                $fact[$field] = $item[$field];
            }
        }

        $lvt = $this->resolveLvt($item);
        if ($lvt === 'listening' || $lvt === 'typing') {
            $fact['listening_vs_typing'] = $lvt;
        }

        return $fact;
    }

    private function resolveLvt(array $item): string
    {
        return mb_strtolower(trim((string) ($item['listening_vs_typing'] ?? '')));
    }

    private function containsTypingCopy(string $text): bool
    {
        return $this->pronunciationGate->isTypingLearnerCopy($text)
            || str_contains(mb_strtolower($text), 'gõ sai');
    }

    private function containsPhonemeLanguage(string $text): bool
    {
        $text = mb_strtolower($text);

        return str_contains($text, 'mất âm')
            || str_contains($text, 'thiếu âm')
            || str_contains($text, 'âm vị')
            || preg_match('/\/[^\/]+\//u', $text) === 1
            || preg_match('/→\s*[a-z]→/u', $text) === 1
            || str_contains($text, 'phoneme');
    }

    private function ensurePronunciationAnalysis(array $items, array $feedback): array
    {
        $result = [];
        $seen = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $row = $this->buildPronunciationRow($item);
            if ($row === null) {
                continue;
            }
            $key = mb_strtolower((string) ($row['word'] ?? ''));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $result[] = $row;
        }

        foreach ($this->listeningErrorsFromFeedback($feedback) as $error) {
            $word = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            if ($word === '' || isset($seen[$word])) {
                continue;
            }
            if ($this->resolveLvt($error) !== 'listening') {
                continue;
            }

            $fact = $this->buildFactFromErrorItem($error);
            $fact['word'] = trim((string) ($error['expected'] ?? ''));
            if (! $this->pronunciationGate->isEligible($fact)) {
                continue;
            }

            $row = $this->buildPronunciationRow($fact);
            if ($row === null) {
                continue;
            }
            $seen[$word] = true;
            $result[] = $row;
        }

        $limit = (int) config('ai_coach.report.max_pronunciation_items', 8);

        return array_slice($result, 0, $limit);
    }

    private function buildPronunciationRow(array $item): ?array
    {
        if ($this->resolveLvt($item) === 'typing') {
            return null;
        }

        $fact = $this->buildFactFromErrorItem($item);
        if (($fact['word'] ?? '') === '') {
            $fact['word'] = trim((string) ($item['word'] ?? $item['expected'] ?? ''));
        }

        if (! $this->pronunciationGate->isEligible($fact)) {
            return null;
        }

        $analysis = trim((string) ($item['analysis'] ?? ''));
        $analysis = $this->phoneticFocus->stripAnalysisArrowPrefix($analysis);

        if ($analysis === '' || $this->pronunciationGate->isTypingLearnerCopy($analysis)) {
            $analysis = $this->phoneticFocus->buildListeningCoachingAnalysis($fact);
        }

        if ($analysis === '' || $this->pronunciationGate->isTypingLearnerCopy($analysis)) {
            return null;
        }

        return [
            'word' => trim((string) ($fact['word'] ?? '')),
            'actual' => trim((string) ($item['actual'] ?? $fact['actual'] ?? '')),
            'ipa_gb' => $fact['ipa_gb'] ?? $item['ipa_gb'] ?? null,
            'ipa_us' => $fact['ipa_us'] ?? $item['ipa_us'] ?? null,
            'phonetic_focus' => (string) ($fact['phonetic_focus'] ?? $item['phonetic_focus'] ?? ''),
            'missing_phoneme' => (string) ($fact['missing_phoneme'] ?? $item['missing_phoneme'] ?? ''),
            'missing_segment' => (string) ($fact['missing_segment'] ?? $item['missing_segment'] ?? ''),
            'context_phrase' => trim((string) ($item['context_phrase'] ?? '')),
            'listening_vs_typing' => 'listening',
            'analysis' => $analysis,
        ];
    }

    private function listeningErrorsFromFeedback(array $feedback): array
    {
        $rows = [];
        foreach (self::ERROR_LIST_KEYS as $key) {
            if (! isset($feedback[$key]) || ! is_array($feedback[$key])) {
                continue;
            }
            foreach ($feedback[$key] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $actual = trim((string) ($row['actual'] ?? ''));
                if ($actual === '' || $actual === '(trống)') {
                    continue;
                }
                if ($this->resolveLvt($row) === 'listening') {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    private function filterAcademicWords(array $items, array $errorWords): array
    {
        $errorWordSet = array_fill_keys($errorWords, true);
        $filtered = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $word = mb_strtolower(trim((string) ($item['word'] ?? '')));
            if ($word === '') {
                continue;
            }

            $level = (string) ($item['academic_level'] ?? '');
            if ($level === 'academic_vocabulary' && $this->patternDetector->isEverydayCompoundWord($word)) {
                continue;
            }

            $syllables = (int) ($item['syllables'] ?? 0);
            if (! $this->patternDetector->isHardVocabularyWord($word)
                && $level !== 'academic_vocabulary'
                && $syllables < 3) {
                continue;
            }

            if (! $this->patternDetector->isAcademicLexiconWord($word) && $level === 'academic_vocabulary') {
                $item['academic_level'] = 'multi_syllable_vocabulary';
            }

            $tip = trim((string) ($item['pronunciation_tip'] ?? ''));
            if ($tip !== '' && ! $this->tipBelongsToWord($word, $tip, $item)) {
                unset($item['pronunciation_tip']);
            }

            $why = trim((string) ($item['why_hard_to_hear'] ?? ''));
            if ($why !== '' && ! $this->tipBelongsToWord($word, $why, $item)) {
                $item['why_hard_to_hear'] = preg_replace('/\/[^\/]+\/[^.]*[.!?]?/u', '', $why) ?? $why;
                $item['why_hard_to_hear'] = trim($item['why_hard_to_hear']);
            }

            $meaning = trim((string) ($item['meaning'] ?? ''));
            if ($meaning !== '' && $this->academicWordHelper->isPlaceholderMeaning($meaning, $word)) {
                $item['meaning'] = '';
            }

            $item['user_got_wrong'] = ($item['user_got_wrong'] ?? false) || isset($errorWordSet[$word]);
            $filtered[] = $item;
        }

        $filtered = $this->academicWordHelper->sortForReport($filtered);

        return array_slice($filtered, 0, (int) config('ai_coach.report.max_academic_words', 5));
    }

    private function tipBelongsToWord(string $word, string $text, array $item): bool
    {
        $textLower = mb_strtolower($text);
        if (str_contains($textLower, mb_strtolower($word))) {
            return true;
        }

        $ipaGb = is_string($item['ipa_gb'] ?? null) ? (string) $item['ipa_gb'] : null;
        $ipaUs = is_string($item['ipa_us'] ?? null) ? (string) $item['ipa_us'] : null;
        $primary = $this->ipaLookup->primarySlug($ipaGb, $ipaUs);
        if ($primary === '') {
            return true;
        }

        if (! preg_match_all('/\/[^\/]+\//u', $text, $matches)) {
            return true;
        }

        foreach ($matches[0] as $ipaInText) {
            $normalized = trim($ipaInText, '/');
            if ($normalized === '') {
                continue;
            }
            if (! str_contains($primary, $normalized) && ! str_contains($ipaGb ?? '', $normalized) && ! str_contains($ipaUs ?? '', $normalized)) {
                return false;
            }
        }

        return true;
    }

    private function filterGrammarHighlights(array $items, array $errorWords): array
    {
        $filtered = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (($item['linked_to_error'] ?? false) !== true) {
                continue;
            }

            if (trim((string) ($item['error_link_note'] ?? '')) === '') {
                continue;
            }

            if (! $this->grammarTouchesErrorWord($item, $errorWords)) {
                continue;
            }

            $formula = trim((string) ($item['formula'] ?? ''));
            if ($formula === '' || $this->isWeakGrammarFormula($formula)) {
                continue;
            }

            $example = trim((string) ($item['example_in_audio'] ?? ''));
            if ($example === '') {
                continue;
            }

            $item['example_in_audio'] = $example;
            if (trim((string) ($item['grammar_clause'] ?? '')) === '') {
                $item['grammar_clause'] = $this->extractGrammarClauseSnippet(
                    $example,
                    trim((string) ($item['focus_point'] ?? '')),
                );
            }

            $filtered[] = $item;
        }

        return array_slice($filtered, 0, 3);
    }

    private function grammarTouchesErrorWord(array $item, array $errorWords): bool
    {
        $focus = mb_strtolower(trim((string) ($item['focus_point'] ?? '')));
        $clause = mb_strtolower(trim((string) ($item['grammar_clause'] ?? '')));
        $example = mb_strtolower(trim((string) ($item['example_in_audio'] ?? '')));
        $blob = trim("{$clause} {$example}");

        if ($blob === '') {
            return false;
        }

        foreach ($errorWords as $word) {
            if ($word === '') {
                continue;
            }
            if ($focus !== '' && ($focus === $word || str_contains($focus, $word))) {
                return true;
            }
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/u', $blob) === 1) {
                return true;
            }
        }

        return false;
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

    private function extractGrammarClauseSnippet(string $sentence, string $focusPoint): string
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

        return $sentence;
    }

    private function alignPatternsToErrors(array $patterns, array $feedback, array $errors): array
    {
        $validExamples = $this->buildValidExampleSet($feedback, $errors);
        $countsById = $this->countErrorsByPatternId($feedback, $errors);
        $aligned = [];

        foreach ($patterns as $pattern) {
            if (! is_array($pattern)) {
                continue;
            }

            foreach (['examples', 'representative_examples', 'all_examples'] as $field) {
                if (! isset($pattern[$field]) || ! is_array($pattern[$field])) {
                    continue;
                }
                $pattern[$field] = array_values(array_filter(
                    $pattern[$field],
                    fn (mixed $ex) => is_string($ex) && $this->exampleInSet($ex, $validExamples),
                ));
            }

            $examples = $pattern['all_examples'] ?? $pattern['examples'] ?? [];
            if ($examples === []) {
                continue;
            }

            $id = (string) ($pattern['id'] ?? '');
            $count = $countsById[$id] ?? count($examples);
            $count = max($count, count($examples));

            $pattern['count'] = $count;
            $pattern['total_errors'] = $count;
            $pattern['title'] = $this->syncPatternTitleCount((string) ($pattern['title'] ?? ''), $count);

            $aligned[] = $pattern;
        }

        return $aligned;
    }

    private function countErrorsByPatternId(array $feedback, array $errors): array
    {
        $counts = [];

        foreach ($this->allErrors($feedback, $errors) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = $this->patternIdForError($row);
            if ($id === '') {
                continue;
            }
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }

        return $counts;
    }

    private function patternIdForError(array $row): string
    {
        $category = (string) ($row['category'] ?? '');

        return match (true) {
            str_contains($category, 'academic') || str_contains($category, 'vocabulary') => 'blank_academic_vocabulary',
            $category === 'final_letter_typo' => 'final_letter_typo',
            in_array($category, ['truncated_typing', 'plural_missing_s'], true) => 'truncated_typing',
            str_contains($category, 'contraction') || str_contains($category, 'apostrophe') => 'contraction',
            default => $category !== '' ? $category : '',
        };
    }

    private function allErrors(array $feedback, array $errors): array
    {
        $rows = $errors;
        foreach (self::ERROR_LIST_KEYS as $key) {
            if (! isset($feedback[$key]) || ! is_array($feedback[$key])) {
                continue;
            }
            $rows = array_merge($rows, $feedback[$key]);
        }

        return $rows;
    }

    private function buildValidExampleSet(array $feedback, array $errors): array
    {
        $set = [];

        foreach ($this->allErrors($feedback, $errors) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $pair = $this->examplePairKey($row);
            if ($pair !== '') {
                $set[$pair] = true;
            }
        }

        return $set;
    }

    private function examplePairKey(array $row): string
    {
        $expected = trim((string) ($row['expected'] ?? ''));
        if ($expected === '') {
            return '';
        }
        $actual = trim((string) ($row['actual'] ?? ''));
        if ($actual === '' || $actual === '(trống)') {
            $actual = '(trống)';
        }

        return mb_strtolower("{$expected} → {$actual}");
    }

    private function exampleInSet(string $example, array $validExamples): bool
    {
        return isset($validExamples[mb_strtolower(trim($example))]);
    }

    private function syncPatternTitleCount(string $title, int $count): string
    {
        $base = preg_replace('/\s*\(\d+x\)\s*$/u', '', trim($title)) ?? trim($title);
        if ($base === '') {
            return $title;
        }

        return $count > 1 ? "{$base} ({$count}x)" : $base;
    }

    private function collectErrorWords(array $feedback, array $errors): array
    {
        $words = [];

        foreach ($this->allErrors($feedback, $errors) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $w = mb_strtolower(trim((string) ($row['expected'] ?? '')));
            if ($w !== '') {
                $words[$w] = true;
            }
        }

        return array_keys($words);
    }

    private function sanitizeDiagnosisSummary(array $summary, array $feedback): array
    {
        $allowedTokens = $this->reportErrorTokens($feedback);
        $lines = is_array($summary['diagnosis'] ?? null) ? $summary['diagnosis'] : [];
        $sanitized = [];

        foreach ($lines as $line) {
            if (! is_string($line) || trim($line) === '') {
                continue;
            }
            $line = $this->sanitizeDiagnosisLine($line, $allowedTokens, $feedback);
            if ($line !== '') {
                $sanitized[] = $line;
            }
        }

        $summary['diagnosis'] = array_slice(
            $sanitized,
            0,
            (int) config('ai_coach.report.max_diagnosis_lines', 4),
        );

        return $summary;
    }

    private function reportErrorTokens(array $feedback): array
    {
        $tokens = [];
        foreach ($this->allErrors($feedback, []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach (['expected', 'actual'] as $field) {
                $value = mb_strtolower(trim((string) ($row[$field] ?? '')));
                if ($value !== '' && $value !== '(trống)') {
                    $tokens[] = $value;
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    private function sanitizeDiagnosisLine(string $line, array $allowedTokens, array $feedback): string
    {
        if (! preg_match('/\bvd\.\s*(.+)$/ui', $line, $matches)) {
            return $line;
        }

        $examplePart = trim((string) ($matches[1] ?? ''));
        $examples = preg_split('/[,;]/u', $examplePart) ?: [];
        $valid = [];

        foreach ($examples as $example) {
            $example = trim(preg_replace('/[).]+$/u', '', trim($example)) ?? trim($example));
            if ($example === '') {
                continue;
            }
            if ($this->diagnosisExampleInReport($example, $allowedTokens, $feedback)) {
                $valid[] = $example;
            }
        }

        if ($valid === []) {
            return trim((string) (preg_replace('/\s*\(?vd\..*$/ui', '.', $line) ?? $line));
        }

        $prefix = trim((string) (preg_replace('/\s*\(?vd\..*$/ui', '', $line) ?? $line));

        return rtrim($prefix, '.') . ' (vd. ' . implode(', ', array_slice($valid, 0, 2)) . ').';
    }

    private function diagnosisExampleInReport(string $example, array $allowedTokens, array $feedback): bool
    {
        $exampleLower = mb_strtolower($example);
        if (str_contains($exampleLower, '→')) {
            return isset($this->buildValidExampleSet($feedback, [])[ $exampleLower ]);
        }

        foreach ($allowedTokens as $token) {
            if ($token !== '' && str_contains($exampleLower, $token)) {
                return true;
            }
        }

        return false;
    }

    private function refineDiagnosisSummary(array $summary, array $feedback, array $errors): array
    {
        $listening = (int) ($summary['listening_score'] ?? 0);
        $typing = (int) ($summary['typing_score'] ?? 0);
        $typingErrors = is_array($feedback['typing_errors'] ?? null) ? count($feedback['typing_errors']) : 0;
        $listeningErrors = is_array($feedback['listening_errors'] ?? null) ? count($feedback['listening_errors']) : 0;

        $listeningStrongMin = (int) config('ai_coach.report.diagnosis_consistency.listening_strong_min', 80);
        $typingWeakMax = (int) config('ai_coach.report.diagnosis_consistency.typing_weak_max', 50);
        $academicLineMinListening = (int) config('ai_coach.report.diagnosis_consistency.academic_line_min_listening', 82);

        $lines = is_array($summary['diagnosis'] ?? null) ? $summary['diagnosis'] : [];
        $lines = array_values(array_filter($lines, fn (mixed $l) => is_string($l) && trim($l) !== ''));

        if ($listening >= $listeningStrongMin && $typing < $typingWeakMax && $typingErrors >= $listeningErrors && $typingErrors > 0) {
            $lines[0] = 'Nghe khá tốt — điểm bài chủ yếu bị kéo bởi lỗi gõ phím.';
        } elseif ($listening >= $listeningStrongMin) {
            $lines[0] = 'Nghe khá tốt — chủ yếu trượt ở chi tiết nhỏ, không phải nhầm nghĩa lớn.';
        }

        $lines = array_values(array_filter($lines, function (string $line) use ($listening, $feedback, $academicLineMinListening): bool {
            $lower = mb_strtolower($line);
            if ($listening >= $academicLineMinListening && (str_contains($lower, 'chuyên ngành') || str_contains($lower, 'học thuật'))) {
                foreach ($feedback['blank_word_analysis'] ?? [] as $row) {
                    if (is_array($row) && str_contains((string) ($row['category'] ?? ''), 'academic')) {
                        return true;
                    }
                }

                return false;
            }

            return true;
        }));

        if ($typingErrors > $listeningErrors && $typing < $typingWeakMax && ! $this->linesContainTypingHint($lines)) {
            $lines[] = 'Có xu hướng gõ thiếu hoặc sai ký tự cuối — nên đọc lại từng từ trước khi nộp.';
        }

        $summary['diagnosis'] = $lines;

        return $summary;
    }

    private function linesContainTypingHint(array $lines): bool
    {
        foreach ($lines as $line) {
            if (str_contains(mb_strtolower($line), 'gõ')) {
                return true;
            }
        }

        return false;
    }

    private function validateAndRepair(array $feedback): array
    {
        foreach (self::ERROR_LIST_KEYS as $key) {
            if (! isset($feedback[$key]) || ! is_array($feedback[$key])) {
                continue;
            }
            $feedback[$key] = array_map(function (mixed $row) use ($feedback) {
                if (! is_array($row)) {
                    return $row;
                }

                return $this->repairErrorCopyIfInvalid($row, $feedback);
            }, $feedback[$key]);
        }

        $feedback['pronunciation_analysis'] = $this->ensurePronunciationAnalysis(
            is_array($feedback['pronunciation_analysis'] ?? null) ? $feedback['pronunciation_analysis'] : [],
            $feedback,
        );

        if (isset($feedback['listening_patterns']) && is_array($feedback['listening_patterns'])) {
            $feedback['listening_patterns'] = array_map(function (array $pattern) use ($feedback) {
                $id = (string) ($pattern['id'] ?? '');
                $examples = $pattern['all_examples'] ?? $pattern['examples'] ?? [];
                $count = count($examples);
                $pattern['count'] = $count;
                $pattern['total_errors'] = $count;
                $pattern['title'] = $this->syncPatternTitleCount((string) ($pattern['title'] ?? ''), $count);

                return $pattern;
            }, array_values(array_filter($feedback['listening_patterns'], 'is_array')));
        }

        $feedback['sentence_patterns'] = [];
        $feedback['learning_recommendation'] = '';

        if (isset($feedback['grammar_highlights']) && is_array($feedback['grammar_highlights'])) {
            $feedback['grammar_highlights'] = array_values(array_filter(
                $feedback['grammar_highlights'],
                fn (mixed $item) => is_array($item)
                    && trim((string) ($item['formula'] ?? '')) !== ''
                    && trim((string) ($item['example_in_audio'] ?? '')) !== '',
            ));
        }

        return $feedback;
    }

    private function repairErrorCopyIfInvalid(array $item, array $feedback): array
    {
        $lvt = $this->resolveLvt($item);

        if ($lvt === 'listening' && $this->containsTypingCopy((string) ($item['reason'] ?? ''))) {
            return $this->normalizeListeningErrorItem($item);
        }

        if ($lvt === 'typing' && $this->containsPhonemeLanguage((string) ($item['reason'] ?? ''))) {
            return $this->normalizeTypingErrorItem($item);
        }

        return $item;
    }

    private function shortContext(string $context): string
    {
        $context = trim(preg_replace('/\s+/u', ' ', $context) ?? $context);

        return mb_strlen($context) > 72 ? mb_substr($context, 0, 69) . '...' : $context;
    }
}
