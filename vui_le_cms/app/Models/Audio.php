<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Concerns\HasReports;

class Audio extends Model
{
    use HasFactory, HasUuids, SoftDeletes, HasReports;

    protected $table = 'audios';

    protected $fillable = [
        'title',
        'description',
        'category_id',
        'audio_source_id',
        'difficulty_id',
        'audio_public_id',
        'thumbnail_public_id',
        'transcript_status',
        'status',
        'user_id',
        'approved_by',
        'rejection_reason',
        'uploader_note',
        'duration',
        'current_script_id',
        'current_snapshot_id',
        'is_enabled',
    ];

    protected $casts = [
        'duration' => 'integer',
        'transcript_status' => 'string',
        'status' => 'string',
        'is_enabled' => 'boolean',
    ];

    protected $hidden = [
        'uploader_note',
    ];

    protected static function booted()
    {
        static::updating(function ($audio) {

            if ($audio->isDirty('audio_public_id')) {
                app(\App\Services\Media\CloudinaryMediaService::class)
                    ->purgeIfReplaced($audio->getOriginal('audio_public_id'), $audio->audio_public_id, 'video');
            }

            if ($audio->isDirty('thumbnail_public_id')) {
                app(\App\Services\Media\CloudinaryMediaService::class)
                    ->purgeIfReplaced($audio->getOriginal('thumbnail_public_id'), $audio->thumbnail_public_id, 'image');
            }
        });

        static::saved(function (Audio $audio) {
            if ((int) $audio->duration <= 0) {
                return;
            }

            if (! $audio->wasRecentlyCreated && ! $audio->wasChanged('duration')) {
                return;
            }

            \Illuminate\Support\Facades\DB::afterCommit(function () use ($audio) {
                app(\App\Services\Audio\AudioDurationTagService::class)
                    ->syncForAudio($audio->fresh());
            });
        });

        static::updated(function ($audio) {

            if ($audio->wasChanged('status') && $audio->status === 'approved') {
                if ($audio->snapshots()->count() === 0) {
                    app(\App\Services\Audio\AudioPublishService::class)->generateDraftSnapshot($audio);
                }
            }

            if ($audio->wasChanged('duration')) {
                $playlistIds = \Illuminate\Support\Facades\DB::table('playlist_audios')
                    ->where('audio_id', $audio->id)
                    ->pluck('playlist_id');

                if ($playlistIds->isNotEmpty()) {
                    $playlistService = app(\App\Services\Playlist\PlaylistService::class);
                    \App\Models\Playlist::query()
                        ->whereIn('id', $playlistIds)
                        ->each(fn (\App\Models\Playlist $playlist) => $playlistService->recalculateTotals($playlist));
                }
            }
        });

        static::deleting(function (Audio $audio) {
            $audio->purgeTranscriptGraph();
        });

        static::forceDeleting(function (Audio $audio) {
            $audio->purgeTranscriptGraph();
            \App\Support\Cache\AudioFilterOptionsCache::forget();
        });

        static::saved(function (Audio $audio) {
            if ($audio->wasChanged(['status', 'is_enabled', 'category_id', 'difficulty_id'])) {
                \App\Support\Cache\AudioFilterOptionsCache::forget();
            }
        });

        static::deleted(function ($audio) {
            $media = app(\App\Services\Media\CloudinaryMediaService::class);
            if ($audio->audio_public_id) {
                $media->purgeAsset($audio->audio_public_id, 'video');
            }

            if ($audio->thumbnail_public_id) {
                $media->purgeAsset($audio->thumbnail_public_id, 'image');
            }

            $playlistIds = \Illuminate\Support\Facades\DB::table('playlist_audios')
                ->where('audio_id', $audio->id)
                ->pluck('playlist_id');

            if ($playlistIds->isNotEmpty()) {
                \Illuminate\Support\Facades\DB::table('playlist_audios')
                    ->where('audio_id', $audio->id)
                    ->delete();

                $playlistService = app(\App\Services\Playlist\PlaylistService::class);
                \App\Models\Playlist::query()
                    ->whereIn('id', $playlistIds)
                    ->each(fn (\App\Models\Playlist $playlist) => $playlistService->recalculateTotals($playlist));
            }

            \App\Services\Analytics\TrendCalculationService::forgetDailyCaches();
        });

        static::restored(function (): void {
            \App\Services\Analytics\TrendCalculationService::forgetDailyCaches();
        });
    }


