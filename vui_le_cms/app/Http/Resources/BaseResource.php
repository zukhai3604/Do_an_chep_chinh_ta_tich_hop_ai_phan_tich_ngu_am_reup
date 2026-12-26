<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class BaseResource extends JsonResource
{

    protected array $allowedIncludes = [];
    protected array $allowedFields = [];


    protected function date($value)
    {
        return $value?->toISOString();
    }


    protected function shouldInclude(string $key, $request): bool
    {

        if (!in_array($key, $this->allowedIncludes)) {
            return false;
        }


        $includes = explode(',', $request->query('include', ''));
        return in_array($key, $includes);
    }


    protected function filterFields(array $data, $request): array
    {
        $fieldsParam = $request->query('fields');


        if ($fieldsParam) {
            $requestedFields = explode(',', $fieldsParam);
            $effectiveFields = array_intersect($requestedFields, $this->allowedFields);


            if (!empty($effectiveFields)) {


                return array_intersect_key($data, array_flip($effectiveFields));
            }
        }

        return $data;
    }


    protected function limitCollection($collection, $limit = 10)
    {
        return $collection->take($limit);
    }
}
