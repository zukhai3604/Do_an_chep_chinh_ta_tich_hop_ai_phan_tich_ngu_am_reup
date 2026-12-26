<?php

namespace App\Services\AiCoach\Phonetics;

class AiCoachConfusablePhonemeService
{
    public function __construct(
        private readonly IpaLookupService $ipaLookup,
    ) {}

    public function compareDictionaryPair(
        string $expected,
        string $actual,
        ?string $expectedIpaGb = null,
        ?string $expectedIpaUs = null,
        ?string $actualIpaGb = null,
        ?string $actualIpaUs = null,
    ): array {
        $expected = mb_strtolower(trim($expected));
        $actual = mb_strtolower(trim($actual));

        if ($expected === '' || $actual === '' || $expected === $actual) {
            return $this->emptyComparison();
        }

        $expectedIpa = $this->resolveIpa($expectedIpaGb, $expectedIpaUs, $expected);
        $actualIpa = $this->resolveIpa($actualIpaGb, $actualIpaUs, $actual);
        $actualInDict = $actualIpa !== '';

        if ($expectedIpa === '') {
            return $this->emptyComparison();
        }

        if ($actualIpa === '') {
            return [
                'expected_ipa' => $this->ipaLookup->formatIpaSlashes($expectedIpa),
                'actual_ipa' => '',
                'actual_in_dict' => false,
                'ipa_distance' => null,
                'phoneme_diff_list' => [],
                'homophone_near' => false,
                'summary' => $this->buildUnknownActualSummary($expected, $expectedIpa, $actual),
                'confusable' => false,
                'source' => 'actual_not_in_dict',
                'spelling_phonetic_tip' => '',
            ];
        }

        $expectedNorm = $this->normalizeIpaString($expectedIpa);
        $actualNorm = $this->normalizeIpaString($actualIpa);
        $distance = $this->ipaLevenshtein($expectedNorm, $actualNorm);
        $shared = $this->analyzeSharedPhonetics($expectedIpa, $actualIpa);
        $diffs = $expectedNorm === $actualNorm ? [] : $this->describePhonemeDiff($expectedIpa, $actualIpa);
        $homophoneNear = $this->isHomophoneNear($distance, $shared, $diffs);

        return [
            'expected_ipa' => $this->ipaLookup->formatIpaSlashes($expectedIpa),
            'actual_ipa' => $this->ipaLookup->formatIpaSlashes($actualIpa),
            'actual_in_dict' => $actualInDict,
            'ipa_distance' => $distance,
            'phoneme_diff_list' => $diffs,
            'homophone_near' => $homophoneNear,
            'shared_ipa_span' => $shared['span_slug'],
            'summary' => $this->buildComparisonSummary(
                $expected,
                $actual,
                $expectedIpa,
                $actualIpa,
                $shared,
                $diffs,
                $homophoneNear,
            ),
            'confusable' => $homophoneNear,
            'source' => 'ipa_dict_pair',
            'spelling_phonetic_tip' => $homophoneNear
                ? $this->buildSpellingTip($expected, $actual, $diffs)
                : '',
        ];
    }

