<?php

namespace App\Filament\Widgets;

use App\Models\Audio;
use App\Models\Playlist;
use App\Services\Analytics\LearnerAnalyticsScope;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected function getStats(): array
    {
        return [
            Stat::make('Học viên (tài khoản active)', number_format(LearnerAnalyticsScope::countRegisteredLearners()))
                ->description('Không gồm admin/mod hoặc tài khoản bị khóa')
                ->descriptionIcon('heroicon-m-users')
                ->color('success'),
            Stat::make('Tổng bài nghe', Audio::count())
                ->description('Bài nghe trên hệ thống')
                ->descriptionIcon('heroicon-m-musical-note')
                ->color('info'),
            Stat::make('Playlist công khai', Playlist::where('is_public', true)->count())
                ->description('Thư viện chia sẻ')
                ->descriptionIcon('heroicon-m-queue-list')
                ->color('warning'),
        ];
    }
}
