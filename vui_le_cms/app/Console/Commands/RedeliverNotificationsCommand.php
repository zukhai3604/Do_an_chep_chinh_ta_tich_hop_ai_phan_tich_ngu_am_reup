<?php

namespace App\Console\Commands;

use App\Services\Notification\NotificationService;
use Illuminate\Console\Command;

class RedeliverNotificationsCommand extends Command
{
    protected $signature = 'notifications:redeliver {notification_id? : Optional app_notifications UUID}';

    protected $description = 'Gửi lại thông báo CMS chưa tới user_notifications (sau lỗi queue)';

    public function handle(NotificationService $service): int
    {
        $id = $this->argument('notification_id');
        $count = $service->redeliverUndelivered(is_string($id) && $id !== '' ? $id : null);

        if ($count === 0) {
            $this->info('Không có thông báo nào cần gửi lại.');

            return self::SUCCESS;
        }

        $this->info("Đã gửi lại {$count} thông báo.");

        return self::SUCCESS;
    }
}
