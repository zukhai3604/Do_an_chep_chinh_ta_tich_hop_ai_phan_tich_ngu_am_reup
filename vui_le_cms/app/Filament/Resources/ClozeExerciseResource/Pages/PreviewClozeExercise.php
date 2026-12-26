<?php

namespace App\Filament\Resources\ClozeExerciseResource\Pages;

use App\Filament\Pages\CmsResourcePage;
use App\Filament\Resources\ClozeExerciseResource;
use App\Models\ClozeExercise;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;

class PreviewClozeExercise extends CmsResourcePage
{
    use InteractsWithRecord;

    protected static string $resource = ClozeExerciseResource::class;

    protected string $view = 'filament.resources.cloze-exercise-resource.pages.preview-cloze';

    public function mount($record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Xem trước: ' . ($this->record->audio?->title ?? 'Bài chép chính tả');
    }


    public function submitAnswers(array $answers, \App\Services\Cloze\ClozeService $service): void
    {
        $adminId = auth()->id() ?? 'admin_preview';

        try {
            $snapshot = $this->record->audioSnapshot;

            if (! $snapshot) {
                throw new \Exception('Chưa có phiên bản phát hành cho bài chép chính tả này.');
            }

            $result = $service->complete($adminId, $this->record->id, $answers);

            $this->dispatch('exercise-completed', [
                'accuracy' => $result['accuracy'],
                'wrong_indexes' => $result['wrong_indexes'],
            ]);

            \Filament\Notifications\Notification::make()
                ->title('Đã chấm điểm thành công')
                ->success()
                ->send();
        } catch (\Exception $e) {
            \Filament\Notifications\Notification::make()
                ->title('Lỗi chấm điểm')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }
}
