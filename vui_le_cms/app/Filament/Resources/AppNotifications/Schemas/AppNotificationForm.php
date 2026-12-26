<?php

namespace App\Filament\Resources\AppNotifications\Schemas;

use App\Models\AppNotification;
use App\Models\User;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class AppNotificationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Grid::make(3)->schema([
                    Group::make([
                        Section::make('Nội dung thông báo')
                            ->schema([
                                Placeholder::make('edit_notice')
                                    ->label('')
                                    ->html()
                                    ->visibleOn('edit')
                                    ->content(new HtmlString(
                                        '<div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-100">'
                                        . 'Chỉnh sửa tiêu đề/nội dung <strong>không gửi lại</strong> cho người dùng đã nhận. Thay đổi chỉ lưu trên bản ghi CMS.'
                                        . '</div>'
                                    ))
                                    ->columnSpanFull(),

                                TextInput::make('title')
                                    ->label('Tiêu đề thông báo')
                                    ->placeholder('Nhập tiêu đề thông báo...')
                                    ->required(),

                                Grid::make(2)->schema([
                                    Select::make('type')
                                        ->label('Loại thông báo')
                                        ->options([
                                            'info' => 'Thông tin (Info)',
                                            'success' => 'Thành công (Success)',
                                            'warning' => 'Cảnh báo (Warning)',
                                            'error' => 'Lỗi (Error)',
                                        ])
                                        ->default('info')
                                        ->required(),

                                    TextInput::make('target_url')
                                        ->label('Đường dẫn liên kết (URL)')
                                        ->placeholder('audio://uuid hoặc https://...')
                                        ->nullable()
                                        ->rules([
                                            'nullable',
                                            'regex:/^(https?:\/\/|audio:\/\/|playlist:\/\/).+/',
                                        ])
                                        ->validationMessages([
                                            'regex' => 'URL phải bắt đầu bằng https://, http://, audio:// hoặc playlist://.',
                                        ]),
                                ]),

                                Textarea::make('content')
                                    ->label('Nội dung chi tiết')
                                    ->placeholder('Nhập nội dung thông báo hiển thị cho người dùng...')
                                    ->rows(6)
                                    ->required(),
                            ]),

                        Section::make('Người nhận')
                            ->schema([
                                Radio::make('audience')
                                    ->label('Gửi tới')
                                    ->options([
                                        AppNotification::AUDIENCE_ALL => 'Tất cả người dùng đang hoạt động',
                                        AppNotification::AUDIENCE_USERS => 'Chọn user cụ thể',
                                    ])
                                    ->default(AppNotification::AUDIENCE_ALL)
                                    ->live()
                                    ->required()
                                    ->hiddenOn('edit'),

                                Select::make('recipient_user_ids')
                                    ->label('Tìm và chọn người nhận')
                                    ->multiple()
                                    ->searchable()
                                    ->searchPrompt('Gõ tên, email hoặc SĐT...')
                                    ->noSearchResultsMessage('Không tìm thấy user phù hợp')
                                    ->placeholder('Bắt đầu gõ để tìm user...')
                                    ->helperText('Mỗi dòng hiển thị: Tên · Email · SĐT. Có thể chọn nhiều user.')
                                    ->getSearchResultsUsing(
                                        fn (?string $search): array => User::notificationRecipientOptions($search, 50)
                                    )
                                    ->getOptionLabelsUsing(
                                        fn (array $values): array => User::notificationRecipientLabelsFor($values)
                                    )
                                    ->visible(fn (Get $get) => $get('audience') === AppNotification::AUDIENCE_USERS)
                                    ->required(fn (Get $get) => $get('audience') === AppNotification::AUDIENCE_USERS)
                                    ->live()
                                    ->hiddenOn('edit')
                                    ->columnSpanFull(),

                                Placeholder::make('selected_recipients_preview')
                                    ->label(fn (Get $get) => 'Đã chọn (' . count($get('recipient_user_ids') ?? []) . ' user)')
                                    ->content(fn (Get $get) => new HtmlString(
                                        self::formatRecipientListHtml($get('recipient_user_ids') ?? [])
                                    ))
                                    ->visible(fn (Get $get) => $get('audience') === AppNotification::AUDIENCE_USERS
                                        && count($get('recipient_user_ids') ?? []) > 0)
                                    ->hiddenOn('edit')
                                    ->columnSpanFull(),

                                Placeholder::make('audience_summary')
                                    ->label('Phạm vi gửi')
                                    ->content(fn (?AppNotification $record) => $record?->audienceLabel() ?? '—')
                                    ->visibleOn('edit'),

                                Placeholder::make('recipient_summary')
                                    ->label('Danh sách người nhận')
                                    ->content(function (?AppNotification $record) {
                                        if (!$record || $record->audience !== AppNotification::AUDIENCE_USERS) {
                                            return '—';
                                        }

                                        return new HtmlString(
                                            self::formatRecipientListHtml($record->recipient_user_ids ?? [])
                                        );
                                    })
                                    ->visibleOn('edit'),
                            ]),
                    ])->columnSpan(2),

                    Group::make([
                        Section::make('Hướng dẫn gửi tin')
                            ->schema([
                                Placeholder::make('distribution_help')
                                    ->label('')
                                    ->content(new HtmlString('
                                        <div class="space-y-4 text-sm text-gray-600 dark:text-gray-400 leading-relaxed">
                                            <p><strong>Phân phối:</strong></p>
                                            <ul class="list-disc pl-5 space-y-1">
                                                <li><strong>Tất cả user:</strong> gửi cho mọi tài khoản đang hoạt động.</li>
                                                <li><strong>User cụ thể:</strong> tìm theo tên, email hoặc SĐT rồi chọn từ danh sách.</li>
                                            </ul>
                                            <p>Thông báo được xử lý qua hàng đợi (Queue Job) để tránh nghẽn hệ thống.</p>
                                        </div>
                                    ')),
                            ]),
                    ])->columnSpan(1),
                ]),
            ]);
    }


    private static function formatRecipientListHtml(array $userIds): string
    {
        $userIds = array_values(array_filter($userIds, fn ($id) => is_string($id) && $id !== ''));

        if ($userIds === []) {
            return '<p class="text-sm text-gray-500">Chưa chọn người nhận.</p>';
        }

        $users = User::query()
            ->whereIn('id', $userIds)
            ->orderBy('name')
            ->get();

        $items = $users->map(function (User $user) {
            $meta = trim(implode(' · ', array_filter([
                $user->email,
                $user->phone,
            ])));

            return sprintf(
                '<li class="notif-recipient-item flex items-center gap-3 py-2 first:pt-0 last:pb-0">
                    %s
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium text-gray-900 dark:text-white">%s</span>
                        %s
                    </span>
                </li>',
                self::renderUserAvatarHtml($user),
                e($user->name ?: 'Không tên'),
                $meta !== ''
                    ? sprintf('<span class="block truncate text-xs text-gray-500">%s</span>', e($meta))
                    : ''
            );
        })->join('');

        $missing = count($userIds) - $users->count();
        if ($missing > 0) {
            $items .= sprintf(
                '<li class="py-2 text-xs text-amber-600 dark:text-amber-400">+%d user không tìm thấy hoặc không còn hoạt động</li>',
                $missing
            );
        }

        return '<ul class="divide-y divide-gray-100 dark:divide-gray-700">' . $items . '</ul>';
    }

    private static function renderUserAvatarHtml(User $user): string
    {
        $name = e($user->name ?: 'User');
        $url = $user->avatar_url;

        if (! empty($url)) {
            return sprintf(
                '<img src="%s" alt="%s" class="cms-avatar cms-avatar--md notif-recipient-avatar" loading="lazy" decoding="async" />',
                e($url),
                $name
            );
        }

        return sprintf(
            '<span class="cms-avatar cms-avatar--md notif-recipient-avatar inline-flex items-center justify-center text-sm font-bold text-white" style="background:%s">%s</span>',
            e($user->avatarFallbackColor()),
            e($user->initials())
        );
    }
}