    public function analyzePair(
        string $expected,
        string $actual,
        ?string $ipaGb,
        ?string $ipaUs,
        ?string $diffType = null,
        ?string $substitutionLabel = null,
        ?string $actualIpaGb = null,
        ?string $actualIpaUs = null,
    ): array {
        $comparison = $this->compareDictionaryPair(
            $expected,
            $actual,
            $ipaGb,
            $ipaUs,
            $actualIpaGb,
            $actualIpaUs,
        );

        if ($diffType === 'suffix_truncation' && $this->isIngSuffixTruncation($expected, $actual)) {
            if ($comparison['summary'] !== '' && $comparison['phoneme_diff_list'] !== []) {
                return [
                    'confusable' => false,
                    'source' => 'ipa_dict_suffix',
                    'phoneme_diff_list' => $comparison['phoneme_diff_list'],
                    'from_phoneme' => '',
                    'to_phoneme' => '',
                    'ipa_distance' => $comparison['ipa_distance'],
                    'spelling_phonetic_tip' => '',
                    'ipa_dict_comparison' => $comparison['summary'],
                    'homophone_near' => false,
                    'expected_ipa' => $comparison['expected_ipa'],
                    'actual_ipa' => $comparison['actual_ipa'],
                    'actual_in_dict' => $comparison['actual_in_dict'],
                    'shared_ipa_span' => $comparison['shared_ipa_span'] ?? '',
                ];
            }

            return $this->emptyResult();
        }

        if ($comparison['confusable']) {
            return [
                'confusable' => true,
                'source' => $comparison['source'],
                'phoneme_diff_list' => $comparison['phoneme_diff_list'],
                'from_phoneme' => '',
                'to_phoneme' => '',
                'ipa_distance' => $comparison['ipa_distance'],
                'spelling_phonetic_tip' => $comparison['spelling_phonetic_tip'],
                'ipa_dict_comparison' => $comparison['summary'],
                'homophone_near' => true,
                'expected_ipa' => $comparison['expected_ipa'],
                'actual_ipa' => $comparison['actual_ipa'],
                'actual_in_dict' => $comparison['actual_in_dict'],
                'shared_ipa_span' => $comparison['shared_ipa_span'] ?? '',
            ];
        }

        if ($comparison['summary'] !== '' && in_array($diffType, ['whole_word_substitution', 'char_substitution'], true)) {
            return [
                'confusable' => (bool) $comparison['homophone_near'],
                'source' => $comparison['source'],
                'phoneme_diff_list' => $comparison['phoneme_diff_list'],
                'from_phoneme' => '',
                'to_phoneme' => '',
                'ipa_distance' => $comparison['ipa_distance'],
                'spelling_phonetic_tip' => $comparison['spelling_phonetic_tip'],
                'ipa_dict_comparison' => $comparison['summary'],
                'homophone_near' => (bool) $comparison['homophone_near'],
                'expected_ipa' => $comparison['expected_ipa'],
                'actual_ipa' => $comparison['actual_ipa'],
                'actual_in_dict' => $comparison['actual_in_dict'],
                'shared_ipa_span' => $comparison['shared_ipa_span'] ?? '',
            ];
        }

        if (in_array($diffType, ['suffix_truncation', 'char_insertion', 'missing_word', 'typing_slip', 'formatting'], true)) {
            if ($comparison['summary'] !== '' && $comparison['phoneme_diff_list'] !== []) {
                return [
                    'confusable' => false,
                    'source' => 'ipa_dict_suffix',
                    'phoneme_diff_list' => $comparison['phoneme_diff_list'],
                    'from_phoneme' => '',
                    'to_phoneme' => '',
                    'ipa_distance' => $comparison['ipa_distance'],
                    'spelling_phonetic_tip' => '',
                    'ipa_dict_comparison' => $comparison['summary'],
                    'homophone_near' => false,
                    'expected_ipa' => $comparison['expected_ipa'],
                    'actual_ipa' => $comparison['actual_ipa'],
                    'actual_in_dict' => $comparison['actual_in_dict'],
                ];
            }

            return $this->emptyResult();
        }

        if ($diffType === 'char_substitution' && $substitutionLabel !== null && trim($substitutionLabel) !== '') {
            $label = trim($substitutionLabel);

            return [
                'confusable' => true,
                'source' => 'grapheme_diff',
                'phoneme_diff_list' => ["{$label} ({$expected} / {$actual})"],
                'from_phoneme' => '',
                'to_phoneme' => '',
                'ipa_distance' => $comparison['ipa_distance'],
                'spelling_phonetic_tip' => $comparison['summary'] !== ''
                    ? $comparison['summary']
                    : $this->buildSpellingTip($expected, $actual, ["{$label} ({$expected} / {$actual})"]),
                'ipa_dict_comparison' => $comparison['summary'],
                'homophone_near' => (bool) $comparison['homophone_near'],
                'expected_ipa' => $comparison['expected_ipa'],
                'actual_ipa' => $comparison['actual_ipa'],
                'actual_in_dict' => $comparison['actual_in_dict'],
                'shared_ipa_span' => $comparison['shared_ipa_span'] ?? '',
            ];
        }

        if ($comparison['summary'] !== '') {
            return [
                'confusable' => (bool) $comparison['homophone_near'],
                'source' => $comparison['source'],
                'phoneme_diff_list' => $comparison['phoneme_diff_list'],
                'from_phoneme' => '',
                'to_phoneme' => '',
                'ipa_distance' => $comparison['ipa_distance'],
                'spelling_phonetic_tip' => $comparison['spelling_phonetic_tip'],
                'ipa_dict_comparison' => $comparison['summary'],
                'homophone_near' => (bool) $comparison['homophone_near'],
                'expected_ipa' => $comparison['expected_ipa'],
                'actual_ipa' => $comparison['actual_ipa'],
                'actual_in_dict' => $comparison['actual_in_dict'],
                'shared_ipa_span' => $comparison['shared_ipa_span'] ?? '',
            ];
        }

        return $this->emptyResult();
    }

