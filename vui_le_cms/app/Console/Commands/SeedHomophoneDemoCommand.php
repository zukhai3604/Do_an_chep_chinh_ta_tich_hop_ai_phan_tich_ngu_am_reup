<?php

namespace App\Console\Commands;

use App\Models\Audio;
use App\Models\AudioLine;
use App\Models\AudioSnapshot;
use App\Models\ClozeAttempt;
use App\Models\ClozeExercise;
use App\Models\User;
use App\Services\Audio\SnapshotCacheService;
use App\Services\AiCoach\Phonetics\AiCoachConfusablePhonemeService;
use App\Services\AiCoach\Pipeline\AiCoachService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SeedHomophoneDemoCommand extends Command
{
    protected $signature = 'ai-coach:seed-homophone-demo
                            {--test : Generate AI Coach feedback and print report}
                            {--refresh : Regenerate AI feedback}
                            {--scan : Only scan candidate pairs from IPA dict (no DB write)}';

    protected $description = 'Create homophone dictation demo + test IPA comparison (went/gwen, hear/here, …)';

    private const AUDIO_TITLE = 'Demo: Đồng âm gần (AI Coach IPA)';

    /**
     * Cặp lỗi: index trong transcript => từ người gõ sai.
     * Transcript được chọn để mỗi blank là cặp đồng âm gần theo IPA từ điển.
     *
     * @var array<int, string>
     */
    private const WRONG_ANSWERS = [
        1 => 'gwen',    // went
        3 => 'too',     // to
        4 => 'here',    // hear
        6 => 'see',     // sea
        8 => 'no',      // know
        10 => 'write',  // right
    ];

    public function handle(AiCoachService $coach, AiCoachConfusablePhonemeService $confusable): int
    {
        if ($this->option('scan')) {
            return $this->scanPairs($confusable);
        }

        $result = DB::transaction(fn () => $this->seedLesson());

        $this->info('Bài demo đồng âm đã sẵn sàng.');
        $this->line('  Audio ID:    ' . $result['audio_id']);
        $this->line('  Exercise ID: ' . $result['exercise_id']);
        $this->line('  Attempt ID:  ' . $result['attempt_id']);
        $this->line('  Transcript:  ' . $result['transcript']);
        $this->newLine();
        $this->printPairPreview($result['words'], $confusable);

        if ($this->option('test')) {
            return $this->runEvaluation($coach, $result['attempt'], $confusable);
        }

        $this->comment('Chạy test: php artisan ai-coach:seed-homophone-demo --test --refresh');

        return self::SUCCESS;
    }

    private function scanPairs(AiCoachConfusablePhonemeService $confusable): int
    {
        $candidates = [
            ['went', 'gwen'], ['hear', 'here'], ['to', 'too'], ['too', 'two'],
            ['know', 'no'], ['right', 'write'], ['their', 'there'],
            ['sea', 'see'], ['meet', 'meat'], ['break', 'brake'],
            ['flower', 'flour'], ['when', 'win'],
        ];

        $this->info('Quét cặp đồng âm gần (IPA từ điển, không hardcode logic):');
        $usable = [];

        foreach ($candidates as [$expected, $actual]) {
            $cmp = $confusable->compareDictionaryPair($expected, $actual, null, null, null, null);
            $near = (bool) ($cmp['homophone_near'] ?? false);
            $shared = trim((string) ($cmp['shared_ipa_span'] ?? ''));
            $mark = $near && $shared !== '' ? '✓' : '·';
            $this->line("  {$mark} {$expected} → {$actual}" . ($shared !== '' ? "  chung {$shared}" : ''));
            if ($near && $shared !== '') {
                $usable[] = "{$expected}→{$actual}";
            }
        }

        $this->newLine();
        $this->info('Dùng được cho demo: ' . implode(', ', $usable));

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $words
     */
    private function printPairPreview(array $words, AiCoachConfusablePhonemeService $confusable): void
    {
        $this->info('--- Xem trước so sánh IPA từng blank ---');
        foreach (self::WRONG_ANSWERS as $idx => $actual) {
            $expected = $words[$idx] ?? '';
            if ($expected === '') {
                continue;
            }
            $cmp = $confusable->compareDictionaryPair($expected, $actual, null, null, null, null);
            $this->line("  {$expected} → {$actual}: " . ($cmp['summary'] ?? '(no IPA)'));
        }
    }

    private function seedLesson(): array
    {
        $admin = User::where('email', 'admin@vuile.com')->first()
            ?? User::query()->firstOrFail();
        $student = User::where('email', 'student@vuile.com')->first()
            ?? $admin;

        $words = explode(' ', 'I went home to hear the sea and know the right path today');
        $transcript = implode(' ', $words);

        $category = \App\Models\AudioCategory::where('slug', 'news')->first();
        $source = \App\Models\AudioSource::where('slug', 'bbc-learning-english')->first();
        $difficulty = \App\Models\AudioDifficulty::where('name', 'Hard')->first()
            ?? \App\Models\AudioDifficulty::query()->first();

        $audio = Audio::updateOrCreate(
            ['title' => self::AUDIO_TITLE],
            [
                'audio_public_id' => 'demo-homophone-speech',
                'thumbnail_public_id' => 'sample-thumb',
                'description' => 'Bài demo đồng âm gần — so sánh IPA từ điển expected vs actual.',
                'status' => 'approved',
                'is_enabled' => true,
                'duration' => 50,
                'user_id' => $admin->id,
                'category_id' => $category?->id,
                'audio_source_id' => $source?->id,
                'difficulty_id' => $difficulty?->id,
            ]
        );

        [$tokenBundle, $detailsArr] = $this->buildTokenBundle($words);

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
                'end_time_ms' => 20000,
                'start_index' => 0,
                'end_index' => count($words) - 1,
            ]
        );

        $blankIndexes = array_keys(self::WRONG_ANSWERS);
        sort($blankIndexes);
        $masked = $this->buildMaskedText($words, $blankIndexes);

        $exercise = ClozeExercise::updateOrCreate(
            ['audio_snapshot_id' => $snapshot->id],
            [
                'audio_id' => $audio->id,
                'snapshot_version' => 1,
                'frozen_tokens' => $detailsArr,
                'blank_map' => ['easy' => $blankIndexes, 'hard' => $blankIndexes],
                'masked_text' => ['easy' => $masked, 'hard' => $masked],
                'total_attempts' => 0,
                'creator_id' => $admin->id,
            ]
        );

        $answers = [];
        foreach (self::WRONG_ANSWERS as $idx => $wrong) {
            $answers[(string) $idx] = $wrong;
        }

        $attempt = ClozeAttempt::updateOrCreate(
            ['cloze_exercise_id' => $exercise->id, 'user_id' => $student->id],
            [
                'audio_snapshot_id' => $snapshot->id,
                'level' => 'easy',
                'answers_json' => $answers,
                'wrong_indexes' => $blankIndexes,
                'accuracy_score' => 0,
                'completed_at' => now(),
            ]
        );

        return [
            'audio_id' => $audio->id,
            'exercise_id' => $exercise->id,
            'attempt_id' => $attempt->id,
            'attempt' => $attempt->fresh(),
            'transcript' => $transcript,
            'words' => $words,
        ];
    }

    /**
     * @param  list<string>  $words
     * @return array{0: array, 1: list<array>}
     */
    private function buildTokenBundle(array $words): array
    {
        $ids = [];
        $starts = [];
        $ends = [];
        $ps = [];
        $details = [];
        $cursor = 0;

        foreach ($words as $i => $word) {
            $start = $cursor;
            $end = $start + 380;
            $starts[] = $start;
            $ends[] = $end;
            $cursor = $end + 220;
            $isBlank = array_key_exists($i, self::WRONG_ANSWERS);
            $ps[] = $isBlank ? 0.54 : 0.91;
            $id = "w_{$i}";
            $ids[] = $id;
            $details[] = [
                'id' => $id,
                'word' => $word,
                'index' => $i,
                'start' => $start,
                'end' => $end,
                'start_ms' => $start,
                'end_ms' => $end,
                'p' => $ps[$i],
            ];
        }

        return [[
            'o' => $words,
            'ids' => $ids,
            'p' => $ps,
            'start' => $starts,
            'end' => $ends,
            'details' => $details,
        ], $details];
    }

    /**
     * @param  list<string>  $words
     * @param  list<int>  $blankIndexes
     */
    private function buildMaskedText(array $words, array $blankIndexes): string
    {
        $out = [];
        foreach ($words as $i => $w) {
            $out[] = in_array($i, $blankIndexes, true) ? '[blank]' : $w;
        }

        return implode(' ', $out);
    }

    private function runEvaluation(
        AiCoachService $coach,
        ClozeAttempt $attempt,
        AiCoachConfusablePhonemeService $confusable,
    ): int {
        $this->newLine();
        $this->info('=== AI Coach feedback ===');

        if ($this->option('refresh')) {
            $coach->invalidateAttemptCache($attempt->id);
        }

        $response = $coach->resolveForApi($attempt->fresh(), (bool) $this->option('refresh'));
        $feedback = $response['feedback'] ?? null;

        if ($feedback === null) {
            $this->error('Chưa có feedback — kiểm tra Ollama và AI_COACH_SYNC.');

            return self::FAILURE;
        }

        $errors = $feedback['pronunciation_analysis']
            ?? $feedback['misheard_analysis']
            ?? $feedback['key_errors']
            ?? [];

        $sharedCount = 0;
        $homophoneCount = 0;

        foreach ($errors as $item) {
            if (! is_array($item)) {
                continue;
            }
            $word = (string) ($item['word'] ?? $item['expected'] ?? '?');
            $actual = (string) ($item['actual'] ?? '');
            $analysis = trim((string) ($item['analysis'] ?? ''));
            if ($analysis === '') {
                continue;
            }

            $cmp = $confusable->compareDictionaryPair($word, $actual, null, null, null, null);
            $hasShared = str_contains(mb_strtolower($analysis), 'cả hai')
                || str_contains(mb_strtolower($analysis), 'chung')
                || str_contains($analysis, (string) ($cmp['shared_ipa_span'] ?? ''));
            $hasHomophone = (bool) ($cmp['homophone_near'] ?? false);

            if ($hasShared) {
                $sharedCount++;
            }
            if ($hasHomophone) {
                $homophoneCount++;
            }

            $this->newLine();
            $this->line("<fg=cyan>{$word}</> → {$actual}" . ($hasHomophone ? ' [đồng âm gần]' : ''));
            $this->line($analysis);
            if ($cmp['shared_ipa_span'] ?? '') {
                $this->line('<fg=green>  IPA chung: ' . $cmp['shared_ipa_span'] . '</>');
            }
        }

        $this->newLine();
        $this->table(
            ['Chỉ số', 'Kết quả'],
            [
                ['Blanks demo', count(self::WRONG_ANSWERS)],
                ['Feedback nhắc cả hai / IPA chung', $sharedCount],
                ['Cặp homophone_near (dict)', $homophoneCount],
            ]
        );

        if ($homophoneCount >= 3) {
            $this->info('Demo đồng âm OK — AI giải thích dựa trên IPA từ điển.');

            return self::SUCCESS;
        }

        $this->warn('Một số cặp chưa đủ homophone_near — xem chi tiết trên.');

        return self::SUCCESS;
    }
}
