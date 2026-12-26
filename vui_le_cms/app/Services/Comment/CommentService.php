<?php

namespace App\Services\Comment;

use App\Models\Comment;
use App\Models\User;
use App\Services\Notification\NotificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CommentService
{
    public const PREVIEW_LIMIT = 10;


    public const CONTENT_PREVIEW_LENGTH = 280;

    public function __construct(private readonly NotificationService $notificationService)
    {
    }


    public function getCommentsTree(string $audioId, int $perPage = 10): LengthAwarePaginator
    {

        $parents = Comment::where('audio_id', $audioId)
            ->whereNull('parent_id')
            ->where('is_approved', true)
            ->with(['user'])
            ->latest()
            ->paginate($perPage);

        if ($parents->isEmpty()) {
            return $parents;
        }

        $parents->setCollection(
            $this->attachDescendantsToParents($parents->getCollection(), $audioId, approvedOnly: true)
        );

        return $parents;
    }


    public function getFullCommentsTree(string $audioId): Collection
    {
        $parents = Comment::where('audio_id', $audioId)
            ->whereNull('parent_id')
            ->with(['user'])
            ->withCount('reports')
            ->latest()
            ->get();

        return $this->attachDescendantsToParents($parents, $audioId, approvedOnly: false);
    }


    public function countForAudio(string $audioId): int
    {
        return Comment::where('audio_id', $audioId)->count();
    }


    public function flattenReplies(iterable $replies, string $parentUserName): array
    {
        $items = [];

        foreach ($replies as $reply) {
            $items[] = [
                'comment' => $reply,
                'reply_to_name' => $parentUserName,
            ];

            $children = $reply->children ?? collect();

            if ($children->isNotEmpty()) {
                $replyName = $reply->user?->mentionHandle() ?? 'Học viên ẩn danh';
                $items = array_merge($items, $this->flattenReplies($children, $replyName));
            }
        }

        return $items;
    }


    private function attachDescendantsToParents(Collection $parents, string $audioId, bool $approvedOnly = false): Collection
    {
        if ($parents->isEmpty()) {
            return $parents;
        }

        $allDescendants = Comment::where('audio_id', $audioId)
            ->whereNotNull('parent_id')
            ->when($approvedOnly, fn ($q) => $q->where('is_approved', true))
            ->with(['user'])
            ->withCount('reports')
            ->orderBy('created_at', 'asc')
            ->get();

        $groupedByParent = $allDescendants->groupBy('parent_id');

        return $parents->map(function ($parent) use ($groupedByParent) {
            $parent->setRelation('children', $this->attachChildren($parent, $groupedByParent));

            return $parent;
        });
    }


    private function attachChildren(Comment $comment, Collection $grouped): Collection
    {
        if (!$grouped->has($comment->id)) {
            return collect();
        }

        $children = $grouped->get($comment->id);

        foreach ($children as $child) {
            $child->setRelation('children', $this->attachChildren($child, $grouped));
        }

        return $children;
    }


    public function createComment(string $userId, string $audioId, array $data): Comment
    {
        $comment = Comment::create([
            'user_id'   => $userId,
            'audio_id'  => $audioId,
            'content'   => $data['content'],
            'parent_id' => $data['parent_id'] ?? null,
        ]);

        if (!empty($data['parent_id'])) {
            $this->notifyParentAuthor($userId, $audioId, $data['parent_id'], $comment->id);
        }

        return $comment;
    }


    private function notifyParentAuthor(string $replierId, string $audioId, string $parentId, string $replyId): void
    {
        $parent = Comment::with(['user', 'audio'])->find($parentId);
        if (!$parent || $parent->user_id === $replierId) {
            return;
        }

        $replier = User::find($replierId);
        $recipient = $parent->user;
        $replierName = $replier?->name ?? 'Ai đó';
        $recipientName = $recipient?->name ?? 'bạn';
        $audioTitle = $parent->audio?->title ?? 'bài nghe';
        $reply = Comment::find($replyId);
        $replyPreview = $reply ? \Illuminate\Support\Str::limit(trim($reply->content), 120) : null;

        $actor = $this->userNotificationProfile($replier);
        $recipientProfile = $this->userNotificationProfile($recipient);

        $this->notificationService->notifyUser($parent->user_id, [
            'title' => "@{$replierName} trả lời @{$recipientName}",
            'content' => $replyPreview
                ? "“{$replyPreview}” — tại bài \"{$audioTitle}\"."
                : "Tại bài \"{$audioTitle}\".",
            'type' => 'comment_reply',
            'target_url' => "audio://{$audioId}?comment={$replyId}",
            'metadata' => [
                'actor' => $actor,
                'recipient' => $recipientProfile,
                'audio' => [
                    'id' => $audioId,
                    'title' => $audioTitle,
                ],
                'comment_id' => $replyId,
                'parent_comment_id' => $parentId,
                'reply_preview' => $replyPreview,
            ],
        ]);
    }


    private function userNotificationProfile(?User $user): ?array
    {
        if (!$user) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => $user->avatar_url,
            'is_staff' => $user->isAdmin() || $user->isMod(),
        ];
    }


    public function deleteComment(Comment $comment): bool
    {
        $descendants = Comment::where('audio_id', $comment->audio_id)
            ->whereNotNull('parent_id')
            ->get(['id', 'parent_id']);

        $grouped = $descendants->groupBy('parent_id');
        $idsToDelete = $this->collectDescendantIds($comment->id, $grouped);

        if ($idsToDelete !== []) {
            Comment::whereIn('id', $idsToDelete)->delete();
        }

        return $comment->delete();
    }


    private function collectDescendantIds(string $parentId, Collection $grouped): array
    {
        if (!$grouped->has($parentId)) {
            return [];
        }

        $ids = [];
        foreach ($grouped->get($parentId) as $child) {
            $ids[] = $child->id;
            $ids = array_merge($ids, $this->collectDescendantIds($child->id, $grouped));
        }

        return $ids;
    }


    public function updateComment(Comment $comment, array $data): Comment
    {
        $comment->update(['content' => $data['content']]);

        return $comment;
    }
}
