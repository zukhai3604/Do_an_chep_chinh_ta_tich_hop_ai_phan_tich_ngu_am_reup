<?php

namespace App\Services\Audio;

use App\Services\Audio\DTOs\AudioLineDto;
use App\Models\AudioLine;
use App\Models\AudioSnapshot;
use Illuminate\Support\Facades\DB;


class AudioLineService
{

    private const MAX_WORDS_PER_LINE = 10;


    private const MAX_LINE_DURATION_MS = 7000;


    private const PAUSE_BREAK_MS = 800;


    private const MIN_WORDS_FOR_SENTENCE_BREAK = 4;

    public function getForSnapshot(string $snapshotId): array
    {
        AudioSnapshot::findOrFail($snapshotId);

        return AudioLine::where('audio_snapshot_id', $snapshotId)
            ->orderBy('order_index')
            ->get()
            ->map(fn($row) => new AudioLineDto(
                startMs: $row->start_time_ms,
                endMs: $row->end_time_ms,
                content: $row->text ?? '',
                index: $row->order_index,
                id: $row->id
            ))
            ->toArray();
    }


    public function updateLine(string $lineId, array $data): void
    {
        $mapped = [];
        if (isset($data['start_ms']))
            $mapped['start_time_ms'] = $data['start_ms'];
        if (isset($data['start_time_ms']))
            $mapped['start_time_ms'] = $data['start_time_ms'];

        if (isset($data['end_ms']))
            $mapped['end_time_ms'] = $data['end_ms'];
        if (isset($data['end_time_ms']))
            $mapped['end_time_ms'] = $data['end_time_ms'];

        if (isset($data['content']))
            $mapped['text'] = $data['content'];
        if (isset($data['text']))
            $mapped['text'] = $data['text'];

        if (isset($data['start_index']))
            $mapped['start_index'] = $data['start_index'];
        if (isset($data['end_index']))
            $mapped['end_index'] = $data['end_index'];

        if (empty($mapped))
            return;

        AudioLine::where('id', $lineId)->update($mapped);
    }


    public function createLineForSnapshot(string $snapshotId, array $data): void
    {
        $snapshot = AudioSnapshot::findOrFail($snapshotId);

        DB::transaction(function () use ($snapshot, $snapshotId, $data) {
            $orderIndex = $data['order_index'] ?? $data['index'] ?? null;

            if ($orderIndex === null) {
                $orderIndex = AudioLine::where('audio_snapshot_id', $snapshotId)->max('order_index') ?? -1;
                $orderIndex++;
            } else {
                AudioLine::where('audio_snapshot_id', $snapshotId)
                    ->where('order_index', '>=', $orderIndex)
                    ->orderBy('order_index', 'desc')
                    ->increment('order_index');
            }

            AudioLine::create([
                'audio_snapshot_id' => $snapshotId,
                'snapshot_version' => $snapshot->version,
                'start_time_ms' => $data['start_time_ms'] ?? $data['start_ms'] ?? 0,
                'end_time_ms' => $data['end_time_ms'] ?? $data['end_ms'] ?? 0,
                'text' => $data['text'] ?? $data['content'] ?? '',
                'order_index' => $orderIndex,
                'start_index' => $data['start_index'] ?? null,
                'end_index' => $data['end_index'] ?? null,
            ]);
        });
    }


    public function deleteLine(string $lineId): void
    {
        DB::transaction(function () use ($lineId) {
            $line = AudioLine::find($lineId);
            if (!$line)
                return;

            $snapshotId = $line->audio_snapshot_id;
            $index = $line->order_index;

            $line->delete();

            AudioLine::where('audio_snapshot_id', $snapshotId)
                ->where('order_index', '>', $index)
                ->orderBy('order_index', 'asc')
                ->decrement('order_index');
        });
    }


    public function syncForSnapshot(string $snapshotId, array $lines): void
    {
        $snapshot = AudioSnapshot::findOrFail($snapshotId);

        DB::transaction(function () use ($snapshot, $snapshotId, $lines) {
            AudioLine::where('audio_snapshot_id', $snapshotId)->delete();

            foreach ($lines as $orderIndex => $line) {
                AudioLine::create([
                    'audio_snapshot_id' => $snapshotId,
                    'snapshot_version' => $snapshot->version,
                    'start_time_ms' => $line->startMs,
                    'end_time_ms' => $line->endMs,
                    'text' => $line->content,
                    'order_index' => $orderIndex,
                    'start_index' => $line->startIndex,
                    'end_index' => $line->endIndex,
                ]);
            }
        });
    }


