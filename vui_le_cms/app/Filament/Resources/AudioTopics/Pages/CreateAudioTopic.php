<?php

namespace App\Filament\Resources\AudioTopics\Pages;

use App\Filament\Concerns\NormalizesCloudinaryAssets;
use App\Filament\Concerns\ProvidesCloudinaryUploadKey;
use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\AudioTopics\AudioTopicResource;

class CreateAudioTopic extends CmsCreateRecord
{
    use NormalizesCloudinaryAssets;
    use ProvidesCloudinaryUploadKey;

    protected static string $resource = AudioTopicResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->assignProvisionalRecordId($data);
    }

    protected function afterCreate(): void
    {
        $this->normalizeCloudinaryAssets();
    }
}
