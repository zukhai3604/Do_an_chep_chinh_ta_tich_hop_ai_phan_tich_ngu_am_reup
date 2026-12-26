<?php

namespace App\Filament\Resources\Banners;

use App\Enums\BannerPlacement;
use App\Enums\NavigationGroup;
use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\EditBanner;
use App\Filament\Resources\Banners\Pages\ListBanners;
use App\Filament\Support\CmsPermissions;
use App\Filament\Support\ImageCropPreset;
use App\Models\Audio;
use App\Models\AudioTopic;
use App\Models\Banner;
use App\Support\Media\CloudinaryFolder;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class BannerResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static ?string $model = Banner::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'banners';

    protected static function cmsModule(): ?string
    {
        return 'banners';
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return NavigationGroup::MARKETING;
    }

    public static function getNavigationLabel(): string
    {
        return 'Banner';
    }

    public static function getModelLabel(): string
    {
        return 'Banner';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Banner';
    }

    public static function form(Schema $schema): Schema
    {
        return static::configureForm($schema, BannerPlacement::Homepage);
    }

    public static function configureForm(Schema $schema, BannerPlacement $placement): Schema
    {
        $cropPreset = $placement === BannerPlacement::Explore
            ? ImageCropPreset::exploreBanner(...)
            : ImageCropPreset::homeBanner(...);

        return $schema
            ->schema([
                Hidden::make('placement')
                    ->default($placement->value)
                    ->dehydrated(true),
                Grid::make(12)
                    ->columns(12)
                    ->schema([
                        Section::make('Chi tiết Banner — ' . $placement->label())
                            ->schema([
                                TextInput::make('title')
                                    ->required()
                                    ->validationMessages(['required' => 'Tiêu đề không được để trống.'])
                                    ->live(onBlur: false)
                                    ->maxLength(100)
                                    ->label('Tiêu đề (Tiếng Việt)'),
                                Textarea::make('description')
                                    ->live(onBlur: false)
                                    ->rows(3)
                                    ->maxLength(200)
                                    ->label('Mô tả ngắn (Thông điệp)'),
                                $cropPreset(
                                    FileUpload::make('image_public_id')
                                        ->image()
                                        ->required()
                                        ->validationMessages(['required' => 'Hình ảnh banner không được để trống.'])
                                        ->live()
                                )
                                    ->extraInputAttributes(['accept' => 'image/*'])
                                    ->rules(['nullable', 'mimes:jpg,jpeg,png,gif,webp,heic,avif'])
                                    ->afterStateHydrated(static function (FileUpload $component, $state) {
                                        $component->rawState(\Illuminate\Support\Arr::wrap($state));
                                    })
                                    ->saveUploadedFileUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file, \Filament\Forms\Components\BaseFileUpload $component, \App\Services\Media\CloudinaryMediaService $service, ?Banner $record) {
                                        $stableKey = $service->resolveStableUploadKey($record, $component->getLivewire());
                                        $oldId = $record?->image_public_id;
                                        $upload = $service->uploadBannerImage($file, $stableKey);
                                        if (! empty($oldId) && ! str_starts_with($oldId, 'banners/')) {
                                            $service->purgeIfReplaced($oldId, $upload['public_id'], 'image');
                                        }

                                        return $service->ensureStandardPath(
                                            $upload['public_id'],
                                            CloudinaryFolder::Banner,
                                            $stableKey,
                                            'image'
                                        );
                                    })
                                    ->getUploadedFileUsing(function (string $file, \App\Services\Media\CloudinaryMediaService $service) {
                                        if (empty($file)) {
                                            return null;
                                        }

                                        $url = \Illuminate\Support\Str::startsWith($file, ['http://', 'https://'])
                                            ? $file
                                            : (str_starts_with($file, 'banners/') ? asset('storage/' . $file) : $service->generateOptimizedUrl($file, 'image'));

                                        return [
                                            'name' => basename($file),
                                            'size' => 0,
                                            'type' => 'image/*',
                                            'url' => $url,
                                        ];
                                    })
                                    ->deleteUploadedFileUsing(function (?string $file): void {
                                        if (! empty($file) && ! str_starts_with($file, 'banners/')) {
                                            app(\App\Services\Media\CloudinaryMediaService::class)->purgeAsset($file, 'image');
                                        }
                                    })
                                    ->label('Ảnh Banner'),
                                TextInput::make('link_url')
                                    ->url()
                                    ->placeholder('https://...')
                                    ->label('Đường dẫn liên kết (Link ngoài)'),
                                Select::make('link_type')
                                    ->options([
                                        'audio' => 'Bài nghe (Audio)',
                                        'course' => 'Chủ đề Khám phá (Topic)',
                                        'external' => 'Link ngoài (External)',
                                    ])
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('link_id', null))
                                    ->label('Loại liên kết chuyển hướng'),
                                Select::make('link_id')
                                    ->label('Đối tượng liên kết')
                                    ->placeholder('Chọn bài nghe hoặc chủ đề...')
                                    ->searchable()
                                    ->preload()
                                    ->visible(fn (Get $get): bool => in_array($get('link_type'), ['audio', 'course'], true))
                                    ->required(fn (Get $get): bool => in_array($get('link_type'), ['audio', 'course'], true))
                                    ->options(function (Get $get): array {
                                        return match ($get('link_type')) {
                                            'audio' => Audio::query()
                                                ->where('status', 'approved')
                                                ->where('is_enabled', true)
                                                ->orderBy('title')
                                                ->pluck('title', 'id')
                                                ->all(),
                                            'course' => AudioTopic::query()
                                                ->where('is_active', true)
                                                ->orderBy('name')
                                                ->pluck('name', 'id')
                                                ->all(),
                                            default => [],
                                        };
                                    })
                                    ->helperText(fn (Get $get): string => match ($get('link_type')) {
                                        'audio' => 'Chọn bài nghe đã duyệt — app mở thẳng màn chi tiết bài nghe.',
                                        'course' => 'Chọn chủ đề Khám phá hợp lệ (UUID). App hiện chỉ điều hướng trực tiếp với bài nghe hoặc link ngoài.',
                                        default => '',
                                    }),
                                TextInput::make('sort_order')
                                    ->numeric()
                                    ->default(0)
                                    ->label('Thứ tự hiển thị'),
                                Toggle::make('is_active')
                                    ->default(true)
                                    ->label('Kích hoạt hiển thị'),
                                DatePicker::make('end_date')
                                    ->label('Ngày kết thúc lên lịch'),
                            ])
                            ->columns(2)
                            ->columnSpan([
                                'default' => 12,
                                'lg' => 6,
                            ]),

                        Section::make('Xem trước giao diện ứng dụng')
                            ->description(fn (Get $get): string => 'Hình ảnh giả lập vị trí Banner trên tab '
                                . (BannerPlacement::tryFrom((string) $get('placement')) ?? BannerPlacement::Homepage)->label())
                            ->schema([
                                Placeholder::make('app_preview')
                                    ->hiddenLabel()
                                    ->columnSpanFull()
                                    ->content(function ($get) {
                                        $placement = BannerPlacement::tryFrom((string) $get('placement')) ?? BannerPlacement::Homepage;
                                        $title = $get('title') ?: ($placement === BannerPlacement::Homepage
                                            ? 'Chuỗi 1 ngày học tập!'
                                            : 'Khám phá nội dung mới');
                                        $description = $get('description') ?: 'Đừng bỏ lỡ bài học hôm nay nhé.';
                                        $imageUrl = $get('image_public_id');

                                        $previewUrl = static::resolvePreviewImageUrl($imageUrl);

                                        return view('filament.components.banner-preview', [
                                            'title' => $title,
                                            'description' => $description,
                                            'imageUrl' => $previewUrl,
                                            'placement' => $placement,
                                        ]);
                                    }),
                            ])
                            ->columnSpan([
                                'default' => 12,
                                'lg' => 6,
                            ]),
                    ])->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order', 'asc')
            ->columns([
                ImageColumn::make('image_public_id')
                    ->circular()
                    ->label('Ảnh')
                    ->getStateUsing(fn ($record) => $record->image_url),
                TextColumn::make('title')
                    ->searchable()
                    ->wrap()
                    ->label('Tiêu đề'),
                ToggleColumn::make('is_active')
                    ->label('Hoạt động')
                    ->disabled(fn (): bool => ! CmsPermissions::canUpdateBanners()),
                TextColumn::make('sort_order')
                    ->sortable()
                    ->label('Thứ tự'),
                TextColumn::make('start_date')
                    ->date()
                    ->label('Bắt đầu'),
                TextColumn::make('end_date')
                    ->date()
                    ->label('Kết thúc'),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Trạng thái hoạt động'),
            ])
            ->actions([
                EditAction::make()
                    ->label('Sửa')
                    ->button()
                    ->color('gray'),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->reorderable('sort_order')
            ->authorizeReorder(fn (): bool => auth()->user()?->can('update_banners') ?? false)
            ->reorderRecordsTriggerAction(fn (\Filament\Actions\Action $action) => $action->hidden())
            ->paginatedWhileReordering(false);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getWidgets(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBanners::route('/'),
            'create' => CreateBanner::route('/create'),
            'edit' => EditBanner::route('/{record}/edit'),
        ];
    }

    protected static function resolvePreviewImageUrl(mixed $imageUrl): string
    {
        if (! $imageUrl) {
            return '';
        }

        if (is_object($imageUrl) && method_exists($imageUrl, 'temporaryUrl')) {
            try {
                return $imageUrl->temporaryUrl();
            } catch (\Exception) {
                return '';
            }
        }

        if (is_string($imageUrl)) {
            if (str_starts_with($imageUrl, 'http://') || str_starts_with($imageUrl, 'https://')) {
                return $imageUrl;
            }

            if (str_starts_with($imageUrl, 'banners/')) {
                return asset('storage/' . $imageUrl);
            }

            return app(\App\Services\Media\CloudinaryMediaService::class)
                ->generateOptimizedUrl($imageUrl, 'image');
        }

        if (is_array($imageUrl)) {
            $first = reset($imageUrl);

            return static::resolvePreviewImageUrl($first);
        }

        return '';
    }
}
