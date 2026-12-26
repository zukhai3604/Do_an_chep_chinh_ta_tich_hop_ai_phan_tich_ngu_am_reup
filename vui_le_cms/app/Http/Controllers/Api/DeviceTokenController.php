<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Responses\ApiResponse;
use App\Models\UserDeviceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

class DeviceTokenController extends BaseApiController
{
    #[OA\Post(
        path: '/api/device-tokens',
        summary: 'Lưu token thiết bị của người dùng để đẩy thông báo',
        tags: ['Device Tokens'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token'],
                properties: [
                    new OA\Property(property: 'token', type: 'string', maxLength: 512, example: 'fcm_token_12345'),
                    new OA\Property(property: 'platform', type: 'string', enum: ['android', 'ios', 'web'], default: 'android', example: 'android')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lưu token thiết bị thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Đã lưu token thiết bị.')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 422, description: 'Lỗi xác thực dữ liệu đầu vào')
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|string|max:512',
            'platform' => 'nullable|string|in:android,ios,web',
        ]);

        $user = $request->user();
        if ($user->push_notifications_enabled === false) {
            return ApiResponse::success(null, 'Thông báo đẩy đang tắt.');
        }

        $token = trim($validated['token']);
        $platform = $validated['platform'] ?? 'android';

        $record = UserDeviceToken::query()->firstOrNew([
            'user_id' => $user->id,
            'token' => $token,
        ]);

        if (! $record->exists) {
            $record->id = (string) Str::uuid();
        }

        $record->platform = $platform;
        $record->save();

        return ApiResponse::success(null, 'Đã lưu token thiết bị.');
    }

    #[OA\Delete(
        path: '/api/device-tokens',
        summary: 'Xóa token thiết bị khi người dùng đăng xuất',
        tags: ['Device Tokens'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token'],
                properties: [
                    new OA\Property(property: 'token', type: 'string', maxLength: 512, example: 'fcm_token_12345')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Xóa token thiết bị thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Đã xóa token thiết bị.')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 422, description: 'Lỗi xác thực dữ liệu đầu vào')
        ]
    )]
    public function destroy(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|string|max:512',
        ]);

        UserDeviceToken::query()
            ->where('user_id', $request->user()->id)
            ->where('token', trim($validated['token']))
            ->delete();

        return ApiResponse::success(null, 'Đã xóa token thiết bị.');
    }
}
