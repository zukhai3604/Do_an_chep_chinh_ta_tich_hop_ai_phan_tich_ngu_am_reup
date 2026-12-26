<?php

namespace App\Filament\Resources\AudioSources\Pages;

use App\Filament\Resources\AudioSources\AudioSourceResource;
use App\Filament\Resources\AudioTopics\AudioTopicResource;
use Filament\Resources\Pages\ListRecords;

class ListAudioSources extends ListRecords
{
    protected static string $resource = AudioSourceResource::class;

    public function mount(): void
    {
        redirect()->to(AudioTopicResource::getUrl('index', ['tab' => 'sources']));
    }
}
