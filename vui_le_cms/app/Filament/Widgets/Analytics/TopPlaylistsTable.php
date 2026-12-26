<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Support\CmsEntityUrls;
use App\Models\Playlist;
use App\Services\Analytics\PlaylistAnalyticsService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class TopPlaylistsTable extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Playlist';

    protected int|string|array $columnSpan = 1;

    protected ?string $pollingInterval = '60s';

    protected int $rowLimit = 5;

    protected string $mode = 'today';

    public function table(Table $table): Table
    {
        $service = app(PlaylistAnalyticsService::class);
        $rows = match ($this->mode) {
            'views' => $service->getTopByViews($this->rowLimit),
            'plays' => $service->getTopByPlays($this->rowLimit),
            default => $service->getTopByEngagementToday($this->rowLimit),
        };
        $collection = collect($rows);
        $ids = $collection->pluck('id')->filter()->values()->all();

        return $table
            ->query(
                Playlist::query()
                    ->when(
                        $ids !== [],
                        fn ($q) => $q->whereIn('id', $ids),
                        fn ($q) => $q->whereRaw('1 = 0'),
                    )
            )
            ->columns($this->columnsForMode($collection))
            ->defaultSort(null)
            ->paginated(false)
            ->emptyStateHeading('Chưa có playlist nổi bật hôm nay')
            ->emptyStateDescription('Sẽ cập nhật khi học viên nghe playlist trên app.')
            ->emptyStateIcon('heroicon-o-queue-list');
    }


    private function columnsForMode($collection): array
    {
        $base = [
            TextColumn::make('rank')
                ->label('#')
                ->state(fn (Playlist $record) => $collection->firstWhere('id', $record->id)['rank'] ?? '—')
                ->alignCenter()
                ->width('40px'),

            TextColumn::make('name')
                ->label('Playlist')
                ->limit(30)
                ->weight('bold')
                ->url(fn (Playlist $record): string => CmsEntityUrls::playlist($record) ?? '#'),

            TextColumn::make('type_label')
                ->label('Loại')
                ->state(fn (Playlist $record) => ($record->type ?? '') === 'system' ? 'Hệ thống' : 'Học viên')
                ->badge()
                ->color(fn (Playlist $record) => ($record->type ?? '') === 'system' ? 'info' : 'gray'),
        ];

        return match ($this->mode) {
            'views' => array_merge($base, [
                TextColumn::make('total_views')
                    ->label('Lượt mở')
                    ->state(fn (Playlist $record) => $collection->firstWhere('id', $record->id)['total_views'] ?? 0)
                    ->numeric()
                    ->alignCenter(),
                TextColumn::make('total_plays')
                    ->label('Lượt phát')
                    ->state(fn (Playlist $record) => $collection->firstWhere('id', $record->id)['total_plays'] ?? 0)
                    ->numeric()
                    ->alignCenter(),
            ]),
            'plays' => array_merge($base, [
                TextColumn::make('total_plays')
                    ->label('Lượt phát')
                    ->state(fn (Playlist $record) => $collection->firstWhere('id', $record->id)['total_plays'] ?? 0)
                    ->numeric()
                    ->alignCenter()
                    ->color('success'),
                TextColumn::make('total_views')
                    ->label('Lượt mở')
                    ->state(fn (Playlist $record) => $collection->firstWhere('id', $record->id)['total_views'] ?? 0)
                    ->numeric()
                    ->alignCenter(),
            ]),
            default => array_merge($base, [
                TextColumn::make('listeners_today')
                    ->label('Người nghe')
                    ->state(fn (Playlist $record) => $collection->firstWhere('id', $record->id)['listeners_today'] ?? 0)
                    ->numeric()
                    ->alignCenter()
                    ->color('success'),
                TextColumn::make('total_views')
                    ->label('Tổng mở')
                    ->state(fn (Playlist $record) => $collection->firstWhere('id', $record->id)['total_views'] ?? 0)
                    ->numeric()
                    ->alignCenter(),
            ]),
        };
    }
}
