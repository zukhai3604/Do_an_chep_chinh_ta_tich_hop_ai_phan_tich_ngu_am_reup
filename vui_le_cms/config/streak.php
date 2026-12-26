<?php

return [


    'expire_timezone' => env('STREAK_EXPIRE_TIMEZONE', env('APP_TIMEZONE', 'Asia/Ho_Chi_Minh')),


    'expire_at' => env('STREAK_EXPIRE_AT', '23:59'),


    'min_listening_minutes' => (int) env('STREAK_MIN_LISTENING_MINUTES', 15),

];
