<?php

namespace App\Services\Audio;

use App\Filament\Resources\AudioResource;
use App\Models\Audio;
use App\Models\AudioScript;
use App\Models\AudioSnapshot;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;


class ScriptSnapshotService
{

    public function resolveWorkingSnapshot(Audio $record, ?string $preferredId = null): ?AudioSnapshot
    {
        $snapId = $preferredId
            ?? session('audio_working_snap_' . $record->id)
            ?? $record->current_snapshot_id
            ?? $record->snapshots()->orderByDesc('version')->value('id');

        if (!$snapId) {
            return null;
        }

        $snapshot = AudioSnapshot::query()
            ->where('id', $snapId)
            ->where('audio_id', $record->id)
            ->first();

        if ($snapshot) {
            session(['audio_working_snap_' . $record->id => $snapshot->id]);
        }

        return $snapshot;
    }

    public function getScriptContent(Audio $record, ?string $preferredSnapshotId = null): string
    {
        $snapshot = $this->resolveWorkingSnapshot($record, $preferredSnapshotId);

        if ($snapshot && filled(trim((string) $snapshot->transcript_text))) {
            return $snapshot->transcript_text;
        }

        return $record->currentScript?->content ?? '';
    }


    public function isEditable(Audio $record, AudioSnapshot $snapshot): bool
    {
        if ($snapshot->status === 'archived') {
            return false;
        }

        $isLive = $record->current_snapshot_id === $snapshot->id
            && $snapshot->status === 'published';

        return !$isLive;
    }


    public function saveScriptWithAlignment(Audio $record, string $content, ?string $preferredSnapshotId = null): bool
    {
        $content = \App\Models\Audio::sanitizeUtf8(trim($content));

        if ($content === '') {
            Notification::make()
                ->title('Kịch bản trống')
                ->body('Vui lòng nhập nội dung kịch bản trước khi lưu.')
                ->warning()
                ->send();

            return false;
        }

        $snapshot = $this->resolveWorkingSnapshot($record, $preferredSnapshotId);

        if ($snapshot && ! $this->isEditable($record, $snapshot)) {
            Notification::make()
                ->title('Không thể sửa phiên bản này')
                ->body('Phiên bản đang phát hành hoặc đã lưu trữ không thể sửa. Hãy nhân bản thành bản nháp và chọn trong bảng phiên bản.')
                ->danger()
                ->send();

            return false;
        }


        if ($snapshot && $snapshot->clozeExercises()->exists()) {
            $currentText = trim((string) ($snapshot->transcript_text ?? ''));
            if ($currentText !== '' && $currentText !== $content) {
                Notification::make()
                    ->title('Không thể sửa kịch bản')
                    ->body('Phiên bản này đã có bài chép chính tả. Hãy tạo bản nháp mới để tránh làm lệch vị trí ô trống của học viên.')
                    ->danger()
                    ->persistent()
                    ->send();

                return false;
            }
        }

        if (! $snapshot) {
            $snapshot = app(AudioPublishService::class)->generateDraftSnapshot($record);
        }

        $this->syncMasterScript($record, $content);


        if (
            trim($content) === trim((string) ($snapshot->transcript_text ?? ''))
            && $snapshot->is_verified
            && ! empty($snapshot->tokens)
        ) {
            $this->finalizeSnapshotSave($record, $snapshot);

            Notification::make()
                ->title('Đã lưu')
                ->success()
                ->send();

            return true;
        }

        $validationResult = app(WhisperValidationService::class)->previewFromCache(
            $record,
            $content
        );

        if (($validationResult['status'] ?? '') === 'pending') {
            app(WhisperValidationService::class)->ensureTranscriptionQueued($record, $snapshot->id);
        }

        if (($validationResult['status'] ?? '') === 'pending') {
            $snapshot->update([
                'transcript_text' => $content,
                'is_verified'     => false,
            ]);

            $this->finalizeSnapshotSave($record, $snapshot);

            Notification::make()
                ->title('Đã lưu lời thoại — đang xử lý audio')
                ->body('Nội dung đã lưu. Hệ thống đang xử lý file audio — quay lại sau vài phút rồi mở lại và bấm Lưu lời thoại lần nữa.')
                ->warning()
                ->send();

            return true;
        }

        if (($validationResult['status'] ?? '') !== 'success') {
            $snapshot->update([
                'transcript_text' => $content,
                'is_verified'     => false,
            ]);

            $this->finalizeSnapshotSave($record, $snapshot);

            Notification::make()
                ->title('Đã lưu kịch bản')
                ->body('Nội dung đã lưu nhưng chưa khớp audio: ' . ($validationResult['message'] ?? 'Lỗi không xác định'))
                ->warning()
                ->send();

            return true;
        }

        $matchPercent = $validationResult['match_percent'] ?? 0;
        $textSimilarity = $validationResult['text_similarity_percent'] ?? $matchPercent;
        $syncPercent = $validationResult['sync_percent'] ?? $matchPercent;

        $canApply = $syncPercent >= 50 || ($textSimilarity >= 85 && $syncPercent >= 40);

        if (! $canApply) {
            $snapshot->update([
                'transcript_text' => $content,
                'is_verified'     => false,
            ]);

            $this->finalizeSnapshotSave($record, $snapshot);

            Notification::make()
                ->title('Đã lưu lời thoại — chưa khớp audio')
                ->body('Lời đã lưu. Thời gian lệch ' . round($syncPercent, 1) . '%, nội dung ' . round($textSimilarity, 1) . '% — kiểm tra lại file audio hoặc chỉnh lời rồi lưu lại.')
                ->warning()
                ->persistent()
                ->send();

            return true;
        }

        $snapshot->update([
            'transcript_text' => $content,
            'tokens'          => \App\Models\Audio::sanitizeAlignedTokens($validationResult['aligned_tokens'] ?? []),
            'is_verified'     => true,
        ]);


        app(AudioLineService::class)->deleteBySnapshot($snapshot->id);

        $this->finalizeSnapshotSave($record, $snapshot);

        Notification::make()
            ->title('Đã lưu')
            ->success()
            ->send();

        return true;
    }


