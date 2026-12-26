<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Analytics\AnalyticsExtendedKpiStats;
use App\Filament\Widgets\Analytics\DashboardGlanceChart;
use App\Filament\Widgets\Analytics\DashboardHotAudiosTable;
use App\Filament\Widgets\Analytics\DashboardKpiStats;
use App\Filament\Widgets\Analytics\HardestClozeTable;
use App\Filament\Widgets\Analytics\LiveActivityFeed;
use App\Filament\Widgets\Analytics\MostAttemptedClozeTable;
use App\Filament\Widgets\Analytics\MostLovedTable;
use App\Filament\Widgets\Analytics\MostReplayedTable;
use App\Filament\Widgets\Analytics\OnlineLearnersWidget;
use App\Filament\Widgets\Analytics\OperationalAlertsStats;
use App\Filament\Widgets\Analytics\TopPlaylistsTable;
use App\Filament\Widgets\Analytics\TrendingAudioChart;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Tổng quan';

    protected static ?string $navigationLabel = 'Tổng quan';

    protected static ?int $navigationSort = -2;

    protected array $extraBodyAttributes = [
        'class' => 'cms-insights',
    ];

    public static function trendsTabUrl(): string
    {
        return static::getUrl();
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Chart trên cùng để lướt — số liệu và bảng chi tiết theo từng mục bên dưới.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make($this->getColumns())
                ->extraAttributes(['class' => 'cms-insights-hero'])
                ->schema(fn (): array => $this->getWidgetsSchemaComponents([
                    DashboardGlanceChart::class,
                ])),

            $this->insightSection(
                'Cần xử lý',
                'Audio chờ duyệt, báo cáo và góp ý cần mod/admin xử lý.',
                'heroicon-o-bell-alert',
                [
                    OperationalAlertsStats::class,
                ],
            ),

            $this->insightSection(
                'Hôm nay',
                'Số liệu trong ngày. Chart trước bảng; mỗi bảng hiển thị top 5.',
                'heroicon-o-sun',
                [
                    DashboardKpiStats::class,
                    OnlineLearnersWidget::class,
                    LiveActivityFeed::class,
                    TrendingAudioChart::class,
                    DashboardHotAudiosTable::class,
                    TopPlaylistsTable::class,
                ],
            ),

            $this->insightSection(
                'Xu hướng & giữ chân',
                'Đăng ký mới, quay lại và khung giờ học — phạm vi 7–30 ngày.',
                'heroicon-o-arrow-trending-up',
                [
                    AnalyticsExtendedKpiStats::class,
                ],
            ),

            $this->insightSection(
                'Insight nội dung',
                'Tim, nghe lặp, cloze hot & khó — mỗi bảng top 5; cloze dùng dữ liệu 30 ngày.',
                'heroicon-o-light-bulb',
                [
                    MostLovedTable::class,
                    MostReplayedTable::class,
                    MostAttemptedClozeTable::class,
                    HardestClozeTable::class,
                ],
            ),
        ]);
    }


    protected function insightSection(string $heading, string $description, string $icon, array $widgets): Section
    {
        return Section::make($heading)
            ->description($description)
            ->icon($icon)
            ->columnSpanFull()
            ->extraAttributes(['class' => 'cms-insights-section'])
            ->schema([
                $this->widgetsGrid($widgets),
            ]);
    }


    protected function widgetsGrid(array $widgets): Grid
    {
        return Grid::make($this->getColumns())
            ->schema(fn (): array => $this->getWidgetsSchemaComponents($widgets));
    }

    public function getColumns(): int | array
    {
        return 2;
    }
}
