<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;


class FavoriteService
{

    public function addFavorite(User $user, string $audioId): void
    {
        $audio = Audio::findOrFail($audioId);
        $user->favoriteAudios()->syncWithoutDetaching([$audio->id]);
    }


    public function removeFavorite(User $user, string $audioId): void
    {
        $user->favoriteAudios()->detach($audioId);
    }


    public function getFavorites(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return $user->favoriteAudios()
            ->where('status', 'approved')
            ->orderByPivot('created_at', 'desc')
            ->paginate($perPage);
    }
}
