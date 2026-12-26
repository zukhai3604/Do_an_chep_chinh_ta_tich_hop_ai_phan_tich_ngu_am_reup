<?php

namespace App\Services\Cloze;

use App\Models\Audio;
use App\Models\ClozeExercise;
use App\Models\UserClozeProgress;

final class ClozeExerciseResolver
{
    public function resolve(?string $userId, string $id): string
    {
        $exercise = ClozeExercise::query()->where('id', $id)->first();
        if ($exercise) {
            return $exercise->id;
        }

        $audio = Audio::query()->find($id);
        if ($audio) {
            if ($userId !== null && ($pinned = $this->findPinnedDraftExercise($userId, $audio))) {
                return $pinned->id;
            }

            $snapshot = $audio->resolvedSnapshot();
            if ($snapshot) {
                $snapshotExercise = ClozeExercise::query()
                    ->where('audio_snapshot_id', $snapshot->id)
                    ->first();
                if ($snapshotExercise) {
                    return $snapshotExercise->id;
                }
            }
        }

        $fallbackExercise = ClozeExercise::query()->where('audio_id', $id)->first();
        if ($fallbackExercise) {
            return $fallbackExercise->id;
        }

        throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException("Bài tập điền từ này chưa được thiết kế hoặc không tồn tại.");
    }

    public function findPinnedDraftExercise(string $userId, Audio $audio): ?ClozeExercise
    {
        $progressRows = UserClozeProgress::query()
            ->where('user_id', $userId)
            ->whereHas('exercise', fn ($query) => $query->where('audio_id', $audio->id))
            ->with(['exercise.audioSnapshot'])
            ->orderByDesc('updated_at')
            ->get();

        foreach ($progressRows as $progress) {
            if ($this->hasActiveDraft($progress) && $progress->exercise instanceof ClozeExercise) {
                return $progress->exercise;
            }
        }

        return null;
    }

    public function clearDraftsForAudio(string $userId, string $audioId): int
    {
        return UserClozeProgress::query()
            ->where('user_id', $userId)
            ->whereHas('exercise', fn ($query) => $query->where('audio_id', $audioId))
            ->delete();
    }

    private function hasActiveDraft(UserClozeProgress $progress): bool
    {
        if ((int) ($progress->current_blank_index ?? 0) > 0) {
            return true;
        }

        $answers = $progress->draft_answers;
        if (! is_array($answers) || $answers === []) {
            return false;
        }

        foreach ($answers as $value) {
            if (is_string($value) && trim($value) !== '') {
                return true;
            }
            if ($value !== null && $value !== '') {
                return true;
            }
        }

        return false;
    }
}
