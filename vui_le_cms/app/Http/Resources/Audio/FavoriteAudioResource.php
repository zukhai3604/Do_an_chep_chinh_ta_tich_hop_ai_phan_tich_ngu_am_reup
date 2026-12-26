<?php

namespace App\Http\Resources\Audio;

use App\Http\Resources\AudioResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FavoriteAudioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = (new AudioResource($this->resource))->toArray($request);

        $data['favorited_at'] = $this->whenPivotLoaded('user_favorite_audios', function () {
            return $this->pivot->created_at?->toIso8601String();
        });

        return $data;
    }
}
