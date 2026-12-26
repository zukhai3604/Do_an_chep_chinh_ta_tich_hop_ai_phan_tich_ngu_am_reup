<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Support\AudioTableColumns;
use App\Services\Analytics\TrendCalculationService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class DashboardHotAudiosTable extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Bài nghe';

    protected int|string|array $columnSpan = 1;

    protected ?string $pollingInterval = '60s';

    protected int $rowLimit = 5;

    public function table(Table $table): Table
    {
        $hotAudios = app(TrendCalculationService::class)->getHotAudios($this->rowLimit);
        $hotCollection = collect($hotAudios);
        $ids = $hotCollection->pluck('id')->toArray();

        return $table
            ->query(
                \App\Models\Audio::query()
                    ->when(
                        $ids !== [],
                        fn ($q) => $q->whereIn('id', $ids),
                        fn ($q) => $q->whereRaw('1 = 0'),
                    )
                    ->with(['audioCategory'])
            )
            ->columns([
                TextColumn::make('rank')
                    ->label('#')
                    ->state(fn (\App\Models\Audio $record) => $hotCollection->firstWhere('id', $record->id)['rank'] ?? '—')
                    ->alignCenter()
                    ->width('40px'),

                AudioTableColumns::thumbnail(),

                TextColumn::make('title')
                    ->label('Bài nghe')
                    ->limit(28)
                    ->weight('bold')
                    ->url(fn (\App\Models\Audio $record): string => \App\Filament\Support\CmsEntityUrls::audio($record) ?? '#'),

                TextColumn::make('plays_today')
                    ->label('Phát')
                    ->state(fn (\App\Models\Audio $record) => $hotCollection->firstWhere('id', $record->id)['plays_today'] ?? 0)
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('attempts_today')
                    ->label('Bài tập')
                    ->state(fn (\App\Models\Audio $record) => $hotCollection->firstWhere('id', $record->id)['attempts_today'] ?? 0)
                    ->numeric()
                    ->alignCenter()
                    ->color('warning'),
            ])
            ->defaultSort(null)
            ->paginated(false)
            ->emptyStateHeading('Chưa có lượt nghe hôm nay')
            ->emptyStateDescription('Sẽ cập nhật khi học viên nghe audio trên app.')
            ->emptyStateIcon('heroicon-o-musical-note');
    }
}
