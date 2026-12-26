<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\UserAudioProgress;


class AudioProgressManager
{
    public function __construct(
        private readonly DbAudioProgressService $dbService
    ) {}

    public function updateProgress(string $userId, Audio $audio, int $positionMs): UserAudioProgress
    {
        return $this->dbService->updateProgress($userId, $audio, $positionMs);
    }


    public function getProgress(string $userId, string $audioId): array
    {
        return $this->dbService->getProgress($userId, $audioId);
    }
}
