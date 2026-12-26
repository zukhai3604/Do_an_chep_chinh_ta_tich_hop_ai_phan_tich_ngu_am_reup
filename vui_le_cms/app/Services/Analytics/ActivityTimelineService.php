<?php

namespace App\Services\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;


class ActivityTimelineService
{

    public function getTimeline(int $days = 30): array
    {
        $cacheKey = 'analytics:timeline:' . $days . ':' . now()->toDateString();

        return Cache::remember($cacheKey, 900, function () use ($days) {
            $startDate = now()->subDays($days)->startOfDay();
            $endDate   = now()->endOfDay();

            $rows = DB::table('daily_analytics')
                ->whereNull('audio_id')
                ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
                ->groupBy('date')
                ->selectRaw('
                    date,
                    SUM(plays) as plays,
                    SUM(cloze_attempts) as attempts
                ')
                ->orderBy('date')
                ->get()
                ->keyBy(fn ($r) => Carbon::parse($r->date)->toDateString());

            $activeUsers = LearnerAnalyticsScope::countActivePerDay($startDate, $endDate);

            $listenFallback = $this->listenCountsPerDay($startDate, $endDate);
            $attemptFallback = $this->attemptCountsPerDay($startDate, $endDate);

            $labels   = [];
            $plays    = [];
            $attempts = [];
            $users    = [];

            $current = $startDate->copy();
            while ($current <= $endDate) {
                $dateStr = $current->toDateString();
                $labels[] = $current->format('d/m');

                $row = $rows->get($dateStr);
                $playVal = $row ? (int) $row->plays : 0;
                $attemptVal = $row ? (int) $row->attempts : 0;

                if ($playVal === 0) {
                    $playVal = (int) ($listenFallback[$dateStr] ?? 0);
                }

                if ($attemptVal === 0) {
                    $attemptVal = (int) ($attemptFallback[$dateStr] ?? 0);
                }

                $plays[] = $playVal;
                $attempts[] = $attemptVal;
                $users[] = $activeUsers[$dateStr] ?? 0;

                $current->addDay();
            }

            return compact('labels', 'plays', 'attempts', 'users');
        });
    }


    public function getHourlyPattern(int $days = 30): array
    {
        $cacheKey = 'analytics:hourly_pattern:' . $days . ':' . now()->toDateString();

        return Cache::remember($cacheKey, 900, function () use ($days) {
            $start = now()->subDays($days)->startOfDay();
            $end = now()->endOfDay();

            $plays = array_fill(0, 24, 0);
            $attempts = array_fill(0, 24, 0);

            $analyticsRows = DB::table('daily_analytics')
                ->whereNull('audio_id')
                ->whereNotNull('hour')
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->groupBy('hour')
                ->selectRaw('hour, SUM(plays) as plays, SUM(cloze_attempts) as attempts')
                ->get();

            foreach ($analyticsRows as $row) {
                $hour = (int) $row->hour;
                if ($hour >= 0 && $hour <= 23) {
                    $plays[$hour] = (int) $row->plays;
                    $attempts[$hour] = (int) $row->attempts;
                }
            }

            if (array_sum($plays) === 0) {
                $plays = $this->listenCountsPerHour($start, $end);
            }

            if (array_sum($attempts) === 0) {
                $attempts = $this->attemptCountsPerHour($start, $end);
            }

            $users = $this->learnerCountsPerHour($start, $end);

            $labels = [];
            for ($hour = 0; $hour < 24; $hour++) {
                $labels[] = sprintf('%02d:00', $hour);
            }

            return [
                'labels' => $labels,
                'plays' => array_values($plays),
                'attempts' => array_values($attempts),
                'users' => array_values($users),
                'peak' => [
                    'plays' => $this->peakBucket($plays, 'Nghe'),
                    'attempts' => $this->peakBucket($attempts, 'Làm bài'),
                    'users' => $this->peakBucket($users, 'Học viên'),
                ],
            ];
        });
    }


    public function getHourlyToday(): array
    {
        return Cache::remember('analytics:hourly:' . now()->toDateString(), 300, function () {
            $pattern = $this->getHourlyPattern(1);

            $hourly = [];
            for ($hour = 0; $hour < 24; $hour++) {
                $hourly[$hour] = ($pattern['plays'][$hour] ?? 0) + ($pattern['attempts'][$hour] ?? 0);
            }

            return $hourly;
        });
    }


    private function listenCountsPerHour(Carbon $start, Carbon $end): array
    {
        $counts = array_fill(0, 24, 0);
        $learnerIds = LearnerAnalyticsScope::activeLearnerIdsSubquery();

        $rows = DB::table('user_learning_histories')
            ->whereBetween('last_listened_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->selectRaw('HOUR(last_listened_at) as hour, COUNT(*) as cnt')
            ->groupByRaw('HOUR(last_listened_at)')
            ->get();

        foreach ($rows as $row) {
            $hour = (int) $row->hour;
            if ($hour >= 0 && $hour <= 23) {
                $counts[$hour] = (int) $row->cnt;
            }
        }

        return $counts;
    }


    private function attemptCountsPerHour(Carbon $start, Carbon $end): array
    {
        $counts = array_fill(0, 24, 0);
        $learnerIds = LearnerAnalyticsScope::activeLearnerIdsSubquery();

        $rows = DB::table('cloze_attempts')
            ->whereBetween('created_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->selectRaw('HOUR(created_at) as hour, COUNT(*) as cnt')
            ->groupByRaw('HOUR(created_at)')
            ->get();

        foreach ($rows as $row) {
            $hour = (int) $row->hour;
            if ($hour >= 0 && $hour <= 23) {
                $counts[$hour] = (int) $row->cnt;
            }
        }

        return $counts;
    }


    private function learnerCountsPerHour(Carbon $start, Carbon $end): array
    {
        $byHour = array_fill(0, 24, []);
        $learnerIds = LearnerAnalyticsScope::activeLearnerIdsSubquery();

        $listenRows = DB::table('user_learning_histories')
            ->whereBetween('last_interacted_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->selectRaw('HOUR(last_interacted_at) as hour, user_id')
            ->get();

        foreach ($listenRows as $row) {
            $hour = (int) $row->hour;
            if ($hour >= 0 && $hour <= 23) {
                $byHour[$hour][$row->user_id] = true;
            }
        }

        $attemptRows = DB::table('cloze_attempts')
            ->whereBetween('created_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->selectRaw('HOUR(created_at) as hour, user_id')
            ->get();

        foreach ($attemptRows as $row) {
            $hour = (int) $row->hour;
            if ($hour >= 0 && $hour <= 23) {
                $byHour[$hour][$row->user_id] = true;
            }
        }

        return array_map('count', $byHour);
    }


    private function listenCountsPerDay(Carbon $start, Carbon $end): array
    {
        $learnerIds = LearnerAnalyticsScope::activeLearnerIdsSubquery();

        return DB::table('user_learning_histories')
            ->whereBetween('last_listened_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->selectRaw('DATE(last_listened_at) as d, COUNT(*) as cnt')
            ->groupByRaw('DATE(last_listened_at)')
            ->pluck('cnt', 'd')
            ->map(fn ($v) => (int) $v)
            ->all();
    }


    private function attemptCountsPerDay(Carbon $start, Carbon $end): array
    {
        $learnerIds = LearnerAnalyticsScope::activeLearnerIdsSubquery();

        return DB::table('cloze_attempts')
            ->whereBetween('created_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->selectRaw('DATE(created_at) as d, COUNT(*) as cnt')
            ->groupByRaw('DATE(created_at)')
            ->pluck('cnt', 'd')
            ->map(fn ($v) => (int) $v)
            ->all();
    }


    private function peakBucket(array $buckets, string $label): array
    {
        $hour = 0;
        $value = 0;

        foreach ($buckets as $h => $count) {
            if ($count > $value) {
                $value = $count;
                $hour = $h;
            }
        }

        return [
            'hour' => $hour,
            'label' => sprintf('%s %02d:00', $label, $hour),
            'value' => $value,
        ];
    }
}
