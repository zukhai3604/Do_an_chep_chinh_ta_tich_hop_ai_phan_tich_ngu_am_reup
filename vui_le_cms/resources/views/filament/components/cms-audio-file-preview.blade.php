@php
    $url = $url ?? null;
    $name = $name ?? null;
@endphp

@if(filled($url))
    <div class="cms-audio-file-card">
        @if(filled($name))
            <div class="cms-audio-file-card__name" title="{{ $name }}">{{ $name }}</div>
        @endif
        <audio controls preload="metadata" src="{{ $url }}" class="cms-audio-file-card__player">
            Trình duyệt không hỗ trợ phát audio.
        </audio>
    </div>
@endif
