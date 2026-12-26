<?php

namespace App\Services\AiCoach\Enrichment;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

class AiCoachCompanionEnricher
{
    public function __construct(
        private readonly AiCoachPatternDetector $patternDetector = new AiCoachPatternDetector(),
    ) {}

    public function applyPatternFallback(array $pattern): array
    {
        $why = trim((string) ($pattern['why_it_happens'] ?? ''));
        if ($why === '' || str_starts_with($why, 'Nhóm "')) {
            $pattern['why_it_happens'] = $this->companionWhy($pattern);
        }

        $grammar = trim((string) ($pattern['grammar_note'] ?? ''));
        if ($grammar === '' || str_contains($grammar, 'Ngữ pháp liên quan nhóm này')) {
            $pattern['grammar_note'] = $this->companionGrammarNote($pattern);
        }

        $strategy = trim((string) ($pattern['listening_strategy'] ?? ''));
        if ($strategy === '' || $this->isBrokenStrategy($strategy)) {
            $pattern['listening_strategy'] = $this->companionStrategy($pattern);
        }

        return $pattern;
    }

    private function companionWhy(array $pattern): string
    {
        $existing = trim((string) ($pattern['why_it_happens'] ?? ''));
        if ($this->shouldKeepExistingCopy($existing)) {
            return $this->stripAcademicTone($existing);
        }

        $id = (string) ($pattern['id'] ?? '');
        $title = trim((string) ($pattern['title'] ?? 'nhóm lỗi này'));
        $count = (int) ($pattern['count'] ?? 0);
        $examples = $this->examplePhrase($pattern);
        $base = $this->stripAcademicTone(trim((string) ($pattern['why_it_happens'] ?? '')));
        if (str_starts_with($base, 'Nhóm "')) {
            $base = '';
        }

        $lead = match ($id) {
            'spelling_errors' => "Mình thấy {$count} chỗ chép sai chữ — tai nghe được rồi, hay là do gõ vội.",
            'missing_final_consonants', 'missing_plural', 'missing_past_tense', 'missing_third_person', 'missing_ing', 'missing_suffix', 'truncated_typing' => "Có {$count} chỗ đuôi từ (-s, -ed, -ly, -ing) bị cắt khi gõ — nghe thì đủ âm, gõ lại thiếu đuôi.",
            'apostrophe_grammar', 'contraction_spelling', 'contraction_writing', 'contractions' => "Khoảng {$count} chỗ viết tắt (we'll, it's…) — nghe giống nhau nhưng gõ thiếu dấu nháy là sai ngữ pháp.",
            'function_word_typed' => "Mấy từ ngắn (to, of, the…) bị lọt {$count} lần — phát âm nhẹ nên tai dễ lướt qua.",
            'homophones', 'similar_sounding_words', 'vowel_confusion' => "Có {$count} chỗ nghe nhầm từ gần âm — phải nhờ nghĩa câu mới chọn đúng.",
            'word_form_errors' => "Vài chỗ ({$count}) gõ sai dạng từ — cùng âm nhưng khác loại (danh/tính/động).",
            'final_letter_typo' => "Khoảng {$count} từ bị gõ sai chữ cuối khi gõ vội — thường là nhầm phím, không phải do tai nghe sai.",
            default => $base !== '' ? $base : "Mình để ý {$count} lỗi kiểu \"{$title}\" trong bài này.",
        };

        if ($examples !== '') {
            $lead .= " Ví dụ trong bài: {$examples}.";
        }

        return trim(preg_replace('/\s{2,}/u', ' ', $lead) ?? $lead);
    }

