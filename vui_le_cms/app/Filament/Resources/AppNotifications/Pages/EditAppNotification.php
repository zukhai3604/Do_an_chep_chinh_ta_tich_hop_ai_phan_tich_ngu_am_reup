<?php

namespace App\Filament\Resources\AppNotifications\Pages;

use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\AppNotifications\AppNotificationResource;
use Filament\Actions\DeleteAction;

class EditAppNotification extends CmsEditRecord
{
    protected static string $resource = AppNotificationResource::class;

    protected function getEditHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['audience'], $data['recipient_user_ids']);

        return $data;
    }
}
