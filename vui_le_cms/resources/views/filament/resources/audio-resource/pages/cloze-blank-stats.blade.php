@php
    $summary = $summary ?? [];
    $rows = $rows ?? collect();
@endphp

<x-filament-panels::page>
    <div class="cms-tabs cms-tabs--lg">
        <div class="cms-stat-grid">
            <div class="cms-stat-card cms-stat-card--sky">
                <div class="cms-stat-card__icon">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h10M4 18h6"/></svg>
                </div>
                <div>
                    <span class="cms-stat-card__label">Ô hay sai</span>
                    <span class="cms-stat-card__value">{{ number_format($summary['wrong_blanks'] ?? 0) }}</span>
                </div>
            </div>
            <div class="cms-stat-card cms-stat-card--danger">
                <div class="cms-stat-card__icon">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </div>
                <div>
                    <span class="cms-stat-card__label">Tổng lượt sai</span>
                    <span class="cms-stat-card__value">{{ number_format($summary['total_wrong'] ?? 0) }}</span>
                </div>
            </div>
            <div class="cms-stat-card cms-stat-card--emerald">
                <div class="cms-stat-card__icon">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                </div>
                <div>
                    <span class="cms-stat-card__label">Tỷ lệ đúng (có trọng số)</span>
                    <span class="cms-stat-card__value">{{ isset($summary['avg_success_rate']) && $summary['avg_success_rate'] !== null ? $summary['avg_success_rate'] . '%' : '—' }}</span>
                </div>
            </div>
        </div>

        <div class="cms-summary-card">
            <div class="cms-summary-card__title">Danh sách từ trống hay sai</div>
            <p class="cms-text-muted" style="font-size:12px;margin:0 0 0.75rem;">
                Chỉ hiển thị ô trống <strong>đã từng sai</strong>. <strong>Ô trống #N</strong> là thứ tự trong bài (Gợi ý/Khó).
                Đánh giá: ≥50% sai = Rất khó · ≥20% = Cần luyện · &lt;20% = Thỉnh thoảng sai. Tỷ lệ đúng + sai = 100%.
            </p>

            @if($rows->isEmpty())
                <div class="cms-empty">Chưa có dữ liệu thống kê từ trống.</div>
            @else
                @include('filament.components.cloze-blank-stats-sort', [
                    'wireModel' => 'sortBy',
                    'selectId' => 'blank-stats-sort-detail',
                ])

                <div class="cms-table-wrap">
                    <table class="cms-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Từ đúng</th>
                                <th>Ô trống</th>
                                <th>Ngữ cảnh trong script</th>
                                <th>Lượt gặp</th>
                                <th>Lượt đúng</th>
                                <th>Lượt sai</th>
                                <th>Tỷ lệ sai</th>
                                <th>Đánh giá</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $index => $row)
                                @php
                                    /** @var \App\Models\ClozeBlankStatistic $blank */
                                    $blank = $row['stat'];
                                    $errorRate = $row['error_rate'];
                                    $errorClass = $errorRate >= 50 ? 'cms-text-danger' : ($errorRate >= 20 ? 'cms-text-warning' : 'cms-text-muted');
                                    $difficulty = $row['difficulty'];
                                @endphp
                                <tr>
                                    <td class="cms-table__strong">{{ $index + 1 }}</td>
                                    <td class="cms-table__title">{{ $blank->correct_answer ?: '—' }}</td>
                                    <td class="cms-table__muted">{{ $row['position_label'] }}</td>
                                    <td class="cms-table__title" style="font-size:12px;line-height:1.5;">{{ $row['context'] }}</td>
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
            @endif
        </div>
    </div>
</x-filament-panels::page>
