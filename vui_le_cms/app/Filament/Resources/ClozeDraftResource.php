<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Support\Cloze\ClozeLevel;
use App\Filament\Resources\ClozeDraftResource\Pages;
use App\Models\UserClozeProgress;
use App\Services\Cloze\ClozeAttemptReviewPresenter;
use BackedEnum;
use Filament\Forms\Components\Placeholder;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\ViewAction;
use UnitEnum;

class ClozeDraftResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static function cmsModule(): ?string
    {
        return 'cloze_exercises';
    }

    protected static ?string $model = UserClozeProgress::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-pencil-square';

    protected static string | UnitEnum | null $navigationGroup = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'Bài làm dở Cloze';

    protected static ?string $pluralModelLabel = 'Bài làm dở Cloze';


    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Chi tiết bài làm dở')
                    ->extraAttributes(['class' => 'cms-cloze-attempt-view'])
                    ->schema([
                        Placeholder::make('draft_review')
                            ->hiddenLabel()
                            ->html()
                            ->content(fn (?UserClozeProgress $record) => $record
                                ? app(ClozeAttemptReviewPresenter::class)->toHtmlForDraft($record)
                                : '')
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['user', 'exercise.audio']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Người học')->searchable(),
                TextColumn::make('exercise.audio.title')->label('Bài nghe')->searchable(),
                TextColumn::make('level')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ClozeLevel::label($state))
                    ->label('Chế độ'),
                TextColumn::make('updated_at')->dateTime('d/m/Y H:i')->label('Cập nhật'),
            ])
            ->actions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClozeDrafts::route('/'),
            'view' => Pages\ViewClozeDraft::route('/{record}'),
        ];
    }
}
