<?php

namespace App\Services\AiCoach\Validation;

use App\Services\AiCoach\Phonetics\AiCoachConnectedSpeechCopy;
use App\Services\AiCoach\Phonetics\IpaLookupService;

class AiCoachLearnerCopySanitizer
{
    private const REPLACEMENTS = [
        '/Đoạn chứa từ lỗi có độ tin cậy ASR thấp hơn trung bình câu[^.!?]*[.!?]?/ui'
            => 'Đoạn này hơi khó nghe hơn chỗ khác — nghe lại cả câu thử.',
        '/Whisper ghi nhận[^.!?]*[.!?]?/ui'
            => 'Đoạn này hơi khó nghe hơn chỗ khác — nghe lại cả cụm thử.',
        '/Whisper nghe rõ[^.!?]*[.!?]?/ui'
            => 'Đoạn này nghe khá ổn — lỗi này thường do gõ hơn là do tai.',
        '/độ tin cậy (ASR|nhận diện)[^.!?]*[.!?]?/ui'
            => '',
        '/\bASR\b/ui' => '',
        '/\bwhisper_p\b/ui' => '',
        '/Âm thanh từ này trong bài khá rõ[^.!?]*[.!?]?\s*/ui' => '',
        '/Âm trong bài khá rõ[^.!?]*[.!?]?\s*/ui' => '',
        '/Âm thanh rõ ràng[^.!?]*[.!?]?\s*/ui' => '',
        '/âm trong bài khá rõ[^.!?]*[.!?]?\s*/ui' => '',
        '/Đoạn audio khó bắt âm[^.!?]*[.!?]?\s*/ui' => 'Đoạn này khá khó nghe — thử nghe chậm lại.',
        '/\~?\d+\s*ms/ui' => '',
        '/khoảng cách từ\s*~\s*\d+/ui' => '',
        '/\bKhai\s+hay\b/ui' => 'bạn hay',
        '/(?<=[,\s])[A-ZÀ-Ỹ][a-zà-ỹ]{2,12}\s+hay bị\b/u' => 'bạn hay bị',
        '/\(\/[^)]+\/\)/u' => '',
        '/\s{2,}/u' => ' ',
    ];