    public function updateLineByOrder(string $snapshotId, int $index, array $data): void
    {
        $mapped = [];
        if (isset($data['start_ms']))
            $mapped['start_time_ms'] = $data['start_ms'];
        if (isset($data['end_ms']))
            $mapped['end_time_ms'] = $data['end_ms'];
        if (isset($data['content']))
            $mapped['text'] = $data['content'];

        if (empty($mapped))
            return;

        AudioLine::where('audio_snapshot_id', $snapshotId)
            ->where('order_index', $index)
            ->update($mapped);
    }


    public function syncLinesFromAlignedTokens(string $snapshotId): int
    {
        $snapshot = AudioSnapshot::findOrFail($snapshotId);


        $tokenList = $this->flattenTokens($snapshot->getCachedTokens());

        if (empty($tokenList)) {
            return 0;
        }


        $this->redistributeMismatchTimings($tokenList);


        $lines = $this->groupLinesFromTranscript($tokenList);


        if (empty($lines)) {
            $lines = $this->groupTokensIntoLines($tokenList);
        }


        $lines = $this->attachWordIndicesToLines($lines, $tokenList);


        $lines = $this->syncLineBoundsFromTokenIndices($lines, $tokenList);

        if (empty($lines)) {
            return 0;
        }


        $this->syncForSnapshot($snapshotId, $lines);
        $snapshot->clearCache();

        return count($lines);
    }


    private function flattenTokens(array $rawTokens): array
    {
        if (isset($rawTokens['ids'], $rawTokens['o'])) {
            $list = [];
            foreach ($rawTokens['ids'] as $index => $id) {
                $list[] = [
                    'id' => $id,
                    'o' => $rawTokens['o'][$index] ?? '',
                    't' => $rawTokens['t'][$index] ?? '',
                    'start' => $rawTokens['start'][$index] ?? null,
                    'end' => $rawTokens['end'][$index] ?? null,
                    'is_mismatch' => $rawTokens['is_mismatch'][$index] ?? false,
                    'p' => $rawTokens['p'][$index] ?? null,
                ];
            }

            return $list;
        }

        return array_values(array_filter($rawTokens, fn ($t) => is_array($t)));
    }


    public function refineKaraokeLines(array $lines): array
    {
        $refined = [];

        foreach ($lines as $line) {
            $words = preg_split('/\s+/u', trim($line->content), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($words) <= self::MAX_WORDS_PER_LINE) {
                $refined[] = $line;
                continue;
            }

            $chunks = $this->smartSplitWords($words, self::MAX_WORDS_PER_LINE);
            $duration = max($line->endMs - $line->startMs, count($chunks) * 500);

            $totalChars = 0;
            foreach ($chunks as $chunkWords) {
                $totalChars += mb_strlen(implode(' ', $chunkWords));
            }
            if ($totalChars === 0) $totalChars = 1;

            $currentStart = $line->startMs;
            foreach ($chunks as $chunkIndex => $chunkWords) {
                $chunkText = implode(' ', $chunkWords);
                $chunkChars = mb_strlen($chunkText);
                $chunkDuration = (int) round(($chunkChars / $totalChars) * $duration);

                $start = $currentStart;
                $end = $chunkIndex === count($chunks) - 1
                    ? $line->endMs
                    : $currentStart + $chunkDuration;

                $refined[] = new AudioLineDto(
                    startMs: $start,
                    endMs: max($end, $start + 500),
                    content: \App\Models\Audio::formatLineText($chunkText),
                    index: count($refined),
                );

                $currentStart = $end;
            }
        }

        return array_values($refined);
    }


