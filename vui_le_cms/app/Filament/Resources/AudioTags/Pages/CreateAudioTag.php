<?php

namespace App\Filament\Resources\AudioTags\Pages;

use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\AudioTags\AudioTagResource;

class CreateAudioTag extends CmsCreateRecord
{
    protected static string $resource = AudioTagResource::class;

    protected static function exploreTab(): ?string
    {
        return 'tags';
    }
}
