<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class UserPolicy
{
    use HandlesAuthorization;

    public function update(User $currentUser, User $targetUser): bool
    {
        if ($currentUser->isAdmin()) {
            return true;
        }

        if ($currentUser->id !== $targetUser->id) {
            return false;
        }

        if (request()->hasAny(['roles', 'permissions', 'role', 'permission_ids'])) {
            return false;
        }

        return true;
    }

    public function assignRole(User $currentUser, User $targetUser): bool
    {
        return $currentUser->isAdmin();
    }

    public function assignPermission(User $currentUser, User $targetUser): bool
    {
        return $currentUser->isAdmin();
    }
}
