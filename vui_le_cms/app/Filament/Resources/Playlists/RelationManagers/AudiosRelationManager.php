<?php

namespace App\Filament\Resources\Playlists\RelationManagers;

use App\Filament\Support\CmsEntityUrls;
use App\Models\Audio;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\HtmlString;
use Filament\Actions\AttachAction;
use Filament\Actions\Action;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class AudiosRelationManager extends RelationManager
{
    protected static string $relationship = 'audios';

    protected static ?string $title = 'Danh sách bài nghe trong Playlist';

    public function isReadOnly(): bool
    {
        if (filled($this->getPageClass()) && is_subclass_of($this->getPageClass(), ViewRecord::class)) {
            return true;
        }

        $playlist = $this->getOwnerRecord();

        return ! $playlist || $playlist->type !== 'system';
    }

    protected function canReorder(): bool
    {
        return ! $this->isReadOnly();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                TextInput::make('order_index')
                    ->numeric()
                    ->default(0)
                    ->label('Thứ tự hiển thị'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('playlist_audios.order_index')
            ->reorderable('order_index', fn (): bool => ! $this->isReadOnly())
            ->authorizeReorder(fn (): bool => ! $this->isReadOnly())
            ->reorderRecordsTriggerAction(fn (Action $action) => $action->hidden())
            ->paginatedWhileReordering(false)
            ->striped()
            ->afterReordering(function (array $order, AudiosRelationManager $livewire): void {
                $playlist = $livewire->getOwnerRecord();
                $service = app(\App\Services\Playlist\PlaylistService::class);
                $service->reorderAudios($playlist, array_values($order));
                $service->recalculateTotals($playlist);
            })
            ->columns([
                \App\Filament\Support\AudioTableColumns::thumbnail(48)
                    ->label('Ảnh')
                    ->url(null),
                TextColumn::make('title')
                    ->searchable()
                    ->wrap()
                    ->weight('medium')
                    ->label('Tiêu đề bài nghe')
                    ->formatStateUsing(function (?string $state, Audio $record): HtmlString {
                        $label = e($state ?? $record->title);
                        $url = CmsEntityUrls::audio($record);

                        if (blank($url)) {
                            return new HtmlString($label);
                        }

                        return new HtmlString(
                            '<a href="' . e($url) . '" wire:navigate class="cms-entity-link fi-link">' . $label . '</a>'
                        );
                    })
                    ->html(),
                TextColumn::make('pivot.order_index')
                    ->sortable(true, function ($query, string $direction) {
                        return $query->orderBy('playlist_audios.order_index', $direction);
                    })
                    ->label('Thứ tự'),
            ])
            ->filters([

            ])
            ->headerActions([
                Action::make('toggleReorder')
                    ->label(fn (): string => $this->isTableReordering() ? 'Lưu thứ tự' : 'Sắp xếp thứ tự')
                    ->icon(fn (): string => $this->isTableReordering() ? 'heroicon-o-check' : 'heroicon-o-bars-arrow-up')
                    ->color(fn (): string => $this->isTableReordering() ? 'success' : 'gray')
                    ->button()
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->action(function (): void {
                        $this->toggleTableReordering();
                    }),

                AttachAction::make()
                    ->multiple()
                    ->modalWidth('5xl')
                    ->modalHeading('Thêm bài nghe vào playlist')
                    ->form(fn (AttachAction $action, AudiosRelationManager $livewire) => [
                        \Filament\Schemas\Components\Grid::make(3)->schema([
                            \Filament\Forms\Components\Select::make('category_id')
                                ->label('Lọc theo danh mục')
                                ->options(\App\Models\AudioCategory::pluck('name', 'id'))
                                ->nullable()
                                ->searchable()
                                ->preload()
                                ->live(),

                            \Filament\Forms\Components\Select::make('difficulty_id')
                                ->label('Lọc theo độ khó')
                                ->options(\App\Models\AudioDifficulty::pluck('name', 'id'))
                                ->nullable()
                                ->searchable()
                                ->preload()
                                ->live(),

                            \Filament\Forms\Components\Select::make('audio_source_id')
                                ->label('Lọc theo nguồn')
                                ->options(\App\Models\AudioSource::pluck('name', 'id'))
                                ->nullable()
                                ->searchable()
                                ->preload()
                                ->live(),
                        ]),

                        \Filament\Forms\Components\Select::make('recordId')
                            ->label('Chọn các bài nghe')
                            ->multiple()
                            ->required()
                            ->searchable()
                            ->preload()
                            ->options(fn ($get) => self::attachableAudioOptions($livewire, $get))
                            ->getSearchResultsUsing(fn (string $search, $get) => self::attachableAudioOptions($livewire, $get, $search))
                            ->helperText('Chỉ hiển thị bài đã duyệt, đang bật và chưa có trong playlist.'),
                    ])
                    ->action(function (array $data, AttachAction $action, AudiosRelationManager $livewire): void {
                        $playlist = $livewire->getOwnerRecord();
                        $audioIds = Arr::wrap($data['recordId'] ?? []);

                        if ($audioIds === []) {
                            Notification::make()
                                ->title('Chọn ít nhất một bài nghe')
                                ->warning()
                                ->send();

                            return;
                        }

                        $attached = app(\App\Services\Playlist\PlaylistService::class)
                            ->attachAudios($playlist, $audioIds);

                        if ($attached === 0) {
                            Notification::make()
                                ->title('Không có bài mới')
                                ->body('Các bài đã chọn đều có trong playlist.')
                                ->warning()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title("Đã thêm {$attached} bài nghe")
                            ->success()
                            ->send();

                        $action->success();
                    })
                    ->label('Thêm bài nghe')
                    ->visible(fn (): bool => ! $this->isReadOnly() && ! $this->isTableReordering()),
            ])
            ->actions([
                DetachAction::make()
                    ->label('Xóa')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->after(function (RelationManager $livewire) {
                        $playlist = $livewire->getOwnerRecord();
                        $service = app(\App\Services\Playlist\PlaylistService::class);
                        $service->normalizeOrderIndexes($playlist);
                        $service->recalculateTotals($playlist);
                    }),
            ])
            ->bulkActions([
                DetachBulkAction::make()
                    ->label('Xóa khỏi playlist')
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->after(function (RelationManager $livewire) {
                        $playlist = $livewire->getOwnerRecord();
                        $service = app(\App\Services\Playlist\PlaylistService::class);
                        $service->normalizeOrderIndexes($playlist);
                        $service->recalculateTotals($playlist);
                    }),
            ]);
    }


    protected static function attachableAudioOptions(
        AudiosRelationManager $livewire,
        callable $get,
        ?string $search = null,
    ): array {
        $attachedIds = DB::table('playlist_audios')
            ->where('playlist_id', $livewire->getOwnerRecord()->id)
            ->pluck('audio_id')
            ->all();

        return Audio::query()
            ->whereNull('deleted_at')
            ->where('status', 'approved')
            ->where('is_enabled', true)
            ->whereNotIn('id', $attachedIds)
            ->when($get('category_id'), fn ($q, $catId) => $q->where('category_id', $catId))
            ->when($get('difficulty_id'), fn ($q, $diffId) => $q->where('difficulty_id', $diffId))
            ->when($get('audio_source_id'), fn ($q, $sourceId) => $q->where('audio_source_id', $sourceId))
            ->when(filled($search), fn ($q) => $q->where('title', 'like', '%' . $search . '%'))
            ->orderBy('title')
            ->limit(100)
            ->pluck('title', 'id')
            ->all();
    }

    protected function getRecordSelectSearchColumns(): array
    {
        return ['title', 'description'];
    }
}
