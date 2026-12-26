<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Support\AudioTableColumns;
use App\Services\Analytics\TrendCalculationService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class MostReplayedTable extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected static ?string $heading = 'Nghe lại nhiều';
    protected ?string $pollingInterval = '120s';
    protected int|string|array $columnSpan = 1;

    protected int $rowLimit = 5;

    public function table(Table $table): Table
    {
        $data = collect(app(TrendCalculationService::class)->getMostReplayed($this->rowLimit));

        return $table
            ->query(
                \App\Models\Audio::query()
                    ->whereIn('id', $data->pluck('id')->toArray())
            )
            ->columns([
                AudioTableColumns::thumbnail(40),

                TextColumn::make('title')
                    ->label('Bài Nghe')
                    ->limit(30)
                    ->weight('bold')
                    ->url(fn (\App\Models\Audio $record): string => \App\Filament\Support\CmsEntityUrls::audio($record) ?? '#'),

                TextColumn::make('total_plays')
                    ->label('Lượt phát')
                    ->state(fn (\App\Models\Audio $r) =>
                        number_format($data->firstWhere('id', $r->id)['total_plays'] ?? 0))
                    ->alignEnd(),

                TextColumn::make('unique_listeners')
                    ->label('Người nghe')
                    ->state(fn (\App\Models\Audio $r) =>
                        number_format($data->firstWhere('id', $r->id)['unique_listeners'] ?? 0))
                    ->alignEnd(),

                TextColumn::make('replay_rate')
                    ->label('TB lần/người')
                    ->state(fn (\App\Models\Audio $r) =>
                        number_format($data->firstWhere('id', $r->id)['replay_rate'] ?? 0, 1))
                    ->suffix('×')
                    ->alignCenter()
                    ->color('warning')
                    ->weight('bold'),
            ])
            ->paginated(false);
    }
}
