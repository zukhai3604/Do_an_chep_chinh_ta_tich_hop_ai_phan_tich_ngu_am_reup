<?php

namespace App\Listeners;

use App\Events\AudioPlayed;
use App\Events\AudioViewed;
use App\Events\ClozeAttemptSubmitted;
use App\Services\Cloze\ClozeBlankStatsRecorder;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;


class AnalyticsAggregator
{

    public function handleAudioPlayed(AudioPlayed $event): void
    {
        try {
            $now  = now();
            $audioId = $event->audio->id;


            $this->upsertBucket($audioId, $now, ['plays' => 1]);


            $this->upsertBucket(null, $now, ['plays' => 1]);


            $this->appendLiveFeed([
                'type'      => 'play',
                'audio'     => $event->audio->title,
                'audio_id'  => $audioId,
                'audio_thumbnail' => \App\Filament\Support\CmsEntityUrls::audioThumbnailUrl($event->audio),
                'user'      => $event->userId ? $this->resolveUserName($event->userId) : 'Khách',
                'timestamp' => $now->toIso8601String(),
            ]);
        } catch (\Throwable $e) {
            Log::error('[AnalyticsAggregator] Failed on AudioPlayed', ['error' => $e->getMessage()]);
        }
    }


    public function handleClozeAttemptSubmitted(ClozeAttemptSubmitted $event): void
    {
        try {
            $attempt  = $event->attempt;
            $now      = now();
            $snapshot = $attempt->audioSnapshot;
            $audioId  = $snapshot?->audio_id ?? $attempt->exercise?->audio_id;

            if (!$audioId) return;

            $accuracy   = (float) $attempt->accuracy_score;
            $wrongCount = is_array($attempt->wrong_indexes) ? count($attempt->wrong_indexes) : 0;
            $isComplete = $accuracy >= config('learning.cloze.completion_threshold', 80);


            $isRetry = DB::table('cloze_attempts')
                ->where('user_id', $attempt->user_id)
                ->where('cloze_exercise_id', $attempt->cloze_exercise_id)
                ->where('id', '!=', $attempt->id)
                ->exists();

            $metrics = [
                'cloze_attempts'       => 1,
                'cloze_completions'    => $isComplete ? 1 : 0,
                'attempt_count'        => 1,
                'total_accuracy_score' => (int) round($accuracy),
                'total_wrong_answers'  => $wrongCount,
                'retry_count'          => $isRetry ? 1 : 0,
            ];


            $this->upsertBucket($audioId, $now, $metrics);


            $this->upsertBucket(null, $now, $metrics);


            $this->updateBlankStatistics($attempt);

            $audio = $snapshot?->audio;


            $this->appendLiveFeed([
                'type'      => $isComplete ? 'completed' : 'attempted',
                'audio'     => $audio?->title ?? 'Unknown',
                'audio_id'  => $audioId,
                'audio_thumbnail' => \App\Filament\Support\CmsEntityUrls::audioThumbnailUrl($audio),
                'user'      => $this->resolveUserName($attempt->user_id),
                'accuracy'  => round($accuracy, 1),
                'timestamp' => $now->toIso8601String(),
            ]);
        } catch (\Throwable $e) {
            Log::error('[AnalyticsAggregator] Failed on ClozeAttemptSubmitted', [
                'attempt_id' => $event->attempt->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }


    private function upsertBucket(?string $audioId, \Carbon\Carbon $now, array $increments): void
    {
        $date = $now->toDateString();
        $hour = $now->hour;

        $base = [
            'audio_id'   => $audioId,
            'date'       => $date,
            'hour'       => $hour,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        try {
            DB::table('daily_analytics')->insert(array_merge($base, $increments));
            return;
        } catch (UniqueConstraintViolationException) {

        }

        $updates = ['updated_at' => $now];
        foreach ($increments as $col => $val) {
            $updates[$col] = DB::raw('`' . $col . '` + ' . (int) $val);
        }

        DB::table('daily_analytics')
            ->where('audio_id', $audioId)
            ->where('date', $date)
            ->where('hour', $hour)
            ->update($updates);
    }


    private function updateBlankStatistics($attempt): void
    {
        app(ClozeBlankStatsRecorder::class)->recordAttempt($attempt);
    }


    private function appendLiveFeed(array $entry): void
    {
        $key  = 'analytics:live_feed';
        $feed = Cache::get($key, []);

        array_unshift($feed, $entry);
        $feed = array_slice($feed, 0, 50);

        Cache::put($key, $feed, now()->addMinutes(30));
    }


    private function resolveUserName(string $userId): string
    {
        return Cache::remember("user_name:$userId", 300, function () use ($userId) {
            return DB::table('users')->where('id', $userId)->value('name') ?? 'Học viên';
        });
    }


    public function subscribe(Dispatcher $events): array
    {
        return [
            AudioPlayed::class            => 'handleAudioPlayed',
            ClozeAttemptSubmitted::class   => 'handleClozeAttemptSubmitted',
        ];
    }
}
