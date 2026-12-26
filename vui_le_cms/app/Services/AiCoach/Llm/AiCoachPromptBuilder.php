<?php

namespace App\Services\AiCoach\Llm;

use App\Services\AiCoach\Analysis\AiCoachPatternDetector;

use App\Services\AiCoach\Phonetics\AiCoachFactsEngine;
use App\Services\AiCoach\Support\AiCoachLessonLexiconService;
use App\Services\AiCoach\Phonetics\AiCoachPhoneticFocusService;
use App\Services\AiCoach\Llm\AiCoachPromptConfig;
use App\Services\AiCoach\Llm\AiCoachPromptService;

use App\Support\Cloze\ClozeLevel;

class AiCoachPromptBuilder
{
    public function buildLeanPayload(
        array $errorStats,
        float $accuracyScore,
        string $level = ClozeLevel::EASY
    ): string {
        return <<<PAYLOAD
CURRENT ATTEMPT (dictation — user typed what they HEARD):
- Level: {$level}
- Accuracy: {$accuracyScore}%
- Correct: {$errorStats['correct_count']} | Wrong: {$errorStats['incorrect_count']} | Blank: {$errorStats['missing_count']}

CLUSTERED ERROR GROUPS (from code — use as primary structure, do NOT explain every word individually):
PRIMARY FOCUS: Address the highest-count error group first in overall_assessment.
PAYLOAD;
    }

    public function appendPrimaryPatternFocus(string $payload, array $patterns): string
    {
        if ($patterns === []) {
            return $payload;
        }

        $top = $patterns[0];
        $title = $top['title'] ?? '';
        $count = (int) ($top['count'] ?? 0);
        $examples = implode(', ', array_slice($top['examples'] ?? [], 0, 3));

        return $payload . "\n\nPRIMARY ERROR GROUP (must lead overall_assessment): {$title} — {$count} errors. Examples: {$examples}";
    }

    public function addErrorDetails(string $payload, array $topErrors): string
    {
        $topErrors = array_slice($topErrors, 0, 5);
        foreach ($topErrors as $idx => $error) {
            $num = $idx + 1;
            $expected = $error['expected'] ?? '';
            $actual = ($error['actual'] ?? '') === '' ? '(trống)' : $error['actual'];
            $context = $error['context_phrase'] ?? '';
            $category = $error['category'] ?? 'unknown';

            $payload .= "\n{$num}. expected=\"{$expected}\" | typed=\"{$actual}\" | context=\"{$context}\" | category={$category}";
        }

        return $payload;
    }

    public function appendListeningPatterns(string $payload, array $patterns): string
    {
        if ($patterns === []) {
            return $payload;
        }

        foreach ($patterns as $i => $pattern) {
            $num = $i + 1;
            $title = $pattern['title'] ?? '';
            $count = $pattern['count'] ?? 0;
            $examples = implode(', ', $pattern['examples'] ?? []);
            $why = $pattern['why_it_happens'] ?? '';
            $payload .= "\n\nNhóm {$num}: {$title} ({$count}x)\nExamples: {$examples}\nVì sao trượt: {$why}";
            $grammar = $pattern['grammar_note'] ?? '';
            if ($grammar !== '') {
                $payload .= "\nNgữ pháp: {$grammar}";
            }
        }

        return $payload;
    }

