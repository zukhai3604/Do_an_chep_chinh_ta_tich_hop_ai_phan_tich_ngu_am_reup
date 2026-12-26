<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Responses\ApiResponse;
use App\Services\Streak\DailyListeningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

class ListeningController extends BaseApiController
{
    public function __construct(
        private readonly DailyListeningService $dailyListening,
    ) {}

    #[OA\Post(
        path: '/api/listening/heartbeat',
        summary: 'Ghi nhận thời gian tích lũy nghe trong ngày',
        tags: ['Listening'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'X-Timezone',
                in: 'header',
                description: 'Múi giờ của client (ví dụ: Asia/Ho_Chi_Minh)',
                required: false,
                schema: new OA\Schema(type: 'string')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['seconds'],
                properties: [
                    new OA\Property(property: 'seconds', type: 'integer', minimum: 1, maximum: 60, example: 30)
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Cập nhật thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Đã cập nhật thời gian nghe.'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'seconds_today', type: 'integer', example: 120),
                                new OA\Property(property: 'target_seconds', type: 'integer', example: 900),
                                new OA\Property(property: 'is_qualified', type: 'boolean', example: false),
                                new OA\Property(property: 'streak_credited', type: 'boolean', example: false)
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 422, description: 'Lỗi xác thực hoặc quá giới hạn yêu cầu (Rate Limit)')
        ]
    )]
    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'seconds' => 'required|integer|min:1|max:60',
        ]);

        $userId = $request->user()->id;
        $rateKey = 'listening-heartbeat:'.$userId;

        if (RateLimiter::tooManyAttempts($rateKey, 30)) {
            throw ValidationException::withMessages([
                'seconds' => 'Quá nhiều yêu cầu ghi nhận thời gian nghe. Vui lòng thử lại sau.',
            ]);
        }

        RateLimiter::hit($rateKey, 60);

        $timezone = $request->header('X-Timezone');
        $justQualified = $this->dailyListening->recordSeconds(
            $userId,
            (int) $validated['seconds'],
            $timezone,
        );

        $progress = $this->dailyListening->progressForToday($userId, $timezone);

        return ApiResponse::success([
            ...$progress,
            'streak_credited' => $justQualified,
        ], $justQualified
            ? 'Đã đủ thời gian nghe hôm nay — streak được ghi nhận.'
            : 'Đã cập nhật thời gian nghe.');
    }

    #[OA\Get(
        path: '/api/listening/today',
        summary: 'Lấy tiến trình nghe trong ngày của người dùng',
        tags: ['Listening'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'X-Timezone',
                in: 'header',
                description: 'Múi giờ của client (ví dụ: Asia/Ho_Chi_Minh)',
                required: false,
                schema: new OA\Schema(type: 'string')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Tiến độ nghe hôm nay.'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'seconds_today', type: 'integer', example: 120),
                                new OA\Property(property: 'target_seconds', type: 'integer', example: 900),
                                new OA\Property(property: 'is_qualified', type: 'boolean', example: false)
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập')
        ]
    )]
    public function today(Request $request): JsonResponse
    {
        $progress = $this->dailyListening->progressForToday(
            $request->user()->id,
            $request->header('X-Timezone'),
        );

        return ApiResponse::success($progress, 'Tiến độ nghe hôm nay.');
    }
}
