<?php

namespace App\Http\Resources;

use App\Support\Cloze\ClozeLevel;
use App\Services\Media\CloudinaryMediaService;
use Illuminate\Http\Request;

class AudioResource extends BaseResource
{
    protected array $allowedIncludes = [
        'user',
        'currentSnapshot.lines',
        'currentSnapshot',
        'audioSource',
        'audioCategory',
        'audioTags',
        'audioTopics'
    ];

    protected array $allowedFields = [
        'id',
        'title',
        'description',
        'audio_url',
        'thumbnail_url',
        'thumbnailUrl',
        'thumbnailURL',
        'thumbnail',
        'image_url',
        'imageUrl',
        'imageURL',
        'image',
        'difficulty_id',
        'category_id',
        'audio_source_id',
        'status',
        'has_transcript',
        'transcript_text',
        'content_structure',
        'blank_map',
        'source',
        'category',
        'tags',
        'topics',
        'attribution',
        'snapshot_meta',
        'created_at',
        'updated_at'
    ];

    public function toArray(Request $request): array
    {
        $isEnabled = $this->resource instanceof \App\Models\Audio ? $this->is_enabled : false;

        $snapshot = null;
        if ($this->resource instanceof \App\Models\Audio && $isEnabled) {
            if ($this->relationLoaded('dictationSnapshot') && $this->dictationSnapshot) {
                $snapshot = $this->dictationSnapshot;
            } elseif ($this->relationLoaded('currentSnapshot')) {
                $snapshot = $this->currentSnapshot;
            } else {
                $snapshot = $this->resolvedSnapshot();
            }
        }

        $mediaService = app(CloudinaryMediaService::class);


        $finalAudioUrl = null;
        if (!empty($this->audio_public_id)) {
            $finalAudioUrl = $mediaService->generateOptimizedUrl($this->audio_public_id, 'video');
        }


        $finalThumbnailUrl = null;
        if (!empty($this->thumbnail_public_id)) {
            $finalThumbnailUrl = $mediaService->generateOptimizedUrl($this->thumbnail_public_id, 'image', null, ['w_400', 'h_400', 'c_fill']);
        }

        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'audio_url' => $finalAudioUrl,
            'audio_public_id' => $this->audio_public_id,
            'audio_version' => null,
            'thumbnail_url' => $finalThumbnailUrl,
            'thumbnailUrl' => $finalThumbnailUrl,
            'thumbnailURL' => $finalThumbnailUrl,
            'thumbnail' => $finalThumbnailUrl,
            'image_url' => $finalThumbnailUrl,
            'imageUrl' => $finalThumbnailUrl,
            'imageURL' => $finalThumbnailUrl,
            'image' => $finalThumbnailUrl,
            'thumbnail_public_id' => $this->thumbnail_public_id,
            'thumbnail_version' => null,
            'duration_seconds' => (int) $this->duration,
            'difficulty_id' => $this->difficulty_id,
            'category_id' => $this->category_id,
            'audio_source_id' => $this->audio_source_id,

            'source' => $this->audioSource ? [
                'id' => $this->audioSource->id,
                'name' => $this->audioSource->name,
                'slug' => $this->audioSource->slug,
            ] : null,

            'category' => $this->audioCategory ? [
                'id' => $this->audioCategory->id,
                'name' => $this->audioCategory->name,
                'slug' => $this->audioCategory->slug,
            ] : null,

            'tags' => $this->audioTags ? $this->audioTags->map(fn($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
                'type' => $tag->type,
            ])->values()->all() : [],

            'topics' => $this->audioTopics ? $this->audioTopics->map(fn($topic) => [
                'id' => $topic->id,
                'name' => $topic->name,
                'slug' => $topic->slug,
            ])->values()->all() : [],

            'attribution' => $this->buildAttribution(),

            'snapshot_meta' => $this->when(
                $snapshot && ($request->routeIs('audios.show') || $request->routeIs('audios.store') || $request->routeIs('audios.update') || $this->shouldInclude('snapshot_meta', $request)),
                fn () => $this->buildSnapshotMeta($snapshot)
            ),

            'status' => $this->status,
            'is_enabled' => $isEnabled,

            'has_transcript' => $isEnabled && !empty($this->current_snapshot_id),
            'transcript_text' => $this->when(
                $isEnabled && ($request->routeIs('audios.show') || $request->routeIs('audios.store') || $request->routeIs('audios.update') || $this->shouldInclude('transcript', $request)),
                fn() => $snapshot?->transcript_text
            ),

            'content_structure' => $this->when(
                $isEnabled && $snapshot && ($request->routeIs('audios.show') || $request->routeIs('audios.store') || $request->routeIs('audios.update') || $this->shouldInclude('content_structure', $request)),
                fn() => [
                    'tokens' => $snapshot->getCachedTokens()
                ]
            ),
            'blank_map' => $this->when(
                $isEnabled && $snapshot && ($request->routeIs('audios.show') || $request->routeIs('audios.store') || $request->routeIs('audios.update') || $this->shouldInclude('blank_map', $request)),
                fn () => ClozeLevel::normalizeBlankMap(
                    $this->relationLoaded('dictationExercise') && $this->dictationExercise
                        ? ($this->dictationExercise->blank_map ?? [])
                        : ($snapshot->clozeExercises->first()?->blank_map ?? [])
                ),
            ),

            'user' => $this->whenLoaded('user', fn() => new UserResource($this->user)),
            'lines' => $this->when(
                $isEnabled && $snapshot && ($request->routeIs('audios.show') || $request->routeIs('audios.store') || $request->routeIs('audios.update') || $this->shouldInclude('lines', $request)),
                fn() => AudioLineResource::collection($snapshot->lines->values())
            ),

            'created_at' => $this->date($this->created_at),
            'updated_at' => $this->date($this->updated_at),
        ];

