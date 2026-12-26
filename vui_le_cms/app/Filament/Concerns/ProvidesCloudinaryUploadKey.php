<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Str;


trait ProvidesCloudinaryUploadKey
{
    public string $uploadStableKey = '';

    public function bootProvidesCloudinaryUploadKey(): void
    {
        if ($this->uploadStableKey === '') {
            $this->uploadStableKey = (string) Str::uuid();
        }
    }

    protected function assignProvisionalRecordId(array $data): array
    {
        if ($this->uploadStableKey === '') {
            $this->uploadStableKey = (string) Str::uuid();
        }

        $data['id'] = $this->uploadStableKey;

        return $data;
    }
}
