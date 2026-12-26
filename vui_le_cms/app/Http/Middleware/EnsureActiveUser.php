<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->canAuthenticate()) {
            $user->currentAccessToken()?->delete();

            if ($request->is('api/*')) {
                return ApiResponse::error('Tài khoản đã bị khóa hoặc không khả dụng.', null, 403);
            }

            abort(403, 'Tài khoản đã bị khóa hoặc không khả dụng.');
        }

        return $next($request);
    }
}
