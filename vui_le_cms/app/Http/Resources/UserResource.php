<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class UserResource extends BaseResource
{

    private ?array $clozeStatsCache = null;

    protected array $allowedIncludes = [
        'roles'
    ];

    protected array $allowedFields = [
        'id',
        'name',
        'username',
        'email',
        'avatar_url',
        'avatar_public_id',
        'avatar_version',
        'status',
        'phone',
        'birth_date',
        'gender',
        'profile_completed',
        'created_at'
    ];

    public function toArray(Request $request): array
    {

        $finalAvatarUrl = $this->avatar_url ?: null;

        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->when(
                auth()->id() === $this->id,
                $this->email
            ),
            'avatar_url' => $finalAvatarUrl,
            'avatar_public_id' => $this->avatar_public_id,
            'avatar_version' => null,
            'status' => $this->status,
            'phone' => $this->phone,
            'birth_date' => $this->birth_date,
            'gender' => $this->gender === 'male' ? 'nam' : ($this->gender === 'female' ? 'nữ' : $this->gender),
            'profile_completed' => (bool) $this->profile_completed,
            'current_streak' => $this->relationLoaded('streak') && $this->streak ? (int) $this->streak->current_streak : 0,
            'longest_streak' => $this->relationLoaded('streak') && $this->streak ? (int) $this->streak->longest_streak : 0,
            'total_submitted_exercises' => (int) ($this->clozeStats()['submitted'] ?? 0),
            'total_listening_exercises' => $this->listeningExerciseCount(),
            'accuracy_score' => round((float) ($this->clozeStats()['accuracy'] ?? 0), 1),
            'roles' => $this->whenLoaded('roles', fn() =>
                $this->roles->pluck('name')
            ),
            'uses_google_auth' => $this->when(
                auth()->id() === $this->id,
                $this->usesGoogleAuth(),
            ),
            'push_notifications_enabled' => $this->when(
                auth()->id() === $this->id,
                $this->push_notifications_enabled !== false,
            ),
            'email_verified_at' => $this->when(
                auth()->id() === $this->id,
                $this->date($this->email_verified_at),
            ),
            'email_verified' => $this->when(
                auth()->id() === $this->id,
                $this->hasVerifiedEmail(),
            ),

            'created_at' => $this->date($this->created_at),
        ];

        return $this->filterFields($data, $request);
    }


    private function clozeStats(): array
    {
        if (isset($this->clozeStatsCache)) {
            return $this->clozeStatsCache;
        }

        $row = $this->clozeAttempts()
            ->selectRaw('COUNT(DISTINCT cloze_exercise_id) as submitted, AVG(CASE WHEN completed_at IS NOT NULL THEN accuracy_score END) as accuracy')
            ->first();

        return $this->clozeStatsCache = [
            'submitted' => (int) ($row->submitted ?? 0),
            'accuracy'  => $row->accuracy !== null ? (float) $row->accuracy : null,
        ];
    }

    private function listeningExerciseCount(): int
    {
        return (int) $this->audioProgress()->distinct()->count('audio_id');
    }
}
