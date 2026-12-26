<?php

namespace App\Filament\Resources\AudioCategories;

use App\Enums\NavigationGroup;
use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\AudioCategories\Pages\CreateAudioCategory;
use App\Filament\Resources\AudioCategories\Pages\EditAudioCategory;
use App\Filament\Resources\AudioCategories\Pages\ListAudioCategories;
use App\Filament\Support\CmsCatalogDeleteGuard;
use App\Models\AudioCategory;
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

class AudioCategoryResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static ?string $model = AudioCategory::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::CONTENT;

    protected static ?string $modelLabel = 'Thể loại';

    protected static ?string $pluralModelLabel = 'Thể loại';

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
            Section::make('Thể loại bài nghe')
                ->description('VD: Tin tức, Hội thoại, Podcast… Dùng khi tạo bài và lọc trên Khám phá.')
                ->schema([
                    TextInput::make('name')
                        ->label('Tên thể loại')
                        ->required()
                        ->validationMessages([
                            'required' => 'Tên thể loại không được để trống.',
                            'unique' => 'Tên thể loại này đã tồn tại.',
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
                CmsCatalogDeleteGuard::deleteAction('thể loại'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CmsCatalogDeleteGuard::deleteBulkAction('thể loại'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListAudioCategories::route('/'),
            'create' => CreateAudioCategory::route('/create'),
            'edit'   => EditAudioCategory::route('/{record}/edit'),
        ];
    }
}