    public function purgeTranscriptGraph(): void
    {
        if ($this->current_snapshot_id !== null || $this->current_script_id !== null) {
            $this->forceFill([
                'current_snapshot_id' => null,
                'current_script_id'   => null,
            ])->saveQuietly();
        }

        $this->snapshots()->orderBy('version')->each(function (AudioSnapshot $snapshot) {
            $snapshot->clearCache();
            $snapshot->delete();
        });

        $this->scripts()->each(fn (AudioScript $script) => $script->forceDelete());

        WhisperJob::query()->where('audio_id', $this->id)->delete();

        app(\App\Services\Audio\WhisperValidationService::class)->clearTranscriptionCache($this);

        session()->forget('audio_working_snap_' . $this->id);
    }


    public function resolveDurationSeconds(): int
    {
        if ((int) $this->duration > 0) {
            return (int) $this->duration;
        }

        if (! $this->current_snapshot_id) {
            return 0;
        }

        $maxEndMs = AudioLine::query()
            ->where('audio_snapshot_id', $this->current_snapshot_id)
            ->max('end_time_ms');

        return $maxEndMs > 0 ? (int) ceil($maxEndMs / 1000) : 0;
    }


    public function syncStoredDuration(): bool
    {
        $seconds = $this->resolveDurationSeconds();

        if ($seconds <= 0 || (int) $this->duration === $seconds) {
            return false;
        }

        $this->forceFill(['duration' => $seconds])->saveQuietly();

        app(\App\Services\Audio\AudioDurationTagService::class)->syncForAudio($this->fresh());

        return true;
    }


