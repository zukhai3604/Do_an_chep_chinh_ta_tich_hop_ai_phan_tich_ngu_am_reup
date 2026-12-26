<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SnapshotSwitched
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public \App\Models\Audio $audio;
    public \App\Models\AudioSnapshot $snapshot;


    public function __construct(\App\Models\Audio $audio, \App\Models\AudioSnapshot $snapshot)
    {
        $this->audio = $audio;
        $this->snapshot = $snapshot;
    }


    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('channel-name'),
        ];
    }
}
