<?php

namespace App\Services\AiCoach\Phonetics;

use App\Services\AiCoach\Support\AiCoachLinkingThresholds;
use App\Services\AiCoach\Validation\AiCoachPhoneticValidator;

class AiCoachPhoneticFocusService
{

    private const AUXILIARY_VERBS = [
        'is', 'am', 'are', 'was', 'were', 'has', 'have', 'had',
        'do', 'does', 'did', 'can', 'could', 'will', 'would', 'shall', 'should',
    ];

    public function __construct(
        private readonly AiCoachPhoneticValidator $phoneticValidator,
        private readonly IpaLookupService $ipaLookup,
        private readonly AiCoachConfusablePhonemeService $confusablePhonemes,
        private readonly AiCoachConnectedSpeechCopy $connectedSpeechCopy,
    ) {}

    public function isExcludedFromPhoneticAnalysis(array $error): bool
    {
        $expected = mb_strtolower(trim((string) ($error['expected'] ?? '')));
        $category = (string) ($error['category'] ?? '');

        if ($expected === '') {
            return true;
        }

        if (preg_match('/\.(com|org|net|edu|gov|uk|io)$/i', $expected)) {
            return true;
        }

        if (str_contains($expected, 'http') || str_contains($expected, 'www.')) {
            return true;
        }

        if (preg_match('/[^a-z\-]/', $expected) && (str_contains($expected, '.') || str_contains($expected, '@'))) {
            return true;
        }

        return in_array($category, ['capitalization', 'extra_words', 'near_sound'], true);
    }

    public function enrich(array $fact): array
    {
        $word = trim((string) ($fact['word'] ?? ''));
        $actual = trim((string) ($fact['actual'] ?? ''));
        $errorType = (string) ($fact['error_type'] ?? '');
        $category = (string) ($fact['category'] ?? 'unknown');
        $p = isset($fact['whisper_confidence']) ? (float) $fact['whisper_confidence'] : null;
        $syllables = (int) ($fact['syllables'] ?? 0);

        $ipa = $this->ipaLookup->lookup($word);
        $fact['ipa_gb'] = $fact['ipa_gb'] ?? $ipa['ipa_gb'];
        $fact['ipa_us'] = $fact['ipa_us'] ?? $ipa['ipa_us'];

        $diffProfile = $this->detectDiffProfile($word, $actual);
        $missingLetters = $diffProfile['missing_letters'];
        $substitution = $diffProfile['substitution'];
        $wordLower = mb_strtolower($word);
        $actualLower = mb_strtolower($actual);
        if ($missingLetters === 'ed'
            && $this->classifySuffixTruncationFocus($word, $actual, $missingLetters) === 'final_consonant') {
            $missingLetters = 'd';
        }

        $fact['diff_type'] = $diffProfile['type'];
        $fact['evidence'] = $diffProfile['evidence'];

        $focus = $this->resolvePhoneticFocus(
            $word,
            $actual,
            $errorType,
            $category,
            $missingLetters,
            $syllables,
            $fact,
            $substitution,
            $diffProfile['type'],
        );
        $missingPhoneme = $this->resolveMissingPhoneme($word, $actual, $focus, $missingLetters, $substitution, $fact['ipa_gb'] ?? null);

        $fact['missing_segment'] = $missingLetters !== ''
            ? $missingLetters
            : ($substitution['label'] ?? '');
        $fact['missing_phoneme'] = $missingPhoneme;
        $fact['phonetic_focus'] = $focus;
        $fact['listening_vs_typing'] = $diffProfile['type'] === 'typing_slip'
            ? 'typing'
            : $this->inferListeningVsTyping($p);
        $fact['listening_acoustic_tip'] = $this->confusablePhonemes->buildListeningAcousticTip(
            $p,
            $diffProfile['type'],
            $actual,
        );

        if ($actual !== '') {
            $actualIpaLookup = $this->ipaLookup->lookup($actual);
            $fact['actual_ipa_gb'] = $actualIpaLookup['ipa_gb'];
            $fact['actual_ipa_us'] = $actualIpaLookup['ipa_us'];
        }

        $confusion = $this->confusablePhonemes->analyzePair(
            $word,
            $actual,
            is_string($fact['ipa_gb'] ?? null) ? $fact['ipa_gb'] : null,
            is_string($fact['ipa_us'] ?? null) ? $fact['ipa_us'] : null,
            $diffProfile['type'],
            $substitution['label'] ?? null,
            is_string($fact['actual_ipa_gb'] ?? null) ? $fact['actual_ipa_gb'] : null,
            is_string($fact['actual_ipa_us'] ?? null) ? $fact['actual_ipa_us'] : null,
        );
        $fact['confusable_phoneme'] = (bool) ($confusion['confusable'] ?? false);
        $fact['phoneme_diff_list'] = $confusion['phoneme_diff_list'] ?? [];
        $fact['ipa_distance'] = $confusion['ipa_distance'] ?? null;
        $fact['confusion_source'] = $confusion['source'] ?? '';
        $fact['spelling_phonetic_tip'] = trim((string) ($confusion['spelling_phonetic_tip'] ?? ''));
        $fact['ipa_dict_comparison'] = trim((string) ($confusion['ipa_dict_comparison'] ?? ''));
        $fact['homophone_near'] = (bool) ($confusion['homophone_near'] ?? false);
        $fact['shared_ipa_span'] = trim((string) ($confusion['shared_ipa_span'] ?? ''));
        $fact['actual_ipa_slug'] = trim((string) ($confusion['actual_ipa'] ?? ''));
        if ($fact['actual_ipa_slug'] === '' && $actual !== '') {
            $fact['actual_ipa_slug'] = $this->ipaLookup->primarySlug(
                is_string($fact['actual_ipa_gb'] ?? null) ? $fact['actual_ipa_gb'] : null,
                is_string($fact['actual_ipa_us'] ?? null) ? $fact['actual_ipa_us'] : null,
            );
        }
        $fact['expected_ipa_slug'] = trim((string) ($confusion['expected_ipa'] ?? ''));
        if ($fact['expected_ipa_slug'] === '') {
            $fact['expected_ipa_slug'] = $this->ipaLookup->primarySlug(
                is_string($fact['ipa_gb'] ?? null) ? $fact['ipa_gb'] : null,
                is_string($fact['ipa_us'] ?? null) ? $fact['ipa_us'] : null,
            );
        }

        if ($fact['confusable_phoneme'] && $focus !== 'consonant_substitution') {
            $fact['phonetic_focus'] = 'confusable_phoneme';
        }

        $fact['listening_hint'] = $fact['listening_acoustic_tip'];
        $fact['whisper_assessment'] = $fact['listening_acoustic_tip'];

        return $fact;
    }

