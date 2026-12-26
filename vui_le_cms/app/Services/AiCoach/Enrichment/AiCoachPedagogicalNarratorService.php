<?php

namespace App\Services\AiCoach\Enrichment;

use App\Services\AiCoach\Llm\AiCoachNarratorPromptBuilder;
use App\Services\AiCoach\Llm\AiCoachPromptService;
use App\Services\AiCoach\Phonetics\AiCoachPhoneticFocusService;
use App\Services\AiCoach\Phonetics\AiCoachPronunciationAnalysisGate;
use App\Services\AiCoach\Validation\AiCoachPhoneticValidator;
use App\Services\AiCoach\Phonetics\IpaLookupService;
use App\Services\AiCoach\Support\AiCoachAcademicWordHelper;
use App\Services\AiCoach\Phonetics\AiCoachConnectedSpeechCopy;
use App\Services\OllamaService;
use Illuminate\Support\Facades\Log;

class AiCoachPedagogicalNarratorService
{
    public function __construct(
        private readonly OllamaService $ollamaService,
        private readonly AiCoachPromptService $promptService,
        private readonly AiCoachNarratorPromptBuilder $narratorPromptBuilder,
        private readonly AiCoachPhoneticFocusService $phoneticFocus,
        private readonly AiCoachPhoneticValidator $phoneticValidator,
        private readonly IpaLookupService $ipaLookup,
        private readonly AiCoachAcademicWordHelper $academicWordHelper,
    ) {}

    private function narratorConfig(string $key, int $default): int
    {
        return max(1, (int) config("ai_coach.narrator.{$key}", $default));
    }

    public function narrate(array $errorFacts, array $academicFacts = [], string $lessonExcerpt = ''): array
    {
        $phoneticFacts = array_values(array_filter(
            $errorFacts,
            fn (array $f) => trim((string) ($f['actual'] ?? '')) !== ''
                && app(AiCoachPronunciationAnalysisGate::class)->isEligible($f),
        ));

        $pronunciationAnalysis = $this->buildPronunciationAnalysis($phoneticFacts);
        $academicWords = $this->buildAcademicWords($academicFacts);

        if ($this->promptService->isAiEnabled() && $this->ollamaService->healthCheck()) {
            $pronunciationNarratives = $this->callOllamaForPronunciationFacts(array_slice($phoneticFacts, 0, 8));
            $pronunciationAnalysis = $this->mergePronunciationNarratives($pronunciationAnalysis, $pronunciationNarratives);

            $aiNarratives = $this->callOllamaForAcademicFacts(
                array_slice($academicFacts, 0, 8),
                $lessonExcerpt,
            );
            $academicWords = $this->mergeAcademicNarratives($academicWords, $aiNarratives);
        }

        return [
            'pronunciation_analysis' => $this->validatePronunciationOutput($pronunciationAnalysis, $phoneticFacts),
            'academic_words' => $this->retryEmptyAcademicMeanings(
                $this->validateAcademicOutput($academicWords),
                $lessonExcerpt,
            ),
        ];
    }

    private function buildPronunciationAnalysis(array $facts): array
    {
        $result = [];
        $limit = (int) config('ai_coach.report.max_pronunciation_items', 8);

        foreach (array_slice($facts, 0, $limit) as $fact) {
            $word = trim((string) ($fact['word'] ?? ''));
            if ($word === '') {
                continue;
            }

            $analysis = $this->phoneticFocus->buildListeningCoachingAnalysis($fact);
            if (trim($analysis) === '') {
                continue;
            }

            $result[] = [
                'word' => $word,
                'actual' => trim((string) ($fact['actual'] ?? '')),
                'ipa_gb' => $fact['ipa_gb'] ?? null,
                'ipa_us' => $fact['ipa_us'] ?? null,
                'phonetic_focus' => (string) ($fact['phonetic_focus'] ?? ''),
                'missing_phoneme' => (string) ($fact['missing_phoneme'] ?? ''),
                'missing_segment' => (string) ($fact['missing_segment'] ?? ''),
                'context_phrase' => trim((string) ($fact['context_phrase'] ?? '')),
                'listening_vs_typing' => (string) ($fact['listening_vs_typing'] ?? 'unknown'),
                'analysis' => $analysis,
            ];
        }

        return $result;
    }

