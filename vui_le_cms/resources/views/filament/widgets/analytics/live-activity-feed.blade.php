<x-filament-widgets::widget>
    <div class="cms-insights-panel">
        <div class="cms-insights-panel__head">
            <h3 class="cms-insights-panel__title">Hoạt động gần đây</h3>
            <p class="cms-insights-panel__desc">Nghe audio và làm bài tập trên app · cập nhật mỗi 30 giây</p>
        </div>

        <div class="cms-insights-panel__body cms-insights-panel__body--tall">
            <div class="cms-insights-list">
                @forelse($this->getFeed() as $entry)
                    @php
                        $audioUrl = ! empty($entry['audio_id'])
                            ? \App\Filament\Support\CmsEntityUrls::audio($entry['audio_id'])
                            : null;
                        $thumb = $entry['audio_thumbnail'] ?? null;
                        if (empty($thumb)) {
                            $thumb = \App\Filament\Support\CmsEntityUrls::audioThumbnailPlaceholder();
                        }
                        $type = $entry['type'] ?? 'play';
                    @endphp
                    <div class="cms-insights-list-item">
                        <div class="cms-insights-list-item__avatar">
                            @if($audioUrl)
                                <a href="{{ $audioUrl }}" target="_blank" rel="noopener noreferrer">
                                    <img src="{{ $thumb }}" alt="" loading="lazy" />
                                </a>
                            @else
                                <img src="{{ $thumb }}" alt="" loading="lazy" />
                            @endif
                            <span @class([
                                'cms-insights-activity-icon',
                                'cms-insights-activity-icon--play' => $type === 'play',
                                'cms-insights-activity-icon--done' => $type === 'completed',
                                'cms-insights-activity-icon--attempt' => $type === 'attempted',
                            ]) aria-hidden="true">
                                @switch($type)
                                    @case('completed')
                                        <x-heroicon-s-check />
                                        @break
                                    @case('attempted')
                                        <x-heroicon-s-pencil-square />
                                        @break
                                    @default
                                        <x-heroicon-s-play />
                                @endswitch
                            </span>
                        </div>
                        <div class="cms-insights-list-item__main">
                            <p class="cms-insights-activity-text">
                                <strong>{{ $entry['user'] ?? 'Học viên' }}</strong>
                                @switch($type)
                                    @case('play')
                                        <span class="cms-insights-activity-muted"> vừa nghe </span>
                                        @break
                                    @case('completed')
                                        <span class="cms-insights-activity-accent--ok"> vừa hoàn thành </span>
                                        @break
                                    @case('attempted')
                                        <span class="cms-insights-activity-accent--warn"> vừa làm bài </span>
                                        @break
                                @endswitch
                                @if($audioUrl)
                                    <a href="{{ $audioUrl }}" target="_blank" rel="noopener noreferrer" class="cms-insights-activity-link">"{{ Str::limit($entry['audio'] ?? '', 32) }}"</a>
                                @else
                                    <span class="cms-insights-activity-link">"{{ Str::limit($entry['audio'] ?? '', 32) }}"</span>
                                @endif
                                @if(isset($entry['accuracy']))
                                    <span class="{{ $entry['accuracy'] >= 80 ? 'cms-insights-activity-accent--ok' : 'cms-insights-activity-accent--warn' }}">
                                        ({{ $entry['accuracy'] }}%)
                                    </span>
                                @endif
                            </p>
                            <div class="cms-insights-list-item__time">
                                {{ isset($entry['timestamp']) ? \Carbon\Carbon::parse($entry['timestamp'])->locale('vi')->diffForHumans() : '' }}
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="cms-insights-empty">
                        <x-heroicon-o-signal class="cms-insights-empty__icon" />
                        <p class="cms-insights-empty__title">Chưa có hoạt động</p>
                        <p class="cms-insights-empty__sub">Sẽ hiển thị khi học viên nghe hoặc làm bài trên app.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
