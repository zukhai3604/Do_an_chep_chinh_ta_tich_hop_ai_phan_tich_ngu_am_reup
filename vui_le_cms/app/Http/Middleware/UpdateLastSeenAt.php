<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;


class UpdateLastSeenAt
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        if ($user === null) {
            return $response;
        }

        $throttleSeconds = max(30, (int) config('presence.touch_throttle_seconds', 90));
        $cacheKey = 'presence:last_seen_touch:' . $user->getKey();

        if (! Cache::add($cacheKey, true, $throttleSeconds)) {
            return $response;
        }

        $user->forceFill(['last_seen_at' => now()])->saveQuietly();

        return $response;
    }
}
