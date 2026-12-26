<?php

namespace App\Services\Audio\DTOs;

final class WhisperResult
{
    public function __construct(
        public readonly string $fullText,
        public readonly array $lines,
        public readonly array $rawOutput = []
    ) {}
}
