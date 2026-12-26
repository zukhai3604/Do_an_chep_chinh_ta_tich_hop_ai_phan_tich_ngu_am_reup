<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Support\AudioTableColumns;
use App\Services\Analytics\TrendCalculationService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class MostAttemptedClozeTable extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected static ?string $heading = 'Cloze được làm nhiều (30 ngày)';
    protected ?string $pollingInterval = '120s';
    protected int|string|array $columnSpan = 1;

    protected int $rowLimit = 5;

    public function table(Table $table): Table
    {
        $data = collect(app(TrendCalculationService::class)->getMostAttemptedCloze($this->rowLimit));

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

                TextColumn::make('total_attempts')
                    ->label('Lượt làm')
                    ->state(fn (\App\Models\Audio $r) =>
                        number_format($data->firstWhere('id', $r->id)['total_attempts'] ?? 0))
                    ->alignEnd()
                    ->weight('bold')
                    ->color('primary'),

                TextColumn::make('completion_rate')
                    ->label('Hoàn thành')
                    ->state(fn (\App\Models\Audio $r) =>
                        ($data->firstWhere('id', $r->id)['completion_rate'] ?? 0) . '%')
                    ->alignCenter()
                    ->color('success'),

                TextColumn::make('avg_accuracy_display')
                    ->label('Chính xác TB')
                    ->state(fn (\App\Models\Audio $r) =>
                        ($data->firstWhere('id', $r->id)['avg_accuracy'] ?? 0) . '%')
                    ->alignCenter()
                    ->color('warning'),
            ])
            ->paginated(false);
    }
}
