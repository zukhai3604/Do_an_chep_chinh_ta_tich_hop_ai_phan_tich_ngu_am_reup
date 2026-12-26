<?php

namespace App\Filament\Resources\AudioTopics;

use App\Enums\NavigationGroup;
use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\AudioTopics\Pages\CreateAudioTopic;
use App\Filament\Resources\AudioTopics\Pages\EditAudioTopic;
use App\Filament\Resources\AudioTopics\Pages\ListAudioTopics;
use App\Filament\Support\CmsCatalogDeleteGuard;
use App\Filament\Support\CmsPermissions;
use App\Filament\Support\ImageCropPreset;
use App\Models\AudioTopic;
use App\Support\Media\CloudinaryFolder;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class AudioTopicResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static ?string $model = AudioTopic::class;

    protected static ?string $slug = 'explore';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::CONTENT;

    protected static ?string $navigationLabel = 'Khám phá';

    protected static ?string $modelLabel = 'Chủ đề';

    protected static ?string $pluralModelLabel = 'Chủ đề Khám phá';

    protected static ?int $navigationSort = 3;

    protected static function cmsModule(): ?string
    {
        return 'audios';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Grid::make(12)->schema([
                Section::make('Thông tin chủ đề')
                    ->columnSpan(7)
                    ->schema([
                        TextInput::make('name')
                            ->label('Tên chủ đề')
                            ->required()
                            ->validationMessages(['required' => 'Tên chủ đề không được để trống.'])
                            ->maxLength(120),
                        TextInput::make('color_hex')
                            ->label('Màu nền dự phòng')
                            ->placeholder('#6B4C41')
                            ->maxLength(7)
                            ->nullable()
                            ->regex('/^#[0-9A-Fa-f]{6}$/')
                            ->validationMessages([
                                'regex' => 'Màu phải đúng định dạng hex, ví dụ #6B4C41.',
                            ])
                            ->helperText('Hiển thị khi chưa upload ảnh cover.'),
                        TextInput::make('sort_order')
                            ->label('Thứ tự trên Khám phá')
                            ->numeric()
                            ->default(0)
                            ->minValue(0)
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Đổi thứ tự bằng nút「Sắp xếp thứ tự」trên danh sách chủ đề.'),
                        Toggle::make('is_active')
                            ->label('Hiển thị trên app')
                            ->default(true),
                    ]),
                Section::make('Ảnh tile Khám phá')
                    ->columnSpan(5)
                    ->description('Ảnh ngang tối thiểu 600×400. Lưu tại Cloudinary: vuile/topics/covers/')
                    ->schema([
                        ImageCropPreset::banner(
                            FileUpload::make('cover_public_id')
                                ->label('Ảnh cover')
                                ->image()
                        )
                            ->extraInputAttributes(['accept' => 'image/*'])
                            ->rules(['nullable', 'mimes:jpg,jpeg,png,gif,webp,heic,avif'])
                            ->afterStateHydrated(static function (FileUpload $component, $state) {
                                $component->rawState(\Illuminate\Support\Arr::wrap($state));
                            })
                            ->saveUploadedFileUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file, \Filament\Forms\Components\BaseFileUpload $component, \App\Services\Media\CloudinaryMediaService $service, ?AudioTopic $record) {
                                $stableKey = $service->resolveStableUploadKey($record, $component->getLivewire());
                                $oldId = $record?->cover_public_id;
                                $upload = $service->uploadExploreTopicCover($file, $stableKey);
                                $service->purgeIfReplaced($oldId, $upload['public_id'], 'image');

                                return $service->ensureStandardPath(
                                    $upload['public_id'],
                                    CloudinaryFolder::ExploreTopic,
                                    $stableKey,
                                    'image'
                                );
                            })
                            ->getUploadedFileUsing(function (?string $file, \App\Services\Media\CloudinaryMediaService $service) {
                                if (empty($file)) {
                                    return null;
                                }

                                $url = Str::startsWith($file, ['http://', 'https://'])
                                    ? $file
                                    : $service->generateOptimizedUrl($file, 'image', null, ['w_400', 'h_400', 'c_fill']);

                                return [
                                    'name' => basename($file),
                                    'size' => 0,
                                    'type' => 'image/*',
                                    'url'  => $url,
                                ];
                            })
                            ->deleteUploadedFileUsing(function (?string $file): void {
                                if (! empty($file)) {
                                    app(\App\Services\Media\CloudinaryMediaService::class)->purgeAsset($file, 'image');
                                }
                            }),
                    ]),
            ])->columns(12),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order', 'asc')
            ->columns([
                ImageColumn::make('cover_public_id')
                    ->label('Ảnh')
                    ->square()
                    ->checkFileExistence(false)
                    ->defaultImageUrl(null)
                    ->state(function ($record): ?string {
                        if (! $record instanceof AudioTopic || empty($record->cover_public_id)) {
                            return null;
                        }

                        return $record->cover_url;
                    }),
                TextColumn::make('name')
                    ->label('Tên')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('audios_count')
                    ->label('Số bài')
                    ->numeric()
                    ->sortable(),
                ToggleColumn::make('is_active')
                    ->label('Hiển thị')
                    ->disabled(fn (): bool => ! CmsPermissions::canUpdateAudios()),
                TextColumn::make('sort_order')
                    ->label('Thứ tự')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                CmsCatalogDeleteGuard::deleteAction('chủ đề'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CmsCatalogDeleteGuard::deleteBulkAction('chủ đề'),
                ]),
            ])
            ->reorderable('sort_order')
            ->authorizeReorder(fn (): bool => static::cmsAllows('update'))
            ->reorderRecordsTriggerAction(fn (\Filament\Actions\Action $action) => $action->hidden())
            ->paginatedWhileReordering(false);
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListAudioTopics::route('/'),
            'create' => CreateAudioTopic::route('/create'),
            'edit'   => EditAudioTopic::route('/{record}/edit'),
        ];
    }
}
