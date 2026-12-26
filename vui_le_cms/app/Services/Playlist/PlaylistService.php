<?php

namespace App\Services\Playlist;

use App\Models\Playlist;
use App\Models\Audio;
use Illuminate\Support\Facades\DB;

class PlaylistService
{
    public function create(string $userId, array $data): Playlist
    {
        return Playlist::create([
            'user_id'    => $userId,
            'name'       => $data['name'],
            'description'=> $data['description'] ?? null,
            'is_public'  => $data['is_public'] ?? false,
            'visibility' => ($data['is_public'] ?? false) ? 'public' : 'private',
        ]);
    }

    public function update(Playlist $playlist, array $data): Playlist
    {

        if (isset($data['is_public'])) {
            $data['visibility'] = $data['is_public'] ? 'public' : 'private';
        }
        $playlist->update($data);
        return $playlist;
    }

    public function addAudio(Playlist $playlist, string $audioId): void
    {
        $this->attachAudios($playlist, [$audioId]);
    }


    public function attachAudios(Playlist $playlist, array $audioIds, ?string $addedBy = null): int
    {
        $audioIds = array_values(array_unique(array_filter($audioIds)));

        if ($audioIds === []) {
            return 0;
        }

        $existingIds = DB::table('playlist_audios')
            ->where('playlist_id', $playlist->id)
            ->pluck('audio_id')
            ->all();

        $newIds = array_values(array_diff($audioIds, $existingIds));

        if ($newIds === []) {
            return 0;
        }

        $maxOrder = (int) DB::table('playlist_audios')
            ->where('playlist_id', $playlist->id)
            ->max('order_index');

        $addedBy ??= auth()->id();
        $now = now();

        $rows = [];

        foreach ($newIds as $offset => $audioId) {
            $rows[] = [
                'playlist_id'  => $playlist->id,
                'audio_id'     => $audioId,
                'order_index'  => $maxOrder + $offset + 1,
                'added_by'     => $addedBy,
                'created_at'   => $now,
                'updated_at'   => $now,
            ];
        }

        DB::table('playlist_audios')->insert($rows);
        $this->recalculateTotals($playlist);

        return count($newIds);
    }

    public function removeAudio(Playlist $playlist, string $audioId): void
    {
        $playlist->audios()->detach($audioId);
        $this->recalculateTotals($playlist);
    }


    public function reorderAudios(Playlist $playlist, array $audioIds): void
    {
        foreach ($audioIds as $index => $audioId) {
            DB::table('playlist_audios')
                ->where('playlist_id', $playlist->id)
                ->where('audio_id', $audioId)
                ->update([
                    'order_index' => $index + 1,
                    'updated_at'  => now(),
                ]);
        }
    }


    public function normalizeOrderIndexes(Playlist $playlist): void
    {
        $audioIds = DB::table('playlist_audios')
            ->where('playlist_id', $playlist->id)
            ->orderBy('order_index')
            ->orderBy('created_at')
            ->pluck('audio_id')
            ->all();

        if ($audioIds === []) {
            return;
        }

        $hasZeroOrder = DB::table('playlist_audios')
            ->where('playlist_id', $playlist->id)
            ->where('order_index', '<=', 0)
            ->exists();

        $duplicateOrders = DB::table('playlist_audios')
            ->where('playlist_id', $playlist->id)
            ->select('order_index')
            ->groupBy('order_index')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasZeroOrder || $duplicateOrders) {
            $this->reorderAudios($playlist, $audioIds);
        }
    }


    public function recalculateTotals(Playlist $playlist): void
    {
        $lineDurationSubquery = DB::table('audio_lines')
            ->select('audio_snapshot_id', DB::raw('MAX(end_time_ms) as max_end_ms'))
            ->groupBy('audio_snapshot_id');

        $totals = DB::table('playlist_audios')
            ->join('audios', 'playlist_audios.audio_id', '=', 'audios.id')
            ->leftJoinSub($lineDurationSubquery, 'line_durations', function ($join) {
                $join->on('line_durations.audio_snapshot_id', '=', 'audios.current_snapshot_id');
            })
            ->where('playlist_audios.playlist_id', $playlist->id)
            ->whereNull('audios.deleted_at')
            ->selectRaw(<<<'SQL'
                COUNT(audios.id) as total_audios,
                COALESCE(SUM(
                    CASE
                        WHEN audios.duration IS NOT NULL AND audios.duration > 0 THEN audios.duration
                        WHEN line_durations.max_end_ms IS NOT NULL AND line_durations.max_end_ms > 0 THEN CEIL(line_durations.max_end_ms / 1000)
                        ELSE 0
                    END
                ), 0) as total_duration
            SQL)
            ->first();

        $playlist->update([
            'total_audios'   => (int) ($totals->total_audios ?? 0),
            'total_duration' => (int) ($totals->total_duration ?? 0),
        ]);
    }

    public function recalculateAllTotals(): int
    {
        $count = 0;

        Playlist::query()->each(function (Playlist $playlist) use (&$count) {
            $this->recalculateTotals($playlist);
            $count++;
        });

        return $count;
    }
}
