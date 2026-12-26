<?php

namespace App\Filament\Resources\AudioResource\Pages;

use App\Filament\Resources\AudioResource;
use App\Models\Audio;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListAudios extends ListRecords
{
    protected static string $resource = AudioResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tất cả'),

            'community_pending' => Tab::make('Học viên chờ duyệt')
                ->icon('heroicon-o-inbox-arrow-down')
                ->modifyQueryUsing(fn (Builder $query) => $query->communityPendingUploads())
                ->badge(fn () => Audio::query()->communityPendingUploads()->count())
                ->badgeColor('warning'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
