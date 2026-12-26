<?php

namespace App\Services\AiCoach\Validation;

use App\Services\AiCoach\Support\AiCoachLinkingThresholds;
use App\Services\AiCoach\Phonetics\IpaLookupService;

class AiCoachPhoneticValidator
{

    private const IPA_MARKERS = 'əɒɜæʌθðʃʒŋɔɪʊˈˌːɡ';

    private const GRAMMAR_BAN_MARKERS = [
        'hiện tại hoàn thành',
        'quá khứ đơn',
        'quá khứ tiếp diễn',
        'quá khứ',
        'bị động',
        'thể bị động',
        'modal verb',
        'trợ động từ',
        'số nhiều',
        'danh từ số nhiều',
        'danh từ đếm được',
        'danh từ',
        'chủ ngữ số ít',
        'chủ ngữ',
        'động từ chia',
        'động từ phải',
        'động từ',
        'danh từ phải',
        'ngữ pháp',
        'grammatically',
        'grammatical',
        'grammar',
        'thì',
        'singular',
        'plural',
        'subject verb agreement',
        'present perfect',
        'past tense',
        'auxiliary',
        'to be',
        'hậu tố',
        'thiếu đuôi',
        'bỏ sót đuôi',
        'bỏ sót đuôi ngữ pháp',
        'đuôi ngữ pháp',
        'đuôi -s',
        'đuôi -ed',
        'đuôi -ing',
        'đuôi v-ing',
        'cần đuôi',
        'cần thêm -s',
        'cần thêm -ed',
        'cần thêm -ing',
        'cần thêm',
        'thêm đuôi',
        'thêm -s',
        'thêm s để',
        'quên thêm',
        'quên dạng',
        'v-ing',
        'v3',
        'bắt buộc',
        'số ít',
        'ngôi thứ ba',
        'gõ đủ đuôi',
        'gõ đủ cả từ',
        'đang diễn ra',
        'hành động đang',
        'chỉ hành động',
        'dấu chấm',
        'dấu nháy',
        'chấm khiến',
        'ngữ cảnh này',
        'âm cuối s thường',
        'âm cuối s ',
        'nuốt',
        'số nhiều -s',
        'quá khứ -ed',
        'tiếp diễn',
        'tobe',
        'to be',
    ];

    public function isPhoneticsOnly(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }

        $lower = mb_strtolower($text);

