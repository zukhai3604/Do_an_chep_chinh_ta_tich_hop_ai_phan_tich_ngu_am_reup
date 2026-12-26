<?php

namespace App\Services\Audio;

use App\Models\Audio;


class AudioAlignmentService
{

    private const GAP_PENALTY = 1;


    private const MATCH_BONUS = 2;


    private const MAX_SUBTOKEN_PIECES = 8;


    public function align(string $adminText, array $whisperJson): array
    {

        $whisperTokens = $this->extractWhisperTokens($whisperJson);

        $adminTokens = $this->parseAdminTokens($adminText);


        if ($whisperTokens === []) {
            return $this->interpolateUnmappedWords($this->buildAllInterpolated($adminTokens));
        }


        $scriptWords = [];
        $scriptWordToAdminIdx = [];

        foreach ($adminTokens as $idx => $token) {
            if (($token['type'] ?? '') !== 'word') {
                continue;
            }
            $scriptWords[] = $token;
            $scriptWordToAdminIdx[] = $idx;
        }


        $pairs = $this->alignScriptToWhisper($scriptWords, $whisperTokens);


        foreach ($pairs as $pairIdx => $pair) {
            $adminIdx = $scriptWordToAdminIdx[$pairIdx];
            $adminTokens[$adminIdx] = $this->applyPairToWordToken($adminTokens[$adminIdx], $pair, $whisperTokens);
        }


        return $this->interpolateUnmappedWords($adminTokens);
    }


    protected function parseAdminTokens(string $adminText): array
    {

        $rawWords = preg_split('/(\s+)/u', $adminText, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $tokens = [];
        $wordCounter = 0;

        foreach ($rawWords as $rawWord) {

            if (trim($rawWord) === '' && ! str_contains($rawWord, "\n")) {
                $tokens[] = [
                    'type' => 'space',
                    'id' => 'space_' . $wordCounter++,
                    'o' => ' ',
                    't' => 'space',
                ];
                continue;
            }


            if (str_contains($rawWord, "\n")) {
                for ($i = 0; $i < substr_count($rawWord, "\n"); $i++) {
                    $tokens[] = [
                        'type' => 'newline',
                        'id' => 'nl_' . $wordCounter++,
                        'o' => "\n",
                        't' => "\n",
                    ];
                }
                continue;
            }


            $norm = $this->normalizeForMatch($rawWord);
            if ($norm === '') {
                $tokens[] = [
                    'type' => 'punctuation',
                    'id' => 'punc_' . $wordCounter++,
                    'o' => $rawWord,
                    't' => $rawWord,
                ];
                continue;
            }


            $tokens[] = [
                'type' => 'word',
                'id' => 'w_' . $wordCounter++,
                'o' => $rawWord,
                't' => Audio::hardenNormalize($rawWord),
                'norm' => $norm,
                'timing_source' => 'interpolated',
                'content_match' => 'unknown',
                'whisper_heard' => null,
                'p' => null,
                'is_mismatch' => true,
            ];
        }

        return $tokens;
    }


    protected function alignScriptToWhisper(array $scriptWords, array $whisperTokens): array
    {
        $n = count($scriptWords);
        $m = count($whisperTokens);

        if ($n === 0) {
            return [];
        }

        $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, PHP_INT_MIN / 4));
        $trace = array_fill(0, $n + 1, array_fill(0, $m + 1, ''));

        $dp[0][0] = 0;


        for ($j = 1; $j <= $m; $j++) {
            $dp[0][$j] = $dp[0][$j - 1] - self::GAP_PENALTY;
            $trace[0][$j] = 'skip_w';
        }


        for ($i = 1; $i <= $n; $i++) {
            $dp[$i][0] = $dp[$i - 1][0] - self::GAP_PENALTY;
            $trace[$i][0] = 'skip_s';
        }