    public function detectDiffProfile(string $expected, string $actual): array
    {
        $expectedLower = mb_strtolower(trim($expected));
        $actualLower = mb_strtolower(trim($actual));

        if ($actualLower === '') {
            return [
                'type' => 'missing_word',
                'missing_letters' => '',
                'substitution' => null,
                'evidence' => ['blank_answer'],
            ];
        }

        if ($expectedLower === $actualLower) {
            return [
                'type' => 'exact_match',
                'missing_letters' => '',
                'substitution' => null,
                'evidence' => [],
            ];
        }

        if ($this->normalizeFormatting($expectedLower) === $this->normalizeFormatting($actualLower)) {
            return [
                'type' => 'formatting',
                'missing_letters' => '',
                'substitution' => null,
                'evidence' => ['punctuation_only_diff'],
            ];
        }

        if (str_starts_with($expectedLower, $actualLower)) {
            $missing = mb_substr($expectedLower, mb_strlen($actualLower));
            $actualLen = mb_strlen($actualLower);
            $missingLen = mb_strlen($missing);
            if ($actualLen < 3 && $missingLen >= 3) {
                return [
                    'type' => 'whole_word_substitution',
                    'missing_letters' => '',
                    'substitution' => null,
                    'evidence' => ['short_prefix_only'],
                ];
            }

            return [
                'type' => 'suffix_truncation',
                'missing_letters' => $missing,
                'substitution' => null,
                'evidence' => ['prefix_match'],
            ];
        }

        if (str_starts_with($actualLower, $expectedLower)) {
            return [
                'type' => 'char_insertion',
                'missing_letters' => mb_substr($actualLower, mb_strlen($expectedLower)),
                'substitution' => null,
                'evidence' => ['extra_suffix'],
            ];
        }

        $substitution = $this->detectConsonantSubstitution($expectedLower, $actualLower);
        if ($substitution !== null) {
            if ($this->isTypingSlip($substitution)) {
                return [
                    'type' => 'typing_slip',
                    'missing_letters' => '',
                    'substitution' => $substitution,
                    'evidence' => ['keyboard_l_slip'],
                ];
            }

            return [
                'type' => 'char_substitution',
                'missing_letters' => '',
                'substitution' => $substitution,
                'evidence' => ['single_char_diff'],
            ];
        }

        return [
            'type' => 'whole_word_substitution',
            'missing_letters' => '',
            'substitution' => null,
            'evidence' => ['multi_char_diff'],
        ];
    }

