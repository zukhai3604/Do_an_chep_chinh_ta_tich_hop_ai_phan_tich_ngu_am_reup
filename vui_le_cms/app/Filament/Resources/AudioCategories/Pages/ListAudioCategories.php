<?php

namespace App\Filament\Resources\AudioCategories\Pages;

use App\Filament\Resources\AudioCategories\AudioCategoryResource;
use App\Filament\Resources\AudioTopics\AudioTopicResource;
use Filament\Resources\Pages\ListRecords;

class ListAudioCategories extends ListRecords
{
    protected static string $resource = AudioCategoryResource::class;

    public function mount(): void
    {
        redirect()->to(AudioTopicResource::getUrl('index', ['tab' => 'categories']));
    }
}
