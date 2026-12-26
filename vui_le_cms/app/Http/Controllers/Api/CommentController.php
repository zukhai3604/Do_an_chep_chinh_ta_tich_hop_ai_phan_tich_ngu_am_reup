<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\Comment\CommentService;
use App\Http\Resources\CommentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Comment;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Comments', description: 'Tương tác bình luận trên bài nghe')]
class CommentController extends BaseApiController
{
    public function __construct(private readonly CommentService $commentService)
    {
    }

    #[OA\Get(
        path: '/api/audios/{audioId}/comments',
        summary: 'Danh sách bình luận của bài nghe',
        tags: ['Comments'],
        parameters: [
            new OA\Parameter(name: 'audioId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer', default: 10)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Thành công')
        ]
    )]
    public function index(string $audioId, Request $request)
    {
        $comments = $this->commentService->getCommentsTree($audioId, (int) $request->get('per_page', 10));

        return ApiResponse::success(
            CommentResource::collection($comments),
            'Danh sách bình luận.'
        );
    }

    #[OA\Post(
        path: '/api/audios/{audioId}/comments',
        summary: 'Gửi bình luận mới',
        tags: ['Comments'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'audioId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['content'],
                properties: [
                    new OA\Property(property: 'content', type: 'string'),
                    new OA\Property(property: 'parent_id', type: 'string', format: 'uuid', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Đã gửi bình luận'),
            new OA\Response(response: 422, description: 'Lỗi validate')
        ]
    )]
    public function store(string $audioId, Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string|max:2000',
            'parent_id' => 'nullable|uuid|exists:comments,id',
        ]);

        if (!empty($validated['parent_id'])) {
            $parent = Comment::findOrFail($validated['parent_id']);
            if ($parent->audio_id !== $audioId) {
                return ApiResponse::error('Bình luận cha không thuộc bài nghe này.', null, 422);
            }
        }

        $comment = $this->commentService->createComment($request->user()->id, $audioId, $validated);

        return ApiResponse::success(
            new CommentResource($comment->load('user')),
            'Đã gửi bình luận.',
            201
        );
    }

    #[OA\Put(
        path: '/api/comments/{id}',
        summary: 'Cập nhật bình luận',
        tags: ['Comments'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['content'],
                properties: [
                    new OA\Property(property: 'content', type: 'string')
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Đã cập nhật'),
            new OA\Response(response: 403, description: 'Không có quyền sửa')
        ]
    )]
    public function update(Request $request, string $id)
    {
        $comment = Comment::findOrFail($id);
        $this->authorize('update', $comment);

        $validated = $request->validate(['content' => 'required|string|max:1000']);
        $updated = $this->commentService->updateComment($comment, $validated);

        return ApiResponse::success(new CommentResource($updated), 'Đã cập nhật bình luận.');
    }

    #[OA\Delete(
        path: '/api/comments/{id}',
        summary: 'Xóa bình luận',
        tags: ['Comments'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Đã xóa bình luận'),
            new OA\Response(response: 403, description: 'Không có quyền xóa')
        ]
    )]
    public function destroy(string $id)
    {
        $comment = Comment::findOrFail($id);
        $this->authorize('delete', $comment);

        $this->commentService->deleteComment($comment);
        return ApiResponse::success(null, 'Đã xóa bình luận.');
    }
}
