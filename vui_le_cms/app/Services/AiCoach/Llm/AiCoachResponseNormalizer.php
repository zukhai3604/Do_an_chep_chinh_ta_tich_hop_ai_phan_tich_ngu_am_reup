<?php

namespace App\Services\AiCoach\Llm;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

use App\Services\AiCoach\Validation\AiCoachPhoneticsAnalyzer;

class AiCoachResponseNormalizer
{
    public function __construct(
        private readonly AiCoachPhoneticsAnalyzer $phonetics = new AiCoachPhoneticsAnalyzer(),
    ) {
    }
    public function normalize(array $data, array $topErrors, float $accuracyScore): array
    {
        $data['overall_assessment'] = $this->polishAssessment(
            $this->sanitizeUserText(trim((string) ($data['overall_assessment'] ?? '')))
        );
        $data['listening_patterns'] = $this->normalizeListeningPatterns($data['listening_patterns'] ?? []);
        $data['blank_word_analysis'] = $this->normalizeBlankWordAnalysis($data['blank_word_analysis'] ?? []);
        $data['error_patterns'] = is_array($data['error_patterns'] ?? null) ? $data['error_patterns'] : [];
        $data['connected_speech_notes'] = $this->sanitizeStringList($data['connected_speech_notes'] ?? []);
        $data['pronunciation_notes'] = $this->sanitizeStringList($data['pronunciation_notes'] ?? []);
        $data['grammar_notes'] = $this->sanitizeStringList($data['grammar_notes'] ?? []);
        $data['vocabulary_notes'] = $this->sanitizeStringList($data['vocabulary_notes'] ?? []);
        $data['strengths'] = $this->sanitizeStringList($data['strengths'] ?? []);
        $data['weaknesses'] = $this->sanitizeStringList($data['weaknesses'] ?? []);
        $data['practice_plan'] = $this->sanitizeStringList($data['practice_plan'] ?? []);
        $data['learning_recommendation'] = '';
        $data['grammar_highlights'] = $this->normalizeGrammarHighlights($data['grammar_highlights'] ?? []);
        $data['sentence_patterns'] = [];
        $data['vocabulary_highlights'] = $this->normalizeVocabularyHighlights($data['vocabulary_highlights'] ?? []);
        $data['recurring_mistakes_assessment'] = $this->coerceScalarString($data['recurring_mistakes_assessment'] ?? '');
        $data['learning_victories_assessment'] = $this->coerceScalarString($data['learning_victories_assessment'] ?? '');

        if ($data['listening_patterns'] === [] && $data['error_patterns'] !== []) {
            $data['listening_patterns'] = $this->patternsFromLegacy($data['error_patterns']);
        }

        $keyErrors = $this->normalizeKeyErrors($data['key_errors'] ?? [], $topErrors, $data['listening_patterns']);
        $data['key_errors'] = $keyErrors;
        $data['misheard_analysis'] = $data['blank_word_analysis'] !== []
            ? $data['blank_word_analysis']
            : $keyErrors;

        if ($data['overall_assessment'] === '' || $this->isGenericText($data['overall_assessment'])) {
            $data['overall_assessment'] = $this->buildDefaultAssessment($accuracyScore, $data['listening_patterns']);
        }

        return $data;
    }

