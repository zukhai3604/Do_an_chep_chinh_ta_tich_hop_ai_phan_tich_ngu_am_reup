<?php

namespace App\Filament\Widgets\Analytics;

use App\Models\Audio;
use App\Services\Analytics\LearnerAnalyticsScope;
use App\Services\Analytics\PlaylistAnalyticsService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlatformOverviewStats extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected ?string $pollingInterval = '300s';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $playlistSummary = app(PlaylistAnalyticsService::class)->getPlatformSummary();

        return [
            Stat::make('Học viên active', number_format(LearnerAnalyticsScope::countRegisteredLearners()))
                ->description('Không gồm admin/mod')
                ->descriptionIcon('heroicon-m-users')
                ->color('success'),

            Stat::make('Tổng bài nghe', number_format(Audio::query()->count()))
                ->description('Trên hệ thống')
                ->descriptionIcon('heroicon-m-musical-note')
                ->color('info'),

            Stat::make('Playlist', number_format($playlistSummary['total_playlists']))
                ->description($playlistSummary['system_playlists'] . ' HT · ' . $playlistSummary['user_public_playlists'] . ' HV công khai')
                ->descriptionIcon('heroicon-m-queue-list')
                ->color('primary'),

            Stat::make('Phát qua playlist', number_format($playlistSummary['total_plays']))
                ->description(number_format($playlistSummary['total_views']) . ' lượt mở · ' . $playlistSummary['active_today'] . ' active hôm nay')
                ->descriptionIcon('heroicon-m-play')
                ->color('warning'),
        ];
    }
}
