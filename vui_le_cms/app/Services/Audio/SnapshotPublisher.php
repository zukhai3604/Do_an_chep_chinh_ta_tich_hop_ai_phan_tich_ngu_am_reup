<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\AudioSnapshot;
use App\Events\SnapshotPublished;
use App\Events\SnapshotSwitched;
use Illuminate\Support\Facades\DB;

final class SnapshotPublisher
{
    public function generateDraft(Audio $audio, string $sourceText, array $tokens): AudioSnapshot
    {
        return DB::transaction(function () use ($audio, $sourceText, $tokens) {
            $audioLocked = Audio::where('id', $audio->id)
                ->lockForUpdate()
                ->first();

            $previousSnapshot = app(SnapshotResolver::class)->resolve($audioLocked);

            $snapshot = AudioSnapshot::create([
                'audio_id' => $audioLocked->id,
                'transcript_text' => $sourceText,
                'tokens' => $tokens,
                'version' => ($audioLocked->snapshots()->max('version') ?? 0) + 1,
                'parent_snapshot_id' => $previousSnapshot?->id,
                'status' => 'draft',
                'is_verified' => false,
                'created_by' => auth()->id(),
            ]);

            return $snapshot;
        });
    }

    public function stageToPendingPublish(AudioSnapshot $snapshot): void
    {
        if ($snapshot->status === 'published') {
            return;
        }

        $snapshot->update(['status' => 'pending_publish']);
    }

    public function promoteToPublished(AudioSnapshot $snapshot): void
    {
        if ($snapshot->status === 'published') {
            return;
        }

        DB::transaction(function () use ($snapshot) {
            $audio = Audio::where('id', $snapshot->audio_id)->lockForUpdate()->first();

            AudioSnapshot::where('audio_id', $audio->id)
                ->where('id', '!=', $snapshot->id)
                ->whereIn('status', ['published', 'pending_publish'])
                ->update(['status' => 'archived']);

            $snapshot->update([
                'status' => 'published',
                'published_by' => auth()->id(),
                'published_at' => now(),
            ]);

            $audio->update([
                'current_snapshot_id' => $snapshot->id,
            ]);

            DB::afterCommit(fn() => event(new SnapshotSwitched($audio, $snapshot)));
        });
    }
}
