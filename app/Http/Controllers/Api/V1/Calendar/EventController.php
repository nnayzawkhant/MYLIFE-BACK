<?php

namespace App\Http\Controllers\Api\V1\Calendar;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Calendar\EventQueryRequest;
use App\Http\Requests\Api\V1\Calendar\StoreEventRequest;
use App\Http\Requests\Api\V1\Calendar\UpdateEventRequest;
use App\Http\Resources\Api\V1\Calendar\EventResource;
use App\Models\User;
use App\Services\Calendar\CalendarService;
use App\Services\Calendar\EventService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function __construct(
        private readonly EventService $events,
        private readonly CalendarService $calendar,
    ) {}

    public function index(EventQueryRequest $request): JsonResponse
    {
        $paginator = $this->events->search($this->user($request), $request->validated());

        return $this->success(
            EventResource::collection($paginator->items())->resolve($request),
            'Events retrieved',
            $this->pagination($paginator),
        );
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        $event = $this->events->create($this->user($request), $request->validated());

        return $this->success(
            (new EventResource($event))->resolve($request),
            'Event created',
            [],
            201,
        );
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->success(
            (new EventResource($this->events->findFor($this->user($request), $uuid)))->resolve($request),
            'Event retrieved',
        );
    }

    public function update(UpdateEventRequest $request, string $uuid): JsonResponse
    {
        $event = $this->events->update($this->user($request), $uuid, $request->validated());

        return $this->success((new EventResource($event))->resolve($request), 'Event updated');
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->events->delete($this->user($request), $uuid);

        return $this->success(['deleted' => true], 'Event deleted');
    }

    public function upcoming(EventQueryRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $filters = $request->validated();
        $timezone = $this->calendar->timezoneFor($user, $filters['timezone'] ?? null);
        $start = isset($filters['start_date'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['start_date'], $timezone)
            : CarbonImmutable::now($timezone)->startOfDay();
        $end = isset($filters['end_date'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['end_date'], $timezone)->addDay()
            : $start->addDays(31);
        $items = $this->events->occurrencesBetween($user, $start->utc(), $end->utc(), [
            'category_id' => $filters['category_id'] ?? null,
            'status' => $filters['status'] ?? null,
        ]);
        if (isset($filters['search'])) {
            $search = mb_strtolower(trim($filters['search']));
            $items = array_values(array_filter(
                $items,
                fn (array $item): bool => str_contains(mb_strtolower($item['title']), $search),
            ));
        }
        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);
        $total = count($items);
        $items = array_slice($items, ($page - 1) * $perPage, $perPage);
        $items = array_map(fn (array $item): array => [
            ...$item,
            'starts_at' => $item['starts_at']->toIso8601String(),
            'ends_at' => $item['ends_at']->toIso8601String(),
        ], $items);

        return $this->success($items, 'Upcoming events retrieved', [
            'timezone' => $timezone,
            'start_date' => $start->toDateString(),
            'end_date' => $end->subDay()->toDateString(),
            'pagination' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    public function conflicts(EventQueryRequest $request, string $uuid): JsonResponse
    {
        $user = $this->user($request);
        $event = $this->events->findFor($user, $uuid);
        $timezone = $event->timezone ?? $this->calendar->timezoneFor($user);
        $filters = $request->validated();
        $start = isset($filters['start_date'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['start_date'], $timezone)
            : $event->starts_at->setTimezone($timezone)->startOfDay();
        $end = isset($filters['end_date'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['end_date'], $timezone)->addDay()
            : $start->addDays(31);

        return $this->success(
            $this->events->conflicts($user, $event, $start->utc(), $end->utc()),
            'Event conflicts retrieved',
            ['timezone' => $timezone],
        );
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function pagination($paginator): array
    {
        return [
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    private function success(
        mixed $data,
        string $message,
        array $meta = [],
        int $status = 200,
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
        ], $status);
    }
}
