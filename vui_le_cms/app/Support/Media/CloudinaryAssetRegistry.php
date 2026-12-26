<?php

namespace App\Support\Media;

use App\Models\Audio;
use App\Models\AudioTag;
use App\Models\Banner;
use App\Models\Playlist;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class CloudinaryAssetRegistry
{

    public static function definitions(): array
    {
        return [
            [
                'label'      => 'Audio track',
                'model'      => Audio::class,
                'column'     => 'audio_public_id',
                'folder'     => CloudinaryFolder::AudioFile,
                'stable_key' => fn (Model $record) => (string) $record->getKey(),
            ],
            [
                'label'      => 'Audio thumbnail',
                'model'      => Audio::class,
                'column'     => 'thumbnail_public_id',
                'folder'     => CloudinaryFolder::AudioThumbnail,
                'stable_key' => fn (Model $record) => (string) $record->getKey(),
            ],
            [
                'label'      => 'Playlist cover',
                'model'      => Playlist::class,
                'column'     => 'cover_public_id',
                'folder'     => CloudinaryFolder::PlaylistCover,
                'stable_key' => fn (Model $record) => (string) $record->getKey(),
            ],
            [
                'label'      => 'Banner image',
                'model'      => Banner::class,
                'column'     => 'image_public_id',
                'folder'     => CloudinaryFolder::Banner,
                'stable_key' => fn (Model $record) => (string) $record->getKey(),
            ],
            [
                'label'      => 'User avatar',
                'model'      => User::class,
                'column'     => 'avatar_public_id',
                'folder'     => CloudinaryFolder::UserAvatar,
                'stable_key' => fn (Model $record) => (string) $record->getKey(),
            ],
            [
                'label'      => 'Explore topic cover',
                'model'      => \App\Models\AudioTopic::class,
                'column'     => 'cover_public_id',
                'folder'     => CloudinaryFolder::ExploreTopic,
                'stable_key' => fn (Model $record) => (string) $record->getKey(),
            ],
        ];
    }


    public static function folderMap(): array
    {
        return [
            'Audio MP3'           => 'vuile/audios/files/{audio-id}',
            'Audio thumbnail'     => 'vuile/audios/thumbnails/{audio-id}',
            'Banner carousel'     => 'vuile/marketing/banners/{banner-id}',
            'Explore topic cover' => 'vuile/topics/covers/{topic-id}',
            'Playlist cover'      => 'vuile/playlists/covers/{playlist-id}',
            'User avatar'         => 'vuile/users/avatars/{user-id}',
            'Google OAuth avatar' => 'vuile/users/oauth/{user-id}',
        ];
    }
}
