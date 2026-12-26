<?php

namespace App\Services\User;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Services\Media\CloudinaryMediaService;
use App\Support\Media\CloudinaryFolder;

class UserService
{
    protected CloudinaryMediaService $mediaService;

    public function __construct(CloudinaryMediaService $mediaService)
    {
        $this->mediaService = $mediaService;
    }

    public function updateProfile(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $updateData = collect($data)->only([
                'name', 'username', 'phone', 'birth_date', 'gender'
            ])->all();

            $oldAvatarPublicId = $user->avatar_public_id;


            if (!empty($data['avatar_public_id'])) {
                $updateData['avatar_public_id'] = $this->mediaService->ensureStandardPath(
                    $data['avatar_public_id'],
                    CloudinaryFolder::UserAvatar,
                    (string) $user->getKey(),
                    'image'
                );

                $this->mediaService->purgeIfReplaced($oldAvatarPublicId, $updateData['avatar_public_id'], 'image');
            }

            elseif (isset($data['avatar']) && $data['avatar'] instanceof \Illuminate\Http\UploadedFile) {
                $upload = $this->mediaService->uploadUserAvatar($data['avatar'], (string) $user->getKey());

                $updateData['avatar_public_id'] = $this->mediaService->ensureStandardPath(
                    $upload['public_id'],
                    CloudinaryFolder::UserAvatar,
                    (string) $user->getKey(),
                    'image'
                );

                $this->mediaService->purgeIfReplaced($oldAvatarPublicId, $updateData['avatar_public_id'], 'image');
            }

            $user->update($updateData);

            $user->refresh();
            if ($user->avatar_public_id && $user->phone && $user->birth_date && $user->gender) {
                $user->update(['profile_completed' => true]);
            }

            \App\Events\InvalidateCacheEvent::dispatch('user');

            return $user;
        });
    }
}
