<?php

namespace App\Console\Commands;

use App\Services\AiCoach\Pipeline\AiCoachService;
use Illuminate\Console\Command;

class PurgeStaleAiCoachCacheCommand extends Command
{
    protected $signature = 'ai-coach:purge-stale
                            {--all : Xóa toàn bộ cache AI Coach (ép tạo lại khi mở bài)}';

    protected $description = 'Xóa cache AI Coach cũ (version < LOGIC_VERSION) để app dùng pipeline mới';

    public function handle(AiCoachService $coach): int
    {
        $version = AiCoachService::logicVersion();

        if ($this->option('all')) {
            $deleted = \App\Models\AttemptAiFeedback::query()->delete();
            $this->info("Đã xóa {$deleted} cache AI Coach. Logic version hiện tại: {$version}.");

            return self::SUCCESS;
        }

        $purged = $coach->purgeStaleCaches();
        $this->info("Đã xóa {$purged} cache cũ (version < {$version}).");
        $this->line('Mở lại AI Coach trên app — lần đầu sẽ tạo phân tích mới.');

        return self::SUCCESS;
    }
}
