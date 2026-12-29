# 8. Organizations, multi-tenancy & audit trail

MyZakat supports **multiple registered Zakat organizations** (tenants). Each has
its own scoped admin portal, staff, collection centers, and — in later phases —
collections and distributions. The **Super Admin** (platform owner) sees and
controls everything across all organizations.

This document covers the Phase 1 foundation: organizations, the public directory,
collection centers, the new roles, and the audit trail. In-kind collection
requests, cash payments, and collectors build on top of this (see the roadmap at
the end).

---

## Roles & tenancy

The user `role` set has grown (roles are now free strings, validated in the app):

| Role | Scope | Can do |
|------|-------|--------|
| `donor` | — | Give, view own history |
| `individual_seeker` | — | Run individual campaigns |
| `mosque_admin` | a mosque | Manage a mosque's campaigns |
| `org_admin` | **one organization** | Manage their org profile, centers, staff, collections |
| `collector` | **one organization** | (Phase 4) Field collection of in-kind Zakat |
| `super_admin` | **platform** | Everything, across all organizations |

`org_admin` and `collector` users carry an `organization_id`. A user may only act
on the organization they belong to; the Super Admin is unrestricted.

**How someone becomes an org_admin:** when a user registers an organization
(`POST /organizations`), they are promoted to `org_admin` and linked to that new
organization (unless they are already staff elsewhere or a super admin).

---

## Organization lifecycle

```
pending ──approve──▶ active ──suspend──▶ suspended
   └────reject────▶ rejected
```

- New organizations start **`pending`** and are invisible to the public.
- The Super Admin **approves** (→ `active`, appears in the directory), **rejects**,
  or **suspends** them.
- Every transition is written to the **audit log**.

---

## Public directory (web & mobile)

### `GET /organizations`

Active organizations for a directory / map screen. Filter with `?service=` or
`?area=`. Summary shape (no full profile). Default recipient (the Council) sorts
first.

### `GET /organizations/{slug}`

Full organization profile **plus its active collection centers**. `404` if the
organization is not active.

```json
{
  "data": {
    "id": "019f63…",
    "name": "Supreme Islamic Council of The Gambia",
    "slug": "supreme-islamic-council-of-the-gambia",
    "logo_url": null,
    "email": "info@islamiccouncil.gm",
    "phone": "+2204399999",
    "website": null,
    "address": "Banjul, The Gambia",
    "latitude": "13.4549000",
    "longitude": "-16.5790000",
    "office_hours": null,
    "services": ["zakat_collection", "in_kind_collection", "distribution"],
    "areas_served": ["Banjul", "Kanifing", "Brikama"],
    "is_default_recipient": true,
    "accepts_in_kind": true,
    "status": "active",
    "centers": [
      { "id": "…", "name": "Banjul Head Office", "address": "Independence Drive, Banjul",
        "latitude": "13.4549000", "longitude": "-16.5790000", "phone": "+2204399999",
        "office_hours": null, "is_active": true }
    ],
    "created_at": "…"
  }
}
```

### `GET /organizations/{slug}/centers`

