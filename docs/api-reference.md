# 5. API reference

Every endpoint. All paths are relative to the base URL `…/api/v1`.

**Auth column:** 🌐 public · 🔑 any logged-in user · 👤 owner/role-specific · 🛡️ `super_admin`, or `country_admin` in their own country (see [countries.md](countries.md)).

| Area | Method | Path | Auth |
|------|--------|------|------|
| [Auth](#auth) | POST | `/auth/register` | 🌐 |
| | POST | `/auth/login` | 🌐 |
| | POST | `/auth/forgot-password` | 🌐 |
| | POST | `/auth/reset-password` | 🌐 |
| | GET | `/auth/email/verify/{id}/{hash}` | 🌐 (signed) |
| | GET | `/auth/me` | 🔑 |
| | POST | `/auth/logout` | 🔑 |
| | POST | `/auth/email/verification-notification` | 🔑 |
| [Zakat](#zakat) | GET | `/zakat/nisab-current` | 🌐 |
| | POST | `/zakat/calculate` | 🌐 |
| | GET | `/zakat/calculations/history` | 🔑 |
| [Donations](#donations) | POST | `/donations/initiate` | 🌐 |
| | POST | `/donations/{id}/confirm` | 🌐 (status check) |
| | POST | `/webhooks/jokoor` | 🔏 Jokoor signature |
| | GET | `/donations/history` | 🔑 |
| | GET | `/donations/{id}/receipt` | 🌐 (signed) / owner |
| [Campaigns](#campaigns) | GET | `/campaigns` | 🌐 |
| | GET | `/campaigns/{id}` | 🌐 |
| | POST | `/campaigns` | 👤 seeker/mosque_admin |
| | PATCH | `/campaigns/{id}` | 👤 owner/admin |
| [Mosques](#mosques) | GET | `/mosques` | 🌐 |
| | GET | `/mosques/{id}` | 🌐 |
| | POST | `/mosques` | 🔑 |
| [Institutions](#institutions) | GET | `/institutions` | 🌐 |
| [Organizations](#organizations) | GET | `/organizations` | 🌐 |
| | GET | `/organizations/{slug}` | 🌐 |
| | GET | `/organizations/{slug}/centers` | 🌐 |
| | POST | `/organizations` | 🔑 |
| | PATCH | `/organizations/{id}` | 👤 org_admin/super |
| | POST | `/organizations/{id}/centers` | 👤 org_admin/super |
| | PATCH/DELETE | `/collection-centers/{id}` | 👤 org_admin/super |
| [Collections](#collections-in-kind) | POST | `/collections` | 🌐 |
| | GET | `/collections/{reference}` | 🌐 |
| | POST | `/collections/{reference}/confirm` | 🌐 / owner |
| | GET | `/org/collections` | 🔑 org staff |
| | POST | `/org/collections/{id}/transition` | 🔑 org staff |
| | POST | `/org/collections/{id}/photos` | 🔑 org staff |
| | POST | `/org/collections/{id}/request-otp` | 🔑 collector/org |
| | POST | `/org/collections/{id}/confirm-otp` | 🔑 collector/org |
| | POST | `/org/collections/{id}/confirm-signature` | 🔑 collector/org |
| [Cash payments](#cash-payments) | POST | `/org/cash-payments` | 🔑 org staff |
| | GET | `/org/cash-payments` | 🔑 org staff |
| [Collectors](#collectors) | POST | `/org/collectors` | 🔑 org_admin |
| | GET | `/org/collectors` | 🔑 org_admin |
| | GET | `/org/collectors/{id}` | 🔑 org_admin |
| | DELETE | `/org/collectors/{id}` | 🔑 org_admin |
| | GET | `/collector/assignments` | 🔑 collector |
| | GET | `/collector/summary` | 🔑 collector |
| [Lessons & FAQ](#lessons--faq-public) | GET | `/lessons` | 🌐 |
| | GET | `/lessons/{slug}` | 🌐 |
| | GET | `/faqs` | 🌐 |
| [Admin: Nisab](#admin-nisab) | GET | `/admin/nisab` | 🛡️ |
| | POST | `/admin/nisab` | 🛡️ |
| | POST | `/admin/nisab/{id}/approve` | 🛡️ |
| | POST | `/admin/nisab/{id}/reject` | 🛡️ |
| [Admin: moderation](#admin-moderation) | GET | `/admin/campaigns` | 🛡️ |
| | POST | `/admin/campaigns/{id}/approve` | 🛡️ |
| | POST | `/admin/campaigns/{id}/reject` | 🛡️ |
| | GET | `/admin/mosques` | 🛡️ |
| | POST | `/admin/mosques/{id}/verify` | 🛡️ |
| | POST | `/admin/mosques/{id}/reject` | 🛡️ |
| | GET | `/admin/donations` | 🛡️ |
| [Admin: lessons](#admin-lessons) | GET | `/admin/lessons` | 🛡️ |
| | POST | `/admin/lessons` | 🛡️ |
| | GET | `/admin/lessons/{id}` | 🛡️ |
| | PATCH | `/admin/lessons/{id}` | 🛡️ |
| | DELETE | `/admin/lessons/{id}` | 🛡️ |
| [Admin: organizations & audit](#admin-organizations--audit) | GET | `/admin/organizations` | 🛡️ |
| | POST | `/admin/organizations/{id}/approve` | 🛡️ |
| | POST | `/admin/organizations/{id}/reject` | 🛡️ |
| | POST | `/admin/organizations/{id}/suspend` | 🛡️ |
| | GET | `/admin/audit-logs` | 🛡️ |
| [Admin: users & reports](#admin-users--reports) | GET | `/admin/users` | 🛡️ |
| | PATCH | `/admin/users/{id}/status` | 🛡️ |
| | GET | `/admin/reports/summary` | 🛡️ |
| | GET | `/admin/reports/export` | 🛡️ |

---

## Auth

### `POST /auth/register`  🌐

Create an account and receive a token. At least one of `email` / `phone` is
required. `role` may be `donor`, `mosque_admin`, or `individual_seeker` — **never
`super_admin`**.

**Body**

| Field | Type | Rules |
|-------|------|-------|
| name | string | required |
| email | string | required unless `phone`; unique |
| phone | string | required unless `email` |
| password | string | required, min 8, `password_confirmation` must match |
| role | string | optional; one of donor/mosque_admin/individual_seeker |

```json
{ "name": "Amadou", "email": "amadou@example.com", "password": "password123", "password_confirmation": "password123" }
```

**Response 201** → `{ "user": {…}, "token": "…", "token_type": "Bearer" }`

### `POST /auth/login`  🌐

**Body:** `email` **or** `phone`, plus `password`.

```json
{ "email": "donor@myzakat.test", "password": "password" }
```

**Response 200** → `{ "user": {…}, "token": "…", "token_type": "Bearer" }`
**422** if credentials are wrong.

### `POST /auth/forgot-password`  🌐

**Body:** `{ "email": "…" }`. Always returns the same message (no account
enumeration). Email is sent on the `log` driver until a mailer is configured.

### `POST /auth/reset-password`  🌐

**Body:** `token` (from the reset email), `email`, `password`, `password_confirmation`.
**200** on success, **422** on an invalid/expired token.

### `GET /auth/email/verify/{id}/{hash}`  🌐 (signed)

The link the verification email contains (carries `?expires=…&signature=…`).
**200** marks the email verified; **403** if the signature/hash is invalid.

### `GET /auth/me`  🔑

Returns the current user. **Response 200** → `{ "data": { user } }`.

### `POST /auth/logout`  🔑

Revokes the current token. **200** → `{ "message": "Logged out." }`.

### `POST /auth/email/verification-notification`  🔑

(Re)sends the verification email to the current user. **200**.

---

## Zakat

### `GET /zakat/nisab-current`  🌐

The active Nisab for a currency.

**Query:** `currency` (default `GMD`).

**Response 200** → `{ "data": { NisabRate } }`. **409** if no active rate exists
for that currency.

### `POST /zakat/calculate`  🌐 (30/min)

Calculate Zakat across monetary, agricultural, and livestock categories. Works
with or without a token; with a token the calculation is saved to the user's
history. See **[zakat-calculation.md](./zakat-calculation.md)** for the full field
list and worked examples.

**Body (all fields optional; send what applies):**

```json
{
  "currency": "GMD",
  "cash_amount": 50000, "gold_grams": 20, "silver_grams": 100,
  "investments_amount": 15000, "business_assets_amount": 30000, "debts_amount": 5000,
  "agriculture": [{ "crop": "Rice", "harvest_value": 20000, "irrigation": "natural", "quantity_kg": 800 }],
  "livestock": { "camels": 30, "camel_value": 45000, "cattle": 40, "sheep": 40, "sheep_value": 5000 },
  "guest_name": "Guest Giver"
}
```

**Response 201** → `{ "data": { ZakatCalculation with items[] } }`.

### `GET /zakat/calculations/history`  🔑

Paginated list of the authenticated user's calculations (newest first), each with
its `items` and snapshotted `nisab_rate`.

---

## Donations

### `POST /donations/initiate`  🌐 (15/min)

Create a donation and initiate payment. No auth required. With the current fake
gateways the returned donation is already `completed` and includes a signed
`receipt_url`.

**Body**

| Field | Type | Rules |
|-------|------|-------|
| donation_type | enum | required — `zakat` \| `sadaqah` \| `fitr` |
| recipient_type | enum | required — `council` \| `seeker` \| `mosque_campaign` \| `split` \| `general_fund` \| `organization` |
| organization_id | uuid | required when `recipient_type = organization` |
| campaign_id | uuid | required when recipient is `seeker`/`mosque_campaign` |
| amount | number | required, > 0 |
| currency | string | optional, default `GMD` |
| payment_method | enum | required — see [data-model.md](./data-model.md) |
| is_anonymous | bool | optional; if true, `guest_name` is ignored & never stored |
| guest_name | string | optional (guests, non-anonymous) |
| zakat_calculation_id | uuid | optional; only for `zakat` |
| is_recurring | bool | optional |
| splits | array | required when `recipient_type = split`; must sum to `amount` |

**Business rules enforced:**
- Only **Sadaqah** may use `general_fund` (Zakat → 422).
- `seeker`/`mosque_campaign` require an **active** campaign of the matching type;
  Zakat to a campaign that has `accepts_zakat = false` → 422.
- `split` requires a `splits[]` whose amounts sum exactly to `amount`.

**Example — directed to a mosque campaign**

```json
{
  "donation_type": "sadaqah",
  "recipient_type": "mosque_campaign",
  "campaign_id": "019f63…",
  "amount": 1000,
  "payment_method": "wave",
  "guest_name": "Ousman"
}
```

**Example — split**

```json
{
  "donation_type": "sadaqah", "recipient_type": "split", "amount": 1000, "payment_method": "card",
  "splits": [
    { "target_type": "council", "amount": 400 },
    { "target_type": "mosque_campaign", "target_id": "019f63…", "amount": 600 }
  ]
}
```

**Response 200** → `{ "data": { Donation with splits[], receipt_url, payment_url } }`.
`donor_name` is `"Anonymous"` whenever `is_anonymous` is true.

With the live driver (Jokoor) the donation comes back `"status": "pending"` with a
`payment_url` — **redirect the donor there** to pay. With the fake driver it is
already `completed` and `payment_url` is `null`. With `PAYMENT_DRIVER=jokoor`,
`payment_method` accepts only `wave`, `qmoney`, `afromoney`, `yoona`, `card`.
**502** if Jokoor is unreachable (the donation stays pending; retrying is safe).

### `POST /donations/{id}/confirm`  🌐 (status check)

Re-verifies the payment with the provider and returns the donation's current
status. Clients poll this after the donor returns from checkout, until `status`
is no longer `pending`. **Idempotent** — repeat calls never double-count.

**Body:** none needed. (A `reference` is only used if the donation has none yet.)
**Response 200** → the updated donation.

### `POST /webhooks/jokoor`  🔏 (Jokoor only)

Jokoor Pay's signed webhook (`Jokoor-Signature` header). Not for clients.
**401** bad signature · **503** webhook secret not configured · **200** otherwise.

### `GET /donations/history`  🔑

Paginated donations for the authenticated user (newest first).

### `GET /donations/{id}/receipt`  🌐 (signed) / owner

Fetch a donation receipt. Guests must use the full **signed** `receipt_url`
returned by `initiate` (it carries `?signature=…`); authenticated owners may call
the plain route with their token. **403** otherwise.

---

## Campaigns

### `GET /campaigns`  🌐

Public list of **active** campaigns (paginated). Optional filters:
`?category=medical`, `?accepts_zakat=1`.

### `GET /campaigns/{id}`  🌐

A single campaign. Public once it is `active`, `completed` or `closed`. Any other
status returns **404**, except to the owner and admins, who also get
`review_note`, `can_edit` and `documents`.

### `GET /campaigns/mine`  👤

The signed-in user's own requests in every status, with the same private fields.

### `POST /campaigns`  👤 (seeker / mosque_admin)

Create a campaign. Starts as `pending`. It goes public only after one admin checks
it and a **different** admin approves it (see *Admin: moderation*). `owner_id` is
always the authenticated user — never trusted from the client.

**Body**

| Field | Type | Rules |
|-------|------|-------|
| type | enum | required — `individual` \| `mosque` |
| title | string | required |
| description | string | required |
| category | enum | required — medical/education/housing/general/infrastructure/other |
| goal_amount | number | required, ≥ 1 |
| cover_image_url | url | optional |
| is_urgent | bool | optional |
| accepts_zakat | bool | optional (default true) |
| mosque_id | uuid | required when `type = mosque`; must be a mosque you own |

**Response 201** → the created campaign (`status: "pending"`).

### `PATCH /campaigns/{id}`  👤 (owner or admin)

Update editable fields (`title`, `description`, `category`, `cover_image_url`,
`goal_amount`, `is_urgent`, `accepts_zakat`). Status is **not** editable here — it
moves through the admin approval flow. **403** if you are not the owner/admin.
The owner may edit only in `pending` and `needs_info`; nobody may edit while it is
`verified`, so the approver sees exactly what was checked. **422** otherwise.

### `POST /campaigns/{id}/documents`  👤 (owner)

Multipart: `type` (`identity`, `medical`, `school`, `bill`, `photo`, `letter`,
`other`) and `file` (JPG, PNG, WebP or PDF, up to 8 MB; at most 10 per request).
Only in `pending` or `needs_info`. Files are stored on the private disk.

### `GET /campaigns/{id}/documents/{document}`  👤 (owner or admin)

Streams the file. Each admin view is written to the audit log.

### `DELETE /campaigns/{id}/documents/{document}`  👤 (owner)

Only in `pending` or `needs_info`.

### `POST /campaigns/{id}/resubmit`  👤 (owner)

After `needs_info`: puts the request back to `pending`.

### `PATCH /auth/phone`  🔒
Body: `phone` (null removes it, unless the account has no email). SMS about the
person's help requests goes to this number.

### `POST /auth/become-seeker`  👤 (donor)

Turns a donor account into `individual_seeker` so it can ask for help. **403** for
other roles.

---

## Mosques

### `GET /mosques`  🌐

Public list of **verified** mosques (paginated).

### `GET /mosques/{id}`  🌐

A single mosque.

### `POST /mosques`  🔑

Register a mosque (starts `pending`). Promotes a plain `donor` to `mosque_admin`.

**Body:** `name` (required), `location` (required), `registration_doc_url` (optional url).
**Response 201** → the mosque (`verification_status: "pending"`).

---

## Institutions

### `GET /institutions`  🌐

List institutional recipients (e.g. the Council) for the recipient-selection
screen. Default recipient(s) sort first.

---

## Organizations

Registered Zakat organizations (tenants) + their collection centers. Full guide:
[organizations.md](./organizations.md).

- `GET /organizations` 🌐 — directory of **active** orgs (`?service=`, `?area=`).
- `GET /organizations/{slug}` 🌐 — full profile + active centers (404 if not active).
- `GET /organizations/{slug}/centers` 🌐 — active collection centers (map pins).
- `POST /organizations` 🔑 — register (starts `pending`; creator becomes `org_admin`).
  Body: `name` (required) + optional `slug`, `description`, `logo_url`, `email`,
  `phone`, `website`, `address`, `latitude`, `longitude`, `office_hours[]`,
  `services[]`, `areas_served[]`, `accepts_in_kind`.
- `PATCH /organizations/{id}` 👤 — edit profile (org_admin owner or super_admin).
- `POST /organizations/{id}/centers` 👤 — add a center (`name` required + address,
  lat/long, phone, office_hours, is_active).
- `PATCH /collection-centers/{id}` · `DELETE /collection-centers/{id}` 👤 — manage a center.

---

## Collections (in-kind)

In-kind Zakat (livestock, crops, produce) via pickup or self-delivery, with a
full tracked chain of custody. **Full guide: [collections.md](./collections.md).**

- `POST /collections` 🌐 — request a pickup or self-delivery. Body: `organization_id`,
  `method` (`pickup`|`self_delivery`), `contact_phone`, `goods[]`, plus
  `collection_center_id` (self-delivery) or `address`/`latitude` (pickup), and
  optional `preferred_date`, `notes`, `guest_name`, `zakat_calculation_id`.
  Returns a `reference` (QR payload).
- `GET /collections/{reference}` 🌐 — track by reference (+ photos).
- `POST /collections/{reference}/confirm` 🌐/owner — payer confirms the goods.
- `GET /org/collections` 🔑 — org staff list (scoped; `?status=`).
- `POST /org/collections/{id}/transition` 🔑 — advance the lifecycle. Body: `status`
  + step fields (`scheduled_at`, `assigned_collector_id`, `estimated_weight`,
  `estimated_value`, `collector_notes`, `goods`). Illegal jump → 422, wrong role → 403.
- `POST /org/collections/{id}/photos` 🔑 — attach evidence photo (`url`, `caption?`).
- `POST /org/collections/{id}/request-otp` 🔑 — issue a payer OTP (returned in body
  outside production; SMS in production).
- `POST /org/collections/{id}/confirm-otp` 🔑 — confirm with `{ otp }` (wrong/expired → 422).
- `POST /org/collections/{id}/confirm-signature` 🔑 — confirm with `{ signature }`.

---

## Collectors

Org-admin collector management + the collector's own surface + payer confirmation.
**Full guide: [collectors.md](./collectors.md).**

- `POST /org/collectors` 🔑 org_admin — register (`name`, `email`|`phone`, `password`;
  super admins pass `organization_id`).
- `GET /org/collectors` 🔑 — list the org's collectors.
- `GET /org/collectors/{id}` 🔑 — collector + `performance` summary.
- `DELETE /org/collectors/{id}` 🔑 — deactivate (revert to donor, detach org).
- `GET /collector/assignments` 🔑 collector — my assigned collections (`?status=`).
- `GET /collector/summary` 🔑 collector — my performance figures.

---

## Cash payments

In-person cash recorded by org staff; becomes a normal completed donation
(`payment_method: cash`) + a receipt. **Full guide: [cash-payments.md](./cash-payments.md).**

- `POST /org/cash-payments` 🔑 — record cash. Body: `organization_id`,
  `donation_type`, `recipient_type`, `amount`, `campaign_id?`, `currency?`,
  `guest_name?`, `is_anonymous?`, `receipt_number?`, `payment_location?`, `notes?`,
  `received_at?`. Returns the receipt + embedded completed `donation`.
- `GET /org/cash-payments` 🔑 — list (scoped to the staff org; `?organization_id=`
  for super admins).

Cash shows up in `GET /admin/reports/summary` under `by_payment_method` as `cash`.

---

## Lessons & FAQ (public)

Educational content about Zakat, authored by admins (see
[lessons.md](./lessons.md) for the full guide). These endpoints are read-only and
return **published** content only.

### `GET /lessons`  🌐

Published lessons, ordered. Optional `?category=` filter (`basics`, `nisab`,
`calculation`, `livestock`, `agriculture`, `recipients`, `general`, `other`).
Returns a **summary** shape (no `body`), paginated.

### `GET /lessons/{slug}`  🌐

A single published lesson by its slug, including its published `faqs[]` and the
full `body` (markdown) and `notes`. **404** if the lesson is a draft or unknown.

### `GET /faqs`  🌐

Aggregated published Q&A for a general FAQ screen — standalone FAQs plus the FAQs
of published lessons. Paginated.

---

## Admin: Nisab

All `/admin/*` routes require a `super_admin` or `country_admin` token; otherwise
**403**. Lessons and changes to countries are for `super_admin` only.

### `GET /admin/nisab`  🛡️

History + current + any `pending_review` rows (paginated). Optional `?currency=GMD`.

### `POST /admin/nisab`  🛡️

Create a **manual** rate. Goes **active immediately** and supersedes the previous
active rate for that currency.

**Body**

| Field | Type | Rules |
|-------|------|-------|
| currency | string | required, 3 letters |
| gold_price_per_gram | number | required |
| silver_price_per_gram | number | required |
| nisab_gold_grams | number | optional (default 87.48) |
| nisab_silver_grams | number | optional (default 612.36) |
| zakat_rate_percent | number | optional (default 2.5) |

**Response 201** → the new active rate (threshold computed for you).

### `POST /admin/nisab/{id}/approve`  🛡️

Approve a `pending_review` (auto-fetched) rate → makes it active, supersedes the
old one. **422** if the row is not `pending_review`.

### `POST /admin/nisab/{id}/reject`  🛡️

Discard a `pending_review` rate. **422** if it is not `pending_review`.

---

## Admin: moderation

### `GET /admin/campaigns`  🛡️
All campaigns regardless of status (paginated, newest first). Optional filters:
`?status=pending`, `?type=mosque`.

### `GET /admin/campaigns/{id}`  🛡️
Everything for a review: owner contact, documents and history (`checks`).

### `POST /admin/campaigns/{id}/verify`  🛡️
First admin. `pending` → `verified`. Body: `method` (`documents`, `phone`, `visit`),
`notes` (internal, 10+ characters), `zakat_eligible` (bool) and `zakat_category`
(required when eligible: `poor`, `needy`, `administrators`, `new_muslims`,
`captives`, `debtors`, `cause_of_allah`, `travellers`). Not eligible sets
`accepts_zakat` to false. **422** unless an individual request has an identity
document and one proof of need, or the mosque is verified.

### `POST /admin/campaigns/{id}/approve`  🛡️
Second admin. `verified` → `active`. **422** for the admin who verified it, or its owner.

### `POST /admin/campaigns/{id}/request-info`  🛡️
Body: `message` (the owner reads it). `pending` or `verified` → `needs_info`.
Same as a message below with `needs_answer: true`.

### `POST /admin/campaigns/{id}/messages`  🛡️
Body: `body` and/or a voice message (`voice` + `voice_seconds`, multipart), `needs_answer` (bool), optional `document_type` (the paper you want; only with a question).
A question moves the request to `needs_info`; a plain message changes nothing.
**422** once the request is approved or rejected.

### `POST /campaigns/{id}/messages`  🔒 owner only
Multipart: `body`, `file` (+ `type`) and/or `voice` (+ `voice_seconds`), optional `reply_to_id` (a question; default is the oldest open one).
When every question has an answer the request returns to `pending` by itself.
Files join the request's documents, so they are refused after the check.

A voice message is an M4A or MP3 of at most 3 minutes and 4 MB. It is not a document,
so it never counts as proof and can still be sent after the first check.

### `GET /campaigns/{id}/messages/{messageId}/voice`  🔒 owner or admin
The sound itself. Never cached; each time an admin opens one it is written to the audit log.

### `POST /campaigns/{id}/messages/read`  🔒 owner or admin
Marks what the other side wrote as seen. **204**. Lists carry `has_unread`.

### `POST /admin/campaigns/{id}/reject`  🛡️
Body: `reason` (the owner reads it). Any status before `active` → `rejected`.

### `GET /admin/mosques`  🛡️
All mosques regardless of verification status (paginated, newest first).
Optional filter: `?status=pending`.

### `POST /admin/mosques/{id}/verify`  🛡️
Moves a `pending` mosque to `verified`.

### `POST /admin/mosques/{id}/reject`  🛡️
Moves a `pending` mosque to `rejected`.

(Each POST returns **422** if the target is not in `pending`.)

### `GET /admin/donations`  🛡️
All donations (paginated, newest first). Optional filters: `?status=completed`,
`?donation_type=zakat`.

---

## Admin: organizations & audit

Super-admin oversight across all tenants. Full guide:
[organizations.md](./organizations.md).

- `GET /admin/organizations` 🛡️ — every org, any status (`?status=` filter).
- `POST /admin/organizations/{id}/approve` 🛡️ — → `active`.
- `POST /admin/organizations/{id}/reject` 🛡️ — → `rejected`.
- `POST /admin/organizations/{id}/suspend` 🛡️ — → `suspended`.
- `GET /admin/audit-logs` 🛡️ — the platform audit trail (`?action=`, `?user_id=`,
  `?organization_id=` filters).

---

## Admin: lessons

Manage Zakat educational content. See [lessons.md](./lessons.md) for the full
field reference and the FAQ-sync behaviour.

### `GET /admin/lessons`  🛡️
All lessons **including drafts** (paginated), summary shape.

### `POST /admin/lessons`  🛡️
Create a lesson (with inline `faqs[]`). Slug is auto-generated from the title if
omitted, and made unique. Setting `is_published: true` stamps `published_at`.

**Body:** `title` (required), `body` (required), `slug?`, `category?`, `excerpt?`,
`notes?`, `is_published?`, `position?`, `faqs?[]` (`{ question, answer, is_published?, position? }`).
**Response 201** → the created lesson with `faqs[]`.

### `GET /admin/lessons/{id}`  🛡️
A single lesson (draft or published) with all its FAQs.

### `PATCH /admin/lessons/{id}`  🛡️
Update any field. **Passing `faqs[]` replaces the lesson's entire FAQ set.** The
slug only changes if you explicitly send a new `slug`.

### `DELETE /admin/lessons/{id}`  🛡️
Delete a lesson; its FAQs cascade. **200** → `{ "message": "Lesson deleted." }`.

---

## Voices in local languages

Phones cannot speak Mandinka or Wolof, so people record the app's sentences. The app
finds a recording by the exact English sentence. Languages are listed in `config/voice.php`
and sentences in `resources/voice/phrases.json`; run `php artisan voice:sync` after changing them.

### `GET /voice`  🌐
Languages with at least one live recording: `[{ code, name, hello }]`.
`hello` is the `file` that greets people in that language, or `null`.

### `GET /voice/{language}`  🌐
Live recordings: `[{ english, page, emoji, words, file }]`. Entries with `page: "words"` form the word list.
Entries with `page: "numbers"` are joined to say amounts: D1,250 is "Dalasi", "Number 1,000", "And, between two numbers",
"Number 200", "And, between two numbers", "Number 50". Beside `data`, `unit_first` says whether "Dalasi" comes before the number.

### `GET /voice/audio/{file}`  🌐
The MP3. A new recording always has a new `file`, so it can be kept forever.

### `GET /admin/voice/{language}`  🛡️ platform owner only
Every sentence with its words, recording and whether it is live, plus totals per language.

### `POST /admin/voice/phrases/{id}/{language}`  🛡️ platform owner only
Multipart: `words` (may be empty) and optional `audio` (MP3, 2 MB). New audio is not live until published.

### `POST /admin/voice/phrases/{id}/{language}/publish`  🛡️ platform owner only
`{ "published": true }`. `422` when there is no recording yet. Entries with `page: "labels"` may go live with only `words`; their `file` is then `null`.

### `GET /admin/voice/phrases/{id}/{language}/audio`  🛡️ platform owner only
Plays a recording before it is live.

### `POST /admin/voice/words` · `DELETE /admin/voice/words/{id}`  🛡️ platform owner only
Adds a word (`english`, optional `emoji`) to the word list, or removes one that an admin added.

## Admin: users & reports

### `GET /admin/users`  🛡️
Paginated list of all users.

### `PATCH /admin/users/{id}/status`  🛡️
Update a user's `role`. **Body:** `{ "role": "mosque_admin" }` (any valid role,
including `super_admin`).

### `GET /admin/reports/summary`  🛡️

Totals over **completed** donations, grouped three ways.

```json
{
  "data": {
    "totals": { "completed_count": 12, "completed_amount": "45250.00" },
    "by_donation_type":  [ { "key": "zakat",   "count": 5, "amount": "20000.00" } ],
    "by_recipient_type": [ { "key": "council", "count": 3, "amount": "12000.00" } ],
    "by_payment_method": [ { "key": "wave",    "count": 4, "amount": "8000.00"  } ],
    "by_day":            [ { "day": "2026-07-20", "count": 2, "amount": "3500.00" } ]
  }
}
```

`by_day` covers the trailing 30 days (completed donations only), for charting.

### `GET /admin/reports/export`  🛡️

Streams a **CSV** of completed donations
(`id, donation_type, recipient_type, payment_method, amount, currency, created_at`).
`Content-Type: text/csv`.

---

## Typical client flows

**Guest gives Sadaqah to a campaign**
1. `GET /campaigns` → pick one.
2. `POST /donations/initiate` with `recipient_type: mosque_campaign` + `campaign_id`.
3. Save the returned `receipt_url`.

**Registered user pays Zakat**
1. `POST /auth/login` → token.
2. `POST /zakat/calculate` (with token) → note the calculation `id` and `total_due_amount`.
3. `POST /donations/initiate` with `donation_type: zakat`, `zakat_calculation_id`.
4. `GET /donations/history` to see it.

**Admin updates the Nisab**
1. `POST /auth/login` as admin → token.
2. `POST /admin/nisab` with today's gold/silver prices → active immediately.
   *(Or approve the day's auto-fetched row: `GET /admin/nisab` → `POST /admin/nisab/{id}/approve`.)*

**Seeker runs a campaign**
1. Login as `individual_seeker`. `POST /campaigns` → `pending`.
2. Admin `POST /admin/campaigns/{id}/approve` → `active`.
3. Donations to it now increment `raised_amount`.
