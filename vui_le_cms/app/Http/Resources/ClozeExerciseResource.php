<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

use App\Support\Cloze\ClozeLevel;

class ClozeExerciseResource extends BaseResource
{
    protected array $allowedIncludes = [
        'audio'
    ];

    protected array $allowedFields = [
        'id',
        'title',
        'full_text',
        'masked_text',
        'level',
        'content_structure',
        'blank_map',
        'frozen_tokens',
        'created_at'
    ];

    public function toArray(Request $request): array
    {
        $isEnabled = $this->audio ? $this->audio->is_enabled : false;
        $activeLevel = ClozeLevel::normalize($request->get('level', ClozeLevel::EASY));

        $blankIndexes = ClozeLevel::blankIndexesForLevel($this->blank_map ?? [], $activeLevel);

        $rawTokens = $this->frozen_tokens ?? [];
        $sanitizedTokens = $isEnabled ? $this->sanitizeTokens($rawTokens, $blankIndexes) : [];

        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'full_text' => $isEnabled ? $this->full_text : null,
            'masked_text' => $isEnabled ? $this->getCachedMaskedText($activeLevel) : null,
            'content_structure' => $isEnabled ? [
                'tokens' => $sanitizedTokens,
                'stats' => [
                    'total_attempts' => $this->total_attempts ?? 0,
                ],
            ] : null,
            'blank_map' => $isEnabled ? $this->blank_map : null,
            'frozen_tokens' => $isEnabled ? $sanitizedTokens : null,
            'level' => $activeLevel,

            'audio' => $this->relationLoaded('audio') ? new AudioResource($this->audio) : null,

            'created_at' => $this->date($this->created_at),
        ];

        return $this->filterFields($data, $request);
    }

    private function sanitizeTokens(array $tokens, array $blankIndexes): array
    {
        $sanitized = [];
        foreach ($tokens as $index => $token) {
            $isIndexed = in_array((int)$index, $blankIndexes, true);

            if (!$isIndexed && isset($token['id'])) {
                $idStr = (string)$token['id'];
                if (str_starts_with($idStr, 'w_')) {
                    $pos = (int)str_replace('w_', '', $idStr);
                    if (in_array($pos, $blankIndexes, true)) {
                        $isIndexed = true;
                    }
                }
            }

            if ($isIndexed) {

                $wordRaw = $token['core'] ?? $token['word'] ?? '';
                preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $wordRaw, $m);
                $core = $m[2] ?? $wordRaw;

                $starWord = str_repeat('*', mb_strlen($core));

                $token['word'] = ($m[1] ?? '') . $starWord . ($m[3] ?? '');
                $token['core'] = $starWord;
                $token['is_blank'] = true;
            } else {
                $token['is_blank'] = false;
            }
            $sanitized[] = $token;
        }
        return $sanitized;
    }
}
