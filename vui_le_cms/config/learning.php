<?php

return [


    'cloze' => [

        'completion_threshold' => 80,


        'insight_lookback_days' => 30,
        'difficulty_min_attempts' => 5,


        'difficulty_weights' => [
            'accuracy' => 60,
            'fail'     => 25,
            'retry'    => 15,
        ],
    ],
];
