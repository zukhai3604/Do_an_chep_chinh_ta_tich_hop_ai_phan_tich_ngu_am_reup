<?php

namespace App\Jobs;

use App\Models\ClozeAttempt;
use App\Services\AiCoach\Pipeline\AiCoachService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateAiCoachFeedback implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ClozeAttempt $attempt;

    public $tries = 2;

    public $timeout = 200;

    public $uniqueFor = 300;

    public function __construct(ClozeAttempt $attempt)
    {
        $this->attempt = $attempt;
        $this->onQueue((string) config('queue.ai_coach_queue', 'default'));
    }

    public function uniqueId(): string
    {
        return 'ai-coach:' . $this->attempt->id;
    }

    public function handle(): void
    {
        @set_time_limit(0);

        try {
            $attempt = ClozeAttempt::with(['exercise.audioSnapshot', 'user'])->find($this->attempt->id);
            if ($attempt === null) {
                return;
            }

            $coach = app(AiCoachService::class);
            $activeModel = $coach->getActiveModel();
            $existing = \App\Models\AttemptAiFeedback::query()
                ->where('attempt_id', $attempt->id)
                ->where('model', $activeModel)
                ->first();

            if ($existing !== null && ! $coach->isCacheStale($existing->analysis_json)) {
                return;
            }

            $coach->generateFeedback($attempt);

            $userId = $attempt->user_id;
            if ($userId) {
                try {
                    app(\App\Services\Notification\NotificationService::class)->notifyUser($userId, [
                        'title' => 'AI Coach đã sẵn sàng',
                        'content' => 'Phân tích bài chép chính tả của bạn đã hoàn tất. Mở kết quả để xem góp ý.',
                        'type' => 'ai_coach_ready',
                        'target_url' => "result://{$attempt->id}",
                        'metadata' => [
                            'attempt_id' => $attempt->id,
                        ],
                    ]);
                } catch (\Throwable $notifyError) {
                    Log::warning('AI Coach ready notification skipped', [
                        'attempt_id' => $attempt->id,
                        'error' => $notifyError->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('GenerateAiCoachFeedback failed: ' . $e->getMessage(), [
                'attempt_id' => $this->attempt->id,
            ]);

            throw $e;
        }
    }
}