    public function buildAnalysisSeed(array $fact): string
    {
        $word = trim((string) ($fact['word'] ?? ''));
        $actual = trim((string) ($fact['actual'] ?? ''));
        if ($word === '' || $actual === '') {
            return '';
        }

        $contextLeft = trim((string) ($fact['context_left'] ?? ''));
        $contextRight = trim((string) ($fact['context_right'] ?? ''));
        $diffType = (string) ($fact['diff_type'] ?? '');
        $missingSegment = trim((string) ($fact['missing_segment'] ?? ''));
        $p = isset($fact['whisper_confidence']) ? (float) $fact['whisper_confidence'] : null;
        $gap = isset($fact['gap_to_next_ms']) && is_numeric($fact['gap_to_next_ms'])
            ? (int) $fact['gap_to_next_ms']
            : null;

        $rightHead = $contextRight !== '' ? explode(' ', $contextRight)[0] : '';
        $contextChain = trim(implode(' ', array_filter([$contextLeft, $word, $contextRight])));
        $family = (string) ($fact['error_family'] ?? '');
        $linked = AiCoachLinkingThresholds::isTightGap($gap);
        $separate = AiCoachLinkingThresholds::isSeparateGap($gap);
        $rejectHint = $separate || ($gap === null && $p !== null && $p >= 0.9);
        $ipaLink = trim((string) ($fact['ipa_linking_phrase'] ?? ''));
        $qWord = $this->connectedSpeechCopy->quote($word);
        $qActual = $this->connectedSpeechCopy->quote($actual);
        $qRight = $this->connectedSpeechCopy->quote($rightHead);

        $ipaDictCmp = trim((string) ($fact['ipa_dict_comparison'] ?? ''));
        $homophoneNear = (bool) ($fact['homophone_near'] ?? false);

        if ($ipaDictCmp !== '' && $homophoneNear && ! in_array($family, ['listening_linked', 'listening_linked_suffix', 'listening_linked_final'], true)) {
            $sentence2 = $p !== null && $p < 0.6
                ? 'Đoạn này khá khó nghe — nghe lại cụm quanh từ lỗi.'
                : 'Nghe lại cụm quanh từ lỗi — dựa thêm nghĩa câu để chọn đúng từ.';
            $body = trim("{$ipaDictCmp}. {$sentence2}");

            return "{$word} → {$actual}: {$body}.";
        }

        if (in_array($family, ['listening_linked', 'listening_linked_suffix', 'listening_linked_final'], true) && $rightHead !== '') {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $suffixNote = $ipaLink !== ''
                ? $ipaLink
                : $this->suffixLinkingNote($word, $missingSegment, (string) ($fact['phonetic_focus'] ?? ''), $rightHead, $fact);
            $phoneme = $this->shortMissingPhoneme($fact, $missingSegment);
            $sentence1 = "{$ctx}{$suffixNote}";
            $sentence2 = $phoneme !== ''
                ? "Tai dễ bỏ sót {$phoneme} khi hai từ dính nhau."
                : "Nghe lại cụm quanh {$qWord}.";
            if (($fact['speech_pace'] ?? '') === 'fast') {
                $sentence2 .= ' Cụm này nói khá nhanh.';
            }

            $body = trim(implode('. ', array_filter([rtrim($sentence1, '.'), rtrim($sentence2, '.')])));

            return "{$word} → {$actual}: {$body}.";
        }

        if ($family === 'listening_blurred') {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $sentence1 = $ipaLink !== ''
                ? "{$ctx}{$ipaLink}"
                : "{$ctx}hai từ hơi liền, ranh giới không rõ";
            $phoneme = $this->shortMissingPhoneme($fact, $missingSegment);
            $sentence2 = $phoneme !== ''
                ? "Tai dễ bỏ sót {$phoneme} — nghe lại cụm quanh {$qWord}."
                : "Nghe lại cụm quanh {$qWord} để bắt ranh giới từ.";

            $body = trim(implode('. ', array_filter([rtrim($sentence1, '.'), rtrim($sentence2, '.')])));

            return "{$word} → {$actual}: {$body}.";
        }

        if (in_array($family, ['typing_truncation', 'spelling_suffix', 'typing_slip', 'typing_substitution'], true)) {
            $phoneme = $this->shortMissingPhoneme($fact, $missingSegment);
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            if ($family === 'spelling_suffix') {
                $sentence1 = "{$ctx}bạn gõ thiếu '{$missingSegment}' ở cuối {$qWord}";
                $sentence2 = 'Hai từ tách khá rõ trong audio — chủ yếu là gõ/chính tả.';
            } else {
                $pluralNote = $missingSegment === 's' ? ", {$qWord} là số nhiều" : '';
                $sentence1 = $phoneme !== ''
                    ? "{$ctx}thiếu âm {$phoneme} cuối{$pluralNote}"
                    : "{$ctx}bạn gõ thiếu '{$missingSegment}' ở cuối {$qWord}";
                $sentence2 = $this->softClearAudioTypingHint($missingSegment);
            }

            $body = trim(implode('. ', array_filter([rtrim($sentence1, '.'), rtrim($sentence2, '.')])));

            return "{$word} → {$actual}: {$body}.";
        }

        $sentence1 = '';
        $sentence2 = '';

        if ($diffType === 'formatting') {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $sentence1 = "{$ctx}gạch nối và compound khó nghe khi các phần được đọc liền";
            $sentence2 = $p !== null && $p < 0.6
                ? 'Đoạn này khá khó nghe — nghe lại cả cụm.'
                : 'Gõ đúng dạng có gạch nối như trong script.';
        } elseif ($diffType === 'typing_slip') {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $sub = (string) (($fact['substitution']['label'] ?? '') ?: $missingSegment);
            $sentence1 = $sub !== ''
                ? "{$ctx}chữ cuối {$qActual} — hay gõ nhầm phím L ({$sub})"
                : "{$ctx}chữ cuối {$qActual} — hay gõ nhầm phím L";
            $sentence2 = 'Không phải do nghe kém đâu — rà lại đuôi từ trước khi nộp.';
        } elseif (in_array($diffType, ['char_substitution', 'whole_word_substitution'], true)
            && str_ends_with(mb_strtolower($actual), 'l')
            && mb_strlen($actual) === mb_strlen($word)) {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $phoneme = $this->shortPhonemeSubstitution($fact);
            $sentence1 = $phoneme !== ''
                ? "{$ctx}{$phoneme} — hay là nhầm phím L"
                : "{$ctx}đuôi từ gõ thành 'l' — hay là nhầm phím L";
            $sentence2 = 'Đoạn này nghe khá ổn — lỗi này thường do gõ hơn là do tai.';
        } elseif ($diffType === 'suffix_truncation' && $ipaDictCmp !== '' && $rejectHint) {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $sentence1 = "{$ctx}{$ipaDictCmp}";
            $sentence2 = $this->softClearAudioTypingHint($missingSegment);
        } elseif ($rejectHint && $diffType === 'suffix_truncation') {
            if (AiCoachLinkingThresholds::isSeparateGap($gap) && $rightHead !== '' && ($p === null || $p < 0.9)) {
                $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
                $sentence1 = "{$ctx}'{$word}' và '{$rightHead}' tách riêng trong audio";
                $sentence2 = $missingSegment !== ''
                    ? "Bạn chỉ cần thêm '{$missingSegment}'."
                    : "Bạn cần gõ đủ {$qWord}.";
            } else {
                $phoneme = $this->shortMissingPhoneme($fact, $missingSegment);
                $pluralNote = $missingSegment === 's' ? ", {$qWord} là số nhiều" : '';
                $sentence1 = $phoneme !== ''
                    ? "Thiếu âm {$phoneme} cuối{$pluralNote}"
                    : "Bạn gõ thiếu '{$missingSegment}' ở cuối {$qWord}";
                $sentence2 = $p !== null && $p >= 0.9
                    ? $this->softClearAudioTypingHint($missingSegment)
                    : $this->buildTypingOrListenClose($word, $actual, $missingSegment, $diffType, $p, $fact);
            }
        } elseif ($linked && $rightHead !== '') {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $suffixNote = $ipaLink !== ''
                ? $ipaLink
                : $this->suffixLinkingNote($word, $missingSegment, (string) ($fact['phonetic_focus'] ?? ''), $rightHead, $fact);
            $sentence1 = "{$ctx}{$suffixNote}";
            $phoneme = $this->shortMissingPhoneme($fact, $missingSegment);
            $sentence2 = $phoneme !== ''
                ? "Tai dễ bỏ sót {$phoneme} khi hai từ dính nhau."
                : "Nghe lại cụm quanh {$qWord}.";
        } elseif (AiCoachLinkingThresholds::isBlurredGap($gap)) {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $sentence1 = $ipaLink !== ''
                ? "{$ctx}{$ipaLink}"
                : "{$ctx}hai từ hơi liền, ranh giới không rõ";
            $sentence2 = $p !== null && $p < 0.6
                ? 'Đoạn này khá khó nghe — nghe lại cụm quanh từ lỗi.'
                : $this->buildTypingOrListenClose($word, $actual, $missingSegment, $diffType, $p, $fact);
        } elseif ($p !== null && $p < 0.6) {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            $sentence1 = "{$ctx}đoạn này khá khó nghe";
            $phoneme = $this->shortMissingPhoneme($fact, $missingSegment);
            $sentence2 = $phoneme !== ''
                ? "Tai dễ bỏ sót {$phoneme} — nghe lại cụm quanh {$qWord}."
                : "Nghe lại cụm quanh {$qWord} thử xem.";
        } elseif (in_array($diffType, ['char_substitution', 'whole_word_substitution'], true)) {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            if ($ipaDictCmp !== '') {
                $sentence1 = "{$ctx}{$ipaDictCmp}";
            } else {
                $phoneme = $this->shortPhonemeSubstitution($fact);
                $sentence1 = $phoneme !== ''
                    ? "{$ctx}{$phoneme}"
                    : "{$ctx}{$qActual} khác {$qWord}";
            }
            $sentence2 = $p !== null && $p >= 0.9
                ? $this->softClearAudioTypingHint()
                : ($p !== null && $p < 0.6
                    ? 'Đoạn này khá khó nghe — nghe lại cụm quanh từ lỗi.'
                    : 'Nghe lại cụm quanh từ lỗi để phân biệt nghe hay gõ.');
        } else {
            $ctx = $contextChain !== '' ? "Trong '{$contextChain}', " : '';
            if ($ipaLink !== '') {
                $sentence1 = "{$ctx}{$ipaLink}";
            } else {
                $sentence1 = "{$ctx}{$qActual} khác {$qWord}";
            }
            $sentence2 = $this->buildTypingOrListenClose($word, $actual, $missingSegment, $diffType, $p, $fact);
        }

        $body = trim(implode('. ', array_filter([
            rtrim($sentence1, '.'),
            rtrim($sentence2, '.'),
        ])));

        return "{$word} → {$actual}: {$body}.";
    }

