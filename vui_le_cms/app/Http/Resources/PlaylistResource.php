<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class PlaylistResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'cover_url' => $this->cover_url,
            'cover_public_id' => $this->cover_public_id,
            'cover_version' => null,
            'is_public' => $this->is_public,
            'visibility' => $this->visibility ?? 'private',
            'type' => $this->type ?? 'normal',
            'total_audios' => (int) ($this->audios_count ?? $this->total_audios ?? 0),
            'total_duration' => (int) ($this->total_duration ?? 0),
            'audios_count' => $this->whenCounted('audios'),
            'audios' => AudioResource::collection($this->whenLoaded('audios')),
            'created_at' => $this->date($this->created_at),
        ];
    }
}
