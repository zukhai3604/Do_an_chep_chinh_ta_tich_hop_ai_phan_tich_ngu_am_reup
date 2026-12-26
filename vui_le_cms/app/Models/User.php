<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, HasFactory, Notifiable, HasUuids, SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'avatar_public_id',
        'status',
        'phone',
        'birth_date',
        'gender',
        'profile_completed',
        'push_notifications_enabled',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'password' => 'hashed',
        'status' => 'string',
        'profile_completed' => 'boolean',
        'push_notifications_enabled' => 'boolean',
    ];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasRole('admin') || $this->hasRole('mod');
    }


    public function roles()
    {
        return $this->morphToMany(Role::class, 'model', 'model_has_roles');
    }

    public function permissions()
    {
        return $this->morphToMany(Permission::class, 'model', 'model_has_permissions');
    }

    public function hasRole($role): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('name', $role);
        }

        return $this->roles()->where('name', $role)->exists();
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function isMod(): bool
    {
        return $this->hasRole('mod');
    }

    public function canAuthenticate(): bool
    {
        return $this->status === 'active' && ! $this->trashed();
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function markEmailAsVerified(?\DateTimeInterface $at = null): void
    {
        $this->forceFill([
            'email_verified_at' => $at ?? now(),
        ])->save();
    }

    public function isProtectedFromManagement(): bool
    {
        $currentUserId = auth()->id();

        return $this->isAdmin() || ($currentUserId !== null && $this->id === $currentUserId);
    }

    public function revokeApiTokens(): void
    {
        $this->tokens()->delete();
    }

    public function lockAccount(): void
    {
        if ($this->status === 'locked') {
            return;
        }

        $this->forceFill(['status' => 'locked'])->save();
        $this->revokeApiTokens();
    }

    public function unlockAccount(): void
    {
        $this->forceFill(['status' => 'active'])->save();
    }

    public function prepareForDeletion(): void
    {
        $originalEmail = $this->email;
        $timestamp = time();

        $this->forceFill([
            'status' => 'deleted',
            'email' => $originalEmail . '_deleted_' . $timestamp,
        ])->save();

        $this->revokeApiTokens();


        foreach ($this->authProviders()->get() as $provider) {
            $provider->update([
                'provider_id' => $provider->provider_id . '_deleted_' . $timestamp,
            ]);
        }
    }

    public function hasPermission($permission): bool
    {
        $hasDirectPermission = $this->permissions()->where('name', $permission)->exists();
        if ($hasDirectPermission) {
            return true;
        }

        return $this->roles()
            ->whereHas('permissions', fn($q) => $q->where('name', $permission))
            ->exists();
    }


    public function playlists()
    {
        return $this->hasMany(Playlist::class, 'user_id');
    }

    public function authProviders()
    {
        return $this->hasMany(UserAuthProvider::class);
    }

    public function usesGoogleAuth(): bool
    {
        if ($this->relationLoaded('authProviders')) {
            return $this->authProviders->contains('provider_name', 'google');
        }

        return $this->authProviders()->where('provider_name', 'google')->exists();
    }

    public function usesPasswordAuth(): bool
    {
        return ! $this->usesGoogleAuth();
    }

    public function hasUsername(): bool
    {
        return filled($this->username);
    }


    public function mentionHandle(): string
    {
        return filled($this->username) ? (string) $this->username : (string) $this->name;
    }

    public function authMethodLabel(): string
    {
        return $this->usesGoogleAuth()
            ? 'Đăng nhập bằng Google'
            : 'Đăng nhập bằng Email';
    }

    public function authMethodDescription(): string
    {
        return $this->usesGoogleAuth()
            ? 'Đăng nhập qua Google — không dùng mật khẩu email.'
            : 'Đăng ký/đăng nhập bằng email và mật khẩu (app hoặc tạo từ CMS).';
    }


    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereHas('roles', fn (Builder $roleQuery) => $roleQuery->whereIn('name', ['admin', 'mod']));
    }


    public function scopeLearners(Builder $query): Builder
    {
        return $query->whereDoesntHave('roles', fn (Builder $roleQuery) => $roleQuery->whereIn('name', ['admin', 'mod']));
    }


    public function scopeGoogleAuth(Builder $query): Builder
    {
        return $query->whereHas(
            'authProviders',
            fn (Builder $providerQuery) => $providerQuery->where('provider_name', 'google'),
        );
    }


    public function scopePasswordAuth(Builder $query): Builder
    {
        return $query->whereDoesntHave(
            'authProviders',
            fn (Builder $providerQuery) => $providerQuery->where('provider_name', 'google'),
        );
    }

    public function isStaffAccount(): bool
    {
        return $this->isAdmin() || $this->isMod();
    }

    public function favoriteAudios()
    {
        return $this->belongsToMany(Audio::class, 'user_favorite_audios', 'user_id', 'audio_id')
            ->withTimestamps();
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function audioProgress()
    {
        return $this->hasMany(UserAudioProgress::class);
    }

    public function notifications()
    {
        return $this->hasMany(UserNotification::class, 'user_id');
    }

    public function streak()
    {
        return $this->hasOne(UserStreak::class);
    }

    public function clozeAttempts()
    {
        return $this->hasMany(ClozeAttempt::class, 'user_id');
    }

    public function clozeProgress()
    {
        return $this->hasMany(UserClozeProgress::class, 'user_id');
    }

    public function suggestions()
    {
        return $this->hasMany(Suggestion::class, 'user_id');
    }

    protected static function booted()
    {
        static::updating(function ($user) {

            if ($user->isDirty('avatar_public_id')) {
                $oldAvatarId = $user->getOriginal('avatar_public_id');
                app(\App\Services\Media\CloudinaryMediaService::class)
                    ->purgeIfReplaced($oldAvatarId, $user->avatar_public_id, 'image');
            }
        });

        static::deleted(function ($user) {
            if ($user->avatar_public_id) {
                app(\App\Services\Media\CloudinaryMediaService::class)
                    ->purgeAsset($user->avatar_public_id, 'image');
            }
        });
    }


    /**
     * Resolved Cloudinary URL for API / CMS display (not a database column).
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (empty($this->avatar_public_id)) {
            return null;
        }

        try {
            $url = app(\App\Services\Media\CloudinaryMediaService::class)
                ->generateOptimizedUrl($this->avatar_public_id, 'image', null, [
                    'crop'    => 'thumb',
                    'gravity' => 'face',
                    'width'   => 400,
                    'height'  => 400,
                ]);

            return $url !== '' ? $url : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    public function notificationRecipientLabel(): string
    {
        $email = trim((string) ($this->email ?? ''));
        $phone = trim((string) ($this->phone ?? ''));
        $name = trim((string) ($this->name ?? ''));

        if ($name !== '' && $email !== '') {
            return $phone !== ''
                ? "{$name} · {$email} · {$phone}"
                : "{$name} · {$email}";
        }

        return $email !== '' ? $email : ($name !== '' ? $name : (string) $this->id);
    }

    public function initials(): string
    {
        $name = trim((string) $this->name);

        if ($name === '') {
            return '?';
        }

        $parts = preg_split('/\s+/u', $name) ?: [];

        if (count($parts) >= 2) {
            return mb_strtoupper(
                mb_substr($parts[0], 0, 1) . mb_substr($parts[count($parts) - 1], 0, 1)
            );
        }

        return mb_strtoupper(mb_substr($name, 0, 2));
    }

    public function avatarFallbackColor(): string
    {
        $colors = ['#0d9488', '#dc2626', '#6366f1', '#d97706', '#0891b2', '#be185d'];
        $hash = crc32((string) ($this->name ?: $this->email ?: $this->id));

        return $colors[abs($hash) % count($colors)];
    }

    public function presenceOnlineWindowMinutes(): int
    {
        return max(1, (int) config('presence.online_window_minutes', 5));
    }


    public function presenceState(): string
    {
        if ($this->last_seen_at === null) {
            return 'never_seen';
        }

        if ($this->last_seen_at->gte(now()->subMinutes($this->presenceOnlineWindowMinutes()))) {
            return 'online';
        }

        return 'offline';
    }

    public function isPresenceOnline(): bool
    {
        return $this->presenceState() === 'online';
    }

    public function presenceLabel(): string
    {
        return match ($this->presenceState()) {
            'online' => 'Đang online',
            'offline' => 'Offline',
            default => 'Chưa từng mở app',
        };
    }

    public function presenceDetailLabel(): string
    {
        if ($this->last_seen_at === null) {
            return 'Chưa ghi nhận lần mở app';
        }

        $absolute = $this->last_seen_at->timezone(config('app.timezone'))->format('d/m/Y H:i');
        $relative = $this->last_seen_at->locale('vi')->diffForHumans();

        if ($this->isPresenceOnline()) {
            return "Hoạt động {$relative} · {$absolute}";
        }

        return "Lần cuối {$relative} · {$absolute}";
    }


    public static function notificationRecipientOptions(?string $search = null, int $limit = 50): array
    {
        $query = static::query()->where('status', 'active');
        $search = trim((string) $search);

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($builder) use ($term) {
                $builder->where('name', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term);
            });
        }

        return $query
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->mapWithKeys(fn (self $user) => [$user->id => $user->notificationRecipientLabel()])
            ->all();
    }


    public static function notificationRecipientLabelsFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return static::query()
            ->whereIn('id', $userIds)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (self $user) => [$user->id => $user->notificationRecipientLabel()])
            ->all();
    }
}
