<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Widgets\Concerns\PollsOnCmsInterval;
use App\Services\Analytics\LiveActivityService;
use Filament\Widgets\Widget;

class LiveActivityFeed extends Widget
{
    use PollsOnCmsInterval;

    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.analytics.live-activity-feed';
    protected int|string|array $columnSpan = 1;

    public function getFeed(): array
    {
        return app(LiveActivityService::class)->getFeed(15);
    }
}
