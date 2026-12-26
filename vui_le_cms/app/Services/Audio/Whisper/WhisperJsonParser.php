<?php

namespace App\Services\Audio\Whisper;

use App\Services\Audio\DTOs\WhisperResult;
use App\Services\Audio\DTOs\AudioLineDto;

class WhisperJsonParser
{
    public function parse(string $jsonPath): WhisperResult
    {
        $lines = [];
        $fullText = "";
        $rawOutput = [];

        if (file_exists($jsonPath)) {
            $jsonContent = file_get_contents($jsonPath);
            $data = json_decode($jsonContent, true);

            if (is_array($data) && isset($data['transcription']) && is_array($data['transcription'])) {
                $rawOutput = $data;
                $index = 0;

                foreach ($data['transcription'] as $segment) {
                    $start = (int) ($segment['offsets']['from'] ?? 0);
                    $end   = (int) ($segment['offsets']['to'] ?? 0);
                    $text  = trim($segment['text'] ?? '');

                    if (!empty($text)) {
                        $lines[] = new AudioLineDto(
                            startMs: $start,
                            endMs:   $end,
                            content: $text,
                            index:   $index++
                        );
                        $fullText .= $text . " ";
                    }
                }
            }
        }

        return new WhisperResult(
            fullText: trim($fullText),
            lines: $lines,
            rawOutput: $rawOutput
        );
    }
}