    public function appendBlankStatistics(string $payload, array $blankStatistics): string
    {
        $summary = $blankStatistics['summary'] ?? [];
        $userWrong = array_slice($blankStatistics['user_wrong_blanks'] ?? [], 0, 5);
        $hardest = array_slice($blankStatistics['hardest_blanks'] ?? [], 0, 5);

        if ($summary === [] && $userWrong === [] && $hardest === []) {
            return $payload;
        }

        $payload .= "\n\nCOMMUNITY BLANK STATISTICS (cloze_blank_statistics — all learners on this audio):";

        if ($summary !== []) {
            $tracked = (int) ($summary['tracked_blanks'] ?? 0);
            $totalAttempts = (int) ($summary['total_attempts'] ?? 0);
            $avgSuccess = $summary['avg_success_rate'] ?? null;
            $avgLabel = $avgSuccess !== null ? "{$avgSuccess}%" : 'n/a';
            $payload .= "\n- Tracked blanks: {$tracked} | Total blank attempts: {$totalAttempts} | Avg community success: {$avgLabel}";
        }

        if ($userWrong !== []) {
            $payload .= "\n\nUser's wrong blanks vs community:";
            foreach ($userWrong as $idx => $blank) {
                $num = $idx + 1;
                $word = $blank['word'] ?? '';
                $typed = $blank['user_answer'] ?? '';
                $attempts = (int) ($blank['attempt_count'] ?? 0);
                $errorRate = $blank['community_error_rate'] ?? 0;
                $label = $blank['difficulty_label'] ?? '';
                $context = $blank['context'] ?? '';
                $payload .= "\n{$num}. word=\"{$word}\" | user typed=\"{$typed}\" | community: {$attempts} attempts, {$errorRate}% wrong ({$label}) | context: {$context}";
            }
        }

        if ($hardest !== []) {
            $payload .= "\n\nHardest blanks in this audio (community-wide):";
            foreach ($hardest as $idx => $blank) {
                $num = $idx + 1;
                $word = $blank['word'] ?? '';
                $errorRate = $blank['community_error_rate'] ?? 0;
                $attempts = (int) ($blank['attempt_count'] ?? 0);
                $context = $blank['context'] ?? '';
                $payload .= "\n{$num}. \"{$word}\" — {$errorRate}% wrong ({$attempts} attempts) | {$context}";
            }
        }

        return $payload;
    }

    public function appendPhoneticFactsContext(string $payload, array $topErrors, array $tokens = []): string
    {
        if ($topErrors === []) {
            return $payload;
        }

        $factsEngine = app(AiCoachFactsEngine::class);
        $phoneticFocus = app(AiCoachPhoneticFocusService::class);
        $lines = [];

        foreach (array_slice($topErrors, 0, 5) as $error) {
            if (! is_array($error)) {
                continue;
            }
            if ($phoneticFocus->isExcludedFromPhoneticAnalysis($error)) {
                continue;
            }

            $actual = trim((string) ($error['actual'] ?? ''));
            if ($actual === '' || $actual === '(trống)') {
                continue;
            }

            $tokenIndex = (int) ($error['token_index'] ?? -1);
            $fact = $factsEngine->buildErrorFact($error, $tokens);
            $word = trim((string) ($fact['word'] ?? ''));
            if ($word === '') {
                continue;
            }

            $p = $fact['whisper_confidence'] ?? null;
            $pLabel = $p !== null ? (string) round((float) $p, 2) : 'n/a';
            $context = trim((string) ($fact['context_phrase'] ?? ''));
            $gap = $fact['gap_to_next_ms'] ?? null;
            $gapLabel = $gap !== null ? (string) $gap : 'null';
            $family = (string) ($fact['error_family'] ?? '');

            $lines[] = "- {$word}→{$actual} | family={$family} | diff={$fact['diff_type']}"
                . " | lvt={$fact['listening_vs_typing']} | gap_ms={$gapLabel} | whisper_p={$pLabel}"
                . ($context !== '' ? " | context=\"{$context}\"" : '');
        }

        if ($lines === []) {
            return $payload;
        }

        $payload .= "\n\nPHONETIC FACTS (read-only — do NOT output IPA/phonetic_note in JSON):\n";
        $payload .= implode("\n", $lines);

        return $payload;
    }

    public function appendLessonLexiconContext(
        string $payload,
        array $tokens,
        array $blankIndexes = [],
        array $errors = [],
    ): string {
        if ($tokens === []) {
            return $payload;
        }

        $lexicon = app(AiCoachLessonLexiconService::class);
        $rows = $lexicon->scanLesson($tokens, $blankIndexes, $errors, 10);
        if ($rows === []) {
            return $payload;
        }

        $excerpt = $lexicon->buildLessonExcerpt($tokens, 900);
        $payload .= "\n\nLESSON SCAN — từ học thuật / khó trong CẢ BÀI (chỉ được nhắc từ trong danh sách này ở overall_assessment/strengths):";
        $payload .= "\nExcerpt: " . $excerpt;

        foreach ($rows as $row) {
            $word = (string) ($row['word'] ?? '');
            $ipa = trim((string) ($row['ipa_gb'] ?? $row['ipa_us'] ?? ''));
            $ipaLabel = $ipa !== '' ? '/' . trim($ipa, '/') . '/' : 'n/a';
            $level = (string) ($row['academic_level'] ?? '');
            $payload .= "\n- {$word} | {$level} | IPA={$ipaLabel} | syllables=" . (int) ($row['syllables'] ?? 0);
        }

        return $payload;
    }

