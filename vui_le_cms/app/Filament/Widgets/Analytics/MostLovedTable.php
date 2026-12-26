<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Support\AudioTableColumns;
use App\Services\Analytics\TrendCalculationService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class MostLovedTable extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected static ?string $heading = 'Audio được tim nhiều';
    protected ?string $pollingInterval = '120s';
    protected int|string|array $columnSpan = 1;

    protected int $rowLimit = 5;

    public function table(Table $table): Table
    {
        $data = collect(app(TrendCalculationService::class)->getMostLoved($this->rowLimit));

        return $table
            ->query(
                \App\Models\Audio::query()
                    ->whereIn('id', $data->pluck('id')->toArray())
            )
            ->columns([
                AudioTableColumns::thumbnail(),

                TextColumn::make('title')
                    ->label('Bài Nghe')
                    ->limit(40)
                    ->weight('bold')
                    ->url(fn (\App\Models\Audio $record): string => \App\Filament\Support\CmsEntityUrls::audio($record) ?? '#'),

                TextColumn::make('favorites_count')
                    ->label('Lượt tim')
                    ->state(fn(\App\Models\Audio $r) =>
                        $data->firstWhere('id', $r->id)['favorites_count'] ?? 0)
                    ->alignEnd()
                    ->weight('bold')
                    ->color('danger'),
            ])
            ->paginated(false);
    }
}
