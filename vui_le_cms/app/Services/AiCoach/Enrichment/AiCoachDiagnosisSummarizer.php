<?php

namespace App\Services\AiCoach\Enrichment;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

class AiCoachDiagnosisSummarizer
{
    public function __construct(
        private readonly AiCoachPatternDetector $patternDetector,
    ) {}

    public function build(array $feedback, array $errorStats, float $accuracy): array
    {
        $errors = is_array($errorStats['errors'] ?? null) ? $errorStats['errors'] : [];
        $keyErrors = is_array($feedback['key_errors'] ?? null) ? $feedback['key_errors'] : [];
        $patterns = is_array($feedback['listening_patterns'] ?? null) ? $feedback['listening_patterns'] : [];

        $scores = $this->computeScores($errorStats, $errors, $keyErrors, $accuracy);
        $diagnosis = $this->buildDiagnosisLines($scores, $patterns, $keyErrors, $feedback);
        $gaps = $this->detectAbsentConcerns($errors, $keyErrors);

        return [
            'listening_score' => $scores['listening'],
            'typing_score' => $scores['typing'],
            'listening_level' => $this->listeningLevelLabel($scores['listening']),
            'diagnosis' => array_slice($diagnosis, 0, (int) config('ai_coach.report.max_diagnosis_lines', 4)),
            'strengths_found' => $this->deriveStrengthsFound($feedback, $scores),
            'gaps_not_seen' => $gaps,
        ];
    }

    public function splitErrors(array $keyErrors, int $limitPerBucket = 8): array
    {
        $listening = [];
        $typing = [];

        foreach ($keyErrors as $item) {
            if (! is_array($item)) {
                continue;
            }
            $actual = trim((string) ($item['actual'] ?? ''));
            if ($actual === '' || $actual === '(trống)') {
                continue;
            }

            if ($this->isTypingError($item)) {
                $typing[] = $item;
            } else {
                $listening[] = $item;
            }
        }

        return [
            'listening' => array_slice($listening, 0, $limitPerBucket),
            'typing' => array_slice($typing, 0, $limitPerBucket),
        ];
    }

    public function capPatterns(array $patterns): array
    {
        $max = (int) config('ai_coach.report.max_patterns', 3);

        return array_slice(
            $this->patternDetector->sortListeningPatterns(array_values(array_filter($patterns, 'is_array'))),
            0,
            $max,
        );
    }

    private function computeScores(array $errorStats, array $errors, array $keyErrors, float $accuracy): array
    {
        $scoringPool = $this->errorsForScoring($errors, $keyErrors);
        $totalBlanks = max(1, (int) ($errorStats['correct_count'] ?? 0) + count($errors));

        $typingCount = 0;
        $listeningCount = 0;

        foreach ($scoringPool as $row) {
            if ($this->isTypingError($row)) {
                $typingCount++;
            } elseif ($this->isListeningError($row)) {
                $listeningCount++;
            }
        }

        $correctCount = max(0, $totalBlanks - count($scoringPool));

        $listeningScore = (int) round(min(100, max(0, ($correctCount + $typingCount) / $totalBlanks * 100)));

        if ($accuracy > 0 && abs($listeningScore - $accuracy) < 3 && $typingCount === 0) {
            $listeningScore = (int) round($accuracy);
        }

        $typedWrong = max(0, count(array_filter(
            $scoringPool,
            fn (array $e) => trim((string) ($e['actual'] ?? '')) !== '',
        )));

        $typingScore = $typedWrong > 0
            ? (int) round(max(0, min(100, (1 - $typingCount / $typedWrong) * 100)))
            : 100;

        if ($accuracy >= 99 && $typingCount === 0) {
            $listeningScore = 100;
            $typingScore = 100;
        }

        return [
            'listening' => $listeningScore,
            'typing' => $typingScore,
            'typing_count' => $typingCount,
            'listening_count' => $listeningCount,
            'total_blanks' => $totalBlanks,
        ];
    }

