<?php

namespace App\Filament\Resources\Comments\Tables;

use App\Filament\Resources\AudioResource;
use App\Filament\Support\CmsCommentModeration;
use App\Filament\Support\CmsEntityUrls;
use App\Filament\Support\CmsPermissions;
use App\Models\Comment;
use App\Models\User;
use App\Services\Comment\CommentService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class CommentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('Người dùng')
                    ->searchable()
                    ->sortable()
                    ->url(fn (Comment $record): ?string => CmsEntityUrls::user($record->user))
                    ->openUrlInNewTab()
                    ->color('primary'),
                TextColumn::make('audio.title')
                    ->label('Bài nghe')
                    ->searchable()
                    ->sortable()
                    ->limit(30)
                    ->url(fn (Comment $record): string => AudioResource::getUrl('edit', ['record' => $record->audio_id]))
                    ->openUrlInNewTab()
                    ->color('primary'),
                TextColumn::make('content')
                    ->label('Nội dung')
                    ->searchable()
                    ->wrap()
                    ->limit(50),
                TextColumn::make('reports_count')
                    ->label('Báo cáo')
                    ->sortable()
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "{$state} báo cáo" : '—'),
                IconColumn::make('is_approved')
                    ->label('Đã duyệt')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Ngày viết')
                    ->dateTime('H:i d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_approved')
                    ->label('Trạng thái phê duyệt')
                    ->trueLabel('Đã duyệt')
                    ->falseLabel('Chưa duyệt'),
                TernaryFilter::make('has_reports')
                    ->label('Có báo cáo vi phạm')
                    ->trueLabel('Có báo cáo')
                    ->falseLabel('Không có báo cáo')
                    ->queries(
                        true: fn ($query) => $query->whereHas('reports'),
                        false: fn ($query) => $query->whereDoesntHave('reports'),
                    ),
            ])
            ->actions([
                Action::make('openAudio')
                    ->label('Mở bài nghe')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Comment $record): string => AudioResource::getUrl('edit', ['record' => $record->audio_id]))
                    ->openUrlInNewTab(),
                CmsCommentModeration::applyApproveConfirm(
                    Action::make('approve')
                        ->label('Phê duyệt')
                        ->icon('heroicon-o-check')
                        ->color('success')
                        ->visible(fn (Comment $record): bool => ! $record->is_approved && CmsCommentModeration::canModerate())
                )->action(function (Comment $record): void {
                    $record->update(['is_approved' => true]);
                    Notification::make()
                        ->title('Đã phê duyệt bình luận')
                        ->success()
                        ->send();
                }),
                CmsCommentModeration::applyHideConfirm(
                    Action::make('hide')
                        ->label('Ẩn')
                        ->icon('heroicon-o-eye-slash')
                        ->color('warning')
                        ->visible(fn (Comment $record): bool => $record->is_approved && CmsCommentModeration::canModerate())
                )->action(function (Comment $record): void {
                    $record->update(['is_approved' => false]);
                    Notification::make()
                        ->title('Đã ẩn bình luận')
                        ->success()
                        ->send();
                }),
                DeleteAction::make()
                    ->label('Xóa')
                    ->visible(fn (): bool => CmsPermissions::canDeleteComments()),
                Action::make('banUser')
                    ->label('Khóa người dùng')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Khóa tài khoản người dùng')
                    ->modalDescription('Hành động này sẽ khóa tài khoản của người viết bình luận. Bạn có chắc chắn?')
                    ->visible(fn (Comment $record): bool => CmsCommentModeration::canModerate()
                        && ($record->user?->status === 'active')
                        && ! ($record->user?->isProtectedFromManagement() ?? true))
                    ->action(function (Comment $record): void {

                        $user = $record->user;
                        if ($user === null) {
                            return;
                        }

                        $user->lockAccount();

                        Notification::make()
                            ->title("Đã khóa tài khoản {$user->name}")
                            ->danger()
                            ->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    CmsCommentModeration::applyBulkApproveConfirm(
                        BulkAction::make('approveSelected')
                            ->label('Phê duyệt hàng loạt')
                            ->icon('heroicon-o-check')
                            ->color('success')
                            ->visible(fn (): bool => CmsCommentModeration::canModerate())
                    )->action(function (Collection $records): void {
                        $records->each(fn (Comment $record) => $record->update(['is_approved' => true]));
                        Notification::make()
                            ->title('Đã phê duyệt các bình luận đã chọn')
                            ->success()
                            ->send();
                    }),
                    CmsCommentModeration::applyBulkHideConfirm(
                        BulkAction::make('hideSelected')
                            ->label('Ẩn hàng loạt')
                            ->icon('heroicon-o-eye-slash')
                            ->color('warning')
                            ->visible(fn (): bool => CmsCommentModeration::canModerate())
                    )->action(function (Collection $records): void {
                        $records->each(fn (Comment $record) => $record->update(['is_approved' => false]));
                        Notification::make()
                            ->title('Đã ẩn các bình luận đã chọn')
                            ->success()
                            ->send();
                    }),
                    BulkAction::make('deleteSelected')
                        ->label('Xóa hàng loạt')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => CmsPermissions::canDeleteComments())
                        ->action(function (Collection $records): void {
                            $service = app(CommentService::class);
                            $records->each(fn (Comment $record) => $service->deleteComment($record));
                            Notification::make()
                                ->title('Đã xóa các bình luận đã chọn')
                                ->success()
                                ->send();
                        }),
                ]),
            ])
            ->poll('30s');
    }
}
