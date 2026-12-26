<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\TrendCalculationService;
use Filament\Widgets\ChartWidget;

class TrendingAudioChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected ?string $heading = 'Audio thịnh hành hôm nay';
    protected ?string $pollingInterval = '120s';
    protected int|string|array $columnSpan = 'full';
    protected ?string $maxHeight = '300px';

    protected function getData(): array
    {
        $audios = app(TrendCalculationService::class)->getHotAudios(10);

        $labels = [];
        $scores = [];
        $colors = [];

        foreach ($audios as $audio) {
            $labels[] = mb_substr($audio['title'], 0, 30);
            $scores[] = max(0, $audio['composite_score']);
            $colors[] = match ($audio['trend_badge']) {
                '🔥 Đang Hot'      => 'rgba(239, 68, 68, 0.8)',
                '🚀 Lên Xu Hướng' => 'rgba(245, 158, 11, 0.8)',
                '⚡ Mới Nổi'      => 'rgba(59, 130, 246, 0.8)',
                '❄️ Giảm Nhiệt'   => 'rgba(107, 114, 128, 0.5)',
                default           => 'rgba(156, 163, 175, 0.5)',
            };
        }

        return [
            'datasets' => [
                [
                    'label'           => 'Điểm Tổng Hợp',
                    'data'            => $scores,
                    'backgroundColor' => $colors,
                    'borderColor'     => $colors,
                    'borderWidth'     => 1,
                    'borderRadius'    => 4,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins'   => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'grid' => ['color' => 'rgba(148, 163, 184, 0.15)'],
                ],
                'y' => [
                    'grid' => ['display' => false],
                ],
            ],
        ];
    }
}
