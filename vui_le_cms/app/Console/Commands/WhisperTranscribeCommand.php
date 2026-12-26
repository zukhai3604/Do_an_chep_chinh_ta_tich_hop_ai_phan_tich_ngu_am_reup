<?php

namespace App\Console\Commands;

use App\Jobs\ProcessAudioTranscription;
use App\Models\Audio;
use Illuminate\Console\Command;

class WhisperTranscribeCommand extends Command
{
    protected $signature = 'whisper:transcribe
        {audio_id : ID của audio cần transcribe}
        {--snapshot= : ID của snapshot (mặc định dùng current)}';

    protected $description = 'Dispatch job transcribe audio bằng Whisper cho snapshot cụ thể';

    public function handle()
    {
        $audioId = $this->argument('audio_id');
        $audio = Audio::find($audioId);

        if (!$audio) {
            $this->error("Không tìm thấy Audio với ID: {$audioId}");
            return 1;
        }


        $snapshotId = $this->option('snapshot');
        if (!$snapshotId) {
            $snapshot = $audio->resolvedSnapshot();
            if (!$snapshot) {
                $this->error("Audio này chưa có Snapshot. Vui lòng tạo Snapshot trước.");
                return 1;
            }
            $snapshotId = $snapshot->id;
        }

        $this->info("Đang dispatch transcribe cho audio '{$audio->title}', snapshot: {$snapshotId}");

        ProcessAudioTranscription::dispatch($audioId, $snapshotId);

        $this->info("Đã dispatch job. Chạy 'php artisan queue:work' để xử lý.");

        return 0;
    }
}
