<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ClozeAttemptResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'accuracy_score' => (float) $this->accuracy_score,
            'total_words' => (int) $this->total_words,
            'correct_words' => (int) $this->correct_words,
            'wrong_indexes' => $this->wrong_indexes,
            'answers_json' => $this->answers_json,
            'level' => $this->level,
            'completed_at' => $this->date($this->completed_at),

            'exercise' => $this->whenLoaded('exercise', fn() => new ClozeExerciseMiniResource($this->exercise)),
            'user' => $this->whenLoaded('user', fn() => new UserResource($this->user)),

            'created_at' => $this->date($this->created_at),
        ];

        return $this->filterFields($data, $request);
    }
}
