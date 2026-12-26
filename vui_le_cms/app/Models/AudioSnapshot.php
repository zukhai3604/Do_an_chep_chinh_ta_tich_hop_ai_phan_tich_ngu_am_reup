<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AudioSnapshot extends Model
{
    use HasUuids;

    protected $table = 'audio_snapshots';

    protected $fillable = [
        'audio_id',
        'transcript_text',
        'tokens',
        'version',
        'parent_snapshot_id',
        'status',
        'is_verified',
        'created_by',
        'published_by',
        'published_at',
    ];

    protected $casts = [
        'tokens' => 'array',
        'version' => 'integer',
        'is_verified' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publishedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function audio(): BelongsTo
    {
        return $this->belongsTo(Audio::class);
    }

    public function clozeExercises(): HasMany
    {
        return $this->hasMany(ClozeExercise::class, 'audio_snapshot_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AudioLine::class, 'audio_snapshot_id')->orderBy('order_index');
    }


    public function getTokenById(string $wordId): ?array
    {
        $tokens = $this->getCachedTokens();
        foreach ($tokens as $token) {
            if ($token['id'] === $wordId) {
                return $token;
            }
        }
        return null;
    }


    public function getCachedLines()
    {
        return app(\App\Services\Audio\SnapshotCacheService::class)->getCachedLines($this);
    }

    public function getCachedTokens(): array
    {
        return app(\App\Services\Audio\SnapshotCacheService::class)->getCachedTokens($this);
    }

    public function getCachedMeta(): array
    {
        return app(\App\Services\Audio\SnapshotCacheService::class)->getCachedMeta($this);
    }

    public function getNormalizedTokens(): array
    {
        $rawTokens = $this->getCachedTokens();
        $normalizedTokens = [];

        $rawList = [];
        if (isset($rawTokens['ids']) && isset($rawTokens['o'])) {
            foreach ($rawTokens['ids'] as $index => $id) {
                $rawList[] = [
                    'id' => $id,
                    'word' => $rawTokens['o'][$index] ?? '',
                ];
            }
        } else {
            foreach ($rawTokens as $index => $t) {
                $rawList[] = [
                    'id' => $t['id'] ?? $t['word_id'] ?? "w_$index",
                    'word' => $t['word'] ?? $t['o'] ?? $t['text'] ?? $t['t'] ?? '',
                ];
            }
        }

        foreach ($rawList as $index => $t) {
            $word = $t['word'];
            preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $word, $m);
            $normalizedTokens[] = [
                'id' => $t['id'],
                'index' => $index,
                'word' => $word,
                'prefix' => $m[1] ?? '',
                'core' => $m[2] ?? $word,
                'suffix' => $m[3] ?? '',
            ];
        }

        return $normalizedTokens;
    }

    public function clearCache(): void
    {
        app(\App\Services\Audio\SnapshotCacheService::class)->clearCache($this);
    }
}
