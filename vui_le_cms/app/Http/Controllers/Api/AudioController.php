<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Audio;
use App\Services\Audio\AudioService;
use App\Http\Responses\ApiResponse;
use App\Support\Cache\AudioFilterOptionsCache;
use App\Support\Media\CloudinaryFolder;
use Illuminate\Http\Request;
use App\Http\Queries\ApiQuery;
use App\Http\Resources\AudioResource;
use App\Services\Notification\NotificationService;
use App\Support\Notification\AppNotificationTypes;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Audio', description: 'Quản lý bài nghe và tài nguyên')]
class AudioController extends BaseApiController
{
    public function __construct(
        private readonly AudioService $audioService
    ) {
    }

    #[OA\Get(
        path: '/api/audios',
        summary: 'Lấy danh sách bài nghe',
        tags: ['Audio'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Danh sách bài nghe',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean'),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AudioResource'))
                    ]
                )
            )
        ]
    )]
    public function index(Request $request)
    {
        $paginator = $this->audioService->getList($request->only([
            'difficulty',
            'difficulty_id',
            'category',
            'category_id',
            'search',
            'tag_id',
            'tags',
            'topic_id',
            'topics',
        ]));

        $resource = AudioResource::collection($paginator);

        return ApiResponse::success(
            $resource,
            'Danh sách bài nghe.'
        );
    }

    #[OA\Get(
        path: '/api/audios/{id}',
        summary: 'Chi tiết bài nghe',
        tags: ['Audio'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'include', in: 'query', schema: new OA\Schema(type: 'string', example: 'currentSnapshot.lines,user')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success'),
            new OA\Response(response: 404, description: 'Not found')
        ]
    )]
    public function show(Request $request, string $id)
    {
        $queryGov = ApiQuery::fromRequest($request)->validate(
            allowedIncludes: ['currentSnapshot.lines', 'user'],
            allowedFields: ['id', 'title', 'audio_url', 'difficulty', 'category', 'created_at']
        );

        $audio = $this->audioService->getDetail($id, $queryGov->includes(), auth()->id());

        if ($request->boolean('track_view', true)) {
            $this->recordAudioView($request, $audio);
        }

        return ApiResponse::success(new AudioResource($audio), 'Chi tiết bài nghe.');
    }


    protected function recordAudioView(Request $request, \App\Models\Audio $audio): void
    {
        $identity = auth()->id() ?: $request->ip();
        $viewKey = "analytics_audio_view_guard:{$identity}:{$audio->id}";

        if (\Illuminate\Support\Facades\Cache::add($viewKey, true, now()->addMinutes(30))) {
            event(new \App\Events\AudioViewed($audio, auth()->id()));
        }
    }

    #[OA\Post(
        path: '/api/audios',
        summary: 'Tạo bài nghe mới',
        tags: ['Audio'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'audio_url', 'difficulty'],
                properties: [
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'description', type: 'string'),
                    new OA\Property(property: 'audio_url', type: 'string', format: 'url'),
                    new OA\Property(property: 'difficulty', type: 'string', enum: ['easy', 'hard']),
                    new OA\Property(
                        property: 'lyrics',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'start_time_ms', type: 'integer'),
                                new OA\Property(property: 'end_time_ms', type: 'integer'),
                                new OA\Property(property: 'text', type: 'string'),
                            ]
                        )
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Created'),
            new OA\Response(response: 422, description: 'Validation error')
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'sometimes|string',
            'audio_url' => 'required|url',
            'thumbnail_url' => 'sometimes|url|nullable',
            'difficulty' => 'required|in:easy,medium,hard',
            'category' => 'sometimes|string',
            'lyrics' => 'sometimes|array',
            'lyrics.*.start_time_ms' => 'required_with:lyrics|integer',
            'lyrics.*.end_time_ms' => 'required_with:lyrics|integer',
            'lyrics.*.text' => 'required_with:lyrics|string',
        ], [
            'title.required' => 'Tiêu đề bài nghe không được để trống.',
            'title.string' => 'Tiêu đề bài nghe phải là chuỗi ký tự.',
            'title.max' => 'Tiêu đề bài nghe không được vượt quá 255 ký tự.',
            'description.string' => 'Mô tả phải là chuỗi ký tự.',
            'audio_url.required' => 'Đường dẫn tệp âm thanh không được để trống.',
            'audio_url.url' => 'Đường dẫn tệp âm thanh phải là định dạng URL hợp lệ.',
            'thumbnail_url.url' => 'Đường dẫn ảnh thu nhỏ phải là định dạng URL hợp lệ.',
            'difficulty.required' => 'Độ khó không được để trống.',
            'difficulty.in' => 'Độ khó phải là một trong các giá trị: easy, medium, hard.',
            'category.string' => 'Thể loại phải là chuỗi ký tự.',
            'lyrics.array' => 'Lời bài hát phải là dạng mảng.',
            'lyrics.*.start_time_ms.required_with' => 'Thời gian bắt đầu của dòng lời không được để trống.',
            'lyrics.*.start_time_ms.integer' => 'Thời gian bắt đầu phải là số nguyên (mili giây).',
            'lyrics.*.end_time_ms.required_with' => 'Thời gian kết thúc của dòng lời không được để trống.',
            'lyrics.*.end_time_ms.integer' => 'Thời gian kết thúc phải là số nguyên (mili giây).',
            'lyrics.*.text.required_with' => 'Nội dung văn bản của dòng lời không được để trống.',
            'lyrics.*.text.string' => 'Nội dung văn bản của dòng lời phải là chuỗi ký tự.',
        ]);

        $audio = $this->audioService->store($request->user()->id, $validated);

        return ApiResponse::success(
            new AudioResource($audio->load(['currentSnapshot.lines', 'user:id,name,avatar_public_id'])),
            'Đã tạo bài nghe thành công',
            201
        );
    }

    #[OA\Put(
        path: '/api/audios/{id}',
        summary: 'Cập nhật bài nghe',
        tags: ['Audio'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'description', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Updated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found')
        ]
    )]
    public function update(Request $request, Audio $audio)
    {
        $this->authorize('update', $audio);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'sometimes|string',
            'audio_url' => 'sometimes|url',
            'thumbnail_url' => 'sometimes|url|nullable',
            'difficulty' => 'sometimes|in:easy,medium,hard',
            'category' => 'sometimes|string',
            'lyrics' => 'sometimes|array',
            'lyrics.*.start_time_ms' => 'required_with:lyrics|integer',
            'lyrics.*.end_time_ms' => 'required_with:lyrics|integer',
            'lyrics.*.text' => 'required_with:lyrics|string',
        ], [
            'title.string' => 'Tiêu đề bài nghe phải là chuỗi ký tự.',
            'title.max' => 'Tiêu đề bài nghe không được vượt quá 255 ký tự.',
            'description.string' => 'Mô tả phải là chuỗi ký tự.',
            'audio_url.url' => 'Đường dẫn tệp âm thanh phải là định dạng URL hợp lệ.',
            'thumbnail_url.url' => 'Đường dẫn ảnh thu nhỏ phải là định dạng URL hợp lệ.',
            'difficulty.in' => 'Độ khó phải là một trong các giá trị: easy, medium, hard.',
            'category.string' => 'Thể loại phải là chuỗi ký tự.',
            'lyrics.array' => 'Lời bài hát phải là dạng mảng.',
            'lyrics.*.start_time_ms.required_with' => 'Thời gian bắt đầu của dòng lời không được để trống.',
            'lyrics.*.start_time_ms.integer' => 'Thời gian bắt đầu phải là số nguyên (mili giây).',
            'lyrics.*.end_time_ms.required_with' => 'Thời gian kết thúc của dòng lời không được để trống.',
            'lyrics.*.end_time_ms.integer' => 'Thời gian kết thúc phải là số nguyên (mili giây).',
            'lyrics.*.text.required_with' => 'Nội dung văn bản của dòng lời không được để trống.',
            'lyrics.*.text.string' => 'Nội dung văn bản của dòng lời phải là chuỗi ký tự.',
        ]);

        $updatedAudio = $this->audioService->updateModel($audio, $validated);

        return ApiResponse::success(
            new AudioResource($updatedAudio->load(['currentSnapshot.lines', 'user:id,name,avatar_public_id'])),
            'Đã cập nhật bài nghe thành công'
        );
    }

    #[OA\Delete(
        path: '/api/audios/{id}',
        summary: 'Xóa bài nghe',
        tags: ['Audio'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Deleted'),
            new OA\Response(response: 403, description: 'Forbidden')
        ]
    )]
    public function destroy(Request $request, Audio $audio)
    {
        $this->authorize('delete', $audio);
        $audio->delete();

        return ApiResponse::success(null, 'Đã xóa bài nghe thành công');
    }


    public function proxyFile(string $filename)
    {
        $safeName = basename($filename);
        if ($safeName === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $safeName)) {
            abort(400, 'Invalid filename');
        }

        if (!str_ends_with(strtolower($safeName), '.mp3')) {
            $safeName .= '.mp3';
        }

        $path = storage_path('app/public/audios/' . $safeName);

        if (!file_exists($path)) {
            abort(404, 'Audio file not found');
        }

        $realPath = realpath($path);
        $allowedDir = realpath(storage_path('app/public/audios'));
        if ($realPath === false || $allowedDir === false || !str_starts_with($realPath, $allowedDir . DIRECTORY_SEPARATOR)) {
            abort(403, 'Access denied');
        }

        return response()->file($realPath, [
            'Content-Type' => 'audio/mpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }


    public function trackPlay(Request $request, string $id)
    {
        $userId = auth()->id() ?: request()->ip();
        $cacheKey = "analytics_audio_play_guard:{$userId}:{$id}";

        if (\Illuminate\Support\Facades\Cache::add($cacheKey, true, now()->addMinutes(30))) {
            $audio = \App\Models\Audio::find($id);
            if ($audio) {
                event(new \App\Events\AudioPlayed($audio, auth()->id()));
            }
        }

        $authUserId = auth()->id();
        $playlistId = $request->input('playlist_id');

        if ($authUserId && filled($playlistId)) {
            $request->validate([
                'playlist_id' => 'uuid|exists:playlists,id',
            ]);

            app(\App\Services\Playlist\PlaylistEngagementService::class)
                ->recordListen($authUserId, $playlistId, $id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Event tracked successfully',
        ]);
    }


    public function history(Request $request)
    {
        $histories = \App\Models\UserLearningHistory::where('user_id', $request->user()->id)
            ->with([
                'audio.user:id,name,avatar_public_id',
                'audio.audioSource',
                'audio.audioCategory',
                'audio.audioTags',
                'audio.currentSnapshot',
            ])
            ->orderBy('last_interacted_at', 'desc')
            ->paginate(15);


        $audios = $histories->getCollection()->map(fn($h) => $h->audio)->filter();

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $audios,
            $histories->total(),
            $histories->perPage(),
            $histories->currentPage(),
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $resource = AudioResource::collection($paginator);

        return ApiResponse::success(
            $resource,
            'Danh sách bài học vừa học gần đây.'
        );
    }

    public function uploadAndCreate(Request $request, \App\Services\Media\CloudinaryMediaService $mediaService)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng đăng nhập để thực hiện hành động này.'
            ], 401);
        }

        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'uploader_note' => 'nullable|string',
            'difficulty' => 'required|string|in:easy,hard',
            'audio_file' => 'required|file|mimes:mp3,wav,m4a,ogg,aac,mpga|max:51200',
            'thumbnail_file' => 'nullable|file|image',
            'transcript_text' => 'nullable|string',
            'category_id' => 'nullable|exists:audio_categories,id',
            'audio_source_id' => 'nullable|exists:audio_sources,id',
            'tags' => 'nullable|string',
            'topics' => 'nullable|string',
        ]);

        $audioId = (string) \Illuminate\Support\Str::uuid();
        $audioFile = $request->file('audio_file');
        $audioUpload = $mediaService->uploadAudioFile($audioFile, $audioId);
        $audioPublicId = $mediaService->ensureStandardPath(
            $audioUpload['public_id'],
            \App\Support\Media\CloudinaryFolder::AudioFile,
            $audioId,
            'video'
        );
        $duration = $audioUpload['duration'] ?? null;

        $thumbnailPublicId = null;
        if ($request->hasFile('thumbnail_file')) {
            $thumbFile = $request->file('thumbnail_file');
            $thumbUpload = $mediaService->uploadAudioThumbnail($thumbFile, $audioId);
            $thumbnailPublicId = $mediaService->ensureStandardPath(
                $thumbUpload['public_id'],
                \App\Support\Media\CloudinaryFolder::AudioThumbnail,
                $audioId,
                'image'
            );
        }

        $difficultyName = ucfirst($request->input('difficulty'));
        $difficultyMap = [
            'easy' => 'Dễ',
            'hard' => 'Khó',
        ];
        $targetName = $difficultyMap[$request->input('difficulty')] ?? $difficultyName;

        $difficulty = \App\Models\AudioDifficulty::firstOrCreate(['name' => $targetName]);

        $autoApprove = \App\Services\Audio\AudioService::shouldAutoApproveUploader($user, fromCms: false);

        $audio = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $request, $audioPublicId, $thumbnailPublicId, $duration, $difficulty, $audioId, $autoApprove) {
            $audio = \App\Models\Audio::unguarded(function () use ($user, $request, $audioPublicId, $thumbnailPublicId, $duration, $difficulty, $audioId, $autoApprove) {
                return Audio::create([
                    'id' => $audioId,
                    'title' => $request->input('title'),
                    'description' => $request->input('description') ?? null,
                    'uploader_note' => $request->input('uploader_note') ?? null,
                    'audio_public_id' => $audioPublicId,
                    'thumbnail_public_id' => $thumbnailPublicId,
                    'duration' => $duration,
                    'difficulty_id' => $difficulty->id,
                    'category_id' => $request->input('category_id') ?? null,
                    'audio_source_id' => $request->input('audio_source_id') ?? null,
                    'user_id' => $user->id,
                    'status' => $autoApprove ? 'approved' : 'pending',
                    'approved_by' => $autoApprove ? $user->id : null,
                    'is_enabled' => false,
                ]);
            });

            $scriptContent = $request->input('transcript_text') ?? "";
            if (!empty($scriptContent)) {
                $script = \App\Models\AudioScript::create([
                    'audio_id' => $audio->id,
                    'content' => $scriptContent,
                    'status' => 'draft',
                ]);
                $audio->update(['current_script_id' => $script->id]);


                if ($audio->status === 'approved') {
                    app(\App\Services\Audio\AudioPublishService::class)->generateDraftSnapshot($audio);
                }
            }

            if ($request->filled('tags')) {
                $tagIds = explode(',', $request->input('tags'));
                $tagIds = array_filter(array_map('trim', $tagIds));
                if (!empty($tagIds)) {
                    $nonDurationTagIds = \App\Models\AudioTag::query()
                        ->whereIn('id', $tagIds)
                        ->where('type', '!=', \App\Models\AudioTag::TYPE_DURATION)
                        ->pluck('id')
                        ->all();
                    if (!empty($nonDurationTagIds)) {
                        $audio->audioTags()->sync($nonDurationTagIds);
                    }
                }
            }

            app(\App\Services\Audio\AudioDurationTagService::class)->syncForAudio($audio->fresh());

            if ($request->filled('topics')) {
                $topicIds = explode(',', $request->input('topics'));
                $topicIds = array_filter(array_map('trim', $topicIds));
                if (!empty($topicIds)) {
                    $audio->audioTopics()->sync($topicIds);
                }
            }

            return $audio;
        });

        try {
            $mediaService->normalizeAudioAssets($audio);
            $audio->refresh();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[AudioUpload] Cloudinary folder normalize skipped', [
                'audio_id' => $audio->id,
                'error' => $e->getMessage(),
            ]);
        }

        $isStaffUpload = $autoApprove;

        app(NotificationService::class)->notifyUser($user->id, [
            'title' => $isStaffUpload ? 'Tạo bài nghe thành công' : 'Đóng góp bài nghe thành công',
            'content' => $isStaffUpload
                ? sprintf('Bài "%s" đã được tạo và phê duyệt trên hệ thống.', $audio->title)
                : sprintf(
                    'Bài "%s" đã gửi thành công. Chúng tôi sẽ xem xét và phản hồi sớm.',
                    $audio->title,
                ),
            'type' => AppNotificationTypes::AUDIO_UPLOADED,
            'target_url' => $isStaffUpload ? "audio://{$audio->id}" : null,
            'metadata' => [
                'audio' => ['id' => $audio->id, 'title' => $audio->title],
                'status' => $audio->status,
            ],
        ]);

        return response()->json([
            'success' => true,
            'message' => $isStaffUpload
                ? 'Tạo bài nghe thành công và đã được phê duyệt.'
                : 'Gửi đóng góp bài nghe thành công! Đang chờ kiểm duyệt từ ban quản trị.',
            'data' => new AudioResource($audio->load(['currentSnapshot.lines', 'user:id,name,avatar_public_id']))
        ], 201);
    }

    public function getUploadOptions()
    {
        return response()->json([
            'success' => true,
            'data' => $this->filterOptionsPayload(),
        ]);
    }

    public function getFilterOptions()
    {
        return response()->json([
            'success' => true,
            'data' => $this->filterOptionsPayload(),
        ]);
    }

    private function filterOptionsPayload(): array
    {
        return AudioFilterOptionsCache::remember(fn() => $this->buildFilterOptionsPayload());
    }

    private function buildFilterOptionsPayload(): array
    {
        $categories = \App\Models\AudioCategory::select('id', 'name', 'slug')
            ->orderBy('name')
            ->get();
        $sources = \App\Models\AudioSource::select('id', 'name', 'slug')
            ->orderBy('name')
            ->get();
        $difficulties = \App\Models\AudioDifficulty::select('id', 'name', 'level')
            ->orderBy('level')
            ->get();

        $tags = \App\Models\AudioTag::query()
            ->filterTags()
            ->withCount([
                'audios as audio_count' => function ($q) {
                    $q->where('status', 'approved')->where('is_enabled', true);
                }
            ])
            ->get()
            ->map(fn(\App\Models\AudioTag $tag) => $this->formatTagForFilters($tag))
            ->values();

        $exploreTopics = \App\Models\AudioTopic::query()
            ->forExplore()
            ->withCount([
                'audios as audio_count' => function ($q) {
                    $q->where('status', 'approved')->where('is_enabled', true);
                }
            ])
            ->get()
            ->filter(fn(\App\Models\AudioTopic $topic) => $topic->audio_count > 0 || filled($topic->cover_public_id))
            ->map(fn(\App\Models\AudioTopic $topic) => $this->formatTopicForFilters($topic))
            ->values();

        return [
            'categories' => $categories,
            'sources' => $sources,
            'tags' => $tags,
            'topics' => $exploreTopics,
            'explore_topics' => $exploreTopics,
            'difficulties' => $difficulties,
        ];
    }

    private function formatTagForFilters(\App\Models\AudioTag $tag): array
    {
        return [
            'id' => $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
            'type' => $tag->type,
            'sort_order' => $tag->sort_order,
            'is_active' => $tag->is_active,
            'audio_count' => (int) ($tag->audio_count ?? 0),
        ];
    }

    private function formatTopicForFilters(\App\Models\AudioTopic $topic): array
    {
        return [
            'id' => $topic->id,
            'name' => $topic->name,
            'slug' => $topic->slug,
            'color_hex' => $topic->color_hex,
            'sort_order' => $topic->sort_order,
            'is_active' => $topic->is_active,
            'cover_public_id' => $topic->cover_public_id,
            'cover_url' => $topic->cover_url,
            'audio_count' => (int) ($topic->audio_count ?? 0),
        ];
    }
}
