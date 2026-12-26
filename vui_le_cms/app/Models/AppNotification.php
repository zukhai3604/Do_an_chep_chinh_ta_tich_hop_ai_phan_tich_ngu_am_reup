<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppNotification extends Model
{
    use HasFactory, HasUuids;

    public const AUDIENCE_ALL = 'all';
    public const AUDIENCE_USERS = 'users';

    public const CHANNEL_BROADCAST = 'broadcast';
    public const CHANNEL_PERSONAL = 'personal';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'title',
        'content',
        'type',
        'target_url',
        'metadata',
        'audience',
        'delivery_channel',
        'recipient_user_ids',
    ];

    protected $casts = [
        'recipient_user_ids' => 'array',
        'metadata' => 'array',
    ];

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class, 'notification_id');
    }

    public function readUserNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class, 'notification_id')->where('is_read', true);
    }

    public function audienceLabel(): string
    {
        return match ($this->audience) {
            self::AUDIENCE_USERS => 'User cụ thể',
            default => 'Tất cả người dùng',
        };
    }

    public function isPersonal(): bool
    {
        return $this->delivery_channel === self::CHANNEL_PERSONAL;
    }

    public function isBroadcast(): bool
    {
        return $this->delivery_channel === self::CHANNEL_BROADCAST;
    }


    public function scopeBroadcast($query)
    {
        return $query->where('delivery_channel', self::CHANNEL_BROADCAST);
    }
}
