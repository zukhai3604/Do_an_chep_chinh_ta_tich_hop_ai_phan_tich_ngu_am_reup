<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\ActivityTimelineService;
use App\Services\Analytics\DashboardQueryService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class GlobalKpiStats extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '60s';
    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $kpis = app(DashboardQueryService::class)->getGlobalKpis();
        $hourly = app(ActivityTimelineService::class)->getHourlyToday();


        $sparkline = array_values($hourly);

        return [
            Stat::make('🎵 Lượt Nghe Hôm Nay', number_format($kpis['plays_today']['value']))
                ->description($kpis['plays_today']['growth_label'])
                ->descriptionIcon($this->growthIcon($kpis['plays_today']['growth']))
                ->color($this->growthColor($kpis['plays_today']['growth']))
                ->chart($sparkline),

            Stat::make('📝 Lượt Làm Bài Hôm Nay', number_format($kpis['attempts_today']['value']))
                ->description($kpis['attempts_today']['growth_label'])
                ->descriptionIcon($this->growthIcon($kpis['attempts_today']['growth']))
                ->color($this->growthColor($kpis['attempts_today']['growth'])),

            Stat::make('👥 Học Viên Hoạt Động', number_format($kpis['active_learners']['value']))
                ->description($kpis['active_learners']['growth_label'] . ' · Người dùng hoạt động, không gồm admin')
                ->descriptionIcon($this->growthIcon($kpis['active_learners']['growth']))
                ->color($this->growthColor($kpis['active_learners']['growth'])),

            Stat::make('🎯 Chính Xác Trung Bình', $kpis['avg_accuracy']['value'] . '%')
                ->description($kpis['avg_accuracy']['growth_label'])
                ->descriptionIcon($this->growthIcon($kpis['avg_accuracy']['growth']))
                ->color($kpis['avg_accuracy']['value'] >= 70 ? 'success' : 'warning'),

            Stat::make('⏱️ Giờ Cao Điểm', $kpis['peak_hour']['hour'] !== null ? sprintf('%02d:00', $kpis['peak_hour']['hour']) : '—')
                ->description($kpis['peak_hour']['activity'] . ' lượt (trung bình 30 ngày qua)')
                ->descriptionIcon('heroicon-m-bolt')
                ->color('info'),

            Stat::make('🆕 Học Viên Mới (7 ngày)', number_format($kpis['new_users_week']))
                ->description('Tài khoản học viên active đăng ký mới')
                ->descriptionIcon('heroicon-m-user-plus')
                ->color('success'),

            Stat::make('🔄 Giữ Chân (7 ngày)', $kpis['retention_7d'] . '%')
                ->description('Học viên quay lại')
                ->descriptionIcon('heroicon-m-arrow-path')
                ->color($kpis['retention_7d'] >= 30 ? 'success' : 'danger'),

            Stat::make('📊 Tổng Lượt Tương Tác', number_format($kpis['plays_today']['value'] + $kpis['attempts_today']['value']))
                ->description('Nghe + Làm bài hôm nay')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('info'),
        ];
    }

    private function growthIcon(float $growth): string
    {
        if ($growth > 0) return 'heroicon-m-arrow-trending-up';
        if ($growth < 0) return 'heroicon-m-arrow-trending-down';
        return 'heroicon-m-minus';
    }

    private function growthColor(float $growth): string
    {
        if ($growth > 0) return 'success';
        if ($growth < 0) return 'danger';
        return 'gray';
    }
}
