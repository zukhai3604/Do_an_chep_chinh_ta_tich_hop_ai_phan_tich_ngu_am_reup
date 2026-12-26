<?php

namespace App\Filament\Widgets\Analytics;

use Illuminate\Contracts\Support\Htmlable;

class DashboardGlanceChart extends ActivityTimelineChart
{
    protected static bool $isDiscovered = false;

    public ?string $filter = '7d';

    protected ?string $pollingInterval = '120s';

    protected ?string $maxHeight = '280px';

    public function getHeading(): string | Htmlable | null
    {
        return 'Tổng quan nhanh';
    }

    public function getDescription(): string | Htmlable | null
    {
        return 'Lướt xu hướng lượt nghe, làm bài và học viên active. Đổi khung thời gian nếu cần.';
    }
}
