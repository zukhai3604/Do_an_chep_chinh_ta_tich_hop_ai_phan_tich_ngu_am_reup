<?php

namespace App\Filament\Concerns;

use App\Filament\Support\CmsContentLabels;
use App\Models\WhisperJob;
use App\Services\Audio\WhisperValidationService;
use Filament\Notifications\Notification;

trait InteractsWithAudioScriptAiScan
{
    public bool $scriptAiScanRunning = false;

    public bool $scriptWhisperPending = false;


    public function startScriptAiScan(): void
    {
        if ($this->scriptAiScanRunning) {
            return;
        }

        $workingSnapshotId = property_exists($this, 'workingSnapshotId') ? $this->workingSnapshotId : null;

        $content = trim(app(\App\Services\Audio\ScriptSnapshotService::class)->getScriptContent(
            $this->record,
            $workingSnapshotId
        ));

        if ($content === '') {
            return;
        }

        $this->runScriptLyricPreview($content);
    }


    public function recheckScriptLyric(?string $content = null): void
    {
        if ($this->scriptAiScanRunning) {
            return;
        }

        $content = trim($content ?? (string) ($this->mountedActionsData['edit_and_check_script']['content'] ?? ''));

        if ($content === '') {
            Notification::make()
                ->title('Chưa có lời thoại')
                ->body('Nhập lời ở ô bên trái trước khi kiểm tra.')
                ->warning()
                ->send();

            return;
        }

        app(WhisperValidationService::class)->invalidatePreviewCache(
            $this->record,
            $content
        );

        $this->runScriptLyricPreview($content, forceQueue: true, notifySuccess: true);
    }

    public function pollScriptWhisperStatus(): void
    {
        $this->refreshWhisperTranscriptionUi(true);
    }

    protected function refreshWhisperTranscriptionUi(bool $notify): void
    {
        if (! $this->record) {
            return;
        }

        $validator = app(WhisperValidationService::class);
        $snapshotId = property_exists($this, 'workingSnapshotId') ? $this->workingSnapshotId : null;

        if ($validator->hasActiveTranscriptionJob($this->record, $snapshotId)) {
            $latestJob = WhisperJob::query()
                ->where('audio_id', $this->record->id)
                ->whereIn('status', ['pending', 'processing'])
                ->latest('started_at')
                ->first();

            if ($latestJob && property_exists($this, 'activeWhisperJobId')) {
                $this->activeWhisperJobId = $latestJob->id;
            }

            $this->scriptWhisperPending = true;

            return;
        }

        $wasWaiting = $this->scriptWhisperPending
            || (property_exists($this, 'activeWhisperJobId') && $this->activeWhisperJobId);

        if (! $wasWaiting) {
            return;
        }

        $latestJob = WhisperJob::query()
            ->where('audio_id', $this->record->id)
            ->latest('started_at')
            ->first();

        $this->scriptWhisperPending = false;

        if (property_exists($this, 'activeWhisperJobId')) {
            $this->activeWhisperJobId = null;
        }

        $validator->invalidateRequestCache((string) $this->record->id);

        if (method_exists($this, 'refreshAfterSnapshotMutation')) {
            $this->refreshAfterSnapshotMutation();
        } else {
            $this->dispatch('$refresh');
        }

        if (! $notify) {
            return;
        }

        if ($validator->hasTranscriptionCache($this->record)) {
            Notification::make()
                ->title('Xử lý audio xong ✅')
                ->body('Bản xem trước đã sẵn sàng.')
                ->success()
                ->send();

            return;
        }

        if ($latestJob && $latestJob->status === 'failed') {
            Notification::make()
                ->title('Xử lý audio thất bại 🚨')
                ->body($latestJob->error_message ?? 'Không thể đọc file audio.')
                ->danger()
                ->send();
        }
    }

    protected function runScriptLyricPreview(string $content, bool $forceQueue = false, bool $notifySuccess = false): void
    {
        $this->scriptAiScanRunning = true;

        try {
            $snapshotId = property_exists($this, 'workingSnapshotId') ? $this->workingSnapshotId : null;

            $result = app(WhisperValidationService::class)->previewFromCache(
                $this->record,
                $content,
                $snapshotId,
                $forceQueue
            );

            $status = $result['status'] ?? '';
            $this->scriptWhisperPending = $status === 'pending';

            $this->notifyScriptLyricPreviewResult($result, $notifySuccess);
        } catch (\Throwable $e) {
            $this->scriptWhisperPending = false;

            Notification::make()
                ->title('Lỗi xử lý audio')
                ->body($e->getMessage())
                ->danger()
                ->send();
        } finally {
            $this->scriptAiScanRunning = false;
            $this->dispatch('$refresh');
        }
    }


    protected function notifyScriptLyricPreviewResult(array $result, bool $notifySuccess = false): void
    {
        $status = $result['status'] ?? '';

        if ($status === 'error') {
            Notification::make()
                ->title('Lỗi xử lý audio')
                ->body($result['message'] ?? 'Không thể đọc file audio.')
                ->danger()
                ->send();

            return;
        }

        if ($status === 'pending') {
            Notification::make()
                ->title(CmsContentLabels::DANG_XU_LY_AUDIO)
                ->body('Hệ thống đang nghe file audio — bản xem trước sẽ tự cập nhật khi xong.')
                ->warning()
                ->send();

            return;
        }

        if ($status === 'success' && $notifySuccess) {
            Notification::make()
                ->title('Đã kiểm tra')
                ->success()
                ->send();
        }
    }
}
