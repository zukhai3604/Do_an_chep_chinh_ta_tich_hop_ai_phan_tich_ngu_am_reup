<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithCmsBackToList;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

abstract class CmsViewRecord extends ViewRecord
{
    use InteractsWithCmsBackToList;

    protected function getHeaderActions(): array
    {
        return [
            $this->resolveBackNavigationAction(),
            ...$this->getViewHeaderActions(),
        ];
    }


    protected function getViewHeaderActions(): array
    {
        return [];
    }

    protected function resolveBackNavigationAction(): Action
    {
        $customUrl = $this->customBackUrl();

        if ($customUrl !== null) {
            return $this->makeBackToListAction(
                $this->customBackLabel(),
                fn (): string => $customUrl,
            );
        }

        return $this->makeBackToListAction();
    }

    protected function customBackUrl(): ?string
    {
        return null;
    }

    protected function customBackLabel(): ?string
    {
        return null;
    }
}
