<?php

namespace App\Filament\Resources\AudioResource\Pages;

use App\Filament\Resources\AudioResource;
use App\Models\AudioSnapshot;
use App\Models\AudioLine;
use Filament\Resources\Pages\Page;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;

class SnapshotDebugger extends Page
{
    use InteractsWithRecord;

    protected static string $resource = AudioResource::class;
    protected string $view = 'filament.resources.audio-resource.pages.snapshot-debugger';

    public ?string $selectedSnapshotId = null;
    public array $snapshotInfo = [];
    public array $audioLines = [];
    public array $tokens = [];
    public ?string $audioUrl = null;
    public bool $showAllLines = false;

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


        $snapshot = $this->record->resolvedSnapshot();

        if ($snapshot) {
            $this->selectedSnapshotId = $snapshot->id;
            $this->loadSnapshot();
        }
    }

    public function getTitle(): string
    {
        return '🔍 Gỡ lỗi phiên bản — ' . $this->record->title;
    }

    public function updatedSelectedSnapshotId(): void
    {
        $this->loadSnapshot();
    }

    public function loadSnapshot(): void
    {
        if (!$this->selectedSnapshotId) {
            $this->snapshotInfo = [];
            $this->audioLines = [];
            $this->tokens = [];
            return;
        }

        $snapshot = AudioSnapshot::with(['lines'])->find($this->selectedSnapshotId);
        if (!$snapshot) {
            $this->snapshotInfo = [];
            $this->audioLines = [];
            $this->tokens = [];
            return;
        }

        $this->snapshotInfo = $snapshot->getCachedMeta();
        $this->tokens = $snapshot->getCachedTokens();

        $linesCollection = $snapshot->getCachedLines();

        if (!$this->showAllLines && $linesCollection->count() > 200) {
            $linesCollection = $linesCollection->take(200);
            $this->snapshotInfo['has_more_lines'] = true;
        } else {
            $this->snapshotInfo['has_more_lines'] = false;
        }

        $this->audioLines = $linesCollection->map(fn($line) => [
            'id' => $line->id,
            'order_index' => $line->order_index,
            'start_time_ms' => $line->start_time_ms,
            'end_time_ms' => $line->end_time_ms,
            'text' => $line->text,
            'start_index' => $line->start_index,
            'end_index' => $line->end_index,
        ])->toArray();
    }

    public function loadAllLines(): void
    {
        $this->showAllLines = true;
        $this->loadSnapshot();
    }

    public function getSnapshotOptions(): array
    {
        return $this->record->snapshots()
            ->orderByDesc('version')
            ->get()
            ->mapWithKeys(fn($s) => [
                $s->id => "v{$s->version} — " . $s->created_at?->format('d/m H:i')
                    . ($this->record->current_snapshot_id === $s->id ? ' ⭐ CURRENT' : '')
            ])
            ->toArray();
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('back')
                ->label('← Quay lại chỉnh sửa')
                ->color('gray')
                ->url(AudioResource::getUrl('edit', ['record' => $this->record])),
        ];
    }
}
