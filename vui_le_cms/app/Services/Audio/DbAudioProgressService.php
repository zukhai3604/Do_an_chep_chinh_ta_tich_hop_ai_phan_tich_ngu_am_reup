<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\UserAudioProgress;
use Illuminate\Support\Facades\DB;

class DbAudioProgressService
{
    public function updateProgress(string $userId, Audio $audio, int $positionMs): UserAudioProgress
    {
        return DB::transaction(function () use ($userId, $audio, $positionMs) {
            $progress = UserAudioProgress::where('user_id', $userId)
                ->where('audio_id', $audio->id)
                ->lockForUpdate()
                ->first();

            if (!$progress) {
                $progress = new UserAudioProgress([
                    'user_id' => $userId,
                    'audio_id' => $audio->id,
                ]);
            }

            $progress->last_position_ms = max($positionMs, $progress->last_position_ms ?? 0);
            $progress->save();

            return $progress;
        });
    }

    public function getProgress(string $userId, string $audioId): array
    {
        $record = UserAudioProgress::where('user_id', $userId)
            ->where('audio_id', $audioId)
            ->first();

        if (!$record) {
            return ['last_position_ms' => 0];
        }

        return [
            'last_position_ms' => (int) $record->last_position_ms,
        ];
    }
}
