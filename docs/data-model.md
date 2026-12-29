# 3. Data model

All tables use **UUID** primary keys and `created_at` / `updated_at` timestamps
(unless noted). This mirrors `database/migrations`.

## Entity relationship diagram

```mermaid
erDiagram
    users ||--o{ mosques : "owns"
    users ||--o{ campaigns : "owns (owner_id)"
    users ||--o{ zakat_calculations : "has (nullable)"
    users ||--o{ donations : "has (nullable)"
    users ||--o{ notifications : "has"
    mosques ||--o{ campaigns : "hosts (mosque_id)"
    nisab_rates ||--o{ zakat_calculations : "snapshotted by"
    zakat_calculations ||--o{ zakat_calculation_items : "breaks down into"
    zakat_calculations ||--o{ donations : "may back a zakat donation"
    campaigns ||--o{ donations : "receives"
    donations ||--o{ donation_splits : "allocates"
    institutions ||..|| donations : "council recipient"
```

## `users`

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| name | string | |
| email | string, unique, **nullable** | some users sign up by phone only |
| phone | string, nullable | |
| password | string (hashed), nullable | nullable for future OAuth |
| role | string | `donor`, `mosque_admin`, `individual_seeker`, `org_admin`, `collector`, `country_admin`, `super_admin` |
| organization_id | uuid → organizations, nullable | set for `org_admin` / `collector` |
| email_verified_at | timestamp, nullable | |

## `nisab_rates` ⭐ (admin-managed, drives Zakat)

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| currency | string | `GMD`, `USD`, … |
| gold_price_per_gram | decimal | |
| silver_price_per_gram | decimal | |
| nisab_gold_grams | decimal | standard 87.48 g, editable |
| nisab_silver_grams | decimal | standard 612.36 g, editable |
| nisab_threshold_amount | decimal | computed = min(gold value, silver value) |
| zakat_rate_percent | decimal | default 2.5 |
| source | enum | `manual`, `auto_fetched` |
| status | enum | `active`, `superseded`, `pending_review` |
| effective_from / effective_to | timestamp, nullable | set when active/superseded |
| set_by | uuid → users, nullable | admin who created/approved; null while pending |

**Rules:** exactly one `active` row per currency (DB partial unique index +
service). Manual → active immediately (old active → superseded). Auto-fetched →
`pending_review` until an admin approves.

## `zakat_calculations`

Header of a calculation. Holds the **monetary** category inline for backward
compatibility; other categories live in `zakat_calculation_items`.

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| user_id | uuid → users, **nullable** | null for guest calculations |
| guest_name | string, nullable | used when user_id is null |
| nisab_rate_id | uuid → nisab_rates | **immutable snapshot** |
| cash_amount, gold_grams, silver_grams | decimal | monetary inputs |
| investments_amount, business_assets_amount, debts_amount | decimal | monetary inputs |
| total_zakatable_amount | decimal | computed (monetary net) |
| zakat_due_amount | decimal | computed (monetary due, 2.5%) |
| total_due_amount | decimal | **grand total** payable across all categories |
| meets_nisab | boolean | monetary category |
| created_at | timestamp | (no updated_at) |

## `zakat_calculation_items`

One row per non-monetary category (agriculture + each livestock species).

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| zakat_calculation_id | uuid → zakat_calculations | |
| category | enum | `agriculture`, `livestock_camel`, `livestock_cattle`, `livestock_sheep` |
| label | string, nullable | e.g. crop name / species |
| inputs | jsonb | raw inputs for this category |
| meets_nisab | boolean | |
| rate_percent | decimal, nullable | 5 / 7.5 / 10 (agriculture); null for livestock |
| zakatable_amount | decimal, nullable | produce value; null for livestock |
| due_amount | decimal, nullable | cash due (agriculture) |
| animals_due | integer, nullable | head owed (livestock) |
| due_in_kind | string, nullable | e.g. `"2 bint labun (2yr she-camels)"` |
| cash_equivalent | decimal, nullable | optional livestock cash estimate |