        return $this->filterFields($data, $request);
    }

    protected function buildAttribution(): array
    {
        if (! $this->resource instanceof \App\Models\Audio) {
            return [
                'type'  => 'vuile',
                'label' => 'Đăng bởi VuiLe',
                'user'  => null,
            ];
        }

        if ($this->resource->isStaffCurated()) {
            return [
                'type'  => 'vuile',
                'label' => 'Đăng bởi VuiLe',
                'user'  => null,
            ];
        }

        $uploader = $this->relationLoaded('user') ? $this->user : null;
        if (! $uploader && $this->user_id) {
            $uploader = $this->user()->first(['id', 'name', 'avatar_public_id']);
        }

        $name = $uploader?->name ?? 'Người dùng';

        return [
            'type'  => 'community',
            'label' => "Bài đóng góp bởi {$name}",
            'user'  => $uploader ? $this->formatAttributionUser($uploader) : null,
        ];
    }

    protected function buildSnapshotMeta(?\App\Models\AudioSnapshot $snapshot): ?array
    {
        if (! $snapshot) {
            return null;
        }

        if (! $snapshot->relationLoaded('createdByUser')) {
            $snapshot->loadMissing(['createdByUser:id,name', 'publishedByUser:id,name']);
        }

        return [
            'version'       => (int) $snapshot->version,
            'status'        => $snapshot->status,
            'created_by'    => $snapshot->createdByUser ? [
                'id'   => $snapshot->createdByUser->id,
                'name' => $snapshot->createdByUser->name,
            ] : null,
            'published_by'  => $snapshot->publishedByUser ? [
                'id'   => $snapshot->publishedByUser->id,
                'name' => $snapshot->publishedByUser->name,
            ] : null,
            'published_at'  => $snapshot->published_at ? $this->date($snapshot->published_at) : null,
        ];
    }

    protected function formatAttributionUser(\App\Models\User $user): array
    {
        $mediaService = app(CloudinaryMediaService::class);
        $avatarUrl = null;

        if (! empty($user->avatar_public_id)) {
            $avatarUrl = $mediaService->generateOptimizedUrl($user->avatar_public_id, 'image', null, [
                'crop'    => 'thumb',
                'gravity' => 'face',
                'width'   => 400,
                'height'  => 400,
            ]);
        }

        return [
            'id'         => $user->id,
            'name'       => $user->name,
            'avatar_url' => $avatarUrl,
        ];
    }
}
