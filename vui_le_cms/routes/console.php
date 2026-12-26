<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('ai-coach:archive-old')->weeklyOn(0, '03:30');
Schedule::command('cloze:prune-progress')->weeklyOn(0, '04:00');
Schedule::command('streak:expire-inactive')
    ->dailyAt(config('streak.expire_at', '00:05'))
    ->timezone(config('streak.expire_timezone', config('app.timezone')));
