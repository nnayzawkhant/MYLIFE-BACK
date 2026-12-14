# Categories and Tags API

All routes use the `/api/v1` prefix and require a Sanctum bearer token.
Responses use the standard `{ success, message, data, meta }` envelope.
Category and tag records are scoped to the authenticated user; ownership IDs
must not be supplied by clients.

## Categories

Supported `type` values are `general`, `tasks`, `notes`, `income`, `expenses`,
`goals`, `habits`, `documents`, and `contacts`.

Category names are whitespace-normalized and unique per user and type,
case-insensitively. A parent must be an active category owned by the same user
and have the same type. Cycles are rejected. Deleting a category with children,
or deactivating one with active children, is rejected.
System categories, if present, cannot be modified or deleted.

### Routes

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/categories` | List and filter categories |
| POST | `/categories` | Create a category |
| GET | `/categories/{uuid}` | Retrieve a category with parent and children |
| PUT | `/categories/{uuid}` | Update mutable fields |
| PATCH | `/categories/{uuid}/status` | Change active state |
| DELETE | `/categories/{uuid}` | Delete a category without children |
| POST | `/categories/reorder` | Set sort order for listed categories |

`GET /categories` accepts optional `type`, `search`, `status` (`active` or
`inactive`), `parent_id`, `include_children`, `sort_by`, `sort_direction`,
`per_page` (1-100), and `page`. The response `meta.pagination` describes the
filtered page; `meta.summary` contains user-wide `total` and `active` counts.

Create example:

```json
{
  "name": "Weekly planning",
  "type": "tasks",
  "description": "Tasks for weekly planning",
  "icon": "calendar",
  "color": "#167D55",
  "parent_id": null
}
```

`type` is immutable after creation. `name` is required on create and optional
on update (maximum 100 characters); `description` is nullable (maximum 1000),
`icon` is nullable and must be one of the supported icon keys, `color` is
nullable `#RRGGBB`, `parent_id` is a nullable category UUID, and `is_active`
is boolean. Create also accepts `sort_order`.

`PATCH /categories/{uuid}/status` body:

```json
{ "is_active": false }
```

`POST /categories/reorder` body (up to 100 distinct entries):

```json
{
  "type": "tasks",
  "items": [
    { "uuid": "category-uuid-1", "sort_order": 0 },
    { "uuid": "category-uuid-2", "sort_order": 1 }
  ]
}
```

The category resource includes `uuid`, `name`, `description`, `type`, `icon`,
`color`, `parent_id`, `parent`, `children`, `is_system`, `is_active`,
`sort_order`, `created_at`, and `updated_at`. Category usage counts are not
provided because the other modules do not yet persist category assignments.

## Tags

Tags are user-scoped and names are whitespace-normalized and unique per user,
case-insensitively. Tag color is nullable `#RRGGBB`.

### Routes

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/tags` | List tags with usage counts |
| POST | `/tags` | Create a tag |
| GET | `/tags/{uuid}` | Retrieve one tag |
| PUT | `/tags/{uuid}` | Update a tag |
| DELETE | `/tags/{uuid}` | Delete a tag and its assignments |
| GET | `/tag-assignments/{recordType}/{recordUuid}` | List assigned tags |
| PUT | `/tag-assignments/{recordType}/{recordUuid}` | Replace assigned tags |
| DELETE | `/tag-assignments/{recordType}/{recordUuid}/{tagUuid}` | Remove one assignment |

`GET /tags` accepts `search`, `sort_by`, `sort_direction`, `per_page` (1-100),
and `page`. Tag create requires a name (maximum 60 characters); update accepts
the same fields optionally.

Tag assignment currently supports **tasks and events**. The API verifies that the
task and every selected tag belong to the authenticated user. `PUT` uses
replace semantics; send an empty `tag_uuids` array to clear all assignments.
At most 50 distinct tag UUIDs may be assigned at once.

```json
{
  "tag_uuids": ["tag-uuid-1", "tag-uuid-2"]
}
```

Assignment endpoints return the assigned tag resources in `data`. Tag list
resources include `usage_count`, calculated from the user's assignments.
Notes and other polymorphic record types are not supported until their backend
tables and ownership checks exist.

## Mobile implementation notes

The Flutter feature calls these authenticated APIs and resets in-memory
category/tag state when the user logs out. It does not claim offline persistence
or synchronization: the project has no configured Drift database or sync
pipeline for these records.
