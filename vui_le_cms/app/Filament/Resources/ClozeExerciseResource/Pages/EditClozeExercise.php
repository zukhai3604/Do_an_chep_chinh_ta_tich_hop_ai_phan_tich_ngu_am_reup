<?php

namespace App\Filament\Resources\ClozeExerciseResource\Pages;

use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\ClozeExerciseResource;
use App\Services\Cloze\ClozeService;
use Illuminate\Database\Eloquent\Model;

class EditClozeExercise extends CmsEditRecord
{
    protected static string $resource = ClozeExerciseResource::class;


    public array $selectedByLevel = [
        'easy' => [],
        'hard' => [],
    ];
    public string $activeLevel = 'easy';
    public bool $isSnapshotOutdated = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $record = $this->getRecord();
        $this->activeLevel = 'easy';


        $snap = $record->audioSnapshot;
        if ($snap && $snap->status !== 'draft') {
            $this->isSnapshotOutdated = true;
        }


        $this->selectedByLevel = [
            'easy' => $this->sanitizeIndexes($record->blank_map['easy'] ?? $record->blank_map['hint'] ?? []),
            'hard' => $this->sanitizeIndexes($record->blank_map['hard'] ?? []),
        ];
    }

    protected function afterFill(): void
    {
        $record = $this->getRecord();


        $this->selectedByLevel = [
            'easy' => $this->sanitizeIndexes($record->blank_map['easy'] ?? $record->blank_map['hint'] ?? []),
            'hard' => $this->sanitizeIndexes($record->blank_map['hard'] ?? []),
        ];
    }

    private function sanitizeIndexes($ids): array
    {
        if (!is_array($ids)) return [];
        return array_values(array_unique(array_map('intval', $ids)));
    }

    protected function getEditHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('back_to_audio')
                ->label('Quay lại bài nghe')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn (): string => \App\Filament\Support\CmsEntityUrls::audio($this->getRecord()->audio_id) ?? '#'),
            \Filament\Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {

        $data['selectedByLevel'] = array_map(
            fn($arr) => array_values(array_unique(array_map('intval', is_array($arr) ? $arr : []))),
            $this->selectedByLevel
        );

        return $data;
    }


    protected function handleRecordUpdate(Model $record, array $data): Model
    {

        $snap = $record->audioSnapshot;
        if ($snap && $snap->status !== 'draft') {
            throw new \Exception('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!');
        }

        return app(ClozeService::class)->update($record, auth()->id(), $data);
    }


    public function generateBlanks(): void
    {
        $record = $this->getRecord();
        $snapshot = $record->audioSnapshot;
        if (!$snapshot) return;

        $tokens = $snapshot->getNormalizedTokens();
        $generator = new \App\Services\Cloze\ClozeBlankGenerator();

        $percentage = $this->activeLevel === 'hard' ? 90 : 30;
        $rawBlanks = $generator->generate($tokens, $percentage);

        $mapFn = function ($id) {
            if (is_numeric($id)) return (int) $id;
            if (is_string($id) && str_starts_with($id, 'w_')) {
                return (int) str_replace('w_', '', $id);
            }
            return (int) $id;
        };

        $this->selectedByLevel[$this->activeLevel] = array_values(array_unique(array_map($mapFn, $rawBlanks)));

        $this->dispatch('cloze-generated', $this->selectedByLevel);
    }
}
