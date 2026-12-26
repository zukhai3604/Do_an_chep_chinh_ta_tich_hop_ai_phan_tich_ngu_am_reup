<?php

namespace App\Support\Cache;

use Illuminate\Support\Facades\Cache;

class AudioFilterOptionsCache
{
    public const KEY = 'audio_filter_options_v1';

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }


    public static function remember(callable $builder): array
    {
        return Cache::remember(self::KEY, now()->addDay(), $builder);
    }
}
