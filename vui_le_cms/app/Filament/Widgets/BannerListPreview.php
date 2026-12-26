<?php

namespace App\Filament\Widgets;

use App\Enums\BannerPlacement;
use App\Models\Banner;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class BannerListPreview extends Widget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.banner-list-preview';

    protected int|string|array $columnSpan = 'full';

    public ?string $activeTab = null;


    public function getHomeBanners(): Collection
    {
        return $this->getBannersFor(BannerPlacement::Homepage);
    }


    public function getExploreBanners(): Collection
    {
        return $this->getBannersFor(BannerPlacement::Explore);
    }

    public function getHomeTransitionSpeedSeconds(): int
    {
        return $this->getTransitionSpeedFor(BannerPlacement::Homepage);
    }

    public function getExploreTransitionSpeedSeconds(): int
    {
        return $this->getTransitionSpeedFor(BannerPlacement::Explore);
    }

    public function getImageUrl($path): string
    {
        if (! $path) {
            return '';
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        if (str_starts_with($path, 'banners/')) {
            return asset('storage/' . $path);
        }

        try {
            return app(\App\Services\Media\CloudinaryMediaService::class)
                ->generateOptimizedUrl($path, 'image');
        } catch (\Exception) {
            return '';
        }
    }


    protected function getBannersFor(BannerPlacement $placement): Collection
    {
        return Banner::query()
            ->where('placement', $placement->value)
            ->orderBy('sort_order')
            ->get();
    }

    protected function getTransitionSpeedFor(BannerPlacement $placement): int
    {
        $settings = $this->loadTransitionSpeedSettings();

        if ($placement === BannerPlacement::Explore) {
            return (int) ($settings['explore_transition_speed'] ?? $settings['transition_speed'] ?? 3);
        }

        return (int) ($settings['transition_speed'] ?? 3);
    }


    protected function loadTransitionSpeedSettings(): array
    {
        $defaults = [
            'transition_speed' => 3,
            'explore_transition_speed' => 3,
        ];

        if (! Storage::disk('local')->exists('banner_settings.json')) {
            return $defaults;
        }

        $decoded = json_decode(Storage::disk('local')->get('banner_settings.json'), true);

        return is_array($decoded) ? array_merge($defaults, $decoded) : $defaults;
    }
}
