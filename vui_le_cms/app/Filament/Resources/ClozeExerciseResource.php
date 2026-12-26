<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ClozeExerciseResource\Pages;
use App\Filament\Resources\ClozeExerciseResource\RelationManagers;
use App\Models\ClozeExercise;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use BackedEnum;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use App\Enums\NavigationGroup;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Schemas\Components\Actions;
use Illuminate\Validation\Rule;
use App\Filament\Concerns\AuthorizesCmsPermission;

class ClozeExerciseResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static function cmsModule(): ?string
    {
        return 'cloze_exercises';
    }

    protected static ?string $model = ClozeExercise::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::CONTENT;
    protected static ?string $modelLabel = 'Bài chép chính tả';
    protected static ?string $pluralModelLabel = 'Bài chép chính tả';
    protected static ?string $navigationLabel = 'Bài chép chính tả';


    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getWordSelectorComponent(): \Filament\Schemas\Components\Component
    {
        return \Filament\Forms\Components\ViewField::make('selected_word_ids')
            ->label(false)
            ->view('filament.forms.components.word-selector')
            ->formatStateUsing(function ($record) {
                if (!$record) return [];


                if (is_array($record->blank_map)) {
                    return $record->blank_map;
                }


                return $record->blanks->pluck('word_id')->toArray();
            })
            ->viewData(function ($get, $getContainer, $livewire) {
                $audioId = $get('audio_id');
                $snapshotId = $get('audio_snapshot_id');


                if (!$snapshotId && isset($livewire->workingSnapshotId)) {
                    $snapshotId = $livewire->workingSnapshotId;
                }
                if (!$audioId && isset($livewire->record) && is_object($livewire->record)) {
                    $audioId = $livewire->record->id;
                }

                $snapshot = null;
                if ($snapshotId) {
                    $snapshot = \App\Models\AudioSnapshot::find($snapshotId);
                } elseif ($audioId) {
                    $audio = \App\Models\Audio::find($audioId);
                    $snapshot = $audio?->resolvedSnapshot();
                }
                $record = null;
                $snapshotMismatch = false;
                if ($livewire instanceof \Filament\Resources\Pages\EditRecord) {
                    $record = $livewire->getRecord();
                    $boundSnapshot = $record->audioSnapshot;
                    if (!$snapshot) $snapshot = $boundSnapshot;
                    if ($snapshot && $boundSnapshot && $snapshot->id !== $boundSnapshot->id) $snapshotMismatch = true;
                }
                $isAudioEnabled = $snapshot?->audio?->is_enabled ?? true;
                return [
                    'audioId' => $audioId,
                    'tokens' => $snapshot?->getNormalizedTokens() ?? [],
                    'audioTitle' => $snapshot?->audio->title ?? 'Chưa có bản chụp',
                    'isSnapshot' => !empty($snapshot),
                    'isAudioEnabled' => $isAudioEnabled && !$snapshotMismatch,
                    'snapshotVersion' => $snapshot?->version,
                    'snapshotStatus' => $snapshot?->status ?? '—',
                    'snapshotMismatch' => $snapshotMismatch,
                ];
            })
            ->live()
            ->columnSpanFull();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Grid::make(12)->schema([
                    Section::make()
                        ->schema([
                            Grid::make(2)->schema([
                                \Filament\Forms\Components\Hidden::make('audio_id')
                                    ->default(request()->query('audio_id'))
                                    ->required()
                                    ->live(),

                                \Filament\Forms\Components\Hidden::make('audio_snapshot_id')
                                    ->default(request()->query('snapshot_id'))
                                    ->live(),
                            ])->columnSpanFull(),

                            \Filament\Forms\Components\ViewField::make('snapshot_version_badge')
                                ->hiddenLabel()
                                ->view('filament.components.partials.snapshot-version-badge-wrapper')
                                ->viewData(function ($record, callable $get) {
                                    $snapId = $get('audio_snapshot_id') ?: $record?->audio_snapshot_id;
                                    $snapshot = $snapId
                                        ? \App\Models\AudioSnapshot::find($snapId)
                                        : \App\Models\Audio::find($get('audio_id') ?? $record?->audio_id)?->resolvedSnapshot();

                                    return [
                                        'snapshotVersion' => $snapshot?->version,
                                        'snapshotStatus' => $snapshot?->status,
                                        'audioTitle' => $snapshot?->audio?->title ?? $record?->audio?->title,
                                    ];
                                })
                                ->columnSpanFull(),

                            Section::make('Thiết kế bài tập')
                                ->schema([
                                    static::getWordSelectorComponent()
                                ])->columnSpanFull(),
                        ])
                        ->columnSpanFull(),
                ])
            ])->columns(1);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select(['id', 'audio_id', 'audio_snapshot_id', 'blank_map', 'created_at'])
            ->with(['audio:id,title', 'audioSnapshot:id,audio_id,version,tokens']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->deferLoading()
            ->columns([
                TextColumn::make('audio.title')
                    ->label('Bài nghe')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('blanks_count')
                    ->label('Số ô trống')
                    ->getStateUsing(fn ($record) => count($record->blank_map['easy'] ?? $record->blank_map['hint'] ?? [])),
                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([

            ])
            ->actions([
                Action::make('preview')
                    ->label('Xem trước')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn(ClozeExercise $record): string => static::getUrl('preview', ['record' => $record])),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [

        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClozeExercises::route('/'),
            'create' => Pages\CreateClozeExercise::route('/create'),
            'edit' => Pages\EditClozeExercise::route('/{record}/edit'),
            'select-audio' => Pages\SelectAudio::route('/select-audio'),
            'preview' => Pages\PreviewClozeExercise::route('/{record}/preview'),
        ];
    }
}
