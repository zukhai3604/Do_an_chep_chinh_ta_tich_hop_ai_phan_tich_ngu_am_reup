<?php

namespace App\Filament\Resources\AudioSources;

use App\Enums\NavigationGroup;
use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\AudioSources\Pages\CreateAudioSource;
use App\Filament\Resources\AudioSources\Pages\EditAudioSource;
use App\Filament\Resources\AudioSources\Pages\ListAudioSources;
use App\Filament\Support\CmsCatalogDeleteGuard;
use App\Models\AudioSource;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class AudioSourceResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static ?string $model = AudioSource::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::CONTENT;

    protected static ?string $modelLabel = 'Nguồn phát hành';

    protected static ?string $pluralModelLabel = 'Nguồn phát hành';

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
            Section::make('Nguồn phát hành')
                ->description('VD: BBC Learning English, VOA, VuiLe Original…')
                ->schema([
                    TextInput::make('name')
                        ->label('Tên nguồn')
                        ->required()
                        ->validationMessages(['required' => 'Tên nguồn không được để trống.'])
                        ->maxLength(120)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function ($set, ?string $state, ?string $operation): void {
                            if ($operation === 'create' && filled($state)) {
                                $set('slug', Str::slug($state));
                            }
                        }),
                    TextInput::make('slug')
                        ->label('Slug')
                        ->required()
                        ->validationMessages([
                            'required' => 'Slug không được để trống.',
                            'unique' => 'Slug này đã tồn tại.',
                        ])
                        ->maxLength(120)
                        ->unique(ignoreRecord: true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Tên')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('audios_count')
                    ->label('Số bài')
                    ->numeric()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                CmsCatalogDeleteGuard::deleteAction('nguồn phát hành'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CmsCatalogDeleteGuard::deleteBulkAction('nguồn phát hành'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListAudioSources::route('/'),
            'create' => CreateAudioSource::route('/create'),
            'edit'   => EditAudioSource::route('/{record}/edit'),
        ];
    }
}
