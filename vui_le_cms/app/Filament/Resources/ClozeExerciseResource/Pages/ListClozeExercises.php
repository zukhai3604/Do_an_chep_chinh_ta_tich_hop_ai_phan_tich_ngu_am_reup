<?php

namespace App\Filament\Resources\ClozeExerciseResource\Pages;

use App\Filament\Resources\ClozeExerciseResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListClozeExercises extends ListRecords
{
    protected static string $resource = ClozeExerciseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Tạo bài chép chính tả mới'),
        ];
    }
}
