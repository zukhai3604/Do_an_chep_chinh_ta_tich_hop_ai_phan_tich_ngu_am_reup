<?php

namespace App\Filament\Resources\Playlists\Pages;

use App\Filament\Pages\CmsViewRecord;
use App\Filament\Resources\Playlists\PlaylistResource;
use Filament\Actions;
use Filament\Support\Enums\Width;

class ViewPlaylist extends CmsViewRecord
{
    protected static string $resource = PlaylistResource::class;

    public function mount(int | string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing('user');
    }

    protected function getViewHeaderActions(): array
    {
        return [
            Actions\EditAction::make()
                ->label('Chỉnh sửa')
                ->visible(fn (): bool => $this->record->type === 'system'),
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
}
