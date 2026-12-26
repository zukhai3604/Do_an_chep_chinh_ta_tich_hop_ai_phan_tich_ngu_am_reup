<?php

namespace App\Filament\Resources\AudioResource\Pages;

use App\Filament\Pages\CmsResourcePage;
use App\Filament\Resources\AudioResource;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use App\Services\Audio\AudioLineSyncService;
use App\Services\Audio\AudioLineService;
use Filament\Notifications\Notification;

class SyncAudioLines extends CmsResourcePage
{
    use InteractsWithRecord;

    protected static string $resource = AudioResource::class;
    protected string $view = 'filament.resources.audio-resource.pages.sync-audio-lines';

    public bool $isProcessing = false;
    public array $lines = [];
    public array $validationIssues = [];
    public ?string $audioUrl = null;


    public ?\App\Models\AudioSnapshot $snapshot = null;
    public ?string $snapshotId = null;
    public ?int $snapshotVersion = null;
    public ?string $snapshotStatus = null;
    public ?string $snapshotTranscript = null;
    public bool $isReadOnly = false;
    public int $totalLines = 0;


    public array $pendingChanges = [];
    public bool $hasUnsavedChanges = false;


    public function mount($record): void
    {
        $this->record = $this->resolveRecord($record);

        $path = $this->record->audio_url;
        if (str_starts_with($path, 'http')) {
            $this->audioUrl = $path;
        } else {
            $cleanPath = str_replace('storage/', '', ltrim($path, '/'));
            $this->audioUrl = asset('storage/' . $cleanPath);
        }


        $snapshotId = request()->query('snapshot')
            ?? session('audio_working_snap_' . $this->record->id);

        if (!$snapshotId) {
            abort(403, 'Cần chọn phiên bản cụ thể. Vui lòng chọn phiên bản từ bảng quản lý bên dưới.');
        }


        $this->snapshot = \App\Models\AudioSnapshot::where('audio_id', $this->record->id)
            ->where('id', $snapshotId)
            ->firstOrFail();


        $this->snapshotId = $this->snapshot->id;
        $this->snapshotVersion = $this->snapshot->version;
        $this->snapshotStatus = $this->snapshot->status;
        $this->snapshotTranscript = $this->snapshot->transcript_text;


        $this->isReadOnly = ($this->snapshotStatus !== 'draft');


        if (!$this->snapshot->is_verified) {
            abort(403, 'Phiên bản này chưa lưu lời thoại khớp audio. Vui lòng sửa và lưu lời thoại trước.');
        }

        $this->loadLines();
    }


    public function formatMs(?int $ms): string
    {
        if ($ms === null || $ms < 0) return '00:00.0';
        $totalSec = floor($ms / 1000);
        $m = floor($totalSec / 60);
        $s = $totalSec % 60;
        $t = floor(($ms % 1000) / 100);
        return sprintf('%02d:%02d.%d', $m, $s, $t);
    }

    public function loadLines(): void
    {
        if (!$this->snapshotId) {
            $this->lines = [];
            $this->totalLines = 0;
            $this->validationIssues = [];
            return;
        }

        $repo = app(AudioLineService::class);
        $allLines = $repo->getForSnapshot($this->snapshotId);

        $this->totalLines = count($allLines);

        $this->lines = array_map(fn($l) => [
            'id' => $l->id,
            'start_ms' => $l->startMs,
            'end_ms' => $l->endMs,
            'content' => $l->content,
            'index' => $l->index,
            'start_time_formatted' => $this->formatMs($l->startMs),
            'end_time_formatted' => $this->formatMs($l->endMs),
        ], $allLines);

        $this->validationIssues = app(AudioLineSyncService::class)
            ->getValidationIssues($this->snapshotId);
    }


