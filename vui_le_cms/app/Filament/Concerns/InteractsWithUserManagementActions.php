<?php

namespace App\Filament\Concerns;

use App\Models\User;
use Filament\Actions;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait InteractsWithUserManagementActions
{
    protected function getUserManagementActions(): array
    {
        return [
            $this->makeLockUserAction(),
            $this->makeUnlockUserAction(),
            $this->makeResetPasswordAction(),
            $this->makeResetStreakAction(),
        ];
    }

    protected function getUserManagementActionGroup(): ActionGroup
    {
        return ActionGroup::make($this->getUserManagementActions())
            ->label('Quản lý tài khoản')
            ->icon('heroicon-m-cog-6-tooth')
            ->color('gray')
            ->button();
    }

    protected function makeDeleteUserAction(): Actions\DeleteAction
    {
        return Actions\DeleteAction::make()
            ->visible(fn (): bool => ! $this->isProtectedUserAccount(silent: true))
            ->before(function (): void {
                $this->record->prepareForDeletion();
            });
    }

    protected function makeLockUserAction(): Actions\Action
    {
        return Actions\Action::make('lock_user')
            ->label('Khóa tài khoản')
            ->color('danger')
            ->icon('heroicon-o-lock-closed')
            ->requiresConfirmation()
            ->modalHeading('Khóa tài khoản người dùng')
            ->modalDescription('Người dùng sẽ không thể đăng nhập vào hệ thống.')
            ->modalSubmitActionLabel('Khóa tài khoản')
            ->action(function (): void {
                if ($this->isProtectedUserAccount()) {
                    return;
                }

                $this->record->lockAccount();

                Notification::make()
                    ->title('Đã khóa tài khoản')
                    ->success()
                    ->send();

                $this->redirect(static::getResource()::getUrl('view', ['record' => $this->record]));
            })
            ->visible(fn (): bool => $this->record->status === 'active' && ! $this->isProtectedUserAccount(silent: true));
    }

    protected function makeUnlockUserAction(): Actions\Action
    {
        return Actions\Action::make('unlock_user')
            ->label('Mở khóa tài khoản')
            ->color('success')
            ->icon('heroicon-o-lock-open')
            ->requiresConfirmation()
            ->modalHeading('Mở khóa tài khoản')
            ->modalDescription('Người dùng sẽ có thể đăng nhập bình thường.')
            ->modalSubmitActionLabel('Mở khóa')
            ->action(function (): void {
                if ($this->isProtectedUserAccount()) {
                    return;
                }

                $this->record->unlockAccount();

                Notification::make()
                    ->title('Đã mở khóa tài khoản')
                    ->success()
                    ->send();

                $this->redirect(static::getResource()::getUrl('view', ['record' => $this->record]));
            })
            ->visible(fn (): bool => $this->record->status === 'locked' && ! $this->isProtectedUserAccount(silent: true));
    }

    protected function makeResetPasswordAction(): Actions\Action
    {
        return Actions\Action::make('reset_password')
            ->label('Reset mật khẩu')
            ->color('warning')
            ->icon('heroicon-o-key')
            ->requiresConfirmation()
            ->modalHeading('Đặt lại mật khẩu')
            ->modalDescription('Hệ thống sinh mật khẩu ngẫu nhiên — chỉ hiển thị một lần, hãy ghi lại và chuyển cho người dùng.')
            ->modalSubmitActionLabel('Đặt lại mật khẩu')
            ->visible(fn (): bool => $this->record->usesPasswordAuth() && ! $this->isProtectedUserAccount(silent: true))
            ->action(function (): void {
                if ($this->isProtectedUserAccount()) {
                    return;
                }

                if (! $this->record->usesPasswordAuth()) {
                    Notification::make()
                        ->title('Không thể reset mật khẩu')
                        ->body('Tài khoản đăng nhập Google — user vào app bằng Google, không dùng mật khẩu email.')
                        ->warning()
                        ->send();

                    return;
                }

                $plainPassword = Str::password(12);
                $this->record->update([
                    'password' => Hash::make($plainPassword),
                ]);

                Notification::make()
                    ->title('Đặt lại mật khẩu thành công')
                    ->body('Mật khẩu mới: ' . $plainPassword)
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    protected function makeResetStreakAction(): Actions\Action
    {
        return Actions\Action::make('reset_streak')
            ->label('Reset streak')
            ->color('gray')
            ->icon('heroicon-o-fire')
            ->requiresConfirmation()
            ->modalHeading('Reset chuỗi ngày học')
            ->modalDescription('Đặt current_streak về 0. Kỷ lục longest_streak vẫn giữ nguyên.')
            ->modalSubmitActionLabel('Reset streak')
            ->visible(fn (): bool => $this->record->streak !== null && ! $this->record->isAdmin())
            ->action(function (): void {
                app(\App\Services\Streak\StreakService::class)->resetCurrentStreak($this->record->id);

                Notification::make()
                    ->title('Đã reset streak')
                    ->success()
                    ->send();

                $this->redirect(static::getResource()::getUrl('view', ['record' => $this->record]));
            });
    }

    protected function isProtectedUserAccount(bool $silent = false): bool
    {

        $record = $this->record;

        $protected = $record->isProtectedFromManagement();

        if ($protected && ! $silent) {
            Notification::make()
                ->title('Không thể thực hiện')
                ->body('Không thể khóa, xóa hoặc reset mật khẩu tài khoản Admin hoặc chính bạn.')
                ->warning()
                ->send();
        }

        return $protected;
    }
}
