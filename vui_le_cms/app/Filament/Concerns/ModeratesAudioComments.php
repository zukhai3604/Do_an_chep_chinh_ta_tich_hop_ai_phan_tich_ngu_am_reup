<?php

namespace App\Filament\Concerns;

use App\Models\Comment;
use App\Services\Comment\CommentService;
use Filament\Notifications\Notification;

trait ModeratesAudioComments
{
    public array $newReplies = [];

    public function deleteComment(string $commentId): void
    {
        if (! auth()->user()?->can('delete_comments')) {
            Notification::make()->title('Không có quyền')->body('Bạn chưa được cấp quyền xóa bình luận.')->danger()->send();

            return;
        }

        $comment = Comment::findOrFail($commentId);

        app(CommentService::class)->deleteComment($comment);

        Notification::make()
            ->title('Đã xóa bình luận thành công')
            ->success()
            ->send();

        $this->refreshCommentModerationUi();
    }

    public function toggleCommentApproval(string $commentId): void
    {
        if (! auth()->user()?->can('update_comments')) {
            Notification::make()->title('Không có quyền')->body('Bạn chưa được cấp quyền chỉnh sửa bình luận.')->danger()->send();

            return;
        }

        $comment = Comment::findOrFail($commentId);
        $newApproved = ! $comment->is_approved;
        $comment->update(['is_approved' => $newApproved]);

        $statusText = $newApproved ? 'hiển thị' : 'tạm ẩn';
        Notification::make()
            ->title("Đã {$statusText} bình luận thành công")
            ->success()
            ->send();

        $this->refreshCommentModerationUi();
    }

    public function banCommentAuthor(string $commentId): void
    {
        $comment = Comment::findOrFail($commentId);
        $user = $comment->user;

        if ($user === null) {
            Notification::make()->title('Không tìm thấy người dùng')->warning()->send();

            return;
        }

        if (! auth()->user()?->can('update', $user)) {
            Notification::make()->title('Không có quyền')->body('Bạn chưa được cấp quyền khóa tài khoản người dùng.')->danger()->send();

            return;
        }

        if ($user->isProtectedFromManagement()) {
            Notification::make()->title('Không thể khóa tài khoản này')->warning()->send();

            return;
        }

        $user->lockAccount();

        Notification::make()
            ->title("Đã khóa tài khoản {$user->name} thành công 🚫")
            ->danger()
            ->send();

        $this->refreshCommentModerationUi();
    }

    public function addReply(string $parentId): void
    {
        if (! auth()->user()?->can('update_comments')) {
            Notification::make()->title('Không có quyền')->body('Bạn chưa được cấp quyền phản hồi bình luận.')->danger()->send();

            return;
        }

        $content = trim($this->newReplies[$parentId] ?? '');
        if ($content === '') {
            Notification::make()
                ->title('Nội dung phản hồi không được để trống')
                ->warning()
                ->send();

            return;
        }

        $parent = Comment::where('audio_id', $this->record->id)->find($parentId);
        if (! $parent) {
            Notification::make()
                ->title('Không tìm thấy bình luận')
                ->warning()
                ->send();

            return;
        }

        app(CommentService::class)->createComment(auth()->id(), $this->record->id, [
            'content' => $content,
            'parent_id' => $parentId,
        ]);

        $this->newReplies[$parentId] = '';

        Notification::make()
            ->title('Đã gửi phản hồi thành công')
            ->success()
            ->send();

        $this->refreshCommentModerationUi();
    }

    protected function refreshCommentModerationUi(): void
    {
        if (method_exists($this, 'refreshAfterSnapshotMutation')) {
            $this->refreshAfterSnapshotMutation();

            return;
        }

        $this->record?->refresh();
        $this->dispatch('$refresh');
    }
}
