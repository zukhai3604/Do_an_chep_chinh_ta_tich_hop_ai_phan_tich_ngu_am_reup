<?php

namespace App\Filament\Resources\Playlists\Schemas;

use App\Filament\Support\ImageCropPreset;
use App\Models\Playlist;
use App\Support\Media\CloudinaryFolder;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class PlaylistForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(12)->schema([
                    Group::make([
                        Section::make('Thông tin Playlist')
                            ->schema([
                                Placeholder::make('readonly_notice')
                                    ->hiddenLabel()
                                    ->content(new HtmlString(
                                        '<p class="text-sm text-gray-600 dark:text-gray-400">'
                                        . 'Playlist của học viên — chỉ bật/tắt <strong>Hoạt động</strong>. '
                                        . 'Playlist <strong>Hệ thống</strong> mới sửa được tên, mô tả, ảnh bìa và danh sách bài.'
                                        . '</p>'
                                    ))
                                    ->visible(fn ($livewire, ?Playlist $record) => $livewire instanceof EditRecord
                                        && filled($record)
                                        && $record->type !== 'system'),

                                Placeholder::make('type_display')
                                    ->label('Phân loại')
                                    ->content(fn (?Playlist $record) => self::typeBadgeHtml($record))
                                    ->visible(fn (?Playlist $record) => filled($record)),

                                TextInput::make('name')
                                    ->label('Tên Playlist')
                                    ->required()
                                    ->validationMessages(['required' => 'Tên danh sách phát không được để trống.'])
                                    ->maxLength(255)
                                    ->disabled(fn ($livewire, ?Playlist $record) => self::isContentReadOnly($livewire, $record)),

                                Textarea::make('description')
                                    ->label('Mô tả chi tiết')
                                    ->rows(3)
                                    ->nullable()
                                    ->disabled(fn ($livewire, ?Playlist $record) => self::isContentReadOnly($livewire, $record)),

                                Placeholder::make('is_public_display')
                                    ->label('Hoạt động')
                                    ->content(fn (?Playlist $record) => ($record?->is_public ?? false)
                                        ? 'Đang bật — hiển thị công khai trên app'
                                        : 'Đang tắt — ẩn khỏi app')
                                    ->visible(fn ($livewire) => $livewire instanceof ViewRecord),

                                Toggle::make('is_public')
                                    ->label('Hoạt động')
                                    ->helperText('Bật để playlist hiển thị công khai trên app.')
                                    ->default(false)
                                    ->inline(false)
                                    ->visible(fn ($livewire) => ! $livewire instanceof ViewRecord),

                                Placeholder::make('creator_name')
                                    ->label('Người tạo')
                                    ->content(fn (?Playlist $record) => $record?->user?->name ?? auth()->user()->name),

                                Hidden::make('user_id')
                                    ->default(fn () => auth()->id())
                                    ->required()
                                    ->visible(fn ($livewire) => ! $livewire instanceof ViewRecord),

                                Hidden::make('type')
                                    ->default('system')
                                    ->dehydrated()
                                    ->required()
                                    ->visible(fn ($livewire) => $livewire instanceof CreateRecord),
                            ]),

                    ])->columnSpan(['default' => 12, 'lg' => 7]),

                    Group::make([
                        Section::make('Ảnh bìa')
                            ->extraAttributes(['class' => 'cms-playlist-cover-panel'])
                            ->schema([
                                Placeholder::make('cover_preview')
                                    ->hiddenLabel()
                                    ->content(fn (?Playlist $record) => self::coverPreviewHtml($record))
                                    ->visible(fn ($livewire, ?Playlist $record) => self::useCoverPreview($livewire, $record)),

                                ImageCropPreset::playlistCover(
                                    FileUpload::make('cover_public_id')
                                        ->label('Chọn ảnh bìa')
                                        ->extraInputAttributes(['accept' => 'image/*'])
                                        ->rules(['nullable', 'mimes:jpg,jpeg,png,gif,webp,heic,avif'])
                                )
                                    ->afterStateHydrated(static function (FileUpload $component, $state) {
                                        $component->rawState(\Illuminate\Support\Arr::wrap($state));
                                    })
                                    ->saveUploadedFileUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file, \Filament\Forms\Components\BaseFileUpload $component, \App\Services\Media\CloudinaryMediaService $service, ?\App\Models\Playlist $record) {
                                        $stableKey = $service->resolveStableUploadKey($record, $component->getLivewire());
                                        $oldId = $record?->cover_public_id;
                                        $upload = $service->uploadPlaylistCover($file, $stableKey);
                                        $service->purgeIfReplaced($oldId, $upload['public_id'], 'image');

                                        return $service->ensureStandardPath(
                                            $upload['public_id'],
                                            CloudinaryFolder::PlaylistCover,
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
                                            : $service->generateOptimizedUrl($file, 'image');

                                        return [
                                            'name' => $file,
                                            'size' => 0,
                                            'type' => 'image/*',
                                            'url' => $url,
                                        ];
                                    })
                                    ->deleteUploadedFileUsing(function (?string $file): void {
                                        if (! empty($file)) {
                                            app(\App\Services\Media\CloudinaryMediaService::class)->purgeAsset($file, 'image');
                                        }
                                    })
                                    ->visible(fn ($livewire, ?Playlist $record) => ! self::useCoverPreview($livewire, $record)),
                            ]),

                        Section::make('Thống kê')
                            ->description('Lượt truy cập khi mở playlist; lượt phát khi học viên nghe bài từ ngữ cảnh playlist trên app (không tính Cloze).')
                            ->extraAttributes(['class' => 'cms-playlist-stats-panel'])
                            ->visible(fn (?Playlist $record) => filled($record))
                            ->schema([
                                ViewField::make('playlist_stats')
                                    ->dehydrated(false)
                                    ->hiddenLabel()
                                    ->columnSpanFull()
                                    ->view('filament.components.playlist-stats')
                                    ->viewData(function (?Playlist $record) {
                                        $stats = app(\App\Services\Playlist\PlaylistStatsService::class)
                                            ->forPlaylist($record);

                                        return [
                                            'totalAudios' => $stats['total_audios'],
                                            'totalDuration' => $stats['total_duration'],
                                            'totalViews' => $stats['total_views'],
                                            'totalPlays' => $stats['total_plays'],
                                        ];
                                    }),
                            ]),
                    ])->columnSpan(['default' => 12, 'lg' => 5]),
                ]),
            ]);
    }

    private static function isSystemPlaylist(?Playlist $record): bool
    {
        return $record === null || $record->type === 'system';
    }

    private static function isContentReadOnly($livewire, ?Playlist $record): bool
    {
        if ($livewire instanceof ViewRecord) {
            return true;
        }

        return filled($record) && ! self::isSystemPlaylist($record);
    }

    private static function useCoverPreview($livewire, ?Playlist $record): bool
    {
        if ($livewire instanceof ViewRecord) {
            return true;
        }

        return filled($record) && ! self::isSystemPlaylist($record);
    }

    private static function typeBadgeHtml(?Playlist $record): HtmlString
    {
        if ($record?->type === 'system') {
            return new HtmlString('<span class="cms-badge cms-badge--info">Hệ thống (System)</span>');
        }

        return new HtmlString('<span class="cms-badge cms-badge--private">Thông thường (Normal)</span>');
    }

    private static function coverPreviewHtml(?Playlist $record): HtmlString
    {
        $url = $record?->cover_url;

        if (empty($url)) {
            return new HtmlString('<span class="cms-text-muted">Chưa có ảnh bìa</span>');
        }

        return new HtmlString(
            '<div class="cms-playlist-cover-preview">'
            . '<img src="' . e($url) . '" alt="Playlist Cover" class="cms-playlist-cover" />'
            . '</div>'
        );
    }
}
