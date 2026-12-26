<?php

return [

    'online_window_minutes' => (int) env('PRESENCE_ONLINE_WINDOW', 5),


    'touch_throttle_seconds' => (int) env('PRESENCE_TOUCH_THROTTLE', 90),


    'dashboard_list_limit' => (int) env('PRESENCE_DASHBOARD_LIMIT', 30),
];