    public function buildListeningAcousticTip(?float $p, ?string $diffType = null, ?string $actual = null): string
    {
        if (in_array($diffType, ['typing_slip', 'formatting'], true)) {
            return '';
        }

        if ($actual !== null && preg_match('/l$/i', trim($actual)) && $diffType === 'char_substitution') {
            return '';
        }

        if ($p === null) {
            return '';
        }

        if ($p >= 0.9) {
            if ($diffType === 'suffix_truncation') {
                return 'Đoạn này nghe khá ổn — nhớ rà đuôi từ trước khi nộp.';
            }

            return 'Đoạn này nghe khá ổn — nếu thiếu chữ, mình hay thấy là do gõ hơn là do audio mờ.';
        }

        if ($p >= 0.6) {
            return 'Đoạn này hơi khó nghe một chút — hãy nghe kỹ lại trong câu.';
        }

        return 'Đoạn này khá khó nghe — thử nghe chậm lại hoặc bật phụ đề.';
    }

    private function buildComparisonSummary(
        string $expected,
        string $actual,
        string $expectedIpa,
        string $actualIpa,
        array $shared,
        array $diffs,
        bool $homophoneNear,
    ): string {
        $qExpected = app(AiCoachConnectedSpeechCopy::class)->quote($expected);
        $qActual = app(AiCoachConnectedSpeechCopy::class)->quote($actual);
        $expSlug = $this->ipaLookup->formatIpaSlashes($expectedIpa);
        $actSlug = $this->ipaLookup->formatIpaSlashes($actualIpa);
        $sharedSlug = trim((string) ($shared['span_slug'] ?? ''));

        if ($diffs === [] && $sharedSlug !== '' && $homophoneNear) {
            return "Cả hai có {$sharedSlug} — nghe gần giống, tai dễ nhầm.";
        }

        if ($diffs === [] && $sharedSlug === '') {
            return "Cùng phiên âm gần giống — khác chính tả.";
        }

        if ($homophoneNear && $sharedSlug !== '') {
            $contrast = trim((string) ($shared['contrast_note'] ?? ''));
            $contrastPart = $contrast !== '' ? " {$contrast}" : '';

            return "Cả hai có {$sharedSlug} nên nghe gần giống{$contrastPart} — từ đúng khác ở âm cuối.";
        }

        $diffText = implode(', ', array_slice($diffs, 0, 2));

        if ($sharedSlug !== '') {
            return "Có chung {$sharedSlug}, khác {$diffText}.";
        }

        return "Khác {$diffText}.";
    }

    private function isHomophoneNear(int $distance, array $shared, array $diffs): bool
    {
        $maxDistance = (int) config('ai_coach.homophone.ipa_distance_max', 4);
        $minShared = (int) config('ai_coach.homophone.shared_phoneme_min_chars', 2);
        $sharedLen = (int) ($shared['span_length'] ?? 0);

        if ($sharedLen < $minShared) {
            return false;
        }

        if ($diffs === []) {
            return true;
        }

        return $distance <= $maxDistance;
    }

    private function analyzeSharedPhonetics(string $expectedIpa, string $actualIpa): array
    {
        $expectedNorm = $this->normalizeIpaString($expectedIpa);
        $actualNorm = $this->normalizeIpaString($actualIpa);

        if ($expectedNorm === '' || $actualNorm === '') {
            return ['span' => '', 'span_slug' => '', 'span_length' => 0, 'contrast_note' => ''];
        }

        $match = $this->findLongestCommonSubstring($expectedNorm, $actualNorm);
        if ($match === null) {
            return ['span' => '', 'span_slug' => '', 'span_length' => 0, 'contrast_note' => ''];
        }

        $span = (string) $match['text'];
        $spanSlug = '/' . $span . '/';
        $contrast = $this->buildSharedContrastNote(
            $expectedNorm,
            $actualNorm,
            (int) $match['a_start'],
            (int) $match['a_end'],
            (int) $match['b_start'],
            (int) $match['b_end'],
        );

        return [
            'span' => $span,
            'span_slug' => $spanSlug,
            'span_length' => mb_strlen($span),
            'contrast_note' => $contrast,
        ];
    }

    private function findLongestCommonSubstring(string $a, string $b): ?array
    {
        $minLen = (int) config('ai_coach.homophone.shared_phoneme_min_chars', 2);
        $lenA = mb_strlen($a);
        $lenB = mb_strlen($b);
        $best = null;

        for ($i = 0; $i < $lenA; $i++) {
            for ($j = 0; $j < $lenB; $j++) {
                $k = 0;
                while ($i + $k < $lenA
                    && $j + $k < $lenB
                    && mb_substr($a, $i + $k, 1) === mb_substr($b, $j + $k, 1)) {
                    $k++;
                }
                if ($k >= $minLen && ($best === null || $k > ($best['a_end'] - $best['a_start']))) {
                    $best = [
                        'text' => mb_substr($a, $i, $k),
                        'a_start' => $i,
                        'a_end' => $i + $k,
                        'b_start' => $j,
                        'b_end' => $j + $k,
                    ];
                }
            }
        }

        return $best;
    }

