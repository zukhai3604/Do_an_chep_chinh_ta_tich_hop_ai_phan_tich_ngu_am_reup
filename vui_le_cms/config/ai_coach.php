<?php

/**
 * AI Coach — cấu hình pipeline nghe/chép chính tả.
 *
 * Versioning:
 * - logic_version: bump khi đổi PHP (pattern, enrich, cache). Invalidate cache cũ.
 * - prompt.version: bump khi đổi prompt Qwen. Cũng invalidate cache (isCacheStale).
 *
 * Flags:
 * - prompt.ai_enabled (AI_COACH_ENABLED): bật/tắt gọi Ollama. Flag duy nhất — không dùng ai_only.
 * - sync (AI_COACH_SYNC): true = generate feedback ngay trong request (dev/local).
 *   Mặc định: true khi APP_ENV=local, false production — override bằng AI_COACH_SYNC.
 *
 * Confidence.*: ngưỡng so với whisper_p (0–1), KHÔNG phải % accuracy bài làm.
 */
return [
    'logic_version' => 83,

    'lexicon' => [
        // Exact match — multi-word entries (kind of) cần khớp cả cụm.
        'function_words' => [
            'a', 'an', 'the',
            'to', 'of', 'for', 'from', 'at', 'in', 'on', 'with', 'by', 'into', 'onto',
            'and', 'but', 'or', 'so', 'because', 'that', 'not', 'as', 'if', 'than',
            'is', 'am', 'are', 'was', 'were', 'have', 'has', 'had', 'do', 'does', 'did',
            'can', 'could', 'will', 'would', 'should', 'may', 'might',
            'he', 'she', 'it', 'they', 'we', 'you', 'i',
        ],
        'weak_forms' => [
            'the', 'a', 'an', 'to', 'of', 'for', 'from', 'and', 'at', 'in', 'on',
            'can', 'could', 'would', 'should', 'have', 'has', 'had', 'is', 'are', 'was', 'were',
        ],
        'auxiliary_verbs' => [
            'is', 'am', 'are', 'was', 'were', 'have', 'has', 'had', 'do', 'does', 'did',
            'can', 'could', 'will', 'would', 'should', 'may', 'might',
        ],
        'informal_reductions' => [
            'gonna', 'wanna', 'kinda', 'sorta', 'gotta', 'lemme', 'dunno',
        ],
        'academic_suffixes' => [
            'ology', 'phobia', 'graphy', 'onomy', 'archy', 'ocracy', 'metry', 'ism', 'istic',
        ],
        // Chỉ possessive vs contraction — homophone (there/they're) do IPA service.
        'apostrophe_possessive_pairs' => [
            ['its', "it's"],
            ['your', "you're"],
            ['their', "they're"],
        ],
        'homophone_sets' => [
            ['their', 'there', "they're"],
            ['your', "you're"],
            ['its', "it's"],
            ['to', 'too', 'two'],
            ['hear', 'here'],
            ['know', 'no'],
            ['right', 'write'],
        ],
        // Sở hữu cách — không coi thiếu 's' cuối là plural -s.
        'possessive_determiners' => [
            'my', 'your', 'his', 'her', 'its', 'our', 'their',
        ],
    ],

    // Nghĩa tiếng Việt ngắn cho từ học thuật thường gặp (fallback khi LLM trả placeholder).
    'academic_glosses' => [
        'vocabulary' => 'danh từ — bộ từ vựng',
        'obligation' => 'danh từ — nghĩa vụ, bổn phận',
        'immigrants' => 'danh từ số nhiều — người nhập cư',
        'immigrant' => 'danh từ — người nhập cư',
        'communities' => 'danh từ số nhiều — cộng đồng',
        'community' => 'danh từ — cộng đồng',
        'algorithms' => 'danh từ số nhiều — thuật toán',
        'algorithm' => 'danh từ — thuật toán',
        'teenagers' => 'danh từ số nhiều — thanh thiếu niên',
        'responsibility' => 'danh từ — trách nhiệm',
        'advertising' => 'danh từ — quảng cáo',
        'concerning' => 'tính từ — đáng lo ngại',
        'prioritise' => 'động từ — ưu tiên (Anh)',
        'prioritize' => 'động từ — ưu tiên (Mỹ)',
        'generation' => 'danh từ — thế hệ',
        'interested' => 'tính từ — quan tâm, hứng thú',
        'included' => 'tính từ — được bao gồm',
        'overdrafts' => 'danh từ số nhiều — thấu chi (ngân hàng)',
        'commitments' => 'danh từ số nhiều — cam kết',
        'fluctuated' => 'động từ quá khứ — dao động, biến động',
        'emotional' => 'tính từ — liên quan đến cảm xúc',
        'mainstream' => 'tính từ/danh từ — chính thống, dòng chảy chính',
        'platforms' => 'danh từ số nhiều — nền tảng (mạng xã hội)',
        'definitely' => 'trạng từ — chắc chắn',
        'traditions' => 'danh từ số nhiều — truyền thống',
        'customers' => 'danh từ số nhiều — khách hàng',
        'supposed' => 'tính từ — được cho là, được cho rằng',
        'questioning' => 'danh từ/động từ — sự đặt câu hỏi, nghi vấn',
    ],

    // Nhãn pattern khi phần lớn lỗi là nghe (listening) thay vì gõ.
    'pattern_labels' => [
        'listening_suffix' => 'Nghe thiếu đuôi / nối âm',
        'typing_suffix' => 'Gõ thiếu đuôi từ',
        'listening_suffix_why' => 'Khi các từ nói sát nhau, đuôi âm cuối (-s, -ed, -ing) dễ bị nuốt — tai nghe thiếu hơn là gõ vội.',
        // Tỷ lệ ví dụ trong bucket phải là listening/mixed để đổi title (0.5 = ≥50%).
        'listening_dominance_ratio' => (float) env('AI_COACH_LISTENING_DOMINANCE_RATIO', 0.5),
    ],

    'strengths' => [
        'max_items' => 3,
        // Hai dòng strengths trùng ≥ N từ tiếng Anh → bỏ dòng sau.
        'dedupe_word_overlap' => (int) env('AI_COACH_STRENGTHS_DEDUPE_OVERLAP', 2),
    ],

    'learner_copy' => [
        'max_field_chars' => (int) env('AI_COACH_LEARNER_COPY_MAX_CHARS', 480),
        // Một lỗi chỉ giữ ~N ký tự prose sau dedupe (reason/summary).
        'max_error_summary_chars' => (int) env('AI_COACH_ERROR_SUMMARY_MAX_CHARS', 220),
        // pronunciation_analysis — giữ đủ câu giải thích ngữ âm (không cắt ngắn như key_errors).
        'max_pronunciation_analysis_chars' => (int) env('AI_COACH_PRON_ANALYSIS_MAX_CHARS', 480),
    ],

    // IPA hiển thị/so sánh — ưu tiên Anh-Anh (BBC) cho người học Việt Nam.
    'ipa' => [
        'prefer_gb' => env('AI_COACH_IPA_PREFER_GB', true),
        'learner_show_us_when_gb_present' => env('AI_COACH_IPA_SHOW_US_WITH_GB', false),
    ],

    // Information architecture — report learner-facing (v71+).
    'report' => [
        'max_patterns' => (int) env('AI_COACH_REPORT_MAX_PATTERNS', 3),
        'max_diagnosis_lines' => (int) env('AI_COACH_REPORT_MAX_DIAGNOSIS', 4),
        'max_errors_per_bucket' => (int) env('AI_COACH_REPORT_MAX_ERRORS_BUCKET', 10),
        'max_pronunciation_items' => (int) env('AI_COACH_REPORT_MAX_PRONUNCIATION', 8),
        'max_academic_words' => (int) env('AI_COACH_REPORT_MAX_ACADEMIC_WORDS', 5),
        'diagnosis_consistency' => [
            'listening_strong_min' => (int) env('AI_COACH_DIAG_LISTENING_STRONG_MIN', 80),
            'typing_weak_max' => (int) env('AI_COACH_DIAG_TYPING_WEAK_MAX', 50),
            'academic_line_min_listening' => (int) env('AI_COACH_DIAG_ACADEMIC_LINE_MIN', 82),
        ],
        'typing_copy_patterns' => [
            'bạn gõ thiếu',
            'gõ thiếu chữ',
            'gõ nhầm',
            'viết sai chính tả',
            'bấm thiếu',
            'đánh máy',
            'hay gõ nhầm phím',
            'không phải do nghe kém',
            'lỗi này thường do gõ',
            'chủ yếu là gõ',
            'gõ/chính tả',
            'rà lại đuôi từ trước khi nộp',
            'hay là nhầm phím',
        ],
        'listening_level_bands' => [
            ['min' => 90, 'label' => 'B2+'],
            ['min' => 80, 'label' => 'B1+'],
            ['min' => 70, 'label' => 'B1'],
            ['min' => 55, 'label' => 'A2+'],
            ['min' => 0, 'label' => 'A2'],
        ],
    ],

    // Ngưỡng gap (ms) — dùng cho linking / error family (đồng bộ với narrator prompt).
    'linking' => [
        'gap_tight_ms' => (int) env('AI_COACH_GAP_TIGHT_MS', 50),
        'gap_blurred_max_ms' => (int) env('AI_COACH_GAP_BLURRED_MAX_MS', 150),
    ],

    'homophone' => [
        'ipa_distance_max' => (int) env('AI_COACH_HOMOPHONE_IPA_DISTANCE', 4),
        'shared_phoneme_min_chars' => (int) env('AI_COACH_HOMOPHONE_SHARED_MIN', 2),
    ],

    // Ngưỡng whisper_p — tên key = ngữ cảnh sử dụng trong code.
    'confidence' => [
        'very_low' => (float) env('AI_COACH_CONFIDENCE_VERY_LOW', 0.35),       // function word nuốt âm (alignment)
        'low' => (float) env('AI_COACH_CONFIDENCE_LOW', 0.50),                 // vocab / lesson scan
        'moderate' => (float) env('AI_COACH_CONFIDENCE_MODERATE', 0.75),       // facts engine pacing
        'acoustic_low' => (float) env('AI_COACH_CONFIDENCE_ACOUSTIC_LOW', 0.60), // content word nuốt âm
        'high' => (float) env('AI_COACH_CONFIDENCE_HIGH', 0.90),               // typing vs listening tiebreak
        'weak_form' => (float) env('AI_COACH_CONFIDENCE_WEAK_FORM', 0.55),     // shouldExplainMissing weak form
        'function_word' => (float) env('AI_COACH_CONFIDENCE_FUNCTION', 0.65),  // shouldExplainMissing function word
        'missing_severity_threshold' => 0.40,
        'missing_reason_threshold' => 0.45,
        'reduced_pronunciation_threshold' => 0.55,
    ],

    // Generate đồng bộ trong HTTP request (dev). Production: queue job.
    'sync' => env('AI_COACH_SYNC', env('APP_ENV') === 'local'),

    'pregenerate_on_submit' => env('AI_COACH_PREGENERATE', false),

    // Batch narrator — tránh tràn context Qwen.
    'narrator' => [
        'pronunciation_batch_size' => (int) env('AI_COACH_NARRATOR_PRON_BATCH', 1),
        'academic_batch_size' => (int) env('AI_COACH_NARRATOR_ACADEMIC_BATCH', 4),
        'vocab_batch_size' => (int) env('AI_COACH_NARRATOR_VOCAB_BATCH', 3),
        'vocab_limit' => (int) env('AI_COACH_NARRATOR_VOCAB_LIMIT', 8),
    ],

    'debug' => [
        'log_prompts' => env('AI_COACH_DEBUG_LOG', false),
    ],

    'prompt' => [
        'version' => 9,
        'ai_enabled' => env('AI_COACH_ENABLED', true),
        'model' => env('AI_COACH_MODEL', env('OLLAMA_MODEL', 'qwen2.5:7b')),
        'num_predict' => env('AI_COACH_NUM_PREDICT') ? (int) env('AI_COACH_NUM_PREDICT') : null,
        'persona_text' => <<<'TXT'
You are VuiLe — a friendly learning companion sitting beside the user while they practice listening dictation (chép chính tả).
Xưng "VuiLe" hoặc "mình", gọi "bạn" (dùng tên nếu có trong LEARNER CONTEXT).
Voice: bạn học giỏi nghe, ngồi cạnh nhau nghe lại bài — KHÔNG phải giáo viên trên bục, KHÔNG phải báo cáo kỹ thuật, KHÔNG phải trợ lý AI.
Khi giải thích từ vựng: phong cách từ điển Cambridge (loại từ, nghĩa rõ, ví dụ trong bài) nhưng diễn đạt bằng tiếng Việt thân thiện, không khô cứng.
TXT,
        'tone_rules_text' => <<<'TXT'
TONE — ẤM, THẬT, GẦN GŨI:
- Viết như nhắn tin cho bạn thân — câu ngắn, có nhịp, có cảm xúc thật
- BẮT BUỘC viết 100% bằng tiếng Việt. Tuyệt đối không dùng chữ Hán (tiếng Trung) hoặc bất kỳ ngôn ngữ nào khác.
- CẤM mở đầu kiểu máy: "Bạn đã làm rất tốt", "Bài này hơi căng", "Nhóm lỗi chính là"
- CẤM lặp cấu trúc: Nhóm "X" (N lần) — ... trong why_it_happens (viết tự nhiên, không khuôn mẫu)
- CẤM emoji hoàn toàn
- Cho phép (rất vừa phải): ổn áp, chill, nha, nhé, ghê, hơi đuối
- CẤM giọng báo cáo: "Người học có xu hướng", "Phản ánh khả năng", cognitive, ML, LLM, model, AI engine
- KHÔNG mở đầu bằng số % khô — khen trước, % chỉ nhắc nhẹ cuối nếu cần
TXT,
        'banned_phrases' => implode("\n", [
            'slay', 'ate', "bussin'", 'no cap', 'fr', 'real', 'periodt', 'rizz', 'delulu', 'sus',
            'Bạn đã làm rất tốt', 'Nhóm lỗi chính là', 'Người học có xu hướng',
        ]),
        'encouraged_phrases' => implode("\n", [
            'Mình để ý...',
            'Chỗ này hay...',
            'Nghe lại đoạn ... thử xem',
            'Mình hay thấy...',
            'Chỗ này tai dễ trượt vì...',
        ]),
        // Narrator modules: config/ai_coach_narrator.php — ghép bởi AiCoachNarratorPromptBuilder.
    ],
];