Just the active collection centers for an organization (handy for a "where to
deliver" map). These `latitude`/`longitude` pairs drive the map pins.

---

## Registering & managing an organization

### `POST /organizations`  🔑 (any authenticated user)

Register an organization. It starts `pending`; the creator becomes its `org_admin`.

**Body:** `name` (required), and optional `slug`, `description`, `logo_url`,
`email`, `phone`, `website`, `address`, `latitude`, `longitude`, `office_hours`
(array), `services` (array), `areas_served` (array), `accepts_in_kind` (bool).

### `PATCH /organizations/{id}`  👤 (org_admin owner or super_admin)

Edit the profile (same fields). Status is **not** editable here — it moves through
admin moderation.

### Collection centers

- `POST /organizations/{id}/centers` 👤 — add a center (`name` required; address,
  lat/long, phone, office_hours, is_active).
- `PATCH /collection-centers/{id}` 👤 — edit a center.
- `DELETE /collection-centers/{id}` 👤 — remove a center.

All three require the org's `org_admin` (or super_admin).

---

## Super Admin oversight

Under `/admin/*` (super_admin only):

- `GET /admin/organizations` — every organization, any status (`?status=` filter).
- `POST /admin/organizations/{id}/approve` — → `active`.
- `POST /admin/organizations/{id}/reject` — → `rejected`.
- `POST /admin/organizations/{id}/suspend` — → `suspended`.

---

## Audit trail

Every important action is recorded to an **append-only** `audit_logs` table via the
`AuditLogger` service, capturing **who, what, when, from where, and before/after**.

Each entry has: `action` (e.g. `organization.approved`), `user_id` + `actor_role`
(who), `organization_id` (which tenant), `auditable_type`/`auditable_id` (the
target record), `old_values`/`new_values`, `ip_address`, `user_agent`, `created_at`.

### `GET /admin/audit-logs`  🛡️

Read the trail (super_admin). Filters: `?action=`, `?user_id=`, `?organization_id=`.

```json
{
  "data": [
    {
      "id": "…",
      "action": "organization.approved",
      "user_id": "…",
      "actor_role": "super_admin",
      "organization_id": "019f63…",
      "auditable_type": "App\\Models\\Organization",
      "auditable_id": "019f63…",
      "old_values": { "status": "pending" },
      "new_values": { "status": "active" },
      "ip_address": "127.0.0.1",
      "created_at": "…"
    }
  ],
  "meta": { "…": "…" }
}
```

### Actions logged (platform-wide)

Every consequential action is recorded. Current catalog:

| Area | Actions |
|------|---------|
| Organizations | `organization.registered`, `organization.updated`, `organization.approved`, `organization.rejected`, `organization.suspended` |
| Collection centers | `collection_center.created`, `collection_center.updated`, `collection_center.deleted` |
| Collections | `collection.requested`, `collection.scheduled`, `collection.in_progress`, `collection.collected`, `collection.received`, `collection.verified`, `collection.distributed`, `collection.cancelled`, `collection.photo_added`, `collection.otp_issued`, `collection.payer_confirmed` |
| Donations | `donation.initiated`, `donation.completed`, `donation.failed` |
| Cash | `cash_payment.recorded` |
| Nisab | `nisab.created`, `nisab.auto_fetched`, `nisab.approved`, `nisab.rejected` |
| Campaigns | `campaign.created`, `campaign.approved`, `campaign.rejected` |
| Mosques | `mosque.registered`, `mosque.verified`, `mosque.rejected` |
| Collectors | `collector.registered`, `collector.deactivated` |
| Users | `user.role_changed` |

Each entry captures the actor, role, organization, target record, before/after
values, IP, and user-agent — a complete chain of custody and accountability.

> The `AuditLogger` is injectable — any service calls
> `$audit->log($action, $model, $old, $new)` after a state change. Adding coverage
> to an existing action is a one-line call.

---

## Demo accounts (local seed)

| Email | Role | Notes |
|-------|------|-------|
| `admin@myzakat.test` | super_admin | full oversight |
| `orgadmin@myzakat.test` | org_admin | tied to the seeded Council org |
| `seeker@myzakat.test` | individual_seeker | campaigns |
| `donor@myzakat.test` | donor | giving/history |

The **Supreme Islamic Council** is seeded as the default active organization with
one collection center (Banjul Head Office).

---

## Roadmap (built on this foundation)

- **Phase 2 — In-kind collection:** payers request a home pickup (GPS, contact,
  preferred date, notes) **or** self-deliver to a center (with a reference/QR); a
  full collection record with statuses, photos, weights, values, and payer +
  collector + org confirmations.
- **Phase 3 — Cash payments:** record cash received at an office / by a collector /
  on a home visit, with receipts.
- **Phase 4 — Collectors:** org_admins register collectors, assign them to
  requests, and collectors confirm collections in the field (OTP/PIN/signature).
- **Phase 5 — Full audit coverage** across every action.
