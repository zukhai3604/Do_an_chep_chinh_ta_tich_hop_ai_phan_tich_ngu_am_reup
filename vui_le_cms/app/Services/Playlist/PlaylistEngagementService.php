<?php

namespace App\Services\Playlist;

use Illuminate\Support\Facades\DB;

class PlaylistEngagementService
{

    public function recordListen(string $userId, string $playlistId, string $audioId): void
    {
        $belongsToPlaylist = DB::table('playlist_audios')
            ->where('playlist_id', $playlistId)
            ->where('audio_id', $audioId)
            ->exists();

        if (! $belongsToPlaylist) {
            return;
        }

        $now = now();

        $existing = DB::table('user_playlist_histories')
            ->where('user_id', $userId)
            ->where('playlist_id', $playlistId)
            ->first();

        if ($existing) {
            DB::table('user_playlist_histories')
                ->where('user_id', $userId)
                ->where('playlist_id', $playlistId)
                ->update([
                    'play_count' => (int) $existing->play_count + 1,
                    'last_listened_at' => $now,
                    'updated_at' => $now,
                ]);

            return;
        }

        DB::table('user_playlist_histories')->insert([
            'user_id' => $userId,
            'playlist_id' => $playlistId,
            'play_count' => 1,
            'first_listened_at' => $now,
            'last_listened_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
