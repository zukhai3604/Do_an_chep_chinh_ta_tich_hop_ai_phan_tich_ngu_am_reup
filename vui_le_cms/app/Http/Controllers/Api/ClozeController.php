<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Queries\ApiQuery;
use App\Http\Resources\ClozeExerciseResource as ExerciseResource;
use App\Http\Resources\ClozeAttemptResource as AttemptResource;
use App\Http\Resources\ClozeProgressResource as ProgressResource;
use App\Http\Responses\ApiResponse;
use App\Services\Cloze\ClozeService;
use App\Services\Cloze\ClozeExerciseResolver;
use App\Models\Audio;
use App\Models\ClozeExercise;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Exercises', description: 'Bài tập điền từ (Cloze Exercises)')]
class ClozeController extends BaseApiController
{
    public function __construct(
        private readonly ClozeService $service
    ) {
    }

    #[OA\Get(
        path: '/api/exercises',
        summary: 'Danh sách bài tập',
        tags: ['Exercises'],
        responses: [
            new OA\Response(response: 200, description: 'Thành công')
        ]
    )]
    public function index(Request $request)
    {
        $queryGov = ApiQuery::fromRequest($request)->validate(
            allowedIncludes: ['audio'],
            allowedFields: ['id', 'title', 'context_level', 'created_at']
        );

        $exercises = $this->service->getExercises(
            $request->only(['audio_id', 'context_level']),
            $queryGov->limit()
        );

        return ApiResponse::success(
            ExerciseResource::collection($exercises),
            'Exercises retrieved successfully.'
        );
    }

    #[OA\Get(
        path: '/api/exercises/{id}',
        summary: 'Chi tiết bài tập',
        tags: ['Cloze'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'include', in: 'query', schema: new OA\Schema(type: 'string', example: 'audio,blanks')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success'),
            new OA\Response(response: 404, description: 'Not found')
        ]
    )]
    public function show(string $id, Request $request)
    {
        $queryGov = ApiQuery::fromRequest($request)->validate(
            allowedIncludes: ['audio', 'blanks'],
            allowedFields: ['id', 'title', 'full_text', 'instructions']
        );

        $exercise = ClozeExercise::with($queryGov->includes())->findOrFail($id);

        return ApiResponse::success(new ExerciseResource($exercise));
    }

    #[OA\Get(
        path: '/api/exercises/{id}/progress',
        summary: 'Lấy tiến trình làm bài hiện tại',
        tags: ['Cloze'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function progress(Request $request, string $id)
    {
        $progress = $this->service->getProgress($request->user()->id, $id);

        if (!$progress) {
            \Illuminate\Support\Facades\Log::error('[API PROGRESS] No progress found for user ' . $request->user()->id . ' and ID ' . $id);
            return ApiResponse::success(['status' => 'not_started'], 'No progress found.');
        }

        $resource = new ProgressResource($progress);
        $data = $resource->toArray($request);
        \Illuminate\Support\Facades\Log::error('[API PROGRESS] Progress found', [
            'user' => $request->user()->id,
            'input_id' => $id,
            'resolved_exercise_id' => $progress->exercise_id,
            'is_outdated' => $data['is_outdated'] ?? null,
            'new_exercise_id' => $data['new_exercise_id'] ?? null,
        ]);

        return ApiResponse::success($resource);
    }

    #[OA\Post(
        path: '/api/exercises/{id}/start',
        summary: 'Bắt đầu làm bài tập mới',
        tags: ['Cloze'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Started')
        ]
    )]
    public function start(Request $request, string $id)
    {
        $result = $this->service->start($request->user()->id, $id);

        return ApiResponse::success([
            'progress_id' => $result['progress']->id,
            'exercise' => new ExerciseResource($result['exercise']),
        ], 'Exercise started successfully.', 201);
    }

    #[OA\Put(
        path: '/api/exercises/{id}/progress',
        summary: 'Lưu tạm tiến trình làm bài',
        tags: ['Cloze'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['answers', 'current_blank_index'],
                properties: [
                    new OA\Property(property: 'answers', type: 'object'),
                    new OA\Property(property: 'current_blank_index', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Saved')
        ]
    )]
    public function saveProgress(Request $request, string $id)
    {
        if ($request->has('level')) {
            $request->merge([
                'level' => \App\Support\Cloze\ClozeLevel::normalize($request->input('level')),
            ]);
        }

        $validated = $request->validate([
            'answers' => [
                'sometimes',
                'array',
                function ($attribute, $value, $fail) {
                    foreach ($value as $key => $val) {
                        if (!is_numeric($key)) {
                            $fail('Chỉ số câu trả lời phải là số.');
                            return;
                        }
                        if ($val !== null && !is_string($val)) {
                            $fail('Mỗi câu trả lời phải là chuỗi hoặc null.');
                            return;
                        }
                    }
                }
            ],
            'current_blank_index' => 'sometimes|integer|min:0',
            'level' => 'sometimes|nullable|string|in:easy,hard',
        ], [
            'answers.array'                => 'Danh sách câu trả lời phải là dạng mảng.',
            'current_blank_index.integer'  => 'Vị trí ô trống hiện tại phải là số nguyên.',
            'current_blank_index.min'      => 'Vị trí ô trống hiện tại không được nhỏ hơn 0.',
            'level.string'                 => 'Cấp độ phải là chuỗi.',
            'level.in'                     => 'Cấp độ không hợp lệ (chỉ chấp nhận easy hoặc hard).',
        ]);

        $progress = $this->service->saveProgress(
            $request->user()->id,
            $id,
            $validated['answers'] ?? [],
            (int) ($validated['current_blank_index'] ?? 0),
            $validated['level'] ?? null
        );

        return ApiResponse::success(new ProgressResource($progress), 'Progress saved successfully.');
    }

    #[OA\Post(
        path: '/api/exercises/{id}/complete',
        summary: 'Hoàn thành bài tập và tính điểm',
        tags: ['Cloze'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['answers'],
                properties: [
                    new OA\Property(property: 'answers', type: 'object', example: ['0' => 'word1', '1' => 'word2']),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Attempt created'),
            new OA\Response(response: 422, description: 'Validation error')
        ]
    )]
    public function complete(Request $request, string $id)
    {
        if ($request->has('level')) {
            $request->merge([
                'level' => \App\Support\Cloze\ClozeLevel::normalize($request->input('level')),
            ]);
        }

        $validated = $request->validate([
            'answers' => [
                'required',
                'array',
                'min:1',
                function ($attribute, $value, $fail) {
                    foreach ($value as $key => $val) {
                        $keyStr = (string) $key;
                        $isNumeric = is_numeric($key);
                        $isWordId = preg_match('/^w_\d+$/', $keyStr) === 1;
                        if (! $isNumeric && ! $isWordId) {
                            $fail('Chỉ số câu trả lời phải là số hoặc định dạng từ (w_N).');
                            return;
                        }
                        if ($val !== null && ! is_string($val)) {
                            $fail('Mỗi câu trả lời phải là chuỗi hoặc null.');
                            return;
                        }
                    }
                },
            ],
            'level' => 'sometimes|string|in:easy,hard',
        ], [
            'answers.required' => 'Danh sách câu trả lời không được để trống.',
            'answers.array'    => 'Danh sách câu trả lời phải là dạng mảng.',
            'answers.min'      => 'Phải có ít nhất một câu trả lời.',
            'level.string'     => 'Cấp độ phải là chuỗi.',
            'level.in'         => 'Cấp độ không hợp lệ (chỉ chấp nhận easy hoặc hard).',
        ]);

        $attempt = $this->service->complete($request->user()->id, $id, $validated['answers']);

        return ApiResponse::success($attempt, 'Exercise completed successfully.', 201);
    }

    #[OA\Get(
        path: '/api/exercises/{id}/attempts',
        summary: 'Lịch sử các lần làm bài',
        tags: ['Cloze'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function attempts(Request $request, string $id)
    {
        $attempts = $this->service->getAttempts($request->user()->id, $id, (int) $request->get('per_page', 15));

        return ApiResponse::success(AttemptResource::collection($attempts), 'Attempts retrieved successfully.');
    }

    #[OA\Get(
        path: '/api/auth/me/attempts',
        summary: 'Lịch sử làm bài chép chính tả của user',
        tags: ['Exercises'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function userAttempts(Request $request)
    {
        $attempts = $this->service->getUserAttempts(
            $request->user()->id,
            (int) $request->get('per_page', 20),
        );

        return ApiResponse::success(AttemptResource::collection($attempts), 'Lịch sử làm bài đã được tải.');
    }

    #[OA\Get(
        path: '/api/exercises/attempts/{id}',
        summary: 'Xem chi tiết kết quả một lần làm bài',
        tags: ['Exercises'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function showAttempt(Request $request, string $id)
    {
        $attempt = $this->service->findAttempt($request->user()->id, $id);
        return ApiResponse::success(new AttemptResource($attempt));
    }

    #[OA\Get(
        path: '/api/exercises/attempts/{id}/ai-coach',
        summary: 'Phân tích AI Coach cho lượt làm bài',
        tags: ['Exercises'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success'),
        ]
    )]
    public function aiCoach(Request $request, string $id)
    {
        $attempt = $this->service->findAttempt($request->user()->id, $id);
        $coachService = app(\App\Services\AiCoach\Pipeline\AiCoachService::class);

        $forceRefresh = $request->boolean('refresh') || $request->boolean('regenerate');
        $result = $coachService->resolveForApi($attempt, $forceRefresh);

        return ApiResponse::success([
            'feedback' => $result['feedback'],
            'meta' => $result['meta'],
        ], 'Listening Coach analysis retrieved successfully.');
    }

    #[OA\Get(
        path: '/api/exercises/{id}/review',
        summary: 'Xem lại kết quả lần làm bài gần nhất',
        tags: ['Exercises'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function review(Request $request, string $id)
    {
        $attempt = $this->service->getLatestAttempt($request->user()->id, $id);

        if (!$attempt) {
            return ApiResponse::success(['status' => 'no_attempts'], 'Chưa có lượt làm bài nào.');
        }

        return ApiResponse::success(new AttemptResource($attempt));
    }

    #[OA\Get(
        path: '/api/auth/learning/exercises/in-progress',
        summary: 'Danh sách bài tập đang làm dở',
        tags: ['Exercises'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function inProgress(Request $request)
    {
        $userId = $request->user()->id;
        $progressList = \App\Models\UserClozeProgress::where('user_id', $userId)
            ->with(['exercise.audio'])
            ->get();

        $exercises = $progressList->map(fn($p) => $p->exercise)->filter();

        return ApiResponse::success(
            ExerciseResource::collection($exercises),
            'Danh sách bài học chép chưa hoàn thành.'
        );
    }

    #[OA\Post(
        path: '/api/exercises/{id}/retry',
        summary: 'Làm lại bài tập (reset tiến độ lưu tạm)',
        tags: ['Exercises'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Reset success')
        ]
    )]
    public function retry(Request $request, string $id)
    {
        $userId = $request->user()->id;
        $audioId = $this->resolveAudioIdForRetry($id);

        app(ClozeExerciseResolver::class)->clearDraftsForAudio($userId, $audioId);

        return ApiResponse::success(null, 'Tiến trình làm bài đã được thiết lập lại.');
    }

    private function resolveAudioIdForRetry(string $id): string
    {
        if ($audio = Audio::query()->find($id)) {
            return $audio->id;
        }

        if ($exercise = ClozeExercise::query()->find($id)) {
            return $exercise->audio_id;
        }

        return $id;
    }
}
