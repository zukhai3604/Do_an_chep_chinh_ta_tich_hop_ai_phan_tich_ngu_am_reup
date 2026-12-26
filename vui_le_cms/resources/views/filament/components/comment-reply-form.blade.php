@php
    $commentId = $commentId ?? '';
    $canReply = $canReply ?? false;
    $placeholder = $placeholder ?? 'Nhập câu trả lời của admin...';
    $compact = $compact ?? false;
@endphp

@if($canReply && $commentId !== '')
    <div class="cms-comment-actions @if($compact) cms-comment-actions--compact @endif">
        <input type="text"
            placeholder="{{ $placeholder }}"
            wire:model.defer="newReplies.{{ $commentId }}"
            class="cms-input-sm"
        />
        <button type="button"
            wire:click="addReply('{{ $commentId }}')"
            class="cms-btn-sm"
        >
            Trả lời
        </button>
    </div>
@endif
