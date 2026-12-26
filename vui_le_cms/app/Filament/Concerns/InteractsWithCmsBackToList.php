<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\AudioTopics\AudioTopicResource;
use Closure;
use Filament\Actions\Action;

trait InteractsWithCmsBackToList
{

    protected static function exploreTab(): ?string
    {
        return null;
    }

    protected function backToListUrl(): string
    {
        $tab = static::exploreTab();

        if ($tab !== null) {
            return AudioTopicResource::getUrl('index', ['tab' => $tab]);
        }

        return static::getResource()::getUrl('index');
    }

    protected function makeBackToListAction(
        ?string $label = null,
        ?Closure $url = null,
    ): Action {
        return Action::make('back_to_list')
            ->label($label ?? 'Quay lại danh sách')
            ->color('gray')
            ->icon('heroicon-m-arrow-left')
            ->url(fn (): string => $url !== null
                ? ($url)()
                : $this->backToListUrl());
    }
}
