<?php

namespace App\Services\Audio;

use App\Models\AudioSnapshot;
use App\Models\AudioLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SnapshotCloner
{
    public function cloneToDraft(AudioSnapshot $sourceSnapshot): AudioSnapshot
    {
        return DB::transaction(function () use ($sourceSnapshot) {
            $audio = $sourceSnapshot->audio;

            $nextVersion = ($audio->snapshots()->max('version') ?? 0) + 1;

            $draft = AudioSnapshot::create([
                'audio_id' => $audio->id,
                'transcript_text' => $sourceSnapshot->transcript_text,
                'tokens' => $sourceSnapshot->tokens,
                'version' => $nextVersion,
                'parent_snapshot_id' => $sourceSnapshot->id,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ]);

            $lines = $sourceSnapshot->lines;
            if ($lines->isNotEmpty()) {
                $linesData = $lines->map(function ($line) use ($draft, $nextVersion) {
                    return [
                        'id' => (string) Str::uuid(),
                        'audio_snapshot_id' => $draft->id,
                        'snapshot_version' => $nextVersion,
                        'start_time_ms' => $line->start_time_ms,
                        'end_time_ms' => $line->end_time_ms,
                        'text' => $line->text,
                        'order_index' => $line->order_index,
                        'start_index' => $line->start_index,
                        'end_index' => $line->end_index,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                })->toArray();

                AudioLine::insert($linesData);
            }

            $clozes = $sourceSnapshot->clozeExercises;
            if ($clozes->isNotEmpty()) {
                foreach ($clozes as $cloze) {
                    \App\Models\ClozeExercise::create([
                        'audio_id' => $audio->id,
                        'audio_snapshot_id' => $draft->id,
                        'frozen_tokens' => $cloze->frozen_tokens,
                        'masked_text' => $cloze->masked_text,
                        'blank_map' => $cloze->blank_map,
                        'snapshot_version' => $nextVersion,
                        'creator_id' => auth()->id() ?? $cloze->creator_id,
                    ]);
                }
            }

            return $draft;
        });
    }
}
