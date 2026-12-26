<?php

namespace App\Services\AiCoach\Llm;

use App\Services\AiCoach\Support\AiCoachLinkingThresholds;

class AiCoachNarratorPromptBuilder
{
    
    public function build(array $batchItems, string $itemsJson): string
    {
        $modules = (array) config('ai_coach_narrator', []);
        $gapTight = AiCoachLinkingThresholds::gapTightMs();
        $gapBlurred = AiCoachLinkingThresholds::gapBlurredMaxMs();

        $needsLinking = $this->batchNeedsLinkingRules($batchItems, $gapTight);
        $needsHomophone = $this->batchNeedsHomophoneExamples($batchItems);

        $parts = [
            str_replace('{items_json}', $itemsJson, trim((string) ($modules['intro'] ?? ''))),
            trim((string) ($modules['rules_core'] ?? '')),
        ];

        if ($needsLinking) {
            $rulesLinking = str_replace(
                ['{gap_tight_ms}', '{gap_blurred_max_ms}'],
                [(string) $gapTight, (string) $gapBlurred],
                trim((string) ($modules['rules_linking'] ?? '')),
            );
            $parts[] = $rulesLinking;
            $parts[] = trim((string) ($modules['examples_linking'] ?? ''));
        } else {
            $parts[] = trim((string) ($modules['examples_typing'] ?? ''));
        }

        $parts[] = trim((string) ($modules['rules_ipa'] ?? ''));

        if ($needsHomophone) {
            $parts[] = trim((string) ($modules['examples_homophone'] ?? ''));
        }

        $parts[] = trim((string) ($modules['footer'] ?? ''));

        return implode("\n\n", array_values(array_filter($parts, fn (string $p) => $p !== '')));
    }

    private function batchNeedsLinkingRules(array $batchItems, int $gapTightMs): bool
    {
        foreach ($batchItems as $item) {
            if (! is_array($item)) {
                continue;
            }
            $gap = $item['gap_to_next_ms'] ?? null;
            if ($gap !== null && (int) $gap < $gapTightMs) {
                return true;
            }
            if (trim((string) ($item['connected_speech_hint'] ?? '')) !== '') {
                return true;
            }
            if (trim((string) ($item['ipa_linking_phrase'] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    private function batchNeedsHomophoneExamples(array $batchItems): bool
    {
        foreach ($batchItems as $item) {
            if (is_array($item) && ! empty($item['homophone_near'])) {
                return true;
            }
        }

        return false;
    }
}
