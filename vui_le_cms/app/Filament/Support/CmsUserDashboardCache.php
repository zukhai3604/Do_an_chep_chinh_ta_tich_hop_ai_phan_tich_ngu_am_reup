<?php

namespace App\Filament\Support;

use Illuminate\Support\Facades\Cache;

class CmsUserDashboardCache
{
    public static function key(string $userId): string
    {
        return 'cms:user-learning-dash:' . $userId;
    }

    public static function forget(?string $userId): void
    {
        if (filled($userId)) {
            Cache::forget(static::key($userId));
        }
    }
}