        for ($i = 1; $i <= $n; $i++) {
            $scriptNorm = (string) ($scriptWords[$i - 1]['norm'] ?? '');

            for ($j = 1; $j <= $m; $j++) {

                $best = $dp[$i - 1][$j] - self::GAP_PENALTY;
                $bestTrace = 'skip_s';


                $skipWhisper = $dp[$i][$j - 1] - self::GAP_PENALTY;
                if ($skipWhisper > $best) {
                    $best = $skipWhisper;
                    $bestTrace = 'skip_w';
                }


                $maxConsumed = min(self::MAX_SUBTOKEN_PIECES, $j);
                for ($consumed = 1; $consumed <= $maxConsumed; $consumed++) {
                    $startIdx = $j - $consumed;
                    if (! $this->whisperSpanMatchesScript($scriptNorm, $whisperTokens, $startIdx, $consumed)) {
                        continue;
                    }

                    $matchScore = $dp[$i - 1][$startIdx] + self::MATCH_BONUS;
                    if ($matchScore > $best) {
                        $best = $matchScore;
                        $bestTrace = 'match:' . $startIdx . ':' . $consumed;
                    }
                }

                $dp[$i][$j] = $best;
                $trace[$i][$j] = $bestTrace;
            }
        }

        return $this->backtrackPairs($trace, $n, $m, $scriptWords, $whisperTokens);
    }


    protected function backtrackPairs(array $trace, int $n, int $m, array $scriptWords, array $whisperTokens): array
    {
        $pairs = array_fill(0, $n, ['type' => 'unmapped']);
        $i = $n;
        $j = $m;

        while ($i > 0 || $j > 0) {

            if ($i === 0) {
                $j--;
                continue;
            }


            if ($j === 0) {
                $pairs[$i - 1] = ['type' => 'unmapped'];
                $i--;
                continue;
            }

            $step = $trace[$i][$j] ?? 'skip_s';

            if ($step === 'skip_s') {

                $pairs[$i - 1] = ['type' => 'unmapped'];
                $i--;
                continue;
            }

            if ($step === 'skip_w') {

                $j--;
                continue;
            }

            if (str_starts_with($step, 'match:')) {

                [, $startIdx, $consumed] = explode(':', $step);
                $startIdx = (int) $startIdx;
                $consumed = (int) $consumed;
                $heard = $this->whisperHeardFromSpan($whisperTokens, $startIdx, $consumed);

                $pairs[$i - 1] = [
                    'type' => 'matched',
                    'whisper_start' => $startIdx,
                    'whisper_consumed' => $consumed,
                    'heard' => $heard,
                ];
                $i--;
                $j = $startIdx;
                continue;
            }


            $pairs[$i - 1] = ['type' => 'unmapped'];
            $i--;
        }

        return $pairs;
    }


    protected function applyPairToWordToken(array $token, array $pair, array $whisperTokens): array
    {
        if (($pair['type'] ?? '') !== 'matched') {
            return $token;
        }

        $startIdx = (int) ($pair['whisper_start'] ?? 0);
        $consumed = (int) ($pair['whisper_consumed'] ?? 1);
        $first = $whisperTokens[$startIdx];
        $last = $whisperTokens[$startIdx + $consumed - 1];
        $minP = $first['p'];


        for ($i = $startIdx; $i < $startIdx + $consumed; $i++) {
            $minP = min($minP, $whisperTokens[$i]['p']);
        }

        $heard = (string) ($pair['heard'] ?? '');
        $scriptNorm = (string) ($token['norm'] ?? '');
        $heardNorm = $this->normalizeHeardSpan($whisperTokens, $startIdx, $consumed);

        $token['start'] = $first['start'];
        $token['end'] = $last['end'];
        $token['p'] = $minP;
        $token['whisper_heard'] = $heard !== '' ? $heard : null;
        $token['timing_source'] = 'whisper';

        $token['content_match'] = ($scriptNorm === $heardNorm) ? 'exact' : 'mismatch';
        $token['match_type'] = $consumed > 1 ? 'subtoken_range' : 'single';
        $token['is_mismatch'] = $token['content_match'] === 'mismatch';

        return $token;
    }


    protected function interpolateUnmappedWords(array $tokens): array
    {
        $count = count($tokens);


        for ($i = 0; $i < $count; $i++) {
            if (($tokens[$i]['type'] ?? '') !== 'word') {
                continue;
            }

            if (($tokens[$i]['timing_source'] ?? '') === 'whisper') {
                continue;
            }

            $prevEnd = $this->nearestTimedEnd($tokens, $i - 1);
            $nextStart = $this->nearestTimedStart($tokens, $i + 1);

            $start = $prevEnd !== null ? $prevEnd + 10 : 0;


            $end = ($nextStart !== null && $nextStart > $start + 50)
                ? $nextStart - 10
                : $start + min(320, max(90, mb_strlen((string) ($tokens[$i]['o'] ?? '')) * 45));

            $tokens[$i]['start'] = $start;
            $tokens[$i]['end'] = max($start + 40, $end);
            $tokens[$i]['p'] = null;
            $tokens[$i]['timing_source'] = 'interpolated';
            $tokens[$i]['content_match'] = 'unknown';
            $tokens[$i]['whisper_heard'] = null;
            $tokens[$i]['is_mismatch'] = true;
        }


        for ($i = 0; $i < $count; $i++) {
            $type = $tokens[$i]['type'] ?? '';

            if ($type === 'punctuation') {
                $prevEnd = $this->nearestTimedEnd($tokens, $i - 1) ?? 0;
                $tokens[$i]['start'] = $prevEnd + 5;
                $tokens[$i]['end'] = $prevEnd + 10;
            }

            if ($type === 'newline' && ! isset($tokens[$i]['start'])) {
                $prevEnd = $this->nearestTimedEnd($tokens, $i - 1) ?? 0;
                $tokens[$i]['start'] = $prevEnd;
                $tokens[$i]['end'] = $prevEnd;
            }
        }

        return $tokens;
    }


    protected function buildAllInterpolated(array $tokens): array
    {
        foreach ($tokens as &$token) {
            if (($token['type'] ?? '') === 'word') {
                $token['timing_source'] = 'interpolated';
                $token['content_match'] = 'unknown';
                $token['p'] = null;
                $token['is_mismatch'] = true;
            }
        }
        unset($token);

        return $tokens;
    }


    protected function whisperSpanMatchesScript(string $scriptNorm, array $whisperTokens, int $startIdx, int $consumed): bool
    {
        if ($scriptNorm === '' || $startIdx < 0 || ($startIdx + $consumed) > count($whisperTokens)) {
            return false;
        }

        return $this->normalizeHeardSpan($whisperTokens, $startIdx, $consumed) === $scriptNorm;
    }


    protected function normalizeHeardSpan(array $whisperTokens, int $startIdx, int $consumed): string
    {
        $allowDecimal = false;
        for ($i = $startIdx; $i < $startIdx + $consumed; $i++) {
            if (str_contains($whisperTokens[$i]['word'], '.')) {
                $allowDecimal = true;
                break;
            }
        }

        $acc = '';
        for ($i = $startIdx; $i < $startIdx + $consumed; $i++) {
            $acc .= $this->normalizeTokenPiece($whisperTokens[$i]['word'], $allowDecimal);
        }

        return $acc;
    }


    protected function whisperHeardFromSpan(array $whisperTokens, int $startIdx, int $consumed): string
    {
        $parts = [];
        for ($i = $startIdx; $i < $startIdx + $consumed; $i++) {
            $part = trim($whisperTokens[$i]['word']);
            if ($part !== '') {
                $parts[] = $part;
            }
        }

        return implode(' ', $parts);
    }


    protected function normalizeForMatch(string $word): string
    {
        $lower = mb_strtolower(trim($word));
        $decimal = preg_replace('/[^\d.]/u', '', $lower) ?? '';

        if ($decimal !== '' && str_contains($decimal, '.') && preg_match('/^\d+\.\d+$/', $decimal)) {
            return $decimal;
        }

        return preg_replace('/[^\p{L}\p{N}]/u', '', $lower) ?? '';
    }


    protected function normalizeTokenPiece(string $word, bool $allowDecimal): string
    {
        $lower = mb_strtolower(trim($word));

        if ($allowDecimal) {
            return preg_replace('/[^\d.]/u', '', $lower) ?? '';
        }

        return preg_replace('/[^\p{L}\p{N}]/u', '', $lower) ?? '';
    }


    protected function nearestTimedEnd(array $tokens, int $fromIdx): ?int
    {
        for ($i = $fromIdx; $i >= 0; $i--) {
            if (($tokens[$i]['type'] ?? '') === 'word' && ($tokens[$i]['timing_source'] ?? '') === 'whisper') {
                return (int) ($tokens[$i]['end'] ?? 0);
            }
        }

        return null;
    }


    protected function nearestTimedStart(array $tokens, int $fromIdx): ?int
    {
        $count = count($tokens);
        for ($i = $fromIdx; $i < $count; $i++) {
            if (($tokens[$i]['type'] ?? '') === 'word' && ($tokens[$i]['timing_source'] ?? '') === 'whisper') {
                return (int) ($tokens[$i]['start'] ?? 0);
            }
        }

        return null;
    }


    protected function extractWhisperTokens(array $whisperJson): array
    {
        $whisperTokens = [];

        if (! isset($whisperJson['transcription']) || ! is_array($whisperJson['transcription'])) {
            return $whisperTokens;
        }

        foreach ($whisperJson['transcription'] as $segment) {
            $segmentHadTokens = false;

            if (isset($segment['tokens']) && is_array($segment['tokens'])) {
                foreach ($segment['tokens'] as $token) {
                    $wordText = trim($token['text'] ?? '');

                    if ($wordText === '' || str_starts_with($wordText, '[_TT_') || str_starts_with($wordText, '[_BEG_') || str_starts_with($wordText, '[_EOT_')) {
                        continue;
                    }

                    $cleanWord = preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($wordText));
                    $isContractionSuffix = in_array($cleanWord, ['t', 's', 've', 'll', 'm', 'd', 're', 'nt', 'n'], true);
                    $isStartWithQuote = str_starts_with($wordText, "'") || str_starts_with($wordText, '’') || str_starts_with($wordText, '‘');


                    if (($isStartWithQuote || $isContractionSuffix) && $whisperTokens !== []) {
                        $lastIdx = count($whisperTokens) - 1;
                        $whisperTokens[$lastIdx]['word'] .= $wordText;
                        $whisperTokens[$lastIdx]['end'] = (int) ($token['offsets']['to'] ?? $whisperTokens[$lastIdx]['end']);
                        $whisperTokens[$lastIdx]['p'] = min($whisperTokens[$lastIdx]['p'], (float) ($token['p'] ?? 1.0));
                    } else {
                        $whisperTokens[] = [
                            'word' => $wordText,
                            'start' => (int) ($token['offsets']['from'] ?? 0),
                            'end' => (int) ($token['offsets']['to'] ?? 0),
                            'p' => (float) ($token['p'] ?? 1.0),
                        ];
                    }

                    $segmentHadTokens = true;
                }
            }


            if (! $segmentHadTokens) {
                $segmentText = trim((string) ($segment['text'] ?? ''));
                if ($segmentText === '') {
                    continue;
                }

                $segStart = (int) ($segment['offsets']['from'] ?? 0);
                $segEnd = (int) ($segment['offsets']['to'] ?? max($segStart + 500, $segStart));
                $words = preg_split('/\s+/u', $segmentText) ?: [];
                $wordTotal = count($words);
                $duration = max(1, $segEnd - $segStart);

                foreach ($words as $index => $word) {
                    $word = trim($word);
                    if ($word === '') {
                        continue;
                    }


                    $wordStart = $segStart + (int) floor($duration * $index / max(1, $wordTotal));
                    $wordEnd = $segStart + (int) floor($duration * ($index + 1) / max(1, $wordTotal));

                    $whisperTokens[] = [
                        'word' => $word,
                        'start' => $wordStart,
                        'end' => max($wordEnd, $wordStart + 50),
                        'p' => 0.75,
                    ];
                }
            }
        }

        return $whisperTokens;
    }
}
