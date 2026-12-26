<?php

namespace App\Filament\Concerns;

use App\Services\Cloze\AudioClozeBlankStatsService;

trait InteractsWithBlankStatsSort
{
    public string $blankStatsSort = AudioClozeBlankStatsService::SORT_WRONG_DESC;
}
