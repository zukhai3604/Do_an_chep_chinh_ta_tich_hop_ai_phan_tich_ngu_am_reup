<?php

namespace App\Services\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;


class DashboardQueryService
{
    private const CACHE_TTL = 300;


    public function getGlobalKpis(string $date = null): array
    {
        $date = $date ?: now()->toDateString();

        return Cache::remember("analytics:kpi:global:$date", self::CACHE_TTL, function () use ($date) {
            $yesterday = Carbon::parse($date)->subDay()->toDateString();


            $today = $this->getGlobalDayTotals($date);
            $prev  = $this->getGlobalDayTotals($yesterday);


            $activeToday = LearnerAnalyticsScope::countActiveOnDate($date);
            $activeYesterday = LearnerAnalyticsScope::countActiveOnDate($yesterday);


            $newUsersWeek = LearnerAnalyticsScope::countNewLearnersSince(
                Carbon::parse($date)->subDays(7)->startOfDay()
            );


            $retention = $this->calculateRetention7d($date);


            $peakHour = $this->getPeakHour($date);


            $avgAccuracy = $today['attempt_count'] > 0
                ? round($today['total_accuracy_score'] / $today['attempt_count'], 1)
                : 0;

            $avgAccuracyYesterday = $prev['attempt_count'] > 0
                ? round($prev['total_accuracy_score'] / $prev['attempt_count'], 1)
                : 0;

            return [
                'plays_today' => [
                    'value'  => $today['plays'],
                    'growth' => $this->growthPct($today['plays'], $prev['plays']),
                    'growth_label' => $this->growthLabel($today['plays'], $prev['plays']),
                ],
                'completions_today' => [
                    'value'  => $today['cloze_completions'],
                    'growth' => $this->growthPct($today['cloze_completions'], $prev['cloze_completions']),
                    'growth_label' => $this->growthLabel($today['cloze_completions'], $prev['cloze_completions']),
                ],
                'attempts_today' => [
                    'value'  => $today['cloze_attempts'],
                    'growth' => $this->growthPct($today['cloze_attempts'], $prev['cloze_attempts']),
                    'growth_label' => $this->growthLabel($today['cloze_attempts'], $prev['cloze_attempts']),
                ],
                'active_learners' => [
                    'value'  => $activeToday,
                    'growth' => $this->growthPct($activeToday, $activeYesterday),
                    'growth_label' => $this->growthLabel($activeToday, $activeYesterday),
                ],
                'avg_accuracy' => [
                    'value'  => $avgAccuracy,
                    'growth' => $this->growthPct($avgAccuracy, $avgAccuracyYesterday),
                    'growth_label' => $this->growthLabel($avgAccuracy, $avgAccuracyYesterday, suffix: '%'),
                ],
                'peak_hour' => $peakHour,
                'new_users_week' => $newUsersWeek,
                'retention_7d' => $retention,
            ];
        });
    }


    private function getGlobalDayTotals(string $date): array
    {
        $row = DB::table('daily_analytics')
            ->whereNull('audio_id')
            ->where('date', $date)
            ->selectRaw('
                COALESCE(SUM(plays), 0) as plays,
                COALESCE(SUM(cloze_attempts), 0) as cloze_attempts,
                COALESCE(SUM(cloze_completions), 0) as cloze_completions,
                COALESCE(SUM(attempt_count), 0) as attempt_count,
                COALESCE(SUM(total_accuracy_score), 0) as total_accuracy_score
            ')
            ->first();

        return (array) $row;
    }


    private function calculateRetention7d(string $date): float
    {
        $end = Carbon::parse($date)->endOfDay();
        $midpoint = $end->copy()->subDays(7)->startOfDay();
        $start = $end->copy()->subDays(14)->startOfDay();

        $prevWeekUsers = LearnerAnalyticsScope::distinctActiveLearnerIdsBetween($start, $midpoint);

        if ($prevWeekUsers->isEmpty()) {
            return 0;
        }

        $currentWeekUsers = LearnerAnalyticsScope::distinctActiveLearnerIdsBetween($midpoint, $end);

        $retained = $prevWeekUsers->intersect($currentWeekUsers)->count();

        return round(($retained / $prevWeekUsers->count()) * 100, 1);
    }


    private function getPeakHour(string $date): array
    {
        $pattern = app(ActivityTimelineService::class)->getHourlyPattern(30);
        $hour = 0;
        $activity = 0;

        for ($h = 0; $h < 24; $h++) {
            $total = ($pattern['plays'][$h] ?? 0) + ($pattern['attempts'][$h] ?? 0);
            if ($total > $activity) {
                $activity = $total;
                $hour = $h;
            }
        }

        if ($activity === 0) {
            $peak = DB::table('daily_analytics')
                ->whereNull('audio_id')
                ->where('date', $date)
                ->whereNotNull('hour')
                ->selectRaw('hour, (plays + cloze_attempts) as total_activity')
                ->orderByDesc('total_activity')
                ->first();

            return [
                'hour'     => $peak->hour ?? null,
                'activity' => $peak->total_activity ?? 0,
            ];
        }

        return [
            'hour'     => $hour,
            'activity' => $activity,
        ];
    }


    private function growthPct($current, $previous): float
    {
        $current = (float) $current;
        $previous = (float) $previous;

        if ($current === 0.0 && $previous === 0.0) {
            return 0;
        }

        if ($previous === 0.0) {
            return 100;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }


    private function growthLabel($current, $previous, string $suffix = ''): string
    {
        $current = (float) $current;
        $previous = (float) $previous;

        if ($current === 0.0 && $previous === 0.0) {
            return 'Chưa có dữ liệu';
        }

        if ($current === 0.0 && $previous > 0) {
            return 'Không có hôm nay (hôm qua: ' . number_format($previous) . $suffix . ')';
        }

        if ($previous === 0.0 && $current > 0) {
            return 'Mới phát sinh hôm nay';
        }

        $pct = round((($current - $previous) / $previous) * 100, 1);

        if ($pct > 0) {
            return '+' . $pct . '% so với hôm qua';
        }

        if ($pct < 0) {
            return $pct . '% so với hôm qua';
        }

        return 'Không đổi so với hôm qua';
    }
}
