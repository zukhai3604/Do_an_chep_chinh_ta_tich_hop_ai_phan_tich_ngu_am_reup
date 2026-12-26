<?php

namespace App\Observers;

use App\Models\AudioLine;
use App\Models\Audio;

class AudioLineObserver
{

    public function created(AudioLine $line): void
    {
        if ($line->audioSnapshot) {
            $line->audioSnapshot->clearCache();
            if ($line->audioSnapshot->audio_id) {
                $this->notifyUser($line->audioSnapshot->audio_id);
            }
        }
    }


    public function updated(AudioLine $line): void
    {
        if ($line->audioSnapshot) {
            $line->audioSnapshot->clearCache();
        }
    }


    public function deleted(AudioLine $line): void
    {
        if ($line->audioSnapshot) {
            $line->audioSnapshot->clearCache();
        }
    }


    protected function notifyUser(string $audioId): void
    {
        $audio = Audio::find($audioId);

        if ($audio && $audio->user_id) {
            $user = \App\Models\User::find($audio->user_id);
            if ($user) {
                \Filament\Notifications\Notification::make()
                    ->title('Cập nhật Audio Sync')
                    ->body('Dữ liệu đồng bộ cho bài nghe "' . $audio->title . '" đã được cập nhật.')
                    ->info()
                    ->sendToDatabase($user);
            }
        }
    }
}
