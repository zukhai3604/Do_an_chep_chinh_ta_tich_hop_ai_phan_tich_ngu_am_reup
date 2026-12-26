<?php

namespace App\Services\Audio;

use App\Models\AudioSnapshot;
use Illuminate\Support\Facades\Cache;

final class SnapshotCacheService
{
    public function getCachedLines(AudioSnapshot $snapshot)
    {
        return Cache::remember("audio_snapshot:{$snapshot->id}:lines", 86400, function () use ($snapshot) {
            return clone $snapshot->lines;
        });
    }

    public function getCachedTokens(AudioSnapshot $snapshot): array
    {
        return Cache::remember("audio_snapshot:{$snapshot->id}:tokens", 86400, function () use ($snapshot) {
            return is_array($snapshot->tokens) ? $snapshot->tokens : [];
        });
    }

    public function getCachedMeta(AudioSnapshot $snapshot): array
    {
        return Cache::remember("audio_snapshot:{$snapshot->id}:meta", 86400, function () use ($snapshot) {
            return [
                'id' => $snapshot->id,
                'version' => $snapshot->version,
                'status' => 'published',
                'created_at' => $snapshot->created_at?->format('Y-m-d H:i:s'),
                'is_current' => $snapshot->audio && $snapshot->audio->resolvedSnapshot()?->id === $snapshot->id,
                'parent_snapshot_id' => $snapshot->parent_snapshot_id,
                'transcript_length' => mb_strlen($snapshot->transcript_text ?? ''),
                'token_count' => is_array($snapshot->tokens) ? count($snapshot->tokens) : 0,
            ];
        });
    }

    public function clearCache(AudioSnapshot $snapshot): void
    {
        Cache::forget("audio_snapshot:{$snapshot->id}:lines");
        Cache::forget("audio_snapshot:{$snapshot->id}:tokens");
        Cache::forget("audio_snapshot:{$snapshot->id}:meta");
    }

    public function warm(AudioSnapshot $snapshot): void
    {
        $this->getCachedMeta($snapshot);
        $this->getCachedTokens($snapshot);
        $this->getCachedLines($snapshot);
    }
}
