<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\User\StreakResource;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Responses\ApiResponse;
use App\Services\Streak\StreakService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class StreakController extends BaseApiController
{
    public function __construct(
        private readonly StreakService $service
    ) {}

    #[OA\Get(
        path: "/api/auth/me/streak",
        summary: "Lấy thông tin chuỗi ngày học (Streak)",
        tags: ["Identity"],
        security: [["bearerAuth" => []]],
        responses: [
            new OA\Response(response: 200, description: "Success"),
        ]
    )]
    public function show(Request $request): JsonResponse
    {
        $streak = $this->service->getStreak(
            $request->user()->id,
            $request->header('X-Timezone')
        );

        return ApiResponse::success(new StreakResource($streak), 'Thông tin streak của bạn.');
    }
}
