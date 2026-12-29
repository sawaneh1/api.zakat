# 11. Collectors & payer confirmation

Organizations employ **collectors** who go out and collect in-kind Zakat. This
covers how org admins manage collectors, the collector's own app surface, and how
a collector proves the payer was present and consented (OTP or signature).

Builds on [collections.md](./collections.md) and [organizations.md](./organizations.md).

---

## Managing collectors (org admin)

A collector is a `User` with `role = collector` and an `organization_id`.

### `POST /org/collectors`  🔑 (org_admin / super_admin)
Register a collector into the organization.
**Body:** `name` (required), `email` or `phone` (at least one), `password` (+
`password_confirmation`). Super admins also pass `organization_id`; org admins
register into their own org. **Response 201** → the collector user.

### `GET /org/collectors`  🔑
List the organization's collectors.

### `GET /org/collectors/{id}`  🔑
A collector with a **performance summary**:

```json
{
  "data": { "id": "…", "name": "Lamin", "role": "collector", "…": "…" },
  "performance": {
    "assigned_total": 12,
    "completed_total": 9,
    "distributed_total": 7,
    "value_collected": "185000.00"
  }
}
```

### `DELETE /org/collectors/{id}`  🔑
**Deactivate** a collector — reverts them to a plain `donor` and detaches them from
the org (revokes collector access). Audited as `collector.deactivated`.

---

## The collector's own app (dedicated surface)

Authenticated collector only.

### `GET /collector/assignments`  🔑
The collections assigned to the signed-in collector (with photos). `?status=`
filter. Each item already carries what the field app needs: the payer
`contact_phone`, the pickup `address` + `latitude`/`longitude` (navigation), the
`goods`, and the current `status`.

### `GET /collector/summary`  🔑
The signed-in collector's own performance figures (same shape as above).

> Working a job (in_progress → collected, adding photos) uses the collection
> endpoints in [collections.md](./collections.md) — a collector may act only on
> collections assigned to them.

---

## Proving the payer confirmed (fraud control)

When the collector takes the goods, they capture the payer's confirmation one of
two ways. Both set `payer_confirmed_at` and record `confirmation_method`.

### OTP (one-time PIN)

1. `POST /org/collections/{id}/request-otp` — issues a 6-digit code to the payer's
   phone. **Outside production the code is returned in the response** for testing;
   in production it is delivered by SMS only.
   ```json
   { "message": "Confirmation code issued to the payer.", "otp": "402913" }
   ```
2. `POST /org/collections/{id}/confirm-otp` `{ "otp": "402913" }` — the collector
   enters the code the payer reads out. Wrong/expired → **422**. Codes expire after
   15 minutes and are stored hashed.

### Signature

`POST /org/collections/{id}/confirm-signature` `{ "signature": "data:image/png;base64,…" }`
— capture the payer's signature (a data URL) or a typed acknowledgement.

Both endpoints require the assigned collector (or an org admin). The earlier
guest self-confirm (`POST /collections/{reference}/confirm`) still works and
records `confirmation_method = reference`.

---

## Notes / roadmap

- **Live location tracking** during an active collection is intentionally left as
  an optional future add-on (privacy + battery considerations); the data model can
  hold it later without disruption.
- SMS delivery for OTP is stubbed (logged/audited) until an SMS provider is wired —
  see [integrations.md](./integrations.md).
