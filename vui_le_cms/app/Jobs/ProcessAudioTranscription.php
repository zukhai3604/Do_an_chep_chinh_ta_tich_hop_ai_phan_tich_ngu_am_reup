<?php

namespace App\Jobs;

use App\Services\Audio\WhisperPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;


class ProcessAudioTranscription implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 1200;
    public $tries = 3;
    public $backoff = [30, 60, 120];

    public function __construct(
        protected string $audioId,
        protected string $snapshotId,
        protected string $priority = 'whisper-low'
    ) {
        $this->onQueue($priority);
    }

    public function handle(WhisperPipeline $pipeline): void
    {
        $lock = \Illuminate\Support\Facades\Cache::lock("whisper:snapshot:{$this->snapshotId}", 1200);

        if (!$lock->get()) {
            Log::warning("Whisper job already processing for snapshot {$this->snapshotId}. Aborting to prevent concurrency.");
            $this->release(30);
            return;
        }

        try {
            $startTime = microtime(true);
            Log::info("Starting transcription for audio: {$this->audioId}, snapshot: {$this->snapshotId}");

            $pipeline->run($this->audioId, $this->snapshotId);

            $duration = microtime(true) - $startTime;
            Log::info("Whisper duration per snapshot: {$duration}s", [
                'audio_id' => $this->audioId,
                'snapshot_id' => $this->snapshotId,
                'metric' => 'whisper_duration_sec',
                'value' => $duration
            ]);
        } catch (\Exception $e) {
            Log::error("Whisper job failed", ['error' => $e->getMessage()]);
            throw $e;
        } finally {
            $lock->release();
        }
    }


    public function failed(?\Throwable $exception): void
    {
        Log::critical("Whisper process failed after {$this->tries} retries", [
            'audio_id' => $this->audioId,
            'snapshot_id' => $this->snapshotId,
            'error' => $exception?->getMessage(),
            'alert' => 'whisper_retry_exceeded'
        ]);


        \App\Models\WhisperJob::where('audio_snapshot_id', $this->snapshotId)
            ->where('status', 'processing')
            ->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'completed_at' => now(),
            ]);
    }
}
