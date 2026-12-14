<?php

namespace App\Http\Resources\Api\V1\Categories;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'description' => $this->description,
            'type' => $this->type,
            'icon' => $this->icon,
            'color' => $this->color,
            'parent_id' => $this->whenLoaded('parent', fn () => $this->parent?->uuid),
            'parent' => $this->whenLoaded('parent', fn () => $this->parent === null ? null : [
                'uuid' => $this->parent->uuid,
                'name' => $this->parent->name,
            ]),
            'children' => $this->whenLoaded('children', fn () => $this->children
                ->map(fn ($child): array => [
                    'uuid' => $child->uuid,
                    'name' => $child->name,
                    'type' => $child->type,
                    'icon' => $child->icon,
                    'color' => $child->color,
                    'is_active' => $child->is_active,
                    'sort_order' => $child->sort_order,
                ])
                ->values()),
            'is_system' => $this->is_system,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
