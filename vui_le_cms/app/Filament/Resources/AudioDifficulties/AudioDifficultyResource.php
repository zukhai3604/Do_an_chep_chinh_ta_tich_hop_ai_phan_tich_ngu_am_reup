<?php

namespace App\Filament\Resources\AudioDifficulties;

use App\Enums\NavigationGroup;
use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\AudioDifficulties\Pages\CreateAudioDifficulty;
use App\Filament\Resources\AudioDifficulties\Pages\EditAudioDifficulty;
use App\Filament\Resources\AudioDifficulties\Pages\ListAudioDifficulties;
use App\Filament\Support\CmsCatalogDeleteGuard;
use App\Models\AudioDifficulty;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AudioDifficultyResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static ?string $model = AudioDifficulty::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::CONTENT;

    protected static ?string $modelLabel = 'Độ khó';

    protected static ?string $pluralModelLabel = 'Độ khó';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static function cmsModule(): ?string
    {
        return 'audios';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('Độ khó bài nghe')
                ->schema([
                    TextInput::make('name')
                        ->label('Tên')
                        ->required()
                        ->validationMessages([
                            'required' => 'Tên độ khó không được để trống.',
                            'unique' => 'Tên độ khó này đã tồn tại.',
                        ])
                        ->maxLength(60)
                        ->unique(ignoreRecord: true),
                    TextInput::make('level')
                        ->label('Cấp (số)')
                        ->numeric()
                        ->required()
                        ->validationMessages(['required' => 'Cấp độ khó không được để trống.'])
                        ->minValue(1)
                        ->maxValue(99)
                        ->default(1)
                        ->helperText('Số nhỏ = dễ hơn. Dùng để sắp xếp trên app.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('level')
            ->columns([
                TextColumn::make('name')
                    ->label('Tên')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('level')
                    ->label('Cấp')
                    ->sortable(),
                TextColumn::make('audios_count')
                    ->label('Số bài')
                    ->numeric()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                CmsCatalogDeleteGuard::deleteAction('độ khó'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CmsCatalogDeleteGuard::deleteBulkAction('độ khó'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListAudioDifficulties::route('/'),
            'create' => CreateAudioDifficulty::route('/create'),
            'edit'   => EditAudioDifficulty::route('/{record}/edit'),
        ];
    }
}
