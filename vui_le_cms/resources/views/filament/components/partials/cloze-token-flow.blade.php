@php
    $tokens = $tokens ?? [];
    $mode = $mode ?? 'edit';

    $isAttachablePunctuation = static function (array $token): bool {
        $face = trim(($token['prefix'] ?? '') . ($token['core'] ?? '') . ($token['suffix'] ?? ''));

        return $face !== '' && (bool) preg_match('/^[\.\,\!\?\:\;\%\)\]\}\"\'\’\”]+$/u', $face);
    };

    $needsSpaceBefore = static function (array $token, bool $prevWasNewline) use ($isAttachablePunctuation): bool {
        if ($prevWasNewline) {
            return false;
        }

        return ! $isAttachablePunctuation($token);
    };
@endphp

<div class="cms-cloze-word-flow {{ $mode === 'preview' ? 'cms-cloze-word-flow--preview' : 'cms-cloze-word-flow--edit' }}">
    @php $prevWasNewline = true; @endphp
    @foreach($tokens as $token)
        @php
            $word = $token['word'] ?? '';
            $index = $token['index'];
        @endphp

        @if(str_contains($word, "\n"))
            <br wire:key="br-{{ $mode }}-{{ $index }}">
            @if(str_contains($word, "\n\n"))
                <br wire:key="br2-{{ $mode }}-{{ $index }}">
            @endif
            @php $prevWasNewline = true; @endphp
        @else
            @if($needsSpaceBefore($token, $prevWasNewline)){{ ' ' }}@endif
            <span class="cms-cloze-token" wire:key="token-{{ $mode }}-{{ $index }}">
                <span class="cms-cloze-token__punct">{{ $token['prefix'] }}</span>
                @if($mode === 'edit')
                    <span
                        @click="toggle({{ $index }})"
                        :class="isSelected({{ $index }}) ? 'cms-cloze-token__core cms-cloze-token__core--selected' : 'cms-cloze-token__core'"
                    >{{ $token['core'] }}</span>
                @else
                    <template x-if="isSelected({{ $index }})">
                        <span class="cms-cloze-token__blank">
                            <span class="cms-cloze-token__blank-text">{{ $token['core'] }}</span>
                            <span class="cms-cloze-token__blank-box"></span>
                        </span>
                    </template>
                    <template x-if="!isSelected({{ $index }})">
                        <span class="cms-cloze-token__core cms-cloze-token__core--plain">{{ $token['core'] }}</span>
                    </template>
                @endif
                <span class="cms-cloze-token__punct">{{ $token['suffix'] }}</span>
            </span>
            @php $prevWasNewline = false; @endphp
        @endif
    @endforeach
</div>
