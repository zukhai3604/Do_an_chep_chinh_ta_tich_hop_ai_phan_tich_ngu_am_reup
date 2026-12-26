<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Responses\ApiResponse;
use App\Models\Audio;
use App\Services\Audio\AudioProgressManager;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Audio Progress', description: 'Theo dõi tiến độ học tập')]
class AudioProgressController extends BaseApiController
{
    public function __construct(
        private readonly AudioProgressManager $manager
    ) {}

    #[OA\Post(
        path: '/api/audios/{id}/progress',
        summary: 'Cập nhật tiến độ nghe',
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['position_ms'],
                properties: [
                    new OA\Property(property: 'position_ms', type: 'integer', example: 15000),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Success'),
            new OA\Response(response: 401, description: 'Unauthorized')
        ]
    )]
    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'position_ms' => 'required|integer|min:0',
        ]);

        $audio = Audio::findOrFail($id);
        $positionMs = (int) $validated['position_ms'];

        $this->manager->updateProgress(
            $request->user()->id,
            $audio,
            $positionMs
        );

        return ApiResponse::success([
            'user_id' => $request->user()->id,
            'audio_id' => $id,
            'position_ms' => $positionMs,
        ], 'Đã cập nhật tiến độ.');
    }

    #[OA\Get(
        path: '/api/audios/{id}/progress',
        summary: 'Lấy tiến độ nghe hiện tại',
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Success')
        ]
    )]
    public function show(Request $request, string $id)
    {
        $progress = $this->manager->getProgress($request->user()->id, $id);

        return ApiResponse::success([
            'position_ms' => $progress['last_position_ms'],
            'last_position_ms' => $progress['last_position_ms'],
        ], 'Tiến độ bài nghe.');
    }
}
