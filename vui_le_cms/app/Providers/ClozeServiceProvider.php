<?php

namespace App\Providers;

use App\Services\Cloze\ClozeService;
use App\Services\Cloze\ClozeBlankGenerator;
use Illuminate\Support\ServiceProvider;

class ClozeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ClozeService::class, ClozeService::class);
        $this->app->singleton(ClozeBlankGenerator::class, ClozeBlankGenerator::class);
    }

    public function boot(): void
    {
        //
    }
}
