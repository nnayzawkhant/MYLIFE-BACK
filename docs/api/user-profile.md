# MY LIFE User Profile API

All endpoints use `/api/v1` and require `Authorization: Bearer {token}` unless stated otherwise.

Common headers:

```http
Accept: application/json
Content-Type: application/json
```

Responses use `{ "success": true, "message": "...", "data": ..., "meta": [] }`.

## GET /api/v1/profile

Returns the profile of the authenticated user. Creates an empty profile record with default display name/timezone when one does not exist.

## PUT /api/v1/profile

Updates only the authenticated user's profile. Send any subset of these fields:

```json
{
  "first_name": "Test",
  "last_name": "User",
  "display_name": "Test User",
  "date_of_birth": "1998-05-20",
  "gender": "prefer_not_to_say",
  "bio": "My personal profile",
  "address": "Downtown",
  "city": "Yangon",
  "country": "Myanmar",
  "timezone": "Asia/Yangon"
}
```

Names have maximum lengths of 100 characters (display name 150); bio maximum is 2000 characters. Date must be `Y-m-d` and in the past. Gender must be `male`, `female`, `other`, or `prefer_not_to_say`. Timezone must be a recognized timezone.

Email and phone are read-only through this endpoint until a verified contact-change workflow is configured. `user_id`, `status`, and `role` are prohibited.

## GET /api/v1/profile/account

Returns UUID, email, phone, creation date, account status, and email/phone verification booleans. Password hashes and tokens are never returned.

## POST /api/v1/profile/photo

Multipart upload with field `photo`. JPEG, PNG, and WebP files up to 5 MB are accepted. Files are stored on Laravel's private local disk under generated names. Old photos are removed only after the new upload has been stored.

The response contains the relative authenticated photo URL: `/api/v1/profile/photo`.

## GET /api/v1/profile/photo

Returns the authenticated user's private profile photo. The bearer token is required. The endpoint never accepts a user ID.

## DELETE /api/v1/profile/photo

Removes the authenticated user's photo and returns the updated profile.

## PUT /api/v1/profile/password

```json
{
  "current_password": "OldPassword123",
  "password": "NewPassword123",
  "password_confirmation": "NewPassword123"
}
```

The new password must be at least eight characters with upper/lowercase letters and a number, differ from the current password, and match the confirmation. Other active tokens are revoked; the current token remains active.

## GET /api/v1/preferences

Returns per-user settings with defaults: language `my`, theme `light`, currency `MMK`, timezone `Asia/Yangon`, date format `yyyy-MM-dd`, and notifications enabled.

## PUT /api/v1/preferences

Accepts partial updates:

```json
{
  "language": "en",
  "theme": "dark",
  "timezone": "Asia/Yangon",
  "date_format": "dd/MM/yyyy",
  "currency": "MMK",
  "notification_enabled": true
}
```

Allowed languages: `my`, `en`. Themes: `light`, `dark`, `system`. Date formats: `yyyy-MM-dd`, `dd/MM/yyyy`, `MM/dd/yyyy`. Currency must be a three-letter uppercase code. Timezone must be recognized.

## Errors

- `401`: missing or invalid Sanctum token
- `404`: photo not found
- `422`: validation failure

Example:

```bash
curl http://localhost:8000/api/v1/profile \
  -H "Accept: application/json" \
  -H "Authorization: Bearer TOKEN"
```

```bash
curl -X POST http://localhost:8000/api/v1/profile/photo \
  -H "Accept: application/json" \
  -H "Authorization: Bearer TOKEN" \
  -F "photo=@avatar.jpg"
```
