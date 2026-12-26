<?php

namespace App\Services\AiCoach\Analysis;

use App\Services\AiCoach\Enrichment\AiCoachCompanionEnricher;
use App\Services\AiCoach\Phonetics\AiCoachConfusablePhonemeService;
use App\Services\AiCoach\Phonetics\AiCoachFactsEngine;

class AiCoachPatternDetector
{
    private ?array $lexiconCache = null;

    public function detectTopPatterns(array $errors, int $limit = 5): array
    {
        $typedErrors = array_values(array_filter(
            $errors,
            fn(array $e) => trim((string) ($e['actual'] ?? '')) !== ''
        ));

        $buckets = [];
        foreach ($typedErrors as $error) {
            $key = $this->assignTypedPatternKey($error);
            if ($key === null) {
                continue;
            }
            $buckets[$key][] = $error;
        }

        $this->mergeEndingPatterns($buckets);
        $this->mergeFunctionWordPatterns($buckets);
        $this->mergeContractionWritingPatterns($buckets);

        $patterns = [];
        foreach ($buckets as $key => $items) {
            if ($items === []) {
                continue;
            }
            $patterns[] = $this->buildPatternReport($key, $items);
        }

        usort($patterns, function ($a, $b) {
            $impactCmp = ($b['impact_level'] ?? 0) <=> ($a['impact_level'] ?? 0);
            if ($impactCmp !== 0) {
                return $impactCmp;
            }

            $countCmp = ($b['count'] ?? 0) <=> ($a['count'] ?? 0);
            if ($countCmp !== 0) {
                return $countCmp;
            }

            return ($b['priority'] ?? 0) <=> ($a['priority'] ?? 0);
        });
        $patterns = $this->dedupeSimilarPatterns($patterns);

        return array_slice(array_map(fn($p) => $this->stripInternalKeys($p), $patterns), 0, $limit);
    }

    public function detectAllPatterns(array $errors, int $limit = 5): array
    {
        $typed = $this->detectTopPatterns($errors, $limit);
        $blank = $this->detectBlankPatterns($errors, 3);
        $merged = array_merge($typed, $blank);
        usort($merged, function ($a, $b) {
            $impactCmp = ($b['impact_level'] ?? 0) <=> ($a['impact_level'] ?? 0);
            if ($impactCmp !== 0) {
                return $impactCmp;
            }

            $countCmp = ($b['count'] ?? 0) <=> ($a['count'] ?? 0);
            if ($countCmp !== 0) {
                return $countCmp;
            }

            return ($b['priority'] ?? 0) <=> ($a['priority'] ?? 0);
        });

        return array_slice($this->sortListeningPatterns($merged), 0, $limit);
    }

    public function sortListeningPatterns(array $patterns): array
    {
        if ($patterns === []) {
            return [];
        }

        usort($patterns, function ($a, $b) {
            $impactCmp = ($b['impact_level'] ?? 0) <=> ($a['impact_level'] ?? 0);
            if ($impactCmp !== 0) {
                return $impactCmp;
            }

            $countCmp = ($b['count'] ?? 0) <=> ($a['count'] ?? 0);
            if ($countCmp !== 0) {
                return $countCmp;
            }

            return ($b['priority'] ?? 0) <=> ($a['priority'] ?? 0);
        });

        return $this->prioritizeListeningPatterns($patterns);
    }

    public function prioritizeListeningPatterns(array $patterns): array
    {
        $typingOnly = ['final_letter_typo', 'spelling_errors'];
        $listening = [];
        $typing = [];

        foreach ($patterns as $pattern) {
            $id = (string) ($pattern['id'] ?? '');
            if (in_array($id, $typingOnly, true)) {
                $typing[] = $pattern;
            } else {
                $listening[] = $pattern;
            }
        }

        if ($listening !== []) {
            return array_merge($listening, array_slice($typing, 0, 1));
        }

        return array_map(function (array $pattern): array {
            if (($pattern['id'] ?? '') === 'final_letter_typo') {
                $pattern['title'] = 'Gõ nhanh — sai chữ cuối';
                $pattern['why_it_happens'] = 'Ngón tay hay chạm nhầm phím cuối khi gõ vội (đặc biệt chữ "l"). Đây là lỗi gõ, không phải do tai nghe sai.';
            }

            return $pattern;
        }, $patterns);
    }

    public function detectBlankPatterns(array $errors, int $limit = 3): array
    {
        $blanks = array_values(array_filter($errors, function (array $e): bool {
            if (trim((string) ($e['actual'] ?? '')) !== '') {
                return false;
            }

            return $this->shouldIncludeInBlankAnalysis($e);
        }));

        if ($blanks === []) {
            return [];
        }

        $buckets = [];
        foreach ($blanks as $error) {
            $key = 'blank_' . $this->assignBlankSubKey($error);
            $buckets[$key][] = $error;
        }

        $patterns = [];
        foreach ($buckets as $key => $items) {
            $patterns[] = $this->buildBlankPatternReport($key, $items);
        }

        usort($patterns, fn($a, $b) => ($b['count'] ?? 0) <=> ($a['count'] ?? 0));

        return array_slice($patterns, 0, $limit);
    }

    private function buildBlankPatternReport(string $key, array $items): array
    {
        $count = count($items);
        $allExamples = array_values(array_unique(array_map(fn($e) => $this->formatExample($e), $items)));
        $representative = $this->pickRepresentativeExamples($items, 3);

        $template = $this->blankPatternTemplates()[$key] ?? $this->blankPatternTemplates()['blank_unfamiliar_vocabulary'];
        $impactLevel = $count >= 4 ? 3 : ($count >= 2 ? 2 : 1);

        return [
            'id' => $key,
            'title' => $template['title'],
            'count' => $count,
            'total_errors' => $count,
            'examples' => array_slice($representative, 0, 3),
            'representative_examples' => array_slice($representative, 0, 3),
            'all_examples' => $allExamples,
            'why_it_happens' => str_replace('{count}', (string) $count, $template['why']),
            'pronunciation_note' => $template['pronunciation'],
            'listening_strategy' => $template['strategy'],
            'grammar_note' => '',
            'impact_level' => $impactLevel,
            'impact_label' => $this->patternImpactLabel($impactLevel),
            'priority' => ($template['base_priority'] ?? 55) + min($count * 10, 80),
        ];
    }

