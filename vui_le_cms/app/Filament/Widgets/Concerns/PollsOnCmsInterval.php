<?php

namespace App\Filament\Widgets\Concerns;

trait PollsOnCmsInterval
{
    protected function getPollingInterval(): ?string
    {
        return config('cms_performance.widget_poll_interval');
    }
}
