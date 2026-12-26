<?php

namespace App\Services\AiCoach\Enrichment;

use App\Services\AiCoach\Validation\AiCoachPhoneticsAnalyzer;
use App\Services\AiCoach\Support\AiCoachRuleExplanationService;
use App\Services\AiCoach\Phonetics\AiCoachFactsEngine;
use App\Services\AiCoach\Validation\AiCoachPhoneticValidator;
use App\Services\AiCoach\Phonetics\AiCoachSentencePhoneticContextService;
use App\Services\AiCoach\Validation\AiCoachFeedbackIntegrityService;
use App\Services\AiCoach\Validation\AiCoachLearnerCopySanitizer;
use App\Services\AiCoach\Validation\AiCoachLegacyContentDetector;
use App\Services\AiCoach\Support\AiCoachLessonLexiconService;
use App\Services\AiCoach\Phonetics\IpaLookupService;
use App\Services\AiCoach\Phonetics\AiCoachPhoneticFocusService;
use App\Services\AiCoach\Phonetics\AiCoachPronunciationAnalysisGate;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

class AiCoachFeedbackEnricher
{
    public function __construct(
        private readonly AiCoachPhoneticsAnalyzer $phonetics,
        private readonly AiCoachRuleExplanationService $ruleExplanation,
        private readonly AiCoachFactsEngine $factsEngine,
        private readonly AiCoachPedagogicalNarratorService $pedagogicalNarrator,
        private readonly AiCoachPhoneticValidator $phoneticValidator,
        private readonly AiCoachSentencePhoneticContextService $sentencePhoneticContext,
        private readonly AiCoachLearnerCopySanitizer $learnerCopySanitizer,
        private readonly AiCoachLegacyContentDetector $legacyDetector,
        private readonly AiCoachPatternDetector $patternDetector,
        private readonly AiCoachLessonLexiconService $lessonLexicon,
        private readonly AiCoachOverallAssessmentPolisher $assessmentPolisher,
        private readonly AiCoachDiagnosisSummarizer $diagnosisSummarizer,
        private readonly AiCoachFeedbackIntegrityService $feedbackIntegrity,
    ) {}