    private function blankPatternTemplates(): array
    {
        return [
            'blank_academic_vocabulary' => [
                'title' => 'Nghe nhầm sang từ khác (từ chuyên ngành)',
                'why' => 'Các từ học thuật hoặc chuyên ngành thường dài, ít xuất hiện trong giao tiếp hàng ngày, nên vốn nghe chưa đủ tiếp xúc để nhận diện nhanh. Khi âm thanh trôi qua, người nghe dễ bỏ trống thay vì chọn nhầm từ khác.',
                'pronunciation' => 'Trọng âm chính thường rõ hơn các âm tiết phụ; phần đuôi từ dễ bị che khuất.',
                'strategy' => 'Nghe lại đoạn đó 2 lần: lần 1 không nhìn chữ, lần 2 đối chiếu transcript và ghi lại từ.',
                'base_priority' => 70,
            ],
            'blank_multi_syllable_vocabulary' => [
                'title' => 'Nghe nhầm sang từ khác (từ dài nhiều âm tiết)',
                'why' => 'Từ đa âm tiết có nhiều ranh giới âm tiết; trong ngữ lưu nhanh, các âm tiết không mang trọng âm dễ bị suy giảm. Người nghe thường bắt được phần đầu từ nhưng chưa ghép đủ toàn bộ chuỗi âm tiết.',
                'pronunciation' => 'Trọng âm chính nổi bật hơn các âm tiết phụ xung quanh.',
                'strategy' => 'Nghe ở tốc độ chậm hơn, vỗ tay theo từng âm tiết rồi viết lại.',
                'base_priority' => 65,
            ],
            'blank_weak_forms' => [
                'title' => 'Thiếu hư từ (function words)',
                'why' => 'Các hư từ ngữ pháp như to, of, the thường được phát âm ở dạng yếu, rút gọn và gắn liền với từ liền kề. Vì không mang nghĩa từ vựng cốt lõi, chúng dễ bị lướt qua trong quá trình nghe nhanh.',
                'pronunciation' => 'Các hư từ này có trường độ ngắn và âm lượng thấp hơn từ nội dung chính.',
                'strategy' => 'Nghe theo cụm 3–4 từ liền nhau, không cố tách từng âm tiết.',
                'base_priority' => 60,
            ],
            'blank_short_function_words' => [
                'title' => 'Thiếu hư từ (function words)',
                'why' => 'Hư từ ngữ pháp đóng vai trò kết nối cấu trúc câu hơn là mang nghĩa từ vựng. Trong phát ngôn tự nhiên, chúng thường bị rút gọn và phát âm nhẹ, dẫn đến việc bỏ trống khi chép chính tả.',
                'pronunciation' => 'Âm lượng thấp, trường độ ngắn, hay bị nối liền với từ trước hoặc sau.',
                'strategy' => 'Luyện nghe theo chunk (cụm 3–4 từ liền nhau).',
                'base_priority' => 58,
            ],
            'blank_unfamiliar_vocabulary' => [
                'title' => 'Nghe nhầm sang từ khác (từ chưa quen)',
                'why' => 'Khi từ chưa có trong vốn nghe, tai vẫn tiếp nhận được chuỗi âm nhưng chưa có mẫu từ tương ứng để ánh xạ. Kết quả là bỏ trống hoặc chọn từ gần âm nhưng sai nghĩa.',
                'pronunciation' => 'Cần nhiều lần tiếp xúc với cùng từ trong ngữ cảnh để hình thành mẫu nghe.',
                'strategy' => 'Ghi lại từ, nghe lại cùng đoạn 2–3 lần trong tuần.',
                'base_priority' => 55,
            ],
            'blank_contractions' => [
                'title' => 'Thiếu dấu nháy (viết tắt)',
                'why' => 'Dạng rút gọn như we\'re, it\'s được phát âm gom hai từ thành một đơn vị âm thanh. Ranh giới giữa đại từ và trợ động từ bị mờ, khiến người nghe khó tách và dễ bỏ trống.',
                'pronunciation' => 'Hai từ liền kề nghe như một âm tiết duy nhất.',
                'strategy' => 'Nghe đoạn có đại từ + trợ động từ, đoán dạng rút gọn trước khi viết.',
                'base_priority' => 62,
            ],
            'blank_informal_reduction' => [
                'title' => 'Nghe nhầm dạng nói tắt (informal)',
                'why' => 'Các dạng nói tắt như gonna, wanna, kinda được phát âm gom nhiều từ thành một khối âm quen thuộc trong hội thoại. Đây không phải nối âm IPA giữa hai từ riêng — mà là dạng colloquial đã cố định.',
                'pronunciation' => 'Một khối âm informal — ranh giới từ gốc (going to, want to) bị mờ.',
                'strategy' => 'Học nhận diện các cụm informal hay gặp; nghe lại đoạn hội thoại tự nhiên.',
                'base_priority' => 58,
            ],
        ];
    }

    public function detectListeningStrengths(array $correctWords): array
    {
        if ($correctWords === []) {
            return [];
        }

        $numbers = [];
        $properNouns = [];
        $hardWords = [];

        foreach ($correctWords as $item) {
            $word = trim((string) ($item['word'] ?? ''));
            $original = trim((string) ($item['original'] ?? $word));
            if ($word === '') {
                continue;
            }

            $lower = mb_strtolower($word);

            if (preg_match('/^\d+([.,]\d+)?$/', $word)) {
                $numbers[] = $word;
                continue;
            }

            if ($this->looksLikeProperNoun($original)) {
                $properNouns[] = $word;
                continue;
            }

            if ($this->isStrictFunctionWord($lower)) {
                continue;
            }

            if ($this->isHardVocabularyWord($lower) || mb_strlen($lower) >= 12) {
                $hardWords[] = $original !== '' ? $original : $word;
            }
        }

        $strengths = [];
        $total = count($correctWords);

        if (count($hardWords) >= 2) {
            $sample = implode(', ', array_slice(array_unique($hardWords), 0, 4));
            $strengths[] = "Bạn nghe chuẩn cả những từ khó như {$sample} — đây là điểm sáng của bài.";
        } elseif (count($hardWords) === 1) {
            $strengths[] = "Bạn nghe tốt từ dài như \"{$hardWords[0]}\" — tai đang nhạy bén dần rồi đó.";
        } elseif ($total >= 15) {
            $strengths[] = "Bạn giữ được {$total} từ đúng — khung câu và ý chính nghe khá ổn, không phải lượt yếu đâu.";
        } elseif ($total > 0) {
            $strengths[] = "Dù bài căng, bạn vẫn giữ được {$total} từ quan trọng — nền tảng nghe đang có đó.";
        }

        if (count($numbers) >= 2) {
            $sample = implode(', ', array_slice(array_unique($numbers), 0, 3));
            $strengths[] = "Mấy con số như {$sample} bạn bắt chuẩn — phần số liệu trong bài này bạn làm tốt.";
        }

        if (count($properNouns) >= 2) {
            $sample = implode(', ', array_slice(array_unique($properNouns), 0, 3));
            $strengths[] = "Tên riêng ({$sample}…) bạn nghe ổn — không bị lẫn chữ trong đoạn nói nhanh.";
        }

        return array_slice($strengths, 0, 3);
    }

    public function representativeKeyErrors(array $patterns): array
    {
        $result = [];
        foreach ($patterns as $pattern) {
            $examples = $pattern['examples'] ?? [];
            if ($examples === []) {
                continue;
            }
            $first = (string) $examples[0];
            if (!preg_match('/^(.+?)\s*→\s*(.+)$/u', $first, $m)) {
                continue;
            }
            $result[] = [
                'expected' => trim($m[1]),
                'actual' => trim($m[2]),
                'reason' => (string) ($pattern['why_it_happens'] ?? ''),
                'category' => (string) ($pattern['id'] ?? 'pattern'),
                'category_label' => (string) ($pattern['title'] ?? ''),
                'phonetic_note' => (string) ($pattern['pronunciation_note'] ?? ''),
            ];
            if (count($result) >= 5) {
                break;
            }
        }

        return $result;
    }

    public function isStrictFunctionWord(string $word): bool
    {
        return in_array(mb_strtolower(trim($word)), $this->lexicon('function_words'), true);
    }

    public function isWeakFormEligible(string $word): bool
    {
        return in_array(mb_strtolower(trim($word)), $this->lexicon('weak_forms'), true);
    }

    public function isEverydayCompoundWord(string $word): bool
    {
        $word = mb_strtolower(trim($word));
        if (!str_contains($word, '-') && !str_contains($word, '‑') && !str_contains($word, "\u{2011}")) {
            return false;
        }

        $parts = preg_split('/[-\x{2011}\s]+/u', $word) ?: [];
        if (count($parts) < 2) {
            return false;
        }

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '' || mb_strlen($part) > 10) {
                return false;
            }
            foreach ($this->lexicon('academic_suffixes') as $suffix) {
                if (str_ends_with($part, $suffix)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function isAcademicLexiconWord(string $word): bool
    {
        $word = mb_strtolower(trim($word));
        if ($word === '' || $this->isEverydayCompoundWord($word)) {
            return false;
        }

        $len = mb_strlen($word);
        foreach ($this->lexicon('academic_suffixes') as $suffix) {
            if (str_ends_with($word, $suffix) && $len >= 9) {
                return true;
            }
        }

        return false;
    }

    public function isHardVocabularyWord(string $word): bool
    {
        $word = mb_strtolower(trim($word));
        if ($word === '' || $this->isStrictFunctionWord($word)) {
            return false;
        }
        if ($this->isEverydayCompoundWord($word)) {
            return false;
        }
        if (str_ends_with($word, 'ly') && !$this->isAcademicVocabulary($word)) {
            return false;
        }
        if ($this->isAcademicVocabulary($word)) {
            return true;
        }
        if (mb_strlen($word) >= 12) {
            return true;
        }

        return $this->isMultiSyllableWord($word) && mb_strlen($word) >= 10;
    }

    public function estimateSyllableCount(string $word): int
    {
        return $this->estimateSyllables($word);
    }

    public function classifyMissingVocabularyKey(string $word): string
    {
        $word = mb_strtolower(trim($word));

        if ($this->isAcademicVocabulary($word)) {
            return 'academic_vocabulary';
        }

        if ($this->isMultiSyllableWord($word)) {
            return 'multi_syllable_vocabulary';
        }

        return 'unfamiliar_vocabulary';
    }

    public function shouldExplainMissing(array $error): bool
    {
        $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));
        $p = $error['p'] ?? null;

        if ($this->isStrictFunctionWord($expected)) {
            return $this->isWeakFormEligible($expected)
                ? ($p === null || $p < (float) config('ai_coach.confidence.weak_form', 0.55))
                : ($p === null || $p < (float) config('ai_coach.confidence.function_word', 0.65));
        }

        if ($this->isContraction($expected) || $this->isInformalReduction($expected)) {
            return true;
        }

        if ($this->isAcademicVocabulary($expected) || $this->isMultiSyllableWord($expected)) {
            return true;
        }

        return $p === null || $p < 0.55;
    }

