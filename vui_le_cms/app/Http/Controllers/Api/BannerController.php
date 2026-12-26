<?php

namespace App\Http\Controllers\Api;

use App\Enums\BannerPlacement;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

class BannerController extends Controller
{
    #[OA\Get(
        path: '/api/banners',
        summary: 'Lấy danh sách banner quảng cáo hoạt động',
        tags: ['Banners'],
        parameters: [
            new OA\Parameter(
                name: 'placement',
                in: 'query',
                description: 'Vị trí hiển thị của banner (homepage hoặc explore)',
                required: false,
                schema: new OA\Schema(type: 'string', enum: ['homepage', 'explore'], default: 'homepage')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Danh sách banner hoạt động',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Danh sách banner hoạt động.'),
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                properties: [
                                    new OA\Property(property: 'id', type: 'string', format: 'uuid', example: '550e8400-e29b-41d4-a716-446655440000'),
                                    new OA\Property(property: 'title', type: 'string', example: 'Khám phá bài nghe mới'),
                                    new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Hàng trăm bài nghe chép chính tả mới cập nhật'),
                                    new OA\Property(property: 'image_url', type: 'string', format: 'url', example: 'http://localhost/storage/banners/banner1.png'),
                                    new OA\Property(property: 'link_url', type: 'string', format: 'url', nullable: true, example: 'http://localhost/explore'),
                                    new OA\Property(property: 'link_type', type: 'string', nullable: true, example: 'audio'),
                                    new OA\Property(property: 'link_id', type: 'string', nullable: true, example: '1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d'),
                                    new OA\Property(property: 'sort_order', type: 'integer', example: 1),
                                    new OA\Property(property: 'placement', type: 'string', example: 'homepage'),
                                    new OA\Property(property: 'transition_speed', type: 'integer', example: 3)
                                ]
                            )
                        )
                    ]
                )
            ),
            new OA\Response(response: 422, description: 'Dữ liệu đầu vào không hợp lệ')
        ]
    )]
    public function index(Request $request)
    {
        $validated = $request->validate([
            'placement' => ['sometimes', 'string', Rule::in(array_column(BannerPlacement::cases(), 'value'))],
        ]);

        $placement = $validated['placement'] ?? BannerPlacement::Homepage->value;
        $now = now()->toDateString();

        $banners = Banner::active()
            ->forPlacement($placement)
            ->where(function ($query) use ($now) {
                $query->whereNull('start_date')
                    ->orWhere('start_date', '<=', $now);
            })
            ->where(function ($query) use ($now) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $now);
            })
            ->orderBy('sort_order', 'asc')
            ->get();

        $settings = $this->readBannerSettings();
        $transitionSpeed = $placement === BannerPlacement::Explore->value
            ? (int) ($settings['explore_transition_speed'] ?? $settings['transition_speed'] ?? 3)
            : (int) ($settings['transition_speed'] ?? 3);

        $formattedBanners = $banners->map(function ($banner) use ($transitionSpeed) {
            $imageUrl = $banner->image_url;
            if ($imageUrl && ! str_starts_with($imageUrl, 'http://') && ! str_starts_with($imageUrl, 'https://')) {
                $imageUrl = asset('storage/' . $imageUrl);
            }

            return [
                'id' => $banner->id,
                'title' => $banner->title,
                'description' => $banner->description,
                'image_url' => $imageUrl,
                'link_url' => $banner->link_url,
                'link_type' => $banner->link_type,
                'link_id' => $banner->link_id,
                'sort_order' => $banner->sort_order,
                'placement' => $banner->placement,
                'transition_speed' => $transitionSpeed,
            ];
        });

        return ApiResponse::success(
            $formattedBanners,
            'Danh sách banner hoạt động.'
        );
    }


    private function readBannerSettings(): array
    {
        if (! \Illuminate\Support\Facades\Storage::disk('local')->exists('banner_settings.json')) {
            return [];
        }

        $settings = json_decode(
            \Illuminate\Support\Facades\Storage::disk('local')->get('banner_settings.json'),
            true
        );

        return is_array($settings) ? $settings : [];
    }
}
