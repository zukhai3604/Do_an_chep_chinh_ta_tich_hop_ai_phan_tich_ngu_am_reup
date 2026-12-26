# Module AI Coach

Toàn bộ logic **AI Coach** (feedback sau bài chép chính tả) nằm trong thư mục này.

> **Config:** `config/ai_coach.php` + `config/ai_coach_narrator.php`  
> **Entry:** `Pipeline/AiCoachService.php`  
> **Job:** `app/Jobs/GenerateAiCoachFeedback.php`  
> **API:** `GET /api/exercises/attempts/{id}/ai-coach`  
> **Tài liệu chi tiết từng file:** [`docs/ai-coach-chi-tiet-code.html`](../../../docs/ai-coach-chi-tiet-code.html)  
> **Luồng tổng:** [`docs/ai-coach-huong-dan.html`](../../../docs/ai-coach-huong-dan.html)

---

## Cấu trúc (7 thư mục)

```
app/Services/AiCoach/
├── Pipeline/       ← Điều phối + chuẩn bị dữ liệu trước khi gọi LLM
│   ├── AiCoachService.php           Entry: cache → Ollama → enrich → DB
│   ├── AiCoachLearnerContext.php    Lịch sử learner cho prompt
│   ├── AiCoachBlankStatsContext.php Thống kê blank khó/dễ
│   ├── AiCoachLessonInsights.php    Grammar/vocab fallback từ bài
│   └── AiCoachLearningValue.php     Section học tập (perfect attempt)
├── Analysis/       ← Phân loại lỗi + gom pattern (PHP rule)
│   ├── AiCoachErrorAnalyzer.php
│   └── AiCoachPatternDetector.php
├── Llm/            ← Prompt, Ollama, chuẩn hóa JSON từ Qwen
├── Enrichment/     ← Enrich feedback sau LLM (IPA, narrator, polish)
├── Phonetics/      ← IPA, gap, homophone, nối âm (sự thật ngữ âm)
├── Validation/     ← Sanitizer, validator, legacy detector
└── Support/        ← Token normalizer, linking thresholds, lexicon bài
```

**Quy tắc tách lớp**

| Lớp | Trách nhiệm |
|-----|-------------|
| **Pipeline** | Orchestration — không chứa rule ngữ âm |
| **Analysis** | Taxonomy lỗi + pattern bucket (config-driven lexicon) |
| **Phonetics** | IPA, gap ms, homophone — single source of truth |
| **Llm** | Biên giới Ollama — prompt in, JSON out |
| **Enrichment** | Ghép facts PHP + prose Qwen → payload app |
| **Validation** | Gate chất lượng trước khi trả API |

---

## Hai level cloze

| Level | UI | `blank_map` |
|-------|-----|-------------|
| `hint` | Gợi ý / Dễ | `blank_map['hint']` |
| `hard` | Khó | `blank_map['hard']` |

Không có `medium`. AI Coach chỉ chấm blank của `attempt.level` (mặc định `hint`).

---

## Luồng đọc code (đọc comment trong file)

1. **`Pipeline/AiCoachService.php`** — docblock đầu file + `resolveForApi()` → `runGenerateFeedback()` → `resolveAttemptContext()`
2. **`Pipeline/AiCoachLearnerContext.php`** — 4 attempt cũ, pattern lặp
3. **`Pipeline/AiCoachBlankStatsContext.php`** — thống kê cộng đồng
4. **`Analysis/AiCoachErrorAnalyzer.php`** — phân loại lỗi từng blank
5. **`Llm/AiCoachPromptBuilder.php`** — prompt gửi Qwen
6. **`Enrichment/AiCoachFeedbackEnricher.php`** — IPA, linking sau LLM
7. **`Validation/AiCoachLearnerCopySanitizer.php`** — lọc output trước API

Chi tiết từng file: [`docs/ai-coach-chi-tiet-code.html`](../../../docs/ai-coach-chi-tiet-code.html)

---

## Luồng runtime (tóm tắt)

## Quy ước đặt tên

- Mọi class public đều prefix **`AiCoach*`** (không còn `Listening*`).
- **PHP** = phonetic truth (IPA, gap, homophone).
- **Qwen** = copy tiếng Việt (assessment, why_it_happens, grammar).
- Gap ms: `Support/AiCoachLinkingThresholds` + `config/ai_coach.linking`.

---

## Artisan

```bash
php artisan ai-coach:seed-linking-demo --test
php artisan ai-coach:seed-homophone-demo --test
php artisan ai-coach:purge-stale
```

## Reset Docker / test lại

Stack CMS thường chạy qua Laradock. Sau khi đọc code xong:

```bash
# Laradock root
docker compose down && docker compose up -d nginx mysql redis workspace php-worker

# Trong workspace
php artisan config:clear && php artisan cache:clear
php artisan ai-coach:purge-stale
php artisan queue:restart
```

Làm 1 bài cloze (`hint` hoặc `hard`) → gọi `GET /api/exercises/attempts/{id}/ai-coach`.

---
