<?php

namespace App\Console\Commands;

use App\Services\Auth\CmsPermissionService;
use Illuminate\Console\Command;

class SyncCmsPermissionsCommand extends Command
{
    protected $signature = 'cms:sync-permissions';

    protected $description = 'Đồng bộ vai trò (admin/mod/user) và quyền Mod vào DB';

    public function handle(CmsPermissionService $service): int
    {
        $roles = $service->syncRolesToDatabase();
        $count = $service->syncToDatabase();

        $this->info('Vai trò: ' . implode(', ', $roles));
        $this->info("Đã đồng bộ {$count} quyền Mod (xem / tạo / sửa / xóa theo module).");

        return self::SUCCESS;
    }
}
