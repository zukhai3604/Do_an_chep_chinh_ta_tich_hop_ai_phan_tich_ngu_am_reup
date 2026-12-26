<?php

namespace App\Filament\Widgets;

use App\Models\Audio;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

class SingleAudioStatsOverview extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '5s';
    protected int | array | null $columns = 4;


    public ?Model $record = null;

    protected function getStats(): array
    {

        if (!$this->record) {
            return [];
        }

        $freshRecord = $this->record->fresh();

        $stats = [
            Stat::make('Lượt xem', number_format($freshRecord->total_views ?? 0))
                ->color('gray'),

            Stat::make('Lượt phát', number_format($freshRecord->total_plays ?? 0))
                ->color('info'),

            Stat::make('Lượt làm bài', number_format($freshRecord->total_cloze_attempts ?? 0))
                ->color('success'),

            Stat::make('Người học', number_format($freshRecord->unique_learners_count ?? 0))
                ->color('warning'),
        ];

        return $stats;
    }
}
