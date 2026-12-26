<?php

namespace App\Filament\Support;

final class CmsPermissions
{
    public static function can(string $permission): bool
    {
        return auth()->user()?->can($permission) ?? false;
    }

    public static function canUpdateAudios(): bool
    {
        return self::can('update_audios');
    }

    public static function canUpdateBanners(): bool
    {
        return self::can('update_banners');
    }

    public static function canUpdatePlaylists(): bool
    {
        return self::can('update_playlists');
    }

    public static function canUpdateComments(): bool
    {
        return self::can('update_comments');
    }

    public static function canDeleteComments(): bool
    {
        return self::can('delete_comments');
    }
}
