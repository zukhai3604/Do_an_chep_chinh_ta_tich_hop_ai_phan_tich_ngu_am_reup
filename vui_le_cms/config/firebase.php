<?php

$credentials = env('FIREBASE_CREDENTIALS');

if (is_string($credentials) && $credentials !== '') {
    $isAbsolute = str_starts_with($credentials, '/')
        || preg_match('/^[A-Za-z]:[\\\\\\/]/', $credentials) === 1;

    if (! $isAbsolute) {
        $credentials = base_path($credentials);
    }
} else {
    $credentials = null;
}

return [
    'enabled' => env('FIREBASE_ENABLED', false),
    'project_id' => env('FIREBASE_PROJECT_ID'),
    'credentials' => $credentials,
];
