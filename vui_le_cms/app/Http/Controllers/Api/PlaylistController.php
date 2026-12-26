<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Playlist;
use App\Services\Playlist\PlaylistService;
use App\Support\Media\CloudinaryFolder;
use App\Http\Resources\PlaylistResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class PlaylistController extends BaseApiController
{
    public function __construct(private readonly PlaylistService $service)
    {
    }

    #[OA\Get(
        path: '/api/playlists',
        summary: 'Danh sách playlist cá nhân',
        tags: ['Playlist'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function index(Request $request)
    {
        $playlists = $request->user()->playlists()
            ->withCount('audios')
            ->paginate(15);

        return ApiResponse::success(
            PlaylistResource::collection($playlists)
        );
    }

    #[OA\Get(
        path: '/api/playlists/system',
        summary: 'Danh sách playlist hệ thống (Khám phá)',
        tags: ['Playlist'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Success'),
        ]
    )]
    public function systemIndex()
    {
        $playlists = Playlist::query()
            ->where('type', 'system')
            ->withCount('audios')
            ->with([
                'audios' => function ($query) {
                    $query->where('status', 'approved')
                        ->where('is_enabled', true)
                        ->with(['audioSource', 'audioCategory', 'audioTags', 'currentSnapshot'])
                        ->orderBy('playlist_audios.order_index');
                },
            ])
            ->orderBy('name')
            ->get()
            ->filter(fn (Playlist $playlist) => $playlist->audios->isNotEmpty())
            ->values();

        return ApiResponse::success(
            PlaylistResource::collection($playlists),
            'Danh sách playlist hệ thống.'
        );
    }

    #[OA\Post(
        path: '/api/playlists',
        summary: 'Tạo playlist mới',
        tags: ['Playlist'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'description', type: 'string'),
                    new OA\Property(property: 'is_public', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Created')
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'is_public' => 'boolean',
        ]);

        $playlist = $this->service->create($request->user()->id, $validated);

        return ApiResponse::success(
            new PlaylistResource($playlist),
            'Playlist created successfully'
        );
    }

    #[OA\Get(
        path: '/api/playlists/{id}',
        summary: 'Chi tiết playlist',
        tags: ['Playlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success'),
            new OA\Response(response: 404, description: 'Not found')
        ]
    )]
    public function show(Playlist $playlist)
    {
        $this->authorize('view', $playlist);

        $viewerKey = auth()->id() ?? request()->ip();
        $cacheKey = 'playlist_view:' . $playlist->id . ':' . $viewerKey;

        if (! \Illuminate\Support\Facades\Cache::has($cacheKey)) {
            $playlist->increment('total_views');
            \Illuminate\Support\Facades\Cache::put($cacheKey, true, now()->addMinutes(30));
        }

        return ApiResponse::success(
            new PlaylistResource($playlist->load(['audios', 'audios.user']))
        );
    }

    #[OA\Post(
        path: '/api/playlists/{id}/audios',
        summary: 'Thêm bài nghe vào playlist',
        tags: ['Playlist'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['audio_id'],
                properties: [
                    new OA\Property(property: 'audio_id', type: 'string', format: 'uuid'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Added')
        ]
    )]
    public function addAudio(Request $request, Playlist $playlist)
    {
        $this->authorize('update', $playlist);

        $request->validate(['audio_id' => 'required|exists:audios,id']);

        $this->service->addAudio($playlist, $request->audio_id);

        return ApiResponse::success(null, 'Audio added to playlist');
    }

    public function removeAudio(Request $request, Playlist $playlist)
    {
        $this->authorize('update', $playlist);

        $request->validate(['audio_id' => 'required|exists:audios,id']);

        $this->service->removeAudio($playlist, $request->audio_id);

        return ApiResponse::success(null, 'Audio removed from playlist');
    }

    public function reorderAudios(Request $request, Playlist $playlist)
    {
        $this->authorize('update', $playlist);

        $request->validate([
            'audio_ids' => 'required|array',
            'audio_ids.*' => 'exists:audios,id',
        ]);

        $this->service->reorderAudios($playlist, $request->audio_ids);

        return ApiResponse::success(null, 'Playlist reordered successfully');
    }

    public function update(Request $request, Playlist $playlist, \App\Services\Media\CloudinaryMediaService $mediaService)
    {
        $this->authorize('update', $playlist);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'is_public' => 'boolean',
            'cover' => 'sometimes|image|max:2048',
        ]);

        if ($request->hasFile('cover')) {
            $upload = $mediaService->uploadPlaylistCover($request->file('cover'), (string) $playlist->getKey());
            $validated['cover_public_id'] = $mediaService->ensureStandardPath(
                $upload['public_id'],
                CloudinaryFolder::PlaylistCover,
                (string) $playlist->getKey(),
                'image'
            );
        }

        $this->service->update($playlist, $validated);
        $playlist->refresh();

        return ApiResponse::success(
            new PlaylistResource($playlist),
            'Playlist updated successfully'
        );
    }

    public function destroy(Playlist $playlist)
    {
        $this->authorize('delete', $playlist);

        $playlist->delete();

        return ApiResponse::success(null, 'Playlist deleted successfully');
    }
}
