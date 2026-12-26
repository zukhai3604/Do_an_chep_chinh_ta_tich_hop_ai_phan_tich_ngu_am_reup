<?php

namespace App\Console\Commands;

use App\Models\Audio;
use App\Services\Playlist\PlaylistService;
use Illuminate\Console\Command;

class SyncAudioDurations extends Command
{
    protected $signature = 'media:sync-audio-durations {--recalculate-playlists : Recalculate playlist totals after syncing} {--assign-duration-tags : Gán thẻ lọc Thời lượng cho mọi bài có duration}';

    protected $description = 'Backfill missing audio duration from synced transcript lines and optionally refresh playlist totals';

    public function handle(PlaylistService $playlistService, \App\Services\Audio\AudioDurationTagService $durationTagService): int
    {
        $updated = 0;
        $tagged = 0;

        Audio::query()
            ->where(function ($query) {
                $query->whereNull('duration')->orWhere('duration', '<=', 0);
            })
            ->whereNotNull('current_snapshot_id')
            ->each(function (Audio $audio) use (&$updated) {
                if ($audio->syncStoredDuration()) {
                    $updated++;
                    $this->line("  • {$audio->title}: {$audio->duration}s");
                }
            });

        $this->info("Synced {$updated} audio duration(s).");

        if ($this->option('assign-duration-tags')) {
            Audio::query()
                ->where('duration', '>', 0)
                ->each(function (Audio $audio) use ($durationTagService, &$tagged) {
                    if ($durationTagService->syncForAudio($audio)) {
                        $tagged++;
                    }
                });

            $this->info("Assigned duration filter tag on {$tagged} audio(s).");
        }

        if ($this->option('recalculate-playlists')) {
            $count = $playlistService->recalculateAllTotals();
            $this->info("Recalculated {$count} playlist(s).");
        }

        return self::SUCCESS;
    }
}