    private function buildAcademicWords(array $facts): array
    {
        $result = [];

        foreach ($facts as $fact) {
            $word = trim((string) ($fact['word'] ?? ''));
            if ($word === '') {
                continue;
            }

            $result[] = [
                'word' => $word,
                'ipa_gb' => $fact['ipa_gb'] ?? null,
                'ipa_us' => $fact['ipa_us'] ?? null,
                'pronunciation' => $this->ipaLookup->formatDisplayForLearner(
                    is_string($fact['ipa_gb'] ?? null) ? $fact['ipa_gb'] : null,
                    is_string($fact['ipa_us'] ?? null) ? $fact['ipa_us'] : null,
                ),
                'meaning' => $this->resolveInitialAcademicMeaning($word),
                'why_hard_to_hear' => $this->buildAcademicWhyHard($fact),
                'example_in_audio' => trim((string) ($fact['example_in_audio'] ?? '')),
                'syllables' => (int) ($fact['syllables'] ?? 0),
                'whisper_confidence' => $fact['whisper_confidence'] ?? null,
                'confidence_label' => (string) ($fact['confidence_label'] ?? 'unknown'),
                'academic_level' => (string) ($fact['academic_level'] ?? ''),
                'phonetic_focus' => (string) ($fact['phonetic_focus'] ?? 'multi_syllable_vocabulary'),
                'difficulty_signals' => $fact['difficulty_signals'] ?? [],
                'user_got_wrong' => (bool) ($fact['user_got_wrong'] ?? false),
                'is_blank' => (bool) ($fact['is_blank'] ?? false),
            ];
        }

        return $result;
    }

    private function resolveInitialAcademicMeaning(string $word): string
    {
        $gloss = $this->academicWordHelper->lookupGloss($word);
        if ($gloss === null) {
            return '';
        }

        $meaning = "{$word} — {$gloss}";

        return $this->phoneticValidator->isValidAcademicMeaning($meaning, $word) ? $meaning : $gloss;
    }

    private function buildAcademicWhyHard(array $fact): string
    {
        $word = trim((string) ($fact['word'] ?? ''));
        $syllables = (int) ($fact['syllables'] ?? 0);
        $ipaGb = is_string($fact['ipa_gb'] ?? null) ? trim($fact['ipa_gb']) : '';
        $ipaUs = is_string($fact['ipa_us'] ?? null) ? trim($fact['ipa_us']) : '';
        $ipa = $this->ipaLookup->pickReferenceRaw($ipaGb ?: null, $ipaUs ?: null);
        $p = isset($fact['whisper_confidence']) ? (float) $fact['whisper_confidence'] : null;
        $parts = [];

        if ($ipa !== '') {
            $parts[] = "«{$word}» đọc {$ipa}";
        }
        if ($syllables >= 3) {
            $parts[] = "Từ {$syllables} âm tiết — âm tiết phụ dễ bị nói nhanh hoặc nuốt.";
        }
        if ($p !== null && $p <= (float) config('ai_coach.confidence.acoustic_low', 0.60)) {
            $parts[] = 'Đoạn audio này khá khó nghe — thử nghe chậm lại.';
        }

        $example = trim((string) ($fact['example_in_audio'] ?? ''));
        if ($example !== '') {
            $parts[] = 'Trong bài: ' . app(AiCoachConnectedSpeechCopy::class)->quote(mb_substr($example, 0, 72)) . '.';
        }

        return implode(' ', $parts) ?: 'Từ dài / nhiều âm tiết — nghe chậm để bắt đủ ranh giới âm.';
    }