    private function suffixLinkingNote(string $word, string $missingSegment, string $focus, string $rightHead, array $fact = []): string
    {
        $wordIpa = $this->pickDisplayIpa(
            is_string($fact['ipa_us'] ?? null) ? $fact['ipa_us'] : null,
            is_string($fact['ipa_gb'] ?? null) ? $fact['ipa_gb'] : null,
        );
        if ($wordIpa === '') {
            $lookup = $this->ipaLookup->lookup($word);
            $wordIpa = $this->pickDisplayIpa($lookup['ipa_us'] ?? null, $lookup['ipa_gb'] ?? null);
        }

        $rightLookup = $this->ipaLookup->lookup($rightHead);
        $rightIpa = $this->pickDisplayIpa($rightLookup['ipa_us'] ?? null, $rightLookup['ipa_gb'] ?? null);

        return $this->connectedSpeechCopy->describeSuffixLinking(
            $word,
            $wordIpa,
            $rightHead,
            $rightIpa,
            $missingSegment,
            $focus,
        );
    }

    private function shortMissingPhoneme(array $fact, string $missingSegment): string
    {
        $phoneme = trim((string) ($fact['missing_phoneme'] ?? ''));
        if ($phoneme !== '' && preg_match('/^\/[^\/]+\/$/u', $phoneme)) {
            return $phoneme;
        }

        return match ($missingSegment) {
            's' => '/s/',
            'ing' => '/ɪŋ/',
            'ed', 'd' => '/d/',
            default => '',
        };
    }

