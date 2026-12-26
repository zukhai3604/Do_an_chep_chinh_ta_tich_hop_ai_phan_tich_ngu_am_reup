<?php

namespace App\Filament\Resources\AppNotifications\Tables;

use App\Models\AppNotification;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AppNotificationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([

                TextColumn::make('audience')
                    ->label('Phạm vi')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        AppNotification::AUDIENCE_USERS => 'User cụ thể',
                        default => 'Tất cả',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        AppNotification::AUDIENCE_USERS => 'warning',
                        default => 'info',
                    }),
                TextColumn::make('title')
                    ->label('Tiêu đề')
                    ->searchable(),
                TextColumn::make('type')
                    ->label('Loại')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'info' => 'Thông tin',
                        'success' => 'Thành công',
                        'warning' => 'Cảnh báo',
                        'error' => 'Lỗi',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'info' => 'info',
                        'success' => 'success',
                        'warning' => 'warning',
                        'error' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('user_notifications_count')
                    ->counts('userNotifications')
                    ->label('Số người nhận')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('read_user_notifications_count')
                    ->counts('readUserNotifications')
                    ->label('Đã đọc')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('read_rate')
                    ->label('Tỷ lệ đọc')
                    ->getStateUsing(function ($record) {
                        $total = $record->user_notifications_count ?? $record->userNotifications()->count();
                        if ($total === 0) {
                            return '0%';
                        }
                        $read = $record->read_user_notifications_count ?? $record->readUserNotifications()->count();
                        $rate = round(($read / $total) * 100, 1);
                        return "{$rate}%";
                    })
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        floatval($state) >= 50 => 'success',
                        floatval($state) >= 10 => 'warning',
                        default => 'gray',
                    })
                    ->alignCenter(),
                TextColumn::make('target_url')
                    ->label('Đường dẫn')
                    ->limit(20)
                    ->searchable(),
                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([

            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
