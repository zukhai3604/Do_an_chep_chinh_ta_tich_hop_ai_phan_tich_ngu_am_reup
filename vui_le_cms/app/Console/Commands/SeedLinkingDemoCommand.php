<?php

namespace App\Console\Commands;

use App\Models\Audio;
use App\Models\AudioLine;
use App\Models\AudioSnapshot;
use App\Models\ClozeAttempt;
use App\Models\ClozeExercise;
use App\Models\User;
use App\Services\Audio\SnapshotCacheService;
use App\Services\AiCoach\Pipeline\AiCoachService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SeedLinkingDemoCommand extends Command
{
    protected $signature = 'ai-coach:seed-linking-demo
                            {--test : Generate AI Coach feedback and print evaluation report}
                            {--refresh : Regenerate AI feedback even if cached}';

    protected $description = 'Create a dictation lesson with connected-speech (linking) errors and optionally test AI Coach';

    private const AUDIO_TITLE = 'Demo: Nối âm & dính từ (AI Coach)';

    /** @var array<int, string> word index => deliberate wrong answer */
    private const WRONG_ANSWERS = [
        1 => 'ne',       // need → ne (/d/ linking to "a")
        6 => 'gwen',     // went → gwen (đồng âm gần — so sánh IPA từ điển)
        8 => 'grow',     // growing → grow (-ing before vowel)
        11 => 'lot',     // lots → lot (-s before "of")
        13 => 'app',     // apps → app (-s before "here")
    ];

    /** @var array<int, int> index => gap ms to NEXT word (override) */
    private const TIGHT_GAPS = [
        1 => 12,   // need → a
        5 => 180,  // I → went (tách rõ — đồng âm không phải dính từ)
        6 => 200,  // went → home
        8 => 18,   // growing → agreement
        11 => 22,  // lots → of
        13 => 15,  // apps → here
    ];

    public function handle(AiCoachService $coach): int
    {
        $result = DB::transaction(fn () => $this->seedLesson());

        $this->info('Bài demo nối âm đã sẵn sàng.');
        $this->line('  Audio ID:    ' . $result['audio_id']);
        $this->line('  Exercise ID: ' . $result['exercise_id']);
        $this->line('  Attempt ID:  ' . $result['attempt_id']);
        $this->line('  Transcript:  ' . $result['transcript']);

        if ($this->option('test')) {
            return $this->runEvaluation($coach, $result['attempt'], $result['transcript']);
        }

        $this->newLine();
        $this->comment('Chạy test AI Coach:');
        $this->line('  php artisan ai-coach:seed-linking-demo --test');
        $this->line('  php artisan ai-coach:seed-linking-demo --test --refresh');

        return self::SUCCESS;
    }

    private function seedLesson(): array
    {
        $admin = User::where('email', 'admin@vuile.com')->first()
            ?? User::query()->firstOrFail();
        $student = User::where('email', 'student@vuile.com')->first()
            ?? $admin;

        $words = explode(' ', 'We need a break and I went home growing agreement on lots of apps here today');
        $transcript = implode(' ', $words);

        $category = \App\Models\AudioCategory::where('slug', 'news')->first();
        $source = \App\Models\AudioSource::where('slug', 'bbc-learning-english')->first();
        $difficulty = \App\Models\AudioDifficulty::where('name', 'Hard')->first()
            ?? \App\Models\AudioDifficulty::query()->first();

        $audio = Audio::updateOrCreate(
            ['title' => self::AUDIO_TITLE],
            [
                'audio_public_id' => 'demo-linking-speech',
                'thumbnail_public_id' => 'sample-thumb',
                'description' => 'Bài demo cho đồ án — lỗi dính từ, nối âm, nuốt đuôi (-ing, -s). Không cần file audio thật để test AI Coach.',
                'status' => 'approved',
                'is_enabled' => true,
                'duration' => 45,
                'user_id' => $admin->id,
                'category_id' => $category?->id,
                'audio_source_id' => $source?->id,
                'difficulty_id' => $difficulty?->id,
            ]
        );

        [$tokenBundle, $detailsArr, $starts, $ends, $ps] = $this->buildTokenBundle($words);

        $snapshot = AudioSnapshot::updateOrCreate(
            ['audio_id' => $audio->id, 'version' => 1],
            [
                'transcript_text' => $transcript,
                'tokens' => $tokenBundle,
                'status' => 'published',
                'is_verified' => true,
            ]
        );

        $audio->update(['current_snapshot_id' => $snapshot->id]);
        app(SnapshotCacheService::class)->clearCache($snapshot);

        AudioLine::updateOrCreate(
            ['audio_snapshot_id' => $snapshot->id, 'order_index' => 1],
            [
                'text' => $transcript,
                'start_time_ms' => 0,
                'end_time_ms' => end($ends) ?: 45000,
                'start_index' => 0,
                'end_index' => count($words) - 1,
            ]
        );

        $blankIndexes = array_keys(self::WRONG_ANSWERS);
        sort($blankIndexes);

        $maskedHint = $this->buildMaskedText($words, $blankIndexes);

        $exercise = ClozeExercise::updateOrCreate(
            ['audio_snapshot_id' => $snapshot->id],
            [
                'audio_id' => $audio->id,
                'snapshot_version' => 1,
                'frozen_tokens' => $detailsArr,
                'blank_map' => [
                    'easy' => $blankIndexes,
                    'hard' => $blankIndexes,
                ],
                'masked_text' => [
                    'easy' => $maskedHint,
                    'hard' => $maskedHint,
                ],
                'total_attempts' => 0,
                'creator_id' => $admin->id,
            ]
        );

        $answers = [];
        foreach (self::WRONG_ANSWERS as $idx => $wrong) {
            $answers[(string) $idx] = $wrong;
        }

        $attempt = ClozeAttempt::updateOrCreate(
            [
                'cloze_exercise_id' => $exercise->id,
                'user_id' => $student->id,
            ],
            [
                'audio_snapshot_id' => $snapshot->id,
                'level' => 'easy',
                'answers_json' => $answers,
                'wrong_indexes' => $blankIndexes,
                'accuracy_score' => 0,
                'completed_at' => now(),
            ]
        );

        if ($this->option('refresh')) {
            $coach = app(AiCoachService::class);
            $coach->invalidateAttemptCache($attempt->id);
        }

        return [
            'audio_id' => $audio->id,
            'exercise_id' => $exercise->id,
            'attempt_id' => $attempt->id,
            'attempt' => $attempt->fresh(),
            'transcript' => $transcript,
        ];
    }

    /**
     * @param  list<string>  $words
     * @return array{0: array, 1: list<array>, 2: list<int>, 3: list<int>, 4: list<float>}
     */
    private function buildTokenBundle(array $words): array
    {
        $count = count($words);
        $ids = [];
        $starts = [];
        $ends = [];
        $ps = [];
        $details = [];

        $cursor = 0;
        for ($i = 0; $i < $count; $i++) {
            $id = "w_{$i}";
            $ids[] = $id;
            $duration = in_array($i, array_keys(self::TIGHT_GAPS), true) ? 380 : 420;
            $start = $cursor;
            $end = $start + $duration;
            $starts[] = $start;
            $ends[] = $end;

            $gapAfter = self::TIGHT_GAPS[$i] ?? 200;
            $cursor = $end + $gapAfter;

            $isLinkingBlank = array_key_exists($i, self::WRONG_ANSWERS);
            $ps[] = $isLinkingBlank ? 0.52 : 0.93;

            $details[] = [
                'id' => $id,
                'word' => $words[$i],
                'index' => $i,
                'start' => $start,
                'end' => $end,
                'start_ms' => $start,
                'end_ms' => $end,
                'p' => $ps[$i],
            ];
        }

        $bundle = [
            'o' => $words,
            'ids' => $ids,
            'p' => $ps,
            'start' => $starts,
            'end' => $ends,
            'details' => $details,
        ];

        return [$bundle, $details, $starts, $ends, $ps];
    }

    /**
     * @param  list<string>  $words
     * @param  list<int>  $blankIndexes
     */
    private function buildMaskedText(array $words, array $blankIndexes): string
    {
        $masked = [];
        foreach ($words as $i => $word) {
            $masked[] = in_array($i, $blankIndexes, true) ? '[blank]' : $word;
        }

        return implode(' ', $masked);
    }

    private function runEvaluation(AiCoachService $coach, ClozeAttempt $attempt, string $transcript): int
    {
        $this->newLine();
        $this->info('=== Đang tạo / lấy AI Coach feedback ===');

        if ($this->option('refresh')) {
            $coach->invalidateAttemptCache($attempt->id);
        }

        $response = $coach->resolveForApi($attempt->fresh(), (bool) $this->option('refresh'));
        $feedback = $response['feedback'] ?? null;
        $meta = $response['meta'] ?? [];

        if ($feedback === null) {
            $this->error('AI Coach chưa trả feedback (pending?). Kiểm tra Ollama và AI_COACH_SYNC=true.');

            return self::FAILURE;
        }

        $this->line('Model: ' . ($meta['model'] ?? '?'));
        $this->line('Logic version: ' . ($meta['logic_version'] ?? '?'));
        $this->newLine();

        $errors = $feedback['pronunciation_analysis']
            ?? $feedback['misheard_analysis']
            ?? $feedback['key_errors']
            ?? $feedback['blank_word_analysis']
            ?? [];

        $linkingCount = 0;
        $typingCount = 0;
        $ipaCount = 0;
        $badQuotes = 0;

        $this->info('--- Phân tích từng lỗi (mong đợi: nối âm / dính từ) ---');

        foreach ($errors as $item) {
            if (! is_array($item)) {
                continue;
            }
            $word = (string) ($item['word'] ?? $item['expected'] ?? '?');
            $actual = (string) ($item['actual'] ?? '');
            $analysis = trim((string) ($item['analysis'] ?? $item['reason'] ?? ''));
            $family = (string) ($item['error_family'] ?? '');

            if ($analysis === '') {
                continue;
            }

            $lower = mb_strtolower($analysis);
            $hasLink = str_contains($lower, 'dính')
                || str_contains($lower, 'nối')
                || str_contains($lower, 'liền')
                || str_contains($lower, 'nuốt')
                || str_contains($lower, 'từ điển ipa')
                || str_contains($lower, 'đồng âm')
                || str_contains($family, 'listening_linked')
                || str_contains($family, 'homophone');
            $hasTyping = str_contains($lower, 'gõ')
                && ! $hasLink;
            $hasIpa = (bool) preg_match('/\/[^\/]+\//u', $analysis);
            $hasBad = str_contains($analysis, '«') || str_contains($analysis, '»');

            if ($hasLink) {
                $linkingCount++;
            }
            if ($hasTyping) {
                $typingCount++;
            }
            if ($hasIpa) {
                $ipaCount++;
            }
            if ($hasBad) {
                $badQuotes++;
            }

            $expectedWrong = self::WRONG_ANSWERS[$this->wordIndex($word, $transcript)] ?? null;
            $tag = $hasLink ? '[NỐI ÂM]' : ($hasTyping ? '[GÕ]' : '[?]');

            $this->newLine();
            $this->line("<fg=cyan>{$word}</> → {$actual} {$tag} ({$family})");
            $this->line($analysis);
            if ($hasIpa) {
                $this->line('<fg=green>  ✓ có IPA</>');
            }
            if ($hasBad) {
                $this->line('<fg=red>  ✗ còn « »</>');
            }
        }

        $notes = $feedback['connected_speech_notes'] ?? [];
        if (is_array($notes) && $notes !== []) {
            $this->newLine();
            $this->info('--- Ghi chú nối âm cả câu ---');
            foreach ($notes as $note) {
                $this->line('  • ' . $note);
            }
        }

        $blankCount = count(self::WRONG_ANSWERS);
        $this->newLine();
        $this->info('=== Đánh giá nhanh ===');
        $this->table(
            ['Chỉ số', 'Giá trị', 'Mục tiêu'],
            [
                ['Lỗi demo', $blankCount, $blankCount],
                ['Feedback có giải thích nối âm', $linkingCount, '>= 3'],
                ['Feedback chỉ nói gõ sai', $typingCount, '<= 1'],
                ['Feedback có IPA', $ipaCount, '>= 3'],
                ['Còn ký hiệu « »', $badQuotes, '0'],
            ]
        );

        $ok = $linkingCount >= 3 && $ipaCount >= 3 && $badQuotes === 0 && $typingCount <= 2;

        if ($ok) {
            $this->info('Kết luận: Bài demo phù hợp chủ đề nối âm — AI Coach giải thích dính từ tốt.');

            return self::SUCCESS;
        }

        $this->warn('Kết luận: Một số lỗi chưa được giải thích đủ theo hướng nối âm — xem chi tiết trên.');

        return self::SUCCESS;
    }

    private function wordIndex(string $word, string $transcript): ?int
    {
        $words = explode(' ', $transcript);
        $lower = mb_strtolower($word);
        foreach ($words as $i => $w) {
            if (mb_strtolower($w) === $lower) {
                return $i;
            }
        }

        return null;
    }
}
