<?php

namespace App\Services\Cloze;

use App\Models\ClozeAttempt;
use App\Models\UserClozeProgress;
use Illuminate\Support\Collection;

use App\Support\Cloze\ClozeLevel;

class AudioClozeActivityService
{
    public const PREVIEW_LIMIT = 6;

    public const MODAL_LIMIT = 100;

    public function forAudio(string $audioId, int $limit = 15): Collection
    {
        return $this->completedForAudio($audioId, $limit)
            ->concat($this->draftsForAudio($audioId, $limit))
            ->sortByDesc(fn (array $item) => $item['occurred_at']?->getTimestamp() ?? 0)
            ->take($limit)
            ->values();
    }

    public function completedForAudio(string $audioId, ?int $limit = 15): Collection
    {
        $query = ClozeAttempt::query()
            ->whereHas('exercise', fn ($q) => $q->where('audio_id', $audioId))
            ->with('user')
            ->orderByDesc('completed_at')
            ->orderByDesc('created_at');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get()
            ->map(fn (ClozeAttempt $attempt) => [
                'kind' => 'completed',
                'id' => $attempt->id,
                'user' => $attempt->user,
                'level' => ClozeLevel::normalize($attempt->level),
                'status_label' => 'Hoàn thành',
                'status_badge' => 'cms-badge--success',
                'accuracy' => (float) ($attempt->accuracy_score ?? 0),
                'correct_words' => $attempt->correct_words,
                'total_words' => $attempt->total_words,
                'answered_count' => null,
                'occurred_at' => $attempt->completed_at ?? $attempt->created_at,
            ])
            ->values();
    }

    public function draftsForAudio(string $audioId, ?int $limit = 15): Collection
    {
        $items = UserClozeProgress::query()
            ->whereHas('exercise', fn ($q) => $q->where('audio_id', $audioId))
            ->with(['user', 'exercise'])
            ->orderByDesc('updated_at')
            ->get()
            ->filter(fn (UserClozeProgress $progress) => $this->draftHasAnswers($progress))
            ->map(fn (UserClozeProgress $draft) => [
                'kind' => 'draft',
                'id' => $draft->id,
                'user' => $draft->user,
                'level' => ClozeLevel::normalize($draft->level),
                'status_label' => 'Đang làm dở',
                'status_badge' => 'cms-badge--info',
                'accuracy' => null,
                'correct_words' => null,
                'total_words' => null,
                'answered_count' => $this->countDraftAnswers($draft),
                'occurred_at' => $draft->updated_at ?? $draft->started_at,
            ]);

        if ($limit !== null) {
            $items = $items->take($limit);
        }

        return $items->values();
    }

    public function countCompletedForAudio(string $audioId): int
    {
        return ClozeAttempt::query()
            ->whereHas('exercise', fn ($q) => $q->where('audio_id', $audioId))
            ->count();
    }

    public function countDraftsForAudio(string $audioId): int
    {
        return UserClozeProgress::query()
            ->whereHas('exercise', fn ($q) => $q->where('audio_id', $audioId))
            ->get()
            ->filter(fn (UserClozeProgress $progress) => $this->draftHasAnswers($progress))
            ->count();
    }

    public function countDraftsForUser(string $userId): int
    {
        return $this->draftsForUser($userId)->count();
    }


    public function draftsForUser(string $userId, ?int $limit = null): Collection
    {
        $items = UserClozeProgress::query()
            ->where('user_id', $userId)
            ->with(['exercise.audio'])
            ->orderByDesc('updated_at')
            ->get()
            ->filter(fn (UserClozeProgress $progress) => $this->draftHasAnswers($progress));

        if ($limit !== null) {
            $items = $items->take($limit);
        }

        return $items->values();
    }

    public function countForAudio(string $audioId): int
    {
        return $this->countCompletedForAudio($audioId) + $this->countDraftsForAudio($audioId);
    }

    private function draftHasAnswers(UserClozeProgress $progress): bool
    {
        return $this->countDraftAnswers($progress) > 0;
    }

    private function countDraftAnswers(UserClozeProgress $progress): int
    {
        $answers = $progress->draft_answers ?? [];
        if (! is_array($answers)) {
            return 0;
        }

        return collect($answers)
            ->filter(fn ($value) => trim((string) $value) !== '')
            ->count();
    }
}
