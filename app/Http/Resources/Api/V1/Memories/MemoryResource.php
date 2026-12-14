<?php

namespace App\Http\Resources\Api\V1\Memories;

use App\Http\Resources\Api\V1\Tags\TagResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'client_uuid' => $this->client_uuid,
            'title' => $this->title,
            'description' => $this->description,
            'memory_type' => $this->memory_type,
            'category' => $this->whenLoaded('category', fn () => $this->category === null ? null : [
                'uuid' => $this->category->uuid,
                'name' => $this->category->name,
                'color' => $this->category->color,
            ]),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'attachments' => MemoryAttachmentResource::collection($this->whenLoaded('attachments')),
            'memory_date' => $this->memory_date?->utc()->toIso8601String(),
            'is_favorite' => $this->is_favorite,
            'is_archived' => $this->is_archived,
            'deleted_at' => $this->deleted_at?->utc()->toIso8601String(),
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
        ];
    }
}
