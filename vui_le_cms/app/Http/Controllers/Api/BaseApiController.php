<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Exceptions\ArchitectureViolationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

abstract class BaseApiController extends Controller
{

    protected function response($data, string $message = '', int $code = 200)
    {
        $this->enforceResource($data);

        return ApiResponse::success($data, $message, $code);
    }

    protected function enforceResource($data)
    {
        if ($data instanceof Model) {
            throw new ArchitectureViolationException(
                "VIOLATION: Direct Model [" . get_class($data) . "] return detected. Use Resources."
            );
        }

        if (is_array($data)) {
            foreach ($data as $item) {
                if ($item instanceof Model) {
                    throw new ArchitectureViolationException("VIOLATION: Model leaked inside array.");
                }
            }
        }
    }
}
