@foreach($alignedTokens as $tok)@php
        $display = \App\Services\Audio\AlignmentTokenDisplay::resolve($tok);
        $word = $tok['o'] ?? '';
    @endphp@if($display['kind'] === 'newline')<br>@elseif($display['kind'] === 'space') @else<span class="cms-aligned-token transition-all duration-200 {{ $display['class'] }}" style="{{ $display['style'] }}" @if($display['title']) title="{{ $display['title'] }}" @endif>{{ $word }}</span>@endif
@endforeach
