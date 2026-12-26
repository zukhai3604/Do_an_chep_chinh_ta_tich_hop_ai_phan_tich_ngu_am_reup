<?php

namespace App\Services\AiCoach\Phonetics;

use App\Services\AiCoach\Support\AiCoachLinkingThresholds;

class AiCoachSentencePhoneticContextService
{
    private const FAST_MS_PER_WORD = 200;

    private const LOCAL_RADIUS = 2;

    private const VOWEL_IPA_CHARS = 'æaɑɒəɛɜɪiːʊuʌɔɚɝ';

    private const CONSONANT_IPA_CHARS = 'pbtdkgfvθðszʃʒhmnŋlrwjtʃdʒ';

    public function __construct(
        private readonly IpaLookupService $ipaLookup,
        private readonly AiCoachConnectedSpeechCopy $connectedSpeechCopy,
    ) {}

    public function enrichFact(array $fact, array $tokens, int $posIdx): array
    {
        $ctx = $this->analyze($tokens, $posIdx);
        if ($ctx === []) {
            return $fact;
        }

        $fact['context_left'] = $ctx['context_left'];
        $fact['context_right'] = $ctx['context_right'];
        $fact['context_span_ms'] = $ctx['context_span_ms'];
        $fact['speech_pace'] = $ctx['speech_pace'];
        $fact['speech_pace_hint'] = $ctx['speech_pace_hint'];
        $fact['connected_speech_hint'] = $this->buildConnectedSpeechHint($ctx, $fact);
        $fact['sentence_span'] = $ctx['sentence_span'];
        $fact['sentence_context_note'] = $ctx['sentence_context_note'];
        $fact['sentence_linking_note'] = $ctx['linking_note'];
        $fact['sentence_p_avg'] = $ctx['sentence_p_avg'];
        $fact['boundary_signals'] = $ctx['boundaries'];

        $timing = $this->extractWordTiming($tokens, $posIdx);
        $fact['start_ms'] = $timing['start_ms'];
        $fact['end_ms'] = $timing['end_ms'];
        $fact['gap_to_next_ms'] = $timing['gap_to_next_ms'];

        $word = trim((string) ($fact['word'] ?? ''));
        if ($ctx['sentence_span'] !== '' && $word !== '') {
            $fact['context_phrase'] = $this->highlightWordInSpan($ctx['sentence_span'], $word);
        }

        $fact['ipa_linking_phrase'] = $this->connectedSpeechCopy->describeErrorWordLink($fact, $ctx);

        return $this->refineListeningVsTyping($fact, $ctx);
    }

    public function buildConnectedSpeechHint(array $ctx, array $fact): string
    {
        $parts = [];
        $boundaries = is_array($ctx['boundaries'] ?? null) ? $ctx['boundaries'] : [];
        $word = trim((string) ($fact['word'] ?? ''));
        $actual = trim((string) ($fact['actual'] ?? ''));
        $diffType = (string) ($fact['diff_type'] ?? '');
        $missing = trim((string) ($fact['missing_segment'] ?? ''));
        $contextRight = trim((string) ($ctx['context_right'] ?? ''));
        $contextLeft = trim((string) ($ctx['context_left'] ?? ''));
        $rightHead = $contextRight !== '' ? explode(' ', $contextRight)[0] : '';

        foreach ($boundaries as $boundary) {
            $left = (string) ($boundary['left'] ?? '');
            $right = (string) ($boundary['right'] ?? '');
            $gap = $boundary['gap_ms'] ?? null;
            $signal = (string) ($boundary['linking_signal'] ?? 'none');
            $gapText = AiCoachLinkingThresholds::isTightGap($gap !== null ? (int) $gap : null) ? ' (rất sát)' : '';

            $hint = match ($signal) {
                'consonant_to_vowel' => "nối âm {$left}+{$right}{$gapText}",
                'weak_function_word' => "hư từ {$left} nói nhẹ sát {$right}{$gapText}",
                'tight_coupling' => "{$left} và {$right} phát rất sát{$gapText}",
                default => '',
            };

            if ($hint !== '') {
                $parts[] = $hint;
            }
        }

        if ($diffType === 'suffix_truncation' && $rightHead !== '') {
            $wordIpa = $this->pickDisplayIpa($this->ipaLookup->lookup($word));
            $rightIpa = $this->pickDisplayIpa($this->ipaLookup->lookup($rightHead));
            $suffixNote = $this->connectedSpeechCopy->describeSuffixLinking(
                $word,
                $wordIpa,
                $rightHead,
                $rightIpa,
                $missing,
                (string) ($fact['phonetic_focus'] ?? ''),
            );
            if ($suffixNote !== '') {
                $parts[] = $suffixNote;
            }
        }

        if ($diffType === 'formatting' && $contextLeft !== '') {
            $parts[] = 'compound/số+từ sau ' . $this->connectedSpeechCopy->quote($contextLeft) . ' — gạch nối khó nghe khi nói liền';
        }

        $paceHint = trim((string) ($ctx['speech_pace_hint'] ?? ''));
        if ($paceHint !== '' && ($ctx['speech_pace'] ?? '') === 'fast') {
            $parts[] = $paceHint;
        }

        $ipaDistance = $fact['ipa_distance'] ?? null;
        if (is_int($ipaDistance) && $ipaDistance > 0 && $ipaDistance <= 2 && $actual !== '') {
            $parts[] = 'IPA expected/actual gần nhau — lỗi âm vị nhẹ';
        }

        return implode('; ', array_slice(array_values(array_unique($parts)), 0, 3));
    }

