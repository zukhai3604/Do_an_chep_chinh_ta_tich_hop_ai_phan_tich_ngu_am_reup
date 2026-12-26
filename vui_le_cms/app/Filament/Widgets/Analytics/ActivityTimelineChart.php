<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\ActivityTimelineService;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

class ActivityTimelineChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected ?string $pollingInterval = '120s';
    protected int|string|array $columnSpan = 'full';
    protected ?string $maxHeight = '320px';


    public ?string $filter = '7d';

    protected function getFilters(): ?array
    {
        return [
            '7d'  => '7 ngày',
            '30d' => '30 ngày',
            '90d' => '90 ngày',
            '7h'  => '7 ngày · theo giờ',
            '30h' => '30 ngày · theo giờ',
        ];
    }

    public function getHeading(): string | Htmlable | null
    {
        return $this->isHourlyView()
            ? 'Khung giờ hoạt động'
            : 'Biểu đồ hoạt động theo ngày';
    }

    public function getDescription(): string | Htmlable | null
    {
        $service = app(ActivityTimelineService::class);

        if ($this->isHourlyView()) {
            $days = $this->hourlyDays();
            $data = $service->getHourlyPattern($days);
            $peak = $data['peak'];

            if (($peak['plays']['value'] + $peak['attempts']['value'] + $peak['users']['value']) === 0) {
                return "Chưa có dữ liệu hoạt động trong {$days} ngày qua. Số liệu cập nhật khi học viên nghe audio hoặc làm bài trên app.";
            }

            return sprintf(
                '%d ngày qua — Cao điểm: %s (%s lượt) · %s (%s lượt) · %s (%s học viên)',
                $days,
                $peak['plays']['label'],
                number_format($peak['plays']['value']),
                $peak['attempts']['label'],
                number_format($peak['attempts']['value']),
                $peak['users']['label'],
                number_format($peak['users']['value']),
            );
        }

        $days = $this->dailyDays();

        return "Tổng lượt nghe, làm bài và học viên active trong {$days} ngày qua (theo ngày).";
    }

    protected function getData(): array
    {
        $service = app(ActivityTimelineService::class);

        if ($this->isHourlyView()) {
            $data = $service->getHourlyPattern($this->hourlyDays());
        } else {
            $data = $service->getTimeline($this->dailyDays());
        }

        return [
            'datasets' => [
                [
                    'label'            => 'Lượt Nghe Audio',
                    'data'             => $data['plays'],
                    'borderColor'      => '#6366f1',
                    'backgroundColor'  => $this->isHourlyView() ? 'rgba(99, 102, 241, 0.65)' : 'rgba(99, 102, 241, 0.1)',
                    'fill'             => ! $this->isHourlyView(),
                    'tension'          => 0.35,
                    'borderWidth'      => $this->isHourlyView() ? 0 : 2,
                    'pointRadius'      => $this->isHourlyView() ? 0 : 0,
                    'pointHoverRadius' => 4,
                    'borderRadius'     => $this->isHourlyView() ? 4 : 0,
                ],
                [
                    'label'            => 'Lượt Làm Bài',
                    'data'             => $data['attempts'],
                    'borderColor'      => '#f59e0b',
                    'backgroundColor'  => $this->isHourlyView() ? 'rgba(245, 158, 11, 0.65)' : 'rgba(245, 158, 11, 0.1)',
                    'fill'             => ! $this->isHourlyView(),
                    'tension'          => 0.35,
                    'borderWidth'      => $this->isHourlyView() ? 0 : 2,
                    'pointRadius'      => 0,
                    'pointHoverRadius' => 4,
                    'borderRadius'     => $this->isHourlyView() ? 4 : 0,
                ],
                [
                    'label'            => 'Học Viên Hoạt Động',
                    'data'             => $data['users'],
                    'borderColor'      => '#10b981',
                    'backgroundColor'  => $this->isHourlyView() ? 'rgba(16, 185, 129, 0.55)' : 'rgba(16, 185, 129, 0.1)',
                    'fill'             => ! $this->isHourlyView(),
                    'tension'          => 0.35,
                    'borderWidth'      => $this->isHourlyView() ? 0 : 2,
                    'pointRadius'      => 0,
                    'pointHoverRadius' => 4,
                    'borderRadius'     => $this->isHourlyView() ? 4 : 0,
                ],
            ],
            'labels' => $data['labels'],
        ];
    }

    protected function getType(): string
    {
        return $this->isHourlyView() ? 'bar' : 'line';
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => ['position' => 'top'],
                'tooltip' => [
                    'mode' => 'index',
                    'intersect' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'title' => [
                        'display' => true,
                        'text' => $this->isHourlyView() ? 'Tổng trong khung giờ (N ngày)' : 'Số lượng / ngày',
                    ],
                    'grid' => ['color' => 'rgba(148, 163, 184, 0.12)'],
                ],
                'x' => [
                    'title' => [
                        'display' => $this->isHourlyView(),
                        'text' => 'Giờ trong ngày (Asia/Ho_Chi_Minh)',
                    ],
                    'grid' => ['display' => false],
                    'ticks' => [
                        'maxRotation' => 0,
                        'autoSkip' => ! $this->isHourlyView(),
                    ],
                ],
            ],
            'interaction' => [
                'mode' => 'index',
                'intersect' => false,
            ],
        ];
    }

    private function isHourlyView(): bool
    {
        return str_ends_with($this->filter ?? '30h', 'h');
    }

    private function hourlyDays(): int
    {
        return (int) rtrim($this->filter ?? '30h', 'h');
    }

    private function dailyDays(): int
    {
        return (int) rtrim($this->filter ?? '30d', 'd');
    }
}
