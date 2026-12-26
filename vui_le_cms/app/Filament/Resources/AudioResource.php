<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AudioResource\Pages;
use App\Models\Audio;
use App\Support\Media\CloudinaryFolder;
use App\Models\AudioSnapshot;
use App\Models\AudioCategory;
use App\Models\AudioDifficulty;
use App\Services\Audio\ScriptSnapshotService;
use App\Enums\NavigationGroup;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use App\Filament\Support\CmsPermissions;
use App\Filament\Support\ImageCropPreset;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Actions;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Builder;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Size;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;
use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Support\AudioTableColumns;

class AudioResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static function cmsModule(): ?string
    {
        return 'audios';
    }

    protected static function cmsViewAnyActions(): array
    {
        return ['view', 'approve'];
    }

    protected static ?string $model = Audio::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-musical-note';
    protected static ?string $modelLabel = 'Bài nghe';
    protected static ?string $pluralModelLabel = 'Bài nghe';
    protected static ?string $navigationLabel = 'Bài nghe';

    protected static ?int $navigationSort = 1;

            protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::CONTENT;

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('📈 Hiệu suất & Học tập')
                ->description('Tổng quan lượt xem, làm bài và tương tác học viên.')
                ->hidden(fn ($record) => $record === null)
                ->extraAttributes(['class' => 'cms-audio-stats-section'])
                ->schema([
                    ViewField::make('stats_and_comments_view')
                        ->view('filament.actions.audio-stats-comments')
                        ->columnSpanFull(),
                ])
                ->columnSpanFull()
                ->collapsible(false),

            ViewField::make('working_context_indicator')
                ->hiddenLabel()
                ->hidden(fn ($record, $livewire) => $record === null || $livewire instanceof Pages\ViewAudio)
                ->view('filament.components.working-context-banner')
                ->viewData(fn ($record) => ['record' => $record])
                ->columnSpanFull(),

            ViewField::make('published_version_indicator')
                ->hiddenLabel()
                ->hidden(fn ($record, $livewire) => $record === null || ! $livewire instanceof Pages\ViewAudio)
                ->view('filament.components.published-version-banner')
                ->viewData(fn ($record) => ['record' => $record])
                ->columnSpanFull(),

            Grid::make(12)
                ->extraAttributes(['class' => 'cms-audio-primary-grid'])
                ->schema([
                    Group::make([
                        Section::make('Thông tin bài nghe')
                            ->extraAttributes(['class' => 'cms-audio-info-section'])
                            ->schema([
                                TextInput::make('title')->label('Tiêu đề')
                                    ->required()
                                    ->validationMessages(['required' => 'Tiêu đề không được để trống.'])
                                    ->columnSpanFull(),
                                Textarea::make('description')->label('Mô tả ngắn')->rows(2)->columnSpanFull(),

                                Grid::make(2)->schema([
                                    Select::make('difficulty_id')
                                        ->relationship('audioDifficulty', 'name')
                                        ->label('Độ khó')
                                        ->required()
                                        ->validationMessages(['required' => 'Độ khó không được để trống.'])
                                        ->preload()
                                        ->helperText('Quản lý tại Khám phá → Độ khó.')
                                        ->createOptionForm([
                                            TextInput::make('name')
                                                ->label('Tên độ khó')
                                                ->required()
                                                ->validationMessages([
                                                    'required' => 'Tên độ khó không được để trống.',
                                                    'unique' => 'Tên độ khó này đã tồn tại.',
                                                ])
                                                ->maxLength(255)
                                                ->unique(AudioDifficulty::class, 'name'),
                                        ])
                                        ->editOptionForm([
                                            TextInput::make('name')
                                                ->label('Tên độ khó')
                                                ->required()
                                                ->validationMessages([
                                                    'required' => 'Tên độ khó không được để trống.',
                                                    'unique' => 'Tên độ khó này đã tồn tại.',
                                                ])
                                                ->maxLength(255)
                                                ->unique(AudioDifficulty::class, 'name', ignoreRecord: true),
                                        ]),
                                    Select::make('category_id')
                                        ->relationship('audioCategory', 'name')
                                        ->label('Thể loại')
                                        ->required()
                                        ->validationMessages(['required' => 'Thể loại không được để trống.'])
                                        ->preload()
                                        ->helperText('Quản lý tại Khám phá → Thể loại.')
                                        ->createOptionForm([
                                            TextInput::make('name')
                                                ->label('Tên chủ đề')
                                                ->required()
                                                ->validationMessages([
                                                    'required' => 'Tên chủ đề không được để trống.',
                                                    'unique' => 'Tên chủ đề này đã tồn tại.',
                                                ])
                                                ->maxLength(255)
                                                ->unique(AudioCategory::class, 'name'),
                                        ])
                                        ->editOptionForm([
                                            TextInput::make('name')
                                                ->label('Tên chủ đề')
                                                ->required()
                                                ->validationMessages([
                                                    'required' => 'Tên chủ đề không được để trống.',
                                                    'unique' => 'Tên chủ đề này đã tồn tại.',
                                                ])
                                                ->maxLength(255)
                                                ->unique(AudioCategory::class, 'name', ignoreRecord: true),
                                        ]),
                                    Select::make('audio_source_id')
                                        ->relationship('audioSource', 'name')
                                        ->label('Nguồn phát hành')
                                        ->nullable()
                                        ->preload()
                                        ->helperText('Quản lý tại Khám phá → Nguồn.')
                                        ->createOptionForm([
                                            TextInput::make('name')
                                                ->label('Tên nguồn')
                                                ->required()
                                                ->validationMessages([
                                                    'required' => 'Tên nguồn không được để trống.',
                                                    'unique' => 'Tên nguồn này đã tồn tại.',
                                                ])
                                                ->maxLength(255)
                                                ->unique(\App\Models\AudioSource::class, 'name'),
                                        ])
                                        ->createOptionUsing(function (array $data): string {
                                            return \App\Models\AudioSource::create([
                                                'name' => $data['name'],
                                                'slug' => Str::slug($data['name']),
                                            ])->getKey();
                                        }),
                                    Select::make('audioTopics')
                                        ->relationship('audioTopics', 'name')
                                        ->multiple()
                                        ->preload()
                                        ->label('Chủ đề Khám phá')
                                        ->helperText('Gắn chủ đề tile trên tab Khám phá. Quản lý tại Khám phá → Chủ đề.'),
                                    Select::make('audioTags')
                                        ->relationship(
                                            name: 'audioTags',
                                            titleAttribute: 'name',
                                            modifyQueryUsing: fn ($query) => $query
                                                ->whereIn('type', \App\Models\AudioTag::FILTER_TYPES)
                                                ->where('type', '!=', \App\Models\AudioTag::TYPE_DURATION)
                                                ->where('is_active', true)
                                                ->orderBy('type')
                                                ->orderBy('sort_order'),
                                        )
                                        ->multiple()
                                        ->preload()
                                        ->label('Thẻ lọc')
                                        ->helperText('Giọng, Kỳ thi, Tốc độ — chọn thủ công. Thời lượng tự gán theo độ dài file audio.'),
                                    Toggle::make('is_enabled')
                                        ->label('Hiển thị trên app')
                                        ->default(false)
                                        ->dehydrated(true)
                                        ->hiddenOn('create')
                                        ->inline(false),
                                ]),
                                Textarea::make('transcript_text')
                                    ->label('Nội dung kịch bản')
                                    ->rows(10)
                                    ->required()
                                    ->validationMessages(['required' => 'Nội dung kịch bản không được để trống.'])
                                    ->placeholder('Nhập nội dung kịch bản gốc tại đây. Sau khi lưu, hệ thống sẽ lưu dưới dạng Kịch bản gốc (Chưa phát hành Snapshot) để bạn tinh chỉnh thêm.')
                                    ->visible(fn ($record) => $record === null)
                                    ->columnSpanFull(),
                            ])
                            ->collapsible(),

                        Section::make('📝 Trình quản lý kịch bản')
                            ->description('Soạn và kiểm tra kịch bản cho snapshot đang chọn.')
                            ->extraAttributes(['class' => 'cms-audio-script-section'])
                            ->hidden(fn ($record) => $record === null)
                            ->headerActions(static::scriptSectionHeaderActions())
                            ->schema([
                                ViewField::make('script_preview')
                                    ->hiddenLabel()
                                    ->view('filament.components.script-preview-panel')
                                    ->viewData(fn ($record) => ['record' => $record]),
                            ]),
                    ])
                        ->columnSpan(['default' => 12, 'lg' => 8])
                        ->extraAttributes(['class' => 'cms-audio-main-col order-2 lg:order-none']),

                    Group::make([
                        Section::make('Tài nguyên media')
                            ->description('Ảnh bìa vuông & nghe thử — giống hiển thị trên app.')
                            ->extraAttributes(['class' => 'cms-audio-media-panel'])
                            ->schema(static::mediaFieldsSchema()),

                        Section::make('⚙️ Quản trị')
                            ->extraAttributes(['class' => 'cms-audio-admin-sidebar'])
                            ->hidden(fn ($record) => $record === null)
                            ->schema(static::adminFieldsSchema()),
                    ])
                        ->columnSpan(['default' => 12, 'lg' => 4])
                        ->extraAttributes(['class' => 'cms-audio-sidebar-col order-1 lg:order-none']),
                ])
                ->columns(12)
                ->columnSpanFull(),

            Section::make('⚡ Trung tâm Quản lý Phiên bản')
                ->hidden(fn ($record, $livewire) => $record === null || $livewire instanceof Pages\ViewAudio)
                ->schema([
                    ViewField::make('snapshot_center')
                        ->view('filament.components.snapshot-manager'),
                ])
                ->columnSpanFull()
                ->collapsible(),
        ]);
    }


    protected static function scriptSectionHeaderActions(): array
    {
        return [
            Action::make('edit_and_check_script')
                ->label('📝 Soạn và kiểm tra kịch bản')
                ->icon('heroicon-m-sparkles')
                ->color('success')
                ->button()
                ->visible(fn ($livewire) => $livewire instanceof Pages\EditAudio)
                ->disabled(function ($record, $livewire) {
                    $snapshot = app(ScriptSnapshotService::class)->resolveWorkingSnapshot(
                        $record,
                        $livewire->workingSnapshotId ?? null
                    );

                    return $snapshot && ! app(ScriptSnapshotService::class)->isEditable($record, $snapshot);
                })
                ->tooltip(function ($record, $livewire) {
                    $snapshot = app(ScriptSnapshotService::class)->resolveWorkingSnapshot(
                        $record,
                        $livewire->workingSnapshotId ?? null
                    );

                    if ($snapshot && ! app(ScriptSnapshotService::class)->isEditable($record, $snapshot)) {
                        return 'Bản Live/Archived là read-only. Nhân bản thành Draft trước.';
                    }

                    return $snapshot
                        ? "Chỉnh sửa snapshot v{$snapshot->version} đang chọn"
                        : 'Chọn hoặc tạo snapshot Draft trước khi biên tập';
                })
                ->modalHeading(function ($record, $livewire) {
                    $snapshot = app(ScriptSnapshotService::class)->resolveWorkingSnapshot(
                        $record,
                        $livewire->workingSnapshotId ?? null
                    );

                    return $snapshot
                        ? "🧠 Soạn và kiểm tra kịch bản — snapshot v{$snapshot->version}"
                        : '🧠 Soạn và kiểm tra kịch bản';
                })
                ->modalWidth('7xl')
                ->modalSubmitActionLabel('Lưu kịch bản')
                ->modalCancelActionLabel('Hủy bỏ')
                ->modalDescription('Bước 1 — AI tự quét khi mở cửa sổ (chỉ xem preview). Bấm **Lưu kịch bản** để chốt nội dung + timeline từng từ (tokens). **Không** tạo dòng karaoke — sang **Đồng bộ lời với âm thanh → Tạo các đoạn lời** ở bước 2.')
                ->modalFooterActions(fn (Action $action): array => [
                    $action->getModalSubmitAction(),
                    $action->getModalCancelAction(),
                ])
                ->afterFormFilled(function ($livewire): void {
                    if (! method_exists($livewire, 'startScriptAiScan')) {
                        return;
                    }
                    $livewire->js('setTimeout(() => $wire.startScriptAiScan(), 100)');
                })
                ->form(fn ($record) => [
                    Grid::make(12)->schema([
                        ViewField::make('ai_scan_bootstrap')
                            ->hiddenLabel()
                            ->view('filament.components.script-ai-scan-bootstrap')
                            ->viewData(fn ($record, $livewire) => [
                                'scriptWhisperPending' => (bool) ($livewire->scriptWhisperPending ?? false),
                            ])
                            ->columnSpanFull(),
                        ViewField::make('stats_panel')
                            ->view('filament.components.script-stats-panel')
                            ->viewData(fn ($record, $livewire) => [
                                'record' => $record,
                                'aiScanRunning' => (bool) ($livewire->scriptAiScanRunning ?? false),
                                'scriptWhisperPending' => (bool) ($livewire->scriptWhisperPending ?? false),
                            ])
                            ->columnSpanFull(),
                        ViewField::make('content')
                            ->view('filament.components.script-edit-columns')
                            ->viewData(fn ($record, $livewire) => [
                                'record' => $record,
                                'aiScanRunning' => (bool) ($livewire->scriptAiScanRunning ?? false),
                                'scriptWhisperPending' => (bool) ($livewire->scriptWhisperPending ?? false),
                            ])
                            ->required()
                            ->live(onBlur: true)
                            ->hiddenLabel()
                            ->columnSpanFull(),
                    ]),
                ])
                ->fillForm(function ($record, $livewire) {
                    return [
                        'content' => app(ScriptSnapshotService::class)->getScriptContent(
                            $record,
                            $livewire->workingSnapshotId ?? null
                        ),
                    ];
                })
                ->action(function ($record, array $data, $livewire) {
                    if (! $record) {
                        return;
                    }

                    $service = app(ScriptSnapshotService::class);
                    $snapshotId = $livewire->workingSnapshotId ?? null;

                    $service->saveScriptWithAlignment($record, $data['content'], $snapshotId);

                    $record->refresh();

                    if (property_exists($livewire, 'workingSnapshotId')) {
                        $livewire->workingSnapshotId = session('audio_working_snap_' . $record->id);
                    }

                    $livewire->dispatch('$refresh');
                }),
        ];
    }


    protected static function mediaFieldsSchema(): array
    {
        return [
            Hidden::make('duration'),

            ImageCropPreset::audioThumbnail(
                FileUpload::make('thumbnail_public_id')
                    ->label('Ảnh bìa')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/avif'])
            )
                ->afterStateHydrated(static function (\Filament\Forms\Components\FileUpload $component, $state) {
                    $component->rawState(\Illuminate\Support\Arr::wrap($state));
                })
                ->saveUploadedFileUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file, \Filament\Forms\Components\BaseFileUpload $component, \App\Services\Media\CloudinaryMediaService $service, ?\App\Models\Audio $record) {
                    $stableKey = $service->resolveStableUploadKey($record, $component->getLivewire());
                    $oldId = $record?->thumbnail_public_id;
                    $upload = $service->uploadAudioThumbnail($file, $stableKey);
                    $service->purgeIfReplaced($oldId, $upload['public_id'], 'image');

                    return $service->ensureStandardPath(
                        $upload['public_id'],
                        CloudinaryFolder::AudioThumbnail,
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
                ->deleteUploadedFileUsing(function (?string $file, \App\Services\Media\CloudinaryMediaService $service): void {
                    if (! empty($file)) {
                        $service->purgeAsset($file, 'image');
                    }
                })
                ->extraAttributes(['class' => 'cms-audio-cover-upload'])
                ->columnSpanFull(),

            FileUpload::make('audio_public_id')
                ->label('File Audio')
                ->required()
                ->maxSize(\App\Filament\Support\ImageCropPreset::MAX_AUDIO_KB)
                ->acceptedFileTypes(['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/m4a', 'audio/x-m4a', 'audio/ogg', 'audio/aac'])
                ->afterStateHydrated(static function (\Filament\Forms\Components\FileUpload $component, $state) {
                    $component->rawState(\Illuminate\Support\Arr::wrap($state));
                })
                ->saveUploadedFileUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file, \Filament\Forms\Components\BaseFileUpload $component, Set $set, \App\Services\Media\CloudinaryMediaService $service, ?\App\Models\Audio $record) {
                    $stableKey = $service->resolveStableUploadKey($record, $component->getLivewire());
                    $oldId = $record?->audio_public_id;
                    $upload = $service->uploadAudioFile($file, $stableKey);
                    $service->purgeIfReplaced($oldId, $upload['public_id'], 'video');
                    $set('duration', $upload['duration']);

                    return $service->ensureStandardPath(
                        $upload['public_id'],
                        CloudinaryFolder::AudioFile,
                        $stableKey,
                        'video'
                    );
                })
                ->getUploadedFileUsing(function (string $file, \App\Services\Media\CloudinaryMediaService $service) {
                    if (empty($file)) {
                        return null;
                    }

                    $url = \Illuminate\Support\Str::startsWith($file, ['http://', 'https://'])
                        ? $file
                        : $service->generateOptimizedUrl($file, 'video');

                    return [
                        'name' => $file,
                        'size' => 0,
                        'type' => 'audio/*',
                        'url' => $url,
                    ];
                })
                ->deleteUploadedFileUsing(function (?string $file, \App\Services\Media\CloudinaryMediaService $service): void {
                    if (! empty($file)) {
                        $service->purgeAsset($file, 'video');
                    }
                })
                ->helperText('Kéo thả hoặc chọn file audio. Tối đa 50MB.')
                ->columnSpanFull(),
        ];
    }


    protected static function adminFieldsSchema(): array
    {
        return [
            Placeholder::make('status_pill')
                ->label('Trạng thái hiện tại')
                ->content(function ($record) {
                    if (!$record) {
                        return null;
                    }
                    $label = match ($record->status) {
                        'approved' => 'Đã duyệt',
                        'rejected' => 'Từ chối',
                        default => 'Chờ duyệt',
                    };

                    return new HtmlString("<span class='inline-flex items-center px-3 py-1 rounded-full text-[10px] font-black border uppercase tracking-widest "
                        . match ($record->status) {
                            'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
                            default => 'bg-amber-50 text-amber-700 border-amber-200',
                        }
                        . "'>● {$label}</span>");
                })
                ->columnSpanFull(),
            Textarea::make('uploader_note')
                ->label('Ghi chú của người đăng tải')
                ->helperText('Lời nhắn riêng từ học viên khi upload — chỉ Admin xem khi kiểm duyệt.')
                ->rows(3)
                ->visible(fn ($record) => $record !== null && $record->user_id !== null)
                ->disabled()
                ->dehydrated(false)
                ->placeholder(fn ($record) => filled($record?->uploader_note) ? null : 'Người đóng góp không để lại ghi chú.')
                ->columnSpanFull(),
            Select::make('status')
                ->options([
                    'approved' => 'Đã duyệt',
                    'rejected' => 'Từ chối',
                ])
                ->selectablePlaceholder(false)
                ->required(fn () => auth()->user()?->can('approve_audios') ?? false)
                ->dehydrated(fn () => auth()->user()?->can('approve_audios') ?? false)
                ->visible(fn () => auth()->user()?->can('approve_audios') ?? false)
                ->label('Quyết định quản trị')
                ->columnSpanFull(),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                AudioTableColumns::thumbnail(),
                TextColumn::make('title')->label('Tiêu đề')->searchable()->sortable()->wrap(),
                TextColumn::make('uploader_label')
                    ->label('Người đăng')
                    ->state(fn (Audio $record): string => $record->uploaderLabel())
                    ->description(fn (Audio $record): ?string => $record->approvedBy?->name
                        ? 'Duyệt bởi ' . $record->approvedBy->name
                        : null)
                    ->badge()
                    ->color(fn (Audio $record): string => $record->isStaffCurated() ? 'info' : 'gray')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('user', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"));
                    }),
                TextColumn::make('audioSource.name')
                    ->label('Nguồn phát hành')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                ToggleColumn::make('is_enabled')
                    ->label('Hoạt động')
                    ->disabled(fn (): bool => ! CmsPermissions::canUpdateAudios()),
                TextColumn::make('snapshot_status')
                    ->label('Dữ liệu')
                    ->state(fn($record) => $record->resolvedSnapshot() ? "🟢 v" . $record->resolvedSnapshot()->version : "🔴 No Data")
                    ->badge(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->color(fn($state) => match ($state) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'warning'
                    })
                    ->formatStateUsing(fn($state) => match ($state) {
                        'approved' => 'Đã duyệt',
                        'rejected' => 'Từ chối',
                        default => 'Chờ duyệt'
                    }),
                TextColumn::make('uploader_note')
                    ->label('Ghi chú')
                    ->limit(30)
                    ->tooltip(fn ($state) => $state)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_enabled')
                    ->label('Trạng thái hoạt động'),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Trạng thái duyệt')
                    ->options([
                        'pending'  => 'Chờ duyệt',
                        'approved' => 'Đã duyệt',
                        'rejected' => 'Từ chối',
                    ]),
            ])
            ->actions([
                ViewAction::make()
                    ->url(fn ($record) => static::getUrl('view', ['record' => $record])),
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn () => auth()->user()?->can('delete_audios') ?? false),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn () => auth()->user()?->can('delete_audios') ?? false),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select([
                'id', 'title', 'description', 'category_id', 'audio_source_id', 'difficulty_id', 'status', 'created_at',
                'current_snapshot_id', 'user_id', 'approved_by', 'is_enabled',
                'thumbnail_public_id', 'audio_public_id', 'uploader_note'
            ])
            ->with(['currentSnapshot', 'audioSource', 'audioTags', 'audioTopics', 'user:id,name', 'approvedBy:id,name']);
    }

    public static function getRelations(): array
    {
        return [

        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAudios::route('/'),
            'create' => Pages\CreateAudio::route('/create'),
            'view' => Pages\ViewAudio::route('/{record}'),
            'edit' => Pages\EditAudio::route('/{record}/edit'),
            'sync' => Pages\SyncAudioLines::route('/{record}/sync'),
            'cloze' => Pages\DesignClozeExercise::route('/{record}/cloze'),
            'cloze-blank-stats' => Pages\ClozeBlankStats::route('/{record}/cloze-blank-stats'),
        ];
    }
}
