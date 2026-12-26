<?php

namespace App\Filament\Resources\AudioResource\Pages;

use App\Filament\Concerns\ProvidesCloudinaryUploadKey;
use App\Filament\Pages\CmsCreateRecord;
use App\Filament\Resources\AudioResource;
use App\Services\Audio\AudioService;
use Illuminate\Database\Eloquent\Model;

class CreateAudio extends CmsCreateRecord
{
    use ProvidesCloudinaryUploadKey;

    protected static string $resource = AudioResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->assignProvisionalRecordId($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $service = app(AudioService::class);

        $data['user_id'] = auth()->id();

        return $service->store(auth()->id(), $data, fromCms: true);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }

    protected function afterCreate(): void
    {
        app(\App\Services\Audio\AudioDurationTagService::class)
            ->syncForAudio($this->record->fresh());

        try {
            app(\App\Services\Media\CloudinaryMediaService::class)->normalizeRegisteredAssets($this->record->fresh());
            $this->record->refresh();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[CreateAudio] Cloudinary folder normalize skipped', [
                'audio_id' => $this->record->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
