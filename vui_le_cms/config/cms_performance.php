<?php

return [


    'user_dashboard_cache_seconds' => (int) env('CMS_USER_DASHBOARD_CACHE', 300),


    'widget_poll_interval' => match ((string) env('CMS_WIDGET_POLL_SECONDS', '120')) {
        '0' => null,
        default => ((string) env('CMS_WIDGET_POLL_SECONDS', '120')) . 's',
    },


    'user_dashboard_playlist_limit' => 20,

];
