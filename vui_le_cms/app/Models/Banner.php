<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    use HasFactory, HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'title',
        'description',
        'image_public_id',
        'link_url',
        'link_type',
        'link_id',
        'sort_order',
        'placement',
        'is_active',
        'start_date',
        'end_date',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    protected static function booted()
    {
        static::updating(function ($banner) {

            if ($banner->isDirty('image_public_id')) {
                $oldImageId = $banner->getOriginal('image_public_id');
                if (! empty($oldImageId) && ! str_starts_with($oldImageId, 'banners/')) {
                    app(\App\Services\Media\CloudinaryMediaService::class)
                        ->purgeIfReplaced($oldImageId, $banner->image_public_id, 'image');
                }
            }
        });

        static::deleted(function ($banner) {
            $imageId = $banner->image_public_id;

            if (empty($imageId)) {
                return;
            }

            if (str_starts_with($imageId, 'banners/')) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($imageId);

                return;
            }

            if (! str_starts_with($imageId, 'http://') && ! str_starts_with($imageId, 'https://')) {
                app(\App\Services\Media\CloudinaryMediaService::class)
                    ->purgeAsset($imageId, 'image');
            }
        });
    }


    public function getImageUrlAttribute()
    {
        if (empty($this->image_public_id)) {
            return null;
        }


        if (str_starts_with($this->image_public_id, 'http://') || str_starts_with($this->image_public_id, 'https://')) {
            return $this->image_public_id;
        }

        if (str_starts_with($this->image_public_id, 'banners/')) {
            return asset('storage/' . $this->image_public_id);
        }

        try {
            return app(\App\Services\Media\CloudinaryMediaService::class)
                ->generateOptimizedUrl($this->image_public_id, 'image');
        } catch (\Exception $e) {
            return null;
        }
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForPlacement($query, string $placement)
    {
        return $query->where('placement', $placement);
    }
}