    private function shortPhonemeSubstitution(array $fact): string
    {
        $substitution = $fact['substitution'] ?? null;
        if (! is_array($substitution)) {
            $label = trim((string) ($fact['missing_segment'] ?? ''));
            if (preg_match('/^(.)→(.+)$/u', $label, $m)) {
                return 'âm /' . mb_strtolower($m[1]) . '/ thành /' . mb_strtolower($m[2]) . '/';
            }

            return '';
        }

        $from = mb_strtolower((string) ($substitution['expected_char'] ?? ''));
        $to = mb_strtolower((string) ($substitution['actual_char'] ?? ''));
        if ($from === '' || $to === '') {
            return '';
        }

        return "âm /{$from}/ thành /{$to}/";
    }

    private function buildTypingOrListenClose(
        string $word,
        string $actual,
        string $missingSegment,
        string $diffType,
        ?float $p,
        array $fact,
    ): string {
        if ($p !== null && $p >= 0.9) {
            if ($diffType === 'suffix_truncation' && $missingSegment !== '') {
                return "Bạn chỉ cần thêm '{$missingSegment}'.";
            }

            return $this->softClearAudioTypingHint($missingSegment);
        }

        if ($p !== null && $p >= 0.6) {
            return 'Nghe lại cụm quanh từ lỗi để phân biệt nghe hay gõ.';
        }

        $phoneme = $this->shortMissingPhoneme($fact, $missingSegment);

        return $phoneme !== ''
            ? "Tai dễ bỏ sót {$phoneme}."
            : "Nghe lại cụm quanh {$this->connectedSpeechCopy->quote($word)} thử xem.";
    }

