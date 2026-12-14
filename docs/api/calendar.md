# Calendar API

All routes use `/api/v1` and require a Sanctum bearer token. Responses use the
standard `{ success, message, data, meta }` envelope. Events, tasks, categories,
and tags are scoped to the authenticated user. Calendar task items are derived
from existing Tasks; the API does not duplicate Tasks as Events.

## Routes

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/calendar` | Overview for a date with day items and week/month day counts |
| GET | `/calendar/day` | Events and dated tasks for a local date |
| GET | `/calendar/week` | Events and dated tasks for a Monday-based week |
| GET | `/calendar/month` | Events, tasks, and counts for a month |
| GET | `/calendar/agenda` | Date-range agenda with pagination |
| GET | `/calendar/summary` | Event/task counts for the selected month |
| GET | `/events` | Search and paginate event series |
| GET | `/events/search` | Search event series (same filters as `/events`) |
| GET | `/events/upcoming` | Expand events into occurrences in a date range |
| POST | `/events` | Create an event |
| GET | `/events/{uuid}` | Retrieve an event series |
| PUT | `/events/{uuid}` | Update an event series |
| DELETE | `/events/{uuid}` | Soft-delete an event series |
| GET | `/events/{uuid}/conflicts` | Find overlapping event occurrences |

Calendar routes accept `date` (`YYYY-MM-DD`), `start_date`, `end_date`,
`timezone`, `include_events`, `include_tasks`, `status`, `priority`,
`category_id`, and `search` where relevant. `/calendar/month` also accepts
`year` and `month`. `/calendar/agenda` and event lists accept `page` and
`per_page` (1-100); upcoming occurrences are also paginated. The week begins
on Monday. Date boundaries are interpreted in the supplied timezone, then the
API converts them to UTC. The timezone defaults to user preferences, then
profile, then `Asia/Yangon`.

## Event fields and relationships

Create requires `title` (maximum 180 characters), `start_at`, and `end_at`.
Optional fields are `description`, `location`, `category_id`, `tag_ids`,
`is_all_day`, `timezone`, `color`, `status` (`scheduled` or `cancelled`), and
`recurrence`. Categories must be active, owned `general` categories. Tags must
belong to the authenticated user. Supplying `tag_ids` on update replaces the
event's assignments. Legacy `events.category`, `starts_at`, and `ends_at`
columns remain for Dashboard compatibility; category relations use
`category_id`.

Timestamps are stored and returned in UTC. For all-day events, `start_at` and
`end_at` are local date strings and the end date is exclusive. For example, an
all-day event covering December 14 and 15 uses `start_at: "2026-12-14"` and
`end_at: "2026-12-16"`.

Recurrence accepts this bounded rule shape:

```json
{
  "frequency": "weekly",
  "interval": 1,
  "weekdays": [1, 3],
  "end_date": "2027-01-31"
}
```

`frequency` is `daily`, `weekly`, `monthly`, or `yearly`; `interval` is 1-365;
`end_date` is required and inclusive. Weekly `weekdays` use ISO values 1
(Monday) through 7 (Sunday). Monthly/yearly `month_day` is 1-31 and is clamped
to the final day for shorter months (for example, day 31 recurs on February
28/29). This is a bounded recurrence implementation, not full RFC 5545.
Occurrences are expanded when queried and are not materialized. An update or
delete applies to the whole series; occurrence-specific edits and exclusions
are not supported.

## Calendar item shape

Calendar items have `uuid`, `source_uuid`, `type` (`event` or `task`), `title`,
`description`, `starts_at`, `ends_at`, `is_all_day`, `timezone`, `status`,
`priority`, `color`, `category`, `category_name`, and `tags`. Recurring event
occurrence UUIDs append the local occurrence date; `source_uuid` remains the
event series UUID. Task items use their existing `start_at`/`due_at`, status,
priority, category, and tags. Cancelled tasks are omitted by default; completed
tasks remain visible.

Conflict checks compare overlapping event occurrences, including recurring
series. They report conflicts but do not prevent saving. The response includes
the other event's series UUID, title, UTC start/end, and timezone.

The existing Dashboard endpoints use the same event service for active
non-deleted events and recurring occurrences. The existing demo event seeder
continues to work against the extended events table.

## Mobile behavior

Flutter provides month, week, day, and agenda views, navigation by period,
event create/edit/delete, recurrence controls, task-to-detail navigation,
event/task filters, and overlap warnings. Calendar and Event data is
API-backed and held in memory; offline persistence/synchronization is not
configured.