    public function getAudioUrlAttribute()
    {
        if (!empty($this->audio_public_id)) {
            try {
                return app(\App\Services\Media\CloudinaryMediaService::class)
                    ->generateOptimizedUrl($this->audio_public_id, 'video');
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }


    public function getThumbnailUrlAttribute()
    {
        if (!empty($this->thumbnail_public_id)) {
            try {
                return app(\App\Services\Media\CloudinaryMediaService::class)
                    ->generateOptimizedUrl($this->thumbnail_public_id, 'image');
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }

    public function audioCategory()
    {
        return $this->belongsTo(AudioCategory::class, 'category_id');
    }

    public function audioSource()
    {
        return $this->belongsTo(AudioSource::class, 'audio_source_id');
    }

    public function audioTags()
    {
        return $this->belongsToMany(AudioTag::class, 'audio_tag_items', 'audio_id', 'tag_id')
            ->withTimestamps();
    }

    public function audioTopics()
    {
        return $this->belongsToMany(AudioTopic::class, 'audio_topic_items', 'audio_id', 'topic_id')
            ->withTimestamps();
    }

    public function audioDifficulty()
    {
        return $this->belongsTo(AudioDifficulty::class, 'difficulty_id');
    }

    public function scripts()
    {
        return $this->hasMany(AudioScript::class);
    }

    public function currentScript()
    {
        return $this->belongsTo(AudioScript::class, 'current_script_id');
    }

    public function currentSnapshot()
    {
        return $this->belongsTo(AudioSnapshot::class, 'current_snapshot_id');
    }

    public function snapshots(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AudioSnapshot::class, 'audio_id')->orderByDesc('version');
    }


    public function publish(): AudioSnapshot
    {
        return app(\App\Services\Audio\AudioPublishService::class)->publish($this);
    }


    public function hasDirtyScript(): bool
    {
        $latestSnapshot = $this->snapshots()->first();
        $currentScript = $this->currentScript;

        if (!$currentScript) {
            return false;
        }
        if (!$latestSnapshot) {
            return true;
        }

        return $this->scriptContentDiffersFromTranscript(
            $currentScript->content,
            $latestSnapshot->transcript_text
        );
    }


    public function hasDirtyScriptForSnapshot(?AudioSnapshot $snapshot): bool
    {
        if (!$snapshot) {
            return false;
        }

        $currentScript = $this->currentScript;
        if (!$currentScript) {
            return false;
        }

        return $this->scriptContentDiffersFromTranscript(
            $currentScript->content,
            $snapshot->transcript_text
        );
    }

    private function scriptContentDiffersFromTranscript(?string $scriptContent, ?string $transcript): bool
    {
        return trim((string) $scriptContent) !== trim((string) $transcript);
    }


    public function resolvedSnapshot(): ?AudioSnapshot
    {
        return app(\App\Services\Audio\SnapshotResolver::class)->resolve($this);
    }


    public static function hardenNormalize(?string $word): string
    {
        if (!$word) {
            return '';
        }

        $word = str_replace(['’', '‘', '`'], "'", trim($word));
        preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $word, $m);
        $core = $m[2] ?? $word;
        $core = preg_replace("/[^\p{L}\p{N}']/u", '', $core);

        return mb_strtolower($core);
    }


    public static function sanitizeUtf8(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $text = strtr($text, [
            "\x98" => "'",
            "\x99" => "'",
            "\x92" => "'",
            "\x93" => '"',
            "\x94" => '"',
            "\x96" => '–',
            "\x97" => '—',
        ]);

        if (! mb_check_encoding($text, 'UTF-8')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }

        return $text;
    }


    public static function formatLineText(string $text): string
    {
        $text = self::sanitizeUtf8(trim($text));
        while (true) {
            $prev = $text;
            $text = ltrim($text, "-–—•* \t\n\r\0\x0B");
            if ($text === $prev) {
                break;
            }
        }

        return $text;
    }


    public static function sanitizeAlignedTokens(array $tokens): array
    {
        foreach ($tokens as &$token) {
            if (! is_array($token)) {
                continue;
            }
            foreach (['o', 't', 'word', 'core', 'whisper_heard'] as $key) {
                if (isset($token[$key]) && is_string($token[$key])) {
                    $token[$key] = self::sanitizeUtf8($token[$key]);
                }
            }
            unset($token['norm']);
        }
        unset($token);

        return $tokens;
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }


    public function scopeCommunityPendingUploads(Builder $query): Builder
    {
        return $query
            ->where('status', 'pending')
            ->whereNotNull('user_id')
            ->whereHas('user', fn (Builder $q) => $q
                ->whereDoesntHave('roles', fn (Builder $r) => $r->whereIn('name', ['admin', 'mod'])));
    }


    public function isStaffCurated(): bool
    {
        if (! $this->user_id) {
            return true;
        }

        $user = $this->relationLoaded('user')
            ? $this->user
            : $this->user()->first();

        if ($user === null) {
            return false;
        }

        if ($user->isAdmin() || $user->isMod()) {
            return true;
        }

        $cms = app(\App\Services\Auth\CmsPermissionService::class);

        return $cms->userCan($user, $cms->permissionName('audios', 'create'))
            || $cms->userCan($user, $cms->permissionName('audios', 'approve'));
    }

    public function uploaderLabel(): string
    {
        if ($this->isStaffCurated()) {
            return 'VuiLe · ' . ($this->user?->name ?? 'CMS');
        }

        return 'Cộng đồng · ' . ($this->user?->name ?? '—');
    }

    public function playlists(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Playlist::class, 'playlist_audios', 'audio_id', 'playlist_id')
            ->withPivot('order_index', 'added_by')
            ->withTimestamps();
    }

    public function clozeExercises(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClozeExercise::class, 'audio_id');
    }


    public function currentPublicClozeExercise(): ?ClozeExercise
    {
        if (! $this->is_enabled || ! $this->current_snapshot_id) {
            return null;
        }

        return $this->clozeExercises()
            ->where('audio_snapshot_id', $this->current_snapshot_id)
            ->first();
    }

    public function whisperJobs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WhisperJob::class, 'audio_id')->orderByDesc('started_at');
    }

    public function userProgress(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UserAudioProgress::class, 'audio_id');
    }

    public function comments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Comment::class, 'audio_id');
    }


    public function getUniqueLearnersCountAttribute(): int
    {

        $snapIds = $this->snapshots()->pluck('id');

        return \App\Models\ClozeAttempt::whereIn('audio_snapshot_id', $snapIds)
            ->distinct('user_id')
            ->count('user_id');
    }


    public function getTotalClozeAttemptsAttribute(): int
    {
        $snapIds = $this->snapshots()->pluck('id');

        return \App\Models\ClozeAttempt::whereIn('audio_snapshot_id', $snapIds)->count();
    }
}
