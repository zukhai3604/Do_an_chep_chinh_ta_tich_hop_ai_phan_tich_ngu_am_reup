<?php

namespace App\Console\Commands;

use App\Services\Streak\StreakService;
use Illuminate\Console\Command;

class ExpireInactiveStreaks extends Command
{
    protected $signature = 'streak:expire-inactive';

    protected $description = 'Reset current_streak to 0 for users who missed a full calendar day of activity';

    public function handle(StreakService $streakService): int
    {
        $timezone = config('streak.expire_timezone');
        $this->info("Expiring inactive streaks (timezone: {$timezone})...");

        $expired = $streakService->expireInactiveStreaks($timezone);
        $this->info("Expired {$expired} streak(s).");

        return self::SUCCESS;
    }
}
