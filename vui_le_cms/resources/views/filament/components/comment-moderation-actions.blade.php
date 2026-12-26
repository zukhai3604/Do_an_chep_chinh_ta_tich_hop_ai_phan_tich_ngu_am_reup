@php
    $canModerate = $canModerate ?? false;
    $canBan = $canBan ?? false;
    $canDeleteComment = $canDeleteComment ?? false;
    $compact = $compact ?? false;
    $btnClass = $compact ? 'cms-text-9' : '';
    $btnStyle = $compact ? 'padding: 2px 6px;' : '';
@endphp

@if($canModerate || $canBan || $canDeleteComment)
    <div class="cms-flex-center cms-gap-1">
        @if($canModerate)
            <button type="button"
                wire:click="toggleCommentApproval('{{ $comment->id }}')"
                class="{{ $comment->is_approved ? 'cms-btn-ghost-warning' : 'cms-btn-ghost-success' }} {{ $btnClass }}"
                style="{{ $btnStyle }}"
                title="{{ $comment->is_approved ? 'Tạm ẩn bình luận' : 'Duyệt hiển thị bình luận' }}"
            >
                {{ $comment->is_approved ? '👁️ Ẩn' : '👁️ Duyệt' }}
            </button>
        @endif
        @if($canBan)
            <button type="button"
                wire:click="banCommentAuthor('{{ $comment->id }}')"
                wire:confirm="Bạn có chắc chắn muốn khóa tài khoản của '{{ $user->name }}'?"
                class="cms-btn-ghost-danger {{ $btnClass }}"
                style="{{ $btnStyle }}"
                title="Khóa tài khoản người viết"
            >
                🚫 Khóa
            </button>
        @endif
        @if($canDeleteComment)
            <button type="button"
                wire:click="deleteComment('{{ $comment->id }}')"
                wire:confirm="{{ $compact ? 'Xác nhận xóa phản hồi này?' : 'Xác nhận xóa bình luận này cùng toàn bộ phản hồi bên dưới?' }}"
                class="cms-btn-ghost-danger {{ $btnClass }}"
                style="{{ $btnStyle }}"
                title="Xóa bình luận"
            >
                🗑️ Xóa
            </button>
        @endif
    </div>
@endif
