<?php

namespace App\Console\Commands;

use App\Models\Audio;
use App\Services\Cloze\ClozeBlankStatsRecorder;
use Illuminate\Console\Command;

class RebuildClozeBlankStats extends Command
{
    protected $signature = 'cloze:rebuild-blank-stats
                            {--audio= : Audio UUID to rebuild (defaults to all audios with attempts)}';

    protected $description = 'Rebuild cloze blank statistics from submitted attempts';

    public function handle(ClozeBlankStatsRecorder $recorder): int
    {
        $audioId = $this->option('audio');

        if ($audioId) {
            $audio = Audio::query()->find($audioId);
            if (! $audio) {
                $this->error("Audio not found: {$audioId}");

                return self::FAILURE;
            }

            $count = $recorder->rebuildForAudio($audioId);
            $this->info("✅ Rebuilt blank stats for \"{$audio->title}\": {$count} attempts processed.");

            return self::SUCCESS;
        }

        $this->info('Rebuilding cloze blank stats for all audios...');

        $total = 0;
        Audio::query()
            ->whereHas('clozeExercises', fn ($query) => $query->whereHas('attempts'))
            ->orderBy('title')
            ->each(function (Audio $audio) use ($recorder, &$total): void {
                $count = $recorder->rebuildForAudio($audio->id);
                if ($count > 0) {
                    $this->line("  • {$audio->title}: {$count} attempts");
                    $total += $count;
                }
            });

        $this->info("✅ Done. {$total} attempts processed.");

        return self::SUCCESS;
    }
}
