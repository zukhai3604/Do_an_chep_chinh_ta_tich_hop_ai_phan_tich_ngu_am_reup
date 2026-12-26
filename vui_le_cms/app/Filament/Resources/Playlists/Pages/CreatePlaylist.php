<?php

namespace App\Filament\Resources\Playlists\Pages;

use App\Filament\Concerns\NormalizesCloudinaryAssets;
use App\Filament\Concerns\ProvidesCloudinaryUploadKey;
use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\Playlists\PlaylistResource;

class CreatePlaylist extends CmsCreateRecord
{
    use NormalizesCloudinaryAssets;
    use ProvidesCloudinaryUploadKey;

    protected static string $resource = PlaylistResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = 'system';

        return $this->assignProvisionalRecordId($data);
    }

    protected function afterCreate(): void
    {
        $this->normalizeCloudinaryAssets();
    }
}
