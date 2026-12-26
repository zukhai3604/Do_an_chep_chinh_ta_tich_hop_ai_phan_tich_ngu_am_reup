<?php

namespace App\Filament\Resources\AudioResource\Pages;

use App\Filament\Pages\CmsResourcePage;
use App\Filament\Resources\AudioResource;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Notifications\Notification;
use App\Models\AudioSnapshot;
use App\Models\ClozeExercise;
use App\Services\Cloze\ClozeService;

class DesignClozeExercise extends CmsResourcePage
{
    use InteractsWithRecord;

    protected static string $resource = AudioResource::class;
    protected string $view = 'filament.resources.audio-resource.pages.design-cloze-exercise';

    public ?AudioSnapshot $snapshot = null;
    public ?string $snapshotId = null;


    public array $selectedByLevel = [
        'easy' => [],
        'hard' => [],
    ];
    public string $activeLevel = 'easy';
    public bool $isSnapshotOutdated = false;
    public ?int $snapshotVersion = null;
    public ?string $snapshotStatus = null;

    public array $tokens = [];
    public ?ClozeExercise $existingExercise = null;

    public function mount($record): void
    {
        $this->record = $this->resolveRecord($record);


        $snapshotId = request()->query('snapshot')
            ?? session('audio_working_snap_' . $this->record->id);

        if (!$snapshotId) {
            abort(403, 'Cần chọn phiên bản làm việc. Vui lòng chọn phiên bản trong bảng quản lý phiên bản.');
        }

        $this->snapshot = AudioSnapshot::where('audio_id', $this->record->id)
            ->where('id', $snapshotId)
            ->firstOrFail();


        if (!$this->snapshot->is_verified) {
            abort(403, 'Phiên bản chưa lưu lời thoại khớp audio! Vui lòng sửa và lưu lời thoại trước.');
        }

        $this->snapshotId = $this->snapshot->id;
        $this->snapshotVersion = $this->snapshot->version;
        $this->snapshotStatus = $this->snapshot->status;
        $this->isSnapshotOutdated = ($this->snapshot->status !== 'draft');


        $this->tokens = $this->snapshot->getNormalizedTokens();


        $this->existingExercise = $this->snapshot->clozeExercises()->first();

        if ($this->existingExercise) {
            $this->selectedByLevel = [
                'easy' => array_values(array_unique(array_map('intval', $this->existingExercise->blank_map['easy'] ?? $this->existingExercise->blank_map['hint'] ?? []))),
                'hard' => array_values(array_unique(array_map('intval', $this->existingExercise->blank_map['hard'] ?? []))),
            ];
        } else {
            $this->selectedByLevel = [
                'easy' => [],
                'hard' => [],
            ];
        }
    }

    public function generateBlanks(): void
    {
        if ($this->isSnapshotOutdated) return;

        if (empty($this->tokens)) {
            Notification::make()->title('⚠️ Thất bại')->body('Phiên bản này chưa có dữ liệu từ. Hãy sửa và lưu lời thoại trước.')->danger()->send();
            return;
        }

        $generator = new \App\Services\Cloze\ClozeBlankGenerator();


        $percentages = ['easy' => 30, 'hard' => 90];
        $map = ['easy' => [], 'hard' => []];

        foreach ($percentages as $lvl => $pct) {
            $rawWordIds = $generator->generate($this->tokens, $pct);
            $map[$lvl] = $generator->deriveIndexes($rawWordIds, $this->tokens);
        }

        $this->selectedByLevel = $map;


        $this->dispatch('cloze-generated', $map);

        Notification::make()
            ->title('Tự động đục lỗ thành công!')
            ->body('Hệ thống đã tự động tính toán chọn từ cho cả 2 cấp độ.')
            ->success()
            ->send();
    }

    public function save(): void
    {
        if ($this->isSnapshotOutdated) {
            Notification::make()->title('⚠️ Đã khóa')->body('Không thể chỉnh sửa bài chép chính tả của phiên bản đang phát hành.')->danger()->send();
            return;
        }

        $payload = [
            'selectedByLevel' => array_map(
                fn($arr) => array_values(array_unique(array_map('intval', is_array($arr) ? $arr : []))),
                $this->selectedByLevel
            )
        ];

        $service = app(ClozeService::class);

        if ($this->existingExercise) {
            $service->update($this->existingExercise, auth()->id(), $payload);
            $this->existingExercise = $this->existingExercise->fresh(['audioSnapshot']);
        } else {
            $this->existingExercise = $service->create(auth()->id(), [
                'audio_id' => $this->record->id,
                'audio_snapshot_id' => $this->snapshot->id,
                'selectedByLevel' => $payload['selectedByLevel']
            ]);
        }

        Notification::make()
            ->title('🎉 Đã lưu cấu hình!')
            ->body('Đã lưu cấu hình bài tập điền từ thành công!')
            ->success()
            ->send();
    }

    public function getTitle(): string
    {
        return '🧩 Thiết kế bài chép chính tả — ' . $this->record->title;
    }

    protected function customBackUrl(): ?string
    {
        return AudioResource::getUrl('edit', ['record' => $this->record]);
    }

    protected function customBackLabel(): ?string
    {
        return 'Quay lại bài nghe';
    }
}
