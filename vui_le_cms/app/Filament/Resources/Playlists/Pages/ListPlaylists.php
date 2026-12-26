<?php

namespace App\Filament\Resources\Playlists\Pages;

use App\Filament\Resources\Playlists\PlaylistResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPlaylists extends ListRecords
{
    protected static string $resource = PlaylistResource::class;

    public function getTabs(): array
    {
        return [
            'user' => Tab::make('Học viên (công khai)')
                ->icon('heroicon-o-user-group')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->where('type', '!=', 'system')
                    ->where('is_public', true)),

            'system' => Tab::make('Hệ thống')
                ->icon('heroicon-o-server-stack')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('type', 'system')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->visible(fn (): bool => ($this->activeTab ?? 'user') === 'system'),
        ];
    }
}
