@php
    $showActions = $showActions ?? true;
    $contentMaxLength = $contentMaxLength ?? null;
    $user = $comment->user;
    $userUrl = $user ? \App\Filament\Support\CmsEntityUrls::user($user) : '#';
    $avatar = $user?->avatar_url ?: 'https://res.cloudinary.com/demo/image/upload/d_avatar.png/w_100,h_100,c_thumb,g_face/avatar.png';
    $canReply = $showActions && (auth()->user()?->can('update_comments') ?? false);
    $canDeleteComment = $showActions && (auth()->user()?->can('delete_comments') ?? false);
    $canModerate = $showActions && (auth()->user()?->can('update_comments') ?? false);
    $canBan = $showActions
        && $user
        && $user->status === 'active'
        && ! $user->isProtectedFromManagement()
        && (auth()->user()?->can('update', $user) ?? false);
    $content = $comment->content ?? '';
    $isLongContent = $contentMaxLength !== null && mb_strlen($content) > $contentMaxLength;
    $displayContent = $isLongContent
        ? \Illuminate\Support\Str::limit($content, $contentMaxLength)
        : $content;
    $replyItems = app(\App\Services\Comment\CommentService::class)->flattenReplies(
        $comment->children ?? collect(),
        $user?->mentionHandle() ?? 'Học viên ẩn danh',
    );
@endphp

<div class="cms-comment-root" wire:key="comment-root-{{ $comment->id }}">
    <div class="cms-comment-root__bubble">
        <div class="cms-flex-between cms-gap-1-5">
            <div class="cms-flex-center cms-gap-1-5 cms-flex-1">
                <img src="{{ $avatar }}" class="cms-avatar cms-avatar--sm" alt="" />
                <div class="cms-flex-1 cms-flex-center cms-gap-1">
                    @if($user)
                        <a href="{{ $userUrl }}" target="_blank" class="cms-link cms-link--truncate cms-text-10">{{ '@' . $user->mentionHandle() }}</a>
                    @else
                        <span class="cms-text-muted cms-text-10">Học viên ẩn danh</span>
                    @endif
                    <span class="cms-text-subtle cms-text-8 cms-text-mono">{{ $comment->created_at->diffForHumans() }}</span>
                    @include('filament.components.comment-moderation-badges', ['comment' => $comment])
                </div>
            </div>
            @include('filament.components.comment-moderation-actions', [
                'comment' => $comment,
                'user' => $user,
                'canModerate' => $canModerate,
                'canBan' => $canBan,
                'canDeleteComment' => $canDeleteComment,
                'compact' => false,
            ])
        </div>
        <div class="cms-comment-body cms-comment-body--root">
            {{ $displayContent }}
            @if($isLongContent)
                <button type="button" @click="commentsModalOpen = true" class="cms-link cms-link--inline">Xem thêm</button>
            @endif
        </div>
    </div>

    @if(count($replyItems) > 0)
        @include('filament.components.comment-reply-thread', [
            'replyItems' => $replyItems,
            'showActions' => $showActions,
            'contentMaxLength' => $contentMaxLength,
        ])
    @endif

    @include('filament.components.comment-reply-form', [
        'commentId' => $comment->id,
        'canReply' => $canReply,
    ])
</div>