    public function shouldIncludeInBlankAnalysis(array $error): bool
    {
        $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));

        if ($this->isStrictFunctionWord($expected) || $this->isWeakFormEligible($expected)) {
            return false;
        }

        if (in_array($expected, ['is', 'are', 'was', 'were', 'am', 'be', 'been'], true)) {
            return false;
        }

        if (!$this->shouldExplainMissing($error)) {
            return false;
        }

        $subKey = $this->assignBlankSubKey($error);

        if (in_array($subKey, ['contractions', 'informal_reduction'], true)) {
            return true;
        }

        if (in_array($subKey, ['academic_vocabulary', 'multi_syllable_vocabulary'], true)) {
            return $this->isHardVocabularyWord($expected);
        }

        return false;
    }

    private function mergeEndingPatterns(array &$buckets): void
    {
        $endingKeys = ['missing_plural', 'missing_past_tense', 'missing_third_person', 'missing_ing'];
        $merged = [];

        foreach ($endingKeys as $key) {
            if (!empty($buckets[$key])) {
                array_push($merged, ...$buckets[$key]);
                unset($buckets[$key]);
            }
        }

        if (count($merged) >= 2) {
            $buckets['missing_final_consonants'] = array_merge($buckets['missing_final_consonants'] ?? [], $merged);
        } elseif (count($merged) === 1) {
            $item = $merged[0];
            $rule = $item['grammar_rule'] ?? $this->detectGrammarRule(
                (string) ($item['actual'] ?? ''),
                (string) ($item['expected'] ?? ''),
                (string) ($item['context_phrase'] ?? ''),
            );
            $buckets[match ($rule) {
                'plural_s' => 'missing_plural',
                'past_ed' => 'missing_past_tense',
                'third_person_s' => 'missing_third_person',
                'present_participle' => 'missing_ing',
                default => 'missing_final_consonants',
            }][] = $item;
        }
    }

    private function mergeContractionWritingPatterns(array &$buckets): void
    {
        $keys = ['apostrophe_grammar', 'contraction_spelling'];
        $merged = [];

        foreach ($keys as $key) {
            if (!empty($buckets[$key])) {
                array_push($merged, ...$buckets[$key]);
                unset($buckets[$key]);
            }
        }

        if ($merged !== []) {
            $buckets['contraction_writing'] = array_merge($buckets['contraction_writing'] ?? [], $merged);
        }
    }

    private function mergeFunctionWordPatterns(array &$buckets): void
    {
        $merged = array_merge($buckets['weak_forms'] ?? [], $buckets['short_function_words'] ?? []);
        if ($merged === []) {
            return;
        }
        unset($buckets['weak_forms'], $buckets['short_function_words']);
        $buckets['function_word_typed'] = $merged;
    }

    private function assignTypedPatternKey(array $error): ?string
    {
        $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));
        $actual = trim((string) ($error['actual'] ?? ''));
        $actualLower = mb_strtolower($actual);

        if ($this->isContractionSpellingError($actualLower, $expected)) {
            return 'contraction_spelling';
        }

        if ($this->isContractionHomophone($actualLower, $expected)) {
            return 'homophones';
        }

        if ($this->isTruncatedTyping($actualLower, $expected)) {
            return 'truncated_typing';
        }

        if ($this->isFinalLetterTypo($actualLower, $expected)) {
            return 'final_letter_typo';
        }

        if ($this->isApostropheConfusion($actualLower, $expected)) {
            return 'apostrophe_grammar';
        }

        if ($this->isContraction($expected) && !$this->isContraction($actualLower)) {
            return 'contractions';
        }

        if ($this->isInformalReduction($actualLower)) {
            return 'informal_reduction';
        }

        $rule = $error['grammar_rule'] ?? $this->detectGrammarRule(
            $actual,
            (string) ($error['expected'] ?? ''),
            (string) ($error['context_phrase'] ?? ''),
        );

        if ($rule !== null && str_starts_with($rule, 'auxiliary_')) {
            return 'function_word_typed';
        }

        if ($rule === null) {
            if ($this->isHomophonePair($actualLower, $expected)) {
                return 'homophones';
            }
            if ($this->isWordFormError($actualLower, $expected)) {
                return 'word_form_errors';
            }
            if ($this->isNumbersOrNameMismatch($actual, (string) ($error['expected'] ?? ''))) {
                return 'numbers_names';
            }
            if ($this->isCapitalizationError($actual, (string) ($error['expected'] ?? ''))) {
                return 'capitalization';
            }
            if ($this->isExtraWordError($actualLower, $expected)) {
                return 'extra_words';
            }
        }

        return match ($rule) {
            'plural_s' => 'missing_plural',
            'past_ed' => 'missing_past_tense',
            'third_person_s' => 'missing_third_person',
            'present_participle' => 'missing_ing',
            default => match ($error['category'] ?? '') {
                    'truncated_typing' => 'truncated_typing',
                    'final_letter_typo' => 'final_letter_typo',
                    'spelling' => 'spelling_errors',
                    default => $this->isVowelConfusion($actual, $expected)
                    ? 'vowel_confusion'
                    : ($this->isMissingFinalConsonant($actual, $expected)
                        ? 'missing_final_consonants'
                        : 'similar_sounding_words'),
                },
        };
    }

    private function assignBlankSubKey(array $error): string
    {
        $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));

        if ($this->isContraction($expected)) {
            return 'contractions';
        }

        if ($this->isInformalReduction($expected)) {
            return 'informal_reduction';
        }

        if ($this->isStrictFunctionWord($expected)) {
            return $this->isWeakFormEligible($expected) ? 'weak_forms' : 'short_function_words';
        }

        return $this->classifyMissingVocabularyKey($expected);
    }

    private function buildPatternReport(string $key, array $items): array
    {
        $count = count($items);
        $allExamples = array_values(array_unique(array_map(fn($e) => $this->formatExample($e), $items)));
        $representative = $this->pickRepresentativeExamples($items, 3);
        $template = $this->patternTemplates()[$key] ?? $this->patternTemplates()['other_errors'];
        $impactLevel = $this->patternImpactLevel($key, $count);

        return [
            'id' => $key,
            'title' => $template['title'],
            'count' => $count,
            'total_errors' => $count,
            'examples' => $representative,
            'representative_examples' => $representative,
            'all_examples' => $allExamples,
            'why_it_happens' => $this->buildContextualWhy($key, $items, $template['why'], $count),
            'pronunciation_note' => $template['pronunciation'],
            'listening_strategy' => $template['strategy'],
            'grammar_note' => $template['grammar'] ?? '',
            'impact_level' => $impactLevel,
            'impact_label' => $this->patternImpactLabel($impactLevel),
            'priority' => ($template['base_priority'] ?? 50) + min($count * 8, 40),
        ];
    }

    private function pickRepresentativeExamples(array $items, int $limit = 3): array
    {
        if ($items === []) {
            return [];
        }

        $sorted = $items;
        usort($sorted, fn($a, $b) => $this->exampleRepresentativeScore($b) <=> $this->exampleRepresentativeScore($a));

        $picked = [];
        $seen = [];
        foreach ($sorted as $item) {
            $ex = $this->formatExample($item);
            if (isset($seen[$ex])) {
                continue;
            }
            $seen[$ex] = true;
            $picked[] = $ex;
            if (count($picked) >= $limit) {
                break;
            }
        }

        return $picked;
    }

    private function exampleRepresentativeScore(array $error): int
    {
        $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));
        if ($expected === '' || $this->isStrictFunctionWord($expected)) {
            return -100;
        }

        $score = 0;
        $len = mb_strlen($expected);
        if ($len >= 10) {
            $score += 40;
        } elseif ($len >= 6) {
            $score += 25;
        } elseif ($len >= 4) {
            $score += 10;
        }

        if ($this->isAcademicVocabulary($expected)) {
            $score += 30;
        }

        return $score;
    }

    private function patternImpactLevel(string $key, int $count): int
    {
        $highImpact = [
            'missing_final_consonants',
            'missing_plural',
            'missing_past_tense',
            'similar_sounding_words',
            'vowel_confusion',
            'apostrophe_grammar',
        ];

        if ($count >= 8 || in_array($key, $highImpact, true)) {
            return 3;
        }

        if ($count >= 4) {
            return 2;
        }

        return 1;
    }

    private function patternImpactLabel(int $level): string
    {
        return match ($level) {
            3 => 'Cao',
            2 => 'Trung bình',
            default => 'Thấp',
        };
    }

    private function isHomophonePair(string $actual, string $expected): bool
    {
        $actual = mb_strtolower(trim($actual));
        $expected = mb_strtolower(trim($expected));
        if ($actual === '' || $expected === '' || $actual === $expected) {
            return false;
        }

        $comparison = app(AiCoachConfusablePhonemeService::class)->compareDictionaryPair(
            $expected,
            $actual,
            null,
            null,
            null,
            null,
        );

        return (bool) ($comparison['homophone_near'] ?? false);
    }

    private function isWordFormError(string $actual, string $expected): bool
    {
        $pairs = [
            ['different', 'difference'],
            ['succeed', 'success'],
            ['successful', 'success'],
            ['important', 'importance'],
            ['confident', 'confidence'],
            ['develop', 'development'],
        ];
        foreach ($pairs as [$a, $b]) {
            if (($actual === $a && $expected === $b) || ($actual === $b && $expected === $a)) {
                return true;
            }
        }

        $suffixes = ['tion', 'sion', 'ment', 'ness', 'ity', 'ence', 'ance', 'ful', 'less', 'ive', 'al', 'ly'];
        foreach ($suffixes as $suffix) {
            $eHas = str_ends_with($expected, $suffix);
            $aHas = str_ends_with($actual, $suffix);
            if ($eHas === $aHas) {
                continue;
            }
            $stemLen = min(mb_strlen($expected), mb_strlen($actual)) - mb_strlen($suffix);
            if ($stemLen >= 3 && mb_substr($expected, 0, $stemLen) === mb_substr($actual, 0, $stemLen)) {
                return true;
            }
        }

        return false;
    }

    private function isNumbersOrNameMismatch(string $actual, string $expected): bool
    {
        if (preg_match('/\d/u', $expected) || preg_match('/\d/u', $actual)) {
            return true;
        }

        return $this->looksLikeProperNoun($expected) || $this->looksLikeProperNoun($actual);
    }

    private function isCapitalizationError(string $actual, string $expected): bool
    {
        return $actual !== ''
            && mb_strtolower($actual) === mb_strtolower($expected)
            && $actual !== $expected
            && preg_match('/^\p{Lu}/u', $expected) === 1;
    }

    private function isExtraWordError(string $actual, string $expected): bool
    {
        if ($actual === '' || $expected === '') {
            return false;
        }

        return mb_strlen($actual) > mb_strlen($expected) + 1
            && (str_contains($actual, $expected) || similar_text($actual, $expected) > 0);
    }

    private function buildContextualWhy(string $key, array $items, string $templateWhy, int $count): string
    {
        if (
            in_array($key, [
                'missing_plural',
                'missing_final_consonants',
                'missing_past_tense',
                'missing_third_person',
                'missing_ing',
            ], true)
        ) {
            return $templateWhy;
        }

        if ($key === 'apostrophe_grammar' || $key === 'contraction_spelling' || $key === 'contraction_writing') {
            $expected = (string) ($items[0]['expected'] ?? "you're");
            $actual = (string) ($items[0]['actual'] ?? 'your');

            if ($this->isContractionSpellingErrorInternal(mb_strtolower($actual), mb_strtolower($expected))) {
                return 'Dạng rút gọn yêu cầu dấu nháy đơn để phân biệt với từ viết liền. Tai có thể nghe đúng âm nhưng khi viết lại, dấu nháy dễ bị bỏ sót vì không được phát âm.';
            }

            return $this->explainApostrophePair($expected, $actual, $count);
        }

        return str_replace('{count}', (string) $count, $templateWhy);
    }

    private function explainApostrophePair(string $expected, string $actual, int $count): string
    {
        $e = mb_strtolower($expected);
        $a = mb_strtolower($actual);

        if (($e === "it's" && $a === 'its') || ($e === 'its' && $a === "it's")) {
            return 'Tính từ sở hữu và dạng rút gọn của it is/it has phát âm giống nhau nhưng khác chức năng ngữ pháp. Phân biệt bằng vai trò trong câu: sở hữu bổ nghĩa hay rút gọn của động từ.';
        }

        if (($e === "you're" && $a === 'your') || ($e === 'your' && $a === "you're")) {
            return 'Tính từ sở hữu và dạng rút gọn you are phát âm giống nhau. Phân biệt bằng ngữ cảnh: chỗ đó cần bổ nghĩa sở hữu hay cấu trúc you are.';
        }

        if (in_array($e, ["they're", 'their', 'there'], true) && in_array($a, ["they're", 'their', 'there'], true)) {
            return 'Ba từ đồng âm hoàn toàn với chức năng ngữ pháp khác nhau: rút gọn they are, tính từ sở hữu, và trạng từ chỉ nơi chốn. Tai không thể phân biệt — phải dựa vào nghĩa câu.';
        }

        return 'Dạng có và không có dấu nháy có thể phát âm giống nhau nhưng khác cấu trúc ngữ pháp. Phân biệt bằng vai trò từ trong câu, không chỉ bằng âm thanh.';
    }

    private function dedupeSimilarPatterns(array $patterns): array
    {
        if (count($patterns) <= 1) {
            return $patterns;
        }

        $merged = [];
        $used = [];

        for ($i = 0; $i < count($patterns); $i++) {
            if (isset($used[$i])) {
                continue;
            }
            $current = $patterns[$i];
            for ($j = $i + 1; $j < count($patterns); $j++) {
                if (isset($used[$j])) {
                    continue;
                }
                if (
                    $this->textSimilarity(
                        (string) ($current['why_it_happens'] ?? ''),
                        (string) ($patterns[$j]['why_it_happens'] ?? '')
                    ) >= 0.7
                ) {
                    $current['count'] += (int) ($patterns[$j]['count'] ?? 0);
                    $mergedAll = array_values(array_unique(array_merge(
                        $current['all_examples'] ?? $current['examples'] ?? [],
                        $patterns[$j]['all_examples'] ?? $patterns[$j]['examples'] ?? []
                    )));
                    $current['all_examples'] = $mergedAll;
                    $current['total_errors'] = $current['count'];
                    $current['examples'] = array_slice($mergedAll, 0, 3);
                    $current['representative_examples'] = $current['examples'];
                    $used[$j] = true;
                }
            }
            $merged[] = $current;
        }

        return $merged;
    }

    private function textSimilarity(string $a, string $b): float
    {
        $a = mb_strtolower(preg_replace('/\s+/u', ' ', trim($a)) ?? '');
        $b = mb_strtolower(preg_replace('/\s+/u', ' ', trim($b)) ?? '');
        if ($a === '' || $b === '') {
            return 0.0;
        }

        similar_text($a, $b, $percent);

        return $percent / 100;
    }

    private function patternTemplates(): array
    {
        $grammarSuffixWhy = 'Đuôi -s, -ed, -ing hay bị nói rất nhẹ khi người bản xứ nói nhanh — tai dễ chỉ bắt phần gốc từ, nên lúc gõ hay thiếu đuôi.';

        $spellingWhy = 'Tai nghe được âm rồi, nhưng lúc gõ hay trượt chữ — đặc biệt từ dài, từ có dấu nháy, hoặc tổ hợp chữ không nghe rõ từng chữ cái.';

        return [
            'missing_final_consonants' => [
                'title' => 'Bỏ sót đuôi ngữ pháp',
                'why' => $grammarSuffixWhy,
                'pronunciation' => 'Âm cuối thường dính liền từ kế tiếp — cần nghe cả cụm, không chỉ một từ.',
                'strategy' => 'Mỗi lần nghe, cố nhẩm cả từ có đuôi trước khi viết. Luyện riết thành phản xạ.',
                'grammar' => 'foods ≠ food — khác nghĩa ngữ pháp.',
                'base_priority' => 95,
            ],
            'missing_plural' => [
                'title' => 'Bỏ sót đuôi ngữ pháp',
                'why' => $grammarSuffixWhy,
                'pronunciation' => 'Đuôi -s/-es nghe rất nhẹ — nghe cả cụm từ, đừng chỉ một âm.',
                'strategy' => 'Nghe any/many/some + danh từ — tự hỏi "số ít hay số nhiều?"',
                'grammar' => 'foods ≠ food — khác nghĩa ngữ pháp.',
                'base_priority' => 90,
            ],
            'missing_past_tense' => [
                'title' => 'Bỏ sót đuôi ngữ pháp',
                'why' => $grammarSuffixWhy,
                'pronunciation' => 'Đuôi -ed thường rất nhẹ — nghe cả cụm động từ.',
                'strategy' => 'Nghe cả cụm động từ — tự hỏi "việc đã xong chưa?"',
                'grammar' => 'called ≠ call — khác thì quá khứ.',
                'base_priority' => 88,
            ],
            'missing_third_person' => [
                'title' => 'Bỏ sót đuôi ngữ pháp',
                'why' => $grammarSuffixWhy,
                'pronunciation' => 'Đuôi -s sau he/she/it hay bị nuốt — chờ thêm một nốt cuối.',
                'strategy' => 'Khi nghe he/she/it, chờ thêm một nốt cuối ở động từ.',
                'base_priority' => 82,
            ],
            'missing_ing' => [
                'title' => 'Bỏ sót đuôi ngữ pháp',
                'why' => $grammarSuffixWhy,
                'pronunciation' => 'Đuôi -ing hay dính liền từ trước khi nói nhanh.',
                'strategy' => 'Nghe lại câu có is/are/was/were + V-ing.',
                'base_priority' => 75,
            ],
            'apostrophe_grammar' => [
                'title' => 'Thiếu dấu nháy (viết tắt)',
                'why' => 'Dạng rút gọn và dạng sở hữu có thể phát âm giống nhau nhưng khác về cấu trúc ngữ pháp. Khi chép chính tả, cần dựa vào vai trò ngữ pháp trong câu chứ không chỉ dựa vào âm thanh.',
                'pronunciation' => 'Hai dạng có thể nghe giống nhau — phân biệt bằng nghĩa câu.',
                'strategy' => 'Đọc lại câu: chỗ đó cần "sở hữu" hay "it is / you are"?',
                'grammar' => 'its = sở hữu; it\'s = it is/has. your = sở hữu; you\'re = you are.',
                'base_priority' => 86,
            ],
            'contraction_spelling' => [
                'title' => 'Thiếu dấu nháy (viết tắt)',
                'why' => 'Dạng rút gọn yêu cầu dấu nháy đơn để phân biệt với từ viết liền. Tai có thể nghe đúng âm nhưng khi viết lại, dấu nháy dễ bị bỏ sót vì không được phát âm.',
                'pronunciation' => 'Dấu nháy không được phát âm — đây là lỗi cách viết, không phải lỗi nghe.',
                'strategy' => 'Sau khi nghe xong, rà lại chỗ có đại từ + trợ động từ — thêm apostrophe nếu là dạng rút gọn.',
                'grammar' => 'youre → you\'re; thats → that\'s; its vs it\'s — phân biệt sở hữu và rút gọn.',
                'base_priority' => 84,
            ],
            'contraction_writing' => [
                'title' => 'Thiếu dấu nháy (viết tắt)',
                'why' => 'Dạng rút gọn và dạng sở hữu có thể phát âm giống nhau nhưng khác về cấu trúc ngữ pháp. Khi chép chính tả, cần dựa vào vai trò ngữ pháp trong câu chứ không chỉ dựa vào âm thanh.',
                'pronunciation' => 'Không phải lỗi phát âm — phân biệt sở hữu (its/your) và rút gọn (it\'s/you\'re).',
                'strategy' => 'Đọc lại câu: "sở hữu" hay "it is / you are"?',
                'grammar' => 'its = sở hữu; it\'s = it is/has. youre → you\'re.',
                'base_priority' => 86,
            ],
            'function_word_typed' => [
                'title' => 'Thiếu hư từ',
                'why' => 'Các hư từ ngữ pháp như to, of, for thường được phát âm ở dạng yếu, rút gọn và gắn liền với từ liền kề. Vì không mang nghĩa từ vựng cốt lõi, chúng dễ bị lướt qua trong quá trình nghe nhanh.',
                'pronunciation' => 'Các hư từ có trường độ ngắn và âm lượng thấp hơn từ nội dung chính.',
                'strategy' => 'Nghe theo nhịp cả cụm, đừng cố tách từng âm tiết.',
                'base_priority' => 70,
            ],
            'informal_reduction' => [
                'title' => 'Nghe nhầm dạng nói tắt (informal)',
                'why' => 'Các dạng nói tắt như gonna, wanna, kinda là colloquialism — phát âm gom nhiều từ thành một khối quen thuộc. Khác với nối âm IPA giữa hai từ riêng trong câu.',
                'pronunciation' => 'Khối âm informal cố định — không phải linking /d/+/ə/ giữa từ đơn.',
                'strategy' => 'Luyện nhận các cụm informal phổ biến trong hội thoại.',
                'base_priority' => 72,
            ],
            'contractions' => [
                'title' => 'Thiếu dấu nháy (viết tắt)',
                'why' => 'Dạng rút gọn như we\'ll, I\'ve, you\'re được phát âm gom hai từ thành một đơn vị âm thanh. Ranh giới giữa đại từ và trợ động từ bị mờ, khiến người nghe khó tách và viết sai dạng.',
                'pronunciation' => 'Hai từ liền kề nghe như một âm tiết duy nhất.',
                'strategy' => 'Nghe đoạn có đại từ + trợ động từ.',
                'base_priority' => 74,
            ],
            'similar_sounding_words' => [
                'title' => 'Nghe nhầm sang từ khác',
                'why' => 'Hai từ có cấu trúc âm tương tự nhưng khác nghĩa. Khi nghe nhanh, người nghe dễ chọn từ quen thuộc hơn thay vì từ đúng trong ngữ cảnh.',
                'pronunciation' => 'Cần dựa ngữ cảnh câu để phân biệt, không chỉ dựa vào âm thanh.',
                'strategy' => 'Nghe xong tự hỏi: "nghĩa câu nào hợp lý hơn?" — đừng chỉ tin tai.',
                'base_priority' => 85,
            ],
            'vowel_confusion' => [
                'title' => 'Nghe nhầm sang từ khác',
                'why' => 'Tiếng Anh phân biệt một số cặp nguyên âm chủ yếu bằng độ dài trường âm. Người nghe chưa quen với hệ thống nguyên âm này dễ nhầm lẫn giữa nguyên âm ngắn và nguyên âm dài.',
                'pronunciation' => 'Khác biệt nằm ở trường độ nguyên âm, không chỉ ở chất lượng âm.',
                'strategy' => 'Luyện cặp từ đối lập vài lần liên tục — nghe lại ở tốc độ chậm hơn, tập trung vào nguyên âm.',
                'base_priority' => 83,
            ],
            'homophones' => [
                'title' => 'Nhầm từ đồng âm/khác nghĩa',
                'why' => 'Các từ đồng âm hoàn toàn có cùng cách phát âm nhưng khác nghĩa và chức năng ngữ pháp. Tai không thể phân biệt bằng âm thanh — phải dựa vào ngữ cảnh và vai trò cú pháp trong câu.',
                'pronunciation' => 'Đồng âm hoàn toàn — phân biệt bằng ngữ cảnh, không phải tai.',
                'strategy' => 'Đọc lại cả câu sau khi nghe — chỗ đó cần nghĩa gì? Sở hữu, địa điểm, hay số lượng?',
                'base_priority' => 88,
            ],
            'word_form_errors' => [
                'title' => 'Sai dạng từ (loại từ)',
                'why' => 'Các từ cùng gốc có thể thuộc loại từ khác nhau (danh từ, tính từ, động từ) với vai trò ngữ pháp khác nhau. Khi nghe, phần âm gốc có thể rõ nhưng hình vị biểu thị loại từ dễ bị bỏ qua.',
                'pronunciation' => 'Cùng gốc âm nhưng khác loại từ — tính/danh/động từ.',
                'strategy' => 'Nghe xong hỏi: chỗ này cần tính từ, danh từ hay động từ? Nhìn từ đứng cạnh (a/the/is/very…).',
                'grammar' => 'different (tính) ≠ difference (danh).',
                'base_priority' => 82,
            ],
            'numbers_names' => [
                'title' => 'Sai số liệu, ngày tháng, tên riêng',
                'why' => 'Số, ngày tháng và tên riêng thường được phát âm nhanh trong bài nghe IELTS. Mỗi chữ số hoặc âm tiết đều mang thông tin quan trọng, nên sai một phần nhỏ cũng làm lệch toàn bộ đáp án.',
                'pronunciation' => 'Số và tên thường nói nhanh — cần nghe kỹ từng chữ số hoặc âm tiết.',
                'strategy' => 'Gặp số/tên: nghe lại ở tốc độ chậm hơn, viết từng phần rồi ghép. Không đoán.',
                'base_priority' => 90,
            ],
            'capitalization' => [
                'title' => 'Sai quy tắc viết hoa',
                'why' => 'Danh từ riêng (tên người, địa danh) yêu cầu viết hoa chữ cái đầu theo quy tắc chính tả tiếng Anh. Lỗi này không liên quan đến khả năng nghe mà do thiếu kiểm tra cách viết sau khi chép.',
                'pronunciation' => 'Không liên quan phát âm — lỗi cách viết.',
                'strategy' => 'Nghe thấy tên riêng/địa danh → viết hoa chữ cái đầu ngay.',
                'base_priority' => 45,
            ],
            'extra_words' => [
                'title' => 'Thêm âm/chữ thừa',
                'why' => 'Khi không chắc chắn về ranh giới từ, người nghe có thể thêm âm hoặc chữ cái không có trong bản phát. Đây thường là phản ứng bù đắp khi nghe không rõ phần cuối từ.',
                'pronunciation' => 'Thường do nghe không chắc phần cuối từ.',
                'strategy' => 'Nghe lại đoạn đó — chỉ viết đúng số âm tiết bạn chắc chắn nghe được.',
                'base_priority' => 55,
            ],
            'other_errors' => [
                'title' => 'Lỗi khác',
                'why' => 'Một số lỗi không thuộc các nhóm phổ biến — mỗi trường hợp có thể do nguyên nhân khác nhau. Xem từng ví dụ bên dưới để hiểu rõ hơn.',
                'pronunciation' => 'Mỗi lỗi có thể khác nhau — đọc ví dụ để hiểu rõ.',
                'strategy' => 'Nghe lại đoạn chứa từ sai, đối chiếu transcript — sửa từng nhóm một.',
                'base_priority' => 40,
            ],
            'spelling_errors' => [
                'title' => 'Sai chính tả',
                'why' => $spellingWhy,
                'pronunciation' => 'Âm đã vào tai — cần chuẩn chính tả và dấu nháy.',
                'strategy' => 'Sau khi nghe xong, rà lại các từ hay sai (it\'s, they\'re, -tion).',
                'grammar' => 'Đây là lỗi chép chữ — không phải do không nghe được, mà do chưa quen cách viết từ.',
                'base_priority' => 40,
            ],
            'truncated_typing' => [
                'title' => 'Gõ thiếu đuôi từ',
                'why' => 'Tai thường nghe đủ âm, nhưng lúc gõ hay bị cắt mất vài chữ cuối — describes thành describ, really thành reall.',
                'pronunciation' => 'Đuôi từ (-s, -ed, -ly, -ing) hay bị nói nhanh — nghe lại phần cuối từ.',
                'strategy' => 'Sau mỗi câu nghe xong, rà lại từ cuối câu xem có thiếu đuôi không.',
                'grammar' => 'Thiếu đuôi có thể làm sai ngữ pháp — -s (số nhiều), -ed (quá khứ), -ly (trạng từ).',
                'base_priority' => 88,
            ],
            'final_letter_typo' => [
                'title' => 'Gõ nhanh — sai chữ cuối',
                'why' => 'Khi gõ vội, ngón tay hay chạm nhầm phím cuối — hay gặp nhất là chữ "l" (question → questiol). Đây là lỗi gõ phím, không phải do tai nghe sai.',
                'pronunciation' => 'Không liên quan phát âm — rà lại chữ cuối trước khi nộp.',
                'strategy' => 'Nghe xong từng câu, đọc lại chữ cuối mỗi từ trước khi nộp bài.',
                'grammar' => '',
                'base_priority' => 12,
            ],
        ];
    }

    private function formatExample(array $error): string
    {
        $expected = (string) ($error['expected'] ?? '');
        $actual = trim((string) ($error['actual'] ?? ''));

        return $expected . ' → ' . ($actual === '' ? '(trống)' : $actual);
    }

    public function isUsableExamplePair(string $example): bool
    {
        $example = trim($example);
        if ($example === '' || str_contains($example, '(trống)')) {
            return false;
        }

        if (!str_contains($example, '→')) {
            return mb_strlen($example) >= 2;
        }

        [$expected, $actual] = array_map('trim', explode('→', $example, 2));

        return $expected !== ''
            && $actual !== ''
            && $actual !== '(trống)'
            && mb_strtolower($expected) !== mb_strtolower($actual);
    }

    public function buildListeningStrategy(array $pattern): string
    {
        $examples = $pattern['representative_examples'] ?? $pattern['examples'] ?? [];
        $valid = array_values(array_filter(
            array_map('strval', is_array($examples) ? $examples : []),
            fn(string $ex) => $this->isUsableExamplePair($ex),
        ));

        if ($valid === []) {
            $title = trim((string) ($pattern['title'] ?? 'nhóm lỗi này'));

            return "Nghe lại các đoạn có lỗi kiểu \"{$title}\" — lần 1 không nhìn chữ, lần 2 gõ lại riêng nhóm này.";
        }

        $first = $valid[0];
        $second = $valid[1] ?? null;

        return 'Nghe lại đoạn có '
            . $first
            . ($second !== null ? " và {$second}" : '')
            . ' — lần 1 không nhìn chữ, lần 2 gõ lại riêng nhóm này.';
    }

    private function stripInternalKeys(array $pattern): array
    {
        unset($pattern['priority']);

        return $pattern;
    }

    private function looksLikeProperNoun(string $word): bool
    {
        $clean = preg_replace('/[^\p{L}]/u', '', $word) ?? '';

        return $clean !== '' && mb_strtoupper(mb_substr($clean, 0, 1)) === mb_substr($clean, 0, 1)
            && mb_strtolower(mb_substr($clean, 0, 1)) !== mb_substr($clean, 0, 1);
    }

    private function isApostropheConfusion(string $actual, string $expected): bool
    {
        $a = mb_strtolower(trim($actual));
        $e = mb_strtolower(trim($expected));

        foreach ($this->lexicon('apostrophe_possessive_pairs') as $pair) {
            if (!is_array($pair) || count($pair) < 2) {
                continue;
            }
            [$w1, $w2] = $pair;
            $w1 = mb_strtolower(trim((string) $w1));
            $w2 = mb_strtolower(trim((string) $w2));
            if (($a === $w1 && $e === $w2) || ($a === $w2 && $e === $w1)) {
                return true;
            }
        }

        return false;
    }

    public function isContractionSpellingError(string $actual, string $expected): bool
    {
        return $this->isContractionSpellingErrorInternal(
            mb_strtolower(trim($actual)),
            mb_strtolower(trim($expected))
        );
    }

    public function isTruncatedTyping(string $actual, string $expected): bool
    {
        $actual = mb_strtolower(trim($actual));
        $expected = mb_strtolower(trim($expected));

        if ($actual === '' || mb_strlen($actual) < 2) {
            return false;
        }

        if (!str_starts_with($expected, $actual)) {
            return false;
        }

        $diff = mb_strlen($expected) - mb_strlen($actual);

        return $diff >= 1 && $diff <= 4;
    }

    public function isTypingOnlyCategory(string $category): bool
    {
        return in_array($category, [
            'truncated_typing',
            'final_letter_typo',
            'spelling',
            'spelling_errors',
            'capitalization',
            'extra_words',
        ], true);
    }

    public function humanCategoryLabel(string $category): string
    {
        return match ($category) {
            'truncated_typing' => 'Gõ thiếu đuôi từ',
            'final_letter_typo' => 'Gõ sai chữ cuối',
            'spelling', 'spelling_errors' => 'Gõ sai chính tả',
            'grammar', 'missing_plural', 'missing_past_tense', 'missing_final_consonants', 'missing_ing' => 'Bỏ sót đuôi ngữ pháp',
            'vocabulary', 'homophones', 'similar_sounding_words', 'vowel_confusion' => 'Nghe nhầm từ',
            'reduced_pronunciation', 'weak_form', 'weak_forms', 'function_word', 'short_function_words' => 'Âm bị nuốt / hư từ',
            'contractions', 'contraction_spelling', 'apostrophe_grammar' => 'Thiếu dấu nháy (viết tắt)',
            'informal_reduction' => 'Dạng nói tắt / informal (gonna, wanna…)',
            'academic_vocabulary' => 'Từ vựng học thuật',
            'multi_syllable_vocabulary' => 'Từ nhiều âm tiết',
            'unfamiliar_vocabulary' => 'Từ ít gặp',
            'missing' => 'Bỏ trống',
            'numbers_names' => 'Sai số / tên riêng',
            default => 'Lỗi nghe — gõ',
        };
    }

    public function detectClausePattern(string $contextPhrase): ?string
    {
        $ctx = mb_strtolower(trim($contextPhrase));
        if ($ctx === '') {
            return null;
        }

        if (preg_match('/\b(has|have|had)\s+been\b/u', $ctx)) {
            return 'present_perfect_passive';
        }

        if (preg_match('/\b(has|have|had)\s+(\w+)/u', $ctx, $matches)) {
            $verb = $matches[2];
            if ($this->looksLikePastParticiple($verb)) {
                return 'present_perfect';
            }
        }

        return null;
    }

    public function looksLikePastParticiple(string $word): bool
    {
        $word = mb_strtolower(trim($word));
        if ($word === '') {
            return false;
        }

        $irregular = [
            'been',
            'born',
            'built',
            'bought',
            'brought',
            'caught',
            'chosen',
            'done',
            'drawn',
            'driven',
            'eaten',
            'fallen',
            'found',
            'given',
            'gone',
            'grown',
            'heard',
            'held',
            'hidden',
            'known',
            'left',
            'lost',
            'made',
            'met',
            'paid',
            'read',
            'ridden',
            'risen',
            'run',
            'said',
            'seen',
            'sent',
            'shown',
            'sold',
            'spoken',
            'spent',
            'stood',
            'taken',
            'taught',
            'thought',
            'told',
            'understood',
            'won',
            'written',
        ];

        if (in_array($word, $irregular, true)) {
            return true;
        }

        return (bool) preg_match('/(ed|en|wn|ght|lt|pt|st)$/u', $word);
    }

    public function isFinalLetterTypo(string $actual, string $expected): bool
    {
        $actual = mb_strtolower(trim($actual));
        $expected = mb_strtolower(trim($expected));

        if ($actual === '' || mb_strlen($actual) !== mb_strlen($expected)) {
            return false;
        }

        if (!str_ends_with($actual, 'l') || str_ends_with($expected, 'l')) {
            return false;
        }

        return levenshtein($actual, $expected) === 1;
    }

    public function isContractionHomophone(string $actual, string $expected): bool
    {
        $actual = mb_strtolower(trim($actual));
        $expected = mb_strtolower(trim($expected));

        if (!$this->isContraction($expected)) {
            return false;
        }

        $bare = str_replace(["'", "\u{2019}"], '', $expected);
        if ($actual === $bare) {
            return false;
        }

        $pairs = [
            ["we'll", 'well'],
            ["we'll", 'wel'],
            ['will', 'well'],
        ];

        foreach ($pairs as [$exp, $act]) {
            if ($expected === $exp && $actual === $act) {
                return true;
            }
        }

        return $this->isHomophonePair($actual, $expected);
    }

    private function isContractionSpellingErrorInternal(string $actual, string $expected): bool
    {
        $e = mb_strtolower(trim($expected));
        $a = mb_strtolower(trim($actual));

        if (!$this->isContraction($e)) {
            return false;
        }

        $eBare = str_replace(["'", "\u{2019}"], '', $e);

        return $a === $eBare;
    }

    private function isContraction(string $word): bool
    {
        $word = mb_strtolower(trim($word));

        return str_contains($word, "'") || str_contains($word, "\u{2019}");
    }

    private function isInformalReduction(string $word): bool
    {
        return in_array(mb_strtolower(trim($word)), $this->lexicon('informal_reductions'), true);
    }

    private function isAcademicVocabulary(string $word): bool
    {
        $syllables = $this->estimateSyllables($word);
        $len = mb_strlen($word);

        foreach ($this->lexicon('academic_suffixes') as $suffix) {
            if (str_ends_with($word, $suffix) && $len >= 9) {
                return true;
            }
        }

        if ($this->isEverydayCompoundWord($word)) {
            return false;
        }

        return $syllables >= 4 && $len >= 9;
    }

    private function isMultiSyllableWord(string $word): bool
    {
        $syllables = $this->estimateSyllables($word);

        return $syllables >= 4 || ($syllables >= 3 && mb_strlen($word) >= 10);
    }

    private function estimateSyllables(string $word): int
    {
        $word = mb_strtolower(preg_replace('/[^a-z]/', '', $word) ?? '');
        if ($word === '') {
            return 0;
        }

        preg_match_all('/[aeiouy]+/', $word, $matches);
        $count = count($matches[0]);

        if (preg_match('/[aeiouy]e$/', $word) && $count > 1) {
            $count--;
        }

        if (preg_match('/le$/', $word) && !preg_match('/[aeiouy]{2,}le$/', $word)) {
            $count++;
        }

        return max(1, $count);
    }

    private function isMissingFinalConsonant(string $actual, string $expected): bool
    {
        $a = mb_strtolower($actual);
        $e = mb_strtolower($expected);

        return $e !== $a && str_starts_with($e, $a) && mb_strlen($e) - mb_strlen($a) <= 3;
    }

    private function isVowelConfusion(string $actual, string $expected): bool
    {
        $pairs = [
            ['sit', 'seat'],
            ['set', 'sat'],
            ['full', 'fool'],
            ['live', 'leave'],
            ['ship', 'sheep'],
            ['pull', 'pool'],
            ['bit', 'beat'],
            ['cap', 'cape'],
        ];
        $a = mb_strtolower($actual);
        $e = mb_strtolower($expected);

        foreach ($pairs as [$w1, $w2]) {
            if (($a === $w1 && $e === $w2) || ($a === $w2 && $e === $w1)) {
                return true;
            }
        }

        return false;
    }

    public function detectGrammarRule(string $actual, string $expected, string $contextPhrase = ''): ?string
    {
        $expectedLower = mb_strtolower(trim($expected));
        $actualLower = mb_strtolower(trim($actual));

        if ($actualLower === '') {
            return null;
        }

        $auxiliaryRule = $this->detectAuxiliaryGrammarRule($actualLower, $expectedLower, $contextPhrase);
        if ($auxiliaryRule !== null) {
            return $auxiliaryRule;
        }

        if ($this->isTruncatedTyping($actualLower, $expectedLower)) {
            return null;
        }

        if (in_array($expectedLower, ['this', 'that', 'these', 'those', 'thus', 'yes', 'us', 'as'], true)) {
            return null;
        }

        if (preg_match('/^(.+)(ies)$/', $expectedLower, $m) && $m[1] . 'y' === $actualLower) {
            return 'plural_s';
        }
        if (preg_match('/^(.+)(es)$/', $expectedLower, $m) && $m[1] === $actualLower) {
            return 'plural_s';
        }
        if (preg_match('/^(.+)(s)$/', $expectedLower, $m) && $m[1] === $actualLower && !str_ends_with($actualLower, 's')) {
            return 'plural_s';
        }

        if (preg_match('/^(.+)(ed)$/', $expectedLower, $m)) {
            $stem = $m[1];
            if ($stem === $actualLower || rtrim($stem, 'e') === $actualLower) {
                return 'past_ed';
            }
            if (preg_match('/([bdfglmnprst])\1$/', $stem) && substr($stem, 0, -1) === $actualLower) {
                return 'past_ed';
            }
        }

        if (preg_match('/^(.+)(ing)$/', $expectedLower, $m)) {
            $stem = $m[1];
            if ($stem === $actualLower || rtrim($stem, 'e') === $actualLower) {
                return 'present_participle';
            }
            if (preg_match('/([bdfglmnprst])\1$/', $stem) && substr($stem, 0, -1) === $actualLower) {
                return 'present_participle';
            }
        }

        if (preg_match('/^(.+)(s)$/', $expectedLower, $m) && $m[1] === $actualLower && mb_strlen($actualLower) > 2) {
            return 'third_person_s';
        }

        return null;
    }

    private function detectAuxiliaryGrammarRule(string $actual, string $expected, string $contextPhrase = ''): ?string
    {
        $suffixRules = [
            'has' => 'auxiliary_has',
            'is' => 'auxiliary_is',
            'was' => 'auxiliary_was',
            'does' => 'auxiliary_does',
        ];

        if (
            isset($suffixRules[$expected])
            && preg_match('/^(.+)(s)$/', $expected, $matches)
            && $matches[1] === $actual
            && !str_ends_with($actual, 's')
        ) {
            return $suffixRules[$expected];
        }

        if ($expected === 'have' && $actual === 'hav') {
            return 'auxiliary_have';
        }

        if ($expected === 'has' && $actual === 'ha') {
            return 'auxiliary_has';
        }

        if (
            $contextPhrase !== '' && $this->detectClausePattern($contextPhrase) !== null
            && in_array($expected, ['has', 'have', 'had'], true)
            && ($actual === '' || str_starts_with($expected, $actual))
        ) {
            return match ($expected) {
                'has' => 'auxiliary_has',
                'have' => 'auxiliary_have',
                default => null,
            };
        }

        return null;
    }

    private function lexicon(string $key): array
    {
        if ($this->lexiconCache === null) {
            $this->lexiconCache = config('ai_coach.lexicon', []);
        }

        $values = $this->lexiconCache[$key] ?? [];

        return is_array($values) ? $values : [];
    }

    public function mergeWithLlmNarratives(array $codePatterns, array $llmPatterns): array
    {
        if ($codePatterns === []) {
            return is_array($llmPatterns)
                ? array_values(array_filter($llmPatterns, 'is_array'))
                : [];
        }

        $llmList = is_array($llmPatterns)
            ? array_values(array_filter($llmPatterns, 'is_array'))
            : [];

        $llmById = [];
        foreach ($llmList as $llmPattern) {
            $llmId = (string) ($llmPattern['id'] ?? '');
            if ($llmId !== '' && !isset($llmById[$llmId])) {
                $llmById[$llmId] = $llmPattern;
            }
        }

        $structuralKeys = [
            'id',
            'title',
            'count',
            'total_errors',
            'examples',
            'representative_examples',
            'all_examples',
            'impact_level',
            'impact_label',
        ];
        $narrativeKeys = [
            'why_it_happens',
            'grammar_note',
            'pronunciation_note',
            'listening_strategy',
        ];

        $merged = [];
        foreach (array_values($codePatterns) as $index => $code) {
            if (!is_array($code)) {
                continue;
            }

            $codeId = (string) ($code['id'] ?? '');
            $llm = ($codeId !== '' && isset($llmById[$codeId]))
                ? $llmById[$codeId]
                : ($llmList[$index] ?? null);

            $row = array_intersect_key($code, array_flip($structuralKeys));
            foreach ($narrativeKeys as $field) {
                $llmValue = is_array($llm) ? trim((string) ($llm[$field] ?? '')) : '';
                $row[$field] = $llmValue !== '' ? $llmValue : trim((string) ($code[$field] ?? ''));
            }

            $impactLabel = is_array($llm) ? trim((string) ($llm['impact_label'] ?? '')) : '';
            $row['impact_label'] = $impactLabel !== ''
                ? $impactLabel
                : trim((string) ($code['impact_label'] ?? ''));

            $merged[] = app(AiCoachCompanionEnricher::class)->applyPatternFallback($row);
        }

        return $this->sortListeningPatterns($merged);
    }

    public function alignListeningDominantTitles(array $patterns, array $errors): array
    {
        $ratioThreshold = (float) config('ai_coach.pattern_labels.listening_dominance_ratio', 0.5);
        $labels = config('ai_coach.pattern_labels', []);
        $factsEngine = app(AiCoachFactsEngine::class);

        foreach ($patterns as $index => $pattern) {
            if (!is_array($pattern)) {
                continue;
            }

            $id = (string) ($pattern['id'] ?? '');
            if ($id === '' && str_contains(mb_strtolower((string) ($pattern['title'] ?? '')), 'gõ thiếu đuôi')) {
                $id = 'truncated_typing';
                $patterns[$index]['id'] = $id;
            }
            if (!in_array($id, ['truncated_typing', 'final_letter_typo'], true)) {
                continue;
            }

            [$listeningCount, $matched] = $this->countListeningForPattern($id, $pattern, $errors, $factsEngine);

            if ($matched === 0 || ($listeningCount / $matched) < $ratioThreshold) {
                continue;
            }

            if ($id === 'truncated_typing' && !empty($labels['listening_suffix'])) {
                $patterns[$index]['title'] = (string) $labels['listening_suffix'];
                $count = (int) ($pattern['count'] ?? 0);
                if ($count > 0 && !str_contains($patterns[$index]['title'], '(')) {
                    $patterns[$index]['title'] .= " ({$count}x)";
                }
            }
        }

        return $patterns;
    }

    private function countListeningForPattern(
        string $patternId,
        array $pattern,
        array $errors,
        AiCoachFactsEngine $factsEngine,
    ): array {
        $examples = array_values(array_filter(
            array_map('strval', $pattern['representative_examples'] ?? $pattern['examples'] ?? []),
            fn(string $ex) => str_contains($ex, '→'),
        ));

        $errorByExpected = [];
        foreach ($errors as $error) {
            if (!is_array($error)) {
                continue;
            }
            $key = mb_strtolower(trim((string) ($error['expected'] ?? '')));
            if ($key !== '') {
                $errorByExpected[$key] = $error;
            }
        }

        $listeningCount = 0;
        $matched = 0;

        if ($examples !== []) {
            foreach ($examples as $example) {
                [$expected] = array_map('trim', explode('→', $example, 2));
                $source = $errorByExpected[mb_strtolower($expected)] ?? null;
                if ($source === null) {
                    continue;
                }
                $matched++;
                if ($this->errorIsListeningDominant($source, $factsEngine)) {
                    $listeningCount++;
                }
            }
        }

        if ($matched === 0) {
            foreach ($errors as $error) {
                if (!is_array($error)) {
                    continue;
                }
                if (!$this->errorBelongsToPatternBucket($error, $patternId)) {
                    continue;
                }
                $matched++;
                if ($this->errorIsListeningDominant($error, $factsEngine)) {
                    $listeningCount++;
                }
            }
        }

        return [$listeningCount, $matched];
    }

    private function errorIsListeningDominant(array $error, AiCoachFactsEngine $factsEngine): bool
    {
        $lv = (string) ($error['listening_vs_typing'] ?? '');
        if ($lv === '') {
            $fact = $factsEngine->buildErrorFact($error);
            $lv = (string) ($fact['listening_vs_typing'] ?? '');
        }
        if (in_array($lv, ['listening', 'mixed'], true)) {
            return true;
        }

        $label = mb_strtolower((string) ($error['category_label'] ?? ''));

        return str_contains($label, 'nghe thiếu') || str_contains($label, 'nối âm');
    }

    private function errorBelongsToPatternBucket(array $error, string $patternId): bool
    {
        $category = (string) ($error['category'] ?? '');
        if ($patternId === 'truncated_typing' && $category === 'truncated_typing') {
            return true;
        }
        if ($patternId === 'final_letter_typo' && $category === 'final_letter_typo') {
            return true;
        }

        $label = mb_strtolower((string) ($error['category_label'] ?? ''));
        if ($patternId === 'truncated_typing' && str_contains($label, 'nghe thiếu')) {
            return true;
        }
        if ($patternId === 'truncated_typing' && str_contains($label, 'gõ thiếu')) {
            return true;
        }

        $key = $this->assignTypedPatternKey($error);

        return $key === $patternId;
    }
}
