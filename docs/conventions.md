# 2. Conventions — how to talk to the API

Everything a client needs to call the API correctly and predictably.

## Base URL & versioning

| Environment | Base URL |
|-------------|----------|
| Local | `http://127.0.0.1:8000/api/v1` |
| Production | `https://<your-domain>/api/v1` |

The version prefix `/v1` is part of every path. When we make breaking changes, a
`/v2` will be introduced side-by-side.

## Required headers

| Header | When | Value |
|--------|------|-------|
| `Accept` | **always** | `application/json` |
| `Content-Type` | POST/PATCH with a body | `application/json` |
| `Authorization` | authenticated routes | `Bearer <token>` |

> Always send `Accept: application/json`. Without it, validation failures may
> redirect instead of returning JSON.

## Authentication (Laravel Sanctum, bearer tokens)

1. Call `POST /auth/register` or `POST /auth/login`. Both return a token:

   ```json
   {
     "user": { "id": "…", "name": "…", "email": "…", "role": "donor" },
     "token": "1|AbCdEf…",
     "token_type": "Bearer"
   }
   ```

2. Send that token on subsequent authenticated requests:

   ```
   Authorization: Bearer 1|AbCdEf…
   ```

3. `POST /auth/logout` revokes the **current** token.

**Auth is optional across the API.** Public actions (read Nisab, calculate Zakat,
donate) work with **no** token. Sending a valid token on those routes simply
associates the result with your account (e.g. a calculation shows up in history).

## Response envelopes

### Single resource

Wrapped in a `data` object:

```json
{ "data": { "id": "…", "…": "…" } }
```

### Collections (paginated)

Laravel pagination — `data` plus `links` and `meta`:

```json
{
  "data": [ { "…": "…" }, { "…": "…" } ],
  "links": { "first": "…", "last": "…", "prev": null, "next": "…" },
  "meta": { "current_page": 1, "from": 1, "last_page": 3, "per_page": 20, "to": 20, "total": 47 }
}
```

Request a page with `?page=2`.

### Auth token responses

`register` / `login` return `{ user, token, token_type }` at the top level (not
under `data`) because the token is not a resource.

## Money & numbers

- **Money and gram values are returned as strings** with fixed decimals (e.g.
  `"1250.00"`, `"87.4800"`). This avoids floating-point rounding errors — parse
  them as decimals, not floats, on the client.
- Currency codes are 3-letter uppercase (`GMD`, `USD`). Default is `GMD`.
- IDs are **UUID v7** strings.
- Timestamps are ISO-8601 UTC (e.g. `2026-07-15T00:55:36.000000Z`).

## Errors

All errors are JSON. Shape depends on the type:

### 422 — Validation error (Laravel default)

```json
{
  "message": "The email field is required.",
  "errors": {
    "email": ["The email field is required."],
    "password": ["The password field must be at least 8 characters."]
  }
}
```

### 422 / 409 — Business-rule error (domain exception)

```json
{
  "message": "Zakat cannot be sent to the general fund — only Sadaqah may use general_fund.",
  "error": "InvalidDonationException"
}
```

`409 Conflict` is used when there is no active Nisab for a currency
(`NoActiveNisabException`).

### Other status codes

| Code | Meaning | Body |
|------|---------|------|
| `401` | Not authenticated (missing/invalid token on an auth route) | `{ "message": "Unauthenticated." }` |
| `403` | Authenticated but not allowed (wrong role / not the owner / bad signature) | `{ "message": "…" }` |
| `404` | Resource not found | `{ "message": "…" }` |
| `429` | Rate limit exceeded | `{ "message": "Too Many Attempts." }` |

## Rate limits

Abuse-prone endpoints are throttled (per IP, or per user when authenticated):

| Endpoints | Limit |
|-----------|-------|
| `auth/*` (register, login, forgot/reset password, resend verification) | 10 / minute |
| `zakat/calculate` | 30 / minute |
| `donations/initiate` | 15 / minute |

When throttled you get `429` with a `Retry-After` header.

## CORS

Configured in `config/cors.php` and driven by the `CORS_ALLOWED_ORIGINS` env var
(comma-separated list of origins, no trailing slash). It applies to `api/*`. Set
it to your web/admin/mobile origins in production; `*` is only for local dev.

## Idempotency & concurrency notes

- **Donation completion is idempotent.** Calling `confirm` more than once (e.g. a
  retried webhook) never double-counts a campaign's `raised_amount`.
- **Only one Nisab record per currency can be `active`** — enforced both in the
  service layer and by a PostgreSQL partial unique index.
