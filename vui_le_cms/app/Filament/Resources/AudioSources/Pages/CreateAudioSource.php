<?php

namespace App\Filament\Resources\AudioSources\Pages;

use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\AudioSources\AudioSourceResource;

class CreateAudioSource extends CmsCreateRecord
{
    protected static string $resource = AudioSourceResource::class;

    protected static function exploreTab(): ?string
    {
        return 'sources';
    }
}
