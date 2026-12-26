<?php

namespace App\Http\Resources\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StreakResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'current_streak' => $this->current_streak ?? 0,
            'longest_streak' => $this->longest_streak ?? 0,
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
        ];
    }
}
