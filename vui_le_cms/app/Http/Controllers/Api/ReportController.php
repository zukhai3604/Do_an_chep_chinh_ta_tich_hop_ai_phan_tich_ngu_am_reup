<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Report\ReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService
    ) {}

    #[OA\Post(
        path: '/api/reports',
        summary: 'Gửi báo cáo vi phạm (audio, comment, v.v.)',
        tags: ['Reports'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['reportable_type', 'reportable_id', 'reason'],
                properties: [
                    new OA\Property(property: 'reportable_type', type: 'string', enum: ['audio', 'comment'], example: 'audio'),
                    new OA\Property(property: 'reportable_id', type: 'string', format: 'uuid', example: '550e8400-e29b-41d4-a716-446655440000'),
                    new OA\Property(property: 'reason', type: 'string', enum: ['spam', 'inappropriate', 'other'], example: 'spam'),
                    new OA\Property(property: 'description', type: 'string', maxLength: 1000, nullable: true, example: 'Nội dung chứa từ ngữ thô tục.')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Gửi báo cáo thành công',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Cảm ơn bạn đã gửi báo cáo. Chúng tôi sẽ xem xét sớm nhất!'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'id', type: 'string', format: 'uuid', example: 'a1b2c3d4-e5f6-7a8b-9c0d-1e2f3a4b5c6d'),
                                new OA\Property(property: 'status', type: 'string', example: 'pending')
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Chưa đăng nhập'),
            new OA\Response(response: 422, description: 'Lỗi xác thực dữ liệu đầu vào hoặc đối tượng không tồn tại')
        ]
    )]
    public function store(Request $request)
    {
        if ($request->user() === null) {
            abort(401, 'Unauthorized');
        }

        $validated = $request->validate([
            'reportable_type' => ['required', 'string', Rule::in(ReportService::ALLOWED_TYPES)],
            'reportable_id' => [
                'required',
                'string',
                'uuid',
                function ($attribute, $value, $fail) use ($request) {
                    $type = (string) $request->input('reportable_type');
                    $modelClass = ReportService::modelClassForType($type);

                    if (! $modelClass || ! $modelClass::query()->whereKey($value)->exists()) {
                        $fail('Đối tượng báo cáo không tồn tại hoặc không hợp lệ.');
                    }
                },
            ],
            'reason' => ['required', 'string', Rule::in(['spam', 'inappropriate', 'other'])],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'reportable_type.required' => 'Loại đối tượng báo cáo không được để trống.',
            'reportable_type.string' => 'Loại đối tượng báo cáo phải là chuỗi.',
            'reportable_type.in' => 'Loại đối tượng báo cáo không hợp lệ.',
            'reportable_id.required' => 'ID đối tượng báo cáo không được để trống.',
            'reportable_id.string' => 'ID đối tượng báo cáo phải là chuỗi.',
            'reportable_id.uuid' => 'ID đối tượng báo cáo phải là định dạng UUID.',
            'reason.required' => 'Lý do báo cáo không được để trống.',
            'reason.string' => 'Lý do báo cáo phải là chuỗi.',
            'reason.in' => 'Lý do báo cáo không hợp lệ.',
            'description.string' => 'Mô tả chi tiết phải là chuỗi.',
            'description.max' => 'Mô tả chi tiết không được vượt quá 1000 ký tự.',
        ]);

        $report = $this->reportService->createReport($validated);

        return ApiResponse::success([
            'id' => $report->id,
            'status' => $report->status,
            'created_at' => $report->created_at,
        ], 'Cảm ơn bạn đã gửi báo cáo. Chúng tôi sẽ sớm xem xét.', 201);
    }
}
