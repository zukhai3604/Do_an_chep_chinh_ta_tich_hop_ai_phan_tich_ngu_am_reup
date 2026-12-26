<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\AudioTag;


class AudioDurationTagService
{
    public function syncForAudio(Audio $audio): bool
    {
        $seconds = $audio->resolveDurationSeconds();
        $durationTag = AudioTag::findActiveDurationTagForSeconds($seconds);

        $tagIds = $audio->audioTags()
            ->where('audio_tags.type', '!=', AudioTag::TYPE_DURATION)
            ->pluck('audio_tags.id')
            ->all();

        if ($durationTag !== null) {
            $tagIds[] = $durationTag->id;
        }

        $audio->audioTags()->sync($tagIds);

        return $durationTag !== null;
    }
}