    public function enrich(
        array $feedback,              
        array $errorStats = [],       
        array $normalizedTokens = [], 
        array $positionIndexes = [],  
        float $accuracy = 0.0,        
    ): array {
        $errors = $errorStats['errors'] ?? []; 
        
        $patterns = $feedback['listening_patterns'] ?? $errorStats['listening_patterns'] ?? [];

        if (is_array($patterns)) {
            $feedback['listening_patterns'] = array_map(
                fn (array $p) => $this->enrichPattern($p, $errors), 
                array_values(array_filter($patterns, 'is_array')), 
            );
        }

        $feedback['connected_speech_notes'] = $this->mergeNotes(
            $feedback['connected_speech_notes'] ?? [], 
            $this->sentencePhoneticContext->buildConnectedSpeechNotes($errors, $normalizedTokens), 
        );

        $feedback['blank_word_analysis'] = $this->enrichMisheardList(
            $feedback['blank_word_analysis'] ?? [],
            $errors,
            $normalizedTokens,
        );

        $feedback['key_errors'] = $this->enrichMisheardList(
            $feedback['key_errors'] ?? [],
            $errors,
            $normalizedTokens,
        );

        if (isset($feedback['misheard_analysis']) && is_array($feedback['misheard_analysis'])) {
            $feedback['misheard_analysis'] = $feedback['key_errors'];
        }

        $feedback['vocabulary_highlights'] = $this->pedagogicalNarrator->enrichVocabularyHighlights(
            $this->enrichVocabularyHighlights(
                $feedback['vocabulary_highlights'] ?? [],
                $errors,
            ),
        );

        $errors = is_array($errorStats['errors'] ?? null) ? $errorStats['errors'] : [];
        $errorFacts = $this->factsEngine->buildFromErrors($errors, 12, $normalizedTokens); 
        $academicFacts = $this->factsEngine->buildAcademicWordFacts( 
            $normalizedTokens,
            $errors,
            $positionIndexes,
        );
        $lessonExcerpt = $this->lessonLexicon->buildLessonExcerpt($normalizedTokens); 
        $narratives = $this->pedagogicalNarrator->narrate($errorFacts, $academicFacts, $lessonExcerpt);
        
        $feedback['pronunciation_analysis'] = $this->sanitizePronunciationAnalysis(
            $narratives['pronunciation_analysis'] ?? [],
            $errorFacts,
        );
        $feedback['academic_words'] = $narratives['academic_words']; 
        $feedback['pronunciation_notes'] = []; 

        $lessonScan = $this->lessonLexicon->scanLesson(
            $normalizedTokens,
            $positionIndexes,
            $errors,
            12,
        );
        $verifiedPraise = $this->lessonLexicon->verifiedHardWordsForPraise(
            $lessonScan,
            $errorStats['correct_words'] ?? [],
            4,
        );
        $feedback['overall_assessment'] = $this->assessmentPolisher->polish(
            (string) ($feedback['overall_assessment'] ?? ''),
            $verifiedPraise,
            $accuracy > 0 ? $accuracy : (float) ($feedback['accuracy_score'] ?? 0),
            $feedback['listening_patterns'] ?? [],
        );

        $feedback = $this->learnerCopySanitizer->sanitizeFeedback($feedback);

        if (is_array($feedback['listening_patterns'] ?? null)) {
            $errorsForAlign = is_array($feedback['key_errors'] ?? null) && $feedback['key_errors'] !== []
                ? $feedback['key_errors']
                : $errors;
            $feedback['listening_patterns'] = $this->patternDetector->alignListeningDominantTitles(
                $feedback['listening_patterns'],
                $errorsForAlign,
            );
        }

        $feedback = $this->sanitizeAllErrorPhonetics($feedback);

        $feedback = $this->learnerCopySanitizer->dedupeFeedbackProse($feedback);

        if (is_array($feedback['listening_patterns'] ?? null)) {
            $feedback['listening_patterns'] = $this->diagnosisSummarizer->capPatterns($feedback['listening_patterns']);
        }

        $feedback = $this->feedbackIntegrity->apply($feedback, $errorStats);

        $split = $this->diagnosisSummarizer->splitErrors(
            is_array($feedback['key_errors'] ?? null) ? $feedback['key_errors'] : [],
            (int) config('ai_coach.report.max_errors_per_bucket', 10),
        );
        $feedback['listening_errors'] = $split['listening'];
        $feedback['typing_errors'] = $split['typing'];

        if ($feedback['listening_errors'] === []) {
            $feedback['connected_speech_notes'] = [];
        }

        $feedback['diagnosis_summary'] = $this->diagnosisSummarizer->build($feedback, $errorStats, $accuracy);
        $feedback['diagnosis_summary'] = $this->feedbackIntegrity->refineDiagnosisOnly(
            $feedback['diagnosis_summary'],
            $feedback,
            is_array($errorStats['errors'] ?? null) ? $errorStats['errors'] : [],
        );

        return $this->feedbackIntegrity->finalize($feedback);
    }

    private function mergeNotes(array $existing, array ...$generatedLists): array
    {
        $merged = array_values(array_filter($existing, fn ($n) => is_string($n) && trim($n) !== ''));

        foreach ($generatedLists as $generated) {
            $merged = array_merge(
                $merged,
                array_values(array_filter($generated, fn ($n) => is_string($n) && trim($n) !== '')),
            );
        }

        return array_slice(array_values(array_unique($merged)), 0, 6);
    }

    private function enrichMisheardList(array $items, array $errors, array $tokens = []): array
    {
        $errorByExpected = [];
        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $key = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            if ($key !== '') {
                $errorByExpected[$key] = $error;
            }
        }

