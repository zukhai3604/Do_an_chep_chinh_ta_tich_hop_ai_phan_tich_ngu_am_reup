<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\Comment;
use App\Models\UserAudioProgress;
use App\Models\UserLearningHistory;
use App\Services\Cloze\AudioClozeActivityService;
use App\Services\Cloze\AudioClozeBlankStatsService;
use App\Services\Comment\CommentService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;


class AudioCmsStatsService
{
    public function heroMetrics(Audio $record): array
    {
        $cacheKey = "audio_cms_hero:{$record->id}";

        $cached = Cache::remember($cacheKey, 30, function () use ($record) {
            $threshold = (int) config('learning.cloze.completion_threshold', 80);

            $attemptAgg = DB::table('cloze_attempts')
                ->join('cloze_exercises', 'cloze_exercises.id', '=', 'cloze_attempts.cloze_exercise_id')
                ->where('cloze_exercises.audio_id', $record->id)
                ->selectRaw('
                    COUNT(*) as total_attempts,
                    SUM(CASE WHEN cloze_attempts.accuracy_score >= ? THEN 1 ELSE 0 END) as completions,
                    COUNT(DISTINCT cloze_attempts.user_id) as unique_learners,
                    AVG(cloze_attempts.accuracy_score) as avg_accuracy
                ', [$threshold])
                ->first();

            return [
                'cloze_attempts'       => (int) ($attemptAgg->total_attempts ?? 0),
                'completions'          => (int) ($attemptAgg->completions ?? 0),
                'unique_learners'      => (int) ($attemptAgg->unique_learners ?? 0),
                'avg_accuracy'         => round((float) ($attemptAgg->avg_accuracy ?? 0), 1),
                'completion_threshold' => $threshold,
            ];
        });

        $fresh = $record->fresh();

        return array_merge($cached, [
            'views' => (int) ($fresh->total_views ?? 0),
            'plays' => (int) ($fresh->total_plays ?? 0),
        ]);
    }


    public function detailsData(Audio $record, ?string $blankStatsSort, string $returnUrl): array
    {
        $audioId = $record->id;
        $hero = $this->heroMetrics($record);
        $threshold = $hero['completion_threshold'];

        $learningActivityService = app(AudioClozeActivityService::class);
        $activityPreviewLimit = AudioClozeActivityService::PREVIEW_LIMIT;
        $activityModalLimit = AudioClozeActivityService::MODAL_LIMIT;

        $listenerHistory = UserLearningHistory::query()
            ->where('audio_id', $audioId)
            ->whereNotNull('last_listened_at')
            ->with('user')
            ->orderByDesc('last_listened_at')
            ->limit(30)
            ->get()
            ->keyBy('user_id');

        $progressRows = UserAudioProgress::query()
            ->where('audio_id', $audioId)
            ->with('user')
            ->orderByDesc('updated_at')
            ->limit(30)
            ->get()
            ->keyBy('user_id');

        $listenerUserIds = $listenerHistory->keys()->merge($progressRows->keys())->unique();

        $listenerList = $listenerUserIds
            ->map(function (string $userId) use ($listenerHistory, $progressRows) {
                $history = $listenerHistory->get($userId);
                $progress = $progressRows->get($userId);

                return (object) [
                    'user_id' => $userId,
                    'user' => $history?->user ?? $progress?->user,
                    'last_listened_at' => $history?->last_listened_at ?? $progress?->updated_at,
                    'progress' => $progress,
                ];
            })
            ->sortByDesc(fn ($row) => $row->last_listened_at?->getTimestamp() ?? 0)
            ->values()
            ->take(15);

        $blankStatsService = app(AudioClozeBlankStatsService::class);
        $blankStatsSort = AudioClozeBlankStatsService::normalizeSort($blankStatsSort);

        $blankStatsSummary = $blankStatsService->summaryForAudioAllExercises($audioId, wrongOnly: true);
        $blankStatsRows = $blankStatsService->detailedRowsForAudioAllExercises(
            $audioId,
            AudioClozeBlankStatsService::PREVIEW_LIMIT,
            $blankStatsSort,
            wrongOnly: true,
        );

        $completedActivityCount = $learningActivityService->countCompletedForAudio($audioId);
        $draftActivityCount = $learningActivityService->countDraftsForAudio($audioId);

        $commentService = app(CommentService::class);
        $comments = $commentService->getFullCommentsTree($audioId);

        return [
            'realClozeAttempts' => $hero['cloze_attempts'],
            'realCompletions' => $hero['completions'],
            'realUniqueLearners' => $hero['unique_learners'],
            'completionThreshold' => $threshold,
            'avgAccuracy' => $hero['avg_accuracy'],
            'listenerTotalCount' => $listenerUserIds->count(),
            'listenerList' => $listenerList,
            'blankStatsSummary' => $blankStatsSummary,
            'blankStatsRows' => $blankStatsRows,
            'blankStatsDetailUrl' => \App\Filament\Resources\AudioResource::getUrl('cloze-blank-stats', ['record' => $record]),
            'blankStatsHasMore' => ($blankStatsSummary['wrong_blanks'] ?? 0) > AudioClozeBlankStatsService::PREVIEW_LIMIT,
            'completedActivityCount' => $completedActivityCount,
            'draftActivityCount' => $draftActivityCount,
            'completedActivitiesPreview' => $learningActivityService->completedForAudio($audioId, $activityPreviewLimit),
            'draftActivitiesPreview' => $learningActivityService->draftsForAudio($audioId, $activityPreviewLimit),
            'completedActivitiesAll' => $learningActivityService->completedForAudio($audioId, $activityModalLimit),
            'draftActivitiesAll' => $learningActivityService->draftsForAudio($audioId, $activityModalLimit),
            'completedActivitiesHasMore' => $completedActivityCount > $activityPreviewLimit,
            'draftActivitiesHasMore' => $draftActivityCount > $activityPreviewLimit,
            'completedActivitiesMoreCount' => max(0, $completedActivityCount - $activityPreviewLimit),
            'draftActivitiesMoreCount' => max(0, $draftActivityCount - $activityPreviewLimit),
            'comments' => $comments,
            'commentTotal' => $commentService->countForAudio($audioId),
            'commentRootCount' => count($comments),
            'commentPreview' => collect($comments)->take(CommentService::PREVIEW_LIMIT),
            'commentsHasMore' => count($comments) > CommentService::PREVIEW_LIMIT,
            'commentContentPreviewLength' => CommentService::CONTENT_PREVIEW_LENGTH,
            'commentReportedCount' => Comment::query()
                ->where('audio_id', $audioId)
                ->whereHas('reports')
                ->count(),
            'clozeReturnUrl' => $returnUrl,
        ];
    }

    public static function flushHeroCache(string $audioId): void
    {
        Cache::forget("audio_cms_hero:{$audioId}");
    }
}
