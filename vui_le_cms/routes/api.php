<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AudioController;
use App\Http\Controllers\Api\PlaylistController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\ListeningController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\StreakController;

use App\Http\Controllers\Api\SuggestionController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\AudioProgressController;
use App\Http\Controllers\Api\ClozeController;
use App\Http\Controllers\Api\BannerController;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\DeviceTokenController;

Route::middleware('throttle:60,1')->get('/audios/proxy/{filename}', [AudioController::class, 'proxyFile']);

Route::middleware('throttle:300,1')->get('/check-username', [AuthController::class, 'checkUsername']);

Route::prefix('auth')->group(function () {
    Route::middleware('throttle:300,1')->get('/check-username', [AuthController::class, 'checkUsername']);

    Route::middleware('throttle:5,1')->group(function () {
        Route::post('/register/send-otp', [AuthController::class, 'sendOtpRegister']);
        Route::post('/register/verify-otp', [AuthController::class, 'verifyOtpRegister']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/google-login', [AuthController::class, 'googleLogin']);
        Route::post('/forgot/send-otp', [AuthController::class, 'sendOtpForgot']);
        Route::post('/forgot/verify-otp', [AuthController::class, 'verifyOtpForgot']);
        Route::post('/forgot/reset', [AuthController::class, 'resetPassword']);
    });


    Route::middleware(['auth:sanctum', 'active.user', 'has.username'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);


        Route::prefix('me')->group(function () {
            Route::get('/', [UserController::class, 'profile']);
            Route::put('/', [UserController::class, 'updateProfile']);
            Route::post('/', [UserController::class, 'updateProfile']);
            Route::get('/streak', [StreakController::class, 'show']);
            Route::get('/enrollments', [UserController::class, 'enrollments']);
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
            Route::get('/notifications/push-settings', [NotificationController::class, 'pushSettings']);
            Route::put('/notifications/push-settings', [NotificationController::class, 'updatePushSettings']);
            Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
            Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
            Route::post('/device-token', [DeviceTokenController::class, 'store']);
            Route::delete('/device-token', [DeviceTokenController::class, 'destroy']);
            Route::get('/history', [AudioController::class, 'history']);
            Route::get('/attempts', [ClozeController::class, 'userAttempts']);
            Route::put('/password', [AuthController::class, 'changePassword']);
            Route::delete('/account', [AccountController::class, 'destroy']);
        });


        Route::post('/audios/upload', [AudioController::class, 'uploadAndCreate']);
        Route::get('/audios/options', [AudioController::class, 'getUploadOptions']);
        Route::apiResource('audios', AudioController::class)->except(['index', 'show']);


        Route::prefix('learning')->group(function () {
            Route::post('/audios/{id}/progress', [AudioProgressController::class, 'update']);
            Route::get('/audios/{id}/progress', [AudioProgressController::class, 'show']);


            Route::post('/audios/{id}/play', [AudioController::class, 'trackPlay']);

            Route::post('/listening/heartbeat', [ListeningController::class, 'heartbeat']);
            Route::get('/listening/today', [ListeningController::class, 'today']);

            Route::prefix('exercises')->group(function () {
                Route::get('/', [ClozeController::class, 'index']);
                Route::get('/in-progress', [ClozeController::class, 'inProgress']);
                Route::get('{id}', [ClozeController::class, 'show']);
                Route::post('{id}/start', [ClozeController::class, 'start']);
                Route::get('{id}/progress', [ClozeController::class, 'progress']);
                Route::put('{id}/progress', [ClozeController::class, 'saveProgress']);
                Route::post('{id}/complete', [ClozeController::class, 'complete']);
                Route::get('{id}/attempts', [ClozeController::class, 'attempts']);
                Route::get('{id}/review', [ClozeController::class, 'review']);
                Route::post('{id}/retry', [ClozeController::class, 'retry']);
                Route::get('attempts/{id}', [ClozeController::class, 'showAttempt']);
                Route::get('attempts/{id}/ai-coach', [ClozeController::class, 'aiCoach']);
            });
        });


        Route::prefix('social')->group(function () {

            Route::get('/favorites', [FavoriteController::class, 'index']);
            Route::post('/audios/{id}/favorite', [FavoriteController::class, 'add']);
            Route::delete('/audios/{id}/favorite', [FavoriteController::class, 'remove']);

            Route::get('/audios/{id}/comments', [CommentController::class, 'index']);
            Route::post('/audios/{id}/comments', [CommentController::class, 'store']);
            Route::put('/comments/{id}', [CommentController::class, 'update']);
            Route::delete('/comments/{id}', [CommentController::class, 'destroy']);


            Route::post('/reports', [ReportController::class, 'store']);


            Route::post('/suggestions', [SuggestionController::class, 'store']);
        });

    });

    Route::middleware(['auth:sanctum', 'active.user'])->post('/set-username', [AuthController::class, 'setUsername']);
});

Route::middleware('throttle:120,1')->group(function () {
    Route::get('/audios', [AudioController::class, 'index'])->name('audios.index');
    Route::get('/audios/filters', [AudioController::class, 'getFilterOptions']);
    Route::get('/audios/{id}', [AudioController::class, 'show'])->name('audios.show');
    Route::get('/banners', [BannerController::class, 'index']);
});

Route::middleware(['auth:sanctum', 'active.user', 'has.username'])->group(function () {
    Route::post('/user/profile', [UserController::class, 'updateProfile']);
    Route::put('/user/profile', [UserController::class, 'updateProfile']);


    Route::get('/users/search', [UserController::class, 'searchUsers']);
    Route::get('/users/{id}/public-profile', [UserController::class, 'publicProfile']);


    Route::prefix('playlists')->group(function () {
        Route::get('/', [PlaylistController::class, 'index']);
        Route::get('/system', [PlaylistController::class, 'systemIndex']);
        Route::post('/', [PlaylistController::class, 'store']);
        Route::get('/{playlist}', [PlaylistController::class, 'show']);
        Route::delete('/{playlist}', [PlaylistController::class, 'destroy']);
        Route::post('/{playlist}/audios', [PlaylistController::class, 'addAudio']);
        Route::delete('/{playlist}/audios', [PlaylistController::class, 'removeAudio']);
        Route::post('/{playlist}/audios/remove', [PlaylistController::class, 'removeAudio']);
        Route::post('/{playlist}/audios/reorder', [PlaylistController::class, 'reorderAudios']);
        Route::put('/{playlist}', [PlaylistController::class, 'update']);
        Route::post('/{playlist}/update', [PlaylistController::class, 'update']);
    });
});
