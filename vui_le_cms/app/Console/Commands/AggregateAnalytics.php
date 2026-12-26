<?php

namespace App\Console\Commands;

use App\Models\DailyAnalytics;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;


class AggregateAnalytics extends Command
{
    protected $signature = 'analytics:aggregate
                            {--days=7 : Number of days to backfill}
                            {--all : Rebuild everything from the beginning}';

    protected $description = 'Backfill daily_analytics materialized counters from transactional tables';

    public function handle(): int
    {
        $this->info('🔄 Starting analytics aggregation...');

        $startDate = $this->option('all')
            ? Carbon::parse('2020-01-01')
            : now()->subDays((int) $this->option('days'));

        $endDate = now();

        $audios = DB::table('audios')->pluck('id');
        $this->info("📊 Processing {$audios->count()} audios from {$startDate->toDateString()} to {$endDate->toDateString()}");

        $bar = $this->output->createProgressBar($audios->count());

        foreach ($audios as $audioId) {
            $this->aggregateForAudio($audioId, $startDate, $endDate);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();


        $this->info('🌐 Building global platform aggregates...');
        $this->aggregateGlobal($startDate, $endDate);

        $totalRows = DailyAnalytics::count();
        $this->info("✅ Aggregation complete! Total rows in daily_analytics: {$totalRows}");

        return self::SUCCESS;
    }

    private function aggregateForAudio(string $audioId, Carbon $start, Carbon $end): void
    {

        $snapshotIds = DB::table('audio_snapshots')
            ->where('audio_id', $audioId)
            ->pluck('id');

        if ($snapshotIds->isEmpty()) return;


        $attempts = DB::table('cloze_attempts')
            ->whereIn('audio_snapshot_id', $snapshotIds)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('
                DATE(created_at) as date,
                HOUR(created_at) as hour,
                COUNT(*) as attempt_count,
                SUM(CASE WHEN accuracy_score >= ? THEN 1 ELSE 0 END) as completions,
                ROUND(SUM(accuracy_score)) as total_accuracy,
                SUM(JSON_LENGTH(wrong_indexes)) as total_wrong,
                COUNT(DISTINCT user_id) as unique_learners
            ', [config('learning.cloze.completion_threshold', 80)])
            ->groupByRaw('DATE(created_at), HOUR(created_at)')
            ->get();


        $retriesQuery = DB::table('cloze_attempts as ca')
            ->whereIn('ca.audio_snapshot_id', $snapshotIds)
            ->whereBetween('ca.created_at', [$start, $end])
            ->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('cloze_attempts as prev')
                    ->whereColumn('prev.user_id', 'ca.user_id')
                    ->whereColumn('prev.cloze_exercise_id', 'ca.cloze_exercise_id')
                    ->whereColumn('prev.created_at', '<', 'ca.created_at');
            })
            ->selectRaw('DATE(ca.created_at) as date, HOUR(ca.created_at) as hour, COUNT(*) as retry_count')
            ->groupByRaw('DATE(ca.created_at), HOUR(ca.created_at)')
            ->get()
            ->keyBy(fn ($row) => $row->date . '|' . $row->hour);

        foreach ($attempts as $row) {
            $retryCount = (int) ($retriesQuery->get($row->date . '|' . $row->hour)?->retry_count ?? 0);

            DB::table('daily_analytics')->upsert(
                [[
                    'audio_id'             => $audioId,
                    'date'                 => $row->date,
                    'hour'                 => $row->hour,
                    'cloze_attempts'       => $row->attempt_count,
                    'cloze_completions'    => $row->completions,
                    'attempt_count'        => $row->attempt_count,
                    'total_accuracy_score' => (int) $row->total_accuracy,
                    'total_wrong_answers'  => (int) $row->total_wrong,
                    'unique_learners'      => $row->unique_learners,
                    'retry_count'          => $retryCount,
                    'created_at'           => now(),
                    'updated_at'           => now(),
                ]],
                ['audio_id', 'date', 'hour'],
                ['cloze_attempts', 'cloze_completions', 'attempt_count', 'total_accuracy_score', 'total_wrong_answers', 'unique_learners', 'retry_count', 'updated_at']
            );
        }

    }

    private function aggregateGlobal(Carbon $start, Carbon $end): void
    {

        $globalRows = DB::table('daily_analytics')
            ->whereNotNull('audio_id')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('date', 'hour')
            ->selectRaw('
                date, hour,
                SUM(plays) as plays,
                SUM(unique_listeners) as unique_listeners,
                SUM(cloze_attempts) as cloze_attempts,
                SUM(cloze_completions) as cloze_completions,
                SUM(unique_learners) as unique_learners,
                SUM(attempt_count) as attempt_count,
                SUM(total_accuracy_score) as total_accuracy_score,
                SUM(total_wrong_answers) as total_wrong_answers,
                SUM(retry_count) as retry_count
            ')
            ->get();

        foreach ($globalRows as $row) {
            DB::table('daily_analytics')->upsert(
                [[
                    'audio_id'             => null,
                    'date'                 => $row->date,
                    'hour'                 => $row->hour,
                    'plays'                => $row->plays,
                    'unique_listeners'     => $row->unique_listeners,
                    'cloze_attempts'       => $row->cloze_attempts,
                    'cloze_completions'    => $row->cloze_completions,
                    'unique_learners'      => $row->unique_learners,
                    'attempt_count'        => $row->attempt_count,
                    'total_accuracy_score' => $row->total_accuracy_score,
                    'total_wrong_answers'  => $row->total_wrong_answers,
                    'retry_count'          => $row->retry_count,
                    'created_at'           => now(),
                    'updated_at'           => now(),
                ]],
                ['audio_id', 'date', 'hour'],
                ['plays', 'unique_listeners', 'cloze_attempts', 'cloze_completions', 'unique_learners', 'attempt_count', 'total_accuracy_score', 'total_wrong_answers', 'retry_count', 'updated_at']
            );
        }
    }
}