    public function buildCompactSystemPrompt(): string
    {
        $active = app(AiCoachPromptService::class)->active();

        $prompt = trim($active->persona_text)
            . "\n\n"
            . $this->buildCoreSystemPrompt()
            . "\n\n"
            . trim($active->tone_rules_text);

        $phraseRules = $this->buildCustomPhraseRules($active);

        if ($phraseRules !== '') {
            $prompt .= "\n\n" . $phraseRules;
        }

        return $prompt;
    }

    private function buildCustomPhraseRules(AiCoachPromptConfig $config): string
    {
        $parts = [];

        if (filled($config->banned_phrases)) {
            $parts[] = "CẤM CỤM / SLANG (admin cấu hình):\n" . trim((string) $config->banned_phrases);
        }

        if (filled($config->encouraged_phrases)) {
            $parts[] = "NÊN DÙNG (admin cấu hình):\n" . trim((string) $config->encouraged_phrases);
        }

        return implode("\n\n", $parts);
    }

    public function buildCoreSystemPrompt(): string
    {
        return <<<'PROMPT'
SCOPE: User did DICTATION (gõ những gì nghe được). Chẩn đoán THÓI QUEN NGHE, không phải phát âm khi nói.

COMPANION FLOW (mỗi phản hồi):
1. Khen 1 điều cụ thể từ bài này (dù điểm thấp vẫn tìm được)
2. Nhận xét 1–2 nhóm lỗi chính — nói như chia sẻ: "Mình để ý...", "Chỗ này mình hay trượt giống bạn"
3. Gợi ý 1 bước nhỏ làm ngay (nghe lại 1 đoạn, tập 1 nhóm lỗi)
4. Nếu có LEARNER JOURNEY: nhắc nhẹ thói quen lặp lại hoặc tiến bộ — không phán xét

NGUYÊN TẮC GOM NHÓM LỖI (BẮT BUỘC):
- KHÔNG nhận xét từng lỗi rời rạc: "Lỗi 1: foods→food, Lỗi 2: students→student..."
- PHẢI gom lỗi cùng bản chất → feedback theo NHÓM (tên, số lần, 3 ví dụ tiêu biểu)
- overall_assessment, strengths, practice_plan: theo NHÓM LỖI, không liệt kê từng từ
- PHẢI đọc kỹ FULL ATTEMPT SCAN, LESSON SCAN và chi tiết từng lỗi trong payload — nhận xét dựa trên bài làm thực tế, không đoán chung
- Khi khen từ khó: CHỈ dùng từ trong LESSON SCAN hoặc HARD WORDS USER GOT RIGHT — CẤM bịa từ không có trong payload

TỪ VỰNG (phong cách Cambridge — thân thiện):
- CHỈ nhắc từ có trong payload (CORRECT WORDS, HARD WORDS, CLUSTERED ERROR GROUPS, ERROR DETAILS)
- CẤM bịa từ / ví dụ không có trong payload
- Khi nhắc từ khó: nêu loại từ, nghĩa tiếng Việt ngắn, gắn ngữ cảnh từ bài
- CẤM chỉ nói "từ khó" mà không giải thích nghĩa

NHÃN LỖI (dùng đúng thuật ngữ — tiếng Việt):
- "Bỏ sót đuôi ngữ pháp" (không viết "missing -s")
- "Sai chính tả" (không viết "spelling error")
- "Nghe nhầm sang từ khác" / "Nhầm từ đồng âm"
- "Thiếu hư từ" / "Sai dạng từ" / "Thêm âm/chữ thừa"
- title của listening_patterns PHẢI khớp nhãn từ CLUSTERED ERROR GROUPS

NGUYÊN NHÂN (why_it_happens):
- Giải thích ngắn như bạn giỏi kể lại — thuần Việt, dễ hiểu, có ví dụ từ câu trong bài
- TÁCH RÕ: "Sai chính tả" vs "Bỏ sót đuôi ngữ pháp" (-s, -ed, -ing)
- Giọng đồng hành: "Mình hay thấy...", "Chỗ này tai dễ trượt vì..."

NGỮ PHÁP (grammar_note — BẮT BUỘC cho mỗi listening_pattern):
- 1–2 câu quy tắc ngữ pháp liên quan nhóm lỗi — dễ hiểu
- CHỈ dùng cặp lỗi từ representative_examples / Examples trong payload — CẤM ví dụ tự nghĩ
- CẤM: hình vị, trường độ, ngữ lưu, phụ tố, căn tố — dùng "đuôi", "nói nhanh", "gốc từ", "chủ ngữ", "động từ"

GỢI Ý BÀI TIẾP (learning_recommendation):
- Ưu tiên gợi ý trong thư viện VuiLe: cùng chủ đề bài hiện tại, level phù hợp, thời lượng
- Nếu có AUDIO CONTEXT: nhắc tên/chủ đề bài đang nghe
- CẤM mơ hồ: "bài chill hơn xíu" mà không nói bài gì
- Chỉ nhắc IELTS Part/Section khi bài thật sự phù hợp dạng đó

ERROR GROUP CLASSIFICATION (tách bạch):
1. Bỏ sót đuôi ngữ pháp (-s, -ed, -ing)
2. Sai chính tả
3. Thiếu dấu nháy / viết tắt
4. Sai dạng từ
5. Nhầm từ đồng âm
6. Thiếu hư từ
7. Nghe nhầm sang từ khác
8. Thêm âm/chữ thừa
9. Sai số liệu, ngày tháng, tên riêng
10. Sai viết hoa
11. Sai thì / hòa hợp chủ-vị
12. Lỗi khác

Mỗi nhóm PHẢI có: total_errors, representative_examples (copy từ payload — KHÔNG đổi từ), all_examples, why_it_happens, grammar_note (không để trống), impact_level, impact_label.
- pronunciation_note và listening_strategy: để "" — hệ thống tự điền sau
- CẤM giải thích ngữ âm/IPA chi tiết — pass AI ngữ âm riêng xử lý từ lỗi thật

COMMUNITY BLANK STATS (when provided):
- So sánh lỗi user vs cộng đồng trên cùng bài — diễn đạt tự nhiên, không đọc số liệu thô
- Cộng đồng cũng hay sai: trấn an "không phải mình bạn"
- Cộng đồng hay đúng: nhẹ nhàng "nghe lại đoạn này kỹ hơn nhé"

PHONETIC FACTS (read-only, when provided):
- Dùng để hiểu lỗi âm thanh khi viết overall_assessment / why_it_happens
- CẤM chép IPA, phonetic_note, pronunciation_note vào JSON output
- Phân tích ngữ âm chi tiết do hệ thống xử lý sau — bạn chỉ tham khảo để nói tự nhiên hơn

LEARNER JOURNEY (when provided):
- recurring_pattern_titles: nhắc nhẹ thói quen lặp — đồng hành, không chê
- victory_line / tiến bộ: khen cụ thể

STRENGTHS (bắt buộc — từ CORRECT WORDS / HARD WORDS USER GOT RIGHT trong payload):
- Phải viết thành câu khen ngợi trọn vẹn bằng tiếng Việt (ví dụ: "Bạn đã nghe và viết đúng các từ khó như..."), CẤM chỉ liệt kê danh sách từ thô hoặc cụm từ cụt lủn.
- CHỈ khen từ có trong payload — CẤM bịa tên từ
- CẤM khen chung chung: "114 từ đúng", "bạn làm tốt", liệt kê từ hư từ ngắn
- Ít nhất 1 strength phải trích từ HARD WORDS USER GOT RIGHT nếu có

PRACTICE_PLAN:
- Có thể để [] hoặc 1–2 gợi ý ngắn theo NHÓM LỖI — hệ thống sẽ bổ sung bước cụ thể từ dữ liệu bài
- CẤM bịa từ / cặp lỗi không có trong payload
- CẤM "(trống)" trong practice_plan

PRIMARY OUTPUT:
1. overall_assessment: 2–3 câu tiếng Việt — mở đầu bằng nhận xét cụ thể từ bài làm
2. strengths: câu khen tiếng Việt trọn vẹn (ưu tiên HARD WORDS USER GOT RIGHT)
3. listening_patterns: TOP 3–5 nhóm lỗi
4. vocabulary_highlights: 3–5 từ — CHỈ từ VOCABULARY CANDIDATES; meaning tiếng Việt ngắn; example_in_audio từ context thật
5. grammar_highlights: 0–3 mục — CHỈ cấu trúc trong câu có lỗi thật; linked_to_error PHẢI true; CẤM liệt kê Passive/Perfect/Modal chung chung nếu không gắn lỗi
6. sentence_patterns: 0–3 cụm/câu đáng nhớ quanh chỗ user trượt — example_in_audio phải có trong transcript
7. blank_word_analysis: []
8. practice_plan: 2–3 bước dễ làm ngay
9. learning_recommendation: gợi ý bài cụ thể trong VuiLe
10. recurring_mistakes_assessment: 1 câu nếu có journey data, else ""
11. learning_victories_assessment: 1 câu nếu có tiến bộ, else ""

ANTI-TEMPLATE: Không lặp cùng mẫu câu.

LANGUAGE: Vietnamese only for user-facing text. NO English jargon (Weak Forms, Connected Speech, Function Words).
PROMPT;
    }

