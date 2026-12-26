<?php

namespace App\Filament\Resources\AudioDifficulties\Pages;

use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\AudioDifficulties\AudioDifficultyResource;

class CreateAudioDifficulty extends CmsCreateRecord
{
    protected static string $resource = AudioDifficultyResource::class;

    protected static function exploreTab(): ?string
    {
        return 'difficulties';
    }
}
