<?php

namespace App\Listeners;

use App\Events\AudioViewed;
use App\Events\AudioPlayed;
use App\Events\ClozeAttemptSubmitted;
use App\Models\Audio;
use App\Services\Audio\AudioCmsStatsService;
use Illuminate\Support\Facades\Config;

class UpdateAudioAnalytics
{

    public function handleAudioViewed(AudioViewed $event): void
    {
        $event->audio->increment('total_views');
        AudioCmsStatsService::flushHeroCache($event->audio->id);
    }


    public function handleAudioPlayed(AudioPlayed $event): void
    {
        $event->audio->increment('total_plays');
        AudioCmsStatsService::flushHeroCache($event->audio->id);
    }


    public function handleClozeAttemptSubmitted(ClozeAttemptSubmitted $event): void
    {
        $attempt = $event->attempt;


        $snapshot = $attempt->audioSnapshot;
        if (!$snapshot) return;

        $audio = Audio::find($snapshot->audio_id);
        if (!$audio) return;


        $threshold = Config::get('learning.cloze.completion_threshold', 80);

        if ($attempt->accuracy_score >= $threshold) {
            $audio->increment('total_completions');
        }

        AudioCmsStatsService::flushHeroCache($audio->id);
    }
}
