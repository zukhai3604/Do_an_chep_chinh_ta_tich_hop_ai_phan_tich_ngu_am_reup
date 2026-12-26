<?php

namespace App\Filament\Resources\AudioDifficulties\Pages;

use App\Filament\Resources\AudioDifficulties\AudioDifficultyResource;
use App\Filament\Resources\AudioTopics\AudioTopicResource;
use Filament\Resources\Pages\ListRecords;

class ListAudioDifficulties extends ListRecords
{
    protected static string $resource = AudioDifficultyResource::class;

    public function mount(): void
    {
        redirect()->to(AudioTopicResource::getUrl('index', ['tab' => 'difficulties']));
    }
}
