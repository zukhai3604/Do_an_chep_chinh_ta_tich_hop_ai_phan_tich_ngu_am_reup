<?php

namespace App\Listeners;

use App\Events\AudioPlayed;
use App\Events\ClozeAttemptSubmitted;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserLearningHistorySubscriber
{

    public function handleAudioPlayed(AudioPlayed $event): void
    {
        $userId = $event->userId;
        $audioId = $event->audio->id;


        if (empty($userId)) {
            return;
        }

        \App\Filament\Support\CmsUserDashboardCache::forget($userId);

        try {
            $now = now();


            DB::table('user_learning_histories')->upsert(
                [
                    [
                        'user_id'            => $userId,
                        'audio_id'           => $audioId,
                        'last_listened_at'   => $now,
                        'last_interacted_at' => $now,
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ]
                ],
                ['user_id', 'audio_id'],
                ['last_listened_at', 'last_interacted_at', 'updated_at']
            );
        } catch (\Throwable $e) {
            Log::error('Failed to update user learning history on audio play', [
                'user_id'  => $userId,
                'audio_id' => $audioId,
                'error'    => $e->getMessage(),
            ]);
        }
    }


    public function handleClozeAttemptSubmitted(ClozeAttemptSubmitted $event): void
    {
        $attempt = $event->attempt;
        $userId = $attempt->user_id;

        \App\Filament\Support\CmsUserDashboardCache::forget($userId);

        try {

            $audioId = $attempt->audioSnapshot?->audio_id
                ?? $attempt->exercise?->audio_id;

            if (empty($audioId)) {
                Log::warning('Could not resolve audio context from ClozeAttempt for history logging', [
                    'attempt_id' => $attempt->id,
                ]);
                return;
            }

            $now = now();


            DB::table('user_learning_histories')->upsert(
                [
                    [
                        'user_id'            => $userId,
                        'audio_id'           => $audioId,
                        'last_attempted_at'  => $now,
                        'last_interacted_at' => $now,
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ]
                ],
                ['user_id', 'audio_id'],
                ['last_attempted_at', 'last_interacted_at', 'updated_at']
            );
        } catch (\Throwable $e) {
            Log::error('Failed to update user learning history on cloze submission', [
                'attempt_id' => $attempt->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }


    public function subscribe(Dispatcher $events): array
    {
        return [
            AudioPlayed::class           => 'handleAudioPlayed',
            ClozeAttemptSubmitted::class => 'handleClozeAttemptSubmitted',
        ];
    }
}
