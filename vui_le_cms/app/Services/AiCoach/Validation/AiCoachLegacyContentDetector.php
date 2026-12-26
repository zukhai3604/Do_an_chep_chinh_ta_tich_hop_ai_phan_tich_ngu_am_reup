<?php

namespace App\Services\AiCoach\Validation;

use App\Services\AiCoach\Phonetics\IpaLookupService;

class AiCoachLegacyContentDetector
{
    public function __construct(
        private readonly AiCoachPhoneticsAnalyzer $phoneticsAnalyzer,
        private readonly AiCoachPhoneticValidator $phoneticValidator,
        private readonly IpaLookupService $ipaLookup,
    ) {}

    public const CACHE_MARKERS = [
        'đây là dạng v-ing (đang/liên tục)',
        'cấu trúc be + v-ing',
        'danh từ số nhiều cần -s/-es',
        'sau "any" / "many" / "some"',
        'bỏ sót đuôi ngữ pháp',
        'đuôi ngữ pháp -',
        'nguyên nhân có thể',
        'nhầm lẫn giữa đuôi',
        'nhầm lẫn giữa',
        'british english',
        'american english',
        'hiện tại hoàn thành',
        'độ tin cậy asr',
        'whisper ghi nhận',
        'sentence_ipa_line',
        'âm thanh từ này trong bài khá rõ',
    ];

    public const OLLAMA_COPY_MARKERS = [
        'mình hay thấy',
        'bạn đã bỏ sót',
        'bỏ sót đuôi ngữ pháp',
        'đuôi ngữ pháp',
        'đuôi ngữ pháp -',
        'british english:',
        'american english:',
        'học sinh hay',
        'học sinh có thể',
        'khi nói nhanh, bạn có thể nghe nhầm',
    ];

    public function containsLegacyMarkers(string $text, array $extraMarkers = []): bool
    {
        $lower = mb_strtolower(trim($text));
        if ($lower === '') {
            return false;
        }

        foreach (array_merge(self::CACHE_MARKERS, self::OLLAMA_COPY_MARKERS, $extraMarkers) as $marker) {
            if (str_contains($lower, mb_strtolower($marker))) {
                return true;
            }
        }

        return false;
    }

    public function isOllamaLegacyCopy(string $text): bool
    {
        return $this->containsLegacyMarkers($text, self::OLLAMA_COPY_MARKERS);
    }

