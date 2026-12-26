<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\Notification\NotificationService;
use App\Http\Resources\Notification\NotificationResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class NotificationController extends BaseApiController
{
    public function __construct(private readonly NotificationService $service)
    {
    }

    #[OA\Get(
        path: '/api/notifications',
        summary: 'Danh sách thông báo của người dùng',
        tags: ['Notifications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'is_read',
                in: 'query',
                description: 'Lọc theo trạng thái đã đọc (true/false hoặc 1/0)',
                required: false,
                schema: new OA\Schema(type: 'boolean')
            ),
            new OA\Parameter(
                name: 'per_page',
                in: 'query',
                description: 'Số lượng thông báo trên một trang',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lấy danh sách thông báo thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Danh sách thông báo.'),
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                properties: [
                                    new OA\Property(property: 'id', type: 'string', format: 'uuid', example: '550e8400-e29b-41d4-a716-446655440000'),
                                    new OA\Property(property: 'title', type: 'string', example: 'Góp ý đã được gửi'),
                                    new OA\Property(property: 'content', type: 'string', example: 'Cảm ơn bạn đã gửi góp ý.'),
                                    new OA\Property(property: 'type', type: 'string', example: 'suggestion_submitted'),
                                    new OA\Property(property: 'read_at', type: 'string', format: 'date-time', nullable: true, example: null),
                                    new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2026-06-29T12:00:00Z')
                                ]
                            )
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập')
        ]
    )]
    public function index(Request $request)
    {
        $notifications = $this->service->getUserNotifications(
            $request->user(),
            $request->only('is_read'),
            (int) $request->get('per_page', 15)
        );

        return ApiResponse::success(
            NotificationResource::collection($notifications),
            'Danh sách thông báo.'
        );
    }

    #[OA\Put(
        path: '/api/notifications/{id}/read',
        summary: 'Đánh dấu đã đọc một thông báo',
        tags: ['Notifications'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID của thông báo',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Đã đánh dấu đã đọc.')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 404, description: 'Thông báo không tồn tại')
        ]
    )]
    public function markRead(Request $request, string $id)
    {
        $this->service->markAsRead($request->user(), $id);

        return ApiResponse::success(null, 'Đã đánh dấu đã đọc.');
    }

    #[OA\Put(
        path: '/api/notifications/read-all',
        summary: 'Đánh dấu đã đọc tất cả thông báo',
        tags: ['Notifications'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Đã đánh dấu tất cả là đã đọc.')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập')
        ]
    )]
    public function markAllRead(Request $request)
    {
        $this->service->markAllAsRead($request->user());

        return ApiResponse::success(null, 'Đã đánh dấu tất cả là đã đọc.');
    }

    #[OA\Get(
        path: '/api/notifications/unread-count',
        summary: 'Lấy số lượng thông báo chưa đọc',
        tags: ['Notifications'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Số thông báo chưa đọc.'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'count', type: 'integer', example: 5)
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập')
        ]
    )]
    public function unreadCount(Request $request)
    {
        return ApiResponse::success([
            'count' => $this->service->unreadCount($request->user()),
        ], 'Số thông báo chưa đọc.');
    }

    #[OA\Get(
        path: '/api/notifications/settings',
        summary: 'Lấy cài đặt thông báo đẩy của người dùng',
        tags: ['Notifications'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Cài đặt thông báo đẩy.'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'push_notifications_enabled', type: 'boolean', example: true)
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập')
        ]
    )]
    public function pushSettings(Request $request)
    {
        return ApiResponse::success(
            $this->service->getPushSettings($request->user()),
            'Cài đặt thông báo đẩy.'
        );
    }

    #[OA\Put(
        path: '/api/notifications/settings',
        summary: 'Cập nhật cài đặt thông báo đẩy của người dùng',
        tags: ['Notifications'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['push_enabled'],
                properties: [
                    new OA\Property(property: 'push_enabled', type: 'boolean', example: true)
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Đã bật thông báo đẩy.'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'push_notifications_enabled', type: 'boolean', example: true)
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 422, description: 'Lỗi xác thực dữ liệu đầu vào')
        ]
    )]
    public function updatePushSettings(Request $request)
    {
        $validated = $request->validate([
            'push_enabled' => 'required|boolean',
        ]);

        $user = $this->service->updatePushSettings(
            $request->user(),
            (bool) $validated['push_enabled']
        );

        return ApiResponse::success(
            $this->service->getPushSettings($user),
            $validated['push_enabled']
                ? 'Đã bật thông báo đẩy.'
                : 'Đã tắt thông báo đẩy — bạn sẽ không bị làm phiền.'
        );
    }
}
