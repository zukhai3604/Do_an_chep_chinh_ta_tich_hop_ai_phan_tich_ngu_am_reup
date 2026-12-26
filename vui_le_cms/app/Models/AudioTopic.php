<?php

namespace App\Models;

use App\Models\Concerns\GeneratesUniqueSlug;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AudioTopic extends Model
{
    use GeneratesUniqueSlug, HasFactory, HasUuids;

    protected $table = 'audio_topics';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'name',
        'slug',
        'cover_public_id',
        'color_hex',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active'  => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $topic) {
            if ($topic->isDirty('cover_public_id')) {
                app(\App\Services\Media\CloudinaryMediaService::class)
                    ->purgeIfReplaced($topic->getOriginal('cover_public_id'), $topic->cover_public_id, 'image');
            }
        });

        static::deleting(function (self $topic) {
            if ($topic->cover_public_id) {
                app(\App\Services\Media\CloudinaryMediaService::class)
                    ->purgeAsset($topic->cover_public_id, 'image');
            }
        });
    }

    public function audios()
    {
        return $this->belongsToMany(Audio::class, 'audio_topic_items', 'topic_id', 'audio_id')
            ->withTimestamps();
    }

    public function getCoverUrlAttribute(): ?string
    {
        if (empty($this->cover_public_id)) {
            return null;
        }

        if (Str::startsWith($this->cover_public_id, ['http://', 'https://'])) {
            return $this->cover_public_id;
        }

        return app(\App\Services\Media\CloudinaryMediaService::class)
            ->generateOptimizedUrl($this->cover_public_id, 'image', null, ['w_600', 'h_400', 'c_fill', 'g_auto']);
    }

    public function scopeForExplore($query)
    {
        return $query
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
