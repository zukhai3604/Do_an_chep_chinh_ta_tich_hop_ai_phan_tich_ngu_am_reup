<?php

namespace App\Swagger\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: "ApiResponse",
    type: "object",
    description: "Standard API response wrapper",
    properties: [
        new OA\Property(property: "data", type: "object", nullable: true, description: "Response payload"),
        new OA\Property(property: "message", type: "string", example: "Success", description: "Human-readable status message"),
        new OA\Property(property: "errors", type: "object", nullable: true, description: "Validation or error details")
    ]
)]
#[OA\Schema(
    schema: "PaginationMeta",
    type: "object",
    description: "Pagination metadata",
    properties: [
        new OA\Property(property: "current_page", type: "integer", example: 1),
        new OA\Property(property: "last_page", type: "integer", example: 5),
        new OA\Property(property: "per_page", type: "integer", example: 15),
        new OA\Property(property: "total", type: "integer", example: 72)
    ]
)]
#[OA\Schema(
    schema: "ErrorResponse",
    type: "object",
    description: "Standard error response",
    properties: [
        new OA\Property(property: "data", type: "object", nullable: true, example: null),
        new OA\Property(property: "message", type: "string", example: "Unauthorized"),
        new OA\Property(property: "errors", type: "object", nullable: true, example: null)
    ]
)]
#[OA\Schema(
    schema: "ValidationErrorResponse",
    type: "object",
    description: "Validation error response",
    properties: [
        new OA\Property(property: "data", type: "object", nullable: true, example: null),
        new OA\Property(property: "message", type: "string", example: "The given data was invalid."),
        new OA\Property(
            property: "errors",
            type: "object",
            example: ["position_ms" => ["The position ms field is required."]]
        )
    ]
)]
class ApiResponse
{
}
