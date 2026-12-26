<?php

namespace App\Filament\Resources\ClozeDraftResource\Pages;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\CmsViewRecord;
use App\Filament\Resources\ClozeDraftResource;
use App\Filament\Support\CmsEntityUrls;
use Filament\Support\Enums\Width;

class ViewClozeDraft extends CmsViewRecord
{
    protected static string $resource = ClozeDraftResource::class;

    public function mount(int | string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing([
            'user',
            'exercise.audio',
            'exercise.audioSnapshot',
        ]);
    }

    protected function getViewHeaderActions(): array
    {
        return [];
    }

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    public function hasCombinedRelationManagerTabsWithForm(): bool
    {
        return false;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Chi tiết bài làm dở';
    }

    protected function customBackUrl(): ?string
    {
        return CmsEntityUrls::audio($this->record->exercise?->audio_id)
            ?? Dashboard::getUrl();
    }

    protected function customBackLabel(): ?string
    {
        return 'Quay lại';
    }
}
