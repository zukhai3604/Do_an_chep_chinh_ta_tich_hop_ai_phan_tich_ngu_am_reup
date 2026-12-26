<?php

namespace App\Filament\Support;

class CmsReturnUrl
{
    public static function append(string $url, ?string $returnUrl = null): string
    {
        if (! filled($returnUrl) || ! self::isSafe($returnUrl)) {
            return $url;
        }

        $separator = str_contains($url, '?') ? '&' : '?';

        return $url . $separator . 'return=' . rawurlencode($returnUrl);
    }

    public static function resolve(?string $fallback = null): string
    {
        $return = request()->query('return');

        if (is_string($return) && filled($return) && self::isSafe($return)) {
            return $return;
        }

        return $fallback ?? url('/cms');
    }

    public static function isSafe(string $url): bool
    {
        $url = trim($url);

        if ($url === '' || str_starts_with($url, '//') || str_contains($url, "\n") || str_contains($url, "\r")) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '/cms/');
        }

        $parsed = parse_url($url);

        if (! is_array($parsed) || ! isset($parsed['host'])) {
            return false;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if ($appHost === null || $parsed['host'] !== $appHost) {
            return false;
        }

        $path = $parsed['path'] ?? '/';

        return str_starts_with($path, '/cms/');
    }
}
