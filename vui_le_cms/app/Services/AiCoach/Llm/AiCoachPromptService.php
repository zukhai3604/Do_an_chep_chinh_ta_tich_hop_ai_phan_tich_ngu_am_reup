<?php

namespace App\Services\AiCoach\Llm;

class AiCoachPromptService
{
    public function active(): AiCoachPromptConfig
    {
        return AiCoachPromptConfig::fromArray((array) config('ai_coach.prompt', []));
    }

    public function isAiEnabled(): bool
    {
        return $this->active()->ai_enabled;
    }

    public function activeModel(): ?string
    {
        $model = trim((string) ($this->active()->model ?? ''));

        return $model !== '' ? $model : null;
    }

    public function activeNumPredict(): int
    {
        $override = $this->active()->num_predict;

        if ($override !== null && $override > 0) {
            return $override;
        }

        return (int) config('ollama.num_predict', 2800);
    }

    public function activeNumPredictRetry(): int
    {
        return max($this->activeNumPredict(), (int) config('ollama.num_predict_retry', 4000));
    }

    public function activePromptVersionNumber(): int
    {
        return (int) $this->active()->version;
    }
}
