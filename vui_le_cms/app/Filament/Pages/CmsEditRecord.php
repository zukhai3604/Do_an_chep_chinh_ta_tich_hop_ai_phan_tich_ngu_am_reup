<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithCmsBackToList;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

abstract class CmsEditRecord extends EditRecord
{
    use InteractsWithCmsBackToList;

    protected function getHeaderActions(): array
    {
        return [
            $this->makeBackToListAction(),
            ...$this->getEditHeaderActions(),
        ];
    }


    protected function getEditHeaderActions(): array
    {
        return [];
    }
}
