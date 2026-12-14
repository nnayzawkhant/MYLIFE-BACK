<?php

namespace App\Http\Resources\Api\V1\Calendar;

use App\Http\Resources\Api\V1\Tags\TagResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $recurrence = $this->recurrence_rule;
        if ($recurrence !== null) {
            $recurrence['end_date'] = $this->recurrence_end_at
                ?->setTimezone($this->timezone ?? 'Asia/Yangon')
                ->toDateString();
        }

        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'description' => $this->description,
            'location' => $this->location,
            'category' => $this->whenLoaded('eventCategory', fn () => $this->eventCategory === null ? null : [
                'uuid' => $this->eventCategory->uuid,
                'name' => $this->eventCategory->name,
                'color' => $this->eventCategory->color,
            ]),
            'category_name' => $this->eventCategory?->name ?? $this->category,
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'start_at' => $this->starts_at?->utc()->toIso8601String(),
            'end_at' => $this->ends_at?->utc()->toIso8601String(),
            'is_all_day' => $this->is_all_day,
            'timezone' => $this->timezone ?? 'Asia/Yangon',
            'recurrence' => $recurrence,
            'color' => $this->color ?? $this->eventCategory?->color,
            'status' => $this->status,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
        ];
    }
}
