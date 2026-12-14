<?php

namespace App\Services\Calendar;

use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Pagination\LengthAwarePaginator;

class CalendarService
{
    public function __construct(private readonly EventService $events) {}

    public function overview(User $user, array $filters): array
    {
        $timezone = $this->timezone($user, $filters['timezone'] ?? null);
        $date = $this->date($filters['date'] ?? null, $timezone);
        $weekStart = $date->startOfWeek(CarbonInterface::MONDAY);
        $monthStart = $date->startOfMonth();
        $monthEnd = $monthStart->addMonth();

        return [
            'date' => $date->toDateString(),
            'timezone' => $timezone,
            'day' => $this->itemsForRange($user, $date->startOfDay(), $date->addDay()->startOfDay(), $filters),
            'week' => $this->countsByDay(
                $user,
                $weekStart,
                $weekStart->addWeek(),
                $timezone,
                $filters,
            ),
            'month' => $this->countsByDay(
                $user,
                $monthStart,
                $monthEnd,
                $timezone,
                $filters,
            ),
        ];
    }

    public function day(User $user, array $filters): array
    {
        $timezone = $this->timezone($user, $filters['timezone'] ?? null);
        $date = $this->date($filters['date'] ?? null, $timezone);
        $start = $date->startOfDay();
        $end = $start->addDay();

        return [
            'date' => $date->toDateString(),
            'timezone' => $timezone,
            'items' => $this->itemsForRange($user, $start, $end, $filters),
        ];
    }

