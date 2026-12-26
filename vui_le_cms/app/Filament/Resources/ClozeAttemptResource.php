<?php

namespace App\Filament\Resources;

use App\Support\Cloze\ClozeLevel;
use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\ClozeAttemptResource\Pages;
use App\Models\ClozeAttempt;
use App\Services\Cloze\ClozeAttemptReviewPresenter;
use BackedEnum;
use Filament\Forms\Components\Placeholder;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;
use Filament\Actions\ViewAction;

class ClozeAttemptResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static function cmsModule(): ?string
    {
        return 'cloze_exercises';
    }

    protected static ?string $model = ClozeAttempt::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string | UnitEnum | null $navigationGroup = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'Lượt làm bài Cloze';

    protected static ?string $pluralModelLabel = 'Lượt làm bài Cloze';


    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Chi tiết lượt làm bài')
                    ->extraAttributes(['class' => 'cms-cloze-attempt-view'])
                    ->schema([
                        Placeholder::make('attempt_review')
                            ->hiddenLabel()
                            ->html()
                            ->content(fn (?ClozeAttempt $record) => $record
                                ? app(ClozeAttemptReviewPresenter::class)->toHtml($record)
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
                TextColumn::make('accuracy_score')
                    ->suffix('%')
                    ->sortable()
                    ->label('Độ chính xác'),
                TextColumn::make('correct_words')
                    ->state(fn (ClozeAttempt $record): string => $record->correct_words . '/' . $record->total_words)
                    ->label('Đúng/Tổng'),
                TextColumn::make('completed_at')->dateTime('d/m/Y H:i')->label('Ngày làm'),
            ])
            ->actions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClozeAttempts::route('/'),
            'view' => Pages\ViewClozeAttempt::route('/{record}'),
        ];
    }
}
