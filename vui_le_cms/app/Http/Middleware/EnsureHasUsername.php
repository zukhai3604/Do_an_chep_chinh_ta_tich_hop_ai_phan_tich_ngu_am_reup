<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


class EnsureHasUsername
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->hasUsername()) {
            return $next($request);
        }

        if ($this->isExempt($request)) {
            return $next($request);
        }

        return ApiResponse::error(
            'Vui lòng thiết lập username trước khi sử dụng tính năng này.',
            ['requires_username' => true],
            403
        );
    }

    private function isExempt(Request $request): bool
    {
        $path = trim($request->path(), '/');

        if ($path === 'api/auth/logout') {
            return true;
        }

        if ($path === 'api/auth/set-username') {
            return true;
        }

        if ($path === 'api/auth/me' && $request->isMethod('GET')) {
            return true;
        }

        if ($path === 'api/auth/me/account' && $request->isMethod('DELETE')) {
            return true;
        }

        return false;
    }
}
