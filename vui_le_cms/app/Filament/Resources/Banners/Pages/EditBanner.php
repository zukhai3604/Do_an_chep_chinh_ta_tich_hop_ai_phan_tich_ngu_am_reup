<?php

namespace App\Filament\Resources\Banners\Pages;

use App\Enums\BannerPlacement;
use App\Filament\Concerns\NormalizesCloudinaryAssets;
use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\Banners\BannerResource;
use Filament\Actions;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class EditBanner extends CmsEditRecord
{
    use NormalizesCloudinaryAssets;

    protected static string $resource = BannerResource::class;

    public function form(Schema $schema): Schema
    {
        return BannerResource::configureForm($schema, $this->resolvePlacement());
    }

    public function getTitle(): string|Htmlable
    {
        return 'Sửa Banner ' . $this->resolvePlacement()->label();
    }

    protected function resolvePlacement(): BannerPlacement
    {
        return BannerPlacement::tryFrom((string) ($this->record->placement ?? '')) ?? BannerPlacement::Homepage;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['placement'] = $this->resolvePlacement()->value;

        return $data;
    }

    protected function afterSave(): void
    {
        $this->normalizeCloudinaryAssets();
    }

    protected function getEditHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function backToListUrl(): string
    {
        $tab = $this->resolvePlacement() === BannerPlacement::Explore ? 'explore' : 'homepage';

        return static::getResource()::getUrl('index', ['tab' => $tab]);
    }
}
