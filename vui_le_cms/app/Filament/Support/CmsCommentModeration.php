<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;

final class CmsCommentModeration
{
    public static function canModerate(): bool
    {
        return CmsPermissions::canUpdateComments();
    }

    public static function applyApproveConfirm(Action $action): Action
    {
        return $action
            ->requiresConfirmation()
            ->modalHeading('Phê duyệt bình luận')
            ->modalDescription('Bình luận sẽ hiển thị công khai trên app. Bạn có chắc chắn?')
            ->modalSubmitActionLabel('Phê duyệt')
            ->modalCancelActionLabel(CmsActionConfirmations::CANCEL_LABEL);
    }

    public static function applyHideConfirm(Action $action): Action
    {
        return $action
            ->requiresConfirmation()
            ->modalHeading('Ẩn bình luận')
            ->modalDescription('Bình luận sẽ không còn hiển thị trên app. Bạn có chắc chắn?')
            ->modalSubmitActionLabel('Ẩn')
            ->modalCancelActionLabel(CmsActionConfirmations::CANCEL_LABEL);
    }

    public static function applyBulkApproveConfirm(BulkAction $action): BulkAction
    {
        return $action
            ->requiresConfirmation()
            ->modalHeading('Phê duyệt hàng loạt')
            ->modalDescription('Các bình luận đã chọn sẽ hiển thị công khai trên app. Bạn có chắc chắn?')
            ->modalSubmitActionLabel('Phê duyệt')
            ->modalCancelActionLabel(CmsActionConfirmations::CANCEL_LABEL);
    }

    public static function applyBulkHideConfirm(BulkAction $action): BulkAction
    {
        return $action
            ->requiresConfirmation()
            ->modalHeading('Ẩn hàng loạt')
            ->modalDescription('Các bình luận đã chọn sẽ không còn hiển thị trên app. Bạn có chắc chắn?')
            ->modalSubmitActionLabel('Ẩn')
            ->modalCancelActionLabel(CmsActionConfirmations::CANCEL_LABEL);
    }
}
