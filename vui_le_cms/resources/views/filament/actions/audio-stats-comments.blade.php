@php
    $newAudioFile = isset($this->newAudioFile) ? $this->newAudioFile : (isset($newAudioFile) ? $newAudioFile : null);

    if (! isset($record) && isset($getRecord)) {
        $record = $getRecord();
    }

    $statsDetailsLoaded = (bool) ($this->statsDetailsLoaded ?? false);
    $hero = null;
    $details = null;

    if (isset($record)) {
        $statsService = app(\App\Services\Audio\AudioCmsStatsService::class);
        $hero = $statsService->heroMetrics($record);

        $realClozeAttempts = $hero['cloze_attempts'];
        $realCompletions = $hero['completions'];
        $realUniqueLearners = $hero['unique_learners'];
        $completionThreshold = $hero['completion_threshold'];
        $avgAccuracy = $hero['avg_accuracy'];
        $attemptCount = $realClozeAttempts;

        if ($statsDetailsLoaded) {
            $blankStatsSort = \App\Services\Cloze\AudioClozeBlankStatsService::normalizeSort($this->blankStatsSort ?? null);
            $details = $statsService->detailsData($record, $blankStatsSort, request()->fullUrl());
            extract($details, EXTR_SKIP);
        }

        $canManageComments = auth()->user()?->can('update_comments')
            || auth()->user()?->can('delete_comments');
    }
@endphp

@if(isset($record))
<div
    class="cms-audio-stats-panel w-full"
    x-data="{
        statsOpen: false,
        statsLoaded: @js($statsDetailsLoaded),
        commentsModalOpen: false,
        completedActivitiesModalOpen: false,
        draftActivitiesModalOpen: false,
        toggleStats() {
            this.statsOpen = !this.statsOpen;
            if (this.statsOpen && !this.statsLoaded) {
                this.statsLoaded = true;
                $wire.loadStatsDetails();
            }
        },
    }"
    @keydown.escape.window="commentsModalOpen = false; completedActivitiesModalOpen = false; draftActivitiesModalOpen = false; statsOpen = false"
