<?php

namespace App\Services\AiCoach\Support;

class AiCoachAcademicWordHelper
{
    public function isPlaceholderMeaning(string $meaning, string $word): bool
    {
        $meaning = trim($meaning);
        $word = mb_strtolower(trim($word));
        if ($meaning === '' || $word === '') {
            return true;
        }

        if (preg_match('/^\d+\s*âm tiết trong bài nghe$/ui', $meaning)) {
            return true;
        }

        if (preg_match('/^Từ (học thuật|vựng)\s*[«\']/ui', $meaning)
            && (str_contains($meaning, 'trong bài nghe') || str_contains($meaning, 'âm tiết'))) {
            return true;
        }

        if (preg_match('/^Từ\s+[«\']?' . preg_quote($word, '/') . '[»\']?\s*[—–-]\s*\d+\s*âm tiết/ui', mb_strtolower($meaning))) {
            return true;
        }

        if (str_contains($meaning, 'trong bài nghe') && ! str_contains(mb_strtolower($meaning), $word)) {
            return true;
        }

        return str_contains($meaning, 'Từ học thuật «')
            || str_contains($meaning, "Từ học thuật '")
            || str_contains($meaning, 'Từ vựng «')
            || str_contains($meaning, "Từ vựng '");
    }

    public function lookupGloss(string $word): ?string
    {
        $word = mb_strtolower(trim($word));
        if ($word === '') {
            return null;
        }

        $glosses = config('ai_coach.academic_glosses', []);
        if (! is_array($glosses)) {
            return null;
        }

        $gloss = $glosses[$word] ?? null;

        return is_string($gloss) && trim($gloss) !== '' ? trim($gloss) : null;
    }

    public function sortForReport(array $items): array
    {
        usort($items, function (array $a, array $b): int {
            $score = fn (array $row): int => (
                (($row['user_got_wrong'] ?? false) ? 1000 : 0)
                + (($row['is_blank'] ?? false) ? 200 : 0)
                + (($row['academic_level'] ?? '') === 'academic_vocabulary' ? 100 : 0)
                + min(40, (int) ($row['syllables'] ?? 0) * 8)
            );

            return $score($b) <=> $score($a);
        });

        return $items;
    }
}