    private function groupTokensIntoLines(array $tokenList): array
    {
        $lines = [];
        $buffer = [];
        $lineStartMs = null;
        $lineEndMs = null;
        $prevEndMs = null;

        $flush = function () use (&$lines, &$buffer, &$lineStartMs, &$lineEndMs, &$prevEndMs) {
            if (empty($buffer)) {
                return;
            }

            $text = \App\Models\Audio::formatLineText(implode(' ', $buffer));
            if ($text === '') {
                $buffer = [];
                $lineStartMs = null;
                $lineEndMs = null;

                return;
            }

            $start = $lineStartMs ?? 0;
            $end = $lineEndMs ?? ($start + 2000);

            $lines[] = new AudioLineDto(
                startMs: $start,
                endMs: max($end, $start + 500),
                content: $text,
                index: count($lines),
            );

            $buffer = [];
            $lineStartMs = null;
            $lineEndMs = null;
            $prevEndMs = null;
        };

        foreach ($tokenList as $tok) {
            $o = (string) ($tok['o'] ?? $tok['word'] ?? '');
            $t = (string) ($tok['t'] ?? '');

            if ($o === "\n" || $t === "\n") {
                $flush();
                continue;
            }

            if ($o === ' ' || $t === 'space') {
                continue;
            }

            if ($t === 'punctuation') {
                if (! empty($buffer)) {
                    $buffer[count($buffer) - 1] .= $o;
                }
                continue;
            }

            if (trim($o) === '') {
                continue;
            }

            $start = isset($tok['start']) ? (int) $tok['start'] : null;
            $end = isset($tok['end']) ? (int) $tok['end'] : null;

            if ($prevEndMs !== null && $start !== null && ! empty($buffer)) {
                $gap = $start - $prevEndMs;
                if ($gap >= self::PAUSE_BREAK_MS && count($buffer) >= 3) {
                    $flush();
                }
            }

            if ($lineStartMs === null && $start !== null) {
                $lineStartMs = $start;
            }

            if ($end !== null) {
                $lineEndMs = $end;
                $prevEndMs = $end;
            }

            $buffer[] = $o;

            if ($this->shouldBreakLine($buffer, $lineStartMs, $lineEndMs)) {
                $flush();
            }
        }

        $flush();

        return $lines;
    }


    private function shouldBreakLine(array $buffer, ?int $lineStartMs, ?int $lineEndMs): bool
    {
        $wordCount = count($buffer);
        if ($wordCount === 0) {
            return false;
        }

        if ($wordCount >= self::MAX_WORDS_PER_LINE) {
            return true;
        }

        if ($lineStartMs !== null && $lineEndMs !== null
            && ($lineEndMs - $lineStartMs) >= self::MAX_LINE_DURATION_MS) {
            return true;
        }

        if ($wordCount < self::MIN_WORDS_FOR_SENTENCE_BREAK) {
            return false;
        }

        $lastWord = (string) $buffer[$wordCount - 1];

        if (preg_match('/[.!?][\'""]?$/u', $lastWord)) {
            return true;
        }

        $softBreakAt = (int) ceil(self::MAX_WORDS_PER_LINE * 0.65);

        return $wordCount >= $softBreakAt && preg_match('/[,;:][\'""]?$/u', $lastWord);
    }


    private function groupLinesFromTranscript(array $tokenList): array
    {
        $lines = [];
        $currentChunk = [];

        foreach ($tokenList as $tok) {
            $o = (string) ($tok['o'] ?? '');
            $t = (string) ($tok['t'] ?? '');

            if ($o === "\n" || $t === "\n") {
                if (! empty($currentChunk)) {
                    $lines = array_merge($lines, $this->splitTokenChunkIntoLines($currentChunk));
                    $currentChunk = [];
                }
                continue;
            }

            $currentChunk[] = $tok;
        }

        if (! empty($currentChunk)) {
            $lines = array_merge($lines, $this->splitTokenChunkIntoLines($currentChunk));
        }

        return $this->reindexLineDtos($lines);
    }