    private function errorsForScoring(array $errors, array $keyErrors): array
    {
        if ($keyErrors !== []) {
            return array_map(fn (array $row) => $this->ensureScoringLvt($row), $keyErrors);
        }

        if ($errors !== []) {
            return array_map(fn (array $row) => $this->ensureScoringLvt($row), $errors);
        }

        return [];
    }

    private function ensureScoringLvt(array $error): array
    {
        $lvt = mb_strtolower(trim((string) ($error['listening_vs_typing'] ?? '')));
        if (in_array($lvt, ['typing', 'listening', 'mixed'], true)) {
            return $error;
        }

        $category = (string) ($error['category'] ?? '');
        if ($this->patternDetector->isTypingOnlyCategory($category)) {
            $error['listening_vs_typing'] = 'typing';
        }

        return $error;
    }

    private function isTypingError(array $item): bool
    {
        return (string) ($item['listening_vs_typing'] ?? '') === 'typing';
    }

    private function isListeningError(array $item): bool
    {
        if ($this->isTypingError($item)) {
            return false;
        }

        $actual = trim((string) ($item['actual'] ?? ''));

        if ($actual === '' || $actual === '(trống)') {
            return true;
        }

        return in_array((string) ($item['listening_vs_typing'] ?? ''), ['listening', 'mixed'], true);
    }

    private function buildDiagnosisLines(array $scores, array $patterns, array $keyErrors, array $feedback): array
    {
        $lines = [];

        $listening = $scores['listening'];
        if ($listening >= 88) {
            $lines[] = 'Nghe khá tốt — chủ yếu trượt ở chi tiết nhỏ, không phải nhầm nghĩa lớn.';
        } elseif ($listening >= 72) {
            $lines[] = 'Nghe được nhiều ý trong bài — còn vài chỗ đuôi từ hoặc nối âm dễ trượt.';
        } elseif ($listening >= 55) {
            $lines[] = 'Tai bắt được khung bài — cần luyện thêm đoạn nói nhanh và từ khó.';
        } else {
            $lines[] = 'Bài này khá căng — tập trung nghe chậm từng cụm trước khi gõ.';
        }

        $typingErrors = array_values(array_filter($keyErrors, fn (array $e) => $this->isTypingError($e)));

        foreach (array_slice($patterns, 0, 3) as $pattern) {
            if (! is_array($pattern)) {
                continue;
            }
            $line = $this->patternDiagnosisLine($pattern, $typingErrors);
            if ($line !== '' && ! in_array($line, $lines, true)) {
                $lines[] = $line;
            }
        }

        if ($scores['typing_count'] > 0 && $scores['typing'] < $scores['listening'] - 8) {
            $lines[] = 'Có xu hướng gõ thiếu ký tự cuối khi nhập nhanh — nên tách bước nghe và gõ.';
        }

        $strengths = is_array($feedback['strengths'] ?? null) ? $feedback['strengths'] : [];
        $firstStrength = trim((string) ($strengths[0] ?? ''));
        if ($firstStrength !== '' && mb_strlen($firstStrength) <= 120 && count($lines) < 4) {
            $lines[] = $firstStrength;
        }

        return $lines;
    }

    private function patternDiagnosisLine(array $pattern, array $typingErrors = []): string
    {
        $title = trim((string) ($pattern['title'] ?? ''));
        $id = (string) ($pattern['id'] ?? '');

        if ($title === '') {
            return '';
        }

        $cleanTitle = preg_replace('/\s*\(\d+x\)\s*$/u', '', $title) ?? $title;

        return match ($id) {
            'truncated_typing' => str_contains(mb_strtolower($cleanTitle), 'nghe')
                ? "Hay bỏ sót đuôi từ khi các âm nói sát nhau — {$cleanTitle}."
                : "Hay gõ thiếu đuôi từ — {$cleanTitle}.",
            'final_letter_typo' => $this->typingDiagnosisLine($typingErrors),
            'homophone', 'near_sound' => 'Đôi khi nghe nhầm từ gần âm — cần nghe kỹ nguyên âm.',
            'plural_missing_s' => 'Hay bỏ sót âm /s/ cuối (số nhiều).',
            'weak_form', 'function_word' => 'Hư từ ngữ pháp nói rất nhẹ — dễ bỏ sót khi nói nhanh.',
            default => "Nhóm lỗi chính: {$cleanTitle}.",
        };
    }

