<?php

namespace App\Services\Calendar;

use App\Models\Category;
use App\Models\Event;
use App\Models\Tag;
use App\Models\User;
use App\Services\Tags\TagService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventService
{
    public function create(User $user, array $attributes): Event
    {
        return DB::transaction(function () use ($user, $attributes): Event {
            $timezone = $attributes['timezone'] ?? $this->timezone($user);
            $category = $this->resolveCategory($user, $attributes['category_id'] ?? null);
            [$startsAt, $endsAt] = $this->schedule(
                $attributes['start_at'],
                $attributes['end_at'],
                (bool) ($attributes['is_all_day'] ?? false),
                $timezone,
            );
            [$recurrenceRule, $recurrenceEndAt] = $this->recurrence(
                $attributes['recurrence'] ?? null,
                $startsAt,
                $timezone,
            );

            $event = $user->events()->create([
                'title' => trim($attributes['title']),
                'description' => $this->nullableTrim($attributes['description'] ?? null),
                'location' => $this->nullableTrim($attributes['location'] ?? null),
                'category_id' => $category?->id,
                'category' => $category?->name,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'is_all_day' => $attributes['is_all_day'] ?? false,
                'timezone' => $timezone,
                'recurrence_rule' => $recurrenceRule,
                'recurrence_end_at' => $recurrenceEndAt,
                'color' => $attributes['color'] ?? null,
                'status' => $attributes['status'] ?? 'scheduled',
            ]);

            if (array_key_exists('tag_ids', $attributes)) {
                app(TagService::class)->assignTo(
                    $user,
                    'event',
                    $event->uuid,
                    $attributes['tag_ids'],
                );
            }

            return $this->findFor($user, $event->uuid);
        });
    }

    public function update(User $user, string $uuid, array $attributes): Event
    {
        return DB::transaction(function () use ($user, $uuid, $attributes): Event {
            $event = $this->findFor($user, $uuid);
            $recurrenceWasProvided = array_key_exists('recurrence', $attributes);
            $recurrence = $attributes['recurrence'] ?? null;
            $tagsWereProvided = array_key_exists('tag_ids', $attributes);
            $tagIds = $attributes['tag_ids'] ?? [];
            $timezone = $attributes['timezone'] ?? $event->timezone ?? $this->timezone($user);
            $isAllDay = (bool) ($attributes['is_all_day'] ?? $event->is_all_day);
            $startValue = array_key_exists('start_at', $attributes)
                ? $attributes['start_at']
                : $event->starts_at->utc()->toIso8601String();
            $endValue = array_key_exists('end_at', $attributes)
                ? $attributes['end_at']
                : ($event->ends_at?->utc()->toIso8601String()
                    ?? $event->starts_at->addHour()->utc()->toIso8601String());
            [$startsAt, $endsAt] = $this->schedule($startValue, $endValue, $isAllDay, $timezone);
            $category = array_key_exists('category_id', $attributes)
                ? $this->resolveCategory($user, $attributes['category_id'])
                : $event->eventCategory;
            $attributes = array_diff_key(
                $attributes,
                array_flip(['tag_ids', 'recurrence', 'category_id', 'start_at', 'end_at']),
            );
            $event->fill([
                ...$attributes,
                'title' => array_key_exists('title', $attributes)
                    ? trim($attributes['title'])
                    : $event->title,
                'description' => array_key_exists('description', $attributes)
                    ? $this->nullableTrim($attributes['description'])
                    : $event->description,
                'location' => array_key_exists('location', $attributes)
                    ? $this->nullableTrim($attributes['location'])
                    : $event->location,
                'category_id' => $category?->id,
                'category' => $category?->name,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'is_all_day' => $isAllDay,
                'timezone' => $timezone,
            ]);

            if ($recurrenceWasProvided) {
                [$rule, $endAt] = $this->recurrence($recurrence, $startsAt, $timezone);
                $event->recurrence_rule = $rule;
                $event->recurrence_end_at = $endAt;
            } elseif ($event->recurrence_end_at !== null && $event->timezone !== $timezone) {
                $recurrenceEndDate = $event->recurrence_end_at
                    ->setTimezone($event->timezone ?? 'Asia/Yangon')
                    ->toDateString();
                $event->recurrence_end_at = CarbonImmutable::createFromFormat(
                    '!Y-m-d',
                    $recurrenceEndDate,
                    $timezone,
                )->endOfDay()->utc();
            }
            $event->save();

            if ($tagsWereProvided) {
                app(TagService::class)->assignTo(
                    $user,
                    'event',
                    $event->uuid,
                    $tagIds,
                );
            }

            return $this->findFor($user, $uuid);
        });
    }

    public function delete(User $user, string $uuid): void
    {
        DB::transaction(function () use ($user, $uuid): void {
            $event = $this->findFor($user, $uuid);
            DB::table('taggables')
                ->where('user_id', $user->id)
                ->where('taggable_type', 'event')
                ->where('taggable_id', $event->id)
                ->delete();
            $event->delete();
        });
    }

    public function findFor(User $user, string $uuid): Event
    {
        return Event::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->with([
                'eventCategory',
                'tags' => fn (MorphToMany $tags): MorphToMany => $tags->wherePivot('user_id', $user->id),
            ])
            ->firstOrFail();
    }

    public function search(User $user, array $filters): LengthAwarePaginator
    {
        $query = $this->baseQuery($user, $filters);
        $timezone = $filters['timezone'] ?? $this->timezone($user);
        if (isset($filters['start_date'])) {
            $query->where('starts_at', '>=', CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $filters['start_date'],
                $timezone,
            )->utc());
        }
        if (isset($filters['end_date'])) {
            $query->where('starts_at', '<', CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $filters['end_date'],
                $timezone,
            )->addDay()->utc());
        }
        if (isset($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(fn (Builder $events): Builder => $events
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%')
                ->orWhere('location', 'like', '%'.$search.'%'));
        }

        return $query->orderBy('starts_at')->paginate($filters['per_page'] ?? 20);
    }

    public function occurrencesBetween(
        User $user,
        CarbonImmutable $rangeStartUtc,
        CarbonImmutable $rangeEndUtc,
        array $filters = [],
    ): array {
        $events = $this->baseQuery($user, $filters)
            ->where('starts_at', '<', $rangeEndUtc->utc())
            ->where(function (Builder $query) use ($rangeStartUtc, $rangeEndUtc): void {
                $query->where(function (Builder $oneOff) use ($rangeStartUtc): void {
                    $oneOff->whereNull('recurrence_rule')
                        ->where(fn (Builder $duration): Builder => $duration
                            ->whereNull('ends_at')
                            ->orWhere('ends_at', '>', $rangeStartUtc->utc()));
                })->orWhere(function (Builder $recurring) use ($rangeStartUtc, $rangeEndUtc): void {
                    $recurring->whereNotNull('recurrence_rule')
                        ->where('recurrence_end_at', '>=', $rangeStartUtc->utc())
                        ->where('starts_at', '<', $rangeEndUtc->utc());
                });
            })
            ->get();

        $occurrences = [];
        foreach ($events as $event) {
            array_push(
                $occurrences,
                ...$this->expand($event, $rangeStartUtc, $rangeEndUtc),
            );
        }

        usort(
            $occurrences,
            fn (array $first, array $second): int => $first['starts_at']->getTimestamp()
                <=> $second['starts_at']->getTimestamp(),
        );

        return $occurrences;
    }

    public function conflicts(
        User $user,
        Event $event,
        CarbonImmutable $rangeStartUtc,
        CarbonImmutable $rangeEndUtc,
    ): array {
        if ($event->status !== 'scheduled') {
            return [];
        }

        $targetOccurrences = $this->expand($event, $rangeStartUtc, $rangeEndUtc);
        $others = $this->occurrencesBetween(
            $user,
            $rangeStartUtc,
            $rangeEndUtc,
            ['exclude_uuid' => $event->uuid],
        );
        $conflicts = [];
        foreach ($targetOccurrences as $target) {
            foreach ($others as $other) {
                if ($target['starts_at'] < $other['ends_at'] &&
                    $target['ends_at'] > $other['starts_at']) {
                    $key = $other['source_uuid'].'|'.$other['starts_at']->toIso8601String();
                    $conflicts[$key] = [
                        'uuid' => $other['source_uuid'],
                        'title' => $other['title'],
                        'starts_at' => $other['starts_at']->utc()->toIso8601String(),
                        'ends_at' => $other['ends_at']->utc()->toIso8601String(),
                        'timezone' => $other['timezone'],
                    ];
                }
            }
        }

        return array_values($conflicts);
    }

    private function baseQuery(User $user, array $filters): Builder
    {
        $query = Event::query()
            ->where('user_id', $user->id)
            ->with([
                'eventCategory',
                'tags' => fn (MorphToMany $tags): MorphToMany => $tags->wherePivot('user_id', $user->id),
            ]);

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        } else {
            $query->where('status', 'scheduled');
        }
        if (! empty($filters['exclude_uuid'])) {
            $query->where('uuid', '!=', $filters['exclude_uuid']);
        }
        if (isset($filters['category_id'])) {
            $query->whereHas('eventCategory', fn (Builder $category): Builder => $category
                ->where('uuid', $filters['category_id'])
                ->where('user_id', $user->id));
        }

        return $query;
    }

    private function expand(
        Event $event,
        CarbonImmutable $rangeStartUtc,
        CarbonImmutable $rangeEndUtc,
    ): array {
        $timezone = $event->timezone ?? 'Asia/Yangon';
        $baseStart = CarbonImmutable::parse($event->starts_at, 'UTC')->setTimezone($timezone);
        $baseEnd = $event->ends_at === null
            ? $baseStart->addHour()
            : CarbonImmutable::parse($event->ends_at, 'UTC')->setTimezone($timezone);
        $rangeStart = $rangeStartUtc->utc()->setTimezone($timezone)->startOfDay();
        $rangeEnd = $rangeEndUtc->utc()->setTimezone($timezone);
        $rule = $event->recurrence_rule;
        if ($rule === null) {
            return $this->occurrenceIfInRange($event, $baseStart, $baseEnd, $rangeStartUtc, $rangeEndUtc);
        }

        $recurrenceEnd = $event->recurrence_end_at === null
            ? null
            : CarbonImmutable::parse($event->recurrence_end_at, 'UTC')->setTimezone($timezone);
        $dates = $this->recurrenceDates($baseStart, $rangeStart, $rangeEnd, $rule);
        $occurrences = [];
        foreach ($dates as $date) {
            if ($recurrenceEnd !== null && $date->gt($recurrenceEnd)) {
                continue;
            }
            $start = $date;
            $end = $event->is_all_day
                ? $start->addDays(max(1, $baseStart->startOfDay()->diffInDays($baseEnd->startOfDay())))
                : $start->addSeconds($baseStart->diffInSeconds($baseEnd));
            array_push(
                $occurrences,
                ...$this->occurrenceIfInRange($event, $start, $end, $rangeStartUtc, $rangeEndUtc),
            );
        }

        return $occurrences;
    }

    private function occurrenceIfInRange(
        Event $event,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        CarbonImmutable $rangeStartUtc,
        CarbonImmutable $rangeEndUtc,
    ): array {
        if ($startsAt->utc()->gte($rangeEndUtc->utc()) ||
            $endsAt->utc()->lte($rangeStartUtc->utc())) {
            return [];
        }

        $category = $event->eventCategory;

        return [[
            'uuid' => $event->recurrence_rule === null
                ? $event->uuid
                : $event->uuid.':'.$startsAt->toDateString(),
            'source_uuid' => $event->uuid,
            'type' => 'event',
            'title' => $event->title,
            'description' => $event->description,
            'location' => $event->location,
            'starts_at' => $startsAt->utc(),
            'ends_at' => $endsAt->utc(),
            'is_all_day' => $event->is_all_day,
            'timezone' => $event->timezone ?? 'Asia/Yangon',
            'status' => $event->status,
            'priority' => null,
            'color' => $event->color ?? $category?->color,
            'category' => $category === null ? null : [
                'uuid' => $category->uuid,
                'name' => $category->name,
                'color' => $category->color,
            ],
            'category_name' => $category?->name ?? $event->category,
            'tags' => $event->tags->map(fn (Tag $tag): array => [
                'uuid' => $tag->uuid,
                'name' => $tag->name,
                'color' => $tag->color,
            ])->values()->all(),
        ]];
    }

    private function recurrenceDates(
        CarbonImmutable $base,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        array $rule,
    ): array {
        $frequency = $rule['frequency'];
        $interval = max(1, (int) $rule['interval']);
        $dates = [];
        if ($frequency === 'daily') {
            $distance = max(0, $base->startOfDay()->diffInDays($rangeStart->startOfDay()));
            $index = max(0, intdiv($distance, $interval) - 1);
            for (; count($dates) < 1000; $index++) {
                $date = $base->startOfDay()->addDays($index * $interval)->setTime(
                    $base->hour,
                    $base->minute,
                    $base->second,
                );
                if ($date->gte($rangeEnd)) {
                    break;
                }
                if ($date->gte($base) && $date->gte($rangeStart)) {
                    $dates[] = $date;
                }
            }

            return $dates;
        }

        if ($frequency === 'weekly') {
            $weekdays = $rule['weekdays'] ?? [$base->dayOfWeekIso];
            sort($weekdays);
            $baseWeek = $base->startOfWeek();
            $weekDistance = max(0, intdiv($baseWeek->diffInDays($rangeStart->startOfWeek()), 7));
            $index = max(0, intdiv($weekDistance, $interval) - 1);
            for (; count($dates) < 1000; $index++) {
                $week = $baseWeek->addWeeks($index * $interval);
                if ($week->gte($rangeEnd)) {
                    break;
                }
                foreach ($weekdays as $weekday) {
                    $date = $week->addDays(((int) $weekday) - 1)->setTime(
                        $base->hour,
                        $base->minute,
                        $base->second,
                    );
                    if ($date->gte($base) && $date->gte($rangeStart) && $date->lt($rangeEnd)) {
                        $dates[] = $date;
                    }
                }
            }

            return $dates;
        }

        if ($frequency === 'monthly') {
            $monthDistance = max(
                0,
                (($rangeStart->year - $base->year) * 12) + $rangeStart->month - $base->month,
            );
            $index = max(0, intdiv($monthDistance, $interval) - 1);
            for (; count($dates) < 1000; $index++) {
                $month = $base->startOfMonth()->addMonths($index * $interval);
                if ($month->gte($rangeEnd)) {
                    break;
                }
                $day = min((int) ($rule['month_day'] ?? $base->day), $month->daysInMonth);
                $date = $month->setDay($day)->setTime($base->hour, $base->minute, $base->second);
                if ($date->gte($base) && $date->gte($rangeStart) && $date->lt($rangeEnd)) {
                    $dates[] = $date;
                }
            }

            return $dates;
        }

        $yearDistance = max(0, $rangeStart->year - $base->year);
        $index = max(0, intdiv($yearDistance, $interval) - 1);
        for (; count($dates) < 1000; $index++) {
            $year = $base->year + ($index * $interval);
            $month = CarbonImmutable::create($year, $base->month, 1, 0, 0, 0, $base->timezone);
            if ($month->gte($rangeEnd)) {
                break;
            }
            $day = min((int) ($rule['month_day'] ?? $base->day), $month->daysInMonth);
            $date = $month->setDay($day)->setTime($base->hour, $base->minute, $base->second);
            if ($date->gte($base) && $date->gte($rangeStart) && $date->lt($rangeEnd)) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    private function schedule(
        string $start,
        string $end,
        bool $allDay,
        string $timezone,
    ): array {
        $startsAt = $allDay
            ? CarbonImmutable::createFromFormat('!Y-m-d', substr($start, 0, 10), $timezone)
            : CarbonImmutable::parse($start, $timezone);
        $endsAt = $allDay
            ? CarbonImmutable::createFromFormat('!Y-m-d', substr($end, 0, 10), $timezone)
            : CarbonImmutable::parse($end, $timezone);
        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'end_at' => ['The end date must be after the start date. All-day end dates are exclusive.'],
            ]);
        }

        return [$startsAt->utc(), $endsAt->utc()];
    }

    private function recurrence(?array $recurrence, CarbonImmutable $startsAt, string $timezone): array
    {
        if ($recurrence === null) {
            return [null, null];
        }

        $localStart = $startsAt->setTimezone($timezone);
        $endDate = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $recurrence['end_date'],
            $timezone,
        )->endOfDay();
        if ($endDate->lt($localStart)) {
            throw ValidationException::withMessages([
                'recurrence.end_date' => ['The recurrence end date must be on or after the event start date.'],
            ]);
        }

        $rule = [
            'frequency' => $recurrence['frequency'],
            'interval' => $recurrence['interval'] ?? 1,
        ];
        if ($recurrence['frequency'] === 'weekly') {
            $rule['weekdays'] = $recurrence['weekdays'] ?? [$localStart->dayOfWeekIso];
        }
        if (in_array($recurrence['frequency'], ['monthly', 'yearly'], true)) {
            $rule['month_day'] = $recurrence['month_day'] ?? $localStart->day;
        }

        return [$rule, $endDate->utc()];
    }

    private function resolveCategory(User $user, ?string $uuid): ?Category
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }
        $category = $user->categories()
            ->where('uuid', $uuid)
            ->where('type', 'general')
            ->where('is_active', true)
            ->first();
        if ($category === null) {
            throw ValidationException::withMessages([
                'category_id' => ['Select an active general category available to this account.'],
            ]);
        }

        return $category;
    }

    private function timezone(User $user): string
    {
        $user->loadMissing(['preferences', 'profile']);

        return $user->preferences?->timezone
            ?? $user->profile?->timezone
            ?? 'Asia/Yangon';
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
