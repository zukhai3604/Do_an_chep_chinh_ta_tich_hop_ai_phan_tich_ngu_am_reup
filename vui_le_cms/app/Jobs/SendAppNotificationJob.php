<?php

namespace App\Jobs;

use App\Models\AppNotification;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Push\FcmPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class SendAppNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public AppNotification $notification
    ) {}

    public function handle(): void
    {
        if ($this->notification->audience === AppNotification::AUDIENCE_USERS) {
            $userIds = array_values(array_filter(
                $this->notification->recipient_user_ids ?? [],
                fn ($id) => is_string($id) && $id !== ''
            ));

            if ($userIds === []) {
                return;
            }

            User::query()
                ->where('status', 'active')
                ->whereIn('id', $userIds)
                ->orderBy('id')
                ->chunk(500, function ($users) {
                    $this->insertForUsers($users->pluck('id')->all());
                });

            return;
        }

        User::query()
            ->where('status', 'active')
            ->orderBy('id')
            ->chunk(500, function ($users) {
                $this->insertForUsers($users->pluck('id')->all());
            });
    }

    private function insertForUsers(array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        $existing = UserNotification::query()
            ->where('notification_id', $this->notification->id)
            ->whereIn('user_id', $userIds)
            ->pluck('user_id')
            ->all();

        $existingLookup = array_flip($existing);
        $now = now();
        $rows = [];

        foreach ($userIds as $userId) {
            if (isset($existingLookup[$userId])) {
                continue;
            }

            $rows[] = [
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'notification_id' => $this->notification->id,
                'is_read' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            UserNotification::insert($rows);
            $this->pushToUsers(array_column($rows, 'user_id'));
        }
    }


    private function pushToUsers(array $userIds): void
    {
        $notification = $this->notification->fresh();
        if ($notification === null || $userIds === []) {
            return;
        }

        $fcm = app(FcmPushService::class);
        $payload = [
            'title' => $notification->title,
            'body' => $notification->content,
            'target_url' => $notification->target_url,
            'type' => $notification->type,
        ];

        $fcm->sendToUsers(array_unique($userIds), $payload);
    }
}