    public function sanitizeFeedback(array $feedback): array
    {
        foreach (['overall_assessment', 'learning_recommendation', 'learning_victories_assessment', 'recurring_mistakes_assessment'] as $key) {
            if (isset($feedback[$key]) && is_string($feedback[$key])) {
                $feedback[$key] = $this->sanitizeText($feedback[$key]);
            }
        }

        if (isset($feedback['diagnosis_summary']) && is_array($feedback['diagnosis_summary'])) {
            $summary = $feedback['diagnosis_summary'];
            if (isset($summary['diagnosis']) && is_array($summary['diagnosis'])) {
                $summary['diagnosis'] = array_values(array_filter(array_map(
                    fn (mixed $line) => is_string($line) ? $this->sanitizeText($line) : '',
                    $summary['diagnosis'],
                ), fn (string $line) => $line !== ''));
            }
            foreach (['strengths_found', 'gaps_not_seen'] as $listKey) {
                if (isset($summary[$listKey]) && is_array($summary[$listKey])) {
                    $summary[$listKey] = array_values(array_filter(array_map(
                        fn (mixed $line) => is_string($line) ? $this->sanitizeText($line) : '',
                        $summary[$listKey],
                    ), fn (string $line) => $line !== ''));
                }
            }
            $feedback['diagnosis_summary'] = $summary;
        }

        foreach (['strengths', 'weaknesses', 'practice_plan', 'connected_speech_notes'] as $listKey) {
            if (! isset($feedback[$listKey]) || ! is_array($feedback[$listKey])) {
                continue;
            }
            $feedback[$listKey] = array_values(array_filter(array_map(
                fn (mixed $line) => is_string($line) ? $this->sanitizeText($line) : $line,
                $this->filterListLines($feedback[$listKey], $listKey),
            ), fn (mixed $line) => is_string($line) && trim($line) !== ''));
        }

        foreach (['key_errors', 'blank_word_analysis', 'misheard_analysis', 'pronunciation_analysis'] as $listKey) {
            if (! isset($feedback[$listKey]) || ! is_array($feedback[$listKey])) {
                continue;
            }
            $feedback[$listKey] = array_map(
                fn (mixed $item) => is_array($item) ? $this->sanitizeErrorItem($item) : $item,
                $feedback[$listKey],
            );
        }

        if (isset($feedback['academic_words']) && is_array($feedback['academic_words'])) {
            $feedback['academic_words'] = array_map(function (mixed $item) {
                if (! is_array($item)) {
                    return $item;
                }
                if (isset($item['why_hard_to_hear']) && is_string($item['why_hard_to_hear'])) {
                    $why = $this->sanitizeText($item['why_hard_to_hear']);
                    $item['why_hard_to_hear'] = $this->isAcceptableLearnerProse($why)
                        ? $why
                        : $this->fallbackVocabProse($item);
                }
                if (isset($item['meaning']) && is_string($item['meaning'])) {
                    $meaning = $this->sanitizeText($item['meaning']);
                    $item['meaning'] = $this->isAcceptableLearnerProse($meaning) ? $meaning : trim((string) ($item['word'] ?? ''));
                }
                if (isset($item['pronunciation_tip']) && is_string($item['pronunciation_tip'])) {
                    $tip = $this->sanitizeText($item['pronunciation_tip']);
                    $item['pronunciation_tip'] = $this->isAcceptableLearnerProse($tip) ? $tip : '';
                }
                if (isset($item['pronunciation']) && is_string($item['pronunciation'])) {
                    $item['pronunciation'] = $this->normalizeVocabPronunciation($item);
                }
                unset($item['whisper_confidence']);

                return $item;
            }, $feedback['academic_words']);
        }

        if (isset($feedback['vocabulary_highlights']) && is_array($feedback['vocabulary_highlights'])) {
            $feedback['vocabulary_highlights'] = array_map(function (mixed $item) {
                if (! is_array($item)) {
                    return $item;
                }
                foreach (['why_hard_to_hear', 'meaning'] as $field) {
                    if (isset($item[$field]) && is_string($item[$field])) {
                        $item[$field] = $this->sanitizeText($item[$field]);
                    }
                }
                if (isset($item['pronunciation']) && is_string($item['pronunciation'])) {
                    $item['pronunciation'] = $this->normalizeVocabPronunciation($item);
                }
                unset($item['whisper_confidence']);

                return $item;
            }, $feedback['vocabulary_highlights']);
        }

        if (isset($feedback['listening_patterns']) && is_array($feedback['listening_patterns'])) {
            $feedback['listening_patterns'] = array_map(function (mixed $pattern) {
                if (! is_array($pattern)) {
                    return $pattern;
                }
                foreach (['why_it_happens', 'listening_strategy', 'pronunciation_note', 'grammar_note'] as $field) {
                    if (isset($pattern[$field]) && is_string($pattern[$field])) {
                        $pattern[$field] = $this->sanitizeText($pattern[$field]);
                    }
                }

                $pattern = $this->compactHomophonePatternCopy($pattern);

                return $pattern;
            }, $feedback['listening_patterns']);
        }

        return $feedback;
    }

    public function dedupeFeedbackProse(array $feedback): array
    {
        foreach (['key_errors', 'listening_errors', 'typing_errors', 'blank_word_analysis', 'misheard_analysis'] as $listKey) {
            if (! isset($feedback[$listKey]) || ! is_array($feedback[$listKey])) {
                continue;
            }
            $feedback[$listKey] = array_map(
                fn (mixed $item) => is_array($item) ? $this->dedupeErrorProse($item) : $item,
                $feedback[$listKey],
            );
        }

        if (isset($feedback['pronunciation_analysis']) && is_array($feedback['pronunciation_analysis'])) {
            $reasonByWord = $this->indexReasonsByWord($feedback);
            $feedback['pronunciation_analysis'] = array_map(
                function (mixed $item) use ($reasonByWord) {
                    if (! is_array($item)) {
                        return $item;
                    }

                    return $this->dedupePronunciationAnalysis($item, $reasonByWord);
                },
                $feedback['pronunciation_analysis'],
            );
        }

        return $feedback;
    }