    private function softClearAudioTypingHint(?string $missingSegment = null): string
    {
        if ($missingSegment === 's') {
            return "Đoạn này nghe khá ổn — có thể bạn gõ thiếu chữ 's'.";
        }

        return 'Đoạn này nghe khá ổn — có thể bạn gõ thiếu chữ.';
    }

    private function isPossessiveDeterminer(string $word): bool
    {
        $word = mb_strtolower(trim($word));

        return in_array($word, config('ai_coach.lexicon.possessive_determiners', []), true);
    }

    private function pickDisplayIpa(?string $ipaUs, ?string $ipaGb): string
    {
        return $this->ipaLookup->pickReferenceRaw($ipaGb, $ipaUs);
    }

    private function classifySuffixTruncationFocus(string $word, string $actual, string $missing): string
    {
        $wordLower = mb_strtolower($word);
        $actualLower = mb_strtolower($actual);
        if (! str_starts_with($wordLower, $actualLower) || $actualLower === '') {
            return 'final_consonant';
        }

        $dropLen = mb_strlen($wordLower) - mb_strlen($actualLower);
        if ($dropLen === 1) {
            return 'final_consonant';
        }

        if ($dropLen === 2 && str_ends_with($wordLower, 'ed') && mb_strlen($actualLower) >= 4) {
            return 'final_ed';
        }

        return 'final_consonant';
    }

    public function resolvePhoneticFocus(
        string $word,
        string $actual,
        string $errorType,
        string $category,
        string $missing,
        int $syllables,
        array $fact = [],
        ?array $substitution = null,
        string $diffType = '',
    ): string {
        $wordLower = mb_strtolower($word);

        if ($diffType === 'char_substitution'
            || $substitution !== null
            || in_array($category, ['homophones', 'similar_sounding_words', 'vowel_confusion', 'near_sound'], true)) {
            return 'consonant_substitution';
        }

        if ($errorType === 'auxiliary_truncation'
            || ($this->isAuxiliaryVerb($wordLower) && $actual !== '' && $missing !== '')) {
            return 'final_consonant';
        }

        if ($this->isAuxiliaryVerb($wordLower) && $actual === '') {
            return 'reduced_form';
        }

        if (in_array($category, ['reduced_pronunciation', 'function_word', 'blank_weak_forms', 'blank_short_function_words'], true)
            || $errorType === 'reduced_pronunciation') {
            return 'reduced_form';
        }

        if ($errorType === 'plural_missing_s' || $errorType === 'third_person_s') {
            if ($this->isPossessiveDeterminer($wordLower)) {
                return 'final_consonant';
            }

            return 'plural_s';
        }

        if ($errorType === 'past_ed_missing') {
            return $this->classifySuffixTruncationFocus($word, $actual, 'ed');
        }

        if ($errorType === 'missing_ing' || $missing === 'ing' || (str_ends_with($wordLower, 'ing') && $missing !== '')) {
            return 'ing_suffix';
        }

        if ($missing === 's' && str_ends_with($wordLower, 's') && ! $this->isAuxiliaryVerb($wordLower)) {
            if ($this->isPossessiveDeterminer($wordLower)) {
                return 'final_consonant';
            }

            return 'plural_s';
        }

        if ($missing === 'ed' || $missing === 'd') {
            return $this->classifySuffixTruncationFocus($word, $actual, $missing);
        }

        $signals = $fact['difficulty_signals'] ?? [];
        if (in_array('multi_syllable_word', $signals, true)
            || in_array('academic_vocabulary', $signals, true)
            || $syllables >= 4
            || ($syllables >= 3 && mb_strlen($word) >= 10)) {
            return 'multi_syllable_vocabulary';
        }

        if ($missing !== '') {
            return $this->inferTruncationFocus($wordLower, $missing, $actual);
        }

        if ($actual === '') {
            return 'missing_word';
        }

        if ($diffType === 'whole_word_substitution') {
            return 'consonant_substitution';
        }

        return 'final_consonant';
    }

