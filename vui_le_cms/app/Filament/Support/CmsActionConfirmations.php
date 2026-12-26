<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;


final class CmsActionConfirmations
{
    public const CANCEL_LABEL = 'Hủy bỏ';


    public static function bootDefaults(): void
    {

        ViewAction::configureUsing(fn (ViewAction $action) => $action
            ->label('Xem chi tiết')
        );


        EditAction::configureUsing(fn (EditAction $action) => $action
            ->label('Chỉnh sửa')
            ->successNotificationTitle('Đã lưu thành công')
        );


        CreateAction::configureUsing(fn (CreateAction $action) => $action
            ->successNotificationTitle('Đã tạo thành công')
            ->createAnother(false)
        );


        DeleteAction::configureUsing(fn (DeleteAction $action) => self::applyDelete($action));
        DeleteBulkAction::configureUsing(fn (DeleteBulkAction $action) => self::applyDeleteBulk($action));


        ForceDeleteAction::configureUsing(fn (ForceDeleteAction $action) => self::applyForceDelete($action));
        ForceDeleteBulkAction::configureUsing(fn (ForceDeleteBulkAction $action) => $action
            ->label('Xóa vĩnh viễn các mục đã chọn')
            ->modalHeading('Xóa vĩnh viễn hàng loạt')
            ->modalDescription('Dữ liệu sẽ bị xóa vĩnh viễn và không thể khôi phục. Bạn có chắc chắn?')
            ->modalSubmitActionLabel('Xóa vĩnh viễn')
            ->modalCancelActionLabel(self::CANCEL_LABEL)
            ->successNotificationTitle('Đã xóa vĩnh viễn thành công')
        );


        RestoreAction::configureUsing(fn (RestoreAction $action) => self::applyRestore($action));
        RestoreBulkAction::configureUsing(fn (RestoreBulkAction $action) => $action
            ->label('Khôi phục các mục đã chọn')
            ->modalHeading('Khôi phục hàng loạt')
            ->modalDescription('Bạn có chắc muốn khôi phục các mục đã chọn?')
            ->modalSubmitActionLabel('Khôi phục')
            ->modalCancelActionLabel(self::CANCEL_LABEL)
            ->successNotificationTitle('Đã khôi phục thành công')
        );


        DetachAction::configureUsing(fn (DetachAction $action) => self::applyDetach($action));
        DetachBulkAction::configureUsing(fn (DetachBulkAction $action) => self::applyDetachBulk($action));
    }


    public static function applyDelete(DeleteAction $action): DeleteAction
    {
        return $action
            ->label('Xóa')
            ->requiresConfirmation()
            ->modalHeading('Xác nhận xóa')
            ->modalDescription('Bạn có chắc muốn xóa mục này? Hành động này không thể hoàn tác.')
            ->modalSubmitActionLabel('Xóa')
            ->modalCancelActionLabel(self::CANCEL_LABEL)
            ->successNotificationTitle('Đã xóa thành công');
    }

    public static function applyDeleteBulk(DeleteBulkAction $action): DeleteBulkAction
    {
        return $action
            ->label('Xóa các mục đã chọn')
            ->requiresConfirmation()
            ->modalHeading('Xác nhận xóa hàng loạt')
            ->modalDescription('Bạn có chắc muốn xóa các mục đã chọn? Hành động này không thể hoàn tác.')
            ->modalSubmitActionLabel('Xóa')
            ->modalCancelActionLabel(self::CANCEL_LABEL)
            ->successNotificationTitle('Đã xóa thành công');
    }

    public static function applyForceDelete(ForceDeleteAction $action): ForceDeleteAction
    {
        return $action
            ->label('Xóa vĩnh viễn')
            ->requiresConfirmation()
            ->modalHeading('Xóa vĩnh viễn')
            ->modalDescription('Dữ liệu sẽ bị xóa vĩnh viễn và không thể khôi phục. Bạn có chắc chắn?')
            ->modalSubmitActionLabel('Xóa vĩnh viễn')
            ->modalCancelActionLabel(self::CANCEL_LABEL)
            ->successNotificationTitle('Đã xóa vĩnh viễn thành công');
    }

    public static function applyRestore(RestoreAction $action): RestoreAction
    {
        return $action
            ->label('Khôi phục')
            ->requiresConfirmation()
            ->modalHeading('Khôi phục mục')
            ->modalDescription('Bạn có chắc muốn khôi phục mục này?')
            ->modalSubmitActionLabel('Khôi phục')
            ->modalCancelActionLabel(self::CANCEL_LABEL)
            ->successNotificationTitle('Đã khôi phục thành công');
    }

    public static function applyDetach(DetachAction $action): DetachAction
    {
        return $action
            ->label('Gỡ liên kết')
            ->requiresConfirmation()
            ->modalHeading('Gỡ liên kết')
            ->modalDescription('Bạn có chắc muốn gỡ mục này khỏi danh sách?')
            ->modalSubmitActionLabel('Gỡ')
            ->modalCancelActionLabel(self::CANCEL_LABEL)
            ->successNotificationTitle('Đã gỡ liên kết thành công');
    }

    public static function applyDetachBulk(DetachBulkAction $action): DetachBulkAction
    {
        return $action
            ->label('Gỡ liên kết hàng loạt')
            ->requiresConfirmation()
            ->modalHeading('Gỡ liên kết hàng loạt')
            ->modalDescription('Bạn có chắc muốn gỡ các mục đã chọn?')
            ->modalSubmitActionLabel('Gỡ')
            ->modalCancelActionLabel(self::CANCEL_LABEL)
            ->successNotificationTitle('Đã gỡ liên kết thành công');
    }


    public static function confirm(
        Action $action,
        string $heading,
        string $description,
        string $submitLabel = 'Xác nhận',
        string $cancelLabel = self::CANCEL_LABEL,
        ?callable $configure = null,
    ): Action {
        $action
            ->requiresConfirmation()
            ->modalHeading($heading)
            ->modalDescription($description)
            ->modalSubmitActionLabel($submitLabel)
            ->modalCancelActionLabel($cancelLabel);

        return $configure ? $configure($action) : $action;
    }

    public static function save(Action $action, string $subject = 'thay đổi'): Action
    {
        return self::confirm(
            $action,
            'Xác nhận lưu',
            "Bạn có chắc muốn lưu {$subject}?",
            'Lưu',
        );
    }

    public static function approve(Action $action, string $subject = 'mục này'): Action
    {
        return self::confirm(
            $action,
            'Xác nhận phê duyệt',
            "Bạn có chắc muốn phê duyệt {$subject}?",
            'Phê duyệt',
        );
    }

    public static function reject(Action $action): Action
    {
        return self::confirm(
            $action,
            'Xác nhận từ chối',
            'Bạn có chắc muốn từ chối? Học viên sẽ nhận được thông báo kèm lý do.',
            'Từ chối',
        );
    }
}
