<?php

namespace App\Filament\Resources\AudioResource\Pages;

use App\Filament\Concerns\InteractsWithAudioStatsDetails;
use App\Filament\Concerns\InteractsWithBlankStatsSort;
use App\Filament\Concerns\ModeratesAudioComments;
use App\Filament\Pages\CmsViewRecord;
use App\Filament\Resources\AudioResource;
use Filament\Actions;

class ViewAudio extends CmsViewRecord
{
    use ModeratesAudioComments;
    use InteractsWithBlankStatsSort;
    use InteractsWithAudioStatsDetails;

    protected static string $resource = AudioResource::class;

    protected function getViewHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }

    public function getMaxContentWidth(): \Filament\Support\Enums\Width | string | null
    {
        return \Filament\Support\Enums\Width::Full;
    }

    public function hasCombinedRelationManagerTabsWithForm(): bool
    {
        return false;
    }

    public function getContentTabLabel(): ?string
    {
        return '📦 Thông tin & Kịch bản (Chỉ xem)';
    }
}
