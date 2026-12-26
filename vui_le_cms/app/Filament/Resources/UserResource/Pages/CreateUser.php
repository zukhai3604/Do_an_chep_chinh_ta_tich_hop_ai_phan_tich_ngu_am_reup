<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\ProvidesCloudinaryUploadKey;
use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\UserResource;

class CreateUser extends CmsCreateRecord
{
    use ProvidesCloudinaryUploadKey;

    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return 'Tạo tài khoản';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = 'active';
        $data['email_verified_at'] = now();

        if (empty($data['username']) && ! empty($data['name'])) {
            $data['username'] = app(\App\Services\User\UsernameService::class)
                ->generateUnique($data['name'], $data['email'] ?? null);
        }

        return $this->assignProvisionalRecordId($data);
    }

    protected function afterCreate(): void
    {
        $user = $this->record->fresh(['roles', 'streak']);

        if ($user->hasRole('user') && ! $user->streak) {
            $user->streak()->create(['current_streak' => 0, 'longest_streak' => 0]);
        }
    }
}
