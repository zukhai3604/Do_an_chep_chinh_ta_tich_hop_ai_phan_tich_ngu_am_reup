@php
    $body = nl2br(e(trim((string) ($text ?? '')) !== '' ? $text : '—'));
@endphp
<div class="cms-cloze-review__quote">{!! $body !!}</div>
