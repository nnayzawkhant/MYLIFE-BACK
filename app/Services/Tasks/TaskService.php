<?php

namespace App\Services\Tasks;

use App\Models\Category;
use App\Models\Task;
use App\Models\User;
use App\Services\Tags\TagService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskService
{
    public function __construct(private readonly TagService $tags) {}

    public function listFor(User $user, array $filters): LengthAwarePaginator
    {
        $query = Task::query()
            ->where('user_id', $user->id)
            ->with([
                'taskCategory',
                'tags' => fn (MorphToMany $tags): MorphToMany => $tags->wherePivot('user_id', $user->id),
            ])
            ->withCount([
                'subtasks',
                'subtasks as completed_subtasks_count' => fn (Builder $subtasks): Builder => $subtasks
                    ->where('status', 'completed'),
            ]);

        if (! empty($filters['parent_task_id'])) {
            $parent = $this->findFor($user, $filters['parent_task_id']);
            $query->where('parent_task_id', $parent->id);
        } else {
            $query->whereNull('parent_task_id');
        }

        if (isset($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(fn (Builder $query): Builder => $query
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%'));
        }
        foreach (['status', 'priority'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['category_id'])) {
            $query->whereHas('taskCategory', fn (Builder $category): Builder => $category
                ->where('uuid', $filters['category_id'])
                ->where('user_id', $user->id));
        }

        $tagUuids = array_values(array_unique(array_filter([
            $filters['tag_id'] ?? null,
            ...($filters['tag_ids'] ?? []),
        ])));
        if ($tagUuids !== []) {
            $query->whereExists(fn ($tags): mixed => $tags
                ->selectRaw('1')
                ->from('taggables')
                ->join('tags', 'tags.id', '=', 'taggables.tag_id')
                ->whereColumn('taggables.taggable_id', 'tasks.id')
                ->where('taggables.taggable_type', 'task')
                ->where('taggables.user_id', $user->id)
                ->where('tags.user_id', $user->id)
                ->whereIn('tags.uuid', $tagUuids));
        }

        $timezone = $this->timezone($user);
        foreach (['date', 'due_date'] as $field) {
            if (isset($filters[$field])) {
                [$start, $end] = $this->localDateBounds($filters[$field], $timezone);
                $query->where('due_at', '>=', $start)->where('due_at', '<', $end);
            }
        }
        if (isset($filters['from_date'])) {
            [$start] = $this->localDateBounds($filters['from_date'], $timezone);
            $query->where('due_at', '>=', $start);
        }
        if (isset($filters['to_date'])) {
            [, $end] = $this->localDateBounds($filters['to_date'], $timezone);
            $query->where('due_at', '<', $end);
        }
        if (array_key_exists('overdue', $filters) && $filters['overdue'] !== null) {
            if (filter_var($filters['overdue'], FILTER_VALIDATE_BOOLEAN)) {
                $query->whereIn('status', ['pending', 'in_progress'])
                    ->whereNotNull('due_at')
                    ->where('due_at', '<', $this->utcNow());
            } else {
                $now = $this->utcNow();
                $query->where(fn (Builder $query): Builder => $query
                    ->whereNotIn('status', ['pending', 'in_progress'])
                    ->orWhereNull('due_at')
                    ->orWhere('due_at', '>=', $now));
            }
        }
        if (array_key_exists('completed', $filters) && $filters['completed'] !== null) {
            $query->where(
                'status',
                filter_var($filters['completed'], FILTER_VALIDATE_BOOLEAN) ? '=' : '!=',
                'completed',
            );
        }

        $direction = $filters['sort_direction'] ?? 'asc';
        $query->orderByDesc('is_pinned');
        match ($filters['sort_by'] ?? 'due_at') {
            'priority' => $query->orderByRaw(
                "CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END ".$direction,
            ),
            'due_at' => $query->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_at', $direction),
            default => $query->orderBy($filters['sort_by'] ?? 'due_at', $direction),
        };
        $query->orderBy('sort_order')->orderByDesc('created_at');

        return $query->paginate($filters['per_page'] ?? 20);
    }

    public function summary(User $user): array
    {
        $timezone = $this->timezone($user);
        $now = CarbonImmutable::now($timezone);
        $startOfDay = $now->startOfDay()->utc();
        $endOfDay = $now->addDay()->startOfDay()->utc();
        $upcomingEnd = $now->startOfDay()->addDays(8)->utc();
        $tasks = Task::query()->where('user_id', $user->id)->whereNull('parent_task_id');
        $nowUtc = $now->utc();

        return [
            'total_tasks' => (clone $tasks)->count(),
            'pending_tasks' => (clone $tasks)->where('status', 'pending')->count(),
            'in_progress_tasks' => (clone $tasks)->where('status', 'in_progress')->count(),
            'completed_tasks' => (clone $tasks)->where('status', 'completed')->count(),
            'cancelled_tasks' => (clone $tasks)->where('status', 'cancelled')->count(),
            'overdue_tasks' => (clone $tasks)->whereIn('status', ['pending', 'in_progress'])
                ->whereNotNull('due_at')->where('due_at', '<', $nowUtc)->count(),
            'due_today_tasks' => (clone $tasks)->whereIn('status', ['pending', 'in_progress'])
                ->whereNotNull('due_at')->where('due_at', '>=', $nowUtc)
                ->where('due_at', '>=', $startOfDay)
                ->where('due_at', '<', $endOfDay)->count(),
            'upcoming_tasks' => (clone $tasks)->whereIn('status', ['pending', 'in_progress'])
                ->whereNotNull('due_at')->where('due_at', '>=', $endOfDay)
                ->where('due_at', '<', $upcomingEnd)->count(),
            'timezone' => $timezone,
            'as_of' => $now->toIso8601String(),
        ];
    }

    public function findFor(User $user, string $uuid): Task
    {
        return Task::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->with([
                'taskCategory',
                'parentTask',
                'tags' => fn (MorphToMany $tags): MorphToMany => $tags->wherePivot('user_id', $user->id),
                'subtasks.taskCategory',
                'subtasks.tags' => fn (MorphToMany $tags): MorphToMany => $tags->wherePivot('user_id', $user->id),
            ])
            ->withCount([
                'subtasks',
                'subtasks as completed_subtasks_count' => fn (Builder $subtasks): Builder => $subtasks
                    ->where('status', 'completed'),
            ])
            ->firstOrFail();
    }

    public function create(User $user, array $attributes): Task
    {
        return DB::transaction(function () use ($user, $attributes): Task {
            $tagUuids = $attributes['tag_ids'] ?? [];
            $parent = $this->resolveParent($user, $attributes['parent_task_id'] ?? null);
            $categoryId = array_key_exists('category_id', $attributes)
                ? $this->resolveCategory($user, $attributes['category_id'])
                : null;
            $startAt = $this->toUtc($attributes['start_at'] ?? null, $user);
            $dueAt = $this->toUtc($attributes['due_at'] ?? null, $user);
            $this->assertDateOrder($startAt, $dueAt);
            $status = $attributes['status'] ?? 'pending';
            $task = $user->tasks()->create([
                'title' => trim($attributes['title']),
                'description' => $attributes['description'] ?? null,
                'status' => $status,
                'priority' => $attributes['priority'] ?? 'medium',
                'category_id' => $categoryId,
                'parent_task_id' => $parent?->id,
                'start_at' => $startAt,
                'due_at' => $dueAt,
                'estimated_minutes' => $attributes['estimated_minutes'] ?? null,
                'actual_minutes' => null,
                'completed_at' => $status === 'completed' ? $this->utcNow() : null,
                'sort_order' => $attributes['sort_order'] ?? 0,
                'is_pinned' => $attributes['is_pinned'] ?? false,
            ]);
            if (array_key_exists('tag_ids', $attributes)) {
                $this->tags->assignTo($user, 'task', $task->uuid, $tagUuids);
            }

            return $this->findFor($user, $task->uuid);
        });
    }

    public function update(User $user, string $uuid, array $attributes): Task
    {
        return DB::transaction(function () use ($user, $uuid, $attributes): Task {
            $task = $this->findFor($user, $uuid);
            $tagUuids = $attributes['tag_ids'] ?? null;
            unset($attributes['tag_ids']);

            if (array_key_exists('category_id', $attributes)) {
                $attributes['category_id'] = $this->resolveCategory($user, $attributes['category_id']);
            }
            if (array_key_exists('start_at', $attributes)) {
                $attributes['start_at'] = $this->toUtc($attributes['start_at'], $user);
            }
            if (array_key_exists('due_at', $attributes)) {
                $attributes['due_at'] = $this->toUtc($attributes['due_at'], $user);
            }
            $startForComparison = array_key_exists('start_at', $attributes)
                ? $attributes['start_at']
                : $task->start_at;
            $dueForComparison = array_key_exists('due_at', $attributes)
                ? $attributes['due_at']
                : $task->due_at;
            $this->assertDateOrder($startForComparison, $dueForComparison);
            if (isset($attributes['title'])) {
                $attributes['title'] = trim($attributes['title']);
            }
            $task->fill($attributes)->save();

            if ($tagUuids !== null) {
                $this->tags->assignTo($user, 'task', $task->uuid, $tagUuids);
            }

            return $this->findFor($user, $uuid);
        });
    }

    public function createSubtask(User $user, string $parentUuid, array $attributes): Task
    {
        $parent = $this->findFor($user, $parentUuid);
        if ($parent->parent_task_id !== null || in_array($parent->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'parent_task_id' => ['Subtasks can only be added to an active top-level task.'],
            ]);
        }
        $attributes['parent_task_id'] = $parent->uuid;

        return $this->create($user, $attributes);
    }

    public function updateSubtask(
        User $user,
        string $parentUuid,
        string $subtaskUuid,
        array $attributes,
    ): Task {
        $parent = $this->findFor($user, $parentUuid);
        $subtask = Task::query()
            ->where('user_id', $user->id)
            ->where('parent_task_id', $parent->id)
            ->where('uuid', $subtaskUuid)
            ->firstOrFail();

        return $this->update($user, $subtask->uuid, $attributes);
    }

    public function subtasks(User $user, string $parentUuid): array
    {
        $parent = $this->findFor($user, $parentUuid);

        return $parent->subtasks()
            ->with([
                'taskCategory',
                'tags' => fn (MorphToMany $tags): MorphToMany => $tags->wherePivot('user_id', $user->id),
            ])
            ->withCount('subtasks')
            ->get()
            ->all();
    }

    public function delete(User $user, string $uuid): void
    {
        DB::transaction(function () use ($user, $uuid): void {
            $task = $this->findFor($user, $uuid);
            $this->deleteTaskAndSubtasks($user, $task);
        });
    }

    public function deleteSubtask(User $user, string $parentUuid, string $subtaskUuid): void
    {
        DB::transaction(function () use ($user, $parentUuid, $subtaskUuid): void {
            $parent = $this->findFor($user, $parentUuid);
            $subtask = Task::query()
                ->where('user_id', $user->id)
                ->where('parent_task_id', $parent->id)
                ->where('uuid', $subtaskUuid)
                ->firstOrFail();
            $this->deleteTaskAndSubtasks($user, $subtask);
        });
    }

    public function setStatus(User $user, string $uuid, string $status): Task
    {
        return DB::transaction(function () use ($user, $uuid, $status): Task {
            $task = $this->findFor($user, $uuid);
            $this->transition($task, $status);

            return $this->findFor($user, $uuid);
        });
    }

    public function complete(User $user, string $uuid, ?int $actualMinutes = null): Task
    {
        return DB::transaction(function () use ($user, $uuid, $actualMinutes): Task {
            $task = $this->findFor($user, $uuid);
            if ($task->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'status' => ['Cancelled tasks cannot be completed. Reopen the task first.'],
                ]);
            }
            if ($task->status !== 'completed') {
                $this->transition($task, 'completed', $actualMinutes);
            } elseif ($actualMinutes !== null) {
                $task->forceFill(['actual_minutes' => $actualMinutes])->save();
            }

            return $this->findFor($user, $uuid);
        });
    }

    public function reopen(User $user, string $uuid): Task
    {
        return DB::transaction(function () use ($user, $uuid): Task {
            $task = $this->findFor($user, $uuid);
            if ($task->status !== 'completed') {
                throw ValidationException::withMessages([
                    'status' => ['Only completed tasks can be reopened.'],
                ]);
            }
            $this->transition($task, 'pending');

            return $this->findFor($user, $uuid);
        });
    }

    public function setPinned(User $user, string $uuid, bool $isPinned): Task
    {
        $task = $this->findFor($user, $uuid);
        $task->forceFill(['is_pinned' => $isPinned])->save();

        return $this->findFor($user, $uuid);
    }

    public function reorder(User $user, ?string $parentUuid, array $items): void
    {
        DB::transaction(function () use ($user, $parentUuid, $items): void {
            $parent = $parentUuid === null ? null : $this->findFor($user, $parentUuid);
            if ($parent?->parent_task_id !== null) {
                throw ValidationException::withMessages([
                    'parent_task_id' => ['Nested subtasks cannot contain their own subtasks.'],
                ]);
            }
            $uuids = array_column($items, 'uuid');
            $query = Task::query()
                ->where('user_id', $user->id)
                ->whereIn('uuid', $uuids);
            $parent === null
                ? $query->whereNull('parent_task_id')
                : $query->where('parent_task_id', $parent->id);
            $tasks = $query->lockForUpdate()->get()->keyBy('uuid');
            if ($tasks->count() !== count($items)) {
                abort(404);
            }
            foreach ($items as $item) {
                $tasks->get($item['uuid'])->forceFill(['sort_order' => $item['sort_order']])->save();
            }
        });
    }

    private function transition(Task $task, string $status, ?int $actualMinutes = null): void
    {
        if ($task->status === $status) {
            if ($status === 'completed' && $actualMinutes !== null) {
                $task->forceFill(['actual_minutes' => $actualMinutes])->save();
            }

            return;
        }
        $allowed = match ($task->status) {
            'pending' => ['in_progress', 'completed', 'cancelled'],
            'in_progress' => ['pending', 'completed', 'cancelled'],
            'completed' => ['pending', 'in_progress'],
            'cancelled' => ['pending', 'in_progress'],
            default => [],
        };
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => ["The status transition from {$task->status} to {$status} is not allowed."],
            ]);
        }
        $task->forceFill([
            'status' => $status,
            'completed_at' => $status === 'completed' ? $this->utcNow() : null,
            'actual_minutes' => $status === 'completed' ? $actualMinutes : null,
        ])->save();
    }

    private function deleteTaskAndSubtasks(User $user, Task $task): void
    {
        $subtasks = Task::query()
            ->where('user_id', $user->id)
            ->where('parent_task_id', $task->id)
            ->get();
        $ids = $subtasks->pluck('id')->push($task->id)->all();
        DB::table('taggables')
            ->where('user_id', $user->id)
            ->where('taggable_type', 'task')
            ->whereIn('taggable_id', $ids)
            ->delete();
        $subtasks->each(fn (Task $subtask) => $subtask->delete());
        $task->delete();
    }

    private function resolveCategory(User $user, ?string $uuid): ?int
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }
        $category = Category::query()
            ->where('uuid', $uuid)
            ->where('type', 'tasks')
            ->where('is_active', true)
            ->where('user_id', $user->id)
            ->first();
        if ($category === null) {
            throw ValidationException::withMessages([
                'category_id' => ['Select an active task category available to this account.'],
            ]);
        }

        return $category->id;
    }

    private function resolveParent(User $user, ?string $uuid): ?Task
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }
        $parent = Task::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->whereNull('parent_task_id')
            ->first();
        if ($parent === null || in_array($parent->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'parent_task_id' => ['Select an active top-level task owned by this account.'],
            ]);
        }

        return $parent;
    }

    private function assertDateOrder(
        CarbonImmutable|string|null $startAt,
        CarbonImmutable|string|null $dueAt,
    ): void {
        if ($startAt !== null && $dueAt !== null &&
            CarbonImmutable::parse($dueAt)->lt(CarbonImmutable::parse($startAt))) {
            throw ValidationException::withMessages([
                'due_at' => ['The due date must be on or after the start date.'],
            ]);
        }
    }

    private function toUtc(?string $value, User $user): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, $this->timezone($user))->utc();
    }

    private function localDateBounds(string $date, string $timezone): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone)->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }

    private function timezone(User $user): string
    {
        $user->loadMissing(['preferences', 'profile']);

        return $user->preferences?->timezone
            ?? $user->profile?->timezone
            ?? 'Asia/Yangon';
    }

    private function utcNow(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }
}