## `donations` (covers Zakat **and** Sadaqah, guest or registered)

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| user_id | uuid → users, **nullable** | null = guest |
| guest_name | string, nullable | only if user_id null and not anonymous |
| is_anonymous | boolean | if true, name is never stored/shown |
| donation_type | enum | `zakat`, `sadaqah`, `fitr` |
| zakat_calculation_id | uuid → zakat_calculations, nullable | set only for zakat |
| recipient_type | enum | `council`, `seeker`, `mosque_campaign`, `split`, `general_fund` |
| campaign_id | uuid → campaigns, nullable | for `seeker` / `mosque_campaign` |
| amount | decimal | |
| currency | string | |
| payment_method | enum | `qmoney`, `wave`, `afromoney`, `yoona`, `nafa_wallet`, `card`, `bank_transfer` |
| payment_provider_ref | string, nullable | gateway transaction id |
| status | enum | `pending`, `completed`, `failed`, `refunded` |
| is_recurring | boolean | |

## `donation_splits`

Created when `recipient_type = split`, so allocation stays traceable.

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| donation_id | uuid → donations | |
| target_type | enum | `council`, `seeker`, `mosque_campaign`, `general_fund` |
| target_id | uuid, nullable | campaign/institution id, null for undirected |
| amount | decimal | splits must sum to the donation amount |

## `campaigns`

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| type | enum | `mosque`, `individual` (individual = "seeker") |
| owner_id | uuid → users | the mosque_admin or individual_seeker |
| mosque_id | uuid → mosques, nullable | set when type = mosque |
| title, description | string / text | |
| category | enum | `medical`, `education`, `housing`, `general`, `infrastructure`, `other` |
| cover_image_url | string, nullable | |
| goal_amount | decimal | |
| raised_amount | decimal | denormalized; updated on each completed donation |
| is_urgent | boolean | |
| status | enum | `pending`, `needs_info`, `verified`, `active`, `completed`, `rejected`, `closed` |
| accepts_zakat | boolean | some campaigns are Sadaqah-only |
| zakat_category | string, nullable | which of the eight groups, set by the checker |
| checked_by / checked_at | uuid → users / timestamp, nullable | first admin; `verified_by` is the second, who approves |
| review_note | text, nullable | message the owner reads |
| verified_by | uuid → users, nullable | |

Private proof is in `campaign_documents` (files on the private disk) and every review
step is in the append-only `campaign_checks`.

## `mosques`

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| user_id | uuid → users | the mosque admin account |
| name, location | string | |
| registration_doc_url | string, nullable | |
| verification_status | enum | `pending`, `verified`, `rejected` |
| verified_at | timestamp, nullable | |
| verified_by | uuid → users, nullable | |

## `institutions`

Fixed official recipients (e.g. the Council).

`id, name, description, logo_url, is_default_zakat_recipient, timestamps`

## `notifications`

`id, user_id → users, title, body, type, read_at (nullable), created_at`

## `lessons` (Zakat education content)

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| title | string | |
| slug | string, unique | URL id; auto-generated from title, made unique |
| category | enum | `basics`, `nisab`, `calculation`, `livestock`, `agriculture`, `recipients`, `general`, `other` |
| excerpt | text, nullable | list-screen summary |
| body | longtext | main content (Markdown) |
| notes | longtext, nullable | extra notes / references |
| is_published | boolean | drafts hidden from public API |
| position | integer | manual ordering |
| published_at | timestamp, nullable | set on first publish |
| author_id | uuid → users, nullable | admin author |

## `lesson_faqs`

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| lesson_id | uuid → lessons, **nullable** | null = standalone/general FAQ |
| question | string | |
| answer | longtext | Markdown |
| is_published | boolean | |
| position | integer | ordering |

See [lessons.md](./lessons.md) for the full education-module guide.

## `organizations` (Zakat tenants)

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| name | string | |
| slug | string, unique | directory URL id |
| description | text, nullable | |
| logo_url, email, phone, website, address | string, nullable | profile |
| latitude / longitude | decimal(10,7), nullable | map pin |
| office_hours / services / areas_served | jsonb, nullable | arrays |
| is_default_recipient | boolean | the Council |
| accepts_in_kind | boolean | accepts livestock/crops |
| status | enum | `pending`, `active`, `rejected`, `suspended` |
| verified_at | timestamp, nullable | |
| verified_by | uuid → users, nullable | |

## `collection_centers`

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| organization_id | uuid → organizations | |
| name | string | |
| address | string, nullable | |
| latitude / longitude | decimal(10,7), nullable | map pin |
| phone | string, nullable | |
| office_hours | jsonb, nullable | |
| is_active | boolean | |

