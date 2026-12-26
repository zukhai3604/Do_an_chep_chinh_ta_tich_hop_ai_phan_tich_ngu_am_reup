<?php

namespace App\Listeners;

use App\Events\SnapshotSwitched;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

use Illuminate\Support\Facades\Cache;
use App\Services\Audio\SnapshotCacheService;

final class SnapshotSwitchedListener
{

    public function __construct()
    {

    }


    public function handle(SnapshotSwitched $event): void
    {

        $cacheService = app(SnapshotCacheService::class);


        $cacheService->clearCache($event->snapshot);


        Cache::forget("audio_snapshot:{$event->audio->id}:current_snapshot");


        dispatch(fn () => $cacheService->warm($event->snapshot));
    }
}