    private function buildSharedContrastNote(
        string $expectedNorm,
        string $actualNorm,
        int $aStart,
        int $aEnd,
        int $bStart,
        int $bEnd,
    ): string {
        $parts = [];

        $beforeA = $aStart > 0 ? mb_substr($expectedNorm, 0, $aStart) : '';
        $afterA = $aEnd < mb_strlen($expectedNorm) ? mb_substr($expectedNorm, $aEnd) : '';
        $beforeB = $bStart > 0 ? mb_substr($actualNorm, 0, $bStart) : '';
        $afterB = $bEnd < mb_strlen($actualNorm) ? mb_substr($actualNorm, $bEnd) : '';

        if ($beforeA !== '' || $beforeB !== '') {
            if ($beforeA !== '' && $beforeB !== '' && $beforeA !== $beforeB) {
                $parts[] = "khác âm đầu /{$beforeA}/ (từ đúng) vs /{$beforeB}/ (từ bạn gõ)";
            } elseif ($beforeB !== '') {
                $parts[] = "từ bạn gõ thêm /{$beforeB}/ ở đầu";
            } elseif ($beforeA !== '') {
                $parts[] = "từ đúng có /{$beforeA}/ ở đầu";
            }
        }

        if ($afterA !== '' || $afterB !== '') {
            if ($afterA !== '' && $afterB !== '' && $afterA !== $afterB) {
                $parts[] = "khác âm cuối /{$afterA}/ (từ đúng) vs /{$afterB}/ (từ bạn gõ)";
            } elseif ($afterA !== '') {
                $parts[] = "từ đúng còn /{$afterA}/ ở cuối";
            } elseif ($afterB !== '') {
                $parts[] = "từ bạn gõ còn /{$afterB}/ ở cuối";
            }
        }

        return implode('; ', $parts);
    }

    private function buildUnknownActualSummary(string $expected, string $expectedIpa, string $actual): string
    {
        $qExpected = app(AiCoachConnectedSpeechCopy::class)->quote($expected);
        $qActual = app(AiCoachConnectedSpeechCopy::class)->quote($actual);
        $expSlug = $this->ipaLookup->formatIpaSlashes($expectedIpa);

        return "Từ điển IPA: {$qExpected} {$expSlug} — bạn gõ {$qActual} (không có trong từ điển IPA, có thể là nghe nhầm hoặc gõ tên riêng).";
    }

    private function resolveIpa(?string $ipaGb, ?string $ipaUs, string $word): string
    {
        $ipa = $this->pickReferenceIpa($ipaGb, $ipaUs);
        if ($ipa !== '') {
            return $ipa;
        }

        $lookup = $this->ipaLookup->lookup($word);

        return $this->pickReferenceIpa($lookup['ipa_gb'] ?? null, $lookup['ipa_us'] ?? null);
    }

    private function buildSpellingTip(string $expected, string $actual, array $diffs): string
    {
        $diffText = implode('; ', $diffs);

        return "Cặp '{$expected}' / '{$actual}' — khác biệt âm vị: {$diffText}.";
    }

    private function pickReferenceIpa(?string $ipaGb, ?string $ipaUs): string
    {
        $ipa = $this->ipaLookup->pickReferenceRaw($ipaGb, $ipaUs);
        if ($ipa === '') {
            return '';
        }

        $variants = explode(',', trim(trim($ipa, '/'), '/'));
        $first = trim($variants[0] ?? '');

        return $this->normalizeIpaString($first !== '' ? $first : $ipa);
    }

    private function normalizeIpaString(string $ipa): string
    {
        $inner = trim(trim($ipa), '/');
        $inner = preg_replace('/[ˈˌ]/u', '', $inner) ?? $inner;

        return mb_strtolower($inner);
    }

    public function ipaLevenshtein(string $ipaA, string $ipaB): int
    {
        $a = $this->normalizeIpaString($ipaA);
        $b = $this->normalizeIpaString($ipaB);

        if ($a === '' || $b === '') {
            return PHP_INT_MAX;
        }

        return levenshtein($a, $b);
    }

