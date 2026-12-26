<?php

namespace App\Models;

use App\Models\Concerns\HasReports;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Playlist extends Model
{
    use HasFactory, HasUuids, HasReports;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'name',
        'description',
        'cover_public_id',
        'is_public',
        'visibility',
        'type',
        'total_audios',
        'total_duration',
        'total_views',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'total_audios' => 'integer',
        'total_duration' => 'integer',
        'total_views' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function audios()
    {
        return $this->belongsToMany(Audio::class, 'playlist_audios', 'playlist_id', 'audio_id')
            ->using(PlaylistAudio::class)
            ->withPivot('order_index', 'added_by')
            ->withTimestamps()
            ->orderBy('order_index');
    }


    protected static function booted()
    {
        static::updating(function ($playlist) {
            app(\App\Services\Media\CloudinaryMediaService::class)
                ->purgeIfReplaced($playlist->getOriginal('cover_public_id'), $playlist->cover_public_id, 'image');
        });

        static::deleted(function ($playlist) {
            $coverId = $playlist->cover_public_id;

            if (empty($coverId)) {
                return;
            }

            if (str_starts_with($coverId, 'http://') || str_starts_with($coverId, 'https://')) {
                return;
            }

            app(\App\Services\Media\CloudinaryMediaService::class)
                ->purgeAsset($coverId, 'image');
        });
    }


    public function getCoverUrlAttribute()
    {
        if (empty($this->cover_public_id)) {
            return null;
        }

        if (str_starts_with($this->cover_public_id, 'http://')
            || str_starts_with($this->cover_public_id, 'https://')) {
            return $this->cover_public_id;
        }

        try {
            return app(\App\Services\Media\CloudinaryMediaService::class)
                ->generateOptimizedUrl($this->cover_public_id, 'image');
        } catch (\Exception $e) {
            return null;
        }
    }
}
