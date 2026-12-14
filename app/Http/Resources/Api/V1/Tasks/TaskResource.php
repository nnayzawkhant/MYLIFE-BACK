<?php

namespace App\Http\Resources\Api\V1\Tasks;

use App\Http\Resources\Api\V1\Tags\TagResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $subtaskCount = $this->subtasks_count
            ?? ($this->relationLoaded('subtasks') ? $this->subtasks->count() : 0);
        $completedSubtaskCount = $this->completed_subtasks_count
            ?? ($this->relationLoaded('subtasks')
                ? $this->subtasks->where('status', 'completed')->count()
                : 0);

        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'priority' => $this->priority,
            'category' => $this->whenLoaded('taskCategory', fn () => $this->taskCategory === null ? null : [
                'uuid' => $this->taskCategory->uuid,
                'name' => $this->taskCategory->name,
                'type' => $this->taskCategory->type,
                'icon' => $this->taskCategory->icon,
                'color' => $this->taskCategory->color,
            ]),
            'parent_task' => $this->whenLoaded('parentTask', fn () => $this->parentTask === null ? null : [
                'uuid' => $this->parentTask->uuid,
                'title' => $this->parentTask->title,
                'status' => $this->parentTask->status,
            ]),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'subtasks' => TaskResource::collection($this->whenLoaded('subtasks')),
            'subtask_progress' => $subtaskCount === 0 ? null : [
                'completed' => (int) $completedSubtaskCount,
                'total' => (int) $subtaskCount,
                'percentage' => (int) round($completedSubtaskCount / $subtaskCount * 100),
            ],
            'start_at' => $this->start_at?->utc()->toIso8601String(),
            'due_at' => $this->due_at?->utc()->toIso8601String(),
            'estimated_minutes' => $this->estimated_minutes,
            'actual_minutes' => $this->actual_minutes,
            'completed_at' => $this->completed_at?->utc()->toIso8601String(),
            'sort_order' => $this->sort_order,
            'is_pinned' => $this->is_pinned,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
        ];
    }
}
