<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\DashboardQueryService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;


class AnalyticsExtendedKpiStats extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected ?string $pollingInterval = '120s';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $kpis = app(DashboardQueryService::class)->getGlobalKpis();

        return [
            Stat::make('Học viên mới (7 ngày)', number_format($kpis['new_users_week']))
                ->description('Tài khoản học viên đăng ký mới')
                ->descriptionIcon('heroicon-m-user-plus')
                ->color('success'),

            Stat::make('Giữ chân (7 ngày)', $kpis['retention_7d'] . '%')
                ->description('Học viên quay lại tuần này')
                ->descriptionIcon('heroicon-m-arrow-path')
                ->color($kpis['retention_7d'] >= 30 ? 'success' : 'warning'),

            Stat::make('Giờ cao điểm', $kpis['peak_hour']['hour'] !== null ? sprintf('%02d:00', $kpis['peak_hour']['hour']) : '—')
                ->description($kpis['peak_hour']['activity'] . ' lượt · TB 30 ngày')
                ->descriptionIcon('heroicon-m-bolt')
                ->color('info'),
        ];
    }
}
