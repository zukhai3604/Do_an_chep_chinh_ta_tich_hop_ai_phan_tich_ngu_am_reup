<?php

namespace App\Filament\Resources\AudioTags\Pages;

use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\AudioTags\AudioTagResource;

class EditAudioTag extends CmsEditRecord
{
    protected static string $resource = AudioTagResource::class;

    protected static function exploreTab(): ?string
    {
        return 'tags';
    }
}
