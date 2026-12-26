<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Audio;
use Illuminate\Auth\Access\HandlesAuthorization;

class AudioPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return $user->isAdmin() || $user->isMod();
    }

    public function view(User $user, Audio $audio)
    {
        return $user->isAdmin() || $user->isMod();
    }

    public function create(User $user)
    {
        return $user->isAdmin() || $user->isMod();
    }

    public function update(User $user, Audio $audio)
    {
        if ($user->isAdmin() || $user->isMod()) {
            return true;
        }

        return $user->id === $audio->user_id && $audio->status === 'pending';
    }

    public function delete(User $user, Audio $audio)
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->id === $audio->user_id && $audio->status === 'pending';
    }

    public function restore(User $user, Audio $audio)
    {
        return $user->isAdmin();
    }

    public function forceDelete(User $user, Audio $audio)
    {
        return $user->isAdmin();
    }

    public function canInteract(?User $user, Audio $audio)
    {
        return (bool) $audio->is_enabled;
    }
}
