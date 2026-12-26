<?php

namespace App\Services\Notification;

use App\Jobs\SendAppNotificationJob;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Models\UserNotification;
use App\Services\Push\FcmPushService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NotificationService
{


    public function notifyUser(string $userId, array $data): UserNotification
    {
        $notification = AppNotification::withoutEvents(function () use ($data, $userId) {
            return AppNotification::create([
                'title' => $data['title'],
                'content' => $data['content'],
                'type' => $data['type'] ?? 'info',
                'target_url' => $data['target_url'] ?? null,
                'metadata' => $data['metadata'] ?? null,
                'audience' => AppNotification::AUDIENCE_USERS,
                'delivery_channel' => AppNotification::CHANNEL_PERSONAL,
                'recipient_user_ids' => [$userId],
            ]);
        });

        $delivery = UserNotification::create([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'notification_id' => $notification->id,
            'is_read' => false,
        ]);

        app(FcmPushService::class)->sendToUser($userId, [
            'title' => $data['title'],
            'body' => $data['content'],
            'target_url' => $data['target_url'] ?? null,
            'type' => $data['type'] ?? 'info',
        ]);

        return $delivery;
    }

    public function unreadCount(User $user): int
    {
        return UserNotification::query()
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->count();
    }

    public function getUserNotifications(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = UserNotification::where('user_id', $user->id)
            ->with('notification')
            ->latest();

        if (isset($filters['is_read'])) {
            $query->where('is_read', filter_var($filters['is_read'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->paginate($perPage);
    }

    public function markAsRead(User $user, string $id): void
    {
        UserNotification::where('user_id', $user->id)
            ->where('id', $id)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    public function markAllAsRead(User $user): void
    {
        UserNotification::where('user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    public function getPushSettings(User $user): array
    {
        return [
            'push_enabled' => $user->push_notifications_enabled !== false,
        ];
    }

    public function updatePushSettings(User $user, bool $enabled): User
    {
        $user->forceFill(['push_notifications_enabled' => $enabled])->save();

        if (! $enabled) {
            UserDeviceToken::query()->where('user_id', $user->id)->delete();
        }

        return $user;
    }


    public function pushNotification(array $data): AppNotification
    {
        $recipients = $data['recipients'] ?? [];
        $sendToAll = !empty($recipients['all']);
        $userIds = array_values(array_unique(array_filter(
            $recipients['user_ids'] ?? [],
            fn ($id) => is_string($id) && $id !== ''
        )));

        if (!$sendToAll && $userIds === []) {
            throw ValidationException::withMessages([
                'recipients' => 'Chọn ít nhất một người nhận hoặc gửi tới tất cả user.',
            ]);
        }

        if (!$sendToAll) {
            $validCount = User::query()
                ->where('status', 'active')
                ->whereIn('id', $userIds)
                ->count();

            if ($validCount === 0) {
                throw ValidationException::withMessages([
                    'recipients.user_ids' => 'Không tìm thấy user hợp lệ trong danh sách đã chọn.',
                ]);
            }
        }

        $notification = AppNotification::withoutEvents(function () use ($data, $sendToAll, $userIds) {
            return AppNotification::create([
                'title' => $data['title'],
                'content' => $data['content'],
                'type' => $data['type'] ?? 'info',
                'target_url' => $data['target_url'] ?? null,
                'metadata' => $data['metadata'] ?? null,
                'audience' => $sendToAll ? AppNotification::AUDIENCE_ALL : AppNotification::AUDIENCE_USERS,
                'delivery_channel' => AppNotification::CHANNEL_BROADCAST,
                'recipient_user_ids' => $sendToAll ? null : $userIds,
            ]);
        });

        SendAppNotificationJob::dispatch($notification);

        return $notification;
    }


    public function redeliverUndelivered(?string $notificationId = null): int
    {
        $query = AppNotification::query()
            ->broadcast()
            ->withCount('userNotifications');

        if ($notificationId !== null) {
            $query->where('id', $notificationId);
        }

        $redelivered = 0;

        foreach ($query->orderBy('created_at')->get() as $notification) {
            if ($notification->user_notifications_count > 0) {
                continue;
            }

            SendAppNotificationJob::dispatchSync($notification->fresh());
            $redelivered++;
        }

        return $redelivered;
    }
}
