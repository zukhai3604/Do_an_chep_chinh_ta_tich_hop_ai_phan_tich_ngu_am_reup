<?php

namespace App\Filament\Concerns;

trait InteractsWithAudioStatsDetails
{
    public bool $statsDetailsLoaded = false;

    public function loadStatsDetails(): void
    {
        $this->statsDetailsLoaded = true;
    }
}