    private function describePhonemeDiff(string $ipaExpected, string $ipaActual): array
    {
        $expected = $this->tokenizeIpa($ipaExpected);
        $actual = $this->tokenizeIpa($ipaActual);

        if ($expected === [] || $actual === [] || $expected === $actual) {
            return $this->describeIpaDiff($ipaExpected, $ipaActual);
        }

        $diffs = [];
        $max = max(count($expected), count($actual));
        for ($i = 0; $i < $max; $i++) {
            $pe = $expected[$i] ?? '';
            $pa = $actual[$i] ?? '';
            if ($pe === $pa) {
                continue;
            }
            if ($pe !== '' && $pa !== '') {
                $diffs[] = "/{$pe}/ → /{$pa}/";
            } elseif ($pe !== '') {
                $diffs[] = "thiếu /{$pe}/";
            } else {
                $diffs[] = "thừa /{$pa}/";
            }
            if (count($diffs) >= 3) {
                break;
            }
        }

        return $diffs !== [] ? $diffs : $this->describeIpaDiff($ipaExpected, $ipaActual);
    }

    private function tokenizeIpa(string $ipa): array
    {
        $core = $this->normalizeIpaString($ipa);
        if ($core === '') {
            return [];
        }

        $patterns = [
            'tʃ', 'dʒ', 'aɪ', 'aʊ', 'eɪ', 'oʊ', 'ɔɪ', 'ɪə', 'eə', 'ʊə', 'ɡw', 'kw', 'hw', 'tw', 'dw',
            'ɑɹ', 'ɑr', 'ɝ', 'ɚ', 'iː', 'uː', 'ɔː', 'ɜː', 'aɪ', 'aʊ', 'eɪ', 'oʊ',
        ];
        usort($patterns, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        $tokens = [];
        $pos = 0;
        $len = mb_strlen($core);
        while ($pos < $len) {
            $matched = false;
            foreach ($patterns as $pattern) {
                if (mb_substr($core, $pos, mb_strlen($pattern)) === $pattern) {
                    $tokens[] = $pattern;
                    $pos += mb_strlen($pattern);
                    $matched = true;
                    break;
                }
            }
            if ($matched) {
                continue;
            }
            $tokens[] = mb_substr($core, $pos, 1);
            $pos++;
        }

        return array_values(array_filter($tokens, fn (string $t) => $t !== ''));
    }

    private function describeIpaDiff(string $ipaExpected, string $ipaActual): array
    {
        $expected = $this->normalizeIpaString($ipaExpected);
        $actual = $this->normalizeIpaString($ipaActual);

        if ($expected === '' || $actual === '' || $expected === $actual) {
            return [];
        }

        $lenE = mb_strlen($expected);
        $lenA = mb_strlen($actual);
        $max = max($lenE, $lenA);
        $diffs = [];

        for ($i = 0; $i < $max; $i++) {
            $ce = $i < $lenE ? mb_substr($expected, $i, 1) : '';
            $ca = $i < $lenA ? mb_substr($actual, $i, 1) : '';
            if ($ce === $ca) {
                continue;
            }

            if ($ce !== '' && $ca !== '') {
                $diffs[] = "/{$ce}/ → /{$ca}/";
            } elseif ($ce !== '') {
                $diffs[] = "thiếu /{$ce}/";
            } else {
                $diffs[] = "thừa /{$ca}/";
            }

            if (count($diffs) >= 3) {
                break;
            }
        }

        return $diffs;
    }

    private function isIngSuffixTruncation(string $expected, string $actual): bool
    {
        $expectedLower = mb_strtolower(trim($expected));
        $actualLower = mb_strtolower(trim($actual));

        if ($expectedLower === '' || $actualLower === '' || ! str_starts_with($expectedLower, $actualLower)) {
            return false;
        }

        return mb_substr($expectedLower, mb_strlen($actualLower)) === 'ing';
    }

    private function emptyComparison(): array
    {
        return [
            'expected_ipa' => '',
            'actual_ipa' => '',
            'actual_in_dict' => false,
            'ipa_distance' => null,
            'phoneme_diff_list' => [],
            'homophone_near' => false,
            'summary' => '',
            'confusable' => false,
            'source' => '',
            'spelling_phonetic_tip' => '',
        ];
    }

    private function emptyResult(): array
    {
        return [
            'confusable' => false,
            'source' => '',
            'phoneme_diff_list' => [],
            'from_phoneme' => '',
            'to_phoneme' => '',
            'ipa_distance' => null,
            'spelling_phonetic_tip' => '',
            'ipa_dict_comparison' => '',
            'homophone_near' => false,
            'expected_ipa' => '',
            'actual_ipa' => '',
            'actual_in_dict' => false,
            'shared_ipa_span' => '',
        ];
    }
}