    public function updateLine(string $lineId, array $data): array
    {
        if ($this->isReadOnly) {
            Notification::make()->title('Không thể chỉnh sửa')
                ->body('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!')
                ->danger()->send();
            return $this->lines;
        }


        $this->pendingChanges[$lineId] = [
            'text'          => $data['content'] ?? '',
            'start_time_ms' => $data['start_ms'] ?? 0,
            'end_time_ms'   => $data['end_ms']   ?? 0,
        ];
        $this->hasUnsavedChanges = true;


        foreach ($this->lines as &$line) {
            if ($line['id'] === $lineId) {
                $line['content'] = $data['content'] ?? $line['content'];
                $line['start_ms'] = $data['start_ms'] ?? $line['start_ms'];
                $line['end_ms']   = $data['end_ms']   ?? $line['end_ms'];
                if (isset($data['start_ms'])) {
                    $line['start_time_formatted'] = $this->formatMs($data['start_ms']);
                }
                if (isset($data['end_ms'])) {
                    $line['end_time_formatted'] = $this->formatMs($data['end_ms']);
                }
                break;
            }
        }
        unset($line);

        return $this->lines;
    }


    public function savePendingChanges(): void
    {
        if ($this->isReadOnly) {
            Notification::make()->title('Không thể lưu')->danger()->send();
            return;
        }

        if (empty($this->pendingChanges)) {
            Notification::make()->title('Không có thay đổi nào cần lưu.')->info()->send();
            return;
        }

        $repo = app(AudioLineService::class);
        foreach ($this->pendingChanges as $lineId => $change) {
            $repo->updateLine($lineId, $change);
        }

        $count = count($this->pendingChanges);
        $this->pendingChanges = [];
        $this->hasUnsavedChanges = false;

        $this->loadLines();
        $this->validationIssues = app(AudioLineSyncService::class)
            ->getValidationIssues($this->snapshotId);

        Notification::make()
            ->title("✅ Đã lưu {$count} dòng thành công!")
            ->success()
            ->send();
    }

    public function addLineAtCurrentTime(int $timeMs): array
    {
        if (!$this->snapshotId || $this->isReadOnly) {
            Notification::make()->title('Không thể thực thi')
                ->body('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!')
                ->danger()->send();
            return $this->lines;
        }

        $repo = app(AudioLineService::class);
        $allLines = $repo->getForSnapshot($this->snapshotId);

        $insertIndex = 0;
        foreach ($allLines as $line) {
            if ($line->startMs > $timeMs)
                break;
            $insertIndex++;
        }

        $repo->createLineForSnapshot($this->snapshotId, [
            'text' => '',
            'start_time_ms' => $timeMs,
            'end_time_ms' => $timeMs + 2000,
            'order_index' => $insertIndex,
        ]);

        $this->loadLines();
        return $this->lines;
    }

    public function deleteLine(string $lineId): array
    {
        if ($this->isReadOnly) {
            Notification::make()->title('Không thể xóa')
                ->body('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!')
                ->danger()->send();
            return $this->lines;
        }
        app(AudioLineService::class)->deleteLine($lineId);
        $this->loadLines();
        return $this->lines;
    }

    public function deleteMultipleLines(array $ids): array
    {
        if ($this->isReadOnly) {
            Notification::make()->title('Không thể xóa')
                ->body('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!')
                ->danger()->send();
            return $this->lines;
        }
        $repo = app(AudioLineService::class);
        foreach ($ids as $id) {
            $repo->deleteLine($id);
        }
        $this->loadLines();
        return $this->lines;
    }