>
    <button
        type="button"
        @click.stop="toggleStats()"
        class="cms-stats-header-toggle fi-section-collapse-btn fi-icon-btn fi-size-md"
        :class="statsOpen ? '' : 'rotate-180'"
        title="Xem chi tiết phân tích"
        aria-label="Xem chi tiết phân tích"
        :aria-expanded="statsOpen ? 'true' : 'false'"
    >
        <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" />
        </svg>
    </button>

    <div class="cms-stat-grid cms-stat-grid--hero" wire:ignore.self>
        <div class="cms-stat-card cms-stat-card--violet">
            <div class="cms-stat-card__icon">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                </svg>
            </div>
            <div>
                <span class="cms-stat-card__label">Lượt xem</span>
                <span class="cms-stat-card__value">{{ number_format($hero['views']) }}</span>
            </div>
        </div>

        <div class="cms-stat-card cms-stat-card--emerald">
            <div class="cms-stat-card__icon">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <div>
                <span class="cms-stat-card__label">Lượt phát</span>
                <span class="cms-stat-card__value">{{ number_format($hero['plays']) }}</span>
            </div>
        </div>

        <div class="cms-stat-card cms-stat-card--sky">
            <div class="cms-stat-card__icon">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                </svg>
            </div>
            <div>
                <span class="cms-stat-card__label">Lượt làm bài</span>
                <span class="cms-stat-card__value">{{ number_format($realClozeAttempts) }}</span>
            </div>
        </div>

        <div class="cms-stat-card cms-stat-card--amber">
            <div class="cms-stat-card__icon">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
                </svg>
            </div>
            <div>
                <span class="cms-stat-card__label">Hoàn thành</span>
                <span class="cms-stat-card__value">{{ number_format($realCompletions) }}</span>
            </div>
        </div>

        @php
            $accuracyColor = $avgAccuracy >= 80 ? '#16a34a' : ($avgAccuracy >= 50 ? '#d97706' : '#dc2626');
            $accuracyBg = $avgAccuracy >= 80 ? '#f0fdf4' : ($avgAccuracy >= 50 ? '#fffbeb' : '#fef2f2');
            $accuracyBorder = $avgAccuracy >= 80 ? '#bbf7d0' : ($avgAccuracy >= 50 ? '#fef3c7' : '#fecaca');
            $accuracyIconColor = $avgAccuracy >= 80 ? '#15803d' : ($avgAccuracy >= 50 ? '#b45309' : '#b91c1c');
        @endphp
        <div class="cms-stat-card cms-stat-card--dynamic" style="--cms-stat-bg: {{ $accuracyBg }}; --cms-stat-border: {{ $accuracyBorder }}; --cms-stat-icon: {{ $accuracyIconColor }}; --cms-stat-value: {{ $accuracyColor }};">
            <div class="cms-stat-card__icon">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
            </div>
            <div>
                <span class="cms-stat-card__label">Chính xác TB</span>
                <span class="cms-stat-card__value">{{ $avgAccuracy }}%</span>
            </div>
        </div>

        <div class="cms-stat-card cms-stat-card--orange">
            <div class="cms-stat-card__icon">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                </svg>
            </div>
            <div>
                <span class="cms-stat-card__label">Người học</span>
                <span class="cms-stat-card__value">{{ number_format($realUniqueLearners) }}</span>
            </div>
        </div>
    </div>

    <div
        x-show="statsOpen"
        x-cloak
        class="cms-audio-stats-details"
        wire:key="audio-stats-details-{{ $record->id }}"
    >
    @if($statsDetailsLoaded)
    <div class="cms-tabs cms-tabs--lg">
        <input type="radio" name="audio_stats_tabs" id="tab-audio-stats" checked class="cms-tab-input" />
        <input type="radio" name="audio_stats_tabs" id="tab-audio-blanks" class="cms-tab-input" />
        <input type="radio" name="audio_stats_tabs" id="tab-audio-attempts-history" class="cms-tab-input" />
        <input type="radio" name="audio_stats_tabs" id="tab-audio-drafts" class="cms-tab-input" />
        <input type="radio" name="audio_stats_tabs" id="tab-audio-progress" class="cms-tab-input" />
        <input type="radio" name="audio_stats_tabs" id="tab-audio-comments" class="cms-tab-input" />

        <div class="cms-tab-headers">
            <label for="tab-audio-stats" class="cms-tab-header">⚡ Chỉ số</label>
            <label for="tab-audio-blanks" class="cms-tab-header">🔤 Từ hay sai ({{ number_format($blankStatsSummary['wrong_blanks'] ?? 0) }})</label>
            <label for="tab-audio-attempts-history" class="cms-tab-header">✍️ Lịch sử làm bài ({{ $completedActivityCount }})</label>
            <label for="tab-audio-drafts" class="cms-tab-header">⏳ Bài đang làm dở ({{ $draftActivityCount }})</label>
            <label for="tab-audio-progress" class="cms-tab-header">🎧 Nghe ({{ $listenerTotalCount }})</label>
            <label for="tab-audio-comments" class="cms-tab-header">💬 Bình luận ({{ $commentTotal }})</label>
        </div>

        <div id="tab-content-audio-stats" class="cms-tab-content">
            @if($realClozeAttempts > 0 || ($record->total_plays ?? 0) > 0 || ($record->total_views ?? 0) > 0)
                <div class="cms-list-stack">
                    <div class="cms-kpi-row">
                        <span class="cms-kpi-row__label">Lượt xem</span>
                        <span class="cms-kpi-row__value">{{ number_format($record->total_views ?? 0) }}</span>
                    </div>
                    <div class="cms-kpi-row">
                        <span class="cms-kpi-row__label">Lượt phát</span>
                        <span class="cms-kpi-row__value">{{ number_format($record->total_plays ?? 0) }}</span>
                    </div>
                    <div class="cms-kpi-row">
                        <span class="cms-kpi-row__label">Lượt làm bài tập</span>
                        <span class="cms-kpi-row__value">{{ number_format($realClozeAttempts) }}</span>
                    </div>
                    <div class="cms-kpi-row">
                        <span class="cms-kpi-row__label">Lượt đạt ≥{{ $completionThreshold }}%</span>
                        <span class="cms-kpi-row__value">{{ number_format($realCompletions) }} / {{ number_format($realClozeAttempts) }}</span>
                    </div>
                    <div class="cms-kpi-row">
                        <span class="cms-kpi-row__label">Lượt làm lại (Retry)</span>
                        @php
                            $retryCount = max(0, $realClozeAttempts - $realUniqueLearners);
                        @endphp
                        <span class="cms-kpi-row__value">{{ number_format($retryCount) }}</span>
                    </div>
                </div>
            @else
                <div class="cms-empty">Chưa có chỉ số phân tích nâng cao</div>
            @endif
        </div>

        <div id="tab-content-audio-blanks" class="cms-tab-content">
            @if(($blankStatsSummary['wrong_blanks'] ?? 0) === 0)
                @if($realClozeAttempts > 0)
                    <div class="cms-empty">Đã có {{ number_format($realClozeAttempts) }} lượt làm bài — chưa ghi nhận ô trống nào bị sai (có thể do điểm cao hoặc dữ liệu cũ chưa được tổng hợp).</div>
                @else
                    <div class="cms-empty">Chưa có dữ liệu thống kê từ trống. Số liệu được cập nhật khi học viên nộp bài Cloze.</div>
                @endif
            @else
                <p class="cms-text-muted mb-3 text-xs leading-relaxed">
                    Chỉ liệt kê ô trống <strong>đã từng sai</strong>. Đánh giá theo tỷ lệ sai trên tổng lượt gặp (≥50%: Rất khó · ≥20%: Cần luyện · &lt;20%: Thỉnh thoảng sai). Tỷ lệ đúng + sai = 100%.
                </p>
                <div class="cms-stat-grid">
                    <div class="cms-stat-card cms-stat-card--sky">
                        <div class="cms-stat-card__icon">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h10M4 18h6"/></svg>
                        </div>
                        <div>
                            <span class="cms-stat-card__label">Ô hay sai</span>
                            <span class="cms-stat-card__value">{{ number_format($blankStatsSummary['wrong_blanks']) }}</span>
                        </div>
                    </div>
                    <div class="cms-stat-card cms-stat-card--danger">
                        <div class="cms-stat-card__icon">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </div>
                        <div>
                            <span class="cms-stat-card__label">Tổng lượt sai</span>
                            <span class="cms-stat-card__value">{{ number_format($blankStatsSummary['total_wrong']) }}</span>
                        </div>
                    </div>
                    <div class="cms-stat-card cms-stat-card--emerald">
                        <div class="cms-stat-card__icon">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        </div>
                        <div>
                            <span class="cms-stat-card__label">Tỷ lệ đúng (có trọng số)</span>
                            <span class="cms-stat-card__value">{{ $blankStatsSummary['avg_success_rate'] !== null ? $blankStatsSummary['avg_success_rate'] . '%' : '—' }}</span>
                        </div>
                    </div>
                </div>

                @include('filament.components.cloze-blank-stats-sort', ['selectId' => 'blank-stats-sort-preview'])

                <div class="cms-table-wrap">
                    <table class="cms-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Từ đúng</th>
                                <th>Ô trống</th>
                                <th>Ngữ cảnh</th>
                                <th>Lượt gặp</th>
                                <th>Đúng</th>
                                <th>Sai</th>
                                <th>Tỷ lệ sai</th>
                                <th>Đánh giá</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($blankStatsRows as $index => $row)
                                @php
                                    $blank = $row['stat'];
                                    $errorRate = $row['error_rate'];
                                    $errorClass = $errorRate >= 50 ? 'cms-text-danger' : ($errorRate >= 20 ? 'cms-text-warning' : 'cms-text-muted');
                                    $difficulty = $row['difficulty'];
                                @endphp
                                <tr>
                                    <td class="cms-table__strong">{{ $index + 1 }}</td>
                                    <td class="cms-table__title">{{ $blank->correct_answer ?: '—' }}</td>
                                    <td class="cms-table__muted">{{ $row['position_label'] }}</td>
                                    <td class="cms-table__title cms-text-12" style="line-height:1.45;">{{ $row['context'] }}</td>
                                    <td class="cms-table__strong">{{ number_format($blank->attempt_count) }}</td>
                                    <td class="cms-table__strong cms-text-success">{{ number_format($row['correct_count']) }}</td>
                                    <td class="cms-table__strong cms-text-danger">{{ number_format($blank->wrong_count) }}</td>
                                    <td><span class="{{ $errorClass }}">{{ $errorRate }}%</span></td>
                                    <td><span class="cms-badge {{ $difficulty['badge'] }}">{{ $difficulty['label'] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($blankStatsHasMore)
                    <div style="margin-top: 0.75rem; text-align: center;">
                        <a href="{{ $blankStatsDetailUrl }}" target="_blank" class="cms-link cms-link--action">
                            Xem thêm {{ number_format(max(0, ($blankStatsSummary['wrong_blanks'] ?? 0) - \App\Services\Cloze\AudioClozeBlankStatsService::PREVIEW_LIMIT)) }} từ hay sai trong script
                        </a>
                    </div>
                @endif
            @endif
        </div>

        <div id="tab-content-audio-attempts-history" class="cms-tab-content">
            @include('filament.components.cloze-activity-tab-panel', [
                'activities' => $completedActivitiesPreview,
                'emptyMessage' => 'Chưa có lượt làm bài đã nộp',
                'hasMore' => $completedActivitiesHasMore,
                'moreCount' => $completedActivitiesMoreCount,
                'moreLabel' => 'lượt',
                'modalVar' => 'completedActivitiesModalOpen',
                'clozeReturnUrl' => $clozeReturnUrl,
            ])
        </div>

        <div id="tab-content-audio-drafts" class="cms-tab-content">
            @include('filament.components.cloze-activity-tab-panel', [
                'activities' => $draftActivitiesPreview,
                'emptyMessage' => 'Chưa có bài đang làm dở',
                'hasMore' => $draftActivitiesHasMore,
                'moreCount' => $draftActivitiesMoreCount,
                'moreLabel' => 'bài',
                'modalVar' => 'draftActivitiesModalOpen',
                'clozeReturnUrl' => $clozeReturnUrl,
            ])
        </div>

        <div id="tab-content-audio-progress" class="cms-tab-content">
            @if($listenerList->isEmpty())
                @if(($record->total_plays ?? 0) > 0 || ($record->total_views ?? 0) > 0)
                    <div class="cms-list-stack">
                        <div class="cms-kpi-row">
                            <span class="cms-kpi-row__label">Tổng lượt phát</span>
                            <span class="cms-kpi-row__value">{{ number_format($record->total_plays ?? 0) }}</span>
                        </div>
                        <div class="cms-kpi-row">
                            <span class="cms-kpi-row__label">Tổng lượt xem</span>
                            <span class="cms-kpi-row__value">{{ number_format($record->total_views ?? 0) }}</span>
                        </div>
                        <div class="cms-kpi-row">
                            <span class="cms-kpi-row__label">Học viên đã đăng nhập nghe</span>
                            <span class="cms-kpi-row__value">{{ number_format($listenerTotalCount) }}</span>
                        </div>
                    </div>
                    <p class="cms-text-subtle mt-3 text-xs leading-relaxed text-slate-500">
                        Lượt phát được ghi tổng hợp trên app (kể cả khách chưa đăng nhập). Danh sách bên dưới chỉ hiển thị học viên có tài khoản đã nghe bài này.
                    </p>
                @else
                    <div class="cms-empty">Chưa có học viên nào phát Audio</div>
                @endif
            @else
                @if(($record->total_plays ?? 0) > $listenerTotalCount)
                    <p class="cms-text-subtle mb-3 text-xs leading-relaxed text-slate-500">
                        {{ number_format($record->total_plays ?? 0) }} lượt phát tổng — trong đó {{ number_format($listenerTotalCount) }} học viên đăng nhập (phần còn lại có thể là khách hoặc lượt phát trước khi ghi nhận tài khoản).
                    </p>
                @endif
                <div class="cms-list-scroll">
                    @foreach($listenerList as $listener)
                        @php
                            $user = $listener->user;
                            $prog = $listener->progress;
                            $userUrl = $user ? \App\Filament\Support\CmsEntityUrls::user($user) : '#';
                            $avatar = $user ? \App\Filament\Support\CmsEntityUrls::userAvatarUrl($user) : 'https://ui-avatars.com/api/?name=U&background=4B2E2B&color=fff&size=128';
                            $timeStr = $listener->last_listened_at ? $listener->last_listened_at->diffForHumans() : '-';
                            $positionStr = null;
                            if ($prog && ($prog->last_position_ms ?? 0) > 0) {
                                $posMin = floor(($prog->last_position_ms ?? 0) / 60000);
                                $posSec = floor((($prog->last_position_ms ?? 0) % 60000) / 1000);
                                $positionStr = sprintf('%02d:%02d', $posMin, $posSec);
                            }
                        @endphp
                        <div class="cms-list-item">
                            <div class="cms-list-item__main">
                                <img src="{{ $avatar }}" class="cms-avatar cms-avatar--sm" alt="" />
                                <div class="cms-list-item__meta">
                                    @if($user)
                                        <a href="{{ $userUrl }}" target="_blank" class="cms-link cms-link--truncate">{{ $user->name }}</a>
                                    @else
                                        <span class="cms-text-muted">Học viên ẩn danh</span>
                                    @endif
                                    <div class="cms-text-subtle cms-text-mono">Nghe lần cuối {{ $timeStr }}</div>
                                </div>
                            </div>
                            <div class="cms-list-item__side">
                                @if($positionStr)
                                    <div class="cms-table__strong cms-text-10">Dừng ở {{ $positionStr }}</div>
                                @else
                                    <div class="cms-text-subtle cms-text-10">Đã nghe</div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div id="tab-content-audio-comments" class="cms-tab-content">
            @if(count($comments) === 0)
                <div class="cms-empty">Chưa có bình luận nào</div>
            @else
                @if($canManageComments ?? false)
                    <div class="cms-comment-moderation-hint">
                        Kiểm duyệt trực tiếp: <strong>👁️ Duyệt/Ẩn</strong> · <strong>🚫 Khóa</strong> · <strong>🗑️ Xóa</strong> · <strong>Trả lời</strong>
                        @if(($commentReportedCount ?? 0) > 0)
                            · <span class="cms-badge cms-badge--danger cms-text-8">{{ $commentReportedCount }} bình luận có báo cáo</span>
                        @endif
                    </div>
                @endif
                <div class="cms-list-scroll cms-list-scroll--comments">
                    @foreach($commentPreview as $comment)
                        @include('filament.components.comment-tree-node', [
                            'comment' => $comment,
                            'showActions' => (bool) $canManageComments,
                            'contentMaxLength' => $commentContentPreviewLength,
                        ])
                    @endforeach
                </div>

                @if($commentsHasMore)
                    <div style="margin-top: 0.75rem; text-align: center;">
                        <button type="button" @click="commentsModalOpen = true" class="cms-link cms-link--action">
                            Xem thêm {{ number_format(max(0, $commentRootCount - \App\Services\Comment\CommentService::PREVIEW_LIMIT)) }} bình luận gốc & trả lời
                        </button>
                    </div>
                @elseif(auth()->user()?->can('update_comments') || auth()->user()?->can('delete_comments'))
                    <div style="margin-top: 0.75rem; text-align: center;">
                        <button type="button" @click="commentsModalOpen = true" class="cms-link cms-link--action">
                            Trả lời & quản lý bình luận
                        </button>
                    </div>
                @endif
            @endif
        </div>
    </div>
    @else
        <div class="cms-empty py-8 text-sm" wire:loading wire:target="loadStatsDetails">
            Đang tải chi tiết phân tích…
        </div>
    @endif

    @if($statsDetailsLoaded && isset($comments) && count($comments) > 0)
        <div
            x-show="commentsModalOpen"
            x-cloak
            x-transition.opacity
            class="cms-comments-modal-overlay cms-comments-modal-overlay--in-page"
            @click.self="commentsModalOpen = false"
        >
            <div class="cms-comments-modal" role="dialog" aria-modal="true" aria-labelledby="cms-comments-modal-title">
                <div class="cms-comments-modal__header">
                    <div>
                        <h3 id="cms-comments-modal-title" class="cms-comments-modal__title">Tất cả bình luận</h3>
                        <p class="cms-comments-modal__subtitle">{{ number_format($commentTotal) }} bình luận · {{ number_format($commentRootCount) }} chủ đề</p>
                    </div>
                    <button type="button" @click="commentsModalOpen = false" class="cms-comments-modal__close" aria-label="Đóng">
                        ✕
                    </button>
                </div>
                <div class="cms-comments-modal__body cms-modal-scroll" wire:key="audio-comments-modal-{{ $record->id ?? 'x' }}">
                    @foreach($comments as $comment)
                        @include('filament.components.comment-tree-node', [
                            'comment' => $comment,
                            'showActions' => (bool) ($canManageComments ?? false),
                        ])
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    @if($statsDetailsLoaded && ($completedActivityCount ?? 0) > 0)
        <template x-teleport="body">
        <div
            x-show="completedActivitiesModalOpen"
            x-cloak
            x-transition.opacity
            class="cms-comments-modal-overlay"
            @click.self="completedActivitiesModalOpen = false"
        >
            <div class="cms-comments-modal cms-comments-modal--wide" role="dialog" aria-modal="true" aria-labelledby="cms-completed-activities-modal-title">
                <div class="cms-comments-modal__header">
                    <div>
                        <h3 id="cms-completed-activities-modal-title" class="cms-comments-modal__title">Lịch sử làm bài</h3>
                        <p class="cms-comments-modal__subtitle">{{ number_format($completedActivityCount) }} lượt đã nộp · bấm card để xem chi tiết</p>
                    </div>
                    <button type="button" @click="completedActivitiesModalOpen = false" class="cms-comments-modal__close" aria-label="Đóng">
                        ✕
                    </button>
                </div>
                <div class="cms-comments-modal__body cms-modal-scroll">
                    <div class="cms-media-grid">
                        @foreach($completedActivitiesAll as $activity)
                            @include('filament.components.cloze-activity-media-card', [
                                'activity' => $activity,
                                'clozeReturnUrl' => $clozeReturnUrl,
                            ])
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        </template>
    @endif

    @if($statsDetailsLoaded && ($draftActivityCount ?? 0) > 0)
        <template x-teleport="body">
        <div
            x-show="draftActivitiesModalOpen"
            x-cloak
            x-transition.opacity
            class="cms-comments-modal-overlay"
            @click.self="draftActivitiesModalOpen = false"
        >
            <div class="cms-comments-modal cms-comments-modal--wide" role="dialog" aria-modal="true" aria-labelledby="cms-draft-activities-modal-title">
                <div class="cms-comments-modal__header">
                    <div>
                        <h3 id="cms-draft-activities-modal-title" class="cms-comments-modal__title">Bài đang làm dở</h3>
                        <p class="cms-comments-modal__subtitle">{{ number_format($draftActivityCount) }} bài chưa nộp · bấm card để xem chi tiết</p>
                    </div>
                    <button type="button" @click="draftActivitiesModalOpen = false" aria-label="Đóng" class="cms-comments-modal__close">
                        ✕
                    </button>
                </div>
                <div class="cms-comments-modal__body cms-modal-scroll">
                    <div class="cms-media-grid">
                        @foreach($draftActivitiesAll as $activity)
                            @include('filament.components.cloze-activity-media-card', [
                                'activity' => $activity,
                                'clozeReturnUrl' => $clozeReturnUrl,
                            ])
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        </template>
    @endif
    </div>
</div>
@endif
