<?php

namespace App\Services\Audio;

use App\Services\Audio\DTOs\AudioLineDto;

class AudioLineSyncValidator
{
    public function validate(array $lines): array
    {
        $issues = [];
        $previousLine = null;

        foreach ($lines as $index => $line) {
            $lineIssues = [];

            if ($line->startMs >= $line->endMs && $line->startMs !== 0 && $line->endMs !== 0) {
                $lineIssues[] = 'start_greater_than_end';
            }

            if ($line->startMs === 0 && $line->endMs === 0) {
                $lineIssues[] = 'missing_timing';
            }

            if ($previousLine && $line->startMs < $previousLine->endMs) {
                $lineIssues[] = 'overlap_detected';
            }

            if ($previousLine && ($line->startMs - $previousLine->endMs) > 5000) {
                $lineIssues[] = 'large_gap_warning';
            }

            if (!empty($lineIssues)) {
                $issues[$index] = $lineIssues;
            }

            $previousLine = $line;
        }

        return $issues;
    }
}
