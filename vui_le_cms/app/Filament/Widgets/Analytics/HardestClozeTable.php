<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Support\AudioTableColumns;
use App\Services\Analytics\TrendCalculationService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class HardestClozeTable extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected static ?string $heading = 'Bài tập khó (30 ngày)';
    protected ?string $pollingInterval = '120s';
    protected int|string|array $columnSpan = 1;

    protected int $rowLimit = 5;

    public function table(Table $table): Table
    {
        $data = collect(app(TrendCalculationService::class)->getHardestCloze($this->rowLimit));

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

                TextColumn::make('avg_accuracy_display')
                    ->label('Chính Xác TB')
                    ->state(fn(\App\Models\Audio $r) =>
                        ($data->firstWhere('id', $r->id)['avg_accuracy'] ?? 0) . '%')
                    ->alignCenter()
                    ->color(fn(\App\Models\Audio $r) =>
                        ($data->firstWhere('id', $r->id)['avg_accuracy'] ?? 0) < 60 ? 'danger' : 'warning'),

                TextColumn::make('retry_count')
                    ->label('Làm Lại')
                    ->state(fn(\App\Models\Audio $r) =>
                        $data->firstWhere('id', $r->id)['total_retries'] ?? 0)
                    ->alignCenter()
                    ->color('danger'),

                TextColumn::make('difficulty_score')
                    ->label('Độ khó')
                    ->state(fn (\App\Models\Audio $r) => sprintf(
                        '%d/100 (%s)',
                        $data->firstWhere('id', $r->id)['difficulty_score'] ?? 0,
                        $data->firstWhere('id', $r->id)['difficulty_label'] ?? '—',
                    ))
                    ->alignEnd()
                    ->weight('bold')
                    ->color(fn (\App\Models\Audio $r) => match (true) {
                        ($data->firstWhere('id', $r->id)['difficulty_score'] ?? 0) >= 70 => 'danger',
                        ($data->firstWhere('id', $r->id)['difficulty_score'] ?? 0) >= 55 => 'warning',
                        ($data->firstWhere('id', $r->id)['difficulty_score'] ?? 0) >= 30 => 'gray',
                        default => 'success',
                    }),
            ])
            ->paginated(false);
    }
}