    private function redistributeMismatchTimings(array &$tokenList): void
    {
        $n = count($tokenList);
        $i = 0;

        while ($i < $n) {
            if (! $this->isWordToken($tokenList[$i]) || empty($tokenList[$i]['is_mismatch'])) {
                $i++;
                continue;
            }

            $runStart = $i;
            while ($i < $n && $this->isWordToken($tokenList[$i]) && ! empty($tokenList[$i]['is_mismatch'])) {
                $i++;
            }
            $runEnd = $i - 1;

            $prevEnd = $this->lastTimedEndBefore($tokenList, $runStart);
            $nextStart = $this->firstTimedStartAfter($tokenList, $runEnd);

            $runCount = $runEnd - $runStart + 1;
            if ($nextStart === null) {
                $nextStart = $prevEnd + max(200, $runCount * 180);
            }

            $gap = max($runCount * 80, $nextStart - $prevEnd - 10);
            $slice = (int) floor($gap / $runCount);

            for ($j = $runStart; $j <= $runEnd; $j++) {
                $offset = $j - $runStart;
                $start = $prevEnd + 5 + ($offset * $slice);
                $end = $j === $runEnd
                    ? min($nextStart - 5, $start + $slice)
                    : $start + $slice - 1;

                $tokenList[$j]['start'] = max(0, $start);
                $tokenList[$j]['end'] = max($tokenList[$j]['start'] + 40, $end);
            }
        }
    }


    private function isWordToken(array $tok): bool
    {
        $o = (string) ($tok['o'] ?? '');
        $t = (string) ($tok['t'] ?? '');

        return $o !== ' ' && $t !== 'space' && $t !== 'punctuation' && $o !== "\n" && $t !== "\n" && trim($o) !== '';
    }


    private function lastTimedEndBefore(array $tokenList, int $beforeIndex): int
    {
        for ($j = $beforeIndex - 1; $j >= 0; $j--) {
            if (isset($tokenList[$j]['end']) && (int) $tokenList[$j]['end'] > 0) {
                return (int) $tokenList[$j]['end'];
            }
        }

        return 0;
    }


    private function firstTimedStartAfter(array $tokenList, int $afterIndex): ?int
    {
        $n = count($tokenList);
        for ($j = $afterIndex + 1; $j < $n; $j++) {
            if (! $this->isWordToken($tokenList[$j]) || ! empty($tokenList[$j]['is_mismatch'])) {
                continue;
            }
            if (isset($tokenList[$j]['start']) && (int) $tokenList[$j]['start'] > 0) {
                return (int) $tokenList[$j]['start'];
            }
        }

        return null;
    }


    private function reindexLineDtos(array $lines): array
    {
        $reindexed = [];
        foreach ($lines as $index => $line) {
            $reindexed[] = new AudioLineDto(
                startMs: $line->startMs,
                endMs: $line->endMs,
                content: $line->content,
                index: $index,
            );
        }

        return $reindexed;
    }


    private function splitTokenChunkIntoLines(array $tokens): array
    {
        $wordTokensOnly = array_values(array_filter($tokens, function ($tok) {
            $o = (string) ($tok['o'] ?? '');
            $t = (string) ($tok['t'] ?? '');

            return $o !== ' ' && $t !== 'space' && $t !== 'punctuation' && trim($o) !== '';
        }));

        $n = count($wordTokensOnly);
        if ($n === 0) {
            return [];
        }

        if ($n <= self::MAX_WORDS_PER_LINE) {
            return [$this->buildLineDtoFromTokens($tokens)];
        }

        $chunksCount = (int) ceil($n / self::MAX_WORDS_PER_LINE);
        $idealL = (int) round($n / $chunksCount);
        $minL = max(1, $n - ($chunksCount - 1) * self::MAX_WORDS_PER_LINE);
        $maxL = min(self::MAX_WORDS_PER_LINE, $n - 1);

        $bestL = $idealL;
        $bestScore = -999999;

        for ($L = $minL; $L <= $maxL; $L++) {
            $wordToken = $wordTokensOnly[$L - 1];
            $word = (string) ($wordToken['o'] ?? '');
            $score = -abs($L - $idealL) * 3;

            if (preg_match('/[.!?][\'""]?$/u', $word)) {
                $score += 150;
            } elseif (preg_match('/[,;:][\'""]?$/u', $word)) {
                $score += 80;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestL = $L;
            }
        }

        $targetWordToken = $wordTokensOnly[$bestL - 1];
        $splitIndex = 0;
        foreach ($tokens as $index => $tok) {
            if ($tok === $targetWordToken) {
                $splitIndex = $index + 1;
                break;
            }
        }

        $leftTokens = array_slice($tokens, 0, $splitIndex);
        $rightTokens = array_slice($tokens, $splitIndex);

        return array_merge(
            $this->splitTokenChunkIntoLines($leftTokens),
            $this->splitTokenChunkIntoLines($rightTokens)
        );
    }


