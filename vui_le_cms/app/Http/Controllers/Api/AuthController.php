<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\Auth\AuthService;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class AuthController extends BaseApiController
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    #[OA\Post(
        path: '/api/auth/register/send-otp',
        summary: 'Gửi mã OTP đăng ký',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'name', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'password', type: 'string'),
                    new OA\Property(property: 'password_confirmation', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Đã gửi mã OTP'),
            new OA\Response(response: 422, description: 'Lỗi validate')
        ]
    )]
    public function sendOtpRegister(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', function ($attribute, $value, $fail) {
                if (\App\Models\User::where('email', $value)->exists()) {
                    $fail('Email đã được sử dụng.');
                }
            }],
            'name' => 'nullable|string|max:255',
            'full_name' => 'nullable|string|max:255',
            'username' => 'nullable|string|max:50',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'email.required' => 'Địa chỉ email không được để trống.',
            'email.email' => 'Địa chỉ email không đúng định dạng.',
            'password.required' => 'Mật khẩu không được để trống.',
            'password.min' => 'Mật khẩu phải có ít nhất :min ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        $validated['name'] = $validated['name'] ?? $validated['full_name'] ?? 'User';

        if (! empty($validated['username'])) {
            app(\App\Services\User\UsernameService::class)->validate($validated['username']);
        }

        try {
            $this->authService->sendOtpRegister($validated);
            return ApiResponse::success(null, 'Mã OTP đã được gửi đến email của bạn.');
        } catch (\Exception $e) {
            $code = (int) ($e->getCode() ?: 500);
            if ($code < 400 || $code >= 600) {
                $code = 500;
            }
            return ApiResponse::error($e->getMessage(), null, $code);
        }
    }

    #[OA\Post(
        path: '/api/auth/register/verify-otp',
        summary: 'Xác thực OTP và đăng ký',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'otp'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'otp', type: 'string', minLength: 6, maxLength: 6),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Đăng ký thành công'),
            new OA\Response(response: 401, description: 'OTP sai')
        ]
    )]
    public function verifyOtpRegister(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6',
        ], [
            'email.required' => 'Địa chỉ email không được để trống.',
            'email.email' => 'Địa chỉ email không đúng định dạng.',
            'otp.required' => 'Mã OTP không được để trống.',
            'otp.size' => 'Mã OTP phải có đúng :size chữ số.',
        ]);

        try {
            $result = $this->authService->verifyRegister($validated['email'], $validated['otp']);

            return ApiResponse::success(
                $this->authResponsePayload($result),
                'Đăng ký tài khoản thành công.',
                201
            );
        } catch (\Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 401);
        }
    }

    #[OA\Post(
        path: '/api/auth/login',
        summary: 'Đăng nhập',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Đăng nhập thành công'),
            new OA\Response(response: 401, description: 'Sai thông tin')
        ]
    )]
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:8',
        ], [
            'email.required' => 'Địa chỉ email không được để trống.',
            'email.email' => 'Địa chỉ email không đúng định dạng.',
            'password.required' => 'Mật khẩu không được để trống.',
            'password.min' => 'Mật khẩu phải có ít nhất :min ký tự.',
        ]);

        try {
            $result = $this->authService->login($validated['email'], $validated['password']);

            return ApiResponse::success(
                $this->authResponsePayload($result),
                'Đăng nhập thành công.'
            );
        } catch (\Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 401);
        }
    }

    #[OA\Post(
        path: '/api/auth/google-login',
        summary: 'Đăng nhập bằng Google',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['id_token'],
                properties: [
                    new OA\Property(property: 'id_token', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Đăng nhập thành công'),
            new OA\Response(response: 401, description: 'Token không hợp lệ'),
        ]
    )]
    public function googleLogin(Request $request)
    {
        $validated = $request->validate(['id_token' => 'required|string']);

        try {
            $result = $this->authService->loginWithGoogle($validated['id_token']);

            return ApiResponse::success(
                $this->authResponsePayload($result),
                'Đăng nhập bằng Google thành công.'
            );
        } catch (\Exception $e) {
            $code = (int) ($e->getCode() ?: 401);
            if ($code < 400 || $code >= 600) {
                $code = 401;
            }

            return ApiResponse::error($e->getMessage(), null, $code);
        }
    }

    public function checkUsername(Request $request)
    {
        $validated = $request->validate([
            'username' => 'required|string|max:50',
        ]);

        $service = app(\App\Services\User\UsernameService::class);
        $username = $service->normalize($validated['username']);
        $available = $username !== '' && $service->isAvailable($username);

        return ApiResponse::success(['available' => $available]);
    }

    public function setUsername(Request $request)
    {
        $validated = $request->validate([
            'username' => 'required|string|max:50',
        ]);

        try {
            $user = $this->authService->setUsername($request->user(), $validated['username']);

            return ApiResponse::success([
                'user' => new UserResource($user->load('roles')),
                'requires_username' => false,
            ], 'Thiết lập username thành công.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $code = (int) ($e->getCode() ?: 422);
            if ($code < 400 || $code >= 600) {
                $code = 422;
            }

            return ApiResponse::error($e->getMessage(), null, $code);
        }
    }


    private function authResponsePayload(array $result): array
    {
        $user = $result['user'];
        $payload = [
            'user' => new UserResource($user),
            'requires_username' => (bool) ($result['requires_username'] ?? ! $user->hasUsername()),
        ];

        if (isset($result['token'])) {
            $payload['token'] = $result['token'];
        }

        if (isset($result['is_new_user'])) {
            $payload['is_new_user'] = (bool) $result['is_new_user'];
        }

        if (! empty($result['provider_id']) && $payload['requires_username']) {
            $payload['provider_id'] = $result['provider_id'];
        }

        return $payload;
    }

    #[OA\Get(
        path: '/api/auth/user',
        summary: 'Thông tin user hiện tại',
        tags: ['Auth'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Thành công')
        ]
    )]
    public function user(Request $request)
    {
        return ApiResponse::success(new UserResource($request->user()->load('roles')));
    }

    #[OA\Post(
        path: '/api/auth/logout',
        summary: 'Đăng xuất',
        tags: ['Auth'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Thành công')
        ]
    )]
    public function logout(Request $request)
    {
        $request->user()->tokens()->delete();
        return ApiResponse::success(null, 'Đã đăng xuất thành công.');
    }

    #[OA\Post(
        path: '/api/auth/forgot/send-otp',
        summary: 'Gửi mã OTP quên mật khẩu',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email')
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Đã gửi mã OTP'),
            new OA\Response(response: 422, description: 'Lỗi validate'),
            new OA\Response(response: 404, description: 'Email không tồn tại')
        ]
    )]
    public function sendOtpForgot(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email'
        ]);

        try {
            $this->authService->sendOtpForgot($validated['email']);
            return ApiResponse::success(null, 'Mã OTP quên mật khẩu đã được gửi đến email của bạn.');
        } catch (\Exception $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getCode() ?: 400);
        }
    }

    #[OA\Post(
        path: '/api/auth/forgot/verify-otp',
        summary: 'Xác thực OTP quên mật khẩu',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'otp'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'otp', type: 'string', minLength: 6, maxLength: 6)
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Xác thực thành công'),
            new OA\Response(response: 401, description: 'OTP sai')
        ]
    )]
    public function verifyOtpForgot(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6'
        ]);

        try {
            $resetToken = $this->authService->verifyOtpForgot($validated['email'], $validated['otp']);
            return ApiResponse::success([
                'reset_token' => $resetToken
            ], 'Xác thực mã OTP thành công.');
        } catch (\Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 401);
        }
    }

    #[OA\Post(
        path: '/api/auth/forgot/reset',
        summary: 'Đặt lại mật khẩu mới',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'reset_token', 'new_password', 'new_password_confirmation'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'reset_token', type: 'string'),
                    new OA\Property(property: 'new_password', type: 'string'),
                    new OA\Property(property: 'new_password_confirmation', type: 'string')
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Đặt lại mật khẩu thành công'),
            new OA\Response(response: 401, description: 'Reset token không hợp lệ')
        ]
    )]
    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'reset_token' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ], [
            'email.required' => 'Địa chỉ email không được để trống.',
            'email.email' => 'Địa chỉ email không đúng định dạng.',
            'reset_token.required' => 'Mã khôi phục không hợp lệ.',
            'new_password.required' => 'Mật khẩu mới không được để trống.',
            'new_password.min' => 'Mật khẩu mới phải có ít nhất :min ký tự.',
            'new_password.confirmed' => 'Xác nhận mật khẩu mới không khớp.',
        ]);

        try {
            $this->authService->resetPassword($validated['email'], $validated['reset_token'], $validated['new_password']);
            return ApiResponse::success(null, 'Đặt lại mật khẩu thành công. Bạn có thể đăng nhập bằng mật khẩu mới.');
        } catch (\Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 401);
        }
    }

    #[OA\Put(
        path: '/api/auth/me/password',
        summary: 'Đổi mật khẩu khi đã đăng nhập',
        tags: ['Auth'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Đổi mật khẩu thành công'),
            new OA\Response(response: 422, description: 'Lỗi validate hoặc tài khoản Google'),
        ]
    )]
    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'current_password.required' => 'Mật khẩu hiện tại không được để trống.',
            'password.required' => 'Mật khẩu mới không được để trống.',
            'password.min' => 'Mật khẩu mới phải có ít nhất :min ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu mới không khớp.',
        ]);

        try {
            $this->authService->changePassword(
                $request->user(),
                $validated['current_password'],
                $validated['password'],
            );

            return ApiResponse::success(null, 'Đổi mật khẩu thành công.');
        } catch (\Exception $e) {
            $code = (int) ($e->getCode() ?: 400);
            if ($code < 400 || $code >= 600) {
                $code = 400;
            }

            return ApiResponse::error($e->getMessage(), null, $code);
        }
    }
}
