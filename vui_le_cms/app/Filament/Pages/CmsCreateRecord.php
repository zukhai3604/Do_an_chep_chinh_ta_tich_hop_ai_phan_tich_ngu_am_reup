<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithCmsBackToList;
use Filament\Resources\Pages\CreateRecord;

abstract class CmsCreateRecord extends CreateRecord
{
    use InteractsWithCmsBackToList;

    protected static bool $canCreateAnother = false;

    protected function getHeaderActions(): array
    {
        return [
            $this->makeBackToListAction(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        $resource = static::getResource();

        if ($resource::hasPage('edit') && $resource::canEdit($this->getRecord())) {
            return $this->getResourceUrl('edit', $this->getRedirectUrlParameters());
        }

        return parent::getRedirectUrl();
    }
}
