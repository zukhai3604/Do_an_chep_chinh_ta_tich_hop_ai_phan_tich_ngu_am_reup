<?php

namespace App\Filament\Resources\Playlists\Pages;

use App\Filament\Concerns\NormalizesCloudinaryAssets;
use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\Playlists\PlaylistResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\Width;

class EditPlaylist extends CmsEditRecord
{
    use NormalizesCloudinaryAssets;

    protected static string $resource = PlaylistResource::class;

    public function mount(int | string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing('user');

        if ($this->record->type !== 'system') {
            $this->redirect(static::getResource()::getUrl('view', ['record' => $this->record]));
        }

        app(\App\Services\Playlist\PlaylistService::class)->normalizeOrderIndexes($this->record);
    }

    protected function getEditHeaderActions(): array
    {
        return [
            ViewAction::make()
                ->label('Xem chi tiết'),
            DeleteAction::make(),
        ];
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
        return '📋 Thông tin Playlist';
    }

    protected function afterSave(): void
    {
        $this->normalizeCloudinaryAssets();
    }
}