    public function week(User $user, array $filters): array
    {
        $timezone = $this->timezone($user, $filters['timezone'] ?? null);
        $date = $this->date($filters['start_date'] ?? $filters['date'] ?? null, $timezone);
        $start = $date->startOfWeek(CarbonInterface::MONDAY);
        $end = $start->addWeek();

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $end->subDay()->toDateString(),
            'timezone' => $timezone,
            'items' => $this->itemsForRange($user, $start, $end, $filters),
            'days' => $this->countsByDay($user, $start, $end, $timezone, $filters),
        ];
    }

    public function month(User $user, array $filters): array
    {
        $timezone = $this->timezone($user, $filters['timezone'] ?? null);
        $now = CarbonImmutable::now($timezone);
        $date = isset($filters['year'], $filters['month'])
            ? CarbonImmutable::create((int) $filters['year'], (int) $filters['month'], 1, 0, 0, 0, $timezone)
            : $this->date($filters['date'] ?? null, $timezone);
        $start = $date->startOfMonth();
        $end = $start->addMonth();

        return [
            'year' => $start->year,
            'month' => $start->month,
            'timezone' => $timezone,
            'items' => $this->itemsForRange($user, $start, $end, $filters),
            'days' => $this->countsByDay($user, $start, $end, $timezone, $filters),
            'today' => $now->toDateString(),
        ];
    }

    public function summary(User $user, array $filters): array
    {
        $timezone = $this->timezone($user, $filters['timezone'] ?? null);
        $date = $this->date($filters['date'] ?? null, $timezone);
        $start = $date->startOfMonth();
        $end = $start->addMonth();
        $items = $this->itemsForRange($user, $start, $end, $filters);
        $counts = ['events' => 0, 'tasks' => 0, 'completed_tasks' => 0, 'all_day_events' => 0];
        foreach ($items as $item) {
            $counts[$item['type'].'s']++;
            if ($item['type'] === 'task' && $item['status'] === 'completed') {
                $counts['completed_tasks']++;
            }
            if ($item['type'] === 'event' && $item['is_all_day']) {
                $counts['all_day_events']++;
            }
        }

        return [
            'year' => $start->year,
            'month' => $start->month,
            'timezone' => $timezone,
            ...$counts,
            'total' => count($items),
        ];
    }

    public function agenda(User $user, array $filters): array
    {
        $timezone = $this->timezone($user, $filters['timezone'] ?? null);
        $start = $this->date($filters['start_date'] ?? $filters['date'] ?? null, $timezone);
        $end = isset($filters['end_date'])
            ? $this->date($filters['end_date'], $timezone)->addDay()
            : $start->addDays(30);
        $items = $this->itemsForRange($user, $start->startOfDay(), $end->startOfDay(), $filters);
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 20);
        $paginator = new LengthAwarePaginator(
            array_slice($items, ($page - 1) * $perPage, $perPage),
            count($items),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );

        return [
            'timezone' => $timezone,
            'start_date' => $start->toDateString(),
            'end_date' => $end->subDay()->toDateString(),
            'items' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function timezoneFor(User $user, ?string $preferred = null): string
    {
        return $this->timezone($user, $preferred);
    }

    private function itemsForRange(
        User $user,
        CarbonImmutable $start,
        CarbonImmutable $end,
        array $filters,
    ): array {
        $startUtc = $start->utc();
        $endUtc = $end->utc();
        $items = [];
        if ($filters['include_events'] ?? true) {
            $eventItems = $this->events->occurrencesBetween($user, $startUtc, $endUtc, [
                'category_id' => $filters['category_id'] ?? null,
                'status' => in_array($filters['status'] ?? null, ['scheduled', 'cancelled'], true)
                    ? $filters['status']
                    : null,
            ]);
            $items = array_merge($items, array_map(fn (array $item): array => [
                ...$item,
                'starts_at' => $item['starts_at']->toIso8601String(),
                'ends_at' => $item['ends_at']->toIso8601String(),
            ], $eventItems));
        }
        if ($filters['include_tasks'] ?? true) {
            $items = array_merge($items, $this->taskItems($user, $startUtc, $endUtc, $filters));
        }
        if (isset($filters['search'])) {
            $search = mb_strtolower(trim($filters['search']));
            $items = array_values(array_filter(
                $items,
                fn (array $item): bool => str_contains(mb_strtolower($item['title']), $search),
            ));
        }

        usort(
            $items,
            fn (array $first, array $second): int => strcmp($first['starts_at'], $second['starts_at']),
        );

        return $items;
    }

    private function taskItems(
        User $user,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        array $filters,
    ): array {
        $query = Task::query()
            ->where('user_id', $user->id)
            ->where(function (Builder $tasks) use ($startUtc, $endUtc): void {
                $tasks->whereBetween('start_at', [$startUtc, $endUtc])
                    ->orWhereBetween('due_at', [$startUtc, $endUtc])
                    ->orWhere(function (Builder $spans) use ($startUtc, $endUtc): void {
                        $spans->where('start_at', '<', $startUtc)
                            ->where('due_at', '>', $endUtc);
                    });
            })
            ->with([
                'taskCategory',
                'tags' => fn (MorphToMany $tags): MorphToMany => $tags->wherePivot('user_id', $user->id),
            ]);

        if (isset($filters['status']) && in_array($filters['status'], Task::STATUSES, true)) {
            $query->where('status', $filters['status']);
        } else {
            $query->where('status', '!=', 'cancelled');
        }
        if (isset($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }
        if (isset($filters['category_id'])) {
            $query->whereHas('taskCategory', fn (Builder $category): Builder => $category
                ->where('uuid', $filters['category_id'])
                ->where('user_id', $user->id));
        }

        return $query->get()->map(function (Task $task): array {
            $start = $task->start_at ?? $task->due_at;
            $end = $task->due_at ?? $task->start_at;
            $category = $task->taskCategory;

            return [
                'uuid' => $task->uuid,
                'source_uuid' => $task->uuid,
                'type' => 'task',
                'title' => $task->title,
                'description' => $task->description,
                'location' => null,
                'starts_at' => $start?->utc()->toIso8601String(),
                'ends_at' => $end?->utc()->toIso8601String(),
                'is_all_day' => false,
                'timezone' => null,
                'status' => $task->status,
                'priority' => $task->priority,
                'color' => $category?->color,
                'category' => $category === null ? null : [
                    'uuid' => $category->uuid,
                    'name' => $category->name,
                    'color' => $category->color,
                ],
                'category_name' => $category?->name,
                'tags' => $task->tags->map(fn ($tag): array => [
                    'uuid' => $tag->uuid,
                    'name' => $tag->name,
                    'color' => $tag->color,
                ])->values()->all(),
            ];
        })->all();
    }

    private function countsByDay(
        User $user,
        CarbonImmutable $start,
        CarbonImmutable $end,
        string $timezone,
        array $filters,
    ): array {
        $items = $this->itemsForRange($user, $start, $end, $filters);
        $counts = [];
        for ($date = $start; $date->lt($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $counts[$key] = [
                'date' => $key,
                'events' => 0,
                'tasks' => 0,
                'all_day_events' => 0,
            ];
        }
        foreach ($items as $item) {
            $key = CarbonImmutable::parse($item['starts_at'])->setTimezone($timezone)->toDateString();
            if (isset($counts[$key])) {
                $counts[$key][$item['type'].'s']++;
                if ($item['type'] === 'event' && $item['is_all_day']) {
                    $counts[$key]['all_day_events']++;
                }
            }
        }

        return array_values($counts);
    }

    private function date(?string $date, string $timezone): CarbonImmutable
    {
        return $date === null
            ? CarbonImmutable::now($timezone)->startOfDay()
            : CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);
    }

    private function timezone(User $user, ?string $preferred): string
    {
        if ($preferred !== null) {
            return $preferred;
        }
        $user->loadMissing(['preferences', 'profile']);

        return $user->preferences?->timezone
            ?? $user->profile?->timezone
            ?? 'Asia/Yangon';
    }
}
