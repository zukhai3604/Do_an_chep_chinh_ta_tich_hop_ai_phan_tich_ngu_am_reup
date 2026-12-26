<?php

namespace App\Http\Cache;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ApiCache
{

    public static function keyFromRequest(Request $request): string
    {
        $url = $request->fullUrl();
        $userSuffix = auth()->check() ? ':user_' . auth()->id() : ':guest';


        $includes = $request->query('include', 'none');
        $fields = $request->query('fields', 'all');
        $depth = $request->query('depth', '1');
        $limit = $request->query('limit', '15');
        $page = $request->query('page', '1');

        return "api:cache:" . md5($url . $userSuffix . $includes . $fields . $depth . $limit . $page);
    }


    public static function remember(string $key, array $tags, int $ttl, \Closure $callback)
    {
        $isHit = Cache::tags($tags)->has($key);

        $data = Cache::tags($tags)->remember($key, $ttl, $callback);


        return [
            'data' => $data,
            'cache' => [
                'hit' => $isHit,
                'key' => config('app.debug') ? $key : 'hidden'
            ]
        ];
    }


    public static function flush(string $tag): void
    {
        Cache::tags([$tag])->flush();
        Log::info("API Cache flushed for tag: {$tag}");
    }
}
