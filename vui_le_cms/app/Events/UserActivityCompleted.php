<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;


class UserActivityCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public const TYPE_AUDIO    = 'audio';
    public const TYPE_EXERCISE = 'exercise';
    public const TYPE_COURSE   = 'course';

    public function __construct(
        public readonly string $userId,
        public readonly string $activityType,
        public readonly string $activityId,
        public readonly ?string $timezone = null,
    ) {}
}