        foreach (self::GRAMMAR_BAN_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                return false;
            }
        }

        if (preg_match('/\b(-ing|-ed|-es)\b/iu', $text)) {
            return false;
        }

        if (preg_match('/\b(was|has|is|are|were)\b.*\b(trợ|động từ|hiện tại|quá khứ|số nhiều)\b/iu', $lower)) {
            return false;
        }

        if (preg_match('/\b(cần thêm|phải thêm|phải chia|phải có)\b/iu', $lower)) {
            return false;
        }

        return true;
    }

    public function containsInventedIpa(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }

        if (preg_match('/[' . self::IPA_MARKERS . ']/u', $text)) {
            return true;
        }

        return (bool) preg_match('/\/[^\/]{1,48}\//u', $text);
    }

    public function isValidContextualErrorAnalysis(string $text, array $fact, array $siblingWords = []): bool
    {
        $text = trim($text);
        $word = mb_strtolower(trim((string) ($fact['word'] ?? '')));
        $actual = mb_strtolower(trim((string) ($fact['actual'] ?? '')));

        if ($text === '' || $word === '' || $actual === '') {
            return false;
        }

        if (mb_strlen($text) > 520 || preg_match_all('/\btrong từ\b/ui', $text) > 1) {
            return false;
        }

        if (preg_match('/\+.*\/|\/[^\/]{1,48}\/[^\/]{1,48}\//u', $text)) {
            return false;
        }

        $lower = mb_strtolower($text);
        $prefixes = [
            "{$word} → {$actual}:",
            "{$word} -> {$actual}:",
        ];

        $hasPrefix = false;
        foreach ($prefixes as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                $hasPrefix = true;
                break;
            }
        }

        if (! $hasPrefix) {
            return false;
        }

        foreach ($siblingWords as $other) {
            $other = mb_strtolower(trim((string) $other));
            if ($other === '' || $other === $word || mb_strlen($other) < 3) {
                continue;
            }

            if (preg_match('/\b' . preg_quote($other, '/') . '\b/u', $lower)) {
                return false;
            }
        }

        $p = isset($fact['whisper_confidence']) ? (float) $fact['whisper_confidence']
            : (isset($fact['whisper_p']) ? (float) $fact['whisper_p'] : null);
        if ($p !== null && $p >= 0.9 && preg_match('/\bdính\b|\bnuốt\b/u', $lower)) {
            return false;
        }

        if (preg_match('/\b(âm thanh rõ ràng|rất rõ|không thể do nghe|âm thanh từ này trong bài khá rõ|âm trong bài khá rõ)\b/ui', $lower)) {
            return false;
        }

        if (preg_match('/\b\d+\s*ms\b/ui', $lower)) {
            return false;
        }

        $gap = $fact['gap_to_next_ms'] ?? null;
        if (is_numeric($gap) && AiCoachLinkingThresholds::isSeparateGap((int) $gap) && preg_match('/\bdính\b/u', $lower)) {
            return false;
        }

        return true;
    }

    public function isValidPronunciationAnalysis(string $text, array $fact, array $siblingWords = []): bool
    {
        $text = trim($text);
        if ($text === '' || ! $this->isPhoneticsOnly($text) || $this->containsInventedIpa($text)) {
            return false;
        }

        if (mb_strlen($text) > 900) {
            return false;
        }

        if (preg_match_all('/\btrong từ\b/ui', $text) > 1) {
            return false;
        }

        $word = mb_strtolower(trim((string) ($fact['word'] ?? '')));
        if ($word === '') {
            return true;
        }

        $lower = mb_strtolower($text);
        if (! str_contains($lower, $word)) {
            return false;
        }

        foreach ($siblingWords as $other) {
            $other = mb_strtolower(trim((string) $other));
            if ($other === '' || $other === $word || mb_strlen($other) < 3) {
                continue;
            }

            if (preg_match('/\b' . preg_quote($other, '/') . '\b/u', $lower)) {
                return false;
            }
        }

        return true;
    }

    public function isValidAcademicNarrative(string $text, string $word): bool
    {
        $text = trim($text);
        $word = mb_strtolower(trim($word));
        if ($text === '' || $word === '' || ! $this->isPhoneticsOnly($text)) {
            return false;
        }

        return str_contains(mb_strtolower($text), $word);
    }

    public function sanitizeOrEmpty(string $text): string
    {
        $text = trim($text);

        return $this->isPhoneticsOnly($text) ? $text : '';
    }

    public function isValidAcademicMeaning(string $meaning, string $word): bool
    {
        $meaning = trim($meaning);
        $word = mb_strtolower(trim($word));
        if ($meaning === '' || $word === '') {
            return false;
        }

        if (preg_match('/^([a-z][a-z\-]{2,})\b/ui', $meaning, $lead)) {
            $token = mb_strtolower($lead[1]);
            if ($token !== $word && ! str_starts_with($word, $token) && ! str_starts_with($token, $word)) {
                return false;
            }
        }

        return mb_stripos($meaning, $word) !== false
            || mb_stripos($meaning, mb_substr($word, 0, max(4, (int) floor(mb_strlen($word) * 0.6)))) !== false;
    }

    public function composeSlimLearnerPhoneticNote(string $explanation, ?string $missingPhoneme = null): string
    {
        $explanation = $this->sanitizeOrEmpty($explanation);
        $phoneme = trim((string) $missingPhoneme);
        if ($phoneme !== '' && preg_match('/^\/[^\/]+\/$/u', $phoneme) && $explanation === '') {
            return "Thiếu âm {$phoneme}";
        }

        return $explanation;
    }

    public function composeValidatedPhoneticNote(?string $ipaGb, ?string $ipaUs, string $explanation): string
    {
        $explanation = $this->sanitizeOrEmpty($explanation);
        $ipaBlock = app(IpaLookupService::class)->formatDisplayForLearner($ipaGb, $ipaUs);

        if ($ipaBlock === '') {
            return $explanation;
        }
        if ($explanation === '') {
            return $ipaBlock;
        }

        return $ipaBlock . "\n\n" . $explanation;
    }
}