        $result = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $expected = trim((string) ($item['expected'] ?? ''));
            $source = $errorByExpected[mb_strtolower($expected)] ?? null;

            if (is_array($source)) {
                if (trim((string) ($item['context_phrase'] ?? '')) === '') {
                    $item['context_phrase'] = trim((string) ($source['context_phrase'] ?? ''));
                }
                if (trim((string) ($item['category'] ?? '')) === '' || ($item['category'] ?? '') === 'unknown') {
                    $item['category'] = (string) ($source['category'] ?? $item['category'] ?? 'unknown');
                }
                foreach (['ipa_gb', 'ipa_us'] as $field) {
                    if (empty($item[$field]) && ! empty($source[$field])) {
                        $item[$field] = $source[$field];
                    }
                }
                foreach (['p', 'whisper_confidence'] as $field) {
                    if (! isset($item[$field]) && isset($source[$field]) && is_numeric($source[$field])) {
                        $item[$field] = $source[$field];
                    }
                }
            }

            $item = $this->applyRuleOverlay($item, is_array($source) ? $source : null, $tokens);

            $result[] = $item;
        }

        return $result;
    }

    private function enrichVocabularyHighlights(array $highlights, array $errors): array
    {
        $errorByWord = [];
        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $key = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            if ($key !== '') {
                $errorByWord[$key] = $error;
            }
        }

        $result = [];
        foreach ($highlights as $item) {
            if (! is_array($item)) {
                continue;
            }

            $word = trim((string) ($item['word'] ?? ''));
            $lower = mb_strtolower($word);
            $linked = $errorByWord[$lower] ?? null;

            $pronunciation = trim((string) ($item['pronunciation'] ?? ''));
            if ($pronunciation === '' || $this->phonetics->isPseudoIpa($pronunciation) || ! $this->phonetics->hasRealIpa($pronunciation)) {
                $item['pronunciation'] = '';
            }

            $why = trim((string) ($item['why_hard_to_hear'] ?? ''));
            if ($why !== '' && ($this->phonetics->isGenericPhoneticNote($why) || $this->legacyDetector->isOllamaLegacyCopy($why)
                || ! $this->phoneticValidator->isPhoneticsOnly($why))) {
                $item['why_hard_to_hear'] = '';
            }

            if (empty($item['ipa_gb']) && empty($item['ipa_us'])) {
                $ipa = app(IpaLookupService::class)->lookup($word);
                if ($ipa['ipa_gb'] !== null) {
                    $item['ipa_gb'] = $ipa['ipa_gb'];
                }
                if ($ipa['ipa_us'] !== null) {
                    $item['ipa_us'] = $ipa['ipa_us'];
                }
            }

            $result[] = $item;
        }

        return $result;
    }

    private function enrichPattern(array $pattern, array $errors): array
    {
        $dynamic = $this->buildPatternPronunciationFromExamples($pattern, $errors);
        $pattern['pronunciation_note'] = $dynamic !== '' ? $dynamic : '';

        $strategy = trim((string) ($pattern['listening_strategy'] ?? ''));
        if ($strategy === '' || str_contains($strategy, '(trống)') || preg_match('/→\s*$/u', $strategy)) {
            $pattern['listening_strategy'] = $this->patternDetector->buildListeningStrategy($pattern);
        }

        $aligned = $this->patternDetector->alignListeningDominantTitles([$pattern], $errors);

        return $aligned[0] ?? $pattern;
    }

    private function buildPatternPronunciationFromExamples(array $pattern, array $errors): string
    {
        $errorByExpected = [];
        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $key = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            if ($key !== '') {
                $errorByExpected[$key] = $error;
            }
        }

        $examples = array_values(array_filter(
            array_map('strval', $pattern['representative_examples'] ?? $pattern['examples'] ?? []),
            fn (string $ex) => $this->patternDetector->isUsableExamplePair($ex),
        ));

        $lines = [];
        $phoneticFocus = app(AiCoachPhoneticFocusService::class);
        $ipaLookup = app(IpaLookupService::class);

        foreach (array_slice($examples, 0, 2) as $example) {
            [$expected, $actual] = array_map('trim', explode('→', $example, 2));
            $source = $errorByExpected[mb_strtolower($expected)] ?? null;
            if ($source === null) {
                continue;
            }

            $actual = trim((string) ($source['actual'] ?? $actual));
            if ($actual === '(trống)') {
                $actual = '';
            }

            if ($this->patternDetector->isTypingOnlyCategory((string) ($source['category'] ?? ''))) {
                continue;
            }
            if ($phoneticFocus->isExcludedFromPhoneticAnalysis($source)) {
                continue;
            }

            $fact = $this->factsEngine->buildErrorFact($source);
            $tip = $phoneticFocus->stripAnalysisArrowPrefix(trim((string) ($fact['phonetic_seed'] ?? '')));
            if ($tip === '') {
                continue;
            }

            $ipa = $ipaLookup->lookup($expected);
            $ipaBlock = $ipaLookup->formatDisplayForLearner($ipa['ipa_gb'], $ipa['ipa_us']);
            $pairLine = "{$expected} → {$actual}: {$tip}";
            $lines[] = $ipaBlock !== '' ? "{$pairLine}\n{$ipaBlock}" : $pairLine;
        }

        return implode("\n", $lines);
    }

    private function applyRuleOverlay(array $item, ?array $source = null, array $tokens = []): array
    {
        $word = trim((string) ($item['expected'] ?? ''));
        $actual = trim((string) ($item['actual'] ?? ''));
        if ($actual === '(trống)') {
            $actual = '';
        }

        if ($word === '') {
            return $this->finalizeErrorItem($item);
        }

        unset($item['listening_tip']);
        $item['phonetic_note'] = '';

        $category = (string) ($item['category'] ?? 'unknown');
        $context = trim((string) ($item['context_phrase'] ?? ''));
        $whisperP = $this->resolveWhisperP($item, $source);

        $rule = $this->ruleExplanation->generateFromCandidate([
            'word' => $word,
            'actual' => $actual,
            'context' => $context,
            'context_phrase' => $context,
            'category' => $category,
        ]);

        $item['reason'] = $rule['reason'];
        $item['grammar_note'] = $rule['grammar_note'];
        $item['whisper_p'] = $whisperP;

        if (app(AiCoachPhoneticFocusService::class)->isExcludedFromPhoneticAnalysis([
            'expected' => $word,
            'category' => $category,
        ])) {
            unset($item['ipa_gb'], $item['ipa_us']);
            $item['phonetic_note'] = '';

            return $this->finalizeErrorItem($item);
        }

        $fact = $this->factsEngine->buildErrorFact([
            'expected' => $word,
            'actual' => $actual,
            'category' => $category,
            'context_phrase' => $context,
            'p' => $whisperP,
            'token_index' => is_array($source) ? (int) ($source['token_index'] ?? -1) : -1,
        ], $tokens);

        $this->attachFactFields($item, $fact);
        $item['listening_vs_typing'] = (string) ($fact['listening_vs_typing'] ?? 'unknown');
        $item['category_label'] = $this->resolveCategoryLabel($category, $item['listening_vs_typing']);

        $ipaGb = $fact['ipa_gb'] ?? $item['ipa_gb'] ?? null;
        $ipaUs = $fact['ipa_us'] ?? $item['ipa_us'] ?? null;
        $phoneticExplanation = trim((string) ($fact['phonetic_seed'] ?? ''));
        if ($phoneticExplanation === '' || ! str_contains($phoneticExplanation, '→')) {
            $phoneticExplanation = app(AiCoachPhoneticFocusService::class)->buildAnalysisSeed($fact);
        }
        $diffType = (string) ($fact['diff_type'] ?? '');
        $skipIpa = in_array($diffType, ['typing_slip', 'formatting'], true)
            || trim((string) ($item['reason'] ?? '')) !== '';

        $item['phonetic_note'] = $this->phoneticValidator->composeSlimLearnerPhoneticNote(
            $skipIpa
                ? $this->phoneticValidator->sanitizeOrEmpty(
                    app(IpaLookupService::class)->stripIpaFromText($phoneticExplanation),
                )
                : $phoneticExplanation,
            is_string($fact['missing_phoneme'] ?? null) ? (string) $fact['missing_phoneme'] : null,
        );

        $arrowReason = $this->buildReasonFromSeed($word, $actual, $phoneticExplanation, $context);
        if ($arrowReason !== '') {
            $item['reason'] = $arrowReason;
        }
        if ($this->shouldSuppressGrammarNote($diffType, $category)) {
            $item['grammar_note'] = '';
        }

        return $this->finalizeErrorItem($item);
    }

    private function buildReasonFromSeed(string $word, string $actual, string $seed, string $context): string
    {
        $seed = trim($seed);
        if ($seed === '' || $actual === '') {
            return '';
        }

        $ctxSuffix = $context !== '' ? ' (' . $this->shortContextPhrase($context) . ')' : '';
        $arrowPrefix = "{$word} → {$actual}:";

        if (str_contains($seed, '→') && str_contains($seed, ':')) {
            $afterColon = trim((string) preg_replace('/^[^:]+:/us', '', $seed, 1));
            $firstSentence = trim((string) (preg_split('/[.!?]/u', $afterColon)[0] ?? $afterColon));

            return $firstSentence !== ''
                ? "{$arrowPrefix} {$firstSentence}{$ctxSuffix}"
                : "{$arrowPrefix}{$ctxSuffix}";
        }

        return "{$arrowPrefix} {$seed}{$ctxSuffix}";
    }

    private function shortContextPhrase(string $context): string
    {
        $context = trim(preg_replace('/\s+/u', ' ', $context) ?? $context);

        return mb_strlen($context) > 72 ? mb_substr($context, 0, 69) . '...' : $context;
    }

    private function shouldSuppressGrammarNote(string $diffType, string $category): bool
    {
        if (in_array($diffType, ['suffix_truncation', 'typing_slip', 'char_substitution', 'whole_word_substitution', 'formatting'], true)) {
            return true;
        }

        return in_array($category, ['truncated_typing', 'near_sound', 'plural_missing_s', 'spelling'], true);
    }

    private function resolveCategoryLabel(string $category, string $listeningVsTyping): string
    {
        $labels = config('ai_coach.pattern_labels', []);
        if (in_array($category, ['truncated_typing', 'final_letter_typo'], true)
            && in_array($listeningVsTyping, ['listening', 'mixed'], true)
            && ! empty($labels['listening_suffix'])) {
            return (string) $labels['listening_suffix'];
        }

        return $this->patternDetector->humanCategoryLabel($category);
    }

    private function resolveWhisperP(array $item, ?array $source): ?float
    {
        foreach ([$item, $source] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (isset($row['whisper_p']) && is_numeric($row['whisper_p'])) {
                return (float) $row['whisper_p'];
            }
            if (isset($row['p']) && is_numeric($row['p'])) {
                return (float) $row['p'];
            }
            if (isset($row['whisper_confidence']) && is_numeric($row['whisper_confidence'])) {
                return (float) $row['whisper_confidence'];
            }
        }

        return null;
    }

    private function attachFactFields(array &$item, array $fact): void
    {
        if (isset($fact['whisper_confidence']) && is_numeric($fact['whisper_confidence'])) {
            $item['whisper_p'] = (float) $fact['whisper_confidence'];
        }
        if (! empty($fact['listening_vs_typing'])) {
            $item['listening_vs_typing'] = (string) $fact['listening_vs_typing'];
        }
        foreach (['phonetic_focus', 'missing_phoneme', 'missing_segment', 'ipa_gb', 'ipa_us'] as $field) {
            if (! empty($fact[$field])) {
                $item[$field] = $fact[$field];
            }
        }
    }

    private function finalizeErrorItem(array $item): array
    {
        $note = trim((string) ($item['phonetic_note'] ?? ''));
        if ($note === '') {
            return $item;
        }

        if ($this->legacyDetector->isOllamaLegacyCopy($note)) {
            $item['phonetic_note'] = '';

            return $item;
        }

        if ($this->phoneticValidator->isPhoneticsOnly($note)) {
            if (trim((string) ($item['reason'] ?? '')) !== '' && str_contains($note, 'Anh-Mỹ')) {
                $item['phonetic_note'] = app(IpaLookupService::class)->stripIpaFromText($note);
            }

            return $item;
        }

        $explanation = app(IpaLookupService::class)->stripIpaFromText($note);
        $ipaGb = is_string($item['ipa_gb'] ?? null) && $item['ipa_gb'] !== '' ? $item['ipa_gb'] : null;
        $ipaUs = is_string($item['ipa_us'] ?? null) && $item['ipa_us'] !== '' ? $item['ipa_us'] : null;

        $item['phonetic_note'] = $this->phoneticValidator->composeValidatedPhoneticNote(
            $ipaGb,
            $ipaUs,
            $explanation,
        );

        $item['phonetic_note'] = app(IpaLookupService::class)->normalizeUserFacingLabels((string) $item['phonetic_note']);

        return $item;
    }

    private function sanitizeAllErrorPhonetics(array $feedback): array
    {
        foreach (['key_errors', 'blank_word_analysis', 'misheard_analysis'] as $key) {
            if (! isset($feedback[$key]) || ! is_array($feedback[$key])) {
                continue;
            }
            $feedback[$key] = array_map(
                fn (mixed $item) => is_array($item) ? $this->finalizeErrorItem($item) : $item,
                $feedback[$key],
            );
        }

        return $feedback;
    }

    private function sanitizePronunciationAnalysis(array $items, array $sourceFacts = []): array
    {
        $gate = app(AiCoachPronunciationAnalysisGate::class);
        $phoneticFocus = app(AiCoachPhoneticFocusService::class);
        $factByWord = [];

        foreach ($sourceFacts as $fact) {
            if (! is_array($fact)) {
                continue;
            }
            $key = mb_strtolower(trim((string) ($fact['word'] ?? '')));
            if ($key !== '') {
                $factByWord[$key] = $fact;
            }
        }

        $result = [];
        $seen = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $word = trim((string) ($item['word'] ?? ''));
            if ($word === '') {
                continue;
            }

            $key = mb_strtolower($word);
            if (isset($seen[$key])) {
                continue;
            }

            $sourceFact = $factByWord[$key] ?? $item;
            if (! $gate->isEligible($sourceFact)) {
                continue;
            }

            $analysis = $phoneticFocus->stripAnalysisArrowPrefix(trim((string) ($item['analysis'] ?? '')));
            if ($analysis === '' || $gate->isTypingLearnerCopy($analysis)) {
                $analysis = $phoneticFocus->buildListeningCoachingAnalysis($sourceFact);
            }

            if ($analysis === '' || $gate->isTypingLearnerCopy($analysis)) {
                continue;
            }

            $analysis = $this->cleanPronunciationAnalysisText($analysis);
            if ($analysis !== '' && preg_match('/\/[^\/]{2,}\//u', $analysis)) {
                $analysis = app(IpaLookupService::class)->stripIpaFromText($analysis);
                $analysis = trim($analysis);
            }

            if ($analysis === '') {
                continue;
            }

            $seen[$key] = true;
            $result[] = [
                'word' => $word,
                'actual' => trim((string) ($item['actual'] ?? ($sourceFact['actual'] ?? ''))),
                'ipa_gb' => $item['ipa_gb'] ?? ($sourceFact['ipa_gb'] ?? null),
                'ipa_us' => $item['ipa_us'] ?? ($sourceFact['ipa_us'] ?? null),
                'phonetic_focus' => (string) ($item['phonetic_focus'] ?? ($sourceFact['phonetic_focus'] ?? '')),
                'missing_phoneme' => (string) ($item['missing_phoneme'] ?? ($sourceFact['missing_phoneme'] ?? '')),
                'missing_segment' => (string) ($item['missing_segment'] ?? ($sourceFact['missing_segment'] ?? '')),
                'context_phrase' => trim((string) ($item['context_phrase'] ?? ($sourceFact['context_phrase'] ?? ''))),
                'listening_vs_typing' => (string) ($item['listening_vs_typing'] ?? ($sourceFact['listening_vs_typing'] ?? 'listening')),
                'analysis' => $analysis,
            ];
        }

        foreach ($sourceFacts as $fact) {
            if (! is_array($fact) || ! $gate->isEligible($fact)) {
                continue;
            }
            $word = trim((string) ($fact['word'] ?? ''));
            $key = mb_strtolower($word);
            if ($word === '' || isset($seen[$key])) {
                continue;
            }

            $analysis = $phoneticFocus->buildListeningCoachingAnalysis($fact);
            if ($analysis === '' || $gate->isTypingLearnerCopy($analysis)) {
                continue;
            }

            $seen[$key] = true;
            $result[] = [
                'word' => $word,
                'actual' => trim((string) ($fact['actual'] ?? '')),
                'ipa_gb' => $fact['ipa_gb'] ?? null,
                'ipa_us' => $fact['ipa_us'] ?? null,
                'phonetic_focus' => (string) ($fact['phonetic_focus'] ?? ''),
                'missing_phoneme' => (string) ($fact['missing_phoneme'] ?? ''),
                'missing_segment' => (string) ($fact['missing_segment'] ?? ''),
                'context_phrase' => trim((string) ($fact['context_phrase'] ?? '')),
                'listening_vs_typing' => (string) ($fact['listening_vs_typing'] ?? 'listening'),
                'analysis' => $this->cleanPronunciationAnalysisText($analysis),
            ];
        }

        $limit = (int) config('ai_coach.report.max_pronunciation_items', 8);

        return array_slice(array_values($result), 0, $limit);
    }

    private function cleanPronunciationAnalysisText(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $patterns = [
            '/Âm thanh từ này trong bài khá rõ[^.!?]*[.!?]?\s*/ui',
            '/Âm trong bài khá rõ[^.!?]*[.!?]?\s*/ui',
            '/Âm thanh rõ ràng[^.!?]*[.!?]?\s*/ui',
            '/âm trong bài khá rõ[^.!?]*[.!?]?\s*/ui',
            '/Giọng đồng hành gợi ý[^.!?]*[.!?]?\s*/ui',
            '/Gợi ý:\s*Hãy nghe lại[^.!?]*[.!?]?\s*/ui',
            '/Cặp từ \'\'[^\'"]+\'\' và \'\'[^\'"]+\'\'[^.!?]*[.!?]?\s*/ui',
            '/Cặp từ "[^"]+" và "[^"]+"[^.!?]*[.!?]?\s*/ui',
            '/Cặp "[^"]+" \/ "[^"]+" — khác biệt âm vị gợi ý:[^.!?]*[.!?]?\s*/ui',
        ];

        foreach ($patterns as $pattern) {
            $text = trim(preg_replace($pattern, '', $text) ?? $text);
        }

        $text = preg_replace('/\s{2,}/u', ' ', $text) ?? $text;

        return trim($text);
    }

}
