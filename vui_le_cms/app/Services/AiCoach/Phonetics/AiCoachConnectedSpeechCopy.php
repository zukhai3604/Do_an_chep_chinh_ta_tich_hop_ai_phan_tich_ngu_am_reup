<?php

namespace App\Services\AiCoach\Phonetics;

use App\Services\AiCoach\Support\AiCoachLinkingThresholds;

class AiCoachConnectedSpeechCopy
{
    private const VOWEL_IPA_CHARS = 'æaɑɒəɛɜɪiːʊuʌɔɚɝ';

    private const CONSONANT_IPA_CHARS = 'pbtdkgfvθðszʃʒhmnŋlrwjtʃdʒ';

    public function __construct(
        private readonly IpaLookupService $ipaLookup,
    ) {
    }

    public function quote(string $word): string
    {
        $word = trim($word);

        return $word === '' ? '' : "'{$word}'";
    }

    public function normalizeQuotes(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $text = preg_replace('/«([^»]+)»/u', "'$1'", $text) ?? $text;
        $text = preg_replace('/<<([^>]+)>>/u', "'$1'", $text) ?? $text;

        return trim($text);
    }

    public function tailPhoneme(?string $ipa): string
    {
        $core = $this->normalizeIpaCore($ipa);
        if ($core === '') {
            return '';
        }

        if (str_ends_with($core, 'ɪŋ')) {
            return 'ŋ';
        }

        $chars = preg_split('//u', $core, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        for ($i = count($chars) - 1; $i >= 0; $i--) {
            $ch = $chars[$i];
            if ($this->isPhonemeSymbol($ch)) {
                return $ch;
            }
        }

        return '';
    }

    public function headPhoneme(?string $ipa): string
    {
        $core = $this->normalizeIpaCore($ipa);
        if ($core === '') {
            return '';
        }

        $chars = preg_split('//u', $core, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($chars as $ch) {
            if ($this->isPhonemeSymbol($ch)) {
                return $ch;
            }
        }

        return '';
    }

    public function phonemeSlash(string $symbol): string
    {
        $symbol = trim($symbol);

        return $symbol === '' ? '' : '/' . $symbol . '/';
    }

    public function describeConsonantToVowelLink(
        string $leftWord,
        ?string $leftIpa,
        string $rightWord,
        ?string $rightIpa,
        ?int $gapMs = null,
    ): string {
        $left = $this->quote($leftWord);
        $right = $this->quote($rightWord);
        $tail = $this->tailPhoneme($leftIpa);
        $head = $this->headPhoneme($rightIpa);
        $gapText = $this->gapAdverb($gapMs);

        if ($tail !== '' && $head !== '') {
            return "{$left} và {$right} nói{$gapText} — âm cuối {$this->phonemeSlash($tail)} nối liền nguyên âm đầu {$this->phonemeSlash($head)}, tai dễ nghe thành một khối.";
        }

        return "{$left} và {$right} nói{$gapText} — phụ âm cuối dính nguyên âm đầu, dễ gộp hai từ.";
    }

    public function describeWeakFunctionWord(
        string $leftWord,
        string $rightWord,
        ?int $gapMs = null,
    ): string {
        $left = $this->quote($leftWord);
        $right = $this->quote($rightWord);
        $gapText = $this->gapAdverb($gapMs);

        return "Hư từ {$left} nói rất nhẹ, sát {$right}{$gapText} — ranh giới khó bắt.";
    }

    public function describeTightCoupling(
        string $leftWord,
        ?string $leftIpa,
        string $rightWord,
        ?string $rightIpa,
        ?int $gapMs = null,
    ): string {
        $left = $this->quote($leftWord);
        $right = $this->quote($rightWord);
        $tail = $this->tailPhoneme($leftIpa);
        $head = $this->headPhoneme($rightIpa);
        $gapText = $this->gapAdverb($gapMs);

        if ($tail !== '' && $head !== '') {
            return "{$left} và {$right} phát{$gapText} — {$this->phonemeSlash($tail)} + {$this->phonemeSlash($head)} nói liền nên tai dễ gộp hai từ.";
        }

        return "{$left} và {$right} phát{$gapText} — tai dễ gộp hai từ thành một cụm.";
    }

    public function describeSuffixLinking(
        string $word,
        ?string $wordIpa,
        string $rightWord,
        ?string $rightIpa,
        string $missingSegment,
        string $focus,
    ): string {
        $w = $this->quote($word);
        $r = $this->quote($rightWord);
        $tail = $this->tailPhoneme($wordIpa);
        $head = $this->headPhoneme($rightIpa);
        $blend = ($tail !== '' && $head !== '')
            ? " ({$this->phonemeSlash($tail)} + {$this->phonemeSlash($head)} nói liền)"
            : '';

        if ($missingSegment === 'ing' || $focus === 'ing_suffix') {
            return "đuôi -ing của {$w} dính sát {$r}{$blend} — /ɪŋ/ dễ bị nuốt";
        }

        if (($missingSegment === 's' || $focus === 'plural_s') && $focus !== 'final_consonant') {
            $ipaPart = $tail !== '' ? " — /s/ hoặc /z/ cuối {$w} rất nhẹ" : '';

            return "đuôi -s của {$w} rất nhẹ trước {$r}{$ipaPart}{$blend}";
        }

        if ($focus === 'final_ed' || $missingSegment === 'ed') {
            return "đuôi -ed của {$w} khó bắt khi dính {$r}{$blend}";
        }

        if ($focus === 'final_consonant' || ($missingSegment !== '' && !in_array($missingSegment, ['ing', 's', 'ed', 'ly', 'y'], true))) {
            $phoneme = $this->missingSegmentPhoneme($missingSegment, $tail);

            return "âm cuối {$phoneme} của {$w} rất nhẹ trước {$r}{$blend}";
        }

        return "phần cuối {$w} khó nghe vì dính {$r}{$blend}";
    }

    public function describeBoundary(array $boundary): string
    {
        $left = (string) ($boundary['left'] ?? '');
        $right = (string) ($boundary['right'] ?? '');
        if ($left === '' || $right === '') {
            return '';
        }

        $gapMs = isset($boundary['gap_ms']) && is_numeric($boundary['gap_ms'])
            ? (int) $boundary['gap_ms']
            : null;
        $leftIpa = (string) ($boundary['left_ipa'] ?? '');
        $rightIpa = (string) ($boundary['right_ipa'] ?? '');
        $signal = (string) ($boundary['linking_signal'] ?? 'none');

        return match ($signal) {
            'consonant_to_vowel' => $this->describeConsonantToVowelLink($left, $leftIpa, $right, $rightIpa, $gapMs),
            'weak_function_word' => $this->describeWeakFunctionWord($left, $right, $gapMs),
            'tight_coupling' => $this->describeTightCoupling($left, $leftIpa, $right, $rightIpa, $gapMs),
            default => '',
        };
    }

    public function describeErrorWordLink(array $fact, array $ctx): string
    {
        $word = trim((string) ($fact['word'] ?? ''));
        $contextRight = trim((string) ($ctx['context_right'] ?? ''));
        $rightHead = $contextRight !== '' ? explode(' ', $contextRight)[0] : '';
        if ($word === '' || $rightHead === '') {
            return '';
        }

        $boundaries = is_array($ctx['boundaries'] ?? null) ? $ctx['boundaries'] : [];
        foreach ($boundaries as $boundary) {
            if (!is_array($boundary)) {
                continue;
            }
            if (($boundary['left'] ?? '') === $word && ($boundary['right'] ?? '') === $rightHead) {
                $note = $this->describeBoundary($boundary);
                if ($note !== '') {
                    return $note;
                }
            }
        }

        $gap = isset($fact['gap_to_next_ms']) && is_numeric($fact['gap_to_next_ms'])
            ? (int) $fact['gap_to_next_ms']
            : null;
        if (AiCoachLinkingThresholds::isSeparateGap($gap)) {
            return '';
        }

        $wordIpa = $this->pickDisplayIpa(
            is_string($fact['ipa_us'] ?? null) ? $fact['ipa_us'] : null,
            is_string($fact['ipa_gb'] ?? null) ? $fact['ipa_gb'] : null,
        );
        if ($wordIpa === '') {
            $lookup = $this->ipaLookup->lookup($word);
            $wordIpa = $this->pickDisplayIpa($lookup['ipa_us'] ?? null, $lookup['ipa_gb'] ?? null);
        }

        $rightLookup = $this->ipaLookup->lookup($rightHead);
        $rightIpa = $this->pickDisplayIpa($rightLookup['ipa_us'] ?? null, $rightLookup['ipa_gb'] ?? null);

        return $this->describeSuffixLinking(
            $word,
            $wordIpa,
            $rightHead,
            $rightIpa,
            trim((string) ($fact['missing_segment'] ?? '')),
            (string) ($fact['phonetic_focus'] ?? ''),
        );
    }

    private function missingSegmentPhoneme(string $missingSegment, string $tailFromIpa = ''): string
    {
        if ($tailFromIpa !== '') {
            return $this->phonemeSlash($tailFromIpa);
        }

        return match ($missingSegment) {
            's' => '/s/',
            'ing' => '/ɪŋ/',
            'ed', 'd' => '/d/',
            default => $missingSegment !== '' ? $this->phonemeSlash($missingSegment) : 'âm cuối',
        };
    }

    private function gapAdverb(?int $gapMs): string
    {
        if ($gapMs === null) {
            return ' sát nhau';
        }

        return AiCoachLinkingThresholds::isTightGap($gapMs) ? ' rất sát' : ' khá sát';
    }

    private function pickDisplayIpa(?string $ipaUs, ?string $ipaGb): string
    {
        return $this->ipaLookup->pickReferenceRaw($ipaGb, $ipaUs);
    }

    private function normalizeIpaCore(?string $ipa): string
    {
        $ipa = trim((string) $ipa);
        $ipa = trim($ipa, '/');
        $ipa = preg_replace('/[ˈˌ]/u', '', $ipa) ?? $ipa;

        return mb_strtolower($ipa);
    }

    private function isPhonemeSymbol(string $symbol): bool
    {
        return mb_strpos(self::VOWEL_IPA_CHARS, $symbol) !== false
            || mb_strpos(self::CONSONANT_IPA_CHARS, $symbol) !== false;
    }
}
