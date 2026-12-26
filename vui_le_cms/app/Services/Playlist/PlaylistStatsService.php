<?php

namespace App\Services\Playlist;

use App\Models\Playlist;
use Illuminate\Support\Facades\DB;

class PlaylistStatsService
{

    public function forPlaylist(?Playlist $playlist): array
    {
        if ($playlist === null) {
            return [
                'total_audios' => 0,
                'total_duration' => 0,
                'total_views' => 0,
                'total_plays' => 0,
            ];
        }

        $listenerStats = DB::table('user_playlist_histories')
            ->where('playlist_id', $playlist->id)
            ->selectRaw('COALESCE(SUM(play_count), 0) as total_plays')
            ->first();

        return [
            'total_audios' => (int) ($playlist->total_audios ?? 0),
            'total_duration' => (int) ($playlist->total_duration ?? 0),
            'total_views' => (int) ($playlist->total_views ?? 0),
            'total_plays' => (int) ($listenerStats->total_plays ?? 0),
        ];
    }
}