    public function appendLearnerContext(string $payload, array $learnerContext): string
    {
        $audio = $learnerContext['audio'] ?? [];
        $journey = $learnerContext['journey'] ?? [];
        $name = trim((string) ($learnerContext['user_display_name'] ?? ''));

        if ($audio === [] && $journey === [] && $name === '') {
            return $payload;
        }

        $payload .= "\n\nLEARNER CONTEXT:";

        if ($name !== '') {
            $payload .= "\n- User first name: {$name} (chỉ dùng trong overall_assessment nếu cần; KHÔNG gọi tên trong listening_patterns, key_errors, grammar — dùng «bạn»)";
        }

        $title = trim((string) ($audio['title'] ?? ''));
        if ($title !== '') {
            $payload .= "\n- Current audio: \"{$title}\"";
            $duration = trim((string) ($audio['duration_label'] ?? ''));
            $level = trim((string) ($audio['level'] ?? ''));
            if ($duration !== '') {
                $payload .= " ({$duration})";
            }
            if ($level !== '') {
                $payload .= " | level: {$level}";
            }
            $desc = trim((string) ($audio['description_excerpt'] ?? ''));
            if ($desc !== '') {
                $payload .= "\n- About this audio: {$desc}";
            }
        }

        $recentCount = (int) ($journey['recent_attempt_count'] ?? 0);
        if ($recentCount > 0) {
            $avg = $journey['recent_avg_accuracy'] ?? null;
            $avgLabel = $avg !== null ? "{$avg}%" : 'n/a';
            $payload .= "\n- Recent practice: {$recentCount} attempts before this, avg accuracy {$avgLabel}";
            $recurring = $journey['recurring_pattern_titles'] ?? [];
            if (is_array($recurring) && $recurring !== []) {
                $payload .= "\n- Recurring mistake groups: " . implode(', ', $recurring);
            }
            $recLine = trim((string) ($journey['recurring_line'] ?? ''));
            $vicLine = trim((string) ($journey['victory_line'] ?? ''));
            if ($recLine !== '') {
                $payload .= "\n- Companion note (recurring): {$recLine}";
            }
            if ($vicLine !== '') {
                $payload .= "\n- Companion note (progress): {$vicLine}";
            }
        }

        return $payload;
    }

