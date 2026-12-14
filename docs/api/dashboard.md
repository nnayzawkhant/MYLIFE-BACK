# Dashboard API

All endpoints are under `/api/v1`, require a Sanctum bearer token, and return the standard envelope:

```json
{
  "success": true,
  "message": "Dashboard summary retrieved",
  "data": {},
  "meta": {}
}
```

Send `Accept: application/json` and `Authorization: Bearer <token>`.

## Data availability

The backend now includes owner-scoped tables for tasks, events, reminders, wallets, transactions, goals, habits/logs, and activities. Dashboard endpoints aggregate these records for the authenticated account only. Empty feature tables return `available: true`, actual zero counts/totals, and empty lists. Monetary values are stored as decimals and totals are aggregated by currency.

The schema is a read foundation for the Dashboard, not full CRUD implementations for the upcoming feature modules. `DashboardDemoSeeder` creates a local demo account and exactly 100 sample records across those tables. It is included in `php artisan db:seed` only for `local` and `testing` environments; it throws in other environments. Demo login: `demo@example.com` / `password`. Change the password before using the demo account beyond local development.

Run `php artisan migrate --seed` in a local environment, then sign in through the app or API with the demo account to see populated Dashboard sections. Seeding again updates the demo records instead of duplicating them.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/dashboard` | Combined dashboard response; used by the app |
| GET | `/dashboard/summary` | User greeting, local date, and per-source summary |
| GET | `/dashboard/today` | Date-scoped tasks, events, and reminders |
| GET | `/dashboard/upcoming` | Date/type/limit-filtered upcoming items |
| GET | `/dashboard/finance` | Currency-aware finance totals and wallets |
| GET | `/dashboard/goals` | Goal progress summary and items |
| GET | `/dashboard/habits` | Habit completion summary and items |
| GET | `/dashboard/activities` | Paginated recent activity |
| GET | `/dashboard/analytics` | Aggregated chart data with period filters |

`/dashboard` reads the current user's profile and preferences through eager-loaded relationships. It does not accept a user ID, query another user's data, or cache private data.

## Date and timezone parameters

- The timezone defaults to the current user's saved preference, then profile timezone, then `Asia/Yangon`.
- `summary` and `today` accept an optional valid IANA `timezone`.
- `today` accepts `date=YYYY-MM-DD`; if omitted it uses the current date in the selected timezone.
- `upcoming` accepts optional paired `start_date` and `end_date`, `limit` (1–100), `type` (`tasks`, `events`, or `reminders`), and `timezone`. With no dates, it covers today through the next six days. Date ranges may not exceed 366 inclusive days.
- `activities` accepts `page` (default 1) and `per_page` (default 15, maximum 100).
- `analytics` accepts `period=week|month|year|custom`, `timezone`, and a three-letter `currency`. `custom` requires `start_date` and `end_date` in `YYYY-MM-DD` form; the range may not exceed 366 inclusive days.
- Date-only values are interpreted in the selected timezone. Analytics boundaries are calculated in that timezone and returned as ISO dates.

Example:

```http
GET /api/v1/dashboard/analytics?period=custom&start_date=2026-12-01&end_date=2026-12-12&timezone=Asia%2FYangon&currency=MMK
Authorization: Bearer <token>
Accept: application/json
```

## Response shapes

The combined dashboard contains `summary`, `today`, `upcoming`, `finance`, `goals`, `habits`, `activities`, `analytics`, and an `availability` map. An empty task source is represented with real zero counts:

```json
{
  "available": true,
  "total": 0,
  "completed": 0,
  "pending": 0,
  "overdue": 0,
  "completion_rate": 0
}
```

Today's and upcoming lists are empty when there are no matching records. Finance returns the saved preference currency, zero totals, and an empty `wallets` list when no wallet/transaction records exist. Analytics returns date labels and zero-valued series for an empty range; populated ranges contain database aggregates:

```json
{
  "period": "week",
  "start_date": "2026-12-07",
  "end_date": "2026-12-13",
  "currency": "MMK",
  "income_expense": {
    "available": true,
    "labels": ["12/07", "12/08", "12/09", "12/10", "12/11", "12/12", "12/13"],
    "datasets": [
      {"name": "Income", "data": [0, 0, 0, 0, 0, 0, 0]},
      {"name": "Expense", "data": [0, 0, 0, 0, 0, 0, 0]}
    ],
    "total_income": 0,
    "total_expenses": 0,
    "net_amount": 0
  },
  "expense_by_category": {"available": true, "items": []},
  "task_completion": {
    "available": true,
    "total": 0,
    "completed": 0,
    "pending": 0,
    "overdue": 0,
    "trend": [
      {"date": "2026-12-07", "completed": 0, "total": 0},
      {"date": "2026-12-08", "completed": 0, "total": 0},
      {"date": "2026-12-09", "completed": 0, "total": 0},
      {"date": "2026-12-10", "completed": 0, "total": 0},
      {"date": "2026-12-11", "completed": 0, "total": 0},
      {"date": "2026-12-12", "completed": 0, "total": 0},
      {"date": "2026-12-13", "completed": 0, "total": 0}
    ]
  },
  "goal_progress": {"available": true, "items": []},
  "habit_completion": {"available": true, "items": []}
}
```

The current dashboard data layer supports ordinary income and expense entries and keeps currency totals separated. It does not model transfers, refunds, or debt payments; those business rules must be added by the Finance module before such records are included in totals.

## Errors

- `401 Unauthorized`: missing or invalid Sanctum token.
- `422 Unprocessable Content`: invalid date, timezone, period, currency, limit, or date range. Laravel returns the standard `message` and `errors` validation fields.
- `500 Internal Server Error`: unexpected server failure; production error details are not part of this contract.
