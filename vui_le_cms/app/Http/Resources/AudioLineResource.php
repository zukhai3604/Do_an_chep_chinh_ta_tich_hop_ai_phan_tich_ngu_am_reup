<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AudioLineResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'start_time_ms' => (int) $this->start_time_ms,
            'end_time_ms' => (int) $this->end_time_ms,
            'text' => $this->text,
            'order_index' => (int) $this->order_index,
            'start_index' => (int) $this->start_index,
            'end_index' => (int) $this->end_index,
        ];

        return $this->filterFields($data, $request);
    }
}
