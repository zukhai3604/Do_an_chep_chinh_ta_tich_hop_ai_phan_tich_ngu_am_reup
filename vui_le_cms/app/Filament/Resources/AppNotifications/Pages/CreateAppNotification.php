<?php

namespace App\Filament\Resources\AppNotifications\Pages;

use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\AppNotifications\AppNotificationResource;
use App\Models\AppNotification;
use App\Services\Notification\NotificationService;
use App\Services\Push\FcmPushService;
use Illuminate\Database\Eloquent\Model;
use Filament\Notifications\Notification;

class CreateAppNotification extends CmsCreateRecord
{
    protected static string $resource = AppNotificationResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $audience = $data['audience'] ?? AppNotification::AUDIENCE_ALL;
        $userIds = $data['recipient_user_ids'] ?? [];

        return app(NotificationService::class)->pushNotification([
            'title' => $data['title'],
            'content' => $data['content'],
            'type' => $data['type'] ?? 'info',
            'target_url' => $data['target_url'] ?? null,
            'recipients' => $audience === AppNotification::AUDIENCE_ALL
                ? ['all' => true]
                : ['user_ids' => is_array($userIds) ? $userIds : []],
        ]);
    }

    protected function afterCreate(): void
    {
        if (! app(FcmPushService::class)->isEnabled()) {
            Notification::make()
                ->title('Thông báo đã lưu — push chưa gửi')
                ->body('Firebase chưa cấu hình hoặc tắt. Người dùng vẫn thấy thông báo trong app.')
                ->warning()
                ->send();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Đã tạo và gửi thông báo';
    }
}
