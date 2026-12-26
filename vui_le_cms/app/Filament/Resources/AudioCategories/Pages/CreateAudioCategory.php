<?php

namespace App\Filament\Resources\AudioCategories\Pages;

use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\AudioCategories\AudioCategoryResource;

class CreateAudioCategory extends CmsCreateRecord
{
    protected static string $resource = AudioCategoryResource::class;

    protected static function exploreTab(): ?string
    {
        return 'categories';
    }
}
