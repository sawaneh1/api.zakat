# 9. In-kind Zakat collection

Some Zakat is owed **in kind** — livestock, grains, crops, fruit, other produce.
This module lets a payer hand those goods to an organization in one of two ways,
and gives the organization a fully-tracked **chain of custody** from request to
distribution.

Everything here builds on [organizations.md](./organizations.md) (organizations,
roles, collection centers, audit log).

---

## The two ways to give in kind

**A. Request a pickup** — a collector comes to the payer.
- Give a **location** (address and/or GPS lat/long) and access notes.
- Give **contact** details (phone + optional alternative).
- Give a **preferred date / time slot**.

**B. Self-delivery** — the payer drops the goods off.
- Choose an **organization** and one of its **collection centers**
  (`GET /organizations/{slug}/centers` gives the map pins + hours).
- Receive a **reference** (usable as a QR payload) to present on arrival.

Both start with `POST /collections` and differ only by `method`
(`pickup` | `self_delivery`).

---

## The collection lifecycle (state machine)

```
                 ┌───────────► cancelled  (from requested/scheduled/in_progress)
requested ──► scheduled ──► in_progress ──► collected ──► received ──► verified ──► distributed
    │                                                          ▲
    └───────────────── self-delivery ─────────────────────────┘   (requested ──► received)
```

Allowed transitions are enforced server-side; an illegal jump (e.g. `requested →
verified`) returns **422**. Each step stamps a timestamp and writes an audit entry,
so you always know **who did what, when, and from where**.

| Status | Meaning | Who sets it |
|--------|---------|-------------|
| `requested` | Payer submitted the request | payer (create) |
| `scheduled` | Pickup scheduled; collector assigned | org_admin |
| `in_progress` | Collector is on the job | collector / org_admin |
| `collected` | Goods taken; weight/value/photos recorded | collector / org_admin |
| `received` | Goods received at the organization | org_admin |
| `verified` | Organization approved the record | org_admin |
| `distributed` | Given out to beneficiaries | org_admin |
| `cancelled` | Called off | org_admin |

### Fraud controls / chain of custody
Every collection captures: assigned collector, scheduled + collected + received +
verified + distributed timestamps, estimated **weight** and **market value**, the
**goods** list, **collector notes**, **photos**, the **collector's confirmation**
(`collector_confirmed_at`, set at `collected`), the **payer's confirmation**
(`payer_confirmed_at`), and the **verifier** (`verified_by`). All of it is mirrored
into the [audit log](./organizations.md#audit-trail).

---

## Payer endpoints (guest-friendly)

### `POST /collections`  🌐

Create a request. No auth required (guests supported; logged-in users are linked).

**Body**

| Field | Type | Rules |
|-------|------|-------|
| organization_id | uuid | required, must be an **active** org that `accepts_in_kind` |
| method | enum | required — `pickup` \| `self_delivery` |
| collection_center_id | uuid | required for `self_delivery` (active center of the org) |
| address | string | required for `pickup` unless `latitude` is given |
| latitude / longitude | number | optional map pin |
| location_notes | string | gate/access directions |
| contact_phone | string | required |
| contact_alt | string | optional |
| guest_name | string | optional (guests) |
| zakat_calculation_id | uuid | optional link to the calculation |
| preferred_date | date | optional, today or later |
| preferred_time_slot | string | optional |
| notes | string | optional |
| goods | array | required, ≥1 — each `{ category, description?, quantity?, unit?, estimated_value? }` |

**Response 201** → the collection, including a `reference` (e.g. `COL-AB12CD34`).

```json
{
  "data": {
    "id": "019f63…",
    "reference": "COL-AB12CD34",
    "organization_id": "019f63…",
    "method": "pickup",
    "status": "requested",
    "goods": [{ "category": "livestock", "description": "Goats", "quantity": 5, "unit": "head" }],
    "contact_phone": "+2203001234",
    "address": "Farm Road, Brikama",
    "latitude": "13.2700000",
    "longitude": "-16.6400000",
    "preferred_date": "2026-07-17",
    "photos": [],
    "created_at": "…"
  }
}
```

### `GET /collections/{reference}`  🌐

Track a collection by its reference (what the QR encodes). Returns the full record
+ photos.

### `POST /collections/{reference}/confirm`  🌐 / owner

The payer confirms the collected goods. Registered payers must be the owner
(authenticated); guests confirm using their (secret) reference. Sets
`payer_confirmed_at`.

---

## Organization endpoints (`/org/*`, staff only)

Requires an authenticated `org_admin` or `collector` (or `super_admin`). Access is
**scoped**: org admins see all of their organization's collections; collectors see
only the ones assigned to them; super admins see everything.

### `GET /org/collections`  🔑

List the organization's collections. Filters: `?status=`, and for super admins
`?organization_id=`.

### `POST /org/collections/{id}/transition`  🔑

Advance the collection. **Body:** `status` (target) + fields for that step:

| Target `status` | Extra fields | Who |
|-----------------|--------------|-----|
| `scheduled` | `scheduled_at` (required), `assigned_collector_id` (a collector of this org) | org_admin |
| `in_progress` | — | collector / org_admin |
| `collected` | `estimated_weight`, `estimated_value`, `collector_notes`, `goods?` | collector / org_admin |
| `received` / `verified` / `distributed` / `cancelled` | — | org_admin |

Illegal transitions → **422**; wrong role → **403**.

### `POST /org/collections/{id}/photos`  🔑

Attach an evidence photo. **Body:** `url` (required), `caption?`. (Clients upload
the image to storage and pass the URL — same pattern as campaign cover images.)
Allowed for the assigned collector or an org admin.

---

## Typical flow

**Pickup**
1. Payer: `POST /collections` (`method: pickup`, location, goods) → `reference`.
2. Org admin: `POST /org/collections/{id}/transition {status: scheduled, scheduled_at, assigned_collector_id}`.
3. Collector: `in_progress` → `collected` (weight/value/notes) → `POST …/photos`.
4. Payer: `POST /collections/{reference}/confirm`.
5. Org admin: `received` → `verified` → `distributed`.

**Self-delivery**
1. Payer: `GET /organizations/{slug}/centers` → pick a center.
2. Payer: `POST /collections` (`method: self_delivery`, `collection_center_id`) → `reference` (QR).
3. On arrival, org admin: `requested → received → verified → distributed`.

> **Related:** [cash-payments.md](./cash-payments.md) covers recording in-person
> cash; [collectors.md](./collectors.md) covers collector management and OTP/
> signature payer confirmation at collection time.
