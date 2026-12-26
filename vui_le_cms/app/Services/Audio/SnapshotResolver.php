<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\AudioSnapshot;

final class SnapshotResolver
{
    public function resolve(Audio $audio): ?AudioSnapshot
    {
        return $audio->currentSnapshot;
    }
}