    public function buildConnectedSpeechNotes(array $errors, array $tokens): array
    {
        $notes = [];
        $seen = [];

        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }

            $idx = (int) ($error['token_index'] ?? -1);
            if ($idx < 0) {
                continue;
            }

            $ctx = $this->analyze($tokens, $idx);
            $note = trim((string) ($ctx['linking_note'] ?? ''));
            if ($note === '' || isset($seen[$note])) {
                continue;
            }

            $seen[$note] = true;
            $notes[] = $note;
        }

        return array_slice($notes, 0, 5);
    }

    public function analyze(array $tokens, int $posIdx): array
    {
        $wordIndexes = $this->wordIndexes($tokens);
        if ($wordIndexes === [] || ! in_array($posIdx, $wordIndexes, true)) {
            return [];
        }

        $local = $this->buildLocalWindow($tokens, $wordIndexes, $posIdx);
        [$spanStart, $spanEnd] = $this->sentenceBounds($tokens, $wordIndexes, $posIdx);
        $spanWords = [];
        $pValues = [];
        $targetWord = trim((string) ($tokens[$posIdx]['core'] ?? ''));

        for ($i = $spanStart; $i <= $spanEnd; $i++) {
            $core = trim((string) ($tokens[$i]['core'] ?? ''));
            if ($core === '') {
                continue;
            }

            $spanWords[] = $core;

            if (isset($tokens[$i]['p']) && is_numeric($tokens[$i]['p'])) {
                $pValues[] = (float) $tokens[$i]['p'];
            }
        }

        $sentenceSpan = implode(' ', $spanWords);
        $sentencePAvg = $pValues !== [] ? array_sum($pValues) / count($pValues) : null;
        $errorP = isset($tokens[$posIdx]['p']) && is_numeric($tokens[$posIdx]['p'])
            ? (float) $tokens[$posIdx]['p']
            : null;

        $boundaries = $this->analyzeBoundariesNearError($tokens, $posIdx);
        $linkingNote = $this->buildLinkingNote($boundaries, $sentenceSpan, $sentencePAvg, $errorP, $local);

        return array_merge($local, [
            'sentence_span' => $sentenceSpan,
            'sentence_context_note' => $this->buildSentenceContextNote(
                $local['context_left'],
                $targetWord,
                $local['context_right'],
            ),
            'sentence_p_avg' => $sentencePAvg,
            'boundaries' => $boundaries,
            'linking_note' => $linkingNote,
        ]);
    }

    private function buildLocalWindow(array $tokens, array $wordIndexes, int $posIdx): array
    {
        $posInWords = array_search($posIdx, $wordIndexes, true);
        if ($posInWords === false) {
            return [
                'context_left' => '',
                'context_right' => '',
                'context_span_ms' => null,
                'speech_pace' => 'unknown',
                'speech_pace_hint' => '',
                'avg_gap_ms' => null,
            ];
        }

        $leftWords = [];
        $rightWords = [];
        $windowIndexes = [];

        for ($i = max(0, $posInWords - self::LOCAL_RADIUS); $i < $posInWords; $i++) {
            $idx = $wordIndexes[$i];
            $leftWords[] = trim((string) ($tokens[$idx]['core'] ?? ''));
            $windowIndexes[] = $idx;
        }

        $windowIndexes[] = $posIdx;

        for ($i = $posInWords + 1; $i <= min(count($wordIndexes) - 1, $posInWords + self::LOCAL_RADIUS); $i++) {
            $idx = $wordIndexes[$i];
            $rightWords[] = trim((string) ($tokens[$idx]['core'] ?? ''));
            $windowIndexes[] = $idx;
        }

        $spanMs = $this->windowSpanMs($tokens, $windowIndexes);
        $avgGap = $this->averageGapMs($tokens, $windowIndexes);
        $wordCount = count($windowIndexes);
        $pace = $this->classifySpeechPace($spanMs, $wordCount, $avgGap);
        $paceHint = $this->buildSpeechPaceHint($spanMs, $wordCount, $avgGap, $pace);

        return [
            'context_left' => implode(' ', array_filter($leftWords)),
            'context_right' => implode(' ', array_filter($rightWords)),
            'context_span_ms' => $spanMs,
            'speech_pace' => $pace,
            'speech_pace_hint' => $paceHint,
            'avg_gap_ms' => $avgGap,
        ];
    }

    private function windowSpanMs(array $tokens, array $indexes): ?int
    {
        $starts = [];
        $ends = [];

        foreach ($indexes as $idx) {
            if (! isset($tokens[$idx]) || ! is_array($tokens[$idx])) {
                continue;
            }
            if (isset($tokens[$idx]['start']) && is_numeric($tokens[$idx]['start'])) {
                $starts[] = (int) $tokens[$idx]['start'];
            }
            if (isset($tokens[$idx]['end']) && is_numeric($tokens[$idx]['end'])) {
                $ends[] = (int) $tokens[$idx]['end'];
            }
        }

        if ($starts === [] || $ends === []) {
            return null;
        }

        return max(0, max($ends) - min($starts));
    }

    private function averageGapMs(array $tokens, array $indexes): ?int
    {
        $gaps = [];

        for ($i = 1; $i < count($indexes); $i++) {
            $left = $tokens[$indexes[$i - 1]] ?? null;
            $right = $tokens[$indexes[$i]] ?? null;
            if (! is_array($left) || ! is_array($right)) {
                continue;
            }

            $gap = $this->gapMs($left, $right);
            if ($gap !== null) {
                $gaps[] = $gap;
            }
        }

        if ($gaps === []) {
            return null;
        }

        return (int) round(array_sum($gaps) / count($gaps));
    }

    private function classifySpeechPace(?int $spanMs, int $wordCount, ?int $avgGap): string
    {
        if ($spanMs === null || $wordCount < 2) {
            return 'unknown';
        }

        $msPerWord = $spanMs / $wordCount;

        if ($msPerWord < self::FAST_MS_PER_WORD || ($avgGap !== null && $avgGap <= AiCoachLinkingThresholds::gapTightMs())) {
            return 'fast';
        }

        if ($msPerWord > 420) {
            return 'slow';
        }

        return 'normal';
    }

    private function buildSpeechPaceHint(?int $spanMs, int $wordCount, ?int $avgGap, string $pace): string
    {
        if ($pace === 'unknown') {
            return '';
        }

        $tight = AiCoachLinkingThresholds::isTightGap($avgGap !== null ? (int) $avgGap : null);

        return match ($pace) {
            'fast' => $tight
                ? 'Cụm quanh từ lỗi nói nhanh — các từ sát nhau'
                : 'Cụm quanh từ lỗi nói nhanh',
            'slow' => 'Cụm quanh từ lỗi nói chậm — dễ bắt từng âm',
            default => $tight ? 'Các từ trong cụm phát khá sát' : '',
        };
    }

    private function buildSentenceContextNote(string $contextLeft, string $targetWord, string $contextRight): string
    {
        $targetWord = trim($targetWord);
        if ($targetWord === '') {
            return '';
        }

        $left = trim($contextLeft);
        $right = trim($contextRight);
        $chain = trim(implode(' ', array_filter([$left, $targetWord, $right])));

        $qWord = $this->connectedSpeechCopy->quote($targetWord);

        return $chain !== ''
            ? "Chuỗi nghe: '{$chain}' (từ lỗi {$qWord} ở giữa)."
            : "Tập trung vào từ {$qWord}.";
    }

    private function analyzeBoundariesNearError(array $tokens, int $posIdx): array
    {
        $pairs = [
            [$posIdx - 1, $posIdx],
            [$posIdx, $posIdx + 1],
        ];

        $boundaries = [];
        foreach ($pairs as [$leftIdx, $rightIdx]) {
            if ($leftIdx < 0 || $rightIdx >= count($tokens)) {
                continue;
            }

            $left = $tokens[$leftIdx] ?? null;
            $right = $tokens[$rightIdx] ?? null;
            if (! is_array($left) || ! is_array($right)) {
                continue;
            }

            $leftWord = trim((string) ($left['core'] ?? ''));
            $rightWord = trim((string) ($right['core'] ?? ''));
            if ($leftWord === '' || $rightWord === '') {
                continue;
            }

            $leftIpa = $this->pickDisplayIpa($this->ipaLookup->lookup($leftWord));
            $rightIpa = $this->pickDisplayIpa($this->ipaLookup->lookup($rightWord));
            $gapMs = $this->gapMs($left, $right);
            $signal = $this->detectLinkingSignal($leftWord, $rightWord, $leftIpa, $rightIpa, $gapMs);

            if ($signal === 'none') {
                continue;
            }

            $boundaries[] = [
                'left' => $leftWord,
                'right' => $rightWord,
                'left_ipa' => $leftIpa,
                'right_ipa' => $rightIpa,
                'gap_ms' => $gapMs,
                'linking_signal' => $signal,
            ];
        }

        return $boundaries;
    }

    private function detectLinkingSignal(
        string $leftWord,
        string $rightWord,
        string $leftIpa,
        string $rightIpa,
        ?int $gapMs,
    ): string {
        $leftTail = $this->ipaTail($leftIpa);
        $rightHead = $this->ipaHead($rightIpa);
        $tight = AiCoachLinkingThresholds::isTightGap($gapMs);

        if ($leftTail !== '' && $rightHead !== '' && $this->isConsonantSymbol($leftTail) && $this->isVowelSymbol($rightHead)) {
            return 'consonant_to_vowel';
        }

        if ($tight && AiCoachLinkingThresholds::isWeakFormWord($leftWord)) {
            return 'weak_function_word';
        }

        if ($tight) {
            return 'tight_coupling';
        }

        return 'none';
    }

    private function buildLinkingNote(
        array $boundaries,
        string $sentenceSpan,
        ?float $sentencePAvg,
        ?float $errorP,
        array $local = [],
    ): string {
        $parts = [];

        foreach ($boundaries as $boundary) {
            $note = $this->connectedSpeechCopy->describeBoundary($boundary);
            if ($note !== '') {
                $parts[] = $note;
            }
        }

        $paceHint = trim((string) ($local['speech_pace_hint'] ?? ''));
        if (($local['speech_pace'] ?? '') === 'fast' && $paceHint !== '' && ! $this->isGenericPaceHint($paceHint)) {
            $parts[] = $paceHint;
        }

        if ($errorP !== null && $sentencePAvg !== null && $errorP + 0.12 < $sentencePAvg) {
            $parts[] = 'Đoạn này hơi khó nghe hơn chỗ khác — nên nghe lại cả cụm.';
        }

        return implode(' ', array_slice(array_values(array_unique($parts)), 0, 2));
    }

    private function isGenericPaceHint(string $hint): bool
    {
        return (bool) preg_match('/^Cụm quanh từ lỗi nói (nhanh|chậm)/u', trim($hint));
    }

    private function refineListeningVsTyping(array $fact, array $ctx): array
    {
        $current = (string) ($fact['listening_vs_typing'] ?? 'unknown');
        $errorP = isset($fact['whisper_confidence']) ? (float) $fact['whisper_confidence'] : null;
        $avg = $ctx['sentence_p_avg'] ?? null;
        $hasLinking = ($ctx['boundaries'] ?? []) !== [];
        $fast = ($ctx['speech_pace'] ?? '') === 'fast';

        if ($hasLinking && $fast && $current === 'typing') {
            $fact['listening_vs_typing'] = 'mixed';
        }

        if ($errorP === null || $avg === null) {
            return $fact;
        }

        if ($hasLinking && $errorP + 0.1 < $avg && $current === 'typing') {
            $fact['listening_vs_typing'] = 'mixed';
        } elseif ($hasLinking && $errorP + 0.15 < $avg && $current === 'mixed') {
            $fact['listening_vs_typing'] = 'listening';
        }

        return $fact;
    }

    private function sentenceBounds(array $tokens, array $wordIndexes, int $posIdx): array
    {
        $posInWords = array_search($posIdx, $wordIndexes, true);
        if ($posInWords === false) {
            return [$posIdx, $posIdx];
        }

        $maxRadius = 3;
        $startPos = max(0, $posInWords - $maxRadius);
        $endPos = min(count($wordIndexes) - 1, $posInWords + $maxRadius);

        for ($i = $startPos + 1; $i <= $posInWords; $i++) {
            $idx = $wordIndexes[$i - 1];
            $word = (string) ($tokens[$idx]['word'] ?? $tokens[$idx]['core'] ?? '');
            if ($this->endsSentence($word)) {
                $startPos = $i;
            }
        }

        for ($i = $posInWords; $i < $endPos; $i++) {
            $idx = $wordIndexes[$i];
            $word = (string) ($tokens[$idx]['word'] ?? $tokens[$idx]['core'] ?? '');
            if ($this->endsSentence($word)) {
                $endPos = $i;
                break;
            }
        }

        return [$wordIndexes[$startPos], $wordIndexes[$endPos]];
    }

    private function wordIndexes(array $tokens): array
    {
        $indexes = [];
        foreach ($tokens as $idx => $token) {
            if (! is_array($token)) {
                continue;
            }
            $core = trim((string) ($token['core'] ?? ''));
            if ($core !== '' && preg_match('/[a-zA-Z]/', $core)) {
                $indexes[] = (int) $idx;
            }
        }

        return $indexes;
    }

    private function endsSentence(string $word): bool
    {
        return (bool) preg_match('/[.!?]["\']?$/u', trim($word));
    }

    private function highlightWordInSpan(string $span, string $word): string
    {
        $pattern = '/\b' . preg_quote($word, '/') . '\b/ui';

        return preg_replace($pattern, "[{$word}]", $span, 1) ?? $span;
    }

    private function gapMs(array $left, array $right): ?int
    {
        if (! isset($left['end'], $right['start']) || ! is_numeric($left['end']) || ! is_numeric($right['start'])) {
            return null;
        }

        return max(0, (int) $right['start'] - (int) $left['end']);
    }

    private function extractWordTiming(array $tokens, int $posIdx): array
    {
        $startMs = null;
        $endMs = null;
        $gapToNextMs = null;

        $token = $tokens[$posIdx] ?? null;
        if (is_array($token)) {
            if (isset($token['start']) && is_numeric($token['start'])) {
                $startMs = (int) $token['start'];
            }
            if (isset($token['end']) && is_numeric($token['end'])) {
                $endMs = (int) $token['end'];
            }
        }

        $wordIndexes = $this->wordIndexes($tokens);
        $posInWords = array_search($posIdx, $wordIndexes, true);
        if ($posInWords !== false && is_array($token)) {
            for ($wi = $posInWords + 1; $wi < count($wordIndexes); $wi++) {
                $nextIdx = $wordIndexes[$wi];
                $next = $tokens[$nextIdx] ?? null;
                if (! is_array($next) || ! isset($next['start']) || ! is_numeric($next['start'])) {
                    continue;
                }
                $gapToNextMs = $this->gapMs($token, $next);
                break;
            }
        }

        return [
            'start_ms' => $startMs,
            'end_ms' => $endMs,
            'gap_to_next_ms' => $gapToNextMs,
        ];
    }

    private function pickDisplayIpa(array $ipa): string
    {
        return $this->ipaLookup->pickReferenceRaw($ipa['ipa_gb'] ?? null, $ipa['ipa_us'] ?? null);
    }

    private function ipaTail(string $ipa): string
    {
        $core = $this->normalizeIpaCore($ipa);
        if ($core === '') {
            return '';
        }

        $chars = preg_split('//u', $core, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        for ($i = count($chars) - 1; $i >= 0; $i--) {
            $ch = $chars[$i];
            if ($this->isConsonantSymbol($ch) || $this->isVowelSymbol($ch)) {
                return $ch;
            }
        }

        return '';
    }

    private function ipaHead(string $ipa): string
    {
        $core = $this->normalizeIpaCore($ipa);
        if ($core === '') {
            return '';
        }

        $chars = preg_split('//u', $core, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($chars as $ch) {
            if ($this->isConsonantSymbol($ch) || $this->isVowelSymbol($ch)) {
                return $ch;
            }
        }

        return '';
    }

    private function normalizeIpaCore(string $ipa): string
    {
        $ipa = trim($ipa);
        $ipa = trim($ipa, '/');
        $ipa = preg_replace('/[ˈˌ]/u', '', $ipa) ?? $ipa;

        return mb_strtolower($ipa);
    }

    private function isVowelSymbol(string $symbol): bool
    {
        return mb_strpos(self::VOWEL_IPA_CHARS, $symbol) !== false;
    }

    private function isConsonantSymbol(string $symbol): bool
    {
        return mb_strpos(self::CONSONANT_IPA_CHARS, $symbol) !== false;
    }
}