    private function normalizeListeningPatterns(array $patterns): array
    {
        $normalized = [];
        foreach ($patterns as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = $this->sanitizeUserText(trim((string) ($item['title'] ?? '')));
            if ($title === '') {
                continue;
            }
            $allExamples = $this->sanitizeStringList(
                $item['all_examples'] ?? $item['examples'] ?? []
            );
            $representative = array_slice(
                $this->sanitizeStringList(
                    $item['representative_examples'] ?? $item['examples'] ?? []
                ),
                0,
                3
            );
            if ($representative === [] && $allExamples !== []) {
                $representative = array_slice($allExamples, 0, 3);
            }
            $totalErrors = (int) ($item['total_errors'] ?? $item['count'] ?? count($allExamples));
            $impactLevel = max(1, min(3, (int) ($item['impact_level'] ?? 2)));
            $impactLabel = $this->sanitizeUserText(trim((string) ($item['impact_label'] ?? '')));

            $normalized[] = [
                'id' => (string) ($item['id'] ?? ''),
                'title' => $title,
                'count' => (int) ($item['count'] ?? $totalErrors),
                'total_errors' => $totalErrors,
                'examples' => $representative,
                'representative_examples' => $representative,
                'all_examples' => $allExamples !== [] ? $allExamples : $representative,
                'why_it_happens' => $this->sanitizeUserText(trim((string) ($item['why_it_happens'] ?? ''))),
                'pronunciation_note' => $this->sanitizeUserText(trim((string) ($item['pronunciation_note'] ?? ''))),
                'listening_strategy' => $this->sanitizeUserText(trim((string) ($item['listening_strategy'] ?? ''))),
                'grammar_note' => $this->sanitizeUserText(trim((string) ($item['grammar_note'] ?? ''))),
                'impact_level' => $impactLevel,
                'impact_label' => $impactLabel !== '' ? $impactLabel : $this->defaultImpactLabel($impactLevel),
            ];
        }

        return array_slice($normalized, 0, 5);
    }

    private function normalizeBlankWordAnalysis(array $items): array
    {
        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $expected = trim((string) ($item['expected'] ?? ''));
            if ($expected === '') {
                continue;
            }
            $category = (string) ($item['category'] ?? '');
            $normalized[] = [
                'expected' => $expected,
                'actual' => '(trống)',
                'category' => $category,
                'category_label' => $this->sanitizeUserText(trim((string) ($item['category_label'] ?? $this->categoryLabel($category)))),
                'reason' => $this->sanitizeUserText(trim((string) ($item['reason'] ?? ''))),
                'grammar_note' => '',
                'phonetic_note' => '',
            ];
        }

