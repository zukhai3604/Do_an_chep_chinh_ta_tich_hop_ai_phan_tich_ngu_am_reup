<?php

namespace App\Support\Media;

enum CloudinaryFolder: string
{
    case AudioFile      = 'audio_file';
    case AudioThumbnail = 'audio_thumbnail';
    case ExploreTopic   = 'explore_topic';
    case PlaylistCover  = 'playlist_cover';
    case Banner         = 'banner';
    case UserAvatar     = 'user_avatar';
    case UserOauth      = 'user_oauth';

    public function label(): string
    {
        return match ($this) {
            self::AudioFile      => 'Audio track',
            self::AudioThumbnail => 'Audio thumbnail',
            self::ExploreTopic   => 'Explore topic cover',
            self::PlaylistCover  => 'Playlist cover',
            self::Banner         => 'Marketing banner',
            self::UserAvatar     => 'User avatar',
            self::UserOauth      => 'OAuth avatar',
        };
    }

    public function resourceType(): string
    {
        return $this === self::AudioFile ? 'video' : 'image';
    }

    public function configKey(): string
    {
        return $this->value;
    }
}