    private function buildLineDtoFromTokens(array $tokens): AudioLineDto
    {
        $buffer = [];
        $startMs = null;
        $endMs = null;

        foreach ($tokens as $tok) {
            $o = (string) ($tok['o'] ?? '');
            $t = (string) ($tok['t'] ?? '');

            if ($o === ' ' || $t === 'space') continue;

            $start = isset($tok['start']) ? (int) $tok['start'] : null;
            $end = isset($tok['end']) ? (int) $tok['end'] : null;

            if ($startMs === null && $start !== null) {
                $startMs = $start;
            }
            if ($end !== null) {
                $endMs = $end;
            }

            if ($t === 'punctuation') {
                if (!empty($buffer)) {
                    $buffer[count($buffer) - 1] .= $o;
                }
            } else {
                $buffer[] = $o;
            }
        }

        $text = \App\Models\Audio::formatLineText(implode(' ', $buffer));
        $start = $startMs ?? 0;
        $end = $endMs ?? ($start + 2000);

        return new AudioLineDto(
            startMs: $start,
            endMs: max($end, $start + 500),
            content: $text,
            index: 0
        );
    }


    public function deleteBySnapshot(string $snapshotId): void
    {
        AudioLine::where('audio_snapshot_id', $snapshotId)->delete();
    }


    public function smartSplitWords(array $words, int $maxWords = 10): array
    {
        $n = count($words);
        if ($n <= $maxWords) {


            for ($i = 2; $i < $n - 2; $i++) {
                if (preg_match('/[.!?][\'""]?$/u', $words[$i])) {
                    $left = array_slice($words, 0, $i + 1);
                    $right = array_slice($words, $i + 1);
                    return array_merge(
                        $this->smartSplitWords($left, $maxWords),
                        $this->smartSplitWords($right, $maxWords)
                    );
                }
            }
            return [$words];
        }


        $chunksCount = (int) ceil($n / $maxWords);
        $idealL = (int) round($n / $chunksCount);


        $minL = max(1, $n - ($chunksCount - 1) * $maxWords);
        $maxL = min($maxWords, $n - 1);

        $bestL = $idealL;
        $bestScore = -999999;

        for ($L = $minL; $L <= $maxL; $L++) {
            $word = $words[$L - 1];
            $score = -abs($L - $idealL) * 3;

            if (preg_match('/[.!?][\'""]?$/u', $word)) {
                $score += 150;
            } elseif (preg_match('/[,;:][\'""]?$/u', $word)) {
                $score += 80;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestL = $L;
            }
        }

        $left = array_slice($words, 0, $bestL);
        $right = array_slice($words, $bestL);

        return array_merge(
            $this->smartSplitWords($left, $maxWords),
            $this->smartSplitWords($right, $maxWords)
        );
    }


