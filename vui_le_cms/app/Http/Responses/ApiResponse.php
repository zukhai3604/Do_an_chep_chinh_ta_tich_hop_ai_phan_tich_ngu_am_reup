<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'Success', int $code = 200): JsonResponse
    {
        $response = [
            'data'    => $data,
            'message' => $message,
            'errors'  => null,
        ];

        $cacheInfo = null;
        if (is_array($data) && isset($data['cache']) && isset($data['data'])) {
            $cacheInfo = $data['cache'];
            $data = $data['data'];
            $response['data'] = $data;
        }

        if ($data instanceof \Illuminate\Pagination\LengthAwarePaginator) {
            $response['data'] = $data->getCollection()->values();
            $response['meta'] = [
                'current_page' => $data->currentPage(),
                'last_page'    => $data->lastPage(),
                'per_page'     => $data->perPage(),
                'total'        => $data->total(),
            ];
        } elseif ($data instanceof \Illuminate\Http\Resources\Json\AnonymousResourceCollection && $data->resource instanceof \Illuminate\Pagination\LengthAwarePaginator) {
            $paginator = $data->resource;
            $resolved = $data->resolve(request());
            $response['data'] = is_array($resolved) && array_key_exists('data', $resolved)
                ? $resolved['data']
                : $resolved;
            $response['meta'] = [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ];
        }

        $responseJson = response()->json($response, $code);

        if (config('app.debug')) {
            $request = request();
            $responseJson->header('X-Query-Includes', $request->query('include', 'none'));
            $responseJson->header('X-Query-Fields', $request->query('fields', 'all'));
            $responseJson->header('X-Query-Depth', $request->query('depth', '1'));

            if ($cacheInfo) {
                $responseJson->header('X-Cache', $cacheInfo['hit'] ? 'HIT' : 'MISS');
                $responseJson->header('X-Cache-Key', $cacheInfo['key']);
            }
        }

        return $responseJson;
    }

    public static function error(string $message, mixed $errors = null, int $code = 400): JsonResponse
    {
        return response()->json([
            'data'    => null,
            'message' => $message,
            'errors'  => $errors,
        ], $code);
    }
}
