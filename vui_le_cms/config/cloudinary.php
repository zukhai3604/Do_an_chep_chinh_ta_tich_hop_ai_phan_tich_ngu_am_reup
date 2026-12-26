<?php


return [


    'notification_url' => env('CLOUDINARY_NOTIFICATION_URL'),
    'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
    'api_key' => env('CLOUDINARY_API_KEY'),
    'api_secret' => env('CLOUDINARY_API_SECRET'),


    'cloud_url' => env('CLOUDINARY_URL', 'cloudinary://'.env('CLOUDINARY_API_KEY').':'.env('CLOUDINARY_API_SECRET').'@'.env('CLOUDINARY_CLOUD_NAME')),


    'presets' => [
        'audio' => env('CLOUDINARY_UPLOAD_AUDIO_PRESET', 'vuile_audio'),
        'image' => env('CLOUDINARY_UPLOAD_IMAGE_PRESET', 'vuile_image'),
    ],


    'folders' => [
        'root'             => env('CLOUDINARY_FOLDER_ROOT', 'vuile'),
        'audio_file'       => 'audios/files',
        'audio_thumbnail'  => 'audios/thumbnails',
        'explore_topic'    => 'topics/covers',
        'playlist_cover'   => 'playlists/covers',
        'banner'           => 'marketing/banners',
        'user_avatar'      => 'users/avatars',
        'user_oauth'       => 'users/oauth',
    ],


    'upload_preset' => env('CLOUDINARY_UPLOAD_PRESET'),


    'upload_route' => env('CLOUDINARY_UPLOAD_ROUTE'),


    'upload_action' => env('CLOUDINARY_UPLOAD_ACTION'),
];
