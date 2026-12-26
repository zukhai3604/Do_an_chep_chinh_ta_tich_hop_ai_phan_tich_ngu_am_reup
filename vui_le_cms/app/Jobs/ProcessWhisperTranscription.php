<?php

namespace App\Jobs;

use App\Models\Audio;
use App\Models\WhisperJob;
use App\Services\Audio\WhisperValidationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;


class ProcessWhisperTranscription implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1200;

    public int $tries = 3;


    public array $backoff = [30, 60, 120];

    public function __construct(
        protected string $audioId,
        protected ?string $audioSnapshotId = null,
        protected ?string $whisperJobId = null,
    ) {
        $this->onQueue('whisper-low');
    }

    public function handle(WhisperValidationService $service): void
    {
        $audio = Audio::findOrFail($this->audioId);

        $job = $this->whisperJobId
            ? WhisperJob::find($this->whisperJobId)
            : WhisperJob::query()
                ->where('audio_id', $audio->id)
                ->when($this->audioSnapshotId, fn ($q) => $q->where('audio_snapshot_id', $this->audioSnapshotId))
                ->whereIn('status', ['pending', 'processing'])
                ->latest('created_at')
                ->first();

        if ($job) {
            $job->update([
                'status' => 'processing',
                'started_at' => $job->started_at ?? now(),
            ]);
        } else {
            $job = WhisperJob::create([
                'audio_id' => $audio->id,
                'audio_snapshot_id' => $this->audioSnapshotId,
                'user_id' => $audio->user_id,
                'job_id' => (string) Str::uuid(),
                'status' => 'processing',
                'model_used' => config('services.whisper.model', 'base'),
                'started_at' => now(),
            ]);
        }

        try {
            $service->runTranscriptionForQueue($audio);

            $job->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('ProcessWhisperTranscription failed', [
                'audio_id' => $this->audioId,
                'error' => $e->getMessage(),
            ]);

            $job->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            throw $e;
        }
    }
}
