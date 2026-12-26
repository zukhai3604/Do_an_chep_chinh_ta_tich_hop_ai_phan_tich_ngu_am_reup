<?php

namespace App\Filament\Resources\AudioSources\Pages;

use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\AudioSources\AudioSourceResource;

class EditAudioSource extends CmsEditRecord
{
    protected static string $resource = AudioSourceResource::class;

    protected static function exploreTab(): ?string
    {
        return 'sources';
    }
}
