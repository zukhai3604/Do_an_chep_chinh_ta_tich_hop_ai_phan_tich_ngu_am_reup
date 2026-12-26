<?php

namespace App\Services\Media;

use App\Models\Audio;
use App\Support\Media\CloudinaryAssetRegistry;
use App\Support\Media\CloudinaryFolder;
use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;
use Exception;
use getID3;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CloudinaryMediaService
{
    public function folderPath(string|CloudinaryFolder $folderKey): string
    {
        $key = $folderKey instanceof CloudinaryFolder ? $folderKey->configKey() : $folderKey;
        $root = trim((string) config('cloudinary.folders.root', 'vuile'), '/');
        $sub = trim((string) config("cloudinary.folders.{$key}", $key), '/');

        return $sub === '' ? $root : "{$root}/{$sub}";
    }

    public function targetPublicId(string|CloudinaryFolder $folderKey, string $stableKey): string
    {
        return $this->folderPath($folderKey) . '/' . Str::slug($stableKey);
    }

    public function isStandardPath(?string $publicId, string|CloudinaryFolder $folderKey, ?string $stableKey = null): bool
    {
        if ($publicId === null || $publicId === '') {
            return true;
        }

        if (Str::startsWith($publicId, ['http://', 'https://'])) {
            return true;
        }

        $publicId = $this->dedupeFolderPrefix($publicId);

        if ($stableKey !== null && $stableKey !== '') {
            return $publicId === $this->targetPublicId($folderKey, $stableKey);
        }

        $prefix = $this->folderPath($folderKey) . '/';

        return Str::startsWith($publicId, $prefix);
    }

    public function isLegacyPath(?string $publicId): bool
    {
        if ($publicId === null || $publicId === '') {
            return false;
        }

        if (! Str::startsWith($publicId, 'vuile/')) {
            return false;
        }

        $firstSegment = explode('/', Str::after($publicId, 'vuile/'))[0] ?? '';

        return in_array($firstSegment, ['images', 'image', 'audio'], true);
    }


    public function uploadAudio(mixed $file, CloudinaryFolder|string $folderKey = CloudinaryFolder::AudioFile, ?string $stableKey = null, array $context = []): array
    {
        try {
            $filePath = $file instanceof UploadedFile ? $file->getRealPath() : $file;
            $localDuration = $this->extractDurationLocally($filePath);

            $uploadedFile = Cloudinary::uploadApi()->upload(
                $filePath,
                $this->buildUploadOptions(CloudinaryFolder::AudioFile, $folderKey, $stableKey, $context)
            );

            $version = (string) ($uploadedFile['version'] ?? '');
            $folderEnum = $folderKey instanceof CloudinaryFolder
                ? $folderKey
                : CloudinaryFolder::tryFrom((string) $folderKey) ?? CloudinaryFolder::AudioFile;
            $publicId = $this->alignPublicId(
                (string) $uploadedFile['public_id'],
                $folderEnum,
                (string) $stableKey
            );
            $cloudDuration = (float) ($uploadedFile['duration'] ?? 0.0);
            $finalDuration = $localDuration > 0 ? $localDuration : $cloudDuration;

            Log::info('[Cloudinary] Audio uploaded', [
                'public_id' => $publicId,
                'folder'    => $this->folderPath($folderKey),
            ]);

            return [
                'url'       => $uploadedFile['secure_url'],
                'public_id' => $publicId,
                'version'   => $version,
                'duration'  => (int) round($finalDuration),
            ];
        } catch (Exception $e) {
            Log::error('[Cloudinary] Failed to upload audio', ['error' => $e->getMessage()]);
            throw new Exception('Lỗi tải file âm thanh lên máy chủ Cloudinary: ' . $e->getMessage());
        }
    }


    public function uploadImage(
        mixed $file,
        CloudinaryFolder|string $folderKey = CloudinaryFolder::AudioThumbnail,
        ?string $stableKey = null,
        array $context = []
    ): array {
        try {
            $filePath = $file instanceof UploadedFile ? $file->getRealPath() : $file;

            $uploadedFile = Cloudinary::uploadApi()->upload(
                $filePath,
                $this->buildUploadOptions(CloudinaryFolder::AudioThumbnail, $folderKey, $stableKey, $context)
            );

            $version = (string) ($uploadedFile['version'] ?? '');
            $folderEnum = $folderKey instanceof CloudinaryFolder
                ? $folderKey
                : CloudinaryFolder::tryFrom((string) $folderKey) ?? CloudinaryFolder::AudioThumbnail;
            $publicId = $this->alignPublicId(
                (string) $uploadedFile['public_id'],
                $folderEnum,
                (string) $stableKey
            );

            Log::info('[Cloudinary] Image uploaded', [
                'public_id' => $publicId,
                'folder'    => $this->folderPath($folderKey),
            ]);

            return [
                'url'       => $uploadedFile['secure_url'],
                'public_id' => $publicId,
                'version'   => $version,
            ];
        } catch (Exception $e) {
            Log::error('[Cloudinary] Failed to upload image', ['error' => $e->getMessage()]);
            throw new Exception('Lỗi tải ảnh lên máy chủ Cloudinary: ' . $e->getMessage());
        }
    }

    public function uploadExploreTopicCover(mixed $file, string $topicSlug, array $context = []): array
    {
        return $this->uploadImage($file, CloudinaryFolder::ExploreTopic, $topicSlug, $context);
    }


    public function uploadTopicTagCover(mixed $file, string $tagSlug, array $context = []): array
    {
        return $this->uploadExploreTopicCover($file, $tagSlug, $context);
    }

    public function uploadAudioThumbnail(mixed $file, ?string $audioId = null): array
    {
        $context = $audioId ? ['entity' => 'audio', 'entity_id' => $audioId, 'asset' => 'thumbnail'] : [];

        return $this->uploadImage($file, CloudinaryFolder::AudioThumbnail, $audioId, $context);
    }

    public function uploadAudioFile(mixed $file, ?string $audioId = null): array
    {
        $context = $audioId ? ['entity' => 'audio', 'entity_id' => $audioId, 'asset' => 'track'] : [];

        return $this->uploadAudio($file, CloudinaryFolder::AudioFile, $audioId, $context);
    }

    public function uploadBannerImage(mixed $file, ?string $bannerId = null): array
    {
        $context = $bannerId ? ['entity' => 'banner', 'entity_id' => $bannerId] : [];

        return $this->uploadImage($file, CloudinaryFolder::Banner, $bannerId, $context);
    }

    public function uploadPlaylistCover(mixed $file, ?string $playlistId = null): array
    {
        $context = $playlistId ? ['entity' => 'playlist', 'entity_id' => $playlistId] : [];

        return $this->uploadImage($file, CloudinaryFolder::PlaylistCover, $playlistId, $context);
    }

    public function uploadUserAvatar(mixed $file, ?string $userId = null): array
    {
        $context = $userId ? ['entity' => 'user', 'entity_id' => $userId, 'asset' => 'avatar'] : [];

        return $this->uploadImage($file, CloudinaryFolder::UserAvatar, $userId, $context);
    }

    public function uploadOAuthAvatar(mixed $file, ?string $userId = null): array
    {
        $context = $userId ? ['entity' => 'user', 'entity_id' => $userId, 'asset' => 'oauth_avatar'] : [];

        return $this->uploadImage($file, CloudinaryFolder::UserOauth, $userId ?: null, $context);
    }


    public function ensureStandardPath(
        ?string $publicId,
        CloudinaryFolder $folder,
        string $stableKey,
        ?string $resourceType = null
    ): ?string {
        if ($publicId === null || $publicId === '') {
            return $publicId;
        }

        if (Str::startsWith($publicId, ['http://', 'https://'])) {
            return $publicId;
        }

        if (str_starts_with($publicId, 'banners/')) {
            return $publicId;
        }

        $publicId = $this->dedupeFolderPrefix($publicId);
        $target = $this->targetPublicId($folder, $stableKey);

        if ($publicId === $target) {
            return $target;
        }

        $type = $resourceType ?? $folder->resourceType();
        $resolved = $this->resolveExistingPublicId($publicId, $type);

        if ($resolved === null) {
            Log::warning('[Cloudinary] Missing asset during normalize — clearing public_id', [
                'public_id' => $publicId,
                'target'    => $target,
            ]);

            return null;
        }

        if ($resolved === $target) {
            return $target;
        }

        $this->renameAsset($resolved, $target, $type);

        return $target;
    }

    protected function resolveExistingPublicId(string $publicId, string $resourceType): ?string
    {
        if ($this->assetExists($publicId, $resourceType)) {
            return $publicId;
        }

        $basename = basename($publicId);
        $legacyPrefixes = $resourceType === 'video'
            ? ['vuile/images/audio', 'vuile/audio', 'vuile/audios/files']
            : ['vuile/images', 'vuile/images/audio', 'vuile/audios/thumbnails'];

        foreach ($legacyPrefixes as $prefix) {
            $candidate = "{$prefix}/{$basename}";

            if ($this->assetExists($candidate, $resourceType)) {
                Log::info('[Cloudinary] Found legacy asset path', [
                    'from' => $publicId,
                    'legacy' => $candidate,
                ]);

                return $candidate;
            }
        }

        return null;
    }

    public function assetExists(string $publicId, string $resourceType = 'image'): bool
    {
        try {
            Cloudinary::adminApi()->asset($publicId, [
                'resource_type' => $resourceType,
                'type'          => 'upload',
            ]);

            return true;
        } catch (Exception $e) {
            if (str_contains(strtolower($e->getMessage()), 'not found')) {
                return false;
            }

            throw $e;
        }
    }

    protected function alignPublicId(string $publicId, CloudinaryFolder $folder, string $stableKey): string
    {
        $publicId = $this->dedupeFolderPrefix($publicId);
        $target = $this->targetPublicId($folder, $stableKey);

        if ($publicId === $target) {
            return $target;
        }

        $this->renameAsset($publicId, $target, $folder->resourceType());

        return $target;
    }

    public function renameAsset(string $fromPublicId, string $toPublicId, string $resourceType = 'image'): bool
    {
        if ($fromPublicId === $toPublicId) {
            return true;
        }

        try {
            $result = Cloudinary::uploadApi()->rename($fromPublicId, $toPublicId, [
                'resource_type' => $resourceType,
                'overwrite'     => true,
                'invalidate'    => true,
            ]);

            $ok = ($result['public_id'] ?? '') === $toPublicId;

            Log::info('[Cloudinary] Asset renamed', [
                'from'   => $fromPublicId,
                'to'     => $toPublicId,
                'status' => $ok ? 'ok' : 'unexpected',
            ]);

            return $ok;
        } catch (Exception $e) {
            Log::error('[Cloudinary] Rename failed', [
                'from'  => $fromPublicId,
                'to'    => $toPublicId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }


    protected function buildUploadOptions(
        CloudinaryFolder $defaultFolder,
        CloudinaryFolder|string $folderKey,
        ?string $stableKey = null,
        array $context = []
    ): array {
        $folderEnum = $folderKey instanceof CloudinaryFolder
            ? $folderKey
            : CloudinaryFolder::tryFrom((string) $folderKey) ?? $defaultFolder;

        if ($stableKey === null || $stableKey === '') {
            throw new \InvalidArgumentException(
                'Cloudinary upload requires a stable entity id so files land in the correct vuile/* folder.'
            );
        }


        $targetPublicId = $this->targetPublicId($folderEnum, $stableKey);
        $options = [
            'resource_type' => $folderEnum->resourceType(),
            'public_id'     => $targetPublicId,
            'asset_folder'  => dirname($targetPublicId),
            'overwrite'     => true,
            'invalidate'    => true,
        ];

        if ($context !== []) {
            $options['context'] = collect($context)
                ->mapWithKeys(fn ($value, $key) => [(string) $key => (string) $value])
                ->all();
        }

        return $options;
    }


    public function resolveStableUploadKey(?\Illuminate\Database\Eloquent\Model $record, ?object $livewire): string
    {
        if ($record?->getKey()) {
            return (string) $record->getKey();
        }

        if ($livewire !== null && property_exists($livewire, 'uploadStableKey') && filled($livewire->uploadStableKey)) {
            return (string) $livewire->uploadStableKey;
        }

        throw new \InvalidArgumentException(
            'Không xác định được id thực thể cho upload Cloudinary. Tải lại trang và thử lại.'
        );
    }


    public function normalizeAudioAssets(Audio $audio): void
    {
        $updates = [];

        if ($audio->audio_public_id) {
            $normalizedAudio = $this->ensureStandardPath(
                $audio->audio_public_id,
                CloudinaryFolder::AudioFile,
                (string) $audio->id,
                'video'
            );
            if ($normalizedAudio !== $audio->audio_public_id) {
                $updates['audio_public_id'] = $normalizedAudio;
            }
        }

        if ($audio->thumbnail_public_id) {
            $normalizedThumb = $this->ensureStandardPath(
                $audio->thumbnail_public_id,
                CloudinaryFolder::AudioThumbnail,
                (string) $audio->id,
                'image'
            );
            if ($normalizedThumb !== $audio->thumbnail_public_id) {
                $updates['thumbnail_public_id'] = $normalizedThumb;
            }
        }

        if ($updates !== []) {
            $audio->forceFill($updates)->saveQuietly();
        }
    }


    public function normalizeRegisteredAssets(\Illuminate\Database\Eloquent\Model $record): void
    {
        foreach (CloudinaryAssetRegistry::definitions() as $definition) {
            if (! $record instanceof $definition['model']) {
                continue;
            }

            $column = $definition['column'];
            $publicId = $record->{$column};

            if ($publicId === null || $publicId === '') {
                continue;
            }

            if (Str::startsWith($publicId, ['http://', 'https://']) || str_starts_with($publicId, 'banners/')) {
                continue;
            }

            $stableKey = ($definition['stable_key'])($record);
            try {
                $final = $this->ensureStandardPath($publicId, $definition['folder'], $stableKey);

                if ($final !== $publicId) {
                    $record->forceFill([$column => $final])->saveQuietly();
                }
            } catch (\Throwable $e) {
                Log::warning('[Cloudinary] normalizeRegisteredAssets skipped column', [
                    'model'  => $record::class,
                    'id'     => $record->getKey(),
                    'column' => $column,
                    'error'  => $e->getMessage(),
                ]);
            }
        }
    }

    public function deleteAsset(?string $publicId, string $resourceType = 'image'): bool
    {
        $publicId = $this->dedupeFolderPrefix($publicId);

        if (empty($publicId)) {
            return false;
        }

        if (Str::startsWith($publicId, ['http://', 'https://']) || str_starts_with($publicId, 'banners/')) {
            return false;
        }

        try {
            $result = Cloudinary::uploadApi()->destroy($publicId, [
                'resource_type' => $resourceType,
                'invalidate'    => true,
            ]);

            $resultCode = (string) ($result['result'] ?? '');
            $success = in_array($resultCode, ['ok', 'not found'], true);

            Log::info("[Cloudinary] Purge [{$publicId}]", [
                'status'   => $success ? 'SUCCESS' : 'FAILED',
                'response' => $result,
            ]);

            return $success;
        } catch (Exception $e) {
            Log::warning("[Cloudinary] Purge failed [{$publicId}]", ['error' => $e->getMessage()]);

            return false;
        }
    }

    public function generateOptimizedUrl(?string $publicId, string $resourceType = 'image', ?string $version = null, array $transformations = []): string
    {
        if (!$publicId) {
            return '';
        }

        if (Str::startsWith($publicId, ['http://', 'https://'])) {
            return $publicId;
        }

        if (str_starts_with($publicId, 'banners/')) {
            return asset('storage/' . $publicId);
        }

        try {
            $cloudinary = app(\Cloudinary\Cloudinary::class);

            $asset = $resourceType === 'video'
                ? $cloudinary->video($publicId)
                : $cloudinary->image($publicId);

            $asset->secure(true);

            if (!empty($version)) {
                $asset->version($version);
            }

            if ($resourceType === 'video') {
                $asset->extension('mp3');
                $asset->addTransformation('q_auto');
            } else {
                $asset->extension('jpg');
                $segments = array_merge(['q_auto', 'f_auto'], $this->normalizeTransformations($transformations));
                $asset->addTransformation(implode(',', $segments));
            }

            $finalUrl = $asset->toUrl();

            return explode('?', $finalUrl)[0];
        } catch (Exception $e) {
            Log::error('[CloudinaryService] URL build failed', [
                'public_id' => $publicId,
                'error'     => $e->getMessage(),
            ]);

            return '';
        }
    }


    protected function normalizeTransformations(array $transformations): array
    {
        if ($transformations === []) {
            return [];
        }

        if (array_is_list($transformations)) {
            return array_values(array_filter(array_map(
                static fn ($segment) => is_string($segment) ? trim($segment) : null,
                $transformations
            )));
        }

        $segments = [];

        if (isset($transformations['width'])) {
            $segments[] = 'w_' . (int) $transformations['width'];
        }
        if (isset($transformations['height'])) {
            $segments[] = 'h_' . (int) $transformations['height'];
        }
        if (isset($transformations['crop'])) {
            $segments[] = 'c_' . $transformations['crop'];
        }
        if (isset($transformations['gravity'])) {
            $segments[] = 'g_' . $transformations['gravity'];
        }

        return $segments;
    }


    public function dedupeFolderPrefix(?string $publicId): ?string
    {
        if ($publicId === null || $publicId === '') {
            return $publicId;
        }

        if (Str::startsWith($publicId, ['http://', 'https://']) || str_starts_with($publicId, 'banners/')) {
            return $publicId;
        }

        $parts = explode('/', trim($publicId, '/'));
        $count = count($parts);

        for ($size = 1; $size <= intdiv($count, 2); $size++) {
            $first = implode('/', array_slice($parts, 0, $size));
            $second = implode('/', array_slice($parts, $size, $size));
            if ($first === $second) {
                return implode('/', array_slice($parts, $size));
            }
        }

        return $publicId;
    }

    protected function extractDurationLocally(string $filePath): float
    {
        if (!file_exists($filePath)) {
            return 0.0;
        }

        try {
            $getID3 = new getID3;
            $fileInfo = $getID3->analyze($filePath);

            if (isset($fileInfo['playtime_seconds'])) {
                return (float) $fileInfo['playtime_seconds'];
            }
        } catch (Exception $e) {
            Log::warning('[CloudinaryService] Local duration probe failed', [
                'path'  => $filePath,
                'error' => $e->getMessage(),
            ]);
        }

        return 0.0;
    }


    public function purgeAsset(?string $publicId, string $resourceType = 'image'): void
    {
        $this->deleteAsset($publicId, $resourceType);
    }


    public function purgeIfReplaced(?string $oldPublicId, ?string $newPublicId, string $resourceType = 'image'): void
    {
        $oldPublicId = $this->dedupeFolderPrefix($oldPublicId);
        $newPublicId = $this->dedupeFolderPrefix($newPublicId);

        if ($oldPublicId === null || $oldPublicId === '' || $oldPublicId === $newPublicId) {
            return;
        }

        $this->deleteAsset($oldPublicId, $resourceType);
    }
}
