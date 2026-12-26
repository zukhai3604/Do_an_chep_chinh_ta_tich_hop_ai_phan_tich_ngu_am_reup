<?php

namespace App\Services\Audio\DTOs;

class AudioLineDto
{
    public function __construct(
        public readonly int $startMs,
        public readonly int $endMs,
        public readonly string $content,
        public readonly int $index,
        public readonly ?string $id = null,
        public readonly ?int $startIndex = null,
        public readonly ?int $endIndex = null,
    ) {}

    public function toArray(): array
    {
        return [
            'id'          => $this->id,
            'start_ms'    => $this->startMs,
            'end_ms'      => $this->endMs,
            'content'     => $this->content,
            'index'       => $this->index,
            'start_index' => $this->startIndex,
            'end_index'   => $this->endIndex,
        ];
    }
}
