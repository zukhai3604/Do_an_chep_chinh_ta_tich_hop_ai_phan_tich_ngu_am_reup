<?php

namespace App\Http\Controllers\Api;

use OpenApi\Attributes as OA;

#[OA\Info(
    title: "VuiLe CMS Enterprise API",
    version: "1.1.0",
    description: "Hệ thống API quản trị chuẩn L5. \n\nDependency Graph: \nIdentity -> Content -> Learning -> Social -> Gamification"
)]
#[OA\Server(url: "/api", description: "Production API Gateway")]
#[OA\SecurityScheme(
    securityScheme: "bearerAuth",
    type: "http",
    scheme: "bearer",
    bearerFormat: "JWT"
)]
class SwaggerProvider
{


    #[OA\Schema(
        schema: "UserResource",
        properties: [
            new OA\Property(property: "id", type: "string", format: "uuid"),
            new OA\Property(property: "name", type: "string"),
            new OA\Property(property: "email", type: "string", format: "email"),
            new OA\Property(property: "avatar_url", type: "string", nullable: true)
        ]
    )]


    #[OA\Schema(
        schema: "AudioResource",
        properties: [
            new OA\Property(property: "id", type: "string", format: "uuid"),
            new OA\Property(property: "title", type: "string"),
            new OA\Property(property: "audio_url", type: "string"),
            new OA\Property(property: "difficulty", type: "string", enum: ["easy", "medium", "hard"]),
            new OA\Property(property: "lyrics", type: "array", items: new OA\Items(ref: "#/components/schemas/LyricResource"), nullable: true)
        ]
    )]

    #[OA\Schema(
        schema: "LyricResource",
        properties: [
            new OA\Property(property: "time_ms", type: "integer"),
            new OA\Property(property: "text", type: "string")
        ]
    )]


    #[OA\Schema(
        schema: "ProgressResource",
        properties: [
            new OA\Property(property: "content_id", type: "string", format: "uuid"),
            new OA\Property(property: "position_ms", type: "integer"),
            new OA\Property(property: "is_completed", type: "boolean"),
            new OA\Property(property: "updated_at", type: "string", format: "date-time")
        ]
    )]


    #[OA\Schema(
        schema: "CommentResource",
        properties: [
            new OA\Property(property: "id", type: "string", format: "uuid"),
            new OA\Property(property: "content", type: "string"),
            new OA\Property(property: "user", type: "object", properties: [
                new OA\Property(property: "id", type: "string"),
                new OA\Property(property: "name", type: "string"),
            ]),
            new OA\Property(property: "created_at", type: "string", format: "date-time"),
            new OA\Property(
                property: "children",
                type: "array",
                items: new OA\Items(ref: "#/components/schemas/CommentResource")
            ),
        ]
    )]


    #[OA\Schema(
        schema: "StreakResource",
        properties: [
            new OA\Property(property: "current_streak", type: "integer"),
            new OA\Property(property: "longest_streak", type: "integer"),
            new OA\Property(property: "last_activity_at", type: "string", format: "date-time")
        ]
    )]

    #[OA\Schema(
        schema: "BadgeResource",
        properties: [
            new OA\Property(property: "id", type: "string", format: "uuid"),
            new OA\Property(property: "name", type: "string"),
            new OA\Property(property: "icon_url", type: "string"),
            new OA\Property(property: "unlocked_at", type: "string", format: "date-time")
        ]
    )]

    public function index() {}
}
