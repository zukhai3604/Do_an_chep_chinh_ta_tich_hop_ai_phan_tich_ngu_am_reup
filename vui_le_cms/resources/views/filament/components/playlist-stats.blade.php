@php
    $totalAudios = (int) ($totalAudios ?? 0);
    $totalDuration = (int) ($totalDuration ?? 0);
    $totalViews = (int) ($totalViews ?? 0);
    $totalPlays = (int) ($totalPlays ?? 0);

    if ($totalDuration <= 0) {
        $durationLabel = '0 giây';
        $durationSub = null;
    } else {
        $minutes = intdiv($totalDuration, 60);
        $seconds = $totalDuration % 60;
        $durationLabel = $minutes > 0
            ? "{$minutes} phút" . ($seconds > 0 ? " {$seconds} giây" : '')
            : "{$seconds} giây";
        $durationSub = number_format($totalDuration) . ' giây';
    }
@endphp

<div class="cms-kpi-grid">
    <div class="cms-kpi-card cms-kpi-card--indigo">
        <div class="cms-kpi-card__icon">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 9l10.5-3m0 6.553v3.75a2.25 2.25 0 01-1.632 2.163l-1.32.377a1.803 1.803 0 11-.99-3.467l2.31-.66a2.25 2.25 0 001.632-2.163zm0 0V2.25L9 5.25v10.303m0 0v3.75a2.25 2.25 0 01-1.632 2.163l-1.32.377a1.803 1.803 0 01-.99-3.467l2.31-.66A2.25 2.25 0 009 15.553z" />
            </svg>
        </div>
        <div>
            <div class="cms-kpi-card__label">Tổng số bài nghe</div>
            <div class="cms-kpi-card__value">{{ number_format($totalAudios) }}</div>
            <div class="cms-kpi-card__sub">bài trong playlist</div>
        </div>
    </div>

    <div class="cms-kpi-card cms-kpi-card--emerald">
        <div class="cms-kpi-card__icon">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
        </div>
        <div>
            <div class="cms-kpi-card__label">Tổng thời lượng</div>
            <div class="cms-kpi-card__value">{{ $durationLabel }}</div>
            @if($durationSub)
                <div class="cms-kpi-card__sub">{{ $durationSub }}</div>
            @endif
        </div>
    </div>

    <div class="cms-kpi-card cms-kpi-card--orange">
        <div class="cms-kpi-card__icon">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
        </div>
        <div>
            <div class="cms-kpi-card__label">Lượt truy cập playlist</div>
            <div class="cms-kpi-card__value">{{ number_format($totalViews) }}</div>
            <div class="cms-kpi-card__sub">mở trang chi tiết playlist</div>
        </div>
    </div>

    <div class="cms-kpi-card cms-kpi-card--pink">
        <div class="cms-kpi-card__icon">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.348a1.125 1.125 0 010 1.971l-11.54 6.347a1.125 1.125 0 01-1.667-.985V5.653z" />
            </svg>
        </div>
        <div>
            <div class="cms-kpi-card__label">Lượt phát thực tế</div>
            <div class="cms-kpi-card__value">{{ number_format($totalPlays) }}</div>
            <div class="cms-kpi-card__sub">phát bài từ playlist trên app</div>
        </div>
    </div>
</div>
