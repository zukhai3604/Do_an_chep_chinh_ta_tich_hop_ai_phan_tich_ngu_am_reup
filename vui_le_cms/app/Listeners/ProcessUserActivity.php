<?php

namespace App\Listeners;

use App\Events\UserActivityCompleted;
use App\Filament\Support\CmsUserDashboardCache;
use App\Services\Streak\StreakService;
use Illuminate\Support\Facades\Log;

class ProcessUserActivity
{
    public function __construct(
        private readonly StreakService $streakService,
    ) {}

    public function handle(UserActivityCompleted $event): void
    {
        Log::info('[Gamification] Processing activity', [
            'user_id'       => $event->userId,
            'activity_type' => $event->activityType,
            'activity_id'   => $event->activityId,
        ]);

        CmsUserDashboardCache::forget($event->userId);

        $streak = $this->streakService->updateStreak($event->userId, $event->timezone);

        Log::info('[Gamification] Streak updated', [
            'user_id'        => $event->userId,
            'current_streak' => $streak->current_streak,
            'longest_streak' => $streak->longest_streak,
        ]);
    }
}
