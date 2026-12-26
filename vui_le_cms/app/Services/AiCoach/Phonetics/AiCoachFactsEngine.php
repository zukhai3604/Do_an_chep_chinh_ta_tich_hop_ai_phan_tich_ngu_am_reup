<?php

namespace App\Services\AiCoach\Phonetics;

use App\Services\AiCoach\Support\AiCoachRuleExplanationService;
use App\Services\AiCoach\Support\AiCoachLessonLexiconService;
use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

class AiCoachFactsEngine
{
    public function __construct(
        private readonly IpaLookupService $ipaLookup,
        private readonly AiCoachRuleExplanationService $ruleExplanation,
        private readonly AiCoachPatternDetector $patternDetector,
        private readonly AiCoachPhoneticFocusService $phoneticFocus,
        private readonly AiCoachSentencePhoneticContextService $sentenceContext,
        private readonly AiCoachErrorFamilyClassifier $errorFamilyClassifier,
        private readonly AiCoachLessonLexiconService $lessonLexicon,
    ) {}

    public function buildFromErrors(array $errors, int $limit = 12, array $tokens = []): array
    {
        $facts = [];
        $seen = [];

        $sorted = $this->prioritizeErrorsForPhonetics($errors);

        foreach ($sorted as $error) {
            if (! is_array($error)) {
                continue;
            }
            if ($this->phoneticFocus->isExcludedFromPhoneticAnalysis($error)) {
                continue;
            }
            $word = trim((string) ($error['expected'] ?? ''));
            $actual = trim((string) ($error['actual'] ?? ''));
            if ($actual === '(trống)') {
                $actual = '';
            }
            $key = mb_strtolower($word);
            if ($word === '' || isset($seen[$key])) {
                continue;
            }

            $fact = $this->buildErrorFact($error, $tokens);
            if (($fact['diff_type'] ?? '') === 'typing_slip') {
                continue;
            }

            if (! app(AiCoachPronunciationAnalysisGate::class)->isEligible($fact)) {
                continue;
            }

            $facts[] = $fact;
            $seen[$key] = true;

            if (count($facts) >= $limit) {
                break;
            }
        }

        return $facts;
    }

    private function prioritizeErrorsForPhonetics(array $errors): array
    {
        $scored = [];
        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $actual = trim((string) ($error['actual'] ?? ''));
            if ($actual === '' || $actual === '(trống)') {
                continue;
            }
            $score = 50;
            $p = isset($error['p']) ? (float) $error['p'] : null;
            if ($p !== null && $p < (float) config('ai_coach.confidence.acoustic_low', 0.60)) {
                $score += 20;
            }
            $word = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            if ($this->patternDetector->estimateSyllableCount($word) >= 3) {
                $score += 15;
            }
            $scored[] = ['error' => $error, 'score' => $score];
        }

        usort($scored, fn ($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));