    public function previewAiAlignment(Audio $record, ?string $preferredSnapshotId = null): array
    {
        $content = trim($this->getScriptContent($record, $preferredSnapshotId));

        if ($content === '') {
            return ['status' => 'empty'];
        }

        return app(WhisperValidationService::class)->previewFromCache(
            $record,
            $content
        );
    }

    private function finalizeSnapshotSave(Audio $record, AudioSnapshot $snapshot): void
    {
        app(WhisperValidationService::class)->invalidateRequestCache((string) $record->id);
        $snapshot->clearCache();
        session(['audio_working_snap_' . $record->id => $snapshot->id]);
    }

    private function notifyClozeStaleIfNeeded(Audio $record, AudioSnapshot $snapshot): void
    {
        $cloze = $snapshot->clozeExercises()->first();
        if (!$cloze) {
            return;
        }

        $clozeUrl = AudioResource::getUrl('cloze', ['record' => $record->id])
            . '?snapshot=' . $snapshot->id;

        Notification::make()
            ->title('⚠️ Bài chép chính tả cần kiểm tra lại')
            ->body('Phiên bản này đã có bài chép chính tả. Nếu bạn vừa thêm, xóa hoặc sửa từ trong kịch bản, các ô trống có thể trỏ sai — hãy mở thiết kế bài chép chính tả và lưu lại.')
            ->warning()
            ->persistent()
            ->actions([
                NotificationAction::make('open_cloze')
                    ->label('Mở thiết kế bài chép chính tả')
                    ->url($clozeUrl)
                    ->button(),
            ])
            ->send();
    }

    private function syncMasterScript(Audio $record, string $content): void
    {
        if ($record->currentScript) {
            $record->currentScript->update(['content' => $content]);

            return;
        }

        $script = AudioScript::create([
            'audio_id' => $record->id,
            'content' => $content,
            'status' => 'draft',
        ]);

        $record->update(['current_script_id' => $script->id]);
        $record->refresh();
    }
}
