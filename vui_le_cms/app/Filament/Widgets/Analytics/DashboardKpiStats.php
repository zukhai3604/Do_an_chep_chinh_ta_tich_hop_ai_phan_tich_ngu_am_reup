<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Widgets\Concerns\PollsOnCmsInterval;
use App\Services\Analytics\ActivityTimelineService;
use App\Services\Analytics\DashboardQueryService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DashboardKpiStats extends BaseWidget
{
    use PollsOnCmsInterval;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $kpis = app(DashboardQueryService::class)->getGlobalKpis();
        $sparkline = array_values(app(ActivityTimelineService::class)->getHourlyToday());

        return [
            Stat::make('Hoạt động hôm nay', number_format($kpis['active_learners']['value']))
                ->description($kpis['active_learners']['growth_label'])
                ->descriptionIcon($this->growthIcon($kpis['active_learners']['growth']))
                ->color($this->growthColor($kpis['active_learners']['growth'])),

            Stat::make('Lượt phát', number_format($kpis['plays_today']['value']))
                ->description($kpis['plays_today']['growth_label'])
                ->descriptionIcon($this->growthIcon($kpis['plays_today']['growth']))
                ->color($this->growthColor($kpis['plays_today']['growth']))
                ->chart($sparkline),

            Stat::make('Làm bài', number_format($kpis['attempts_today']['value']))
                ->description($kpis['attempts_today']['growth_label'])
                ->descriptionIcon($this->growthIcon($kpis['attempts_today']['growth']))
                ->color($this->growthColor($kpis['attempts_today']['growth'])),

            Stat::make('Hoàn thành', number_format($kpis['completions_today']['value']))
                ->description($kpis['completions_today']['growth_label'])
                ->descriptionIcon($this->growthIcon($kpis['completions_today']['growth']))
                ->color($this->growthColor($kpis['completions_today']['growth'])),

            Stat::make('Chính xác TB', $kpis['avg_accuracy']['value'] . '%')
                ->description($kpis['avg_accuracy']['growth_label'])
                ->descriptionIcon($this->growthIcon($kpis['avg_accuracy']['growth']))
                ->color($kpis['avg_accuracy']['value'] >= 70 ? 'success' : 'warning'),
        ];
    }

    private function growthIcon(float $growth): string
    {
        if ($growth > 0) {
            return 'heroicon-m-arrow-trending-up';
        }

        if ($growth < 0) {
            return 'heroicon-m-arrow-trending-down';
        }

        return 'heroicon-m-minus';
    }

    private function growthColor(float $growth): string
    {
        if ($growth > 0) {
            return 'success';
        }

        if ($growth < 0) {
            return 'danger';
        }

        return 'gray';
    }
}
