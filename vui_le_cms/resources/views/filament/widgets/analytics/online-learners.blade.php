<x-filament-widgets::widget>
    <div class="cms-insights-panel">
        <div class="cms-insights-panel__head">
            <h3 class="cms-insights-panel__title">
                <span class="cms-insights-panel__title-dot" aria-hidden="true"></span>
                Học viên online
            </h3>
            <p class="cms-insights-panel__desc">
                {{ number_format($this->getOnlineCount()) }} người trong {{ $this->getWindowMinutes() }} phút gần nhất
            </p>
        </div>

        <div class="cms-insights-panel__body cms-insights-panel__body--tall">
            <div class="cms-insights-list">
                @forelse($this->getOnlineLearners() as $learner)
                    @php
                        $profileUrl = \App\Filament\Support\CmsEntityUrls::user($learner);
                        $avatarUrl = \App\Filament\Support\CmsEntityUrls::userAvatarUrl($learner);
                    @endphp
                    <div class="cms-insights-list-item">
                        <div class="cms-insights-list-item__avatar">
                            <img src="{{ $avatarUrl }}" alt="" loading="lazy" />
                            <span class="cms-insights-list-item__online" aria-hidden="true"></span>
                        </div>
                        <div class="cms-insights-list-item__main">
                            @if($profileUrl)
                                <a href="{{ $profileUrl }}" target="_blank" rel="noopener noreferrer" class="cms-insights-list-item__name">
                                    {{ $learner->name }}
                                </a>
                            @else
                                <span class="cms-insights-list-item__name">{{ $learner->name }}</span>
                            @endif
                            <div class="cms-insights-list-item__meta">{{ $learner->email }}</div>
                            <div class="cms-insights-list-item__time">
                                Hoạt động {{ $learner->last_seen_at?->locale('vi')->diffForHumans() ?? '—' }}
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="cms-insights-empty">
                        <x-heroicon-o-users class="cms-insights-empty__icon" />
                        <p class="cms-insights-empty__title">Chưa có học viên online</p>
                        <p class="cms-insights-empty__sub">Cập nhật khi học viên mở app trong {{ $this->getWindowMinutes() }} phút gần nhất.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
