@php
    use App\Services\Cloze\AudioClozeBlankStatsService;

    $sortOptions = AudioClozeBlankStatsService::sortOptions();
    $wireModel = $wireModel ?? 'blankStatsSort';
    $selectId = $selectId ?? 'blank-stats-sort';
@endphp

<div class="cms-toolbar">
    <label class="cms-toolbar__label" for="{{ $selectId }}">Sắp xếp theo</label>
    <select id="{{ $selectId }}" wire:model.live="{{ $wireModel }}" class="cms-select-sm">
        @foreach($sortOptions as $value => $label)
            <option value="{{ $value }}">{{ $label }}</option>
        @endforeach
    </select>
</div>
