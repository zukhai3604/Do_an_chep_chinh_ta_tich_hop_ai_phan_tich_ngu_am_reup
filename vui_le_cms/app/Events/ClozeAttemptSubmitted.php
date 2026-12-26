<?php

namespace App\Events;

use App\Models\ClozeAttempt;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ClozeAttemptSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ClozeAttempt $attempt
    ) {}
}
