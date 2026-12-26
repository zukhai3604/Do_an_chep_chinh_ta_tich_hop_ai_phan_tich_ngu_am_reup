<?php

namespace App\Services\AiCoach\Validation;

class AiCoachNarrativeValidator
{
    private const IMPACT_LABELS = ['Cao', 'Trung bình', 'Thấp'];

    private const GRAMMAR_SUFFIX_MARKERS = [
        '-ing', 'đuôi -ing', 'thiếu -ing',
        '-s/-es', 'đuôi -s', 'số nhiều',
        '-ed', 'đuôi -ed', 'quá khứ',
        'danh từ số nhiều',
        'hiện tại phân biệt',
    ];

    private const SPELLING_CATEGORIES = [
        'spelling', 'final_letter_typo', 'wrong_word', 'vocabulary',
        'homophone', 'homophones', 'word_form_errors',
    ];

    public function validate(array $feedback, array $topErrors = []): array
    {
        $feedback['listening_patterns'] = $this->validatePatterns(
            is_array($feedback['listening_patterns'] ?? null) ? $feedback['listening_patterns'] : []
        );

        $categoryByExpected = $this->indexCategories($topErrors);
        $feedback['key_errors'] = $this->validateErrorList(
            is_array($feedback['key_errors'] ?? null) ? $feedback['key_errors'] : [],
            $categoryByExpected
        );

        if (is_array($feedback['misheard_analysis'] ?? null)) {
            $feedback['misheard_analysis'] = $this->validateErrorList(
                $feedback['misheard_analysis'],
                $categoryByExpected
            );
        }

        return $feedback;
    }

    private function validatePatterns(array $patterns): array
    {
        foreach ($patterns as $index => $pattern) {
            if (! is_array($pattern)) {
                continue;
            }
            $pattern['impact_label'] = $this->normalizeImpactLabel(
                (string) ($pattern['impact_label'] ?? ''),
                (int) ($pattern['impact_level'] ?? 2),
            );
            $patterns[$index] = $pattern;
        }

        return $patterns;
    }

    private function validateErrorList(array $items, array $categoryByExpected): array
    {
        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $expected = mb_strtolower(trim((string) ($item['expected'] ?? '')));
            $category = (string) ($item['category'] ?? $categoryByExpected[$expected] ?? 'unknown');

            if ($this->shouldStripGrammarNote($category, $expected, (string) ($item['grammar_note'] ?? ''))) {
                $item['grammar_note'] = '';
            }

            if ($this->shouldStripGrammarNote($category, $expected, (string) ($item['reason'] ?? ''))) {
                $item['reason'] = '';
            }

            $items[$index] = $item;
        }

        return $items;
    }

    private const INDEFINITE_PRONOUNS = [
        'something', 'anything', 'everything', 'nothing',
    ];

    private function shouldStripGrammarNote(string $category, string $expected, string $text): bool
    {
        $text = mb_strtolower(trim($text));
        if ($text === '') {
            return false;
        }

        if (in_array($category, ['grammar', 'truncated_typing', 'final_letter_typo'], true)) {
            return false;
        }

        if (in_array($expected, self::INDEFINITE_PRONOUNS, true)
            && (str_contains($text, 'động từ') || str_contains($text, 'tiếp diễn') || str_contains($text, 'hiện tại hoàn thành'))) {
            return true;
        }

        if ($expected === 'was' && (str_contains($text, 'danh từ số nhiều') || str_contains($text, 'số nhiều'))) {
            return true;
        }

        if (! in_array($category, self::SPELLING_CATEGORIES, true)) {
            return false;
        }

        foreach (self::GRAMMAR_SUFFIX_MARKERS as $marker) {
            if (str_contains($text, mb_strtolower($marker))) {
                return true;
            }
        }

        if ($expected !== '' && ! str_ends_with($expected, 'ing') && str_contains($text, 'ing')) {
            return true;
        }

        return false;
    }

    private function normalizeImpactLabel(string $label, int $level): string
    {
        $label = trim($label);
        if (in_array($label, self::IMPACT_LABELS, true)) {
            return $label;
        }

        $lower = mb_strtolower($label);
        if (str_contains($lower, 'cao') || str_contains($lower, 'ảnh hưởng lớn')) {
            return 'Cao';
        }
        if (str_contains($lower, 'thấp') || str_contains($lower, 'nhẹ')) {
            return 'Thấp';
        }
        if (str_contains($lower, 'trung') || str_contains($lower, 'ảnh hưởng')) {
            return 'Trung bình';
        }

        return match (max(1, min(3, $level))) {
            3 => 'Cao',
            2 => 'Trung bình',
            default => 'Thấp',
        };
    }

    private function indexCategories(array $topErrors): array
    {
        $map = [];
        foreach ($topErrors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            if ($expected !== '') {
                $map[$expected] = (string) ($error['category'] ?? 'unknown');
            }
        }

        return $map;
    }
}
