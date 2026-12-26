<?php

namespace App\Filament\Resources\AudioCategories\Pages;

use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\AudioCategories\AudioCategoryResource;

class EditAudioCategory extends CmsEditRecord
{
    protected static string $resource = AudioCategoryResource::class;

    protected static function exploreTab(): ?string
    {
        return 'categories';
    }
}
