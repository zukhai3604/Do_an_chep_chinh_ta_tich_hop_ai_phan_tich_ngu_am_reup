@php
    $clozeReturnUrl = $clozeReturnUrl ?? request()->fullUrl();
    $modalVar = $modalVar ?? 'activitiesModalOpen';
    $moreLabel = $moreLabel ?? 'lượt';
@endphp

@if($activities->isEmpty())
    <div class="cms-empty">{{ $emptyMessage }}</div>
@else
    <div class="cms-media-grid">
        @foreach($activities as $activity)
            @include('filament.components.cloze-activity-media-card', [
                'activity' => $activity,
                'clozeReturnUrl' => $clozeReturnUrl,
            ])
        @endforeach
    </div>

    @if($hasMore)
        <div style="margin-top: 0.75rem; text-align: center;">
            <button type="button" @click="{{ $modalVar }} = true" class="cms-link cms-link--action">
                Xem thêm {{ number_format($moreCount) }} {{ $moreLabel }}
            </button>
        </div>
    @endif
@endif
