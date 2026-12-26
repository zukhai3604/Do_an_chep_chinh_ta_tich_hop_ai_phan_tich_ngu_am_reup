<?php

namespace App\Filament\Widgets\Analytics;

use Filament\Widgets\Widget;

class InsightSectionHeading extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected string $view = 'filament.widgets.analytics.section-heading';

    protected int|string|array $columnSpan = 'full';

    public string $title = '';

    protected function getViewData(): array
    {
        return [
            'title' => $this->title,
        ];
    }
}
