<?php

namespace App\Console\Commands;

use App\Models\AttemptAiFeedback;
use Illuminate\Console\Command;

class ArchiveOldAiFeedbacks extends Command
{
    protected $signature = 'ai-coach:archive-old {--days=90 : Delete feedback rows older than this many days}';

    protected $description = 'Remove stale attempt AI feedback cache rows to keep the table lean';

    public function handle(): int
    {
        $days = max(30, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = AttemptAiFeedback::query()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info("Archived {$deleted} AI feedback row(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
