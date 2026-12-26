<?php

namespace App\Filament\Resources\Playlists\Tables;

use App\Filament\Resources\Playlists\PlaylistResource;
use App\Filament\Support\CmsPermissions;
use App\Models\Playlist;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\ToggleColumn;

class PlaylistsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('cover_public_id')
                    ->label('Ảnh bìa')
                    ->circular(false)
                    ->square()
                    ->imageSize(56)
                    ->checkFileExistence(false)
                    ->extraImgAttributes(['class' => 'cms-audio-table-thumb'])
                    ->state(function ($record, \App\Services\Media\CloudinaryMediaService $service) {
                        if (empty($record->cover_public_id)) {
                            return null;
                        }
                        if (\Illuminate\Support\Str::startsWith($record->cover_public_id, ['http://', 'https://'])) {
                            return $record->cover_public_id;
                        }

                        return $service->generateOptimizedUrl($record->cover_public_id, 'image');
                    }),

                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->label('Tên Playlist')
                    ->url(fn (mixed $state, Playlist $record): ?string => PlaylistResource::getUrl('view', ['record' => $record]))
                    ->color('primary'),

                TextColumn::make('type')
                    ->label('Phân loại')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'system' ? 'Hệ thống' : 'Học viên')
                    ->color(fn (?string $state): string => $state === 'system' ? 'info' : 'gray')
                    ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'user') === 'system'),

                TextColumn::make('user.name')
                    ->label('Người tạo')
                    ->searchable()
                    ->placeholder('—')
                    ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'user') === 'user'),

                ToggleColumn::make('is_public')
                    ->label('Hoạt động')
                    ->disabled(fn (): bool => ! CmsPermissions::canUpdatePlaylists())
                    ->updateStateUsing(function ($record, $state) {
                        $record->update([
                            'is_public' => (bool) $state,
                            'visibility' => $state ? 'public' : 'private',
                        ]);

                        return $state;
                    }),

                TextColumn::make('total_audios')
                    ->label('Số bài')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('total_duration')
                    ->label('Thời lượng')
                    ->state(function ($record) {
                        if (empty($record->total_duration)) {
                            return '0s';
                        }
                        $min = floor($record->total_duration / 60);
                        $sec = $record->total_duration % 60;

                        return $min > 0 ? "{$min}m {$sec}s" : "{$sec}s";
                    })
                    ->sortable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->label('Ngày tạo')
                    ->sortable(),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (Playlist $record): bool => $record->type === 'system'),
            ])
            ->selectable(fn ($livewire): bool => ($livewire->activeTab ?? 'user') === 'system')
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(fn ($livewire): string => ($livewire->activeTab ?? 'user') === 'system'
                ? 'Chưa có playlist hệ thống'
                : 'Chưa có playlist công khai của học viên')
            ->emptyStateDescription(fn ($livewire): string => ($livewire->activeTab ?? 'user') === 'system'
                ? 'Tạo playlist hệ thống để hiển thị trên mục Khám phá.'
                : 'Chỉ hiển thị playlist học viên đang bật Hoạt động (công khai).');
    }
}
