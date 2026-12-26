<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\CheckRole;

return Application::configure(basePath: dirname(__DIR__))
    ->withCommands(array_filter([
        class_exists(\Quatrebarbes\Larchiclass\Commands\LarchiModelCommand::class) ? \Quatrebarbes\Larchiclass\Commands\LarchiModelCommand::class : null,
        class_exists(\Quatrebarbes\Larchiclass\Commands\LarchiClassCommand::class) ? \Quatrebarbes\Larchiclass\Commands\LarchiClassCommand::class : null,
    ]))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role' => CheckRole::class,
            'active.user' => \App\Http\Middleware\EnsureActiveUser::class,
            'has.username' => \App\Http\Middleware\EnsureHasUsername::class,
        ]);

        $middleware->appendToGroup('api', [
            \App\Http\Middleware\UpdateLastSeenAt::class,
        ]);


        $middleware->redirectTo(
            fn (\Illuminate\Http\Request $request) => $request->expectsJson() || $request->is('api/*') ? null : '/admin/login'
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                if ($e instanceof \Illuminate\Validation\ValidationException) {
                    return \App\Http\Responses\ApiResponse::error($e->getMessage(), $e->errors(), 422);
                }
                if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                    return \App\Http\Responses\ApiResponse::error('Unauthenticated.', null, 401);
                }
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
                    return \App\Http\Responses\ApiResponse::error('Unauthorized access.', null, 403);
                }
                if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                    return \App\Http\Responses\ApiResponse::error('Resource not found.', null, 404);
                }
                if ($e instanceof \App\Exceptions\ArchitectureViolationException) {
                    return \App\Http\Responses\ApiResponse::error($e->getMessage(), null, 418);
                }


                $code = $e->getCode();
                $statusCode = (is_numeric($code) && (int)$code >= 400 && (int)$code < 600) ? (int)$code : 500;
                $message = config('app.debug') ? $e->getMessage() : 'Đã xảy ra lỗi hệ thống. Vui lòng thử lại sau.';
                return \App\Http\Responses\ApiResponse::error($message, null, $statusCode);
            }
        });
    })->create();
