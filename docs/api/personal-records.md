# Personal Memories and Finance API

These endpoints require the existing Sanctum bearer token. Responses use the
standard `{ "success": true, "data": ... }` envelope and all records are scoped
to the authenticated user.

## Memories

| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/api/v1/memories` | List/search memories; supports pagination and filters |
| `POST` | `/api/v1/memories` | Create a memory |
| `GET` | `/api/v1/memories/{uuid}` | Read a memory |
| `PUT` | `/api/v1/memories/{uuid}` | Update a memory |
| `DELETE` | `/api/v1/memories/{uuid}` | Soft-delete a memory |
| `POST` | `/api/v1/memories/{uuid}/attachments` | Upload a private attachment |
| `GET` | `/api/v1/memory-attachments/{uuid}/download` | Download an owned attachment |
| `DELETE` | `/api/v1/memories/{uuid}/attachments/{attachmentUuid}` | Delete an attachment |

Memory creation accepts `client_uuid`, `title`, `memory_type`, and optional
`description`, `category_uuid`, `tag_uuids`, `memory_date`, `is_favorite`, and
`is_archived`. `client_uuid` makes retried creates idempotent. Updates may
include `expected_updated_at`; a stale value returns HTTP 409 instead of
overwriting newer data.

Attachment upload is `multipart/form-data` with a `client_uuid`, `file`, and
optional `duration_seconds`. Files are stored on Laravel's private local disk;
downloads require authentication and ownership.

## Wallets and transactions

| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/api/v1/wallets` | List owned wallets and calculated balances |
| `POST` | `/api/v1/wallets` | Create a wallet |
| `PUT` | `/api/v1/wallets/{uuid}` | Update a wallet |
| `DELETE` | `/api/v1/wallets/{uuid}` | Delete a wallet with no transaction history |
| `GET` | `/api/v1/transactions` | List/filter transactions |
| `POST` | `/api/v1/transactions` | Create an income or expense |
| `GET` | `/api/v1/transactions/summary` | Get timezone-aware income, expense, balance, and wallet totals |
| `GET` | `/api/v1/transactions/{uuid}` | Read a transaction |
| `PUT` | `/api/v1/transactions/{uuid}` | Update a transaction |
| `DELETE` | `/api/v1/transactions/{uuid}` | Soft-delete a transaction |
| `POST` | `/api/v1/transactions/{uuid}/attachments` | Upload a private receipt |

Wallet creation accepts `client_uuid`, `name`, `currency`, and optional
`opening_balance`. Transaction creation accepts `client_uuid`, `type` (`income`
or `expense`), positive decimal `amount`, `category`, `wallet_uuid`,
`occurred_at`, and optional `currency`, `category_uuid`, and `description`.
Transaction updates may include `expected_updated_at` for optimistic conflict
detection. A wallet with transaction history cannot be deleted.

## Change feed and mobile status

`GET /api/v1/sync/changes?since={ISO-8601 timestamp}` returns owner-scoped
memories, attachments, wallets, and transactions updated since the cursor,
including soft-deleted records needed as tombstones.

The current Flutter app writes memories, media metadata, wallets, and
transactions to account-specific Drift databases on Android/iOS. It does **not**
yet push or pull this change feed, upload local attachments, or resolve sync
conflicts. Web currently reports that offline persistence is mobile-only.