    private function dedupePronunciationAnalysis(array $item, array $reasonByWord): array
    {
        $word = mb_strtolower(trim((string) ($item['word'] ?? '')));
        $analysis = trim((string) ($item['analysis'] ?? ''));
        $linking = trim((string) ($item['sentence_linking_note'] ?? ''));

        if ($word !== '' && isset($reasonByWord[$word])) {
            $canonical = $reasonByWord[$word];
            if ($linking !== '' && $this->proseOverlapRatio($linking, $canonical) >= 0.55) {
                unset($item['sentence_linking_note']);
            }
        }

        if ($analysis !== '' && $linking !== '' && $this->proseOverlapRatio($analysis, $linking) >= 0.5) {
            unset($item['sentence_linking_note']);
        }

        $maxChars = (int) config('ai_coach.learner_copy.max_pronunciation_analysis_chars', 480);
        if ($analysis !== '' && mb_strlen($analysis) > $maxChars) {
            $item['analysis'] = $this->truncateAtSentence($analysis, $maxChars);
        }

        return $item;
    }

    private function indexReasonsByWord(array $feedback): array
    {
        $map = [];
        foreach (['key_errors', 'listening_errors', 'typing_errors'] as $key) {
            if (! isset($feedback[$key]) || ! is_array($feedback[$key])) {
                continue;
            }
            foreach ($feedback[$key] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $expected = mb_strtolower(trim((string) ($row['expected'] ?? '')));
                $summary = trim((string) ($row['summary'] ?? $row['reason'] ?? ''));
                if ($expected !== '' && $summary !== '') {
                    $map[$expected] = $summary;
                }
            }
        }

        return $map;
    }

    private function dedupeErrorProse(array $item): array
    {
        $reason = trim((string) ($item['reason'] ?? ''));
        $phonetic = trim((string) ($item['phonetic_note'] ?? ''));
        $missing = trim((string) ($item['missing_phoneme'] ?? ''));
        $linking = trim((string) ($item['sentence_linking_note'] ?? ''));
        $grammar = trim((string) ($item['grammar_note'] ?? ''));

        $parts = [];

        $coreReason = $this->extractCoreReason($reason);
        $coreReason = $this->stripVerbosePhoneticDump($coreReason);
        $coreReason = $this->dedupeRepeatedPhrase($coreReason);

        if ($missing !== '') {
            $missingPhrase = 'Mất âm ' . $missing . '.';
            $alreadyMentioned = str_contains($coreReason, $missing)
                || str_contains($coreReason, 'Mất âm')
                || str_contains($coreReason, 'Thiếu âm');
            if (! $alreadyMentioned) {
                $parts[] = $missingPhrase;
            }
        }

        if ($coreReason !== '') {
            $parts[] = $coreReason;
        } elseif ($phonetic !== '' && ! $this->looksLikeIpaOnly($phonetic)) {
            $parts[] = $this->firstSentence($this->stripVerbosePhoneticDump($phonetic));
        }

        if ($linking !== '' && ! $this->proseContains($parts, $linking)) {
            $parts[] = $this->firstSentence($linking);
        }

        $summary = trim(implode(' ', array_slice($parts, 0, 2)));
        $maxChars = (int) config('ai_coach.learner_copy.max_error_summary_chars', 220);
        if (mb_strlen($summary) > $maxChars) {
            $summary = $this->truncateAtSentence($summary, $maxChars);
        }

        if ($summary !== '') {
            $item['summary'] = $summary;
            $expected = trim((string) ($item['expected'] ?? ''));
            $actual = trim((string) ($item['actual'] ?? ''));
            if ($expected !== '' && $actual !== '' && $actual !== '(trống)') {
                $item['reason'] = "{$expected} → {$actual}: {$summary}";
            } else {
                $item['reason'] = $summary;
            }
        }

        if ($phonetic !== '' && ($summary === '' || $this->proseOverlapRatio($phonetic, $summary) >= 0.5)) {
            $item['phonetic_note'] = '';
        }

        $missingPhoneme = trim((string) ($item['missing_phoneme'] ?? ''));
        if ($missingPhoneme !== '' && $summary !== ''
            && (str_contains($summary, $missingPhoneme) || str_contains($summary, 'Mất âm ' . $missingPhoneme) || str_contains($summary, 'Thiếu âm ' . $missingPhoneme))) {
            $item['phonetic_note'] = '';
        }

        if ($grammar !== '' && $summary !== '' && $this->proseOverlapRatio($grammar, $summary) >= 0.45) {
            $item['grammar_note'] = '';
        }

        unset($item['connected_speech_hint'], $item['analysis_seed']);

        return $item;
    }

