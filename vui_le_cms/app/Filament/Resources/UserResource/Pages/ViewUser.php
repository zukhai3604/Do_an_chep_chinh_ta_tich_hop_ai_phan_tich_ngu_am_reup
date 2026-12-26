<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\InteractsWithUserManagementActions;
use App\Filament\Pages\CmsViewRecord;
use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Support\Enums\Width;

class ViewUser extends CmsViewRecord
{
    use InteractsWithUserManagementActions;

    protected static string $resource = UserResource::class;

    public function mount(int | string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing([
            'roles',
            'permissions',
            'streak',
        ]);

        $this->record->loadCount([
            'playlists',
            'favoriteAudios',
            'clozeAttempts',
            'audioProgress',
        ]);
    }

    protected function getViewHeaderActions(): array
    {
        return [
            Actions\EditAction::make()
                ->label('Chỉnh sửa'),
            $this->getUserManagementActionGroup(),
            $this->makeDeleteUserAction(),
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
        return 'Hồ sơ người dùng';
    }
}
