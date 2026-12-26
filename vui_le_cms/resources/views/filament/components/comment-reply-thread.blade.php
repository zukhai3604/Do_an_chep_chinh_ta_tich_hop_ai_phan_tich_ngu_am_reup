@php
    $showActions = $showActions ?? true;
    $contentMaxLength = $contentMaxLength ?? null;
@endphp

<div class="cms-comment-thread">
    <div class="cms-comment-thread__rail" aria-hidden="true"></div>
    <div class="cms-comment-thread__nodes">
        @foreach($replyItems as $item)
            @include('filament.components.comment-reply-node', [
                'comment' => $item['comment'],
                'replyToName' => $item['reply_to_name'],
                'showActions' => $showActions,
                'contentMaxLength' => $contentMaxLength,
            ])
        @endforeach
    </div>
</div>
