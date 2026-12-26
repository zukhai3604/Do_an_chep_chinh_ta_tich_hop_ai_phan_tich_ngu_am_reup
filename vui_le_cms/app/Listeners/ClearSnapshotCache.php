<?php

namespace App\Listeners;

use App\Events\SnapshotPublished;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class ClearSnapshotCache
{

    public function __construct()
    {

    }


    public function handle(SnapshotPublished $event): void
    {
        $snapshot = $event->snapshot;
        $snapshot->clearCache();


        $snapshot->getCachedMeta();
        $snapshot->getCachedTokens();
        $snapshot->getCachedLines();
    }
}
