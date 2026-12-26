<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Support\CmsActionConfirmations;
use App\Filament\Support\FilamentAvatarUpload;
use App\Filament\Support\ImageCropPreset;
use App\Support\Media\CloudinaryFolder;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Section;
use Filament\Panel;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Password;

class EditProfile extends BaseEditProfile
{
    protected static ?string $slug = 'profile/edit';

    protected static ?string $title = 'Sửa thông tin cá nhân';

    public static function getLabel(): string
    {
        return 'Sửa thông tin cá nhân';
    }

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'profile.edit';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Thông tin cá nhân')
                    ->schema([
                        Grid::make(3)->schema([
                            Grid::make(1)->schema([
                                ImageCropPreset::avatarEditor(
                                    FilamentAvatarUpload::configure(
                                        FileUpload::make('avatar_public_id')
                                            ->avatar()
                                            ->label('Ảnh đại diện')
                                    )
                                )
                                    ->extraInputAttributes(['accept' => 'image/*'])
                                    ->rules(['nullable', 'mimes:jpg,jpeg,png,gif,webp,heic,avif'])
                                    ->saveUploadedFileUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file) {
                                        $userId = auth()->id();
                                        if (! $userId) {
                                            throw new \Exception('Phiên đăng nhập không hợp lệ.');
                                        }

                                        $media = app(\App\Services\Media\CloudinaryMediaService::class);
                                        $stableKey = (string) $userId;
                                        $oldId = auth()->user()?->avatar_public_id;
                                        $result = $media->uploadUserAvatar($file->getRealPath(), $stableKey);

                                        if (! $result) {
                                            throw new \Exception('Tải ảnh lên Cloudinary thất bại');
                                        }

                                        $media->purgeIfReplaced($oldId, $result['public_id'], 'image');

                                        return $media->ensureStandardPath(
                                            $result['public_id'],
                                            CloudinaryFolder::UserAvatar,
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
                                        if (empty($file)) {
                                            return null;
                                        }

                                        $file = app(\App\Services\Media\CloudinaryMediaService::class)
                                            ->dedupeFolderPrefix($file);

                                        $url = app(\App\Services\Media\CloudinaryMediaService::class)
                                            ->generateOptimizedUrl($file, 'image', null, [
                                                'crop' => 'thumb',
                                                'gravity' => 'face',
                                                'width' => 200,
                                                'height' => 200,
                                            ]);

                                        return [
                                            'name' => $file,
                                            'size' => 0,
                                            'type' => 'image/*',
                                            'url' => $url,
                                        ];
                                    }),
                            ])->columnSpan(1),

                            Grid::make(2)->schema([
                                $this->getNameFormComponent()->label('Họ tên'),
                                $this->getEmailFormComponent()->label('Email'),
                                TextInput::make('phone')
                                    ->label('Số điện thoại')
                                    ->tel()
                                    ->maxLength(20),
                                DatePicker::make('birth_date')
                                    ->label('Ngày sinh'),
                                Select::make('gender')
                                    ->label('Giới tính')
                                    ->options([
                                        'male' => 'Nam',
                                        'female' => 'Nữ',
                                        'other' => 'Khác',
                                    ]),
                            ])->columnSpan(2),
                        ]),
                    ]),
            ]);
    }


    protected function getHeaderActions(): array
    {
        return [
            Action::make('back_to_profile')
                ->label('Quay lại thông tin cá nhân')
                ->color('gray')
                ->icon('heroicon-m-arrow-left')
                ->action(fn () => $this->redirect(ViewProfile::getUrl())),
            $this->getChangePasswordAction(),
        ];
    }

    protected function getChangePasswordAction(): Action
    {
        return Action::make('change_password')
            ->label('Đổi mật khẩu')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->modalHeading('Đổi mật khẩu')
            ->modalDescription('Nhập mật khẩu hiện tại và mật khẩu mới để cập nhật.')
            ->modalSubmitActionLabel('Cập nhật mật khẩu')
            ->modalCancelActionLabel(CmsActionConfirmations::CANCEL_LABEL)
            ->form([
                TextInput::make('current_password')
                    ->label('Mật khẩu hiện tại')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->required()
                    ->currentPassword(guard: Filament::getAuthGuard()),
                TextInput::make('password')
                    ->label('Mật khẩu mới')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->required()
                    ->rule(Password::default())
                    ->same('password_confirmation'),
                TextInput::make('password_confirmation')
                    ->label('Xác nhận mật khẩu mới')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->required()
                    ->dehydrated(false),
            ])
            ->action(function (array $data): void {
                $user = $this->getUser();
                $user->update(['password' => $data['password']]);

                if (request()->hasSession()) {
                    request()->session()->put([
                        'password_hash_' . Filament::getAuthGuard() => $user->getAuthPassword(),
                    ]);
                }

                Notification::make()
                    ->title('Đã cập nhật mật khẩu')
                    ->success()
                    ->send();
            });
    }


    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = parent::mutateFormDataBeforeSave($data);

        return FilamentAvatarUpload::preserveExistingOnSave(
            Arr::only($data, ['name', 'email', 'phone', 'birth_date', 'gender', 'avatar_public_id']),
        );
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Lưu thay đổi');
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')
            ->label(CmsActionConfirmations::CANCEL_LABEL)
            ->action(fn () => $this->redirect(ViewProfile::getUrl()))
            ->color('gray');
    }

    protected function getRedirectUrl(): ?string
    {
        return ViewProfile::getUrl();
    }

    protected function afterSave(): void
    {
        auth()->setUser($this->getUser()->fresh());
    }
}