    private function attachWordIndicesToLines(array $lines, array $tokenList): array
    {
        $cursor = 0;
        $tokenCount = count($tokenList);
        $result = [];

        foreach ($lines as $index => $line) {
            $expectedWords = preg_split('/\s+/u', trim($line->content), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if ($expectedWords === []) {
                $result[] = $line;
                continue;
            }

            while ($cursor < $tokenCount) {
                if (! $this->isWordToken($tokenList[$cursor])) {
                    $cursor++;
                    continue;
                }

                $start = (int) ($tokenList[$cursor]['start'] ?? 0);
                if ($start >= $line->startMs - 200) {
                    break;
                }

                $cursor++;
            }

            $searchFrom = max(0, $cursor - 2);
            $searchTo = min($tokenCount, $cursor + count($expectedWords) * 4 + 30);

            [$startIndex, $endIndex] = $this->findIndicesByWordSequence(
                $expectedWords,
                $tokenList,
                $searchFrom,
                $searchTo
            );

            if ($startIndex === null) {
                $nextLineStart = isset($lines[$index + 1])
                    ? $lines[$index + 1]->startMs
                    : ($line->endMs + 5000);
                [$startIndex, $endIndex] = $this->findTokenIndexRangeForLine($line, $tokenList, $nextLineStart);
            } elseif ($endIndex !== null) {
                $cursor = $endIndex + 1;
            }

            $result[] = new AudioLineDto(
                startMs: $line->startMs,
                endMs: $line->endMs,
                content: $line->content,
                index: $line->index,
                id: $line->id,
                startIndex: $startIndex,
                endIndex: $endIndex,
            );
        }

        return $result;
    }


    private function findIndicesByWordSequence(
        array $expectedWords,
        array $tokenList,
        int $searchFrom,
        int $searchTo
    ): array {
        $expected = array_map(fn (string $w) => $this->normalizeMatchWord($w), $expectedWords);
        $need = count($expected);

        if ($need === 0) {
            return [null, null];
        }

        $wordIndices = [];
        $searchTo = min(count($tokenList), max($searchFrom + 1, $searchTo));

        for ($i = $searchFrom; $i < $searchTo; $i++) {
            if ($this->isWordToken($tokenList[$i])) {
                $wordIndices[] = $i;
            }
        }

        for ($i = 0; $i <= count($wordIndices) - $need; $i++) {
            $match = true;

            for ($j = 0; $j < $need; $j++) {
                $tokenWord = $this->normalizeMatchWord((string) ($tokenList[$wordIndices[$i + $j]]['o'] ?? ''));
                if ($tokenWord !== $expected[$j]) {
                    $match = false;
                    break;
                }
            }

            if ($match) {
                return [$wordIndices[$i], $wordIndices[$i + $need - 1]];
            }
        }

        return [null, null];
    }

    private function normalizeMatchWord(string $word): string
    {
        return mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $word) ?? '');
    }


    private function syncLineBoundsFromTokenIndices(array $lines, array $tokenList): array
    {
        $result = [];

        foreach ($lines as $index => $line) {
            $nextLineStart = isset($lines[$index + 1])
                ? $lines[$index + 1]->startMs
                : ($line->endMs + 5000);

            $startMs = $line->startMs;
            $endMs = $line->endMs;
            $startIndex = $line->startIndex;
            $endIndex = $line->endIndex;

            if ($startIndex === null || $endIndex === null) {
                [$startIndex, $endIndex] = $this->findTokenIndexRangeForLine($line, $tokenList, $nextLineStart);
            }

            if ($startIndex !== null && isset($tokenList[$startIndex]['start'])) {
                $startMs = (int) $tokenList[$startIndex]['start'];
            }

            if ($endIndex !== null && isset($tokenList[$endIndex]['end'])) {
                $endMs = (int) $tokenList[$endIndex]['end'];
            }

            $result[] = new AudioLineDto(
                startMs: $startMs,
                endMs: max($endMs, $startMs + 200),
                content: $line->content,
                index: $line->index,
                id: $line->id,
                startIndex: $startIndex,
                endIndex: $endIndex,
            );
        }

        return $result;
    }


    private function findTokenIndexRangeForLine(
        AudioLineDto $line,
        array $tokenList,
        ?int $nextLineStartMs = null
    ): array {
        $expectedWords = preg_split('/\s+/u', trim($line->content), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $expectedCount = count($expectedWords);

        if ($expectedCount === 0) {
            return [null, null];
        }

        $windowStart = max(0, $line->startMs - 120);
        $windowEnd = min(
            $line->endMs + 120,
            ($nextLineStartMs ?? ($line->endMs + 500)) - 1
        );

        $candidates = [];

        foreach ($tokenList as $idx => $tok) {
            if (! $this->isWordToken($tok)) {
                continue;
            }

            $start = (int) ($tok['start'] ?? 0);

            if ($start < $windowStart || $start > $windowEnd) {
                continue;
            }

            $candidates[] = $idx;
        }

        if (count($candidates) >= $expectedCount) {
            return [$candidates[0], $candidates[$expectedCount - 1]];
        }

        if ($candidates !== []) {
            return [$candidates[0], $candidates[count($candidates) - 1]];
        }

        return [null, null];
    }

}
