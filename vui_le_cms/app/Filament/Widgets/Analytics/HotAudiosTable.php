<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Support\AudioTableColumns;
use App\Services\Analytics\TrendCalculationService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class HotAudiosTable extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected static ?string $heading = 'Audio nổi bật (chi tiết)';
    protected ?string $pollingInterval = '60s';
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $hotAudios = app(TrendCalculationService::class)->getHotAudios(20);
        $hotCollection = collect($hotAudios);

        return $table
            ->query(
                \App\Models\Audio::query()
                    ->whereIn('id', $hotCollection->pluck('id')->toArray())
                    ->with(['audioCategory'])
            )
            ->columns([
                AudioTableColumns::thumbnail(),

                TextColumn::make('rank')
                    ->label('#')
                    ->state(fn(\App\Models\Audio $record) =>
                        $hotCollection->firstWhere('id', $record->id)['rank'] ?? '—')
                    ->alignCenter()
                    ->width('50px'),

                TextColumn::make('title')
                    ->label('Bài Nghe')
                    ->searchable()
                    ->limit(40)
                    ->weight('bold')
                    ->url(fn (\App\Models\Audio $record): string => \App\Filament\Support\CmsEntityUrls::audio($record) ?? '#'),

                TextColumn::make('audioCategory.name')
                    ->label('Thể Loại')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('plays_today')
                    ->label('Lượt Nghe')
                    ->state(fn(\App\Models\Audio $r) =>
                        $hotCollection->firstWhere('id', $r->id)['plays_today'] ?? 0)
                    ->numeric()
                    ->alignCenter()
                    ->color('info'),

                TextColumn::make('listeners_today')
                    ->label('Người Nghe')
                    ->state(fn(\App\Models\Audio $r) =>
                        $hotCollection->firstWhere('id', $r->id)['listeners_today'] ?? 0)
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('attempts_today')
                    ->label('Lượt Làm Bài')
                    ->state(fn(\App\Models\Audio $r) =>
                        $hotCollection->firstWhere('id', $r->id)['attempts_today'] ?? 0)
                    ->numeric()
                    ->alignCenter()
                    ->color('warning'),

                TextColumn::make('avg_accuracy_display')
                    ->label('Chính Xác')
                    ->state(function (\App\Models\Audio $r) use ($hotCollection) {
                        $val = $hotCollection->firstWhere('id', $r->id)['avg_accuracy'] ?? null;
                        return $val !== null ? $val . '%' : '—';
                    })
                    ->alignCenter()
                    ->color(function (\App\Models\Audio $r) use ($hotCollection) {
                        $val = $hotCollection->firstWhere('id', $r->id)['avg_accuracy'] ?? null;
                        if ($val === null) return 'gray';
                        return $val >= 70 ? 'success' : 'danger';
                    }),

                TextColumn::make('trend_badge')
                    ->label('Xu Hướng')
                    ->state(fn(\App\Models\Audio $r) =>
                        $hotCollection->firstWhere('id', $r->id)['trend_badge'] ?? '—')
                    ->badge()
                    ->color(function (\App\Models\Audio $r) use ($hotCollection) {
                        $badge = $hotCollection->firstWhere('id', $r->id)['trend_badge'] ?? '';
                        return match (true) {
                            str_contains($badge, 'Hot')        => 'danger',
                            str_contains($badge, 'Xu Hướng')   => 'warning',
                            str_contains($badge, 'Nổi')        => 'info',
                            str_contains($badge, 'Nhiệt')      => 'gray',
                            default => 'gray',
                        };
                    }),

                TextColumn::make('composite_score')
                    ->label('Điểm nóng')
                    ->state(fn(\App\Models\Audio $r) =>
                        round($hotCollection->firstWhere('id', $r->id)['composite_score'] ?? 0, 1))
                    ->numeric(decimalPlaces: 1)
                    ->alignEnd()
                    ->weight('bold')
                    ->color('primary')
                    ->description('Lượt nghe + làm bài hôm nay'),
            ])
            ->defaultSort(null)
            ->paginated(false);
    }
}
