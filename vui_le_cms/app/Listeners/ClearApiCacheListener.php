<?php

namespace App\Listeners;

use App\Events\InvalidateCacheEvent;
use App\Http\Cache\ApiCache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class ClearApiCacheListener implements ShouldQueue
{
    use InteractsWithQueue;


    public $queue = 'low';


    public function handle(object $event): void
    {
        if ($event instanceof InvalidateCacheEvent) {
            ApiCache::flush($event->tag);
        } elseif (isset($event->model)) {
            $this->flushModelCache($event->model);
        }
    }

    protected function flushModelCache($model): void
    {
        $className = strtolower(class_basename($model));

        $tagMap = [
            'clozeexercise' => 'cloze',
            'audio' => 'audio',
            'comment' => 'comment',
            'user' => 'user',
        ];

        if (isset($tagMap[$className])) {
            ApiCache::flush($tagMap[$className]);
        }
    }
}
