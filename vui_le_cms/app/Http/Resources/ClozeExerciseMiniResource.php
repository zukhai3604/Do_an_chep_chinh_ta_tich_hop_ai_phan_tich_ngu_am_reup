<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ClozeExerciseMiniResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'audio_id' => $this->audio_id,
            'title' => $this->relationLoaded('audio') ? $this->audio?->title : null,
            'audio' => $this->when(
                $this->relationLoaded('audio') && $this->audio,
                fn () => [
                    'id' => $this->audio->id,
                    'title' => $this->audio->title,
                    'thumbnail_url' => $this->audio->thumbnail_url,
                ],
            ),
            'created_at' => $this->date($this->created_at),
        ];

        return $this->filterFields($data, $request);
    }
}
