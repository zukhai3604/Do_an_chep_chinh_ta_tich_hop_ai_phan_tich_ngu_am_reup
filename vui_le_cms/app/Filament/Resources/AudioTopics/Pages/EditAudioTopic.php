<?php

namespace App\Filament\Resources\AudioTopics\Pages;

use App\Filament\Concerns\NormalizesCloudinaryAssets;
use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\AudioTopics\AudioTopicResource;

class EditAudioTopic extends CmsEditRecord
{
    use NormalizesCloudinaryAssets;

    protected static string $resource = AudioTopicResource::class;

    protected function afterSave(): void
    {
        $this->normalizeCloudinaryAssets();
    }
}
