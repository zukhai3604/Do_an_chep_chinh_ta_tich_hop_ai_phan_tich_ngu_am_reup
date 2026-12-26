<?php

namespace App\Services\User;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UsernameService
{
    public const MIN_LENGTH = 2;

    public const MAX_LENGTH = 50;


    private const RESERVED = [
        'admin', 'mod', 'support', 'vuile', 'system', 'root', 'help', 'api', 'null', 'undefined',
    ];

    public function normalize(string $raw): string
    {
        return trim($raw);
    }


    public function validate(string $raw, ?string $ignoreUserId = null): string
    {
        $username = $this->normalize($raw);

        if ($username === '') {
            throw ValidationException::withMessages([
                'username' => ['Username không được để trống.'],
            ]);
        }

        if (preg_match('/\s/u', $username)) {
            throw ValidationException::withMessages([
                'username' => ['Username không được chứa khoảng trắng.'],
            ]);
        }

        $length = mb_strlen($username);
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw ValidationException::withMessages([
                'username' => ['Username phải từ ' . self::MIN_LENGTH . '–' . self::MAX_LENGTH . ' ký tự.'],
            ]);
        }

        if (! preg_match('/^[\p{L}\p{N}._-]+$/u', $username)) {
            throw ValidationException::withMessages([
                'username' => ['Username chỉ được dùng chữ, số, dấu chấm, gạch dưới hoặc gạch ngang.'],
            ]);
        }

        if (in_array(mb_strtolower($username), self::RESERVED, true)) {
            throw ValidationException::withMessages([
                'username' => ['Username này đã được hệ thống giữ lại.'],
            ]);
        }

        if (! $this->isAvailable($username, $ignoreUserId)) {
            throw ValidationException::withMessages([
                'username' => ['Username đã được sử dụng.'],
            ]);
        }

        return $username;
    }

    public function isAvailable(string $raw, ?string $ignoreUserId = null): bool
    {
        $username = $this->normalize($raw);
        if ($username === '') {
            return false;
        }

        $query = User::withTrashed()->whereRaw('LOWER(username) = ?', [mb_strtolower($username)]);

        if ($ignoreUserId !== null) {
            $query->where('id', '!=', $ignoreUserId);
        }

        return ! $query->exists();
    }

    public function generateUnique(?string $name, ?string $email = null): string
    {
        $bases = [];

        if ($name !== null && trim($name) !== '') {
            $bases[] = $this->slugify($name);
        }

        if ($email !== null && str_contains($email, '@')) {
            $bases[] = $this->slugify(explode('@', $email, 2)[0]);
        }

        $bases[] = 'user';

        foreach ($bases as $base) {
            if ($base === '') {
                continue;
            }

            $base = mb_substr($base, 0, 40);

            if ($this->isAvailable($base)) {
                return $base;
            }

            for ($i = 2; $i <= 9999; $i++) {
                $candidate = mb_substr($base, 0, max(1, 50 - strlen((string) $i))) . $i;
                if ($this->isAvailable($candidate)) {
                    return $candidate;
                }
            }
        }

        do {
            $fallback = 'user' . random_int(100000, 999999);
        } while (! $this->isAvailable($fallback));

        return $fallback;
    }

    public function assignGenerated(User $user): User
    {
        if (filled($user->username)) {
            return $user;
        }

        $user->forceFill([
            'username' => $this->generateUnique($user->name, $user->email),
        ])->save();

        return $user->fresh();
    }

    private function slugify(string $value): string
    {
        $value = Str::ascii(trim($value));
        $value = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $value) ?? '';
        $value = trim($value, '._-');

        return mb_strtolower($value);
    }
}