    private function callOllamaForPronunciationFacts(array $facts): array
    {
        if ($facts === []) {
            return [];
        }

        $payload = [];
        foreach ($facts as $index => $fact) {
            $payload[] = [
                'id' => $index,
                'expected' => $fact['word'] ?? '',
                'actual' => $fact['actual'] ?? '',
                'context_left' => $fact['context_left'] ?? '',
                'context_right' => $fact['context_right'] ?? '',
                'connected_speech_hint' => $fact['connected_speech_hint'] ?? '',
                'ipa_linking_phrase' => $fact['ipa_linking_phrase'] ?? '',
                'speech_pace_hint' => $fact['speech_pace_hint'] ?? '',
                'whisper_p' => $fact['whisper_confidence'] ?? null,
                'ipa_expected' => $this->ipaLookup->pickReferenceRaw($fact['ipa_gb'] ?? null, $fact['ipa_us'] ?? null),
                'ipa_actual' => $this->ipaLookup->pickReferenceRaw($fact['actual_ipa_gb'] ?? null, $fact['actual_ipa_us'] ?? null),
                'ipa_dict_comparison' => $fact['ipa_dict_comparison'] ?? '',
                'expected_ipa_slug' => $fact['expected_ipa_slug'] ?? '',
                'actual_ipa_slug' => $fact['actual_ipa_slug'] ?? '',
                'shared_ipa_span' => $fact['shared_ipa_span'] ?? '',
                'homophone_near' => (bool) ($fact['homophone_near'] ?? false),
                'start_ms' => $fact['start_ms'] ?? null,
                'end_ms' => $fact['end_ms'] ?? null,
                'gap_to_next_ms' => $fact['gap_to_next_ms'] ?? null,
            ];
        }

        $pronBatch = $this->narratorConfig('pronunciation_batch_size', 1);
        $result = [];

        try {
            foreach (array_chunk($payload, $pronBatch) as $batch) {
                $json = json_encode($batch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $prompt = $this->narratorPromptBuilder->build($batch, (string) $json);

                if ((bool) config('ai_coach.debug.log_prompts', false)) {
                    Log::debug('AI Coach narrator prompt', [
                        'batch_size' => count($batch),
                        'prompt_chars' => mb_strlen($prompt),
                    ]);
                }

                $raw = $this->ollamaService->generate($prompt, 'json', ['temperature' => 0.12, 'num_predict' => 1200]);
                if (! $raw) {
                    continue;
                }

                $decoded = $this->decodeJson($raw);
                if ($decoded === null) {
                    continue;
                }

                foreach ($decoded['narratives'] ?? [] as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $id = (int) ($item['id'] ?? -1);
                    if (! isset($batch[$id])) {
                        continue;
                    }
                    $word = mb_strtolower(trim((string) ($batch[$id]['expected'] ?? '')));
                    if ($word === '') {
                        continue;
                    }

                    $result[$word] = trim((string) ($item['analysis'] ?? ''));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AI Coach pronunciation narrator skipped: ' . $e->getMessage());
        }

        return $result;
    }

    private function mergePronunciationNarratives(array $base, array $narratives): array
    {
        $gate = app(AiCoachPronunciationAnalysisGate::class);
        $siblingWords = array_values(array_filter(array_map(
            fn (array $row) => mb_strtolower(trim((string) ($row['word'] ?? ''))),
            $base,
        )));

        foreach ($base as $index => $item) {
            $key = mb_strtolower(trim((string) ($item['word'] ?? '')));
            $ai = trim($narratives[$key] ?? '');

            if ($ai === '' || $gate->isTypingLearnerCopy($ai)) {
                continue;
            }

            $ai = $this->phoneticFocus->stripAnalysisArrowPrefix($ai);

            if ($this->phoneticValidator->isValidContextualErrorAnalysis($ai, $item, $siblingWords)
                || $this->phoneticValidator->isValidPronunciationAnalysis($ai, $item, $siblingWords)) {
                $base[$index]['analysis'] = $this->ipaLookup->normalizeUserFacingLabels($ai);
            }
        }

        return $base;
    }

    private function callOllamaForAcademicFacts(array $facts, string $lessonExcerpt = ''): array
    {
        if ($facts === []) {
            return [];
        }

        $payload = [];
        foreach ($facts as $index => $fact) {
            $ipaUs = trim((string) ($fact['ipa_us'] ?? ''));
            $ipaGb = trim((string) ($fact['ipa_gb'] ?? ''));
            $payload[] = [
                'id' => $index,
                'word' => $fact['word'] ?? '',
                'ipa' => $this->ipaLookup->primarySlug(
                    is_string($fact['ipa_gb'] ?? null) ? $fact['ipa_gb'] : null,
                    is_string($fact['ipa_us'] ?? null) ? $fact['ipa_us'] : null,
                ),
                'syllables' => $fact['syllables'] ?? null,
                'academic_level' => $fact['academic_level'] ?? '',
                'example_in_audio' => $fact['example_in_audio'] ?? '',
                'why_hard_seed' => $fact['phonetic_seed'] ?? null,
            ];
        }

        $result = [];
        $excerpt = trim($lessonExcerpt);
        if (mb_strlen($excerpt) > 1000) {
            $excerpt = mb_substr($excerpt, 0, 997) . '...';
        }

        try {
            foreach (array_chunk($payload, $this->narratorConfig('academic_batch_size', 4)) as $batch) {
                $json = json_encode($batch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $prompt = <<<PROMPT
Bạn là VuiLe — chọn từ HỌC THUẬT / KHÓ NGHE trong bài nghe (đã quét cả transcript).

LESSON EXCERPT:
{$excerpt}

ITEMS (mỗi từ đã có IPA chuẩn — KHÔNG tự sinh IPA mới):
{$json}

Với MỖI item (mỗi id = ĐÚNG MỘT từ trong trường word):
- meaning_vi: BẮT BUỘC — loại từ + nghĩa tiếng Việt ngắn (vd. "danh từ — trách nhiệm"). KHÔNG viết "N âm tiết trong bài nghe".
- why_hard_to_hear: 2 câu — nhắc ĐÚNG MỘT IPA từ trường ipa (không liệt kê nhiều biến thể), giải thích vì sao khó nghe trong excerpt
- pronunciation_tip: 1 câu hướng dẫn đọc (trọng âm), dùng IPA đã cho

CẤM: gộp hai từ, đổi word, ngữ pháp đuôi -s/-ed/-ing, tự sinh IPA mới.
CẤM: meaning_vi mở đầu bằng tên từ tiếng Anh khác với word của item.

{"narratives":[{"id":0,"why_hard_to_hear":"...","meaning_vi":"...","pronunciation_tip":"..."}]}
PROMPT;

                $raw = $this->ollamaService->generate($prompt, 'json', ['temperature' => 0.12, 'num_predict' => 900]);
                if (! $raw) {
                    continue;
                }

                $decoded = json_decode($raw, true);
                if (! is_array($decoded)) {
                    continue;
                }

                foreach ($decoded['narratives'] ?? [] as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $id = (int) ($item['id'] ?? -1);
                    if (! isset($batch[$id])) {
                        continue;
                    }
                    $word = mb_strtolower(trim((string) ($batch[$id]['word'] ?? '')));
                    if ($word === '') {
                        continue;
                    }

                    $why = $this->phoneticValidator->sanitizeOrEmpty((string) ($item['why_hard_to_hear'] ?? ''));
                    if ($why !== '' && ! $this->phoneticValidator->isValidAcademicNarrative($why, $word)) {
                        $why = '';
                    }

                    $meaning = trim((string) ($item['meaning_vi'] ?? ''));
                    if ($meaning !== '' && ! $this->phoneticValidator->isValidAcademicMeaning($meaning, $word)) {
                        $meaning = '';
                    }

                    $result[$word] = [
                        'why_hard_to_hear' => $why,
                        'meaning_vi' => $meaning,
                        'pronunciation_tip' => trim((string) ($item['pronunciation_tip'] ?? '')),
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AI Coach academic narrator skipped: ' . $e->getMessage());
        }

        return $result;
    }

    private function mergeAcademicNarratives(array $base, array $narratives): array
    {
        foreach ($base as $index => $item) {
            $key = mb_strtolower(trim((string) ($item['word'] ?? '')));
            $ai = $narratives[$key] ?? [];
            $whyAi = trim($ai['why_hard_to_hear'] ?? '');
            if ($whyAi !== '' && $this->phoneticValidator->isValidAcademicNarrative($whyAi, $key)) {
                $base[$index]['why_hard_to_hear'] = $whyAi;
            }
            if (($ai['meaning_vi'] ?? '') !== '' && $this->phoneticValidator->isValidAcademicMeaning((string) $ai['meaning_vi'], $key)) {
                $base[$index]['meaning'] = $ai['meaning_vi'];
            }
            $tip = trim((string) ($ai['pronunciation_tip'] ?? ''));
            if ($tip !== '' && $this->phoneticValidator->isPhoneticsOnly($tip)) {
                $base[$index]['pronunciation_tip'] = $tip;
            }

            $ipaGb = is_string($base[$index]['ipa_gb'] ?? null) ? $base[$index]['ipa_gb'] : null;
            $ipaUs = is_string($base[$index]['ipa_us'] ?? null) ? $base[$index]['ipa_us'] : null;
            $why = trim((string) ($base[$index]['why_hard_to_hear'] ?? ''));
            if ($why !== '') {
                $base[$index]['why_hard_to_hear'] = $this->ipaLookup->collapseIpaVariantsInText($why, $ipaGb, $ipaUs);
            }
            if ($tip !== '' && $why !== '' && ! str_contains($why, $tip)) {
                $base[$index]['why_hard_to_hear'] = trim($why . ' ' . $tip);
            }
        }

        return $base;
    }

    private function validatePronunciationOutput(array $items, array $sourceFacts = []): array
    {
        $gate = app(AiCoachPronunciationAnalysisGate::class);
        $factByWord = [];
        foreach ($sourceFacts as $fact) {
            $key = mb_strtolower(trim((string) ($fact['word'] ?? '')));
            if ($key !== '') {
                $factByWord[$key] = $fact;
            }
        }

        $validated = [];

        foreach ($items as $item) {
            $word = trim((string) ($item['word'] ?? ''));
            if ($word === '') {
                continue;
            }

            $sourceFact = $factByWord[mb_strtolower($word)] ?? $item;
            if (! $gate->isEligible($sourceFact)) {
                continue;
            }

            $analysis = trim((string) ($item['analysis'] ?? ''));
            $analysis = $this->phoneticFocus->stripAnalysisArrowPrefix($analysis);

            if ($analysis === ''
                || $gate->isTypingLearnerCopy($analysis)
                || ! $this->phoneticValidator->isValidContextualErrorAnalysis($analysis, $sourceFact)
                    && ! $this->phoneticValidator->isValidPronunciationAnalysis($analysis, $sourceFact)) {
                $analysis = $this->phoneticFocus->buildListeningCoachingAnalysis($sourceFact);
            }

            if ($analysis === '' || $gate->isTypingLearnerCopy($analysis)) {
                continue;
            }

            $validated[] = [
                'word' => $word,
                'actual' => trim((string) ($item['actual'] ?? ($sourceFact['actual'] ?? ''))),
                'ipa_gb' => $item['ipa_gb'] ?? ($sourceFact['ipa_gb'] ?? null),
                'ipa_us' => $item['ipa_us'] ?? ($sourceFact['ipa_us'] ?? null),
                'phonetic_focus' => (string) ($item['phonetic_focus'] ?? ($sourceFact['phonetic_focus'] ?? '')),
                'missing_phoneme' => (string) ($item['missing_phoneme'] ?? ($sourceFact['missing_phoneme'] ?? '')),
                'missing_segment' => (string) ($item['missing_segment'] ?? ($sourceFact['missing_segment'] ?? '')),
                'context_phrase' => trim((string) ($item['context_phrase'] ?? ($sourceFact['context_phrase'] ?? ''))),
                'listening_vs_typing' => (string) ($item['listening_vs_typing'] ?? ($sourceFact['listening_vs_typing'] ?? 'listening')),
                'analysis' => $this->ipaLookup->normalizeUserFacingLabels($analysis),
            ];
        }

        return $validated;
    }

    private function validateAcademicOutput(array $items): array
    {
        foreach ($items as $index => $item) {
            $why = trim((string) ($item['why_hard_to_hear'] ?? ''));
            $word = trim((string) ($item['word'] ?? ''));
            $ipaGb = is_string($item['ipa_gb'] ?? null) ? $item['ipa_gb'] : null;
            $ipaUs = is_string($item['ipa_us'] ?? null) ? $item['ipa_us'] : null;

            if ($why !== '' && ! $this->phoneticValidator->isValidAcademicNarrative($why, $word)) {
                $items[$index]['why_hard_to_hear'] = $this->buildAcademicWhyHard([
                    'syllables' => $item['syllables'] ?? 0,
                    'ipa_gb' => $ipaGb,
                    'ipa_us' => $ipaUs,
                    'whisper_confidence' => $item['whisper_confidence'] ?? null,
                    'example_in_audio' => $item['example_in_audio'] ?? '',
                ]);
            } elseif ($why !== '') {
                $items[$index]['why_hard_to_hear'] = $this->ipaLookup->collapseIpaVariantsInText($why, $ipaGb, $ipaUs);
            }

            $meaning = trim((string) ($item['meaning'] ?? ''));
            if ($meaning !== '' && ! $this->phoneticValidator->isValidAcademicMeaning($meaning, $word)) {
                $items[$index]['meaning'] = '';
            }
            if (trim((string) ($items[$index]['meaning'] ?? '')) === '') {
                $items[$index]['meaning'] = $this->fallbackAcademicMeaning($items[$index]);
            }

            $items[$index]['pronunciation'] = $this->ipaLookup->formatDisplayForLearner($ipaGb, $ipaUs);
        }

        return $this->academicWordHelper->sortForReport($items);
    }

    private function fallbackAcademicMeaning(array $item): string
    {
        $word = trim((string) ($item['word'] ?? ''));
        if ($word === '') {
            return '';
        }

        $gloss = $this->academicWordHelper->lookupGloss($word);
        if ($gloss !== null) {
            $candidate = "{$word} — {$gloss}";

            return $this->phoneticValidator->isValidAcademicMeaning($candidate, $word) ? $candidate : $gloss;
        }

        return '';
    }

    private function retryEmptyAcademicMeanings(array $items, string $lessonExcerpt): array
    {
        if (! $this->promptService->isAiEnabled() || ! $this->ollamaService->healthCheck()) {
            return $items;
        }

        foreach ($items as $index => $item) {
            $meaning = trim((string) ($item['meaning'] ?? ''));
            $word = (string) ($item['word'] ?? '');
            if ($meaning !== '' && ! $this->academicWordHelper->isPlaceholderMeaning($meaning, $word)) {
                continue;
            }

            $gloss = $this->academicWordHelper->lookupGloss($word);
            if ($gloss !== null) {
                $candidate = trim($word) . ' — ' . $gloss;
                if ($this->phoneticValidator->isValidAcademicMeaning($candidate, $word)) {
                    $items[$index]['meaning'] = $candidate;
                    continue;
                }
                if ($this->phoneticValidator->isValidAcademicMeaning($gloss, $word)) {
                    $items[$index]['meaning'] = $gloss;
                    continue;
                }
            }

            $retried = $this->retryAcademicMeaningForWord($item, $lessonExcerpt);
            if ($retried !== '' && $this->phoneticValidator->isValidAcademicMeaning($retried, (string) ($item['word'] ?? ''))) {
                $items[$index]['meaning'] = $retried;
            }
        }

        return $items;
    }

    private function retryAcademicMeaningForWord(array $item, string $lessonExcerpt): string
    {
        $word = trim((string) ($item['word'] ?? ''));
        if ($word === '') {
            return '';
        }

        $ipa = $this->ipaLookup->primarySlug(
            is_string($item['ipa_gb'] ?? null) ? $item['ipa_gb'] : null,
            is_string($item['ipa_us'] ?? null) ? $item['ipa_us'] : null,
        );
        $excerpt = trim($lessonExcerpt);
        if (mb_strlen($excerpt) > 600) {
            $excerpt = mb_substr($excerpt, 0, 597) . '...';
        }

        $prompt = <<<PROMPT
Bạn là VuiLe. Chỉ trả JSON một object.

WORD: {$word}
IPA: {$ipa}
EXCERPT: {$excerpt}

Viết meaning_vi: loại từ + nghĩa tiếng Việt của ĐÚNG «{$word}» (bắt buộc nhắc tên từ).
CẤM: nhắc từ tiếng Anh khác, ngữ pháp -s/-ed/-ing.

{"meaning_vi":"..."}
PROMPT;

        try {
            $raw = $this->ollamaService->generate($prompt, 'json', ['temperature' => 0.08, 'num_predict' => 200]);
            if (! $raw) {
                return '';
            }
            $decoded = json_decode($raw, true);

            return trim((string) ($decoded['meaning_vi'] ?? ''));
        } catch (\Throwable) {
            return '';
        }
    }

    private function isGenericAcademicMeaning(string $meaning, string $word): bool
    {
        return $this->academicWordHelper->isPlaceholderMeaning($meaning, $word);
    }

    public function enrichVocabularyHighlights(array $highlights): array
    {
        if ($highlights === [] || ! $this->promptService->isAiEnabled() || ! $this->ollamaService->healthCheck()) {
            return $this->attachIpaToHighlights($highlights);
        }

        $candidates = $this->buildVocabularyCandidates($highlights);
        if ($candidates === []) {
            return $this->attachIpaToHighlights($highlights);
        }

        $meanings = $this->fetchVocabularyMeanings($candidates);

        foreach ($highlights as $index => $item) {
            if (! is_array($item)) {
                continue;
            }
            $key = mb_strtolower(trim((string) ($item['word'] ?? '')));
            if ($key === '') {
                continue;
            }

            $this->attachIpaFields($highlights[$index], (string) ($item['word'] ?? ''));

            $meaning = trim((string) ($meanings[$key] ?? ''));
            if ($meaning === '') {
                continue;
            }
            $existing = trim((string) ($item['meaning'] ?? ''));
            if ($existing === '' || $this->isGenericMeaning($existing)) {
                $highlights[$index]['meaning'] = $meaning;
            }
        }

        return $highlights;
    }

    private function attachIpaToHighlights(array $highlights): array
    {
        foreach ($highlights as $index => $item) {
            if (! is_array($item)) {
                continue;
            }
            $word = trim((string) ($item['word'] ?? ''));
            if ($word === '') {
                continue;
            }
            $this->attachIpaFields($highlights[$index], $word);
        }

        return $highlights;
    }

    private function attachIpaFields(array &$row, string $word): void
    {
        $ipa = $this->ipaLookup->lookup($word);
        if (! empty($ipa['ipa_gb'])) {
            $row['ipa_gb'] = $ipa['ipa_gb'];
        }
        if (! empty($ipa['ipa_us'])) {
            $row['ipa_us'] = $ipa['ipa_us'];
        }
        $ipaDisplay = $this->ipaLookup->primarySlug($ipa['ipa_gb'], $ipa['ipa_us']);
        if ($ipaDisplay !== '' && trim((string) ($row['pronunciation'] ?? '')) === '') {
            $row['pronunciation'] = $ipaDisplay;
        }
    }

    private function buildVocabularyCandidates(array $highlights): array
    {
        $candidates = [];
        foreach ($highlights as $item) {
            if (! is_array($item) || count($candidates) >= $this->narratorConfig('vocab_limit', 8)) {
                break;
            }
            $word = trim((string) ($item['word'] ?? ''));
            if ($word === '') {
                continue;
            }
            $meaning = trim((string) ($item['meaning'] ?? ''));
            if ($meaning !== '' && ! $this->isGenericMeaning($meaning)) {
                continue;
            }

            $candidates[] = [
                'id' => count($candidates),
                'word' => $word,
                'context' => trim((string) ($item['example_in_audio'] ?? '')),
                'kind' => 'vocabulary',
            ];
        }

        return $candidates;
    }

    private function fetchVocabularyMeanings(array $candidates): array
    {
        $result = [];

        try {
            foreach (array_chunk($candidates, $this->narratorConfig('vocab_batch_size', 3)) as $batch) {
                foreach ($batch as $i => $candidate) {
                    $batch[$i]['id'] = $i;
                }
                $raw = $this->ollamaService->generate(
                    $this->buildVocabularyMeaningPrompt($batch),
                    'json',
                    ['temperature' => 0.1, 'num_predict' => 600],
                );
                if (! $raw) {
                    continue;
                }
                $decoded = $this->decodeJson($raw);
                if ($decoded === null) {
                    continue;
                }
                foreach ($decoded['notes'] ?? [] as $note) {
                    if (! is_array($note)) {
                        continue;
                    }
                    $id = (int) ($note['id'] ?? -1);
                    $word = mb_strtolower((string) ($batch[$id]['word'] ?? ''));
                    $meaning = trim((string) ($note['meaning_vi'] ?? ''));
                    if ($word !== '' && $meaning !== '') {
                        $result[$word] = $meaning;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AI Coach vocabulary meaning skipped: ' . $e->getMessage());
        }

        return $result;
    }

    private function buildVocabularyMeaningPrompt(array $candidates): string
    {
        $json = json_encode($candidates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Cho mỗi ITEM (kind=vocabulary), trả JSON với meaning_vi: loại từ + nghĩa tiếng Việt ngắn gọn.
KHÔNG sinh reason, grammar_note, phonetic_note, ipa.

ITEMS:
{$json}

{"notes":[{"id":0,"meaning_vi":"..."}]}
PROMPT;
    }

    private function isGenericMeaning(string $meaning): bool
    {
        return str_contains($meaning, 'từ vựng nội dung — xem ngữ cảnh');
    }

    private function decodeJson(string $raw): ?array
    {
        $clean = trim($raw);
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/s', $clean, $m)) {
            $clean = trim($m[1]);
        }
        $decoded = json_decode($clean, true);

        return $decoded === null ? null : $decoded;
    }
}
