<?php

namespace App\Services\Analytics;

use App\Models\User;
use Illuminate\Support\Collection;


class UserPresenceService
{
    public function onlineWindowMinutes(): int
    {
        return max(1, (int) config('presence.online_window_minutes', 5));
    }

    public function countOnlineLearners(?int $minutes = null): int
    {
        $minutes ??= $this->onlineWindowMinutes();

        return (int) $this->onlineLearnersQuery($minutes)->count();
    }


    public function listOnlineLearners(?int $minutes = null, ?int $limit = null): Collection
    {
        $minutes ??= $this->onlineWindowMinutes();
        $limit ??= max(1, (int) config('presence.dashboard_list_limit', 30));

        return $this->onlineLearnersQuery($minutes)
            ->orderByDesc('users.last_seen_at')
            ->limit($limit)
            ->get(['users.id', 'users.name', 'users.email', 'users.avatar_public_id', 'users.last_seen_at']);
    }

    private function onlineLearnersQuery(int $minutes)
    {
        $since = now()->subMinutes($minutes);

        return User::query()
            ->whereIn('users.id', LearnerAnalyticsScope::activeLearnerIdsSubquery())
            ->where('users.last_seen_at', '>=', $since);
    }
}