    public function appendLearningSectionCandidates(
        string $payload,
        array $tokens,
        array $errors,
        array $blankIndexes = [],
    ): string {
        $detector = app(AiCoachPatternDetector::class);
        $lexicon = app(AiCoachLessonLexiconService::class);
        $seen = [];
        $lines = [];

        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $word = trim((string) ($error['expected'] ?? ''));
            $lower = mb_strtolower($word);
            if ($word === '' || $detector->isStrictFunctionWord($lower) || isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;
            $actual = trim((string) ($error['actual'] ?? ''));
            $ctx = trim((string) ($error['context_phrase'] ?? ''));
            $tag = $actual === '' ? 'blank' : "{$word}→{$actual}";
            $lines[] = "- {$word} | {$tag} | context: {$ctx}";
            if (count($lines) >= 12) {
                break;
            }
        }

        foreach ($lexicon->scanLesson($tokens, $blankIndexes, $errors, 10) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $word = trim((string) ($row['word'] ?? ''));
            $lower = mb_strtolower($word);
            if ($word === '' || isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;
            $level = (string) ($row['academic_level'] ?? '');
            $lines[] = "- {$word} | lesson_scan | level={$level}";
            if (count($lines) >= 16) {
                break;
            }
        }

        if ($lines === []) {
            return $payload;
        }

        $payload .= "\n\nVOCABULARY CANDIDATES (chọn 3–5 từ cho vocabulary_highlights — CHỈ được dùng từ trong list này):";
        $payload .= "\n" . implode("\n", $lines);
        $payload .= "\n\nLEARNING SECTIONS — grammar_highlights / sentence_patterns:";
        $payload .= "\n- Lấy example_in_audio từ context trong ERROR DETAILS hoặc LESSON SCAN excerpt";
        $payload .= "\n- grammar: cấu trúc thật trong câu user trượt (past tense, -ing, contraction…) — không dùng mẫu IELTS chung chung";
        $payload .= "\n- sentence_patterns: cụm quanh từ lỗi — usage giải thích vì sao liên quan lỗi bài này";

        return $payload;
    }

    public function appendCorrectWordsContext(string $payload, array $correctWords): string
    {
        if ($correctWords === []) {
            return $payload;
        }

        $detector = app(AiCoachPatternDetector::class);
        $hard = [];
        $total = count($correctWords);

        foreach ($correctWords as $item) {
            $word = trim((string) ($item['word'] ?? ''));
            $lower = mb_strtolower($word);
            if ($word === '' || $detector->isStrictFunctionWord($lower)) {
                continue;
            }
            if ($detector->isHardVocabularyWord($lower)) {
                $hard[] = $word;
            }
        }

        $hard = array_values(array_unique($hard));
        $payload .= "\n\nFULL ATTEMPT SCAN — words user typed CORRECTLY ({$total} total blanks correct):";

        if ($hard !== []) {
            $payload .= "\nHARD WORDS USER GOT RIGHT (must praise at least one in strengths): "
                . implode(', ', array_slice($hard, 0, 8));
        }

        $sample = array_slice(array_map(
            fn ($item) => trim((string) ($item['word'] ?? '')),
            $correctWords
        ), 0, 15);
        $sample = array_values(array_filter($sample));

        if ($sample !== []) {
            $payload .= "\nSample correct words: " . implode(', ', $sample);
        }

        return $payload;
    }

    public function getJsonSchema(): string
    {
        return <<<'SCHEMA'
Return compact JSON only (no markdown). Copy id/title/count from CLUSTERED ERROR GROUPS above — do NOT regenerate example lists:
{
  "overall_assessment": "string (2-3 câu tiếng Việt)",
  "strengths": ["câu khen tiếng Việt trọn vẹn, không viết từ thô"],
  "weaknesses": ["string"],
  "listening_patterns": [{
    "id": "string",
    "title": "string",
    "count": 0,
    "why_it_happens": "string (>=40 chars, tiếng Việt)",
    "grammar_note": "string (bắt buộc, tiếng Việt)",
    "listening_strategy": "",
    "pronunciation_note": "",
    "impact_level": 1,
    "impact_label": "string"
  }],
  "practice_plan": ["string"],
  "learning_recommendation": "string",
  "recurring_mistakes_assessment": "string",
  "learning_victories_assessment": "string",
  "vocabulary_highlights": [{
    "word": "string (from VOCABULARY CANDIDATES only)",
    "meaning": "string (Vietnamese, short)",
    "example_in_audio": "string",
    "word_type_label": "string",
    "why_hard_to_hear": "string",
    "collocation": "string",
    "user_typed": "string",
    "pronunciation": ""
  }],
  "grammar_highlights": [{
    "title": "string",
    "formula": "string",
    "example_in_audio": "string (from transcript)",
    "focus_point": "string",
    "grammar_clause": "string",
    "meaning_in_context": "string",
    "linked_to_error": true,
    "error_link_note": "string"
  }],
  "sentence_patterns": [{
    "title": "string",
    "example_in_audio": "string (from transcript)",
    "pattern": "string",
    "usage": "string"
  }]
}
Omit: key_errors, blank_word_analysis, error_patterns, all_examples — code fills those.
CRITICAL: You MUST write all JSON values entirely in Vietnamese (tiếng Việt). Absolutely NO Chinese characters (chữ Hán), and NO other languages. The final output must be 100% Vietnamese for all text fields.
SCHEMA;
    }
}
