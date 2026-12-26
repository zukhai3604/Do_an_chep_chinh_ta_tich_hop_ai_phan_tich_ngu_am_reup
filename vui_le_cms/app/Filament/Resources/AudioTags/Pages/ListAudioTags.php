<?php

namespace App\Filament\Resources\AudioTags\Pages;

use App\Filament\Resources\AudioTags\AudioTagResource;
use App\Filament\Resources\AudioTopics\AudioTopicResource;
use Filament\Resources\Pages\ListRecords;

class ListAudioTags extends ListRecords
{
    protected static string $resource = AudioTagResource::class;

    public function mount(): void
    {
        redirect()->to(AudioTopicResource::getUrl('index', ['tab' => 'tags']));
    }
}
