@php
    $accuracyClass = $review['accuracy'] >= 80 ? 'cms-text-success' : ($review['accuracy'] >= 50 ? 'cms-text-warning' : 'cms-text-danger');
    $stats = $review['stats'];
    $totalBlanks = max((int) ($stats['total'] ?? 0), 1);
    $correctPct = round(($stats['correct'] / $totalBlanks) * 100, 1);
    $incorrectPct = round(($stats['incorrect'] / $totalBlanks) * 100, 1);
    $missingPct = round(($stats['missing'] / $totalBlanks) * 100, 1);
    $isDraft = !empty($review['is_draft']);
    $exerciseTitle = trim((string) ($review['exercise_title'] ?? ''));
    $showExercise = $exerciseTitle !== '' && $exerciseTitle !== '—';
@endphp

<div class="cms-cloze-review">
    @if(!empty($review['user']) || !empty($review['audio']))
        <div class="cms-cloze-review__links">
            @if(!empty($review['user']))
                {!! \App\Filament\Support\CmsEntityUrls::userCardHtml($review['user'], 'Học viên') !!}
            @endif
            @if(!empty($review['audio']))
                {!! \App\Filament\Support\CmsEntityUrls::audioCardHtml($review['audio'], 'Bài nghe') !!}
            @endif
        </div>
    @endif

    <div class="cms-cloze-review__meta">
        @if($isDraft)
            <span class="cms-badge cms-badge--info">{{ $review['status_label'] ?? 'Đang làm dở' }}</span>
        @else
            <span class="cms-badge cms-badge--success">{{ $review['status_label'] ?? 'Hoàn thành' }}</span>
        @endif
        <span class="cms-badge {{ ($review['level'] ?? 'easy') === 'hard' ? 'cms-badge--danger' : 'cms-badge--warning' }}">
            {{ $review['level_label'] }}
        </span>
        <span class="cms-cloze-review__meta-item">{{ $stats['total'] }} ô trống</span>
        @if($showExercise)
            <span class="cms-cloze-review__meta-item">Bài tập: <strong>{{ $exerciseTitle }}</strong></span>
        @endif
        @if($isDraft)
            <span class="cms-cloze-review__meta-item">Cập nhật: <strong>{{ $review['last_updated_at'] ?? '—' }}</strong></span>
        @else
            <span class="cms-cloze-review__meta-item">Nộp lúc: <strong>{{ $review['completed_at'] ?? '—' }}</strong></span>
        @endif
    </div>

    <div class="cms-cloze-review__score-panel">
        <div class="cms-cloze-review__accuracy">
            <div class="cms-cloze-review__accuracy-value {{ $accuracyClass }}">{{ number_format($review['accuracy'], 1) }}%</div>
            <div class="cms-cloze-review__accuracy-label">Độ chính xác</div>
            <div class="cms-cloze-review__accuracy-sub">{{ $review['correct_words'] }}/{{ $review['total_words'] }} từ đúng</div>
        </div>

        <div class="cms-cloze-review__breakdown">
            <div class="cms-cloze-review__meter" role="presentation" aria-hidden="true">
                @if($correctPct > 0)
                    <span class="cms-cloze-review__meter-seg cms-cloze-review__meter-seg--correct" style="width: {{ $correctPct }}%"></span>
                @endif
                @if($incorrectPct > 0)
                    <span class="cms-cloze-review__meter-seg cms-cloze-review__meter-seg--incorrect" style="width: {{ $incorrectPct }}%"></span>
                @endif
                @if($missingPct > 0)
                    <span class="cms-cloze-review__meter-seg cms-cloze-review__meter-seg--missing" style="width: {{ $missingPct }}%"></span>
                @endif
            </div>

            <div class="cms-cloze-review__stats">
                <div class="cms-cloze-review__stat cms-cloze-review__stat--correct">
                    <span class="cms-cloze-review__stat-value">{{ $stats['correct'] }}</span>
                    <span class="cms-cloze-review__stat-label">Đúng</span>
                </div>
                <div class="cms-cloze-review__stat cms-cloze-review__stat--incorrect">
                    <span class="cms-cloze-review__stat-value">{{ $stats['incorrect'] }}</span>
                    <span class="cms-cloze-review__stat-label">Sai</span>
                </div>
                <div class="cms-cloze-review__stat cms-cloze-review__stat--missing">
                    <span class="cms-cloze-review__stat-value">{{ $stats['missing'] }}</span>
                    <span class="cms-cloze-review__stat-label">Thiếu</span>
                </div>
                <div class="cms-cloze-review__stat cms-cloze-review__stat--reward">
                    <span class="cms-cloze-review__stat-value">
                        @if($isDraft)
                            {{ number_format((int) ($review['answered_count'] ?? 0)) }}
                        @else
                            {{ number_format((float) ($review['accuracy'] ?? 0), 1) }}%
                        @endif
                    </span>
                    <span class="cms-cloze-review__stat-label">{{ $isDraft ? 'Ô đã điền' : 'Độ chính xác' }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="cms-summary-card cms-cloze-review__table-card">
        <div class="cms-summary-card__title">Chi tiết từng ô trống</div>
        <div class="cms-table-wrap">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>Ô trống</th>
                        <th>Đáp án học viên</th>
                        <th>Đáp án đúng</th>
                        <th>Kết quả</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($review['rows'] as $row)
                        <tr>
                            <td class="cms-table__strong">#{{ $row['blank_number'] }}</td>
                            <td class="cms-table__title">{{ $row['user_answer'] }}</td>
                            <td>{{ $row['correct_answer'] }}</td>
                            <td>
                                @if ($row['status'] === 'correct')
                                    <span class="cms-badge cms-badge--success">Đúng</span>
                                @elseif ($row['status'] === 'missing')
                                    <span class="cms-badge cms-badge--warning">Thiếu</span>
                                @else
                                    <span class="cms-badge cms-badge--danger">Sai</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="cms-table__empty">
                            <td colspan="4">Không có dữ liệu câu trả lời</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
