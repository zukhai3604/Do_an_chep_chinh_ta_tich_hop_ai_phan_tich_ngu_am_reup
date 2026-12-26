<?php

namespace App\Filament\Support;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Lang;


final class CmsFilamentLocale
{
    public static function boot(): void
    {
        Filament::serving(function (): void {
            app()->setLocale(config('app.locale', 'vi'));

            Lang::addLines(self::panelLines(), app()->getLocale(), 'filament-panels');
            Lang::addLines(self::actionLines(), app()->getLocale(), 'filament-actions');
        });
    }


    private static function panelLines(): array
    {
        return [

            'resources/pages/edit-record.title' => 'Chỉnh sửa :label',
            'resources/pages/edit-record.breadcrumb' => 'Chỉnh sửa',
            'resources/pages/edit-record.form.actions.cancel.label' => CmsActionConfirmations::CANCEL_LABEL,
            'resources/pages/edit-record.form.actions.save.label' => 'Lưu thay đổi',
            'resources/pages/edit-record.content.tab.label' => 'Chỉnh sửa',
            'resources/pages/edit-record.notifications.saved.title' => 'Đã lưu thành công',


            'resources/pages/create-record.title' => 'Tạo :label',
            'resources/pages/create-record.breadcrumb' => 'Tạo',
            'resources/pages/create-record.form.actions.cancel.label' => CmsActionConfirmations::CANCEL_LABEL,
            'resources/pages/create-record.form.actions.create.label' => 'Tạo',
            'resources/pages/create-record.form.actions.create_another.label' => 'Tạo & tạo thêm',
            'resources/pages/create-record.notifications.created.title' => 'Đã tạo thành công',


            'resources/pages/view-record.title' => 'Xem chi tiết :label',
            'resources/pages/view-record.breadcrumb' => 'Xem chi tiết',
            'resources/pages/view-record.content.tab.label' => 'Xem chi tiết',


            'resources/pages/list-records.title' => ':label',
            'resources/pages/list-records.breadcrumb' => 'Danh sách',


            'auth/pages/edit-profile.label' => 'Sửa thông tin cá nhân',
            'auth/pages/edit-profile.form.name.label' => 'Họ tên',
            'auth/pages/edit-profile.form.email.label' => 'Email',
            'auth/pages/edit-profile.form.actions.save.label' => 'Lưu thay đổi',
            'auth/pages/edit-profile.actions.cancel.label' => CmsActionConfirmations::CANCEL_LABEL,
            'auth/pages/edit-profile.notifications.saved.title' => 'Đã lưu hồ sơ thành công',


            'layout.actions.logout.label' => 'Đăng xuất',
        ];
    }


    private static function actionLines(): array
    {
        return [

            'edit.single.label' => 'Chỉnh sửa',
            'edit.single.modal.heading' => 'Chỉnh sửa :label',
            'edit.single.modal.actions.save.label' => 'Lưu thay đổi',
            'edit.single.notifications.saved.title' => 'Đã lưu thành công',


            'view.single.label' => 'Xem chi tiết',
            'view.single.modal.heading' => 'Xem chi tiết :label',
            'view.single.modal.actions.close.label' => CmsActionConfirmations::CANCEL_LABEL,


            'create.single.label' => 'Tạo mới :label',
            'create.single.modal.heading' => 'Tạo mới :label',
            'create.single.modal.actions.create.label' => 'Tạo mới',
            'create.single.modal.actions.createAnother.label' => 'Tạo & tạo tiếp mục khác',
            'create.single.notifications.created.title' => 'Đã tạo thành công',


            'delete.single.label' => 'Xóa',
            'delete.single.modal.heading' => 'Xác nhận xóa :label',
            'delete.single.modal.actions.delete.label' => 'Xóa',
            'delete.single.notifications.deleted.title' => 'Đã xóa thành công',

            'delete.multiple.label' => 'Xóa các mục đã chọn',
            'delete.multiple.modal.heading' => 'Xóa các mục :label đã chọn',
            'delete.multiple.modal.actions.delete.label' => 'Xóa',
            'delete.multiple.notifications.deleted.title' => 'Đã xóa thành công',
            'delete.multiple.notifications.deleted_partial.title' => 'Đã xóa :count trong tổng số :total mục',
            'delete.multiple.notifications.deleted_none.title' => 'Không thể xóa',


            'force-delete.single.label' => 'Xóa vĩnh viễn',
            'force-delete.single.modal.heading' => 'Xóa vĩnh viễn :label',
            'force-delete.single.modal.actions.delete.label' => 'Xóa vĩnh viễn',
            'force-delete.single.notifications.deleted.title' => 'Đã xóa vĩnh viễn thành công',

            'force-delete.multiple.label' => 'Xóa vĩnh viễn các mục đã chọn',
            'force-delete.multiple.modal.heading' => 'Xóa vĩnh viễn các mục :label đã chọn',
            'force-delete.multiple.modal.actions.delete.label' => 'Xóa vĩnh viễn',
            'force-delete.multiple.notifications.deleted.title' => 'Đã xóa vĩnh viễn thành công',


            'restore.single.label' => 'Khôi phục',
            'restore.single.modal.heading' => 'Khôi phục :label',
            'restore.single.modal.actions.restore.label' => 'Khôi phục',
            'restore.single.notifications.restored.title' => 'Đã khôi phục thành công',

            'restore.multiple.label' => 'Khôi phục các mục đã chọn',
            'restore.multiple.modal.heading' => 'Khôi phục các mục :label đã chọn',
            'restore.multiple.modal.actions.restore.label' => 'Khôi phục',
            'restore.multiple.notifications.restored.title' => 'Đã khôi phục thành công',


            'detach.single.label' => 'Gỡ liên kết',
            'detach.single.modal.heading' => 'Gỡ liên kết :label',
            'detach.single.modal.actions.detach.label' => 'Gỡ',
            'detach.single.notifications.detached.title' => 'Đã gỡ liên kết thành công',

            'detach.multiple.label' => 'Gỡ liên kết các mục đã chọn',
            'detach.multiple.modal.heading' => 'Gỡ liên kết hàng loạt',
            'detach.multiple.modal.actions.detach.label' => 'Gỡ',
            'detach.multiple.notifications.detached.title' => 'Đã gỡ liên kết thành công',


            'replicate.single.label' => 'Nhân bản',
            'replicate.single.modal.heading' => 'Nhân bản :label',
            'replicate.single.modal.actions.replicate.label' => 'Nhân bản',
            'replicate.single.notifications.replicated.title' => 'Đã nhân bản thành công',


            'modal.confirmation' => 'Bạn có chắc chắn khi thực hiện thao tác này?',
            'modal.actions.cancel.label' => CmsActionConfirmations::CANCEL_LABEL,
            'modal.actions.confirm.label' => 'Xác nhận',
            'modal.actions.submit.label' => 'Gửi',
        ];
    }
}
