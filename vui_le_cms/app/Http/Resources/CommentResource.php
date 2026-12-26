<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class CommentResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'content' => $this->content,
            'parent_id' => $this->parent_id,

            'user' => $this->whenLoaded('user', fn() => new UserResource($this->user)),


            'replies' => $this->when(
                $this->relationLoaded('children'),
                fn() => CommentResource::collection($this->children)
            ),

            'created_at' => $this->date($this->created_at),
        ];

        return $this->filterFields($data, $request);
    }
}
