<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\OperationalAlertsService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OperationalAlertsStats extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '120s';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $alerts = app(OperationalAlertsService::class)->getSummary();
        $total = $alerts['pending_audios'] + $alerts['pending_reports'] + $alerts['open_suggestions'];

        if ($total === 0) {
            return [
                Stat::make('Việc cần xử lý', 'Không có')
                    ->description('Audio, báo cáo và góp ý đều đã xử lý')
                    ->descriptionIcon('heroicon-m-check-circle')
                    ->color('success'),
            ];
        }

        return [
            Stat::make('Audio chờ duyệt', number_format($alerts['pending_audios']))
                ->description('Cần mod/admin duyệt')
                ->descriptionIcon('heroicon-m-clock')
                ->color($alerts['pending_audios'] > 0 ? 'warning' : 'success')
                ->url($alerts['audios_url']),

            Stat::make('Báo cáo chờ', number_format($alerts['pending_reports']))
                ->description('Từ học viên')
                ->descriptionIcon('heroicon-m-flag')
                ->color($alerts['pending_reports'] > 0 ? 'danger' : 'success')
                ->url($alerts['reports_url']),

            Stat::make('Góp ý mở', number_format($alerts['open_suggestions']))
                ->description('Open / đang xử lý')
                ->descriptionIcon('heroicon-m-chat-bubble-left-right')
                ->color($alerts['open_suggestions'] > 0 ? 'info' : 'gray')
                ->url($alerts['suggestions_url']),
        ];
    }
}
