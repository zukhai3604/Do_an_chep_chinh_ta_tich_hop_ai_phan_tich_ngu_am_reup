<?php

namespace App\Filament\Resources\Banners\Pages;

use App\Enums\BannerPlacement;
use App\Filament\Concerns\NormalizesCloudinaryAssets;
use App\Filament\Concerns\ProvidesCloudinaryUploadKey;
use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\Banners\BannerResource;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class CreateBanner extends CmsCreateRecord
{
    use NormalizesCloudinaryAssets;
    use ProvidesCloudinaryUploadKey;

    protected static string $resource = BannerResource::class;

    public function form(Schema $schema): Schema
    {
        return BannerResource::configureForm($schema, $this->resolvePlacement());
    }

    public function mount(): void
    {
        parent::mount();

        $this->form->fill([
            'placement' => $this->resolvePlacement()->value,
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Tạo Banner ' . $this->resolvePlacement()->label();
    }

    protected function resolvePlacement(): BannerPlacement
    {
        $fromQuery = request()->query('placement');

        return BannerPlacement::tryFrom((string) $fromQuery) ?? BannerPlacement::Homepage;
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = $this->assignProvisionalRecordId($data);
        $data['placement'] = $this->resolvePlacement()->value;

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->normalizeCloudinaryAssets();
    }

    protected function backToListUrl(): string
    {
        $tab = $this->resolvePlacement() === BannerPlacement::Explore ? 'explore' : 'homepage';

        return static::getResource()::getUrl('index', ['tab' => $tab]);
    }
}
