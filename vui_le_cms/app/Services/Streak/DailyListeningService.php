<?php

namespace App\Services\Streak;

use App\Events\UserActivityCompleted;
use App\Models\UserDailyListening;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DailyListeningService
{

    public function recordSeconds(string $userId, int $seconds, ?string $timezone = null): bool
    {
        if ($seconds <= 0) {
            return false;
        }

        $tz = $this->resolveTimezone($timezone);
        $activityDate = Carbon::now($tz)->toDateString();
        $threshold = $this->requiredSeconds();

        $this->assertReasonableListenRate($userId, $seconds);

        return DB::transaction(function () use ($userId, $seconds, $activityDate, $threshold, $timezone) {
            $record = UserDailyListening::query()
                ->where('user_id', $userId)
                ->whereDate('activity_date', $activityDate)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                $record = UserDailyListening::create([
                    'user_id'          => $userId,
                    'activity_date'    => $activityDate,
                    'listened_seconds' => 0,
                ]);
            }

            if ($record->qualified_at !== null) {
                $record->listened_seconds += $seconds;
                $record->save();

                return false;
            }

            $record->listened_seconds += $seconds;

            if ($record->listened_seconds >= $threshold) {
                $record->qualified_at = now();
                $record->save();

                UserActivityCompleted::dispatch(
                    $userId,
                    UserActivityCompleted::TYPE_AUDIO,
                    'daily-listening:'.$activityDate,
                    $timezone,
                );

                return true;
            }

            $record->save();

            return false;
        });
    }

    public function requiredSeconds(): int
    {
        return max(60, (int) config('streak.min_listening_minutes', 15) * 60);
    }

    public function progressForToday(string $userId, ?string $timezone = null): array
    {
        $tz = $this->resolveTimezone($timezone);
        $activityDate = Carbon::now($tz)->toDateString();
        $threshold = $this->requiredSeconds();

        $record = UserDailyListening::query()
            ->where('user_id', $userId)
            ->whereDate('activity_date', $activityDate)
            ->first();

        $seconds = (int) ($record?->listened_seconds ?? 0);
        $qualified = $record?->qualified_at !== null;

        return [
            'listened_seconds'  => $seconds,
            'required_seconds'    => $threshold,
            'qualified_today'   => $qualified,
            'remaining_seconds' => $qualified ? 0 : max(0, $threshold - $seconds),
        ];
    }

    private function assertReasonableListenRate(string $userId, int $seconds): void
    {
        $minuteKey = 'listening_minute:'.$userId.':'.Carbon::now()->format('Y-m-d-H-i');
        $accumulated = (int) Cache::get($minuteKey, 0);

        if ($accumulated + $seconds > 90) {
            throw ValidationException::withMessages([
                'seconds' => 'Thời gian nghe trong phút này vượt mức cho phép.',
            ]);
        }

        Cache::put($minuteKey, $accumulated + $seconds, 120);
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
