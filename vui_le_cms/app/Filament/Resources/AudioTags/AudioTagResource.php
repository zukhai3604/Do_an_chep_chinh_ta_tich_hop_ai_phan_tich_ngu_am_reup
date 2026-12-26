<?php

namespace App\Filament\Resources\AudioTags;

use App\Enums\NavigationGroup;
use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\AudioTags\Pages\CreateAudioTag;
use App\Filament\Resources\AudioTags\Pages\EditAudioTag;
use App\Filament\Resources\AudioTags\Pages\ListAudioTags;
use App\Filament\Support\CmsCatalogDeleteGuard;
use App\Filament\Support\CmsPermissions;
use App\Models\AudioTag;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class AudioTagResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static ?string $model = AudioTag::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::CONTENT;

    protected static ?string $navigationLabel = 'Thẻ lọc';

    protected static ?string $modelLabel = 'Thẻ lọc';

    protected static ?string $pluralModelLabel = 'Thẻ lọc';

    protected static ?int $navigationSort = 2;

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
            Section::make('Thẻ lọc bài nghe')
                ->description('4 nhóm cố định: Giọng, Kỳ thi, Tốc độ, Thời lượng. Quản lý tại Khám phá → Thẻ lọc.')
                ->schema([
                    TextInput::make('name')
                        ->label('Tên thẻ')
                        ->required()
                        ->validationMessages([
                            'required' => 'Tên thẻ không được để trống.',
                            'unique' => 'Tên thẻ này đã tồn tại trong nhóm lọc này.',
                        ])
                        ->maxLength(120)
                        ->unique(
                            table: AudioTag::class,
                            column: 'name',
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('type', $get('type')),
                        ),
                    Select::make('type')
                        ->label('Nhóm lọc')
                        ->required()
                        ->validationMessages(['required' => 'Nhóm lọc không được để trống.'])
                        ->native(false)
                        ->options(AudioTag::filterTypeOptions())
                        ->default(AudioTag::TYPE_ACCENT),
                    TextInput::make('sort_order')
                        ->label('Thứ tự trong nhóm')
                        ->numeric()
                        ->default(0)
                        ->minValue(0),
                    Toggle::make('is_active')
                        ->label('Đang dùng')
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('type')
            ->modifyQueryUsing(fn ($query) => $query
                ->whereIn('type', AudioTag::FILTER_TYPES)
                ->withCount('audios'))
            ->columns([
                TextColumn::make('name')
                    ->label('Tên')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Nhóm')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => AudioTag::filterTypeLabel($state)),
                TextColumn::make('audios_count')
                    ->label('Số bài')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('sort_order')
                    ->label('Thứ tự')
                    ->sortable(),
                ToggleColumn::make('is_active')
                    ->label('Hoạt động')
                    ->disabled(fn (): bool => ! CmsPermissions::canUpdateAudios()),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Nhóm lọc')
                    ->options(AudioTag::filterTypeOptions()),
            ])
            ->recordActions([
                EditAction::make(),
                CmsCatalogDeleteGuard::deleteAction('thẻ lọc'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CmsCatalogDeleteGuard::deleteBulkAction('thẻ lọc'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListAudioTags::route('/'),
            'create' => CreateAudioTag::route('/create'),
            'edit'   => EditAudioTag::route('/{record}/edit'),
        ];
    }
}
