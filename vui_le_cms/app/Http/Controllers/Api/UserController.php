<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\User;
use App\Services\User\UserService;
use App\Services\User\UsernameService;
use App\Services\Streak\StreakService;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

class UserController extends BaseApiController
{
    public function __construct(
        private readonly UserService $userService,
        private readonly StreakService $streakService,
    ) {}

    #[OA\Get(
        path: '/api/user/profile',
        summary: 'Lấy thông tin profile user',
        tags: ['User'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function profile(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $user = Cache::remember("user_profile_{$userId}", now()->addMinutes(15), function () use ($request) {
            return $request->user()->load('roles');
        });

        $user->setRelation(
            'streak',
            $this->streakService->getStreak($userId, $request->header('X-Timezone'))
        );

        $userPayload = (new UserResource($user))->toArray($request);
        $userPayload['requires_username'] = ! $user->hasUsername();

        return ApiResponse::success($userPayload);
    }

    #[OA\Post(
        path: '/api/user/profile',
        summary: 'Cập nhật profile user',
        tags: ['User'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'phone', type: 'string'),
                    new OA\Property(property: 'birth_date', type: 'string', format: 'date'),
                    new OA\Property(property: 'gender', type: 'string', enum: ['male', 'female', 'other']),
                    new OA\Property(property: 'avatar', type: 'string', format: 'binary'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Updated')
        ]
    )]
    public function updateProfile(Request $request): JsonResponse
    {
        if ($request->has('full_name') && !$request->has('name')) {
            $request->merge(['name' => $request->input('full_name')]);
        }

        if ($request->has('birth_date')) {
            $birthDate = $request->input('birth_date');
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $birthDate)) {
                $parts = explode('/', $birthDate);
                $request->merge(['birth_date' => "{$parts[2]}-{$parts[1]}-{$parts[0]}"]);
            }
        }

        if ($request->has('gender')) {
            $gender = strtolower($request->input('gender'));
            if ($gender === 'nam') {
                $request->merge(['gender' => 'male']);
            } elseif ($gender === 'nữ') {
                $request->merge(['gender' => 'female']);
            }
        }

        $validated = $request->validate([
            'name'             => 'sometimes|string|max:255',
            'username'         => 'sometimes|string|max:50',
            'phone'            => 'sometimes|string|max:20',
            'birth_date'       => 'sometimes|date',
            'gender'           => 'sometimes|in:male,female,other',
            'avatar'           => 'sometimes|image|max:2048',
            'avatar_public_id' => 'sometimes|string|max:255',
        ]);

        if (array_key_exists('username', $validated)) {
            $validated['username'] = app(UsernameService::class)->validate(
                $validated['username'],
                $request->user()->id,
            );
        }

        $user = $this->userService->updateProfile($request->user(), $validated);
        $user->load('roles');

        Cache::forget("user_profile_{$user->id}");

        $resource = (new UserResource($user))->toArray($request);

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật profile thành công',
            'user'    => $resource,
            'data'    => $resource,
        ]);
    }

    #[OA\Get(
        path: '/api/users/{id}/public-profile',
        summary: 'Lấy thông tin profile công khai của user khác',
        tags: ['User'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function publicProfile(Request $request, $id): JsonResponse
    {
        $user = User::with('roles')->findOrFail($id);
        $user->setRelation(
            'streak',
            $this->streakService->getStreak($user->id, $request->header('X-Timezone'))
        );

        $recentAudios = \App\Models\UserLearningHistory::where('user_id', $id)
            ->with('audio')
            ->orderBy('last_interacted_at', 'desc')
            ->take(10)
            ->get()
            ->map(fn($h) => $h->audio)
            ->filter()
            ->values();

        $publicPlaylists = \App\Models\Playlist::where('user_id', $id)
            ->where('is_public', true)
            ->withCount('audios')
            ->take(10)
            ->get();

        $userPayload = (new UserResource($user))->toArray($request);

        return ApiResponse::success([
            'user' => $userPayload,
            'recent_audios' => \App\Http\Resources\AudioResource::collection($recentAudios),
            'public_playlists' => \App\Http\Resources\PlaylistResource::collection($publicPlaylists)
        ]);
    }

    public function searchUsers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => 'required|string|min:1|max:50',
        ]);

        $query = ltrim(trim($validated['q']), '@');
        if ($query === '') {
            return ApiResponse::success(['users' => []]);
        }

        $users = User::query()
            ->where('status', 'active')
            ->whereNotNull('username')
            ->where('username', 'like', $query . '%')
            ->where('id', '!=', $request->user()->id)
            ->orderBy('username')
            ->limit(10)
            ->get(['id', 'name', 'username', 'avatar_public_id']);

        return ApiResponse::success([
            'users' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'username' => $user->username,
                'name' => $user->name,
                'avatar_url' => $user->avatar_url,
            ])->values(),
        ]);
    }

    public function enrollments(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'data' => [],
            'meta' => [
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 15,
                'total' => 0,
            ],
        ], 'Tính năng khóa học đã được gỡ khỏi hệ thống.');
    }
}