    private function stripVerbosePhoneticDump(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        if (preg_match('/Từ điển IPA/ui', $text)) {
            if (preg_match('/—\s*(.+)$/u', $text, $m)) {
                return trim($m[1]);
            }

            return '';
        }

        $text = trim(preg_replace('/Trong \'[^\']+\',\s*/u', '', $text) ?? $text);

        return $text;
    }

    private function extractCoreReason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            return '';
        }

        if (preg_match('/→[^:]*:\s*(.+)$/u', $reason, $m)) {
            return $this->firstSentence(trim($m[1]));
        }

        return $this->firstSentence($reason);
    }

    private function firstSentence(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $parts = preg_split('/(?<=[.!?])\s+/u', $text, 2);

        return trim($parts[0] ?? $text);
    }

    private function truncateAtSentence(string $text, int $maxChars): string
    {
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }

        $cut = mb_substr($text, 0, $maxChars);
        if (preg_match('/^(.+[.!?])\s/u', $cut, $m)) {
            return trim($m[1]);
        }

        return rtrim($cut, ' ,;') . '…';
    }

    private function looksLikeIpaOnly(string $text): bool
    {
        $stripped = trim(preg_replace('/Anh-(Mỹ|Anh)[^:]*:\s*/u', '', $text) ?? $text);

        return $stripped !== '' && preg_match('/^\/[^\/]+\/(?:\s*\(khác\):\s*\/[^\/]+\/)?$/u', $stripped) === 1;
    }

    private function proseContains(array $parts, string $needle): bool
    {
        foreach ($parts as $part) {
            if ($this->proseOverlapRatio($part, $needle) >= 0.45) {
                return true;
            }
        }

        return false;
    }

    private function proseOverlapRatio(string $a, string $b): float
    {
        $wordsA = $this->significantWords($a);
        $wordsB = $this->significantWords($b);
        if ($wordsA === [] || $wordsB === []) {
            return 0.0;
        }

        $intersect = count(array_intersect($wordsA, $wordsB));
        $denom = max(count($wordsA), count($wordsB));

        return $denom > 0 ? $intersect / $denom : 0.0;
    }

    private function significantWords(string $text): array
    {
        if (! preg_match_all('/\p{L}{3,}/u', mb_strtolower($text), $matches)) {
            return [];
        }

        $stop = ['trong', 'bài', 'nghe', 'gõ', 'từ', 'này', 'đoạn', 'các', 'khi', 'theo', 'with', 'that', 'this'];

        $words = [];
        foreach ($matches[0] as $word) {
            if (! in_array($word, $stop, true)) {
                $words[] = $word;
            }
        }

        return array_values(array_unique($words));
    }

    public function sanitizeText(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        foreach (self::REPLACEMENTS as $pattern => $replacement) {
            $text = trim(preg_replace($pattern, $replacement, $text) ?? $text);
        }

        $text = app(AiCoachConnectedSpeechCopy::class)->normalizeQuotes($text);

        $text = preg_replace('/\s{2,}/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+([,.!?])/u', '$1', $text) ?? $text;

        return trim($text);
    }

    public function isAcceptableLearnerProse(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return true;
        }

        $max = (int) config('ai_coach.learner_copy.max_field_chars', 480);
        if (mb_strlen($text) > $max) {
            return false;
        }

        if (preg_match('/[\x{4e00}-\x{9fff}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u', $text)) {
            return false;
        }

        if (preg_match('/\b(meaning_vi|对于每个|pronunciation_tip:|ITEMS \(mỗi từ)/ui', $text)) {
            return false;
        }

        return true;
    }

    private function fallbackVocabProse(array $item): string
    {
        $word = trim((string) ($item['word'] ?? ''));
        $meaning = trim((string) ($item['meaning'] ?? ''));
        if ($word === '') {
            return '';
        }
        if ($meaning !== '' && $this->isAcceptableLearnerProse($meaning)) {
            return "Từ {$word} — {$meaning}";
        }

        return "Từ {$word} xuất hiện trong bài — nghe chậm để bắt đủ âm tiết.";
    }

    private function sanitizeErrorItem(array $item): array
    {
        foreach (['reason', 'grammar_note', 'phonetic_note', 'analysis', 'sentence_linking_note'] as $field) {
            if (isset($item[$field]) && is_string($item[$field])) {
                $item[$field] = $this->sanitizeText($item[$field]);
            }
        }

        unset(
            $item['whisper_p'],
            $item['whisper_confidence'],
            $item['listening_acoustic_tip'],
            $item['listening_hint'],
            $item['whisper_assessment'],
            $item['sentence_ipa_line'],
            $item['p'],
        );

        if (trim((string) ($item['sentence_linking_note'] ?? '')) === '') {
            unset($item['sentence_linking_note']);
        }

        return $item;
    }

    private function filterListLines(array $lines, string $listKey): array
    {
        if ($listKey === 'strengths') {
            return $this->filterStrengthLines($lines, $listKey);
        }

        if ($listKey === 'connected_speech_notes') {
            return array_values(array_filter($lines, function (mixed $line) {
                if (! is_string($line)) {
                    return false;
                }
                $line = trim($line);

                return $line !== ''
                    && ! preg_match('/^Cụm quanh từ lỗi nói (nhanh|chậm)/u', $line)
                    && ! preg_match('/^Đoạn này hơi khó nghe/u', $line);
            }));
        }

        return $lines;
    }

    private function normalizeVocabPronunciation(array $item): string
    {
        $word = trim((string) ($item['word'] ?? ''));
        $pron = trim((string) ($item['pronunciation'] ?? ''));
        if ($pron === '') {
            return '';
        }

        $ipaLookup = app(IpaLookupService::class);
        if (preg_match('/^Anh-(Mỹ|Anh)/u', $pron) || str_contains($pron, "\n")) {
            if ($word !== '') {
                $ipa = $ipaLookup->lookup($word);
                $slug = $ipaLookup->primarySlug($ipa['ipa_gb'], $ipa['ipa_us']);
                if ($slug !== '') {
                    return $slug;
                }
            }

            $stripped = trim(preg_replace('/Anh-(Mỹ|Anh)( \(khác\))?:\s*/u', '', $pron) ?? $pron);

            return trim(str_replace("\n", ' ', $stripped));
        }

        return $pron;
    }

    private function filterStrengthLines(array $lines, string $listKey): array
    {
        if ($listKey !== 'strengths') {
            return $lines;
        }

        return array_values(array_filter($lines, function (mixed $line) {
            if (! is_string($line)) {
                return false;
            }
            $line = trim($line);
            if ($line === '') {
                return false;
            }
            if (preg_match('/^Bạn đã ghi nhớ được các từ khó như/ui', $line)) {
                return false;
            }
            if (preg_match('/^Bạn đã làm rất tốt.*nghe rõ ràng/ui', $line)) {
                return false;
            }

            return true;
        }));
    }

    private function dedupeRepeatedPhrase(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $sentences = preg_split('/(?<=[.!?])\s+/u', $text) ?: [$text];
        $seen = [];
        $kept = [];
        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);
            if ($sentence === '') {
                continue;
            }
            $key = mb_strtolower($sentence);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $kept[] = $sentence;
            }
        }

        return implode(' ', $kept);
    }

    private function compactHomophonePatternCopy(array $pattern): array
    {
        $id = mb_strtolower(trim((string) ($pattern['id'] ?? ($pattern['pattern_id'] ?? ''))));
        if (! in_array($id, ['homophones', 'similar_sounding_words', 'vowel_confusion'], true)) {
            return $pattern;
        }

        $grammar = trim((string) ($pattern['grammar_note'] ?? ''));
        if ($grammar !== '' && (mb_strlen($grammar) > 100 || preg_match('/đồng âm hoàn toàn|vai trò cú pháp/ui', $grammar))) {
            $pattern['grammar_note'] = 'Đồng âm khác nghĩa — đọc lại câu xem cần nghĩa gì.';
        }

        $why = trim((string) ($pattern['why_it_happens'] ?? ''));
        if ($why !== '' && mb_strlen($why) > 120) {
            $pattern['why_it_happens'] = 'Tai không phân biệt được âm — phải dựa vào ngữ cảnh.';
        }

        $pron = trim((string) ($pattern['pronunciation_note'] ?? ''));
        if ($pron !== '') {
            $pattern['pronunciation_note'] = $this->dedupePatternPronunciationNote($pron);
        }

        return $pattern;
    }

    private function dedupePatternPronunciationNote(string $text): string
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', $text) as $rawLine) {
            $line = trim((string) $rawLine);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^([^→]+→[^:]+):\s*\1:\s*(.+)$/u', $line, $m)) {
                $line = trim($m[1] . ': ' . $m[2]);
            }
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }
}
