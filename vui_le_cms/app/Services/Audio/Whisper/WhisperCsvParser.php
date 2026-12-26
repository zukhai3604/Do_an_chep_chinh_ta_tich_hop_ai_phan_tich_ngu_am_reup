<?php

namespace App\Services\Audio\Whisper;

use App\Services\Audio\DTOs\WhisperResult;
use App\Services\Audio\DTOs\AudioLineDto;

class WhisperCsvParser
{
    public function parse(string $csvPath): WhisperResult
    {
        $lines = [];
        $fullText = "";
        $rawRows = [];

        if (file_exists($csvPath)) {
            $handle = fopen($csvPath, "r");
            if ($handle) {
                fgetcsv($handle); // Skip header

                $index = 0;
                while (($data = fgetcsv($handle)) !== FALSE) {
                    if (count($data) >= 3) {
                        $start = (int) $data[0];
                        $end   = (int) $data[1];
                        $text  = trim($data[2]);

                        if (!empty($text)) {
                            $lines[] = new AudioLineDto(
                                startMs: $start,
                                endMs:   $end,
                                content: $text,
                                index:   $index++
                            );
                            $fullText .= $text . " ";
                        }

                        $rawRows[] = $data;
                    }
                }
                fclose($handle);
            }
        }

        return new WhisperResult(
            fullText: trim($fullText),
            lines: $lines,
            rawOutput: $rawRows
        );
    }
}