    public function detectConsonantSubstitution(string $expected, string $actual): ?array
    {
        $e = mb_strtolower(trim($expected));
        $a = mb_strtolower(trim($actual));

        if ($e === '' || $a === '' || $e === $a) {
            return null;
        }

        if (str_starts_with($e, $a) || str_starts_with($a, $e)) {
            return null;
        }

        $lenE = mb_strlen($e);
        $lenA = mb_strlen($a);
        if ($lenE !== $lenA) {
            return null;
        }

        $diff = 0;
        $expectedChar = '';
        $actualChar = '';
        for ($i = 0; $i < $lenE; $i++) {
            $ce = mb_substr($e, $i, 1);
            $ca = mb_substr($a, $i, 1);
            if ($ce !== $ca) {
                $diff++;
                $expectedChar = $ce;
                $actualChar = $ca;
            }
        }

        if ($diff !== 1 || $expectedChar === '' || $actualChar === '' || $expectedChar === $actualChar) {
            return null;
        }

        return [
            'expected_char' => $expectedChar,
            'actual_char' => $actualChar,
            'label' => "{$expectedChar}→{$actualChar}",
        ];
    }

    private function inferTruncationFocus(string $wordLower, string $missing, string $actual = ''): string
    {
        if ($missing === 'ing') {
            return 'ing_suffix';
        }
        if ($missing === 'ed') {
            $actualLower = mb_strtolower($actual);
            if ($actualLower !== '' && mb_substr($wordLower, 0, -1) === $actualLower) {
                return 'final_consonant';
            }
            if ($actualLower !== '' && mb_substr($wordLower, 0, -2) === $actualLower) {
                return 'final_ed';
            }

            return 'final_ed';
        }
        if ($missing === 'd') {
            return 'final_consonant';
        }
        if ($missing === 's' && str_ends_with($wordLower, 's') && ! $this->isAuxiliaryVerb($wordLower)) {
            if ($this->isPossessiveDeterminer($wordLower)) {
                return 'final_consonant';
            }

            return 'plural_s';
        }

        return 'final_consonant';
    }

    public function resolveMissingPhoneme(
        string $word,
        string $actual,
        string $focus,
        string $missingLetters,
        ?array $substitution,
        ?string $ipaGb,
    ): string {
        if ($focus === 'consonant_substitution' && $substitution !== null) {
            $expChar = $substitution['expected_char'];
            $actChar = $substitution['actual_char'];
            if ($expChar === $actChar) {
                return '';
            }

            $wordLower = mb_strtolower(trim($word));
            $isFinal = mb_substr($wordLower, -1) === $expChar;
            if ($isFinal) {
                $from = $this->extractTrailingPhoneme($ipaGb);
                $to = $this->extractTrailingPhoneme($this->ipaLookup->lookup($actual)['ipa_gb'] ?? null);
                if ($from !== '' && $to !== '' && $from !== $to) {
                    return "{$from} → {$to}";
                }
            }

            return mb_strtolower("{$expChar}→{$actChar}");
        }

        $fromIpa = $this->extractTrailingPhoneme($ipaGb);
        if ($fromIpa !== '') {
            return $fromIpa;
        }

        if ($focus === 'ing_suffix' || $missingLetters === 'ing') {
            return '/ɪŋ/';
        }

        return '';
    }

    private function charToPhoneme(string $char, ?string $ipaGb, bool $fromExpected): string
    {
        if ($fromExpected && $ipaGb !== null) {
            $tail = $this->extractTrailingPhoneme($ipaGb);
            if ($tail !== '') {
                return $tail;
            }
        }

        return match ($char) {
            'd' => '/d/',
            'l' => '/l/',
            't' => '/t/',
            's' => '/s/',
            'z' => '/z/',
            'g' => '/ɡ/',
            'n' => '/n/',
            'r' => '/r/',
            default => '/' . $char . '/',
        };
    }

