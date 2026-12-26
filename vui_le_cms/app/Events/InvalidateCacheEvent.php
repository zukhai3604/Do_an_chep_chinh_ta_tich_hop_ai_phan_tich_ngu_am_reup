<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class InvalidateCacheEvent
{
    use Dispatchable, SerializesModels;

    public $afterCommit = true;


    public function __construct(public string $tag) {}
}
