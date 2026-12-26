<?php

namespace App\Services\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;


class TrendCalculationService
{
    private const CACHE_TTL = 600;

    public static function forgetDailyCaches(?string $date = null): void
    {
        $date ??= now()->toDateString();

        Cache::forget('analytics:hot_audios:' . $date);
        Cache::forget('analytics:replayed:' . $date);
        Cache::forget('analytics:hardest:' . $date);
        Cache::forget('analytics:most_attempted_cloze:' . $date);
    }


    public static function calculateClozeDifficultyScore(
        float $avgAccuracy,
        int $totalAttempts,
        int $totalRetries,
        int $totalCompletions,
    ): int {
        if ($totalAttempts <= 0) {
            return 0;
        }

        $weights = config('learning.cloze.difficulty_weights', [
            'accuracy' => 60,
            'fail'     => 25,
            'retry'    => 15,
        ]);

        $accuracyComponent = max(0.0, min(100.0, 100 - $avgAccuracy));
        $failComponent     = min(100.0, (($totalAttempts - $totalCompletions) / $totalAttempts) * 100);
        $retryComponent    = min(100.0, ($totalRetries / $totalAttempts) * 100);

        $score = (($weights['accuracy'] / 100) * $accuracyComponent)
            + (($weights['fail'] / 100) * $failComponent)
            + (($weights['retry'] / 100) * $retryComponent);

        return (int) round(max(0, min(100, $score)));
    }

    public static function clozeDifficultyLabel(int $score): string
    {
        return match (true) {
            $score >= 70 => 'Rất khó',
            $score >= 55 => 'Khó',
            $score >= 30 => 'Trung bình',
            default      => 'Dễ',
        };
    }


