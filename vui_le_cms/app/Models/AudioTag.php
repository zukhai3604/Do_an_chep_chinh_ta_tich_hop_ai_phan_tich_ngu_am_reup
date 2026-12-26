<?php

namespace App\Models;

use App\Models\Concerns\GeneratesUniqueSlug;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AudioTag extends Model
{
    use GeneratesUniqueSlug, HasFactory, HasUuids;

    public const TYPE_ACCENT = 'accent';

    public const TYPE_EXAM = 'exam';

    public const TYPE_SPEED = 'speed';

    public const TYPE_DURATION = 'duration';


    public const DURATION_BUCKET_SHORT_MAX_SECONDS = 299;


    public const DURATION_BUCKET_MEDIUM_MAX_SECONDS = 900;


    public const FILTER_TYPES = [
        self::TYPE_ACCENT,
        self::TYPE_EXAM,
        self::TYPE_SPEED,
        self::TYPE_DURATION,
    ];

    protected $table = 'audio_tags';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'name',
        'slug',
        'type',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active'  => 'boolean',
    ];

    public static function filterTypeOptions(): array
    {
        return [
            self::TYPE_ACCENT => 'Giọng',
            self::TYPE_EXAM    => 'Kỳ thi',
            self::TYPE_SPEED   => 'Tốc độ',
            self::TYPE_DURATION => 'Thời lượng',
        ];
    }

    public static function filterTypeLabel(string $type): string
    {
        return self::filterTypeOptions()[$type] ?? $type;
    }

    public static function durationSortOrderForSeconds(int $seconds): ?int
    {
        if ($seconds <= 0) {
            return null;
        }

        if ($seconds <= self::DURATION_BUCKET_SHORT_MAX_SECONDS) {
            return 1;
        }

        if ($seconds <= self::DURATION_BUCKET_MEDIUM_MAX_SECONDS) {
            return 2;
        }

        return 3;
    }

    public static function findActiveDurationTagForSeconds(int $seconds): ?self
    {
        $sortOrder = self::durationSortOrderForSeconds($seconds);

        if ($sortOrder === null) {
            return null;
        }

        return self::query()
            ->where('type', self::TYPE_DURATION)
            ->where('is_active', true)
            ->where('sort_order', $sortOrder)
            ->orderBy('name')
            ->first();
    }

    public function audios()
    {
        return $this->belongsToMany(Audio::class, 'audio_tag_items', 'tag_id', 'audio_id')
            ->withTimestamps();
    }

    public function scopeFilterTags($query)
    {
        return $query
            ->whereIn('type', self::FILTER_TYPES)
            ->where('is_active', true)
            ->orderBy('type')
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