    public function isLegacyFeedback(array $analysisJson): bool
    {
        $pronunciationNotes = $analysisJson['pronunciation_notes'] ?? null;
        if (is_array($pronunciationNotes) && $pronunciationNotes !== []) {
            return true;
        }

        $errorLists = [
            is_array($analysisJson['key_errors'] ?? null) ? $analysisJson['key_errors'] : [],
            is_array($analysisJson['blank_word_analysis'] ?? null) ? $analysisJson['blank_word_analysis'] : [],
            is_array($analysisJson['pronunciation_analysis'] ?? null) ? $analysisJson['pronunciation_analysis'] : [],
        ];

        foreach ($errorLists as $errors) {
            foreach ($errors as $error) {
                if (! is_array($error)) {
                    continue;
                }

                if ($this->errorItemIsLegacy($error)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function describeLegacyFields(array $analysisJson): array
    {
        $hits = [];

        $pronunciationNotes = $analysisJson['pronunciation_notes'] ?? null;
        if (is_array($pronunciationNotes) && $pronunciationNotes !== []) {
            $hits[] = 'pronunciation_notes';
        }

        foreach ([
            'key_errors' => is_array($analysisJson['key_errors'] ?? null) ? $analysisJson['key_errors'] : [],
            'blank_word_analysis' => is_array($analysisJson['blank_word_analysis'] ?? null) ? $analysisJson['blank_word_analysis'] : [],
            'pronunciation_analysis' => is_array($analysisJson['pronunciation_analysis'] ?? null) ? $analysisJson['pronunciation_analysis'] : [],
        ] as $listKey => $errors) {
            foreach ($errors as $index => $error) {
                if (! is_array($error)) {
                    continue;
                }
                if ($this->errorItemIsLegacy($error)) {
                    $word = trim((string) ($error['word'] ?? $error['expected'] ?? '?'));
                    $hits[] = "{$listKey}[{$index}]:{$word}";
                }
            }
        }

        return $hits;
    }

    private function errorItemIsLegacy(array $error): bool
    {
        if ($this->isPronunciationAnalysisCard($error)) {
            return $this->pronunciationAnalysisItemIsLegacy($error);
        }

        $phonetic = trim((string) ($error['phonetic_note'] ?? $error['analysis'] ?? ''));
        $reason = trim((string) ($error['reason'] ?? ''));
        $word = trim((string) ($error['expected'] ?? $error['word'] ?? ''));
        $actual = trim((string) ($error['actual'] ?? ''));
        $phoneticCore = trim($this->ipaLookup->stripIpaFromText($phonetic));

        foreach ([$reason, $phoneticCore, $phonetic] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate === '') {
                continue;
            }

            if ($this->hasValidArrowPhonetic($candidate, $word, $actual, $error)) {
                return false;
            }
        }

        if ($phonetic !== '' && $this->phoneticsAnalyzer->isPseudoIpa($phonetic)) {
            return true;
        }

        if ($phonetic !== '' && ! $this->phoneticValidator->isPhoneticsOnly($phonetic)) {
            return true;
        }

        if ($phonetic !== '' && $this->containsLegacyEnglishDialectLabels($phonetic)) {
            return true;
        }

        $grammar = trim((string) ($error['grammar_note'] ?? ''));

        if ($this->phoneticsAnalyzer->containsCjk($phonetic) || $this->phoneticsAnalyzer->containsCjk($reason) || $this->phoneticsAnalyzer->containsCjk($grammar)) {
            return true;
        }

        $blob = mb_strtolower($reason . ' ' . $grammar . ' ' . $phonetic);
        if ($this->containsLegacyMarkers($blob, self::CACHE_MARKERS)) {
            return true;
        }

        if ($grammar === '' && $phonetic !== '' && $this->phoneticLooksLikeGrammarLeak($phonetic)) {
            return true;
        }

        return false;
    }

    private function isPronunciationAnalysisCard(array $error): bool
    {
        $word = trim((string) ($error['word'] ?? ''));
        $expected = trim((string) ($error['expected'] ?? ''));
        $analysis = trim((string) ($error['analysis'] ?? ''));

        return $word !== '' && $analysis !== '' && $expected === '';
    }

    private function pronunciationAnalysisItemIsLegacy(array $error): bool
    {
        $analysis = trim((string) ($error['analysis'] ?? ''));

        if ($analysis === '') {
            return true;
        }

        if ($this->phoneticsAnalyzer->containsCjk($analysis)) {
            return true;
        }

        if ($this->containsLegacyEnglishDialectLabels($analysis)) {
            return true;
        }

        $lower = mb_strtolower($analysis);
        if ($this->containsLegacyMarkers($lower, self::CACHE_MARKERS)
            || $this->containsLegacyMarkers($lower, self::OLLAMA_COPY_MARKERS)) {
            return true;
        }

        return false;
    }

    private function hasValidArrowPhonetic(
        string $phoneticCore,
        string $word,
        string $actual,
        array $error,
    ): bool {
        if ($phoneticCore === '' || $word === '' || $actual === '') {
            return false;
        }

        if ($this->phoneticValidator->isValidContextualErrorAnalysis($phoneticCore, [
            'word' => $word,
            'actual' => $actual,
            'whisper_confidence' => $error['whisper_p'] ?? $error['whisper_confidence'] ?? $error['p'] ?? null,
            'gap_to_next_ms' => $error['gap_to_next_ms'] ?? null,
        ])) {
            return true;
        }

        return (bool) preg_match(
            '/^' . preg_quote(mb_strtolower($word), '/') . '\s→\s'
            . preg_quote(mb_strtolower($actual), '/') . '\s*:/u',
            mb_strtolower($phoneticCore),
        );
    }

    private function containsLegacyEnglishDialectLabels(string $text): bool
    {
        return (bool) preg_match('/\b(british|american)\s+english\b/ui', $text);
    }

    private function phoneticLooksLikeGrammarLeak(string $phonetic): bool
    {
        $lower = mb_strtolower($phonetic);

        foreach (['đuôi -s', 'đuôi -ed', 'đuôi -ing', 'số nhiều', 'hiện tại', 'quá khứ', 'danh từ', 'động từ', 'ngữ pháp'] as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return false;
    }
}
