<?php

namespace App\Events;

use App\Models\Audio;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AudioViewed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Audio $audio,
        public ?string $userId = null
    ) {}
}