        $result = array_map(fn ($row) => $row['error'], $scored);

        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $actual = trim((string) ($error['actual'] ?? ''));
            if ($actual !== '' && $actual !== '(trống)') {
                continue;
            }
            $result[] = $error;
        }

        return $result;
    }

    public function buildAcademicWordFacts(
        array $tokens,
        array $errors,
        array $blankIndexes = [],
        int $limit = 8,
    ): array {
        $lessonRows = $this->lessonLexicon->scanLesson($tokens, $blankIndexes, $errors, max($limit, 12));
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
        foreach (array_slice($lessonRows, 0, $limit) as $row) {
            $core = trim((string) ($row['word'] ?? ''));
            $lower = mb_strtolower($core);
            if ($core === '') {
                continue;
            }
            $linked = $errorByWord[$lower] ?? null;
            $idx = (int) ($row['token_index'] ?? -1);

            $fact = $this->phoneticFocus->enrich([
                'word' => $core,
                'actual' => trim((string) ($linked['actual'] ?? ($row['user_typed'] ?? ''))),
                'ipa_gb' => $row['ipa_gb'] ?? null,
                'ipa_us' => $row['ipa_us'] ?? null,
                'syllables' => (int) ($row['syllables'] ?? 0),
                'word_length' => mb_strlen($lower),
                'whisper_confidence' => $row['whisper_confidence'] ?? null,
                'confidence_label' => $this->confidenceLabel($row['whisper_confidence'] ?? null),
                'academic_level' => (string) ($row['academic_level'] ?? ''),
                'difficulty_signals' => $this->difficultySignals(
                    $lower,
                    (int) ($row['syllables'] ?? 0),
                    isset($row['whisper_confidence']) ? (float) $row['whisper_confidence'] : null,
                    $linked,
                ),
                'error_type' => 'multi_syllable_vocabulary',
                'category' => 'vocabulary',
                'example_in_audio' => (string) ($row['example_in_audio'] ?? ''),
                'pronunciation' => (string) ($row['pronunciation'] ?? ''),
                'user_typed' => trim((string) ($row['user_typed'] ?? '')),
                'cefr' => null,
                'frequency_rank' => null,
            ]);

            if ($tokens !== [] && $idx >= 0) {
                $fact = $this->sentenceContext->enrichFact($fact, $tokens, $idx);
            }

            $fact['error_family'] = 'academic_vocabulary';
            $fact['phonetic_seed'] = $this->buildAcademicPhoneticSeed($fact);
            $fact['user_got_wrong'] = isset($errorByWord[$lower]);
            $fact['is_blank'] = in_array($idx, $blankIndexes, true);
            $result[] = $fact;
        }

        return $result;
    }

    private function buildAcademicPhoneticSeed(array $fact): string
    {
        $word = trim((string) ($fact['word'] ?? ''));
        $ipa = $this->ipaLookup->primarySlug(
            is_string($fact['ipa_gb'] ?? null) ? $fact['ipa_gb'] : null,
            is_string($fact['ipa_us'] ?? null) ? $fact['ipa_us'] : null,
        );
        $syllables = (int) ($fact['syllables'] ?? 0);
        $example = trim((string) ($fact['example_in_audio'] ?? ''));

        $parts = [];
        if ($ipa !== '') {
            $parts[] = "Đọc {$ipa}";
        }
        if ($syllables >= 3) {
            $parts[] = "từ {$syllables} âm tiết — chú ý trọng âm";
        }
        if ($example !== '') {
            $parts[] = 'trong bài: ' . app(AiCoachConnectedSpeechCopy::class)->quote(mb_substr($example, 0, 80));
        }

        $qWord = app(AiCoachConnectedSpeechCopy::class)->quote($word);

        return $parts !== [] ? implode('. ', $parts) . '.' : "Từ khó trong bài — nghe chậm để bắt đủ âm tiết của {$qWord}.";
    }

    public function buildErrorFact(array $error, array $tokens = []): array
    {
        $word = trim((string) ($error['expected'] ?? ''));   
        $actual = trim((string) ($error['actual'] ?? ''));   
        if ($actual === '(trống)') {
            $actual = ''; 
        }

        $category = (string) ($error['category'] ?? 'unknown'); 
        $context = trim((string) ($error['context_phrase'] ?? '')); 
        $p = isset($error['p']) ? (float) $error['p'] : null; 
        $lower = mb_strtolower($word);
        $syllables = $this->patternDetector->estimateSyllableCount($lower); 

        $rule = $this->ruleExplanation->generateFromCandidate([
            'word' => $word,
            'actual' => $actual,
            'context' => $context,
            'context_phrase' => $context,
            'category' => $category,
        ]);

        $ipa = $this->ipaLookup->lookup($word); 

        $fact = [
            'word' => $word,
            'actual' => $actual,
            'ipa_gb' => $ipa['ipa_gb'],           
            'ipa_us' => $ipa['ipa_us'],           
            'error_type' => $rule['error_type'],  
            'category' => $category,
            'context_phrase' => $context,
            'whisper_confidence' => $p,
            'confidence_label' => $this->confidenceLabel($p), 
            'syllables' => $syllables,
            'word_length' => mb_strlen($lower),
            'plural' => $rule['error_type'] === 'plural_missing_s' || str_ends_with($lower, 's'),
            'academic_level' => $this->patternDetector->classifyMissingVocabularyKey($lower),
            'difficulty_signals' => $this->difficultySignals($lower, $syllables, $p, $error),
            'reason' => $rule['reason'],
            'grammar_note' => $rule['grammar_note'],
            'listening_hint' => $rule['note'],
            'cefr' => null,
            'frequency_rank' => null,
        ];

        $fact = $this->phoneticFocus->enrich($fact);

        $tokenIndex = (int) ($error['token_index'] ?? -1); 

        return $this->finalizePhoneticFact($fact, $tokens, $tokenIndex);
    }

    private function finalizePhoneticFact(array $fact, array $tokens = [], int $tokenIndex = -1): array
    {
        if ($tokens !== [] && $tokenIndex >= 0) {
            
            $fact = $this->sentenceContext->enrichFact($fact, $tokens, $tokenIndex);
        }

        $fact['error_family'] = $this->errorFamilyClassifier->classify($fact);
        
        $fact['listening_vs_typing'] = $this->errorFamilyClassifier->resolveListeningVsTyping($fact);
        
        $fact['phonetic_seed'] = $this->phoneticFocus->buildAnalysisSeed($fact);

        return $fact;
    }

    public function difficultySignals(string $word, int $syllables, ?float $p, ?array $linkedError): array
    {
        $signals = [];

        if ($syllables >= 4) {
            $signals[] = 'multi_syllable_word';
        } elseif ($syllables >= 3 && mb_strlen($word) >= 10) {
            $signals[] = 'multi_syllable_word';
        }

        $level = $this->patternDetector->classifyMissingVocabularyKey($word);
        if ($level === 'academic_vocabulary') {
            $signals[] = 'academic_vocabulary';
        }

        $veryLow = (float) config('ai_coach.confidence.very_low', 0.35);
        $low = (float) config('ai_coach.confidence.low', 0.50);
        $acousticLow = (float) config('ai_coach.confidence.acoustic_low', 0.60);
        $high = (float) config('ai_coach.confidence.high', 0.90);

        if ($p !== null && $p < $veryLow) {
            $signals[] = 'very_low_whisper_confidence';
        } elseif ($p !== null && $p < $low) {
            $signals[] = 'low_whisper_confidence';
        } elseif ($p !== null && $p < $acousticLow) {
            $signals[] = 'acoustic_difficulty';
        } elseif ($p !== null && $p > $high) {
            $signals[] = 'high_whisper_confidence';
        }

        if ($linkedError !== null) {
            $category = (string) ($linkedError['category'] ?? '');
            if ($this->patternDetector->isTypingOnlyCategory($category)) {
                $signals[] = 'typing_error';
            }
            if (in_array($category, ['reduced_pronunciation', 'function_word', 'blank_weak_forms'], true)) {
                $signals[] = 'reduced_form';
            }
        }

        if (mb_strlen($word) >= 11) {
            $signals[] = 'long_word';
        }

        return array_values(array_unique($signals));
    }

    public function confidenceLabel(?float $p): string
    {
        if ($p === null) {
            return 'unknown';
        }

        $veryLow = (float) config('ai_coach.confidence.very_low', 0.35);
        $low = (float) config('ai_coach.confidence.low', 0.50);
        $moderate = (float) config('ai_coach.confidence.moderate', 0.75);

        if ($p < $veryLow) {
            return 'very_low';
        }
        if ($p < $low) {
            return 'low';
        }
        if ($p < $moderate) {
            return 'moderate';
        }

        return 'high';
    }
}
