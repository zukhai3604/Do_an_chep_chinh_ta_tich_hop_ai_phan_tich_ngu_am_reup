<?php

namespace App\Policies;

use App\Models\User;
use App\Models\ClozeExercise;
use Illuminate\Auth\Access\HandlesAuthorization;

class ClozeExercisePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return $user->isAdmin() || $user->isMod();
    }

    public function view(User $user, ClozeExercise $exercise)
    {
        return $user->isAdmin() || $user->isMod();
    }

    public function create(User $user)
    {
        return $user->isAdmin() || $user->isMod();
    }

    public function update(User $user, ClozeExercise $exercise)
    {
        return $user->isAdmin() || $user->isMod();
    }

    public function delete(User $user, ClozeExercise $exercise)
    {
        return $user->isAdmin() || $user->isMod();
    }
}
