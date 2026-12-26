<?php

namespace App\Filament\Widgets\Analytics;

use App\Filament\Widgets\Concerns\PollsOnCmsInterval;
use App\Services\Analytics\UserPresenceService;
use Filament\Widgets\Widget;

class OnlineLearnersWidget extends Widget
{
    use PollsOnCmsInterval;

    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.analytics.online-learners';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 1;

    public function getOnlineCount(): int
    {
        return app(UserPresenceService::class)->countOnlineLearners();
    }

    public function getOnlineLearners(): \Illuminate\Support\Collection
    {
        return app(UserPresenceService::class)->listOnlineLearners();
    }

    public function getWindowMinutes(): int
    {
        return app(UserPresenceService::class)->onlineWindowMinutes();
    }
}
