<?php

namespace App\Filament\Concerns;

use App\Services\Media\CloudinaryMediaService;
use Illuminate\Support\Facades\Log;

trait NormalizesCloudinaryAssets
{
    protected function normalizeCloudinaryAssets(): void
    {
        try {
            app(CloudinaryMediaService::class)->normalizeRegisteredAssets($this->record->fresh());
        } catch (\Throwable $e) {
            Log::warning('[CMS] Cloudinary folder normalize skipped', [
                'page'  => static::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
