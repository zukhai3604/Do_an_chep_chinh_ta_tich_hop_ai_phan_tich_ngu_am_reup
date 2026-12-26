<?php

namespace App\Services\AiCoach\Enrichment;

use App\Services\AiCoach\Phonetics\AiCoachConnectedSpeechCopy;
use App\Services\AiCoach\Phonetics\IpaLookupService;

class AiCoachOverallAssessmentPolisher
{
    public function polish(
        string $assessment,
        array $verifiedHardWords,
        float $accuracy,
        array $patterns = [],
    ): string {
        $assessment = trim($this->stripBannedOpeners($assessment));
        $wordPhrase = $this->formatVerifiedWordsPhrase($verifiedHardWords);
        $patternNote = $this->primaryPatternNote($patterns);

        if ($this->isSubstantiveAssessment($assessment)) {
            if ($patternNote !== '' && ! $this->textMentionsPattern($assessment, $patterns)) {
                $assessment = trim($assessment . ' ' . $patternNote);
            }

            return $assessment;
        }

        if ($accuracy < 55) {
            $lead = 'Bài này khá căng — mình thấy bạn vẫn bắt được vài ý chính.';
            if ($wordPhrase !== '') {
                $lead .= " Dù vậy tai vẫn nhận ra được {$wordPhrase}.";
            }
            $tail = $patternNote !== '' ? " {$patternNote}" : ' Tập trung nghe lại các đoạn nói nhanh và đuôi từ nhé.';

            return trim($lead . $tail);
        }

        if ($accuracy < 72) {
            $lead = 'Không tệ đâu — bạn nghe được khá nhiều từ trong bài.';
            if ($wordPhrase !== '') {
                $lead = "Mình để ý bạn bắt được {$wordPhrase} — đó là những từ khó trong bài này.";
            }
            $tail = $patternNote !== '' ? " {$patternNote}" : ' Chủ yếu trượt ở đuôi từ khi các từ dính nhau.';

            return trim($lead . $tail);
        }

        if ($wordPhrase !== '') {
            $verifiedLead = "Mình thấy bạn nghe khá chắc các từ khó như {$wordPhrase}.";

            return trim($verifiedLead . ($patternNote !== '' ? ' ' . $patternNote : ''));
        }

        return $assessment !== '' ? $assessment : 'Bạn nghe được nhiều ý trong bài — tiếp tục luyện các đoạn nói nhanh nhé.';
    }

    private function formatVerifiedWordsPhrase(array $verifiedHardWords): string
    {
        $parts = [];
        foreach (array_slice($verifiedHardWords, 0, 3) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $word = trim((string) ($row['word'] ?? ''));
            if ($word === '') {
                continue;
            }
            $parts[] = app(AiCoachConnectedSpeechCopy::class)->quote($word);
        }

        if ($parts === []) {
            return '';
        }
        if (count($parts) === 1) {
            return $parts[0];
        }

        $last = array_pop($parts);

        return implode(', ', $parts) . ' và ' . $last;
    }

    private function isSubstantiveAssessment(string $text): bool
    {
        $text = trim($text);
        if (mb_strlen($text) < 40) {
            return false;
        }

        $generic = [
            'bạn đã làm rất tốt',
            'cố gắng lên',
            'tiếp tục luyện tập',
        ];
        $lower = mb_strtolower($text);
        foreach ($generic as $phrase) {
            if (str_contains($lower, $phrase) && mb_strlen($text) < 80) {
                return false;
            }
        }

        return true;
    }

    private function textMentionsPattern(string $text, array $patterns): bool
    {
        $lower = mb_strtolower($text);
        if (str_contains($lower, 'trượt') || str_contains($lower, 'vấp')) {
            return true;
        }
        $top = $patterns[0] ?? null;
        if (! is_array($top)) {
            return false;
        }
        $title = mb_strtolower(trim((string) ($top['title'] ?? '')));

        return $title !== '' && str_contains($lower, mb_strtolower($title));
    }

    private function primaryIpa(array $row): string
    {
        return app(IpaLookupService::class)->primarySlug(
            is_string($row['ipa_gb'] ?? null) ? $row['ipa_gb'] : null,
            is_string($row['ipa_us'] ?? null) ? $row['ipa_us'] : null,
        );
    }

    private function stripBannedOpeners(string $text): string
    {
        $patterns = [
            '/^Khai,?\s*bạn đã làm rất tốt[^.!?]*[.!?]\s*/iu',
            '/^Bạn đã làm rất tốt[^.!?]*[.!?]\s*/iu',
            '/\bKhai\b\s*$/iu',
        ];
        foreach ($patterns as $pattern) {
            $text = preg_replace($pattern, '', $text) ?? $text;
        }

        return trim($text);
    }

    private function primaryPatternNote(array $patterns): string
    {
        $top = $patterns[0] ?? null;
        if (! is_array($top)) {
            return '';
        }
        $title = trim((string) ($top['title'] ?? ''));
        if ($title === '') {
            return '';
        }

        return 'Hay trượt nhóm ' . app(AiCoachConnectedSpeechCopy::class)->quote($title) . ' — nghe lại vài câu có cụm đó thử.';
    }

    private function mentionsOnlyVerifiedWords(string $assessment, array $verified): bool
    {
        $allowed = [];
        foreach ($verified as $row) {
            $w = mb_strtolower(trim((string) ($row['word'] ?? '')));
            if ($w !== '') {
                $allowed[$w] = true;
            }
        }
        if ($allowed === []) {
            return true;
        }

        if (! preg_match_all("/['«]([a-zA-Z\-]{4,})['»]?/u", $assessment, $matches)) {
            return true;
        }

        foreach ($matches[1] as $word) {
            $lower = mb_strtolower($word);
            if (strlen($lower) < 5) {
                continue;
            }
            if (! isset($allowed[$lower]) && $this->looksLikeEnglishWord($lower)) {
                return false;
            }
        }

        return true;
    }

    private function stripSuspiciousWordLists(string $text): string
    {
        return trim(preg_replace(
            '/\b(như|such as|like)\s+[^.!?]+[.!?]/iu',
            '',
            $text,
            1,
        ) ?? $text);
    }

    private function looksLikeEnglishWord(string $word): bool
    {
        return (bool) preg_match('/^[a-z\-]{4,}$/i', $word);
    }
}
