<?php

namespace App\Filament\Widgets\Analytics;

class DashboardActivityTimelineChart extends ActivityTimelineChart
{
    protected static bool $isDiscovered = false;

    public ?string $filter = '7d';

    protected ?string $pollingInterval = '120s';

    protected ?string $maxHeight = '300px';

    public function getHeading(): string | \Illuminate\Contracts\Support\Htmlable | null
    {
        return 'Hoạt động 7 ngày qua';
    }

    public function getDescription(): string | \Illuminate\Contracts\Support\Htmlable | null
    {
        return 'Lượt phát, làm bài và học viên active theo ngày.';
    }

    protected function getFilters(): ?array
    {
        return null;
    }
}
