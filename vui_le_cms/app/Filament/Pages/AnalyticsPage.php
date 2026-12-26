<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;


class AnalyticsPage extends BaseDashboard
{
    protected static string $routePath = '/analytics';

    protected static bool $shouldRegisterNavigation = false;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function mount(): void
    {
        $this->redirect(Dashboard::getUrl(), navigate: true);
    }
}
