@php
    $user = $activity['user'];
    $avatarFallback = $user
        ? 'https://ui-avatars.com/api/?name=' . urlencode($user->name) . '&background=4B2E2B&color=fff&size=128'
        : 'https://ui-avatars.com/api/?name=U&background=4B2E2B&color=fff&size=128';
    $avatar = $user ? \App\Filament\Support\CmsEntityUrls::userAvatarUrl($user) : $avatarFallback;
    $isCompleted = $activity['kind'] === 'completed';
    $isHard = ($activity['level'] ?? 'easy') === 'hard';
    $timeStr = $activity['occurred_at'] ? $activity['occurred_at']->diffForHumans() : '-';
    $userName = $user?->name ?? 'Học viên ẩn danh';

    if ($isCompleted) {
        $accuracy = (float) ($activity['accuracy'] ?? 0);
        $accuracyLabel = number_format($accuracy, 1);
        $scoreTone = $accuracy >= 80 ? 'success' : ($accuracy >= 50 ? 'warning' : 'danger');
        $detailUrl = \App\Filament\Support\CmsEntityUrls::clozeAttempt($activity['id'], $clozeReturnUrl);
        $metaStr = "{$activity['correct_words']}/{$activity['total_words']} ô đúng · {$timeStr}";
    } else {
        $scoreTone = 'info';
        $accuracyLabel = (string) ($activity['answered_count'] ?? 0);
        $detailUrl = \App\Filament\Support\CmsEntityUrls::clozeDraft($activity['id'], $clozeReturnUrl);
        $metaStr = "Đã điền {$activity['answered_count']} ô · {$timeStr}";
    }
@endphp

@if($detailUrl)
    <a
        href="{{ $detailUrl }}"
        target="_blank"
        rel="noopener noreferrer"
        class="cms-media-card cms-media-card--activity cms-media-card--{{ $isCompleted ? 'completed' : 'draft' }}"
        title="Xem chi tiết bài làm của {{ $userName }}"
    >
@else
    <div class="cms-media-card cms-media-card--activity cms-media-card--{{ $isCompleted ? 'completed' : 'draft' }}">
@endif
        <img
            src="{{ $avatar }}"
            class="cms-cover cms-cover--lg cms-cover--round"
            alt=""
            loading="lazy"
            onerror="this.onerror=null;this.src='{{ $avatarFallback }}'"
        />
        <div class="cms-media-card__body">
            <div class="cms-media-card__title">{{ $userName }}</div>
            <div class="cms-media-card__badges">
                <span class="cms-badge {{ $activity['status_badge'] }}">{{ $activity['status_label'] }}</span>
                <span class="cms-badge {{ $isHard ? 'cms-badge--danger' : 'cms-badge--warning' }}">{{ $isHard ? 'Khó' : 'Dễ' }}</span>
            </div>
            <div class="cms-media-card__meta">{{ $metaStr }}</div>
        </div>
        <div class="cms-media-card__aside">
            <span class="cms-media-card__score cms-media-card__score--{{ $scoreTone }}">
                {{ $isCompleted ? $accuracyLabel . '%' : $accuracyLabel }}
            </span>
            @if($detailUrl)
            <svg class="cms-media-card__chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
            </svg>
            @endif
        </div>
@if($detailUrl)
    </a>
@else
    </div>
@endif