    public function getHotAudios(int $limit = 20): array
    {
        return Cache::remember('analytics:hot_audios:' . now()->toDateString(), self::CACHE_TTL, function () use ($limit) {
            $today     = now()->toDateString();
            $yesterday = now()->subDay()->toDateString();


            $todayStats = DB::table('daily_analytics')
                ->whereNotNull('audio_id')
                ->where('date', $today)
                ->groupBy('audio_id')
                ->selectRaw('
                    audio_id,
                    SUM(plays) as plays_today,
                    SUM(cloze_attempts) as attempts_today,
                    SUM(unique_learners) as learners_today,
                    SUM(attempt_count) as attempt_count_today,
                    SUM(total_accuracy_score) as total_accuracy_today,
                    SUM(cloze_completions) as completions_today,
                    SUM(total_wrong_answers) as wrong_today,
                    SUM(retry_count) as retry_today
                ')
                ->get()
                ->keyBy('audio_id');

            $yesterdayStats = DB::table('daily_analytics')
                ->whereNotNull('audio_id')
                ->where('date', $yesterday)
                ->groupBy('audio_id')
                ->selectRaw('
                    audio_id,
                    SUM(plays) as plays_prev,
                    SUM(cloze_attempts) as attempts_prev
                ')
                ->get()
                ->keyBy('audio_id');


            $velocities = $this->calculateVelocities();


            $audios = $this->activeAudiosQuery()
                ->leftJoin('audio_categories', 'audios.category_id', '=', 'audio_categories.id')
                ->select(
                    'audios.id',
                    'audios.title',
                    'audios.thumbnail_public_id',
                    'audios.total_plays',
                    'audio_categories.name as category',
                )
                ->get();

            $ranked = [];
            foreach ($audios as $audio) {
                $ts = $todayStats->get($audio->id);
                $ys = $yesterdayStats->get($audio->id);
                $vel = $velocities[$audio->id] ?? 0;

                $playsToday    = $ts->plays_today ?? 0;
                $attemptsToday = $ts->attempts_today ?? 0;
                $learnersToday = $ts->learners_today ?? 0;
                $attemptCount  = $ts->attempt_count_today ?? 0;
                $totalAccuracy = $ts->total_accuracy_today ?? 0;
                $completions   = $ts->completions_today ?? 0;
                $wrongToday    = $ts->wrong_today ?? 0;
                $retryToday    = $ts->retry_today ?? 0;

                $playsPrev    = $ys->plays_prev ?? 0;
                $attemptsPrev = $ys->attempts_prev ?? 0;


                $hotScore = $playsToday + $attemptsToday;


                $trendScore = ($playsToday * 2 + $attemptsToday * 3 + $learnersToday * 2)
                    - ($playsPrev + $attemptsPrev);


                $velocityScore = $vel;


                $compositeScore = round(
                    $hotScore
                    + (max(0, $trendScore) * 0.3)
                    + (max(0, $velocityScore) * 0.3),
                    1
                );

                $avgAccuracy = $attemptCount > 0 ? round($totalAccuracy / $attemptCount, 1) : null;

                $ranked[] = [
                    'id'              => $audio->id,
                    'title'           => $audio->title,
                    'thumbnail_url'   => $audio->thumbnail_public_id
                        ? app(\App\Services\Media\CloudinaryMediaService::class)->generateOptimizedUrl(
                            $audio->thumbnail_public_id,
                            'image',
                            null,
                            ['w_400', 'h_400', 'c_fill']
                        ) : null,
                    'category'        => $audio->category,
                    'plays_today'     => $playsToday,
                    'listeners_today' => $learnersToday,
                    'attempts_today'  => $attemptsToday,
                    'avg_accuracy'    => $avgAccuracy,
                    'completions'     => $completions,
                    'wrong_count'     => $wrongToday,
                    'retry_count'     => $retryToday,
                    'hot_score'       => $hotScore,
                    'trend_score'     => $trendScore,
                    'velocity_score'  => $velocityScore,
                    'composite_score' => $compositeScore,
                    'trend_badge'     => $this->assignBadge($trendScore, $velocityScore, $hotScore, $playsToday),
                ];
            }


            $ranked = array_values(array_filter(
                $ranked,
                fn (array $item): bool => ($item['hot_score'] ?? 0) > 0,
            ));


            usort($ranked, fn ($a, $b) => $b['composite_score'] <=> $a['composite_score']);


            foreach ($ranked as $i => &$item) {
                $item['rank'] = $i + 1;
            }

            return array_slice($ranked, 0, $limit);
        });
    }


    private function activeAudiosQuery()
    {
        return DB::table('audios')
            ->whereNull('audios.deleted_at')
            ->where('audios.status', 'approved')
            ->where('audios.is_enabled', true);
    }


    private function calculateVelocities(): array
    {
        $now = now();
        $currentHour = $now->hour;
        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();


        $recentHours = [];
        $prevHours   = [];

        for ($i = 0; $i < 6; $i++) {
            $h = $currentHour - $i;
            $d = $today;
            if ($h < 0) {
                $h += 24;
                $d = $yesterday;
            }
            $recentHours[] = ['date' => $d, 'hour' => $h];
        }

        for ($i = 6; $i < 12; $i++) {
            $h = $currentHour - $i;
            $d = $today;
            if ($h < 0) {
                $h += 24;
                $d = $yesterday;
            }
            $prevHours[] = ['date' => $d, 'hour' => $h];
        }

        $recentActivity = $this->sumActivityForHours($recentHours);
        $prevActivity   = $this->sumActivityForHours($prevHours);

        $velocities = [];
        foreach ($recentActivity as $audioId => $recent) {
            $prev = $prevActivity[$audioId] ?? 0;
            $velocities[$audioId] = $recent - $prev;
        }

        return $velocities;
    }

    private function sumActivityForHours(array $hourSpecs): array
    {
        if (empty($hourSpecs)) return [];

        $query = DB::table('daily_analytics')
            ->whereNotNull('audio_id')
            ->where(function ($q) use ($hourSpecs) {
                foreach ($hourSpecs as $spec) {
                    $q->orWhere(function ($qq) use ($spec) {
                        $qq->where('date', $spec['date'])->where('hour', $spec['hour']);
                    });
                }
            })
            ->groupBy('audio_id')
            ->selectRaw('audio_id, SUM(plays + cloze_attempts) as total')
            ->pluck('total', 'audio_id');

        return $query->toArray();
    }


    private function assignBadge(int $trendScore, int $velocityScore, int $hotScore, int $playsToday): string
    {
        if ($velocityScore > 5 && $hotScore > 10) return '🔥 Đang Hot';
        if ($trendScore > 5 && $velocityScore > 0)  return '🚀 Lên Xu Hướng';
        if ($trendScore > 0)                         return '⚡ Mới Nổi';
        if ($trendScore < 0)                         return '❄️ Giảm Nhiệt';
        return '—';
    }


    public function getMostReplayed(int $limit = 10): array
    {
        return Cache::remember('analytics:replayed:' . now()->toDateString(), 900, function () use ($limit) {
            return $this->activeAudiosQuery()
                ->where('audios.total_plays', '>', 0)
                ->selectRaw('
                    id, title, thumbnail_public_id, total_plays, total_completions,
                    (SELECT COUNT(DISTINCT user_id) FROM user_learning_histories WHERE audio_id = audios.id) as unique_listeners
                ')
                ->orderByRaw('total_plays / GREATEST((SELECT COUNT(DISTINCT user_id) FROM user_learning_histories WHERE audio_id = audios.id), 1) DESC')
                ->limit($limit)
                ->get()
                ->map(function ($audio) {
                    $listeners = max((int) $audio->unique_listeners, 1);
                    $audio->replay_rate     = round($audio->total_plays / $listeners, 2);
                    $audio->completion_rate = $listeners > 0
                        ? round(($audio->total_completions / $listeners) * 100, 1) : 0;
                    $audio->thumbnail_url = $audio->thumbnail_public_id
                        ? app(\App\Services\Media\CloudinaryMediaService::class)->generateOptimizedUrl($audio->thumbnail_public_id, 'image', null, ['w_400', 'h_400', 'c_fill'])
                        : null;
                    return (array) $audio;
                })
                ->toArray();
        });
    }


    public function getHardestCloze(int $limit = 10): array
    {
        return Cache::remember('analytics:hardest:' . now()->toDateString(), 900, function () use ($limit) {
            $minAttempts = (int) config('learning.cloze.difficulty_min_attempts', 5);

            return $this->clozeInsightRows()
                ->havingRaw('COUNT(*) >= ?', [$minAttempts])
                ->get()
                ->map(function ($row) {
                    $attempts = (int) $row->total_attempts;
                    $avgAccuracy = $attempts > 0
                        ? round($row->total_accuracy_score / $attempts, 1)
                        : 0.0;

                    $difficulty = self::calculateClozeDifficultyScore(
                        $avgAccuracy,
                        $attempts,
                        (int) $row->total_retries,
                        (int) $row->total_completions,
                    );

                    return array_merge((array) $row, [
                        'avg_accuracy'     => $avgAccuracy,
                        'difficulty_score' => $difficulty,
                        'difficulty_label' => self::clozeDifficultyLabel($difficulty),
                        'thumbnail_url'    => $row->thumbnail_public_id
                            ? app(\App\Services\Media\CloudinaryMediaService::class)->generateOptimizedUrl(
                                $row->thumbnail_public_id,
                                'image',
                                null,
                                ['w_400', 'h_400', 'c_fill']
                            )
                            : null,
                    ]);
                })
                ->sortByDesc('difficulty_score')
                ->take($limit)
                ->values()
                ->toArray();
        });
    }


    public function getMostAttemptedCloze(int $limit = 10): array
    {
        return Cache::remember('analytics:most_attempted_cloze:' . now()->toDateString(), 900, function () use ($limit) {
            return $this->clozeInsightRows()
                ->havingRaw('COUNT(*) > 0')
                ->get()
                ->map(function ($row) {
                    $attempts = (int) $row->total_attempts;
                    $avgAccuracy = $attempts > 0
                        ? round($row->total_accuracy_score / $attempts, 1)
                        : 0.0;
                    $completions = (int) $row->total_completions;
                    $completionRate = $attempts > 0
                        ? round(($completions / $attempts) * 100, 1)
                        : 0.0;

                    return array_merge((array) $row, [
                        'avg_accuracy'      => $avgAccuracy,
                        'completion_rate' => $completionRate,
                        'thumbnail_url'     => $row->thumbnail_public_id
                            ? app(\App\Services\Media\CloudinaryMediaService::class)->generateOptimizedUrl(
                                $row->thumbnail_public_id,
                                'image',
                                null,
                                ['w_400', 'h_400', 'c_fill']
                            )
                            : null,
                    ]);
                })
                ->sortByDesc('total_attempts')
                ->take($limit)
                ->values()
                ->toArray();
        });
    }


    private function clozeInsightRows()
    {
        $since = $this->clozeInsightSinceDate();
        $threshold = (int) config('learning.cloze.completion_threshold', 80);

        return DB::table('cloze_attempts')
            ->join('cloze_exercises', 'cloze_attempts.cloze_exercise_id', '=', 'cloze_exercises.id')
            ->join('audios', 'cloze_exercises.audio_id', '=', 'audios.id')
            ->whereNull('audios.deleted_at')
            ->where('audios.status', 'approved')
            ->where('audios.is_enabled', true)
            ->where('cloze_attempts.completed_at', '>=', $since)
            ->groupBy('cloze_exercises.audio_id', 'audios.title', 'audios.thumbnail_public_id')
            ->selectRaw('
                cloze_exercises.audio_id as id,
                audios.title,
                audios.thumbnail_public_id,
                COUNT(*) as total_attempts,
                SUM(CASE WHEN EXISTS (
                    SELECT 1 FROM cloze_attempts prev
                    WHERE prev.user_id = cloze_attempts.user_id
                      AND prev.cloze_exercise_id = cloze_attempts.cloze_exercise_id
                      AND prev.id <> cloze_attempts.id
                      AND prev.completed_at < cloze_attempts.completed_at
                ) THEN 1 ELSE 0 END) as total_retries,
                SUM(COALESCE(JSON_LENGTH(cloze_attempts.wrong_indexes), 0)) as total_wrong,
                SUM(ROUND(cloze_attempts.accuracy_score)) as total_accuracy_score,
                SUM(CASE WHEN cloze_attempts.accuracy_score >= ? THEN 1 ELSE 0 END) as total_completions
            ', [$threshold]);
    }

    private function clozeInsightSinceDate(): string
    {
        $days = (int) config('learning.cloze.insight_lookback_days', 30);

        return Carbon::now()->subDays(max(1, $days))->toDateString();
    }


    public function getMostLoved(int $limit = 10): array
    {

        $favorites = DB::table('user_favorite_audios')
            ->select('audio_id', DB::raw('COUNT(user_id) as favorites_count'))
            ->groupBy('audio_id')
            ->orderByDesc('favorites_count')
            ->limit($limit)
            ->get();

        if ($favorites->isEmpty()) {
            return [];
        }

        $audioIds = $favorites->pluck('audio_id')->toArray();


        $metrics = DB::table('daily_analytics')
            ->whereIn('audio_id', $audioIds)
            ->selectRaw('
                audio_id,
                SUM(cloze_attempts) as attempts,
                SUM(cloze_completions) as completions,
                SUM(plays) as plays,
                SUM(unique_listeners) as listeners
            ')
            ->groupBy('audio_id')
            ->get()
            ->keyBy('audio_id');

        $audios = $this->activeAudiosQuery()
            ->whereIn('audios.id', $audioIds)
            ->select('audios.id', 'audios.title', 'audios.thumbnail_public_id')
            ->get()
            ->keyBy('id');

        $result = [];
        foreach ($favorites as $fav) {
            $id = $fav->audio_id;
            $audio = $audios->get($id);
            if (!$audio) continue;

            $m = $metrics->get($id);
            $completionRate = ($m && $m->attempts > 0) ? ($m->completions / $m->attempts) * 100 : 0;
            $replayRate = ($m && $m->listeners > 0) ? ($m->plays / $m->listeners) : 0;

            $result[] = [
                'id'              => $id,
                'title'           => $audio->title,
                'thumbnail_url'   => $audio->thumbnail_public_id
                    ? app(\App\Services\Media\CloudinaryMediaService::class)->generateOptimizedUrl($audio->thumbnail_public_id, 'image', null, ['w_400', 'h_400', 'c_fill'])
                    : null,
                'favorites_count' => $fav->favorites_count,
                'completion_rate' => round($completionRate, 1),
                'replay_rate'     => round($replayRate, 1),
                'retention'       => 0,
            ];
        }

        return collect($result)->sortByDesc('favorites_count')->values()->toArray();
    }
}
