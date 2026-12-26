<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{

    public function handle(Request $request, Closure $next, string $roles): Response
    {
        if (!auth()->check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthorized'], 401);
            }
            abort(401, 'Unauthorized');
        }


        $delimiter = str_contains($roles, ',') ? ',' : '|';
        $allowedRoles = array_map('trim', explode($delimiter, $roles));
        $userRole = auth()->user()->role;

        if (!in_array($userRole, $allowedRoles)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Bạn không có quyền truy cập'], 403);
            }
            abort(403, 'Bạn không có quyền truy cập');
        }

        return $next($request);
    }
}
