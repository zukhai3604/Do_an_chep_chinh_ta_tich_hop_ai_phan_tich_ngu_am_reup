<?php

namespace App\Filament\Resources\Banners\Pages;

use App\Enums\BannerPlacement;
use App\Filament\Resources\Banners\BannerResource;
use App\Filament\Widgets\BannerListPreview;
use App\Models\Banner;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class ListBanners extends ListRecords
{
    protected static string $resource = BannerResource::class;

    public function getTabs(): array
    {
        return [
            'homepage' => Tab::make('Trang chủ')
                ->icon('heroicon-o-home')
                ->badge(fn (): int => Banner::query()->where('placement', BannerPlacement::Homepage->value)->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('placement', BannerPlacement::Homepage->value)),

            'explore' => Tab::make('Khám phá')
                ->icon('heroicon-o-sparkles')
                ->badge(fn (): int => Banner::query()->where('placement', BannerPlacement::Explore->value)->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('placement', BannerPlacement::Explore->value)),
        ];
    }

    public function activeBannerTab(): BannerPlacement
    {
        return match ($this->activeTab ?? 'homepage') {
            'explore' => BannerPlacement::Explore,
            default => BannerPlacement::Homepage,
        };
    }

    public function getSubheading(): string|Htmlable|null
    {
        return match ($this->activeTab ?? 'homepage') {
            'explore' => 'Banner carousel tab Khám phá — cao 140px, tỉ lệ 2.4:1.',
            default => 'Banner carousel tab Trang chủ — cao 120px, tỉ lệ 2.8:1 (không tính slide streak).',
        };
    }

    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        $this->isTableReordering = false;
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        $placement = $this->activeBannerTab();

        return [
            Actions\Action::make('toggleReorder')
                ->label(fn (): string => $this->isTableReordering() ? 'Lưu thứ tự' : 'Sắp xếp thứ tự')
                ->icon(fn (): string => $this->isTableReordering() ? 'heroicon-o-check' : 'heroicon-o-bars-arrow-up')
                ->color(fn (): string => $this->isTableReordering() ? 'success' : 'gray')
                ->button()
                ->visible(fn (): bool => auth()->user()?->can('update_banners') ?? false)
                ->action(function (): void {
                    $this->toggleTableReordering();
                }),
            Actions\Action::make('setting_speed')
                ->label('Tốc độ chuyển ảnh')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->visible(fn (): bool => ! $this->isTableReordering())
                ->form($this->transitionSpeedFormSchema($placement))
                ->fillForm(fn (): array => $this->loadTransitionSpeedSettings($placement))
                ->action(function (array $data) use ($placement): void {
                    $this->saveTransitionSpeedSettings($placement, $data);
                    \Filament\Notifications\Notification::make()
                        ->title('Đã cập nhật tốc độ chuyển ảnh!')
                        ->success()
                        ->send();
                }),
            Actions\Action::make('createBanner')
                ->label(fn (): string => $this->activeBannerTab() === BannerPlacement::Explore
                    ? 'Tạo banner Khám phá'
                    : 'Tạo banner Trang chủ')
                ->icon('heroicon-m-plus')
                ->color('primary')
                ->button()
                ->visible(fn (): bool => ! $this->isTableReordering() && (auth()->user()?->can('create_banners') ?? false))
                ->url(fn (): string => BannerResource::getUrl('create', [
                    'placement' => $this->activeBannerTab()->value,
                    'tab' => $this->activeTab ?? 'homepage',
                ])),
        ];
    }

    public function getWidgetData(): array
    {
        return [
            ...parent::getWidgetData(),
            'activeTab' => $this->activeTab ?? 'homepage',
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            BannerListPreview::class,
        ];
    }


    protected function transitionSpeedFormSchema(BannerPlacement $placement): array
    {
        $field = $placement === BannerPlacement::Explore
            ? 'explore_transition_speed'
            : 'transition_speed';

        $label = $placement === BannerPlacement::Explore
            ? 'Khám phá — thời gian tự động chuyển (giây)'
            : 'Trang chủ — thời gian tự động chuyển (giây)';

        $helper = $placement === BannerPlacement::Explore
            ? 'Banner tab Khám phá. Nhập 0 để tắt tự động chuyển.'
            : 'Banner tab Trang chủ (không tính slide streak). Nhập 0 để tắt.';

        return [
            \Filament\Forms\Components\TextInput::make($field)
                ->label($label)
                ->helperText($helper)
                ->numeric()
                ->default(3)
                ->required()
                ->minValue(0)
                ->maxValue(60),
        ];
    }


    protected function loadTransitionSpeedSettings(BannerPlacement $placement): array
    {
        $defaults = [
            'transition_speed' => 3,
            'explore_transition_speed' => 3,
        ];

        if (! Storage::disk('local')->exists('banner_settings.json')) {
            return $defaults;
        }

        $settings = json_decode(Storage::disk('local')->get('banner_settings.json'), true);

        if (! is_array($settings)) {
            return $defaults;
        }

        return [
            'transition_speed' => (int) ($settings['transition_speed'] ?? 3),
            'explore_transition_speed' => (int) ($settings['explore_transition_speed'] ?? $settings['transition_speed'] ?? 3),
        ];
    }


    protected function saveTransitionSpeedSettings(BannerPlacement $placement, array $data): void
    {
        $existing = $this->loadTransitionSpeedSettings($placement);

        if ($placement === BannerPlacement::Explore) {
            $existing['explore_transition_speed'] = (int) ($data['explore_transition_speed'] ?? 3);
        } else {
            $existing['transition_speed'] = (int) ($data['transition_speed'] ?? 3);
        }

        Storage::disk('local')->put(
            'banner_settings.json',
            json_encode($existing, JSON_PRETTY_PRINT)
        );
    }
}
