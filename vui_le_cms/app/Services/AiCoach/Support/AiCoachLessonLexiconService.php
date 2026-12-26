<?php

namespace App\Services\AiCoach\Support;

use App\Services\AiCoach\Phonetics\IpaLookupService;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

class AiCoachLessonLexiconService
{
    private const EXCERPT_MAX_CHARS = 1400;

    public function __construct(
        private readonly AiCoachPatternDetector $patternDetector,
        private readonly IpaLookupService $ipaLookup,
    ) {}

    public function scanLesson(array $tokens, array $blankIndexes = [], array $errors = [], int $limit = 12): array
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

        $sentences = $this->buildSentences($tokens);
        $candidates = [];

        foreach ($tokens as $idx => $token) {
            if (! is_array($token)) {
                continue;
            }
            $core = trim((string) ($token['core'] ?? ''));
            $lower = mb_strtolower($core);
            if ($lower === '' || mb_strlen($lower) < 5 || ! preg_match('/^[a-zA-Z\-]+$/', $core)) {
                continue;
            }
            if (! $this->patternDetector->isHardVocabularyWord($lower)) {
                continue;
            }
            if ($this->patternDetector->isStrictFunctionWord($lower)) {
                continue;
            }
            if (preg_match('/\.(com|org|net|edu|gov)$/i', $lower)) {
                continue;
            }

            $score = $this->scoreWord($lower, $token, $idx, $blankIndexes, $errorByWord);
            if ($score < 28) {
                continue;
            }

            $ipa = $this->ipaLookup->lookup($core);
            $syllables = $this->patternDetector->estimateSyllableCount($lower);
            $level = $this->patternDetector->classifyMissingVocabularyKey($lower);
            $example = $this->findSentenceContaining($sentences, $core);
            if ($example === '') {
                $example = $this->wordWindow($tokens, (int) $idx);
            }

            $candidates[$lower] = [
                'word' => $core,
                'token_index' => (int) $idx,
                'score' => $score,
                'syllables' => $syllables,
                'academic_level' => $level,
                'ipa_gb' => $ipa['ipa_gb'],
                'ipa_us' => $ipa['ipa_us'],
                'pronunciation' => $this->ipaLookup->formatDisplayForLearner($ipa['ipa_gb'], $ipa['ipa_us']),
                'example_in_audio' => $example,
                'is_blank' => in_array((int) $idx, $blankIndexes, true),
                'user_got_wrong' => isset($errorByWord[$lower]),
                'user_typed' => trim((string) ($errorByWord[$lower]['actual'] ?? '')),
                'whisper_confidence' => isset($token['p']) ? (float) $token['p'] : null,
            ];
        }

        uasort($candidates, fn ($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));

        return array_slice(array_values($candidates), 0, $limit);
    }

    public function buildLessonExcerpt(array $tokens, int $maxChars = self::EXCERPT_MAX_CHARS): string
    {
        $parts = [];
        foreach ($tokens as $token) {
            if (! is_array($token)) {
                continue;
            }
            $raw = (string) ($token['word'] ?? '');
            if ($raw === "\n") {
                $parts[] = ' ';
                continue;
            }
            $core = trim((string) ($token['core'] ?? $raw));
            if ($core !== '') {
                $parts[] = $core;
            }
        }

        $text = trim(preg_replace('/\s+/u', ' ', implode(' ', $parts)) ?? '');
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }

        return mb_substr($text, 0, $maxChars - 3) . '...';
    }

    public function verifiedHardWordsForPraise(
        array $lessonScan,
        array $correctWords = [],
        int $limit = 4,
    ): array {
        $correctHard = [];
        foreach ($correctWords as $item) {
            if (! is_array($item)) {
                continue;
            }
            $word = trim((string) ($item['word'] ?? ''));
            $lower = mb_strtolower($word);
            if ($word === '' || ! $this->patternDetector->isHardVocabularyWord($lower)) {
                continue;
            }
            $correctHard[$lower] = $word;
        }

        $picked = [];
        foreach ($lessonScan as $row) {
            $lower = mb_strtolower((string) ($row['word'] ?? ''));
            if ($lower === '') {
                continue;
            }
            if (isset($correctHard[$lower])) {
                $picked[] = $row;
            }
        }

        foreach ($lessonScan as $row) {
            if (count($picked) >= $limit) {
                break;
            }
            $lower = mb_strtolower((string) ($row['word'] ?? ''));
            if ($lower === '' || $this->hasWord($picked, $lower)) {
                continue;
            }
            if (($row['academic_level'] ?? '') === 'academic_vocabulary' || (int) ($row['syllables'] ?? 0) >= 4) {
                $picked[] = $row;
            }
        }

        return array_slice($picked, 0, $limit);
    }

    private function scoreWord(
        string $lower,
        array $token,
        int $idx,
        array $blankIndexes,
        array $errorByWord,
    ): int {
        $score = 0;
        $syllables = $this->patternDetector->estimateSyllableCount($lower);
        $p = isset($token['p']) ? (float) $token['p'] : null;

        if ($this->patternDetector->classifyMissingVocabularyKey($lower) === 'academic_vocabulary') {
            $score += 40;
        }
        if ($this->patternDetector->classifyMissingVocabularyKey($lower) === 'multi_syllable_vocabulary') {
            $score += 28;
        }
        if ($syllables >= 4) {
            $score += 22;
        } elseif ($syllables >= 3) {
            $score += 12;
        }
        if (mb_strlen($lower) >= 11) {
            $score += 14;
        }
        if (preg_match('/(tion|sion|ment|ity|ness|ology|phobia|ically|isation|ization)$/i', $lower)) {
            $score += 18;
        }
        if (in_array($idx, $blankIndexes, true)) {
            $score += 18;
        }
        if (isset($errorByWord[$lower])) {
            $score += 8;
        }

        $low = (float) config('ai_coach.confidence.low', 0.50);
        if ($p !== null && $p < $low) {
            $score += 10;
        }

        return $score;
    }

    private function buildSentences(array $tokens): array
    {
        $sentences = [];
        $current = [];

        foreach ($tokens as $token) {
            $raw = (string) ($token['word'] ?? '');
            if ($raw === "\n") {
                if ($current !== []) {
                    $sentences[] = implode(' ', $current);
                    $current = [];
                }
                continue;
            }
            $core = trim((string) ($token['core'] ?? $raw));
            if ($core === '') {
                continue;
            }
            $current[] = $core;
            if (preg_match('/[.!?]$/u', $raw)) {
                $sentences[] = implode(' ', $current);
                $current = [];
            }
        }

        if ($current !== []) {
            $sentences[] = implode(' ', $current);
        }

        return array_values(array_filter($sentences, fn ($s) => mb_strlen($s) >= 15));
    }

    private function findSentenceContaining(array $sentences, string $word): string
    {
        foreach ($sentences as $sentence) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/ui', $sentence)) {
                return $sentence;
            }
        }

        return '';
    }

    private function wordWindow(array $tokens, int $index): string
    {
        $parts = [];
        for ($i = max(0, $index - 5); $i <= min(count($tokens) - 1, $index + 5); $i++) {
            $core = trim((string) ($tokens[$i]['core'] ?? ''));
            if ($core !== '') {
                $parts[] = $core;
            }
        }

        return implode(' ', $parts);
    }

    private function hasWord(array $rows, string $lower): bool
    {
        foreach ($rows as $row) {
            if (mb_strtolower((string) ($row['word'] ?? '')) === $lower) {
                return true;
            }
        }

        return false;
    }
}