## `audit_logs` (append-only)

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| user_id | uuid → users, nullable | the actor |
| actor_role | string, nullable | actor's role at the time |
| organization_id | uuid → organizations, nullable | tenant context |
| action | string | e.g. `organization.approved` |
| auditable_type / auditable_id | morph, nullable | the target record |
| old_values / new_values | jsonb, nullable | before/after |
| ip_address, user_agent | string/text, nullable | request context |
| created_at | timestamp | (no updated_at) |

> `users` also gained a nullable `organization_id` (set for `org_admin` /
> `collector`). See [organizations.md](./organizations.md).

## `collection_requests` (in-kind Zakat)

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| reference | string, unique | QR / present-on-delivery code (`COL-…`) |
| organization_id | uuid → organizations | |
| collection_center_id | uuid → collection_centers, nullable | self-delivery target |
| user_id | uuid → users, **nullable** | null = guest |
| guest_name | string, nullable | |
| contact_phone | string | required |
| contact_alt | string, nullable | |
| zakat_calculation_id | uuid → zakat_calculations, nullable | link to the calc |
| method | enum | `pickup`, `self_delivery` |
| goods | jsonb | `[{category, description, quantity, unit, estimated_value}]` |
| address / latitude / longitude / location_notes | mixed, nullable | pickup location |
| preferred_date / preferred_time_slot | date/string, nullable | |
| notes | text, nullable | |
| status | enum | `requested`,`scheduled`,`in_progress`,`collected`,`received`,`verified`,`distributed`,`cancelled` |
| assigned_collector_id | uuid → users, nullable | |
| scheduled_at, collected_at, collector_confirmed_at, payer_confirmed_at, received_at, verified_at, distributed_at | timestamp, nullable | chain-of-custody stamps |
| estimated_weight | decimal | kg |
| estimated_value | decimal | market value |
| collector_notes | text, nullable | |
| verified_by | uuid → users, nullable | |
| confirmation_method | string, nullable | `otp` / `signature` / `reference` |
| confirmation_otp | string, nullable | hashed; cleared after use (never returned) |
| confirmation_otp_expires_at | timestamp, nullable | 15-min expiry |
| confirmation_signature | text, nullable | captured signature (data URL) |

## `collection_photos`

`id, collection_request_id → collection_requests, url, caption (nullable), uploaded_by → users (nullable), created_at`

See [collections.md](./collections.md) for the full workflow.

## `cash_payments`

Receipt record for an in-person cash donation. The money itself is a `Donation`
(`payment_method = cash`); this row is the receipt metadata.

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| donation_id | uuid → donations, unique | the completed donation |
| organization_id | uuid → organizations | receiving org |
| received_by | uuid → users | staff who took the cash |
| receipt_number | string, unique | `RCP-…` (auto or supplied) |
| amount / currency | decimal / string | |
| payment_location | string, nullable | |
| notes | text, nullable | |
| received_at | timestamp | |

See [cash-payments.md](./cash-payments.md).

---

## Enum quick reference

| Enum | Values |
|------|--------|
| user.role | `donor`, `mosque_admin`, `individual_seeker`, `org_admin`, `collector`, `country_admin`, `super_admin` |
| organization.status | `pending`, `active`, `rejected`, `suspended` |
| collection.method | `pickup`, `self_delivery` |
| collection.status | `requested`, `scheduled`, `in_progress`, `collected`, `received`, `verified`, `distributed`, `cancelled` |
| nisab.status | `active`, `superseded`, `pending_review` |
| nisab.source | `manual`, `auto_fetched` |
| donation.type | `zakat`, `sadaqah`, `fitr` |
| donation.recipient_type | `council`, `seeker`, `mosque_campaign`, `split`, `general_fund` |
| donation.payment_method | `qmoney`, `wave`, `afromoney`, `yoona`, `nafa_wallet`, `card`, `bank_transfer`, `cash` |
| donation.status | `pending`, `completed`, `failed`, `refunded` |
| campaign.type | `mosque`, `individual` |
| campaign.category | `medical`, `education`, `housing`, `general`, `infrastructure`, `other` |
| campaign.status | `pending`, `needs_info`, `verified`, `active`, `completed`, `rejected`, `closed` |
| mosque.verification_status | `pending`, `verified`, `rejected` |
| calc_item.category | `agriculture`, `livestock_camel`, `livestock_cattle`, `livestock_sheep` |
| agriculture.irrigation | `natural`, `artificial`, `mixed` |
| lesson.category | `basics`, `nisab`, `calculation`, `livestock`, `agriculture`, `recipients`, `general`, `other` |
