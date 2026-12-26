<?php

namespace App\Services\Audio;

use App\Services\Audio\AudioLineSyncValidator;

class AudioLineSyncService
{
    public function __construct(
        private readonly AudioLineService $audioLineService,
        private readonly AudioLineSyncValidator $validator
    ) {}


    public function updateLine(string $lineId, array $data): void
    {
        $this->audioLineService->updateLine($lineId, $data);
    }


    public function deleteLine(string $lineId): void
    {
        $this->audioLineService->deleteLine($lineId);
    }


    public function getValidationIssues(string $snapshotId): array
    {
        $lines = $this->audioLineService->getForSnapshot($snapshotId);

        return $this->validator->validate($lines);
    }


    public function shiftTiming(string $snapshotId, int $startIndex, int $offsetMs): void
    {
        $lines = $this->audioLineService->getForSnapshot($snapshotId);

        foreach ($lines as $line) {
            if ($line->index >= $startIndex) {
                $this->audioLineService->updateLineByOrder($snapshotId, $line->index, [
                    'start_time_ms' => max(0, $line->startMs + $offsetMs),
                    'end_time_ms'   => max(0, $line->endMs + $offsetMs),
                ]);
            }
        }
    }
}
