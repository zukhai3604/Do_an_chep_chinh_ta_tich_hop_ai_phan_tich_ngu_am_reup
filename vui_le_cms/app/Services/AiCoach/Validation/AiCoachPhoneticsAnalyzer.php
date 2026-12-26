<?php

namespace App\Services\AiCoach\Validation;

use App\Services\AiCoach\Phonetics\IpaLookupService;

class AiCoachPhoneticsAnalyzer
{

    private const IPA_MARKERS = 'əɒɜæʌθðʃʒŋɔɪʊˈˌːɡ';

    public function hasRealIpa(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }

        if (preg_match('/[' . self::IPA_MARKERS . ']/u', $text)) {
            return true;
        }

        if (preg_match_all('/\/([^\/]+)\//u', $text, $matches)) {
            foreach ($matches[1] as $segment) {
                if (preg_match('/[ˈˌ]/u', $segment)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isPseudoIpa(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }

        if ($this->hasRealIpa($text)) {
            return false;
        }

        if (preg_match_all('/\/([^\/]+)\//u', $text, $matches)) {
            foreach ($matches[1] as $segment) {
                $segment = trim($segment);
                if ($segment === '' || preg_match('/^[a-zæø]{1,4}$/iu', $segment)) {
                    continue;
                }

                if (preg_match('/^[a-z][a-z\-]{0,24}$/iu', $segment)) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    public function containsCjk(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }

        if (preg_match('/\p{Han}|\p{Hiragana}|\p{Katakana}|\p{Hangul}/u', $text) === 1) {
            return true;
        }

        return preg_match('/[，。；：、]/u', $text) === 1;
    }

    public function sanitizeCjkLeak(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $replacements = [
            '辅音' => 'phụ âm',
            '元音' => 'nguyên âm',
            '如' => 'ví dụ',
            '，' => ', ',
            '。' => '. ',
            '；' => '; ',
            '：' => ': ',
            '、' => ', ',
        ];

        foreach ($replacements as $from => $to) {
            $text = str_replace($from, $to, $text);
        }

        $text = preg_replace('/\p{Han}|\p{Hiragana}|\p{Katakana}|\p{Hangul}/u', '', $text) ?? $text;
        $text = preg_replace('/\s{2,}/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+([,.;:])/u', '$1', $text) ?? $text;

        return trim($text);
    }

    public function isGenericPhoneticNote(string $text): bool
    {
        $text = mb_strtolower(trim($text));
        if ($text === '') {
            return true;
        }

        $markers = [
            'dễ gây nhầm lẫn cho học sinh',
            'kết hợp âm',
            'kết hợp hai âm',
            'từ này khó nghe vì nó',
            'từ khó nghe vì nó',
            'dễ gây nhầm lẫn',
            'học sinh thường',
            'học sinh có thể',
            'học sinh hay bỏ sót',
            'học sinh có xu hướng',
            'điều này thường xảy ra do ngữ cảnh không rõ ràng',
            'ngữ âm của từ',
            'trong tiếng anh chuẩn là',
            'trong ví dụ, học sinh',
            'bỏ sót đuôi ngữ pháp khi gõ nhanh',
            'học sinh gõ sai:',
            'nghe nhầm từ \'',
        ];

        foreach ($markers as $marker) {
            if (str_contains($text, $marker)) {
                return true;
            }
        }

        return false;
    }

    public function stripIpaPrefixForSummary(string $tip): string
    {
        $tip = trim($tip);
        if ($tip === '') {
            return '';
        }

        $tip = preg_replace('/^Phiên âm[^:]*:\s*/u', '', $tip) ?? $tip;
        $tip = preg_replace('/^Đúng:\s*/u', '', $tip) ?? $tip;
        $tip = preg_replace('/^Âm thanh:\s*/u', '', $tip) ?? $tip;

        return app(IpaLookupService::class)->stripIpaFromText($tip);
    }
}
