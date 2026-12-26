<?php

namespace App\Services\Auth;

use App\Mail\OtpMail;
use App\Models\User;
use App\Services\User\UsernameService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AuthService
{
    private const OTP_COOLDOWN_SECONDS = 60;

    public function __construct(
        private readonly UsernameService $usernameService,
    ) {}

    public function sendOtpRegister(array $data): void
    {
        $this->assertOtpCooldown($data['email'], 'register');

        $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $cacheKey = "otp_register_{$data['email']}";

        Cache::put($cacheKey, [
            'otp' => $otp,
            'name' => $data['name'],
            'password' => Crypt::encryptString($data['password']),
            'username' => $data['username'] ?? null,
        ], 300);

        $this->sendOtpEmail($data['email'], $otp, 'register', $cacheKey);
        $this->markOtpCooldown($data['email'], 'register');
    }

    public function verifyRegister(string $email, string $otp): array
    {
        $cachedData = Cache::get("otp_register_$email");

        if (!$cachedData || $cachedData['otp'] !== $otp) {
            throw new \Exception('OTP không hợp lệ hoặc đã hết hạn', 401);
        }

        $isNewUser = false;
        $user = DB::transaction(function () use ($email, $cachedData, &$isNewUser) {
            $existing = User::withTrashed()->where('email', $email)->first();

            if ($existing && $existing->trashed()) {
                $existing->restore();
                $updates = [
                    'name' => $cachedData['name'],
                    'password' => Crypt::decryptString($cachedData['password']),
                    'status' => 'active',
                    'email_verified_at' => now(),
                ];
                if (! empty($cachedData['username']) && ! $existing->hasUsername()) {
                    $updates['username'] = $this->usernameService->validate($cachedData['username'], $existing->id);
                }
                $existing->update($updates);
                $user = $existing->fresh();
            } elseif ($existing) {
                throw new \Exception('Email đã được sử dụng', 422);
            } else {
                $username = null;
                if (! empty($cachedData['username'])) {
                    $username = $this->usernameService->validate($cachedData['username']);
                } else {
                    $username = $this->usernameService->generateUnique($cachedData['name'], $email);
                }

                $user = User::create([
                    'email' => $email,
                    'password' => Crypt::decryptString($cachedData['password']),
                    'name' => $cachedData['name'],
                    'username' => $username,
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
                $isNewUser = true;
            }

            if (! $user->hasUsername()) {
                $this->usernameService->assignGenerated($user);
                $user = $user->fresh();
            }

            if (! $user->streak) {
                $user->streak()->create(['current_streak' => 0, 'longest_streak' => 0]);
            }

            $role = \App\Models\Role::firstOrCreate(['name' => 'user'], ['guard_name' => 'web']);
            $user->roles()->syncWithoutDetaching([$role->id]);

            return $user;
        });

        Cache::forget("otp_register_$email");

        if ($isNewUser) {
            try {
                app(\App\Services\Notification\NotificationService::class)->notifyUser($user->id, [
                    'title'      => 'Chào mừng bạn mới! 🎉',
                    'content'    => 'Chào mừng bạn đến với VuiLe! Hãy bắt đầu hành trình học chép chính tả và cải thiện kỹ năng nghe tiếng Anh của bạn ngay hôm nay nhé.',
                    'type'       => 'info',
                    'target_url' => 'app://home',
                ]);
            } catch (\Throwable $e) {
                Log::warning('[Auth] Failed to send welcome notification', ['error' => $e->getMessage()]);
            }
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'is_new_user' => $isNewUser,
            'requires_username' => ! $user->hasUsername(),
        ];
    }

    public function login(string $email, string $password): array
    {
        $user = User::withTrashed()->where('email', $email)->first();

        if (! $user || $user->trashed() || $user->status === 'deleted' || $user->status !== 'active') {
            throw new \Exception('Email hoặc mật khẩu không đúng', 401);
        }

        if (! $user->password || ! Hash::check($password, (string) $user->password)) {
            throw new \Exception('Email hoặc mật khẩu không đúng', 401);
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'requires_username' => ! $user->hasUsername(),
        ];
    }

    public function loginWithGoogle(string $idToken): array
    {
        $googleUser = $this->verifyGoogleIdToken($idToken);
        $email = $googleUser['email'];
        $name = $googleUser['name'];
        $pictureUrl = $googleUser['picture'];
        $googleSub = $googleUser['sub'];

        $avatarPublicId = null;
        $fallbackPictureUrl = null;

        $isNewUser = false;
        $user = DB::transaction(function () use ($email, $name, $googleSub, &$isNewUser) {
            $existing = User::withTrashed()->where('email', $email)->first();

            if ($existing && $existing->trashed()) {
                $existing->restore();
                $existing->update([
                    'name' => $name,
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
                $user = $existing->fresh();
            } elseif ($existing) {
                $user = $existing;
                if (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                    $user = $user->fresh();
                }
            } else {
                $user = User::create([
                    'email' => $email,
                    'name' => $name,
                    'password' => Hash::make(bin2hex(random_bytes(16))),
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
                $isNewUser = true;
            }

            if (! $user->streak) {
                $user->streak()->create(['current_streak' => 0, 'longest_streak' => 0]);
            }

            if ($user->wasRecentlyCreated || ! $user->roles()->exists()) {
                $role = \App\Models\Role::firstOrCreate(['name' => 'user'], ['guard_name' => 'web']);
                $user->roles()->syncWithoutDetaching([$role->id]);
            }

            if (empty($googleSub)) {
                throw new \Exception('Google token thiếu mã định danh người dùng', 401);
            }

            $user->authProviders()->updateOrCreate(
                ['provider_name' => 'google'],
                ['provider_id' => $googleSub],
            );

            return $user->fresh();
        });

        if ($isNewUser) {
            try {
                app(\App\Services\Notification\NotificationService::class)->notifyUser($user->id, [
                    'title'      => 'Chào mừng bạn mới! 🎉',
                    'content'    => 'Chào mừng bạn đến với VuiLe! Hãy bắt đầu hành trình học chép chính tả và cải thiện kỹ năng nghe tiếng Anh của bạn ngay hôm nay nhé.',
                    'type'       => 'info',
                    'target_url' => 'app://home',
                ]);
            } catch (\Throwable $e) {
                Log::warning('[Auth] Failed to send welcome notification', ['error' => $e->getMessage()]);
            }
        }

        if ($pictureUrl) {
            try {
                $tempPath = sys_get_temp_dir() . '/' . uniqid('google_avatar_') . '.jpg';
                file_put_contents($tempPath, file_get_contents($pictureUrl));

                $mediaService = app(\App\Services\Media\CloudinaryMediaService::class);
                $uploadResult = $mediaService->uploadOAuthAvatar($tempPath, (string) $user->getKey());

                $avatarPublicId = $mediaService->ensureStandardPath(
                    $mediaService->dedupeFolderPrefix($uploadResult['public_id']),
                    \App\Support\Media\CloudinaryFolder::UserOauth,
                    (string) $user->getKey(),
                    'image'
                );

                @unlink($tempPath);
            } catch (\Exception $e) {
                Log::error('Failed to upload Google avatar to Cloudinary: ' . $e->getMessage());
                $fallbackPictureUrl = $pictureUrl;
            }
        }

        if ($avatarPublicId) {
            $user->update(['avatar_public_id' => $avatarPublicId]);
            Cache::forget("user_profile_{$user->id}");
        } elseif ($fallbackPictureUrl) {
            Log::warning('[Auth] Google avatar not stored — Cloudinary upload failed', [
                'user_id' => $user->id,
            ]);
        }

        if (! $user->canAuthenticate()) {
            throw new \Exception('Tài khoản đã bị khóa hoặc không khả dụng', 403);
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'is_new_user' => $isNewUser,
            'requires_username' => ! $user->hasUsername(),
            'provider_id' => $googleSub,
        ];
    }

    public function setUsername(User $user, string $rawUsername): User
    {
        if ($user->hasUsername()) {
            throw new \Exception('Username đã được thiết lập. Hãy cập nhật trong hồ sơ.', 422);
        }

        $username = $this->usernameService->validate($rawUsername, $user->id);

        $user->forceFill(['username' => $username])->save();
        Cache::forget("user_profile_{$user->id}");

        return $user->fresh();
    }

    public function sendOtpForgot(string $email): void
    {
        $user = User::where('email', $email)->first();
        if (!$user) {
            throw new \Exception('Email không tồn tại trong hệ thống', 404);
        }

        if (! $user->canAuthenticate()) {
            throw new \Exception('Tài khoản không khả dụng', 403);
        }

        if (! $user->usesPasswordAuth()) {
            throw new \Exception('Tài khoản đăng nhập Google không hỗ trợ quên mật khẩu email.', 422);
        }

        $this->assertOtpCooldown($email, 'forgot');

        $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $cacheKey = "otp_forgot_$email";

        Cache::put($cacheKey, $otp, 300);

        $this->sendOtpEmail($email, $otp, 'forgot', $cacheKey);
        $this->markOtpCooldown($email, 'forgot');
    }

    private function assertOtpCooldown(string $email, string $type): void
    {
        if (Cache::has($this->otpCooldownKey($email, $type))) {
            throw new \Exception('Vui lòng đợi 60 giây trước khi yêu cầu gửi lại mã OTP mới.', 429);
        }
    }

    private function markOtpCooldown(string $email, string $type): void
    {
        Cache::put($this->otpCooldownKey($email, $type), true, self::OTP_COOLDOWN_SECONDS);
    }

    private function otpCooldownKey(string $email, string $type): string
    {
        return "otp_cooldown_{$type}_" . mb_strtolower(trim($email));
    }

    private function sendOtpEmail(string $email, string $otp, string $type, string $cacheKey): void
    {
        if (config('app.debug')) {
            Log::info("[DEV OTP] {$type} for {$email}: {$otp}");
        }

        try {
            Mail::to($email)->send(new OtpMail($otp, $type));
        } catch (\Throwable $e) {
            if (config('app.debug')) {
                Log::warning('OTP email delivery failed — OTP kept in cache for debug testing', [
                    'email' => $email,
                    'type' => $type,
                    'otp' => $otp,
                    'error' => $e->getMessage(),
                ]);

                return;
            }

            Cache::forget($cacheKey);
            Log::error('OTP email delivery failed', [
                'email' => $email,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Không thể gửi email OTP. Vui lòng kiểm tra cấu hình mail và thử lại.', 500);
        }
    }

    public function verifyOtpForgot(string $email, string $otp): string
    {
        $cachedOtp = Cache::get("otp_forgot_$email");
        if (!$cachedOtp || $cachedOtp !== $otp) {
            throw new \Exception('Mã OTP không hợp lệ hoặc đã hết hạn', 401);
        }

        $resetToken = bin2hex(random_bytes(16));
        Cache::put("reset_token_$email", $resetToken, 600);
        Cache::forget("otp_forgot_$email");

        return $resetToken;
    }

    public function resetPassword(string $email, string $resetToken, string $newPassword): void
    {
        $cachedToken = Cache::get("reset_token_$email");
        if (!$cachedToken || $cachedToken !== $resetToken) {
            throw new \Exception('Yêu cầu đặt lại mật khẩu không hợp lệ hoặc đã hết hạn', 401);
        }

        $user = User::where('email', $email)->first();
        if (!$user) {
            throw new \Exception('Email không tồn tại trong hệ thống', 404);
        }

        if (! $user->canAuthenticate()) {
            throw new \Exception('Tài khoản không khả dụng', 403);
        }

        if (! $user->usesPasswordAuth()) {
            throw new \Exception('Tài khoản đăng nhập Google không thể đặt lại mật khẩu email.', 422);
        }

        $user->update([
            'password' => $newPassword,
        ]);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        Cache::forget("reset_token_$email");
    }

    private function verifyGoogleIdToken(string $idToken): array
    {
        $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $idToken,
        ]);

        if (!$response->ok()) {
            throw new \Exception('Google token không hợp lệ hoặc đã hết hạn', 401);
        }

        $payload = $response->json();
        $email = $payload['email'] ?? null;
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (empty($email) || !$emailVerified) {
            throw new \Exception('Email Google chưa được xác minh', 401);
        }

        $clientId = config('services.google.client_id');
        if ($clientId && ($payload['aud'] ?? null) !== $clientId) {
            throw new \Exception('Google token không thuộc ứng dụng này', 401);
        }

        return [
            'sub' => (string) ($payload['sub'] ?? ''),
            'email' => $email,
            'name' => $payload['name'] ?? 'Google User',
            'picture' => $payload['picture'] ?? null,
        ];
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if ($user->usesGoogleAuth()) {
            throw new \Exception('Tài khoản đăng nhập Google không thể đổi mật khẩu email.', 422);
        }

        if (! Hash::check($currentPassword, (string) $user->password)) {
            throw new \Exception('Mật khẩu hiện tại không đúng', 422);
        }

        $user->update(['password' => Hash::make($newPassword)]);
        Cache::forget("user_profile_{$user->id}");
    }

    public function verifyDeletionCredentials(User $user, ?string $currentPassword, ?string $googleIdToken): void
    {
        if ($user->usesGoogleAuth()) {
            if (empty($googleIdToken)) {
                throw new \Exception('Vui lòng xác nhận bằng tài khoản Google.', 422);
            }

            $payload = $this->verifyGoogleIdToken($googleIdToken);

            if (strcasecmp($payload['email'], (string) $user->email) !== 0) {
                throw new \Exception('Tài khoản Google không khớp với tài khoản đang đăng nhập.', 422);
            }

            return;
        }

        if (empty($currentPassword)) {
            throw new \Exception('Vui lòng nhập mật khẩu để xác nhận xóa tài khoản.', 422);
        }

        if (! Hash::check($currentPassword, (string) $user->password)) {
            throw new \Exception('Mật khẩu không đúng', 422);
        }
    }
}
