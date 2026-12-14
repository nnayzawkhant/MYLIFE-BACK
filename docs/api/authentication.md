# MY LIFE Authentication API

Base path: `/api/v1/auth`

## Common headers

```http
Accept: application/json
Content-Type: application/json
Authorization: Bearer {token}
```

## POST /api/v1/auth/register

Creates an active user and returns a Sanctum personal access token.

Email or phone is required. Both may be provided.

```json
{
  "name": "Test User",
  "email": "test@example.com",
  "phone": "09123456789",
  "password": "Password123",
  "password_confirmation": "Password123"
}
```

Success: `201`

```json
{
  "success": true,
  "message": "Registration completed",
  "data": {
    "user": {
      "id": "uuid",
      "name": "Test User",
      "email": "test@example.com",
      "phone": "09123456789",
      "status": "active"
    },
    "token": "sanctum-personal-access-token",
    "token_type": "Bearer"
  },
  "meta": []
}
```

## POST /api/v1/auth/login

```json
{
  "login": "test@example.com",
  "password": "Password123"
}
```

The `login` value accepts email or phone. Success: `200`.
Invalid credentials return `422`.

## POST /api/v1/auth/logout

Protected by `auth:sanctum`.

Success: `200`

```json
{
  "success": true,
  "message": "Logged out",
  "data": null,
  "meta": []
}
```

## GET /api/v1/auth/me

Protected by `auth:sanctum`. Returns the authenticated user's public fields.

Success: `200`

```json
{
  "success": true,
  "message": "User retrieved successfully",
  "data": {
    "id": "uuid",
    "name": "Test User",
    "email": "test@example.com",
    "phone": "09123456789",
    "status": "active"
  },
  "meta": []
}
```

Missing or invalid bearer tokens return `401`.

## POST /api/v1/auth/forgot-password

```json
{
  "email": "test@example.com"
}
```

The endpoint returns a generic success response for both existing and missing accounts. Email delivery uses Laravel's configured mail provider. It is limited to five requests per minute.

## POST /api/v1/auth/reset-password

```json
{
  "email": "test@example.com",
  "token": "password-reset-token",
  "password": "NewPassword123",
  "password_confirmation": "NewPassword123"
}
```

Invalid or expired reset tokens return `422`. Successful reset revokes all Sanctum tokens.

## PUT /api/v1/auth/change-password

Compatibility alias for `PUT /api/v1/profile/password`; both use the same password policy and revoke other access tokens while preserving the current token.

Protected by `auth:sanctum`.

```json
{
  "current_password": "Password123",
  "password": "NewPassword123",
  "password_confirmation": "NewPassword123"
}
```

Successful password changes revoke other existing tokens. The current mobile session remains active.

## Validation

Passwords require at least eight characters, an uppercase letter, a lowercase letter, and a number.

## Curl examples

```bash
curl -X POST http://localhost:8000/api/v1/auth/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d "{\"login\":\"test@example.com\",\"password\":\"Password123\"}"
```

```bash
curl http://localhost:8000/api/v1/auth/me \
  -H "Accept: application/json" \
  -H "Authorization: Bearer TOKEN"
```