    private function extractTrailingPhoneme(?string $ipa): string
    {
        $ipa = trim((string) $ipa);
        if ($ipa === '') {
            return '';
        }

        $inner = preg_replace('/[ˈˌ]/u', '', trim($ipa, '/')) ?? '';

        if (str_ends_with($inner, 'ɪŋ')) {
            return '/ɪŋ/';
        }

        if (preg_match('/(ɪd)$/u', $inner, $m)) {
            return '/ɪd/';
        }

        if (preg_match('/([szðθŋʒʃtdklɡg])$/u', $inner, $m)) {
            return '/' . $m[1] . '/';
        }

        return '';
    }

    public function inferListeningVsTyping(?float $p): string
    {
        if ($p === null) {
            return 'unknown';
        }

        $low = (float) config('ai_coach.confidence.acoustic_low', 0.60);
        $high = (float) config('ai_coach.confidence.high', 0.90);

        if ($p < $low) {
            return 'listening';
        }
        if ($p > $high) {
            return 'typing';
        }

        return 'mixed';
    }

    private function normalizeFormatting(string $text): string
    {
        $text = mb_strtolower(trim($text));

        return preg_replace("/[-'\\x{2019}]+/u", '', $text) ?? $text;
    }

    private function isTypingSlip(array $substitution): bool
    {
        $actualChar = mb_strtolower((string) ($substitution['actual_char'] ?? ''));

        return $actualChar === 'l';
    }

    private function formatContextForSentence(string $context): string
    {
        $context = trim($context);
        if ($context === '') {
            return '';
        }

        return preg_replace('/\[([^\]]+)\]/', '$1', $context) ?? $context;
    }

    private function isAuxiliaryVerb(string $word): bool
    {
        return in_array(mb_strtolower(trim($word)), self::AUXILIARY_VERBS, true);
    }

    public function buildListeningCoachingAnalysis(array $fact): string
    {
        $gate = app(AiCoachPronunciationAnalysisGate::class);
        if (! $gate->isEligible($fact)) {
            return '';
        }

        $seed = trim($this->buildAnalysisSeed($fact));
        $body = $this->stripAnalysisArrowPrefix($seed);

        if ($body !== '' && ! $gate->isTypingLearnerCopy($body)) {
            return $body;
        }

        return $this->buildListeningOnlyFallback($fact);
    }

    public function stripAnalysisArrowPrefix(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        if (preg_match('/^[^→]+→[^:]*:\s*(.+)$/u', $text, $m)) {
            return trim($m[1]);
        }

        return $text;
    }

    private function buildListeningOnlyFallback(array $fact): string
    {
        $word = trim((string) ($fact['word'] ?? ''));
        if ($word === '') {
            return '';
        }

        $missingPhoneme = trim((string) ($fact['missing_phoneme'] ?? ''));
        $missingSegment = trim((string) ($fact['missing_segment'] ?? ''));
        $context = trim((string) ($fact['context_phrase'] ?? ($fact['sentence_span'] ?? '')));
        $linking = trim((string) ($fact['sentence_linking_note'] ?? ($fact['connected_speech_hint'] ?? '')));
        $qWord = $this->connectedSpeechCopy->quote($word);

        $parts = [];

        if ($missingPhoneme !== '') {
            $parts[] = "Bạn bỏ sót âm {$missingPhoneme} ở cuối từ {$word}.";
        } elseif ($missingSegment !== '') {
            $parts[] = "Bạn bỏ sót đuôi «{$missingSegment}» ở từ {$word}.";
        } else {
            $parts[] = "Tai dễ trượt âm cuối ở từ {$word}.";
        }

        if ($context !== '') {
            $ctx = $this->formatContextForSentence($context);
            $parts[] = "Trong cụm «{$ctx}», nghe lại chậm quanh {$qWord}.";
        }

        if ($linking !== '' && ! $this->textContainsFragment($parts, $linking)) {
            $parts[] = rtrim($linking, '.') . '.';
        }

        $ipaLink = trim((string) ($fact['ipa_linking_phrase'] ?? ''));
        if ($ipaLink !== '' && ! $this->textContainsFragment($parts, $ipaLink)) {
            $parts[] = rtrim($ipaLink, '.') . '.';
        }

        return trim(implode(' ', $parts));
    }

    private function textContainsFragment(array $parts, string $needle): bool
    {
        $needle = mb_strtolower(trim($needle));
        if ($needle === '') {
            return false;
        }

        foreach ($parts as $part) {
            if (str_contains(mb_strtolower($part), $needle)) {
                return true;
            }
        }

        return false;
    }
}
