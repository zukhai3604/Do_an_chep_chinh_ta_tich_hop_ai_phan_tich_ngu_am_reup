<?php

namespace App\Filament\Resources\ClozeExerciseResource\Pages;

use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\ClozeExerciseResource;
use App\Services\Cloze\ClozeService;
use Illuminate\Database\Eloquent\Model;

class CreateClozeExercise extends CmsCreateRecord
{
    protected static string $resource = ClozeExerciseResource::class;

    public array $selectedByLevel = [
        'easy' => [],
        'hard' => [],
    ];
    public string $activeLevel = 'easy';

    protected function mutateFormDataBeforeCreate(array $data): array
    {

        $data['selectedByLevel'] = array_map(
            fn($arr) => array_values(array_unique(array_map('intval', is_array($arr) ? $arr : []))),
            $this->selectedByLevel
        );

        return $data;
    }

    private function sanitizeIndexes($ids): array
    {
        if (!is_array($ids)) return [];
        return array_values(array_unique(array_map('intval', $ids)));
    }


    protected function handleRecordCreation(array $data): Model
    {
        return app(ClozeService::class)->create(auth()->id(), $data);
    }

    public function generateBlanks(): void
    {
        $audioId = $this->data['audio_id'] ?? null;
        if (!$audioId) return;

        $snapId = $this->data['audio_snapshot_id'] ?? null;
        if ($snapId) {
            $snapshot = \App\Models\AudioSnapshot::find($snapId);
        } else {
            $audio = \App\Models\Audio::find($audioId);
            $snapshot = $audio?->resolvedSnapshot();
        }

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
