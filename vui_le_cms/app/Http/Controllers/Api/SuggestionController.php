<?php

namespace App\Http\Controllers\Api;

use App\Http\Responses\ApiResponse;
use App\Models\Suggestion;
use App\Services\Notification\NotificationService;
use App\Support\Notification\AppNotificationTypes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class SuggestionController
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    #[OA\Post(
        path: '/api/suggestions',
        summary: 'Gửi góp ý/phản hồi của người dùng',
        tags: ['Suggestions'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'content'],
                properties: [
                    new OA\Property(property: 'title', type: 'string', maxLength: 255, example: 'Góp ý giao diện'),
                    new OA\Property(property: 'content', type: 'string', maxLength: 2000, example: 'Giao diện ứng dụng nghe chép chính tả rất đẹp!')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Gửi góp ý thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Cảm ơn bạn đã gửi góp ý. Chúng tôi sẽ xem xét sớm nhất!'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'id', type: 'string', format: 'uuid', example: 'a1b2c3d4-e5f6-7a8b-9c0d-1e2f3a4b5c6d'),
                                new OA\Property(property: 'status', type: 'string', example: 'open')
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 422, description: 'Lỗi xác thực dữ liệu đầu vào')
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'   => 'required|string|max:255',
            'content' => 'required|string|max:2000',
        ]);

        $suggestion = $request->user()->suggestions()->create([
            'title'   => $validated['title'],
            'content' => $validated['content'],
            'status'  => 'open',
        ]);

        $this->notificationService->notifyUser($request->user()->id, [
            'title' => 'Góp ý đã được gửi',
            'content' => sprintf(
                'Cảm ơn bạn đã gửi góp ý "%s". Chúng tôi sẽ xem xét sớm nhất!',
                $validated['title'],
            ),
            'type' => AppNotificationTypes::SUGGESTION_SUBMITTED,
            'metadata' => [
                'suggestion_id' => $suggestion->id,
                'title' => $validated['title'],
            ],
        ]);

        return ApiResponse::success(
            ['id' => $suggestion->id, 'status' => $suggestion->status],
            'Cảm ơn bạn đã gửi góp ý. Chúng tôi sẽ xem xét sớm nhất!',
            201
        );
    }
}
