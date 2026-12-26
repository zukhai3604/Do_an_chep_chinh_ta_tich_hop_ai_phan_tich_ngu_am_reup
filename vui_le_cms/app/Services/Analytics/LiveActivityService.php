<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\Cache;


class LiveActivityService
{

    public function getFeed(int $limit = 20): array
    {
        $feed = Cache::get('analytics:live_feed', []);
        return array_slice($feed, 0, $limit);
    }


    public function getRecentlyActiveCount(int $minutesWindow = 5): int
    {
        return Cache::get('analytics:active_learners_5m', 0);
    }
}
