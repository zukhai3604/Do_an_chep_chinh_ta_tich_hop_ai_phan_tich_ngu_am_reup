<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\InteractsWithUserManagementActions;
use App\Filament\Pages\CmsEditRecord;
use App\Filament\Support\FilamentAvatarUpload;
use App\Filament\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;

class EditUser extends CmsEditRecord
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
    }

    protected function getEditHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()
                ->label('Xem hồ sơ'),
            $this->getUserManagementActionGroup(),
            $this->makeDeleteUserAction(),
        ];
    }

    protected function afterSave(): void
    {

        $record = $this->record->fresh(['roles', 'permissions']);

        if (auth()->id() === $record->id) {
            auth()->setUser($record);
        }

        if (! $record->hasRole('mod')) {
            $record->permissions()->detach();
        }

        if ($record->id === auth()->id() && ! $record->fresh()->isAdmin()) {
            $adminRole = Role::query()->where('name', 'admin')->first();

            if ($adminRole) {
                $record->roles()->syncWithoutDetaching([$adminRole->id]);

                Notification::make()
                    ->title('Không thể gỡ quyền Admin')
                    ->body('Bạn không thể tự gỡ quyền Quản trị viên của chính mình.')
                    ->warning()
                    ->send();
            }
        }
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
        return 'Chỉnh sửa tài khoản';
    }


    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = FilamentAvatarUpload::preserveExistingOnSave($data);

        if (! auth()->user()?->isAdmin()) {
            unset($data['roles'], $data['permissions']);
        }

        if (auth()->id() === $this->record->id) {
            unset($data['roles'], $data['permissions']);
        }

        return $data;
    }

    protected function beforeSave(): void
    {
        if (! auth()->user()?->isAdmin()) {
            unset($this->data['roles'], $this->data['permissions']);
        }
    }
}
