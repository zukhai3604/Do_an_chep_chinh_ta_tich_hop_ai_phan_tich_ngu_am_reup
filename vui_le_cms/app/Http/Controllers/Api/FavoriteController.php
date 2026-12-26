<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\Audio\FavoriteService;
use App\Http\Resources\Audio\FavoriteAudioResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class FavoriteController extends BaseApiController
{
    public function __construct(private readonly FavoriteService $favoriteService)
    {
    }

    #[OA\Get(
        path: '/api/favorites',
        summary: 'Danh sách bài nghe yêu thích',
        tags: ['Favorites'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                in: 'query',
                description: 'Số lượng bài nghe trên một trang',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lấy danh sách yêu thích thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Danh sách yêu thích.'),
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/AudioResource')
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập')
        ]
    )]
    public function index(Request $request)
    {
        $favorites = $this->favoriteService->getFavorites($request->user(), (int) $request->get('per_page', 15));

        return ApiResponse::success(
            FavoriteAudioResource::collection($favorites),
            'Danh sách yêu thích.'
        );
    }

    #[OA\Post(
        path: '/api/favorites/{id}',
        summary: 'Thêm bài nghe vào danh sách yêu thích',
        tags: ['Favorites'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID của bài nghe',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Đã thêm vào yêu thích.')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 404, description: 'Bài nghe không tồn tại')
        ]
    )]
    public function add(Request $request, string $id)
    {
        $this->favoriteService->addFavorite($request->user(), $id);

        return ApiResponse::success(null, 'Đã thêm vào yêu thích.');
    }

    #[OA\Delete(
        path: '/api/favorites/{id}',
        summary: 'Bỏ bài nghe khỏi danh sách yêu thích',
        tags: ['Favorites'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID của bài nghe',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'uuid')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Đã bỏ khỏi yêu thích.')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 404, description: 'Bài nghe không tồn tại')
        ]
    )]
    public function remove(Request $request, string $id)
    {
        $this->favoriteService->removeFavorite($request->user(), $id);

        return ApiResponse::success(null, 'Đã bỏ khỏi yêu thích.');
    }
}
