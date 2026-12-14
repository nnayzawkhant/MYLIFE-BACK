# Tasks API

All routes use `/api/v1` and require a Sanctum bearer token. Responses use the
standard `{ success, message, data, meta }` envelope. Tasks, categories, and
tags are scoped to the authenticated user; ownership IDs are never accepted
from clients.

Tasks extend the existing Dashboard `tasks` table. The legacy `category` string
and existing records are retained; task categories use the separate
`category_id` reference.

## Routes

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/tasks` | List tasks with filters and pagination |
| GET | `/tasks/summary` | Return task status and due-date counts |
| POST | `/tasks` | Create a top-level task |
| GET | `/tasks/{uuid}` | Retrieve a task with subtasks and relationships |
| PUT | `/tasks/{uuid}` | Update task fields and optionally replace tags |
| DELETE | `/tasks/{uuid}` | Soft-delete a task and its subtasks |
| PATCH | `/tasks/{uuid}/status` | Change task status |
| POST | `/tasks/{uuid}/complete` | Complete a task with optional actual duration |
| POST | `/tasks/{uuid}/reopen` | Reopen a completed task |
| PATCH | `/tasks/{uuid}/pin` | Pin or unpin a task |
| GET | `/tasks/{uuid}/subtasks` | List a task's subtasks |
| POST | `/tasks/{uuid}/subtasks` | Create a one-level subtask |
| PUT | `/tasks/{uuid}/subtasks/{subtaskUuid}` | Update a subtask |
| DELETE | `/tasks/{uuid}/subtasks/{subtaskUuid}` | Soft-delete a subtask |
| POST | `/tasks/reorder` | Set sort order for top-level tasks or subtasks |

## Fields and filtering

Create requires `title` (maximum 180 characters). Optional fields are
`description`, `priority` (`low`, `medium`, `high`, `urgent`), `status`
(`pending`, `in_progress`, `completed`, `cancelled`), `category_id` (an active,
owned `tasks` category UUID), `tag_ids` (up to 50 distinct owned tag UUIDs),
`start_at`, `due_at`, `estimated_minutes`, `is_pinned`, and `sort_order`.
`due_at` cannot precede `start_at`. Updates accept these fields optionally;
when `tag_ids` is provided, it replaces the task's tag assignments.

`GET /tasks` supports `search`, `status`, `priority`, `category_id`, `tag_id`,
`tag_ids`, `date`/`due_date`, `from_date`, `to_date`, `overdue`, `completed`,
`parent_task_id`, `sort_by` (`due_at`, `priority`, `created_at`, `title`,
`sort_order`), `sort_direction`, `per_page` (1-100), and `page`. Top-level
tasks are returned by default. Supplying a `parent_task_id` returns its
subtasks. Date-only filters use the user's configured timezone; stored
timestamps and response timestamps are UTC.

## Status and subtasks

Pending and in-progress tasks may transition between active states, complete,
or cancel. Completed and cancelled tasks can be reopened to pending or
in-progress. Completing a cancelled task is rejected. Reopening clears
completion time and actual duration. Completing a parent does not implicitly
complete its subtasks. Subtasks are limited to one level; deleting a parent
soft-deletes its subtasks and removes their tag assignments.

`GET /tasks/summary` returns `total_tasks`, `pending_tasks`,
`in_progress_tasks`, `completed_tasks`, `cancelled_tasks`, `overdue_tasks`,
`due_today_tasks`, `upcoming_tasks`, the applied `timezone`, and `as_of`.
Summary counts cover top-level tasks. Overdue and due-today counts only include
active tasks; due-today excludes overdue tasks.

## Mobile implementation

The Flutter app includes a paginated, searchable task list; status and advanced
filters; summary counts; task detail, create/edit, status and pin actions;
one-level subtasks; and quick add. Category and tag selectors use the existing
shared widgets. User-visible strings are localized in English and Myanmar.

Task data is currently API-backed and held in memory. Drift persistence and
offline synchronization are not configured for this feature.