    private function companionGrammarNote(array $pattern): string
    {
        $existing = trim((string) ($pattern['grammar_note'] ?? ''));
        if ($existing !== '' && ! str_contains($existing, 'Ngữ pháp liên quan nhóm này')) {
            return $this->stripAcademicTone($existing);
        }

        $id = (string) ($pattern['id'] ?? '');
        $example = $this->firstExamplePair($pattern);

        return match ($id) {
            'missing_final_consonants', 'missing_plural' => 'Danh từ số nhiều cần -s/-es: students ≠ student — sai đuôi là sai nghĩa số lượng.'
                . ($example !== '' ? " (vd: {$example})" : ''),
            'missing_past_tense' => 'Thì quá khứ thường có -ed: called ≠ call — bỏ đuôi là nghe như hiện tại.'
                . ($example !== '' ? " (vd: {$example})" : ''),
            'missing_third_person' => 'Ngôi thứ ba số ít: he/she/it + V-s — works ≠ work.'
                . ($example !== '' ? " (vd: {$example})" : ''),
            'missing_ing' => 'Thì tiếp diễn / V-ing: running ≠ runn — đuôi -ing mang nghĩa đang diễn ra.'
                . ($example !== '' ? " (vd: {$example})" : ''),
            'apostrophe_grammar', 'contraction_spelling', 'contraction_writing', 'contractions' => "its = sở hữu, it's = it is; your = sở hữu, you're = you are."
                . ($example !== '' ? " Bài này: {$example}." : ''),
            'homophones' => 'Đồng âm khác nghĩa — tai không phân biệt được, đọc lại câu xem cần nghĩa gì.'
                . ($example !== '' ? " (vd: {$example})" : ''),
            'word_form_errors' => 'Cùng gốc âm nhưng khác loại từ: useful (tính) ≠ usefully (trạng từ).'
                . ($example !== '' ? " (vd: {$example})" : ''),
            'spelling_errors' => 'Đây là lỗi chép chính tả — thường không phải do không nghe được, mà do chưa quen cách viết từ.'
                . ($example !== '' ? " (vd: {$example})" : ''),
            'function_word_typed' => 'Hư từ (to, of, the…) không mang nghĩa chính nhưng giữ khung câu đúng ngữ pháp.'
                . ($example !== '' ? " (vd: {$example})" : ''),
            default => $example !== ''
                ? "Ngữ pháp liên quan nhóm này — xem ví dụ: {$example}."
                : 'Nghe lại cả cụm từ, đừng tách từng âm rời.',
        };
    }

    private function companionStrategy(array $pattern): string
    {
        $strategy = trim((string) ($pattern['listening_strategy'] ?? ''));
        if ($strategy !== '' && ! $this->isBrokenStrategy($strategy)) {
            return rtrim($strategy, '.');
        }

        return $this->patternDetector->buildListeningStrategy($pattern);
    }

    private function isBrokenStrategy(string $strategy): bool
    {
        if (str_contains($strategy, '(trống)')) {
            return true;
        }

        if (preg_match('/→\s*$/u', $strategy)) {
            return true;
        }

        return mb_strlen($strategy) < 25;
    }

    private function examplePhrase(array $pattern): string
    {
        $examples = $pattern['representative_examples'] ?? $pattern['examples'] ?? [];

        return implode(', ', array_slice(
            array_filter(array_map('strval', is_array($examples) ? $examples : [])),
            0,
            3
        ));
    }

    private function firstExamplePair(array $pattern): string
    {
        $examples = $pattern['representative_examples'] ?? $pattern['examples'] ?? [];
        if (! is_array($examples) || $examples === []) {
            return '';
        }

        return trim((string) ($examples[0] ?? ''));
    }

    private function shouldKeepExistingCopy(string $text): bool
    {
        if ($text === '') {
            return false;
        }

        if (str_starts_with($text, 'Nhóm "')) {
            return false;
        }

        return preg_match('/\b(mình|bạn|chỗ này|nghe lại|tai|gõ|đoạn)\b/ui', $text) === 1;
    }

    private function stripAcademicTone(string $text): string
    {
        $replacements = [
            '/\bhiện tượng nối âm\b/ui' => 'nối âm',
            '/\bNgười học\b/ui' => 'Bạn',
            '/\bngười nghe\b/ui' => 'tai',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return trim($text);
    }
}
