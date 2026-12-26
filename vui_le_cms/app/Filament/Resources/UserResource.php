<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Permission;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;
use BackedEnum;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use App\Filament\Support\ImageCropPreset;
use App\Services\Cloze\AudioClozeActivityService;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Utilities\Get;
use App\Enums\NavigationGroup;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use App\Filament\Support\CmsEntityUrls;
use App\Filament\Support\CmsUserDashboardCache;
use App\Filament\Support\FilamentAvatarUpload;
use App\Services\Auth\CmsPermissionService;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;

class UserResource extends Resource
{
    protected static ?string $model = User::class;
    protected static ?string $modelLabel = 'Người dùng';
    protected static ?string $pluralModelLabel = 'Người dùng';
    protected static ?string $navigationLabel = 'Người dùng';
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-users';
    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::USER_MANAGEMENT;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Thông tin tài khoản')
                    ->description(fn ($livewire) => static::isViewUserPage($livewire)
                        ? 'Thông tin cơ bản và liên hệ của người dùng.'
                        : 'Cập nhật ảnh đại diện và thông tin đăng nhập. Trạng thái khóa/mở dùng menu Quản lý tài khoản.')
                    ->extraAttributes(['class' => 'cms-user-account'])
                    ->schema([
                        Placeholder::make('profile_summary')
                            ->hiddenLabel()
                            ->html()
                            ->visible(fn ($livewire) => static::isViewUserPage($livewire))
                            ->content(fn ($livewire) => static::userProfileSummaryHtml(
                                static::resolveDetailUserRecord($livewire)?->fresh(['roles'])
                            ))
                            ->columnSpanFull(),

                        Grid::make(3)
                            ->visible(fn ($livewire) => ! static::isViewUserPage($livewire))
                            ->schema([
                                Grid::make(1)
                                    ->schema([
                                        ImageCropPreset::avatarEditor(
                                            FilamentAvatarUpload::configure(
                                                FileUpload::make('avatar_public_id')
                                                    ->avatar()
                                            )
                                        )
                                            ->extraInputAttributes(['accept' => 'image/*'])
                                            ->rules(['nullable', 'mimes:jpg,jpeg,png,gif,webp,heic,avif'])
                                            ->label('Ảnh đại diện')
                                            ->saveUploadedFileUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file, \Filament\Forms\Components\BaseFileUpload $component, ?\App\Models\User $record) {
                                                $mediaService = app(\App\Services\Media\CloudinaryMediaService::class);
                                                $stableKey = $mediaService->resolveStableUploadKey($record, $component->getLivewire());
                                                $oldId = $record?->avatar_public_id;
                                                $result = $mediaService->uploadUserAvatar($file->getRealPath(), $stableKey);
                                                if (!$result) {
                                                    throw new \Exception('Tải ảnh lên Cloudinary thất bại');
                                                }
                                                $mediaService->purgeIfReplaced($oldId, $result['public_id'], 'image');

                                                return $mediaService->ensureStandardPath(
                                                    $result['public_id'],
                                                    \App\Support\Media\CloudinaryFolder::UserAvatar,
                                                    $stableKey,
                                                    'image'
                                                );
                                            })
                                            ->deleteUploadedFileUsing(function (?string $file): void {
                                                if (! empty($file)) {
                                                    app(\App\Services\Media\CloudinaryMediaService::class)->purgeAsset($file, 'image');
                                                }
                                            })
                                            ->getUploadedFileUsing(function (string $file) {
                                                if (empty($file)) return null;
                                                $mediaService = app(\App\Services\Media\CloudinaryMediaService::class);
                                                $file = $mediaService->dedupeFolderPrefix($file);
                                                $url = $mediaService
                                                    ->generateOptimizedUrl($file, 'image', null, [
                                                        'crop'    => 'thumb',
                                                        'gravity' => 'face',
                                                        'width'   => 200,
                                                        'height'  => 200
                                                    ]);
                                                return [
                                                    'name' => $file,
                                                    'size' => 0,
                                                    'type' => 'image/*',
                                                    'url' => $url,
                                                ];
                                            }),
                                    ])
                                    ->columnSpan(1),

                                Grid::make(2)
                                    ->schema([
                                        TextInput::make('name')
                                            ->required()
                                            ->validationMessages(['required' => 'Họ tên không được để trống.'])
                                            ->label('Họ tên'),
                                        TextInput::make('username')
                                            ->required()
                                            ->unique(ignoreRecord: true)
                                            ->maxLength(50)
                                            ->validationMessages([
                                                'required' => 'Username không được để trống.',
                                                'unique' => 'Username đã được sử dụng.',
                                            ])
                                            ->label('Username'),
                                        TextInput::make('email')
                                            ->email()
                                            ->required()
                                            ->unique(ignoreRecord: true)
                                            ->validationMessages([
                                                'required' => 'Email không được để trống.',
                                                'email' => 'Email không đúng định dạng.',
                                                'unique' => 'Email đã được sử dụng.',
                                            ])
                                            ->label('Email'),
                                        TextInput::make('password')
                                            ->password()
                                            ->required(fn ($livewire) => $livewire instanceof Pages\CreateUser)
                                            ->dehydrated(fn ($state) => filled($state))
                                            ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                                            ->label('Mật khẩu')
                                            ->columnSpanFull()
                                            ->visible(fn ($livewire) => $livewire instanceof Pages\CreateUser),
                                        Select::make('roles')
                                            ->relationship(
                                                'roles',
                                                'name',
                                                modifyQueryUsing: fn ($query, $livewire) => $livewire instanceof Pages\CreateUser
                                                    ? $query->whereIn('name', ['admin', 'mod', 'user'])
                                                    : $query,
                                            )
                                            ->getOptionLabelFromRecordUsing(fn ($record) => match ($record->name) {
                                                'admin' => 'Quản trị viên',
                                                'mod' => 'Cộng tác viên',
                                                'user' => 'Học viên',
                                                default => $record->name,
                                            })
                                            ->preload()
                                            ->required()
                                            ->validationMessages(['required' => 'Vai trò không được để trống.'])
                                            ->live()
                                            ->label('Vai trò'),
                                        Select::make('status')
                                            ->options([
                                                'active' => 'Hoạt động',
                                                'locked' => 'Bị khóa',
                                                'deleted' => 'Đã xóa',
                                            ])
                                            ->disabled()
                                            ->dehydrated()
                                            ->label('Trạng thái')
                                            ->visible(fn ($livewire) => static::isUserDetailPage($livewire)),
                                        TextInput::make('phone')
                                            ->tel()
                                            ->label('Số điện thoại')
                                            ->visible(fn ($livewire, ?User $record) => static::showContactProfileFields($livewire, $record)),
                                        DatePicker::make('birth_date')
                                            ->label('Ngày sinh')
                                            ->visible(fn ($livewire, ?User $record) => static::showContactProfileFields($livewire, $record)),
                                        Select::make('gender')
                                            ->options(['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'])
                                            ->label('Giới tính')
                                            ->visible(fn ($livewire, ?User $record) => static::showContactProfileFields($livewire, $record)),
                                    ])
                                    ->columnSpan(2),
                            ]),
                    ]),

                Section::make('Phân quyền Mod')
                    ->description('Chọn từng quyền chi tiết: xem, tạo, sửa, xóa theo từng module.')
                    ->extraAttributes(['class' => 'cms-user-mod-perms'])
                    ->visible(fn (Get $get, ?User $record) => static::showModPermissionsSection($get, $record))
                    ->schema([
                        Placeholder::make('permissions_view')
                            ->hiddenLabel()
                            ->visible(fn ($livewire, Get $get, ?User $record) => static::isViewUserPage($livewire) && static::showModPermissionsSection($get, $record))
                            ->content(fn (?User $record) => static::modPermissionsHtml($record))
                            ->columnSpanFull(),
                        CheckboxList::make('permissions')
                            ->relationship(
                                'permissions',
                                'name',
                                modifyQueryUsing: function ($query) {
                                    $service = app(CmsPermissionService::class);
                                    $modAllowedSuffixes = ['_audios', '_playlists', '_cloze_exercises', '_comments'];

                                    return $query->whereIn('name', $service->allPermissionNames())
                                        ->where(function ($q) use ($modAllowedSuffixes) {
                                            foreach ($modAllowedSuffixes as $suffix) {
                                                $q->orWhere('name', 'like', '%' . $suffix);
                                            }
                                        });
                                },
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn (Permission $record): string => app(CmsPermissionService::class)->labelFor($record->name),
                            )
                            ->getOptionDescriptionFromRecordUsing(
                                fn (Permission $record): ?string => app(CmsPermissionService::class)->definitions()[$record->name]['description'] ?? null,
                            )
                            ->label('Quyền được phép')
                            ->columns(2)
                            ->searchable()
                            ->visible(fn ($livewire) => ! static::isViewUserPage($livewire))
                            ->columnSpanFull(),
                    ]),

                Section::make('Thống kê học tập & Hoạt động')
                    ->description('Chỉ áp dụng cho tài khoản học viên (role user).')
                    ->visible(fn ($livewire, ?User $record) => static::isViewUserPage($livewire) && static::showLearnerActivitySection($livewire, $record))
                    ->schema([
                        Placeholder::make('learning_dashboard')
                            ->hiddenLabel()
                            ->columnSpanFull()
                            ->content(function ($record) {
                                if (! $record) {
                                    return '';
                                }

                                $cacheSeconds = (int) config('cms_performance.user_dashboard_cache_seconds', 300);
                                $cacheKey = CmsUserDashboardCache::key($record->id);

                                if ($cacheSeconds > 0) {
                                    $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
                                    if (is_string($cached)) {
                                        return new \Illuminate\Support\HtmlString($cached);
                                    }
                                }


                                $streak = app(\App\Services\Streak\StreakService::class)
                                    ->getStreak($record->id, config('app.timezone'));
                                $currentStreak = $streak->current_streak ?? 0;
                                $longestStreak = $streak->longest_streak ?? 0;
                                $lastActivity = $streak->last_activity_at ? $streak->last_activity_at->format('d/m/Y H:i') : 'Chưa có';

                                $playlistCount = $record->playlists_count ?? $record->playlists()->count();
                                $favoriteCount = $record->favorite_audios_count ?? $record->favoriteAudios()->count();
                                $clozeAttemptsCount = $record->cloze_attempts_count ?? $record->clozeAttempts()->count();
                                $clozeSubmittedCount = $record->cloze_submitted_count
                                    ?? $record->clozeAttempts()->distinct('cloze_exercise_id')->count('cloze_exercise_id');
                                $audioProgressCount = $record->audio_progress_count ?? $record->audioProgress()->count();
                                $clozeActivityService = app(AudioClozeActivityService::class);
                                $clozeDraftCount = $clozeActivityService->countDraftsForUser($record->id);

                                $avgAccuracy = $record->clozeAttempts()->whereNotNull('completed_at')->avg('accuracy_score');
                                $accOverall = $avgAccuracy !== null
                                    ? number_format((float) $avgAccuracy, 1) . '%'
                                    : '—';
                                $accOverallClass = match (true) {
                                    $avgAccuracy === null => 'cms-text-muted',
                                    $avgAccuracy >= 80 => 'cms-text-success',
                                    $avgAccuracy >= 50 => 'cms-text-warning',
                                    default => 'cms-text-danger',
                                };


                                $playlists = $record->playlists()->latest()->limit(
                                    (int) config('cms_performance.user_dashboard_playlist_limit', 20)
                                )->get();
                                $playlistsHtml = '';
                                if ($playlists->isEmpty()) {
                                    $playlistsHtml = '<tr class="cms-table__empty"><td colspan="6">Chưa có playlist nào được tạo</td></tr>';
                                } else {
                                    foreach ($playlists as $pl) {
                                        $cover = e($pl->cover_url ?: 'https://res.cloudinary.com/demo/image/upload/d_avatar.png/w_100,h_100,c_thumb,g_face/avatar.png');
                                        $visibility = $pl->is_public ? '<span class="cms-badge cms-badge--public">Công khai</span>' : '<span class="cms-badge cms-badge--private">Riêng tư</span>';
                                        $durationMin = floor(($pl->total_duration ?? 0) / 60);
                                        $durationSec = ($pl->total_duration ?? 0) % 60;
                                        $durationStr = sprintf('%02d:%02d', $durationMin, $durationSec);
                                        $createdStr = $pl->created_at ? $pl->created_at->format('d/m/Y') : '-';

                                        $playlistsHtml .= "
                                            <tr>
                                                <td><img src='{$cover}' class='cms-cover' alt='' /></td>
                                                <td class='cms-table__title'>" . e($pl->name) . "</td>
                                                <td>{$visibility}</td>
                                                <td class='cms-table__strong'>" . ($pl->total_audios ?? 0) . " bài học</td>
                                                <td class='cms-table__strong'>{$durationStr}</td>
                                                <td class='cms-table__muted'>{$createdStr}</td>
                                            </tr>
                                        ";
                                    }
                                }


                                $attempts = $record->clozeAttempts()->with('exercise.audio')->latest()->limit(15)->get();
                                $attemptsHtml = '';
                                $clozeReturnUrl = UserResource::getUrl('view', ['record' => $record]);
                                if ($attempts->isEmpty()) {
                                    $attemptsHtml = '<div class="cms-empty cms-empty--dashed">Chưa có lịch sử làm bài tập</div>';
                                } else {
                                    $attemptsHtml = '<div class="cms-media-grid">';
                                    foreach ($attempts as $att) {
                                        $audio = $att->exercise?->audio;
                                        $audioTitle = $audio?->title ?? 'Bài tập đã bị xóa';
                                        $thumbnail = e(CmsEntityUrls::audioThumbnailUrl($audio) ?? CmsEntityUrls::audioThumbnailPlaceholder());
                                        $attemptUrl = e(CmsEntityUrls::clozeAttempt($att, $clozeReturnUrl) ?? '#');

                                        $levelBadge = $att->level === 'hard'
                                            ? '<span class="cms-badge cms-badge--danger">Khó</span>'
                                            : '<span class="cms-badge cms-badge--warning">Dễ</span>';
                                        $accuracy = number_format($att->accuracy_score ?? 0, 1);
                                        $accuracyValue = (float) ($att->accuracy_score ?? 0);
                                        $scoreTone = $accuracyValue >= 80 ? 'success' : ($accuracyValue >= 50 ? 'warning' : 'danger');
                                        $correctCount = $att->correct_words;
                                        $totalCount = $att->total_words;
                                        $completedStr = $att->completed_at ? $att->completed_at->format('d/m/Y H:i') : ($att->created_at ? $att->created_at->format('d/m/Y H:i') : '-');

                                        $attemptsHtml .= "
                                            <a href='{$attemptUrl}' target='_blank' rel='noopener noreferrer' class='cms-media-card cms-media-card--activity cms-media-card--completed' title='Xem chi tiết bài làm'>
                                                <img src='{$thumbnail}' class='cms-cover cms-cover--lg' alt='' loading='lazy' />
                                                <div class='cms-media-card__body'>
                                                    <div class='cms-media-card__title'>" . e($audioTitle) . "</div>
                                                    <div class='cms-media-card__badges'>{$levelBadge}<span class='cms-badge cms-badge--success'>Hoàn thành</span></div>
                                                    <div class='cms-media-card__meta'>{$correctCount}/{$totalCount} ô đúng · {$completedStr}</div>
                                                </div>
                                                <div class='cms-media-card__aside'>
                                                    <span class='cms-media-card__score cms-media-card__score--{$scoreTone}'>{$accuracy}%</span>
                                                    <svg class='cms-media-card__chevron' fill='none' stroke='currentColor' viewBox='0 0 24 24' stroke-width='2' aria-hidden='true'><path stroke-linecap='round' stroke-linejoin='round' d='M8.25 4.5l7.5 7.5-7.5 7.5'/></svg>
                                                </div>
                                            </a>
                                        ";
                                    }
                                    $attemptsHtml .= '</div>';
                                }


                                $favorites = $record->favoriteAudios()->latest()->limit(15)->get();
                                $favoritesHtml = '';
                                if ($favorites->isEmpty()) {
                                    $favoritesHtml = '<div class="cms-empty cms-empty--dashed">Chưa có audio yêu thích nào</div>';
                                } else {
                                    $favoritesHtml = '<div class="cms-media-grid">';
                                    foreach ($favorites as $fav) {
                                        $thumbnail = e($fav->thumbnail_url ?: 'https://res.cloudinary.com/demo/image/upload/d_avatar.png/w_100,h_100,c_thumb,g_face/avatar.png');
                                        $favoriteUrl = e(CmsEntityUrls::audio($fav->id));
                                        $durationMin = floor(($fav->duration ?? 0) / 60);
                                        $durationSec = ($fav->duration ?? 0) % 60;
                                        $durationStr = sprintf('%02d:%02d', $durationMin, $durationSec);

                                        $favoritesHtml .= "
                                            <a href='{$favoriteUrl}' target='_blank' rel='noopener noreferrer' class='cms-media-card'>
                                                <img src='{$thumbnail}' class='cms-cover cms-cover--lg' alt='' loading='lazy' />
                                                <div class='cms-media-card__body'>
                                                    <div class='cms-media-card__title'>" . e($fav->title) . "</div>
                                                    <div class='cms-media-card__meta'>
                                                        <svg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2' stroke='currentColor'><path stroke-linecap='round' stroke-linejoin='round' d='M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z' /></svg>
                                                        {$durationStr}
                                                    </div>
                                                </div>
                                                <div class='cms-media-card__heart'>
                                                    <svg xmlns='http://www.w3.org/2000/svg' fill='currentColor' viewBox='0 0 24 24'><path d='M11.645 20.91l-.007-.003-.003-.001a11.54 11.54 0 0 1-3.3-2.18C5.239 15.634 3.5 12.636 3.5 9.17 3.5 5.624 6.275 2.75 9.75 2.75c1.54 0 3.03.553 4.2 1.56 1.17-1.007 2.66-1.56 4.2-1.56 3.475 0 6.25 2.874 6.25 6.42 0 3.466-1.739 6.464-4.835 9.56a11.54 11.54 0 0 1-3.3 2.18l-.004.001-.007.003-.012.005-.008-.004-.01-.004z' /></svg>
                                                </div>
                                            </a>
                                        ";
                                    }
                                    $favoritesHtml .= '</div>';
                                }


                                $progressList = $record->audioProgress()->with('audio')->latest()->limit(15)->get();
                                $progressHtml = '';
                                if ($progressList->isEmpty()) {
                                    $progressHtml = '<tr class="cms-table__empty"><td colspan="3">Chưa có lịch sử phát Audio</td></tr>';
                                } else {
                                    foreach ($progressList as $prog) {
                                        $audioTitle = $prog->audio?->title ?? 'Bài nghe đã bị xóa';
                                        $audioId = $prog->audio_id;
                                        $audioUrl = $audioId ? CmsEntityUrls::audio($audioId) : '#';
                                        $titleHtml = $audioId
                                            ? "<a href='{$audioUrl}' target='_blank' class='cms-link'>" . e($audioTitle) . "</a>"
                                            : e($audioTitle);

                                        $posMin = floor(($prog->last_position_ms ?? 0) / 60000);
                                        $posSec = floor((($prog->last_position_ms ?? 0) % 60000) / 1000);
                                        $positionStr = sprintf('%02d:%02d', $posMin, $posSec);
                                        $updatedStr = $prog->updated_at ? $prog->updated_at->format('d/m/Y H:i') : '-';

                                        $progressHtml .= "
                                            <tr>
                                                <td class='cms-table__title'>{$titleHtml}</td>
                                                <td class='cms-table__strong'>Dừng ở {$positionStr}</td>
                                                <td class='cms-table__muted'>{$updatedStr}</td>
                                            </tr>
                                        ";
                                    }
                                }


                                $drafts = $clozeActivityService->draftsForUser($record->id, 15);
                                $draftsHtml = '';
                                if ($drafts->isEmpty()) {
                                    $draftsHtml = '<div class="cms-empty cms-empty--dashed">Không có bài tập nào đang làm dở</div>';
                                } else {
                                    $draftsHtml = '<div class="cms-media-grid">';
                                    foreach ($drafts as $dr) {
                                        $audio = $dr->exercise?->audio;
                                        $audioTitle = $audio?->title ?? 'Bài tập đã bị xóa';
                                        $thumbnail = e(CmsEntityUrls::audioThumbnailUrl($audio) ?? CmsEntityUrls::audioThumbnailPlaceholder());
                                        $draftUrl = e(CmsEntityUrls::clozeDraft($dr, $clozeReturnUrl) ?? '#');
                                        $blankIndex = ($dr->current_blank_index ?? 0) + 1;
                                        $startedStr = $dr->started_at ? $dr->started_at->format('d/m/Y H:i') : '-';
                                        $lastUpdatedStr = $dr->updated_at ? $dr->updated_at->format('d/m/Y H:i') : '-';
                                        $levelBadge = ($dr->level ?? 'easy') === 'hard'
                                            ? '<span class="cms-badge cms-badge--danger">Khó</span>'
                                            : '<span class="cms-badge cms-badge--warning">Dễ</span>';

                                        $draftsHtml .= "
                                            <a href='{$draftUrl}' target='_blank' rel='noopener noreferrer' class='cms-media-card cms-media-card--activity cms-media-card--draft' title='Xem chi tiết bài làm dở'>
                                                <img src='{$thumbnail}' class='cms-cover cms-cover--lg' alt='' loading='lazy' />
                                                <div class='cms-media-card__body'>
                                                    <div class='cms-media-card__title'>" . e($audioTitle) . "</div>
                                                    <div class='cms-media-card__badges'>{$levelBadge}<span class='cms-badge cms-badge--info'>Đang làm dở</span></div>
                                                    <div class='cms-media-card__meta'>Đến ô {$blankIndex} · Cập nhật {$lastUpdatedStr}</div>
                                                </div>
                                                <div class='cms-media-card__aside'>
                                                    <span class='cms-media-card__score cms-media-card__score--info'>{$blankIndex}</span>
                                                    <svg class='cms-media-card__chevron' fill='none' stroke='currentColor' viewBox='0 0 24 24' stroke-width='2' aria-hidden='true'><path stroke-linecap='round' stroke-linejoin='round' d='M8.25 4.5l7.5 7.5-7.5 7.5'/></svg>
                                                </div>
                                            </a>
                                        ";
                                    }
                                    $draftsHtml .= '</div>';
                                }

                                $html = "
                                    <div class='cms-tabs cms-tabs--lg'>
                                        <input type='radio' name='learning_dashboard_tabs' id='tab-radio-stats' checked class='cms-tab-input' />
                                        <input type='radio' name='learning_dashboard_tabs' id='tab-radio-playlists' class='cms-tab-input' />
                                        <input type='radio' name='learning_dashboard_tabs' id='tab-radio-attempts' class='cms-tab-input' />
                                        <input type='radio' name='learning_dashboard_tabs' id='tab-radio-favorites' class='cms-tab-input' />
                                        <input type='radio' name='learning_dashboard_tabs' id='tab-radio-progress' class='cms-tab-input' />
                                        <input type='radio' name='learning_dashboard_tabs' id='tab-radio-drafts' class='cms-tab-input' />

                                        <div class='cms-tab-headers'>
                                            <label for='tab-radio-stats' class='cms-tab-header'>⚡ Chỉ số học tập</label>
                                            <label for='tab-radio-playlists' class='cms-tab-header'>🗂️ Playlist đã tạo ({$playlistCount})</label>
                                            <label for='tab-radio-attempts' class='cms-tab-header'>✍️ Lịch sử làm bài ({$clozeAttemptsCount})</label>
                                            <label for='tab-radio-favorites' class='cms-tab-header'>💖 Audio đã thích ({$favoriteCount})</label>
                                            <label for='tab-radio-progress' class='cms-tab-header'>🎧 Lịch sử nghe ({$audioProgressCount})</label>
                                            <label for='tab-radio-drafts' class='cms-tab-header'>⏳ Bài đang làm dở ({$clozeDraftCount})</label>
                                        </div>

                                        <div id='tab-content-stats' class='cms-tab-content'>
                                            <div class='cms-kpi-grid'>
                                                <div class='cms-kpi-card cms-kpi-card--orange'>
                                                    <div class='cms-kpi-card__icon'>
                                                        <svg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2.5' stroke='currentColor'><path stroke-linecap='round' stroke-linejoin='round' d='M15.362 5.214A8.252 8.252 0 0 1 12 21 8.25 8.25 0 0 1 6.038 7.047 8.287 8.287 0 0 0 9 9.601a8.983 8.983 0 0 1 3.361-6.867 8.21 8.21 0 0 0 3 2.48Z' /><path stroke-linecap='round' stroke-linejoin='round' d='M12 18a3.75 3.75 0 0 0 .495-7.467 5.99 5.99 0 0 0-1.925 3.546 5.974 5.974 0 0 1-2.133-1A3.75 3.75 0 0 0 12 18Z' /></svg>
                                                    </div>
                                                    <div>
                                                        <div class='cms-kpi-card__label'>Chuỗi ngày học hiện tại</div>
                                                        <div class='cms-kpi-card__value'>{$currentStreak} ngày</div>
                                                    </div>
                                                </div>
                                                <div class='cms-kpi-card cms-kpi-card--yellow'>
                                                    <div class='cms-kpi-card__icon'>
                                                        <svg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2.5' stroke='currentColor'><path stroke-linecap='round' stroke-linejoin='round' d='M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.303-1.2-.825-1.5l-2.24-1.3c-.39-.225-.39-.775 0-1l2.24-1.3c.522-.3.825-.879.825-1.5V5.625M12 3v1.5m0 9v.375m3-6v.375m-6-.375v.375' /></svg>
                                                    </div>
                                                    <div>
                                                        <div class='cms-kpi-card__label'>Kỷ lục chuỗi ngày</div>
                                                        <div class='cms-kpi-card__value'>{$longestStreak} ngày</div>
                                                    </div>
                                                </div>
                                                <div class='cms-kpi-card cms-kpi-card--emerald'>
                                                    <div class='cms-kpi-card__icon'>
                                                        <svg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2.5' stroke='currentColor'><path stroke-linecap='round' stroke-linejoin='round' d='M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z' /></svg>
                                                    </div>
                                                    <div>
                                                        <div class='cms-kpi-card__label'>Độ Chính Xác Làm Bài</div>
                                                        <div class='cms-kpi-card__value {$accOverallClass}'>{$accOverall}</div>
                                                    </div>
                                                </div>
                                                <div class='cms-kpi-card cms-kpi-card--indigo'>
                                                    <div class='cms-kpi-card__icon'>
                                                        <svg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2.5' stroke='currentColor'><path stroke-linecap='round' stroke-linejoin='round' d='M9 9l10.5-3m0 0v15m0-15l-10.5 3m10.5-3V3m-10.5 6V21M3 21h18' /></svg>
                                                    </div>
                                                    <div>
                                                        <div class='cms-kpi-card__label'>Playlist đã tạo</div>
                                                        <div class='cms-kpi-card__value'>{$playlistCount}</div>
                                                    </div>
                                                </div>
                                                <div class='cms-kpi-card cms-kpi-card--pink'>
                                                    <div class='cms-kpi-card__icon'>
                                                        <svg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2.5' stroke='currentColor'><path stroke-linecap='round' stroke-linejoin='round' d='M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z' /></svg>
                                                    </div>
                                                    <div>
                                                        <div class='cms-kpi-card__label'>Bài nghe đã thích</div>
                                                        <div class='cms-kpi-card__value'>{$favoriteCount} bài</div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class='cms-summary-card'>
                                                <div class='cms-summary-card__title'>Tổng quan hoạt động</div>
                                                <div class='cms-summary-grid'>
                                                    <div>• Ngày hoạt động cuối: <strong>{$lastActivity}</strong></div>
                                                    <div>• Tổng lượt làm bài: <strong>{$clozeAttemptsCount} lượt</strong></div>
                                                    <div>• Bài tập đã nộp (distinct): <strong>{$clozeSubmittedCount} bài</strong></div>
                                                    <div>• Tổng số bài nghe đã mở: <strong>{$audioProgressCount} bài</strong></div>
                                                    <div>• Bài tập chưa hoàn thành: <strong>{$clozeDraftCount} bài</strong></div>
                                                </div>
                                            </div>
                                        </div>

                                        <div id='tab-content-playlists' class='cms-tab-content'>
                                            <div class='cms-table-wrap'>
                                                <table class='cms-table'>
                                                    <thead>
                                                        <tr>
                                                            <th>Ảnh bìa</th>
                                                            <th>Tên Playlist</th>
                                                            <th>Quyền riêng tư</th>
                                                            <th>Số bài học</th>
                                                            <th>Thời lượng</th>
                                                            <th>Ngày tạo</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {$playlistsHtml}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <div id='tab-content-attempts' class='cms-tab-content'>
                                            {$attemptsHtml}
                                        </div>

                                        <div id='tab-content-favorites' class='cms-tab-content'>
                                            {$favoritesHtml}
                                        </div>

                                        <div id='tab-content-progress' class='cms-tab-content'>
                                            <div class='cms-table-wrap'>
                                                <table class='cms-table'>
                                                    <thead>
                                                        <tr>
                                                            <th>Tên bài học</th>
                                                            <th>Vị trí dừng</th>
                                                            <th>Cập nhật cuối</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {$progressHtml}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <div id='tab-content-drafts' class='cms-tab-content'>
                                            {$draftsHtml}
                                        </div>
                                    </div>
                                ";

                                if ($cacheSeconds > 0) {
                                    \Illuminate\Support\Facades\Cache::put($cacheKey, $html, $cacheSeconds);
                                }

                                return new \Illuminate\Support\HtmlString($html);
                            })
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function isUserDetailPage($livewire): bool
    {
        return $livewire instanceof Pages\EditUser || $livewire instanceof Pages\ViewUser;
    }

    public static function isViewUserPage($livewire): bool
    {
        return $livewire instanceof Pages\ViewUser;
    }

    public static function showModPermissionsSection(Get $get, ?User $record): bool
    {
        if (! auth()->user()?->isAdmin()) {
            return false;
        }

        return static::formHasModRole($get, $record);
    }

    public static function showLearnerActivitySection($livewire, ?User $record = null): bool
    {
        $record = static::resolveDetailUserRecord($livewire, $record);

        if (! $record) {
            return false;
        }

        return static::isLearnerAccount($record);
    }

    public static function showLearnerProfileFields($livewire, ?User $record = null): bool
    {
        $record = static::resolveDetailUserRecord($livewire, $record);

        if (! $record) {
            return false;
        }

        return static::isLearnerAccount($record);
    }

    public static function showContactProfileFields($livewire, ?User $record = null): bool
    {
        return static::resolveDetailUserRecord($livewire, $record) instanceof User;
    }

    public static function resolveDetailUserRecord($livewire, ?User $record = null): ?User
    {
        if ($record instanceof User) {
            return $record;
        }

        if (! static::isUserDetailPage($livewire)) {
            return null;
        }

        if (method_exists($livewire, 'getRecord')) {
            $resolved = $livewire->getRecord();

            return $resolved instanceof User ? $resolved : null;
        }

        return null;
    }

    public static function isLearnerAccount(?User $record): bool
    {
        if (! $record) {
            return false;
        }

        return ! $record->isStaffAccount();
    }

    public static function formHasModRole(Get $get, ?User $record): bool
    {
        $selected = $get('roles');
        $selectedRoleIds = collect(is_array($selected) ? $selected : array_filter([$selected]))
            ->filter()
            ->values();

        if ($selectedRoleIds->isNotEmpty()) {
            return \App\Models\Role::query()
                ->whereIn('id', $selectedRoleIds->all())
                ->where('name', 'mod')
                ->exists();
        }

        return $record?->hasRole('mod') ?? false;
    }

    public static function roleBadgesHtml(?User $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('<span class="cms-text-muted">—</span>');
        }

        if ($record->roles->isEmpty()) {
            if (! $record->isStaffAccount()) {
                return new HtmlString('<span class="cms-badge cms-badge--success">Học viên</span>');
            }

            return new HtmlString('<span class="cms-text-muted">—</span>');
        }

        $labels = [
            'admin' => ['Quản trị', 'danger'],
            'mod'   => ['Mod', 'warning'],
            'user'  => ['Học viên', 'success'],
        ];

        $html = $record->roles->map(function ($role) use ($labels) {
            [$label, $tone] = $labels[$role->name] ?? [$role->name, 'info'];

            return '<span class="cms-badge cms-badge--' . e($tone) . '">' . e($label) . '</span>';
        })->implode(' ');

        return new HtmlString($html);
    }

    public static function userProfileSummaryHtml(?User $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('');
        }

        $avatar = e(CmsEntityUrls::userAvatarUrl($record));
        $name = e($record->name ?: '—');
        $username = $record->hasUsername()
            ? e('@' . $record->username)
            : '<span class="cms-text-muted">Chưa thiết lập username</span>';
        $email = e($record->email ?: '—');
        $roles = static::roleBadgesHtml($record);
        $status = static::statusBadgeHtml($record->status);
        $presence = static::presenceBadgeHtml($record);
        $authMethod = static::authMethodBadgeHtml($record);
        $onlineDot = $record->isPresenceOnline()
            ? "<span class='cms-user-profile__online-dot' aria-hidden='true'></span>"
            : '';
        $phone = e($record->phone ?: '—');
        $birthDate = filled($record->birth_date)
            ? e(\Illuminate\Support\Carbon::parse($record->birth_date)->format('d/m/Y'))
            : '—';
        $gender = e(static::genderLabel($record->gender));
        $registered = e($record->created_at?->format('d/m/Y H:i') ?? '—');
        $presenceDetail = $record->last_seen_at !== null
            ? '<p class="cms-user-profile__presence-detail">' . e($record->presenceDetailLabel()) . '</p>'
            : '';

        return new HtmlString("
            <div class='cms-user-profile'>
                <div class='cms-user-profile__hero'>
                    <div class='cms-user-profile__avatar-wrap'>
                        <img src='{$avatar}' class='cms-user-profile__avatar' alt='' loading='lazy' />
                        {$onlineDot}
                    </div>
                    <div class='cms-user-profile__identity'>
                        <h3 class='cms-user-profile__name'>{$name}</h3>
                        <p class='cms-user-profile__username'>{$username}</p>
                        <p class='cms-user-profile__email'>{$email}</p>
                        <div class='cms-user-profile__badges'>{$roles} {$status} {$presence} {$authMethod}</div>
                        {$presenceDetail}
                    </div>
                </div>
                <div class='cms-user-profile__details'>
                    <div class='cms-user-profile__detail'>
                        <span class='cms-user-profile__detail-label'>Số điện thoại</span>
                        <span class='cms-user-profile__detail-value'>{$phone}</span>
                    </div>
                    <div class='cms-user-profile__detail'>
                        <span class='cms-user-profile__detail-label'>Ngày sinh</span>
                        <span class='cms-user-profile__detail-value'>{$birthDate}</span>
                    </div>
                    <div class='cms-user-profile__detail'>
                        <span class='cms-user-profile__detail-label'>Giới tính</span>
                        <span class='cms-user-profile__detail-value'>{$gender}</span>
                    </div>
                    <div class='cms-user-profile__detail'>
                        <span class='cms-user-profile__detail-label'>Ngày đăng ký</span>
                        <span class='cms-user-profile__detail-value'>{$registered}</span>
                    </div>
                </div>
            </div>
        ");
    }

    public static function statusBadgeHtml(?string $status): HtmlString
    {
        $map = [
            'active'  => ['Hoạt động', 'success'],
            'locked'  => ['Bị khóa', 'danger'],
            'deleted' => ['Đã xóa', 'warning'],
        ];

        [$label, $tone] = $map[$status] ?? [$status ?? '—', 'info'];

        return new HtmlString('<span class="cms-badge cms-badge--' . e($tone) . '">' . e($label) . '</span>');
    }

    public static function authMethodBadgeHtml(?User $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('');
        }

        $tone = $record->usesGoogleAuth() ? 'info' : 'gray';
        $label = e($record->authMethodLabel());
        $title = e($record->authMethodDescription());

        return new HtmlString('<span class="cms-badge cms-badge--' . e($tone) . '" title="' . $title . '">' . $label . '</span>');
    }

    public static function presenceBadgeHtml(?User $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('');
        }

        $tone = match ($record->presenceState()) {
            'online' => 'success',
            'offline' => 'gray',
            default => 'warning',
        };

        return new HtmlString(
            '<span class="cms-badge cms-badge--' . e($tone) . ' cms-badge--presence">'
            . e($record->presenceLabel())
            . '</span>'
        );
    }

    public static function genderLabel(?string $gender): string
    {
        return match ($gender) {
            'male'   => 'Nam',
            'female' => 'Nữ',
            'other'  => 'Khác',
            default  => '—',
        };
    }

    public static function modPermissionsHtml(?User $record): HtmlString
    {
        if (! $record || $record->permissions->isEmpty()) {
            return new HtmlString('<div class="cms-empty cms-empty--dashed">Chưa gán quyền Mod</div>');
        }

        $service = app(CmsPermissionService::class);
        $items = $record->permissions
            ->map(fn (Permission $permission) => $service->labelFor($permission->name))
            ->sort()
            ->values()
            ->map(fn (string $label) => '<span class="cms-badge cms-badge--info">' . e($label) . '</span>')
            ->implode('');

        return new HtmlString('<div class="cms-user-mod-perms__badges">' . $items . '</div>');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withTrashed()
            ->with(['roles', 'authProviders']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (User $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                ImageColumn::make('avatar_public_id')
                    ->circular()
                    ->label('Ảnh')
                    ->getStateUsing(function ($record) {
                        if (!empty($record->avatar_public_id)) {
                            return app(\App\Services\Media\CloudinaryMediaService::class)
                                ->generateOptimizedUrl($record->avatar_public_id, 'image', null, [
                                    'crop'    => 'thumb',
                                    'gravity' => 'face',
                                    'width'   => 100,
                                    'height'  => 100
                                ]);
                        }

                        return null;
                    }),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->label('Họ tên'),
                TextColumn::make('username')
                    ->searchable()
                    ->sortable()
                    ->label('Username')
                    ->formatStateUsing(fn (?string $state): string => $state ? '@' . $state : '—'),
                TextColumn::make('email')
                    ->searchable()
                    ->label('Email'),
                TextColumn::make('auth_method')
                    ->label('Đăng nhập')
                    ->badge()
                    ->state(fn (User $record): string => $record->authMethodLabel())
                    ->color(fn (User $record): string => $record->usesGoogleAuth() ? 'info' : 'success')
                    ->icon(fn (User $record): string => $record->usesGoogleAuth()
                        ? 'heroicon-o-globe-alt'
                        : 'heroicon-o-envelope')
                    ->visible(fn ($livewire): bool => property_exists($livewire, 'activeTab')
                        && ($livewire->activeTab ?? 'staff') === 'learners'),
                TextColumn::make('roles.name')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'admin' => 'danger',
                        'mod' => 'warning',
                        'user' => 'success',
                        default => 'gray',
                    })
                    ->label('Vai trò'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'active' => 'Tài khoản: Hoạt động',
                        'locked' => 'Tài khoản: Bị khóa',
                        'deleted' => 'Tài khoản: Đã xóa',
                        default => $state ?? '—',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'active' => 'success',
                        'locked' => 'danger',
                        'deleted' => 'gray',
                        default => 'gray',
                    })
                    ->label('Trạng thái tài khoản'),
                TextColumn::make('presence')
                    ->label('Trực tuyến')
                    ->badge()
                    ->state(fn (User $record): string => $record->presenceLabel())
                    ->description(fn (User $record): ?string => $record->last_seen_at
                        ? $record->last_seen_at->locale('vi')->diffForHumans()
                        : null)
                    ->color(fn (User $record): string => match ($record->presenceState()) {
                        'online' => 'success',
                        'offline' => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')
                    ->dateTime('d/m/Y H:i')
                    ->label('Ngày đăng ký')
                    ->sortable(),
            ])
            ->filters([
                TrashedFilter::make()
                    ->label('Lọc theo xóa mềm'),
                SelectFilter::make('auth_method')
                    ->label('Đăng nhập')
                    ->options([
                        'google' => 'Đăng nhập bằng Google',
                        'email' => 'Đăng nhập bằng Email',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'google' => $query->googleAuth(),
                            'email' => $query->passwordAuth(),
                            default => $query,
                        };
                    }),
                SelectFilter::make('role')
                    ->options(['admin' => 'Quản trị viên', 'mod' => 'Mod', 'user' => 'Người dùng'])
                    ->label('Vai trò')
                    ->query(function ($query, array $data) {
                        $role = $data['value'] ?? null;

                        if (! filled($role)) {
                            return $query;
                        }

                        return $query->whereHas('roles', fn ($q) => $q->where('name', $role));
                    }),
                SelectFilter::make('status')
                    ->options([
                        'active' => 'Tài khoản: Hoạt động',
                        'locked' => 'Tài khoản: Bị khóa',
                        'deleted' => 'Tài khoản: Đã xóa',
                    ])
                    ->label('Trạng thái tài khoản'),
                SelectFilter::make('presence')
                    ->label('Trực tuyến')
                    ->options([
                        'online' => 'Đang online',
                        'offline' => 'Offline',
                        'never_seen' => 'Chưa từng mở app',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (! filled($value)) {
                            return $query;
                        }

                        $since = now()->subMinutes(max(1, (int) config('presence.online_window_minutes', 5)));

                        return match ($value) {
                            'online' => $query->where('last_seen_at', '>=', $since),
                            'offline' => $query->whereNotNull('last_seen_at')->where('last_seen_at', '<', $since),
                            'never_seen' => $query->whereNull('last_seen_at'),
                            default => $query,
                        };
                    }),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->action(function (\Illuminate\Support\Collection $records): void {
                            $protected = $records->filter(
                                fn (User $record) => $record->isProtectedFromManagement()
                            );

                            if ($protected->isNotEmpty()) {
                                Notification::make()
                                    ->title('Không thể xóa một số tài khoản')
                                    ->body('Bỏ chọn tài khoản Admin hoặc chính bạn trước khi xóa.')
                                    ->warning()
                                    ->send();
                            }

                            $records
                                ->reject(fn (User $record) => $record->isProtectedFromManagement())
                                ->each(function (User $record): void {
                                    $record->prepareForDeletion();
                                    $record->delete();
                                });
                        }),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [

        ];
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function canView($record): bool
    {
        return static::canViewAny();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'view' => Pages\ViewUser::route('/{record}'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
