<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ClozeProgressResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        $exercise = $this->exercise;
        $isOutdated = false;
        $newExerciseId = null;

        if ($exercise) {
            $audio = $exercise->audio;
            if ($audio) {
                $currentSnapshot = $audio->resolvedSnapshot();
                if ($currentSnapshot && $currentSnapshot->id !== $exercise->audio_snapshot_id) {
                    $currentExercise = \App\Models\ClozeExercise::where('audio_snapshot_id', $currentSnapshot->id)->first();
                    if ($currentExercise && $currentExercise->id !== $this->exercise_id) {
                        $isOutdated = true;
                        $newExerciseId = $currentExercise->id;
                    }
                }
            }
        }

        $data = [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'exercise_id' => $this->exercise_id,
            'draft_answers' => $this->draft_answers ?? [],
            'level' => $this->level,
            'current_blank_index' => (int) $this->current_blank_index,
            'started_at' => $this->date($this->started_at),
            'updated_at' => $this->date($this->updated_at),

            'is_outdated' => $isOutdated,
            'new_exercise_id' => $newExerciseId,

            'exercise' => $this->whenLoaded('exercise', fn() => new ClozeExerciseMiniResource($this->exercise)),
            'user' => $this->whenLoaded('user', fn() => new UserResource($this->user)),

            'created_at' => $this->date($this->created_at),
        ];

        return $this->filterFields($data, $request);
    }
}