        return array_slice($normalized, 0, 5);
    }

    private function patternsFromLegacy(array $legacy): array
    {
        $patterns = [];
        foreach ($legacy as $item) {
            if (!is_array($item)) {
                continue;
            }
            $patterns[] = [
                'id' => '',
                'title' => $this->sanitizeUserText((string) ($item['pattern'] ?? '')),
                'count' => (int) ($item['count'] ?? 0),
                'examples' => $this->sanitizeStringList($item['examples'] ?? []),
                'why_it_happens' => $this->sanitizeUserText((string) ($item['explanation'] ?? '')),
                'pronunciation_note' => '',
                'listening_strategy' => '',
                'grammar_note' => '',
            ];
        }

        return $patterns;
    }

    private function normalizeKeyErrors(array $llmErrors, array $topErrors, array $patterns): array
    {
        $fromAnalysis = $this->keyErrorsFromTopErrors($topErrors, (int) config('ai_coach.report.max_errors_per_bucket', 10));
        if ($fromAnalysis !== []) {
            return $fromAnalysis;
        }

        $indexedTop = [];
        foreach ($topErrors as $error) {
            $key = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            $indexedTop[$key] = $error;
        }

        $normalized = [];
        foreach ($llmErrors as $item) {
            if (!is_array($item)) {
                continue;
            }
            $expected = trim((string) ($item['expected'] ?? ''));
            if ($expected === '') {
                continue;
            }

            $source = $indexedTop[mb_strtolower($expected)] ?? null;
            $actual = trim((string) ($item['actual'] ?? ($source['actual'] ?? '')));
            if ($actual === '' && $source) {
                $actual = (string) ($source['actual'] ?? '(trống)');
            }

            $reason = $source
                ? $this->sanitizeUserText(trim((string) ($source['reason'] ?? $this->defaultReasonForError($source))))
                : $this->sanitizeUserText(trim((string) ($item['reason'] ?? $this->defaultReasonForError($item))));
            if ($reason === '' || $this->isGenericText($reason)) {
                $reason = $this->sanitizeUserText((string) ($source['reason'] ?? $this->defaultReasonForError($source ?? $item)));
            }

            $category = (string) ($item['category'] ?? ($source['category'] ?? 'unknown'));

            $normalized[] = [
                'expected' => $expected,
                'actual' => $actual === '' ? '(trống)' : $actual,
                'reason' => $reason,
                'category' => $category,
                'category_label' => $this->categoryLabel($category),
                'grammar_note' => '',
                'phonetic_note' => '',
            ];
        }

        if (count($normalized) >= 1) {
            return array_slice($normalized, 0, (int) config('ai_coach.report.max_errors_per_bucket', 10));
        }

        if ($patterns !== []) {
            return (new AiCoachPatternDetector())->representativeKeyErrors($patterns);
        }

        return $this->keyErrorsFromTopErrors($topErrors, 8);
    }

    private function keyErrorsFromTopErrors(array $topErrors, int $limit): array
    {
        $result = [];
        foreach ($topErrors as $error) {
            $actual = trim((string) ($error['actual'] ?? ''));
            if ($actual === '') {
                continue;
            }
            $expected = trim((string) ($error['expected'] ?? ''));
            if ($expected === '') {
                continue;
            }

            $result[] = [
                'expected' => $expected,
                'actual' => $actual,
                'reason' => $this->sanitizeUserText(trim((string) ($error['reason'] ?? $this->defaultReasonForError($error)))),
                'grammar_note' => '',
                'category' => (string) ($error['category'] ?? 'unknown'),
                'category_label' => $this->categoryLabel((string) ($error['category'] ?? 'unknown')),
                'phonetic_note' => '',
                'context_phrase' => trim((string) ($error['context_phrase'] ?? '')),
            ];

            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    private function normalizeGrammarHighlights(array $items): array
    {
        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = $this->sanitizeUserText(trim((string) ($item['title'] ?? '')));
            $example = trim((string) ($item['example_in_audio'] ?? ''));
            $formula = $this->sanitizeUserText(trim((string) ($item['formula'] ?? '')));
            if ($title === '' || $example === '' || $formula === '') {
                continue;
            }
            $normalized[] = [
                'title' => $title,
                'formula' => $formula,
                'example_in_audio' => $example,
                'focus_point' => $this->sanitizeUserText(trim((string) ($item['focus_point'] ?? ''))),
                'grammar_clause' => $this->sanitizeUserText(trim((string) ($item['grammar_clause'] ?? ''))),
                'meaning_in_context' => $this->sanitizeUserText(trim((string) ($item['meaning_in_context'] ?? ''))),
                'linked_to_error' => (bool) ($item['linked_to_error'] ?? false),
                'error_link_note' => $this->sanitizeUserText(trim((string) ($item['error_link_note'] ?? ''))),
            ];
        }

        return array_slice($normalized, 0, 5);
    }

    private function normalizeVocabularyHighlights(array $items): array
    {
        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $word = trim((string) ($item['word'] ?? ''));
            if ($word === '') {
                continue;
            }
            $normalized[] = [
                'word' => $word,
                'meaning' => $this->sanitizeUserText(trim((string) ($item['meaning'] ?? ''))),
                'example_in_audio' => trim((string) ($item['example_in_audio'] ?? '')),
                'collocation' => $this->sanitizeUserText(trim((string) ($item['collocation'] ?? ''))),
                'user_typed' => $this->sanitizeUserText(trim((string) ($item['user_typed'] ?? ''))),
                'why_hard_to_hear' => $this->sanitizeUserText(trim((string) ($item['why_hard_to_hear'] ?? ''))),
                'word_type_label' => $this->sanitizeUserText(trim((string) ($item['word_type_label'] ?? ''))),
                'pronunciation' => $this->sanitizePronunciation(trim((string) ($item['pronunciation'] ?? ''))),
            ];
        }

        return array_slice($normalized, 0, 5);
    }

    private function defaultReasonForError(array $error): string
    {
        return 'Xem chi tiết bên dưới — mỗi nhóm lỗi có ví dụ và cách luyện.';
    }

    private function buildDefaultAssessment(float $accuracy, array $patterns): string
    {
        if ($patterns !== []) {
            $top = $patterns[0];
            $title = trim((string) ($top['title'] ?? 'lỗi lặp lại'));
            $topCount = (int) ($top['count'] ?? 0);
            $line = "Tin vui là bạn đang tiến triển ổn. Mình để ý bạn hay trượt ở '{$title}' ({$topCount} lần) — xem chi tiết bên dưới nhé.";
            if (isset($patterns[1])) {
                $title2 = trim((string) ($patterns[1]['title'] ?? ''));
                $count2 = (int) ($patterns[1]['count'] ?? 0);
                if ($title2 !== '') {
                    $line .= " Ngoài ra còn '{$title2}' ({$count2} lần).";
                }
            }

            return $line;
        }

        if ($accuracy >= 80) {
            return 'Tin vui là bạn nắm được ý chính khá ổn — xem chi tiết bên dưới nếu muốn tinh chỉnh thêm.';
        }

        return 'Phần khung câu vẫn có điểm sáng — xem chi tiết bên dưới và luyện theo gợi ý nhé.';
    }

    private function defaultImpactLabel(int $level): string
    {
        return match ($level) {
            3 => 'Cao',
            2 => 'Trung bình',
            default => 'Thấp',
        };
    }

    private function categoryLabel(string $category): string
    {
        return app(AiCoachPatternDetector::class)->humanCategoryLabel($category);
    }

    private function isGenericText(string $text): bool
    {
        $lower = mb_strtolower($text);
        $genericMarkers = [
            'hãy luyện tập thêm',
            'tiếp tục cố gắng',
            'cần chú ý hơn',
            'làm tốt lắm',
            'rất tuyệt vời',
            'you missed the plural',
            'keep practicing',
            'good job',
        ];

        foreach ($genericMarkers as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return mb_strlen(trim($text)) < 25;
    }

    private function toStringList(mixed $value): array
    {
        if (!is_array($value)) {
            return $this->coerceScalarString($value) !== '' ? [$this->coerceScalarString($value)] : [];
        }

        return array_values(array_filter(array_map(
            fn ($item) => $this->coerceScalarString($item),
            $value
        ), fn ($item) => $item !== ''));
    }

    private function coerceScalarString(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (is_numeric($value)) {
            return trim((string) $value);
        }

        if (! is_array($value)) {
            return '';
        }

        foreach (['text', 'message', 'content', 'value', 'description', 'reason'] as $key) {
            if (isset($value[$key]) && (is_string($value[$key]) || is_numeric($value[$key]))) {
                return trim((string) $value[$key]);
            }
        }

        $parts = [];
        foreach ($value as $part) {
            if (is_string($part) || is_numeric($part)) {
                $text = trim((string) $part);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
        }

        return implode(' ', $parts);
    }

    private function sanitizeStringList(mixed $value): array
    {
        return array_values(array_filter(
            array_map(fn ($item) => $this->sanitizeUserText(trim((string) $item)), $this->toStringList($value)),
            fn ($item) => $item !== ''
        ));
    }

    private function sanitizeUserText(string $text): string
    {
        $text = $this->phonetics->sanitizeCjkLeak($text);
        if ($this->phonetics->containsCjk($text)) {
            $text = preg_replace('/\p{Han}|\p{Hiragana}|\p{Katakana}|\p{Hangul}/u', '', $text) ?? $text;
            $text = trim(preg_replace('/\s{2,}/u', ' ', $text) ?? $text);
        }

        $forbidden = [
            '/\s*Whisper\s+\d+%\s*—?\s*/iu',
            '/\s*\(Whisper\s+\d+%\)\s*/iu',
            '/Whisper\s+\d+%:?\s*/iu',
            '/\bSTT\b/iu',
            '/speech recognition/iu',
            '/confidence score/iu',
            '/\bprobability\b/iu',
            '/\bLLM\b/iu',
            '/model output/iu',
            '/Người học có xu hướng/iu',
            '/Bạn gặp khó khăn trong việc/iu',
            '/gặp khó khăn trong việc/iu',
            '/Lỗi này phản ánh khả năng/iu',
            '/Điều này phản ánh rằng/iu',
            '/\bngười học\b/iu',
            '/\bnão\b/iu',
            '/bộ não/iu',
            '/nhận thức/iu',
            '/xử lý nhận thức/iu',
            '/khả năng xử lý ngôn ngữ/iu',
            '/\bcognitive\b/iu',
            '/memory retrieval/iu',
            '/Bạn ghi\s+"[^"]+"\s+(?:thay vì|nhưng)/iu',
            '/Bạn bỏ trống\s+"[^"]+"/iu',
            '/Bạn nghe nhầm\s+"[^"]+"/iu',
            '/\bLỗi\s+\d+\s*:/iu',
            '/\bLỗi\s+\d+\b/iu',
            '/\bslay\b/iu',
            '/\bate and left no crumbs\b/iu',
            '/\bbussin/iu',
            '/\bperiodt\b/iu',
            '/\brizz\b/iu',
            '/main character energy/iu',
            '/aura farming/iu',
            '/caught in 4K/iu',
            '/\bboss battle\b/iu',
            '/mlem mlem/iu',
            '/bá đạo thiên hạ/iu',
            '/\bsus\b/iu',
            '/\bdelulu\b/iu',
            '/\bno crumbs\b/iu',
            '/\bVCL\b/iu',
            '/\bvcl\b/iu',
            '/\bchopped\b/iu',
        ];

        foreach ($forbidden as $pattern) {
            $text = preg_replace($pattern, '', $text) ?? $text;
        }

        $text = preg_replace('/,\s*!/u', '!', $text) ?? $text;
        $text = preg_replace('/,\s*\./u', '.', $text) ?? $text;
        $text = preg_replace('/Bạn đã làm rất tốt,\s*!/ui', 'Bạn làm ổn lắm!', $text) ?? $text;

        $jargonReplacements = [
            '/\bWeak Forms?\b/i' => 'các từ được phát âm rất nhẹ',
            '/\bFunction Words?\b/i' => 'từ ngữ pháp ngắn',
            '/\bConnected Speech\b/i' => 'các từ bị nối âm khi nói nhanh',
            '/\bFinal Consonants?\b/i' => 'âm cuối của từ',
            '/\bReduced Pronunciation\b/i' => 'cách phát âm rút gọn',
        ];

        foreach ($jargonReplacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        $text = preg_replace('/\/[a-z][a-z\-]{0,22}\//iu', '', $text) ?? $text;
        $text = preg_replace('/[\p{Extended_Pictographic}\p{Emoji_Presentation}]/u', '', $text) ?? $text;

        return trim(preg_replace('/\s{2,}/u', ' ', $text) ?? $text);
    }

    private function polishAssessment(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $replacements = [
            '/^Bạn đã làm rất tốt[!,.]?\s*/ui' => '',
            '/^Bạn đã làm tốt[!,.]?\s*/ui' => '',
            '/^Khải, bạn đã làm rất tốt[!,.]?\s*/ui' => 'Khải, ',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return trim($text);
    }

    private function sanitizePronunciation(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $phonetics = app(\App\Services\AiCoach\Validation\AiCoachPhoneticsAnalyzer::class);
        if ($phonetics->isPseudoIpa($text)) {
            return '';
        }

        if (! $phonetics->hasRealIpa($text)) {
            return '';
        }

        if (preg_match('/đuôi\s+-(?:s|ed|ing)/iu', $text)) {
            return '';
        }

        return $text;
    }
}