    private function typingDiagnosisLine(array $typingErrors): string
    {
        $examples = [];
        foreach ($typingErrors as $error) {
            if (count($examples) >= 2) {
                break;
            }
            $expected = trim((string) ($error['expected'] ?? ''));
            $actual = trim((string) ($error['actual'] ?? ''));
            if ($expected === '' || $actual === '' || $actual === '(trống)') {
                continue;
            }
            $examples[] = "{$expected} → {$actual}";
        }

        if ($examples === []) {
            return 'Gõ nhanh — hay sai chữ cuối.';
        }

        return 'Gõ nhanh — hay sai chữ cuối (vd. ' . implode(', ', $examples) . ').';
    }

    private function detectAbsentConcerns(array $errors, array $keyErrors): array
    {
        $pool = $errors !== [] ? $errors : $keyErrors;
        $categories = array_map(fn (array $e) => (string) ($e['category'] ?? ''), $pool);

        $absent = [];
        $checks = [
            ['homophone', 'near_sound', 'vocabulary', 'similar_sounding_words'],
            ['homophone', 'near_sound', 'whole_word'],
            ['vocabulary', 'academic_vocabulary'],
        ];
        $labels = [
            'Không có dấu hiệu nhầm từ vựng / đồng âm.',
            'Không có dấu hiệu nghe sai nghĩa.',
            'Không bị vướng từ học thuật lớn.',
        ];

        foreach ($checks as $idx => $needles) {
            $found = false;
            foreach ($categories as $cat) {
                foreach ($needles as $needle) {
                    if ($cat !== '' && str_contains($cat, $needle)) {
                        $found = true;
                        break 2;
                    }
                }
            }
            if (! $found) {
                $absent[] = $labels[$idx];
            }
        }

        return array_slice($absent, 0, 3);
    }

    private function deriveStrengthsFound(array $feedback, array $scores): array
    {
        $lines = [];
        $strengths = is_array($feedback['strengths'] ?? null) ? $feedback['strengths'] : [];

        foreach ($strengths as $line) {
            $line = trim((string) $line);
            if ($line === '' || mb_strlen($line) > 120 || $this->looksLikePatternWeaknessTitle($line)) {
                continue;
            }
            if (! in_array($line, $lines, true)) {
                $lines[] = $line;
            }
            if (count($lines) >= 2) {
                break;
            }
        }

        if ($lines === [] && ($scores['listening'] ?? 0) >= 85 && ($scores['typing_count'] ?? 0) === 0) {
            $lines[] = 'Nghe ổn — ít lỗi ngữ âm trong bài này.';
        }

        return array_slice($lines, 0, 2);
    }

    private function looksLikePatternWeaknessTitle(string $line): bool
    {
        $lower = mb_strtolower(trim($line));

        return str_contains($lower, 'gõ nhanh')
            || str_contains($lower, 'sai chính tả')
            || str_contains($lower, 'gõ thiếu')
            || str_contains($lower, 'nghe nhầm');
    }

    private function listeningLevelLabel(int $listeningScore): string
    {
        $bands = config('ai_coach.report.listening_level_bands', []);

        foreach ($bands as $band) {
            if (! is_array($band)) {
                continue;
            }
            $min = (int) ($band['min'] ?? 0);
            $label = (string) ($band['label'] ?? '');
            if ($listeningScore >= $min && $label !== '') {
                return $label;
            }
        }

        return match (true) {
            $listeningScore >= 90 => 'B2',
            $listeningScore >= 80 => 'B1+',
            $listeningScore >= 70 => 'B1',
            $listeningScore >= 55 => 'A2+',
            default => 'A2',
        };
    }
}
