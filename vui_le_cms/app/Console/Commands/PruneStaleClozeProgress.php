<?php

namespace App\Console\Commands;

use App\Models\UserClozeProgress;
use Illuminate\Console\Command;

class PruneStaleClozeProgress extends Command
{
    protected $signature = 'cloze:prune-progress {--days=180 : Delete abandoned drafts older than this many days}';

    protected $description = 'Prune abandoned cloze draft progress with no answers';

    public function handle(): int
    {
        $days = max(30, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = UserClozeProgress::query()
            ->where('updated_at', '<', $cutoff)
            ->where(function ($query) {
                $query
                    ->whereNull('draft_answers')
                    ->orWhere('draft_answers', '[]')
                    ->orWhere('draft_answers', '{}');
            })
            ->delete();

        $this->info("Pruned {$deleted} stale cloze progress row(s).");

        return self::SUCCESS;
    }
}
