<?php

namespace App\Filament\Support;

use App\Filament\Resources\AudioResource;
use App\Filament\Resources\ClozeAttemptResource;
use App\Filament\Resources\ClozeDraftResource;
use App\Filament\Resources\Playlists\PlaylistResource;
use App\Filament\Resources\UserResource;
use App\Models\Audio;
use App\Models\ClozeAttempt;
use App\Models\Playlist;
use App\Models\User;
use App\Models\UserClozeProgress;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class CmsEntityUrls
{
    public static function user(?User $user): ?string
    {
        if ($user === null || ! UserResource::canViewAny()) {
            return null;
        }

        return UserResource::getUrl('view', ['record' => $user]);
    }

    public static function userId(?string $userId): ?string
    {
        if ($userId === null || $userId === '' || ! UserResource::canViewAny()) {
            return null;
        }

        return UserResource::getUrl('view', ['record' => $userId]);
    }

    public static function audio(Audio|string|null $audioOrId): ?string
    {
        $id = $audioOrId instanceof Audio ? $audioOrId->id : $audioOrId;

        if ($id === null || $id === '') {
            return null;
        }

        return AudioResource::getUrl('view', ['record' => $id], isAbsolute: false);
    }

    public static function playlist(?Playlist $playlist): ?string
    {
        if ($playlist === null) {
            return null;
        }

        return PlaylistResource::getUrl('view', ['record' => $playlist]);
    }

    public static function clozeAttempt(ClozeAttempt | string | null $attemptOrId, ?string $returnUrl = null): ?string
    {
        $id = $attemptOrId instanceof ClozeAttempt ? $attemptOrId->id : $attemptOrId;

        if ($id === null || $id === '') {
            return null;
        }

        return CmsReturnUrl::append(
            ClozeAttemptResource::getUrl('view', ['record' => $id]),
            $returnUrl,
        );
    }

    public static function clozeDraft(UserClozeProgress | string | null $progressOrId, ?string $returnUrl = null): ?string
    {
        $id = $progressOrId instanceof UserClozeProgress ? $progressOrId->id : $progressOrId;

        if ($id === null || $id === '') {
            return null;
        }

        return CmsReturnUrl::append(
            ClozeDraftResource::getUrl('view', ['record' => $id]),
            $returnUrl,
        );
    }

    public static function audioThumbnailUrl(?Audio $audio): ?string
    {
        if ($audio === null) {
            return null;
        }

        if (filled($audio->thumbnail_url)) {
            return $audio->thumbnail_url;
        }

        if (filled($audio->thumbnail_public_id) && Str::startsWith($audio->thumbnail_public_id, ['http://', 'https://'])) {
            return $audio->thumbnail_public_id;
        }

        return null;
    }

    public static function audioThumbnailPlaceholder(): string
    {
        return 'https://ui-avatars.com/api/?name=A&background=4B2E2B&color=fff&size=128';
    }

    public static function userAvatarUrl(?User $user): string
    {
        $url = $user?->avatar_url;

        if (filled($url)) {
            return $url;
        }

        $name = urlencode($user?->name ?: 'U');

        return "https://ui-avatars.com/api/?name={$name}&background=4B2E2B&color=fff&size=128";
    }

    public static function userCardHtml(?User $user, string $label = 'Người dùng', string $variant = 'brand'): HtmlString|string
    {
        if ($user === null) {
            return 'Không xác định';
        }

        $url = e(self::user($user) ?? '#');
        $avatar = e(self::userAvatarUrl($user));
        $name = e($user->name);
        $label = e($label);
        $cardClass = $variant === 'danger' ? 'cms-entity-card cms-entity-card--danger' : 'cms-entity-card';
        $avatarClass = $variant === 'danger' ? 'cms-avatar cms-avatar--md cms-avatar--danger' : 'cms-avatar cms-avatar--md cms-avatar--brand';

        return new HtmlString("
            <a href=\"{$url}\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"cms-entity-link\" onclick=\"event.stopPropagation()\">
                <div class=\"{$cardClass}\">
                    <img src=\"{$avatar}\" class=\"{$avatarClass}\" alt=\"\" loading=\"lazy\" />
                    <div class=\"cms-entity-card__body\">
                        <div class=\"cms-entity-card__label\">{$label}</div>
                        <div class=\"cms-entity-card__title\">{$name}</div>
                    </div>
                    <div class=\"cms-entity-card__chevron\">
                        <svg xmlns=\"http://www.w3.org/2000/svg\" fill=\"none\" viewBox=\"0 0 24 24\" stroke-width=\"2\" stroke=\"currentColor\">
                            <path stroke-linecap=\"round\" stroke-linejoin=\"round\" d=\"M8.25 4.5l7.5 7.5-7.5 7.5\" />
                        </svg>
                    </div>
                </div>
            </a>
        ");
    }

    public static function audioCardHtml(?Audio $audio, string $label = 'Bài nghe', string $variant = 'amber'): HtmlString|string
    {
        if ($audio === null) {
            return 'Không xác định';
        }

        $url = e(self::audio($audio) ?? '#');
        $thumbnail = e(self::audioThumbnailUrl($audio) ?? self::audioThumbnailPlaceholder());
        $title = e($audio->title);
        $label = e($label);
        $cardClass = match ($variant) {
            'violet' => 'cms-entity-card cms-entity-card--violet',
            default => 'cms-entity-card cms-entity-card--amber',
        };
        $coverClass = match ($variant) {
            'violet' => 'cms-cover cms-cover--lg cms-cover--violet',
            default => 'cms-cover cms-cover--lg cms-cover--amber',
        };

        return new HtmlString("
            <a href=\"{$url}\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"cms-entity-link\">
                <div class=\"{$cardClass}\">
                    <img src=\"{$thumbnail}\" class=\"{$coverClass}\" alt=\"\" loading=\"lazy\" />
                    <div class=\"cms-entity-card__body\">
                        <div class=\"cms-entity-card__label\">{$label}</div>
                        <div class=\"cms-entity-card__title\">{$title}</div>
                    </div>
                    <div class=\"cms-entity-card__chevron\">
                        <svg xmlns=\"http://www.w3.org/2000/svg\" fill=\"none\" viewBox=\"0 0 24 24\" stroke-width=\"2\" stroke=\"currentColor\">
                            <path stroke-linecap=\"round\" stroke-linejoin=\"round\" d=\"M8.25 4.5l7.5 7.5-7.5 7.5\" />
                        </svg>
                    </div>
                </div>
            </a>
        ");
    }

    public static function playlistCardHtml(?Playlist $playlist, string $label = 'Playlist'): HtmlString|string
    {
        if ($playlist === null) {
            return 'Không xác định';
        }

        $url = e(self::playlist($playlist) ?? '#');
        $cover = e($playlist->cover_url ?: self::audioThumbnailPlaceholder());
        $title = e($playlist->name);
        $label = e($label);

        return new HtmlString("
            <a href=\"{$url}\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"cms-entity-link\">
                <div class=\"cms-entity-card cms-entity-card--violet\">
                    <img src=\"{$cover}\" class=\"cms-cover cms-cover--lg cms-cover--violet\" alt=\"\" loading=\"lazy\" />
                    <div class=\"cms-entity-card__body\">
                        <div class=\"cms-entity-card__label\">{$label}</div>
                        <div class=\"cms-entity-card__title\">{$title}</div>
                    </div>
                    <div class=\"cms-entity-card__chevron\">
                        <svg xmlns=\"http://www.w3.org/2000/svg\" fill=\"none\" viewBox=\"0 0 24 24\" stroke-width=\"2\" stroke=\"currentColor\">
                            <path stroke-linecap=\"round\" stroke-linejoin=\"round\" d=\"M8.25 4.5l7.5 7.5-7.5 7.5\" />
                        </svg>
                    </div>
                </div>
            </a>
        ");
    }
}
