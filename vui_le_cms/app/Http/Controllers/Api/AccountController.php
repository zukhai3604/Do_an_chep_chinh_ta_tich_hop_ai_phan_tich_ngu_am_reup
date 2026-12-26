<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Responses\ApiResponse;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class AccountController extends BaseApiController
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    #[OA\Delete(
        path: '/api/auth/me/account',
        summary: 'Xóa tài khoản (GDPR)',
        tags: ['User'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Success'),
            new OA\Response(response: 401, description: 'Unauthorized')
        ]
    )]
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        try {
            $this->authService->verifyDeletionCredentials(
                $user,
                $request->input('current_password'),
                $request->input('google_id_token'),
            );
        } catch (\Exception $e) {
            $code = (int) ($e->getCode() ?: 422);
            if ($code < 400 || $code >= 600) {
                $code = 422;
            }

            return ApiResponse::error($e->getMessage(), null, $code);
        }

        DB::transaction(function () use ($user) {
            $user->prepareForDeletion();
            $user->delete();
        });

        return ApiResponse::success(null, 'Tài khoản của bạn đã được đánh dấu xóa.');
    }
}
