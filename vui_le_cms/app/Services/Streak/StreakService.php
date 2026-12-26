<?php

namespace App\Services\Streak;

use App\Models\UserStreak;
use App\Services\Notification\NotificationService;
use App\Support\Notification\AppNotificationTypes;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StreakService
{

    public function updateStreak(string $userId, ?string $timezone = null): UserStreak
    {
        return DB::transaction(function () use ($userId, $timezone) {
            $streak = UserStreak::where('user_id', $userId)->lockForUpdate()->first();

            if (! $streak) {
                return UserStreak::create([
                    'user_id'          => $userId,
                    'current_streak'   => 1,
                    'longest_streak'   => 1,
                    'last_activity_at' => Carbon::now($this->resolveTimezone($timezone)),
                ]);
            }

            $tz    = $this->resolveTimezone($timezone);
            $now   = Carbon::now($tz);
            $today = $now->copy()->startOfDay();

            if ($this->shouldExpireStreak($streak, $tz, $today)) {
                $this->expireStreak($streak, $userId, false);
            }

            $lastActivity = $streak->last_activity_at;

            if (! $lastActivity) {
                $streak->current_streak = 1;
            } else {
                $lastDay    = Carbon::parse($lastActivity)->setTimezone($tz)->startOfDay();
                $diffInDays = (int) $lastDay->diffInDays($today);

                if ($diffInDays === 0) {
                    if ($streak->current_streak <= 0) {
                        $streak->current_streak = 1;
                    }
                } elseif ($diffInDays === 1) {
                    $streak->current_streak = max(1, (int) $streak->current_streak + 1);
                } else {
                    $streak->current_streak = 1;
                }
            }

            $streak->longest_streak   = max((int) $streak->longest_streak, (int) $streak->current_streak);
            $streak->last_activity_at = $now;
            $streak->save();

            return $streak;
        });
    }


    public function getStreak(string $userId, ?string $timezone = null): UserStreak
    {
        UserStreak::firstOrCreate(
            ['user_id' => $userId],
            [
                'current_streak'   => 0,
                'longest_streak'   => 0,
                'last_activity_at' => null,
            ]
        );

        return $this->refreshStreakState($userId, $timezone);
    }


    public function refreshStreakState(string $userId, ?string $timezone = null): UserStreak
    {
        return DB::transaction(function () use ($userId, $timezone) {
            $streak = UserStreak::where('user_id', $userId)->lockForUpdate()->first();

            if (! $streak) {
                return UserStreak::firstOrCreate(
                    ['user_id' => $userId],
                    [
                        'current_streak'   => 0,
                        'longest_streak'   => 0,
                        'last_activity_at' => null,
                    ]
                );
            }

            $tz    = $this->resolveTimezone($timezone);
            $today = Carbon::now($tz)->startOfDay();

            if ($this->shouldExpireStreak($streak, $tz, $today)) {
                $this->expireStreak($streak, $userId, false);
            }

            return $streak;
        });
    }


    public function expireInactiveStreaks(?string $timezone = null): int
    {
        $tz    = $this->resolveTimezone($timezone ?? config('streak.expire_timezone'));
        $today = Carbon::now($tz)->startOfDay();
        $expired = 0;

        UserStreak::query()
            ->where('current_streak', '>', 0)
            ->whereNotNull('last_activity_at')
            ->orderBy('user_id')
            ->chunkById(200, function ($streaks) use ($tz, $today, &$expired) {
                foreach ($streaks as $streak) {
                    if (! $this->shouldExpireStreak($streak, $tz, $today)) {
                        continue;
                    }

                    $this->expireStreak($streak, $streak->user_id, true);
                    $expired++;
                }
            });

        return $expired;
    }


    public function resetCurrentStreak(string $userId): UserStreak
    {
        $streak = UserStreak::firstOrCreate(
            ['user_id' => $userId],
            [
                'current_streak'   => 0,
                'longest_streak'   => 0,
                'last_activity_at' => null,
            ]
        );

        $streak->update(['current_streak' => 0]);

        return $streak->fresh();
    }

    private function expireStreak(UserStreak $streak, string $userId, bool $notify = true): void
    {
        $previous = (int) $streak->current_streak;

        if ($notify && $previous > 0) {
            $this->notifyStreakLost($userId, $previous);
        }

        $streak->current_streak = 0;
        $streak->save();
    }

    private function notifyStreakLost(string $userId, int $lostStreak): void
    {
        try {
            app(NotificationService::class)->notifyUser($userId, [
                'title'      => 'Chuỗi ngày học đã mất',
                'content'    => sprintf(
                    'Bạn đã mất chuỗi %d ngày vì không hoàn thành bài hoặc nghe đủ %d phút trong ngày. Hãy bắt đầu lại hôm nay nhé!',
                    $lostStreak,
                    (int) config('streak.min_listening_minutes', 15),
                ),
                'type'       => AppNotificationTypes::STREAK_LOST,
                'target_url' => 'app://profile',
                'metadata'   => [
                    'lost_streak' => $lostStreak,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Streak] Failed to send streak lost notification', [
                'user_id' => $userId,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    private function shouldExpireStreak(UserStreak $streak, string $tz, Carbon $today): bool
    {
        if ((int) $streak->current_streak <= 0 || $streak->last_activity_at === null) {
            return false;
        }

        $lastDay = Carbon::parse($streak->last_activity_at)->setTimezone($tz)->startOfDay();

        return (int) $lastDay->diffInDays($today) >= 2;
    }

    private function resolveTimezone(?string $timezone): string
    {
        if (! filled($timezone)) {
            return (string) config('app.timezone');
        }

        if (preg_match('/^[+-]\d{2}:\d{2}$/', $timezone)) {
            return $timezone;
        }

        try {
            Carbon::now($timezone);

            return $timezone;
        } catch (\Throwable) {
            return (string) config('app.timezone');
        }
    }
}
