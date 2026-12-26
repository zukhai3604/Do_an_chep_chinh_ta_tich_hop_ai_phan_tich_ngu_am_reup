<?php

namespace App\Services\AiCoach\Llm;

class AiCoachPromptConfig
{
    public function __construct(
        public int $version = 1,
        public string $persona_text = '',
        public string $tone_rules_text = '',
        public ?string $banned_phrases = null,
        public ?string $encouraged_phrases = null,
        public bool $ai_enabled = true,
        public ?string $model = null,
        public ?int $num_predict = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            version: (int) ($data['version'] ?? 1),
            persona_text: (string) ($data['persona_text'] ?? ''),
            tone_rules_text: (string) ($data['tone_rules_text'] ?? ''),
            banned_phrases: isset($data['banned_phrases']) ? (string) $data['banned_phrases'] : null,
            encouraged_phrases: isset($data['encouraged_phrases']) ? (string) $data['encouraged_phrases'] : null,
            ai_enabled: (bool) ($data['ai_enabled'] ?? true),
            model: filled($data['model'] ?? null) ? (string) $data['model'] : null,
            num_predict: filled($data['num_predict'] ?? null) ? (int) $data['num_predict'] : null,
        );
    }
}
