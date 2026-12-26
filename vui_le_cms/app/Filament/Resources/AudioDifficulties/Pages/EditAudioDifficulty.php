<?php

namespace App\Filament\Resources\AudioDifficulties\Pages;

use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\AudioDifficulties\AudioDifficultyResource;

class EditAudioDifficulty extends CmsEditRecord
{
    protected static string $resource = AudioDifficultyResource::class;

    protected static function exploreTab(): ?string
    {
        return 'difficulties';
    }
}
