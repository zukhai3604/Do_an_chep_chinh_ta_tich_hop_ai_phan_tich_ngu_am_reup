<?php

namespace App\Filament\Support;

use App\Services\Media\CloudinaryMediaService;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Arr;


final class FilamentAvatarUpload
{
    public const FIELD = 'avatar_public_id';

    public static function configure(FileUpload $field): FileUpload
    {
        return $field
            ->afterStateHydrated(static function (FileUpload $component, $state): void {
                if (filled($state) && ! is_array($state)) {
                    $component->rawState([$state]);
                }
            })
            ->dehydrateStateUsing(static function ($state): ?string {
                return self::normalizePublicId($state);
            });
    }


    public static function preserveExistingOnSave(array $data, string $key = self::FIELD): array
    {
        if (! array_key_exists($key, $data)) {
            return $data;
        }

        $publicId = self::normalizePublicId($data[$key]);

        if ($publicId === null) {
            unset($data[$key]);

            return $data;
        }

        $data[$key] = app(CloudinaryMediaService::class)->dedupeFolderPrefix($publicId);

        return $data;
    }

    public static function normalizePublicId(mixed $state): ?string
    {
        if ($state === null || $state === '' || $state === []) {
            return null;
        }

        if (is_array($state)) {
            $state = Arr::first(Arr::flatten($state));
        }

        if (! is_string($state)) {
            return null;
        }

        $state = trim($state);

        return $state === '' ? null : $state;
    }
}