    public function runWhisper(): void
    {
        if (!$this->snapshotId || $this->isReadOnly) {
            Notification::make()
                ->title('Không thể thực thi')
                ->body('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!')
                ->danger()
                ->send();
            return;
        }

        $this->isProcessing = true;

        try {
            $lineService = app(AudioLineService::class);
            $snapshot = $this->snapshot;

            if (! $snapshot || empty($snapshot->tokens)) {
                Notification::make()
                    ->title('Chưa có tokens đối soát')
                    ->body('Vui lòng ' . \App\Filament\Support\CmsContentLabels::SUA_LOI_THOAI . ' và ' . \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI . ' trước, rồi quay lại bấm **' . \App\Filament\Support\CmsContentLabels::TAO_CAC_DOAN_LOI . '**.')
                    ->danger()
                    ->send();

                return;
            }

            $count = $lineService->syncLinesFromAlignedTokens($this->snapshotId);

            if ($count > 0) {
                $this->loadLines();
                $mismatchCount = $this->countMismatchTokensInSnapshot($snapshot);

                $body = 'Các đoạn lời theo xuống dòng trong kịch bản. Mốc thời gian từng từ lấy từ bước lưu kịch bản.';
                if ($mismatchCount > 0) {
                    $body .= " ⚠️ Còn {$mismatchCount} từ đỏ — nghe có thể lệch; hãy sửa lời thoại → Lưu lại → đồng bộ lại.";
                } else {
                    $body .= ' Chỉnh tay mốc Bắt đầu/Kết thúc nếu cần rồi bấm Lưu.';
                }

                Notification::make()
                    ->title("✅ Đã đồng bộ {$count} dòng lời thành công!")
                    ->body($body)
                    ->success()
                    ->send();

                return;
            }

            Notification::make()
                ->title('Không đồng bộ được dòng')
                ->body('Phiên bản có dữ liệu từ nhưng không tạo được dòng lời. Hãy lưu kịch bản và đối soát lại rồi thử lần nữa.')
                ->warning()
                ->send();

        } catch (\Throwable $e) {
            Notification::make()
                ->title('Không tạo được đoạn lời')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();
        } finally {
            $this->isProcessing = false;
        }
    }

    public function isWhisperProcessing(): bool
    {
        if (!$this->snapshotId) return false;

        return \App\Models\WhisperJob::where('audio_snapshot_id', $this->snapshotId)
            ->where('status', 'processing')
            ->exists();
    }

    public function checkWhisperStatus(): void
    {
        $this->loadLines();

        $latestJob = \App\Models\WhisperJob::where('audio_snapshot_id', $this->snapshotId)
            ->latest()
            ->first();

        if ($latestJob && $latestJob->status === 'completed' && $latestJob->completed_at && \Illuminate\Support\Carbon::parse($latestJob->completed_at)->gt(now()->subSeconds(10))) {
            Notification::make()
                ->title('Xử lý audio xong')
                ->body('Mở ' . \App\Filament\Support\CmsContentLabels::SUA_LOI_THOAI . ' → ' . \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI . ', rồi ' . \App\Filament\Support\CmsContentLabels::TACH_DONG_LOI . ' → ' . \App\Filament\Support\CmsContentLabels::TAO_CAC_DOAN_LOI . '.')
                ->success()
                ->send();

            $this->js('window.location.reload();');
        }
    }

    public function getAudioUrl(): string
    {
        return $this->audioUrl;
    }

    public function getTitle(): string
    {
        return 'Đồng bộ lời với âm thanh — ' . $this->record->title;
    }

    protected function getResourceHeaderActions(): array
    {
        return [
            \App\Filament\Support\CmsActionConfirmations::save(
                \Filament\Actions\Action::make('save_changes')
                    ->label('Lưu thay đổi')
                    ->color('danger')
                    ->icon('heroicon-m-check-circle'),
                'các dòng lời',
            )
                ->action(fn () => $this->savePendingChanges())
                ->hidden(fn () => $this->isReadOnly),
        ];
    }

    protected function customBackUrl(): ?string
    {
        return AudioResource::getUrl('edit', ['record' => $this->record]);
    }

    protected function customBackLabel(): ?string
    {
        return 'Quay lại bài nghe';
    }

    private function countMismatchTokensInSnapshot(?\App\Models\AudioSnapshot $snapshot): int
    {
        if (! $snapshot) {
            return 0;
        }

        $raw = $snapshot->getCachedTokens();
        if (isset($raw['is_mismatch'], $raw['o'])) {
            $count = 0;
            foreach ($raw['o'] as $i => $o) {
                $t = $raw['t'][$i] ?? '';
                if ($o === ' ' || $o === "\n" || $t === 'space' || $t === 'punctuation') {
                    continue;
                }
                if (! empty($raw['is_mismatch'][$i])) {
                    $count++;
                }
            }

            return $count;
        }

        return 0;
    }
}
