# 1. Overview — what we are building

MyZakat is a REST API that powers three client apps:

- **Web app** (Next.js) — public giving + registered-user dashboard.
- **Web admin panel** — for the `super_admin` (the Council) to manage Nisab,
  campaigns, mosques, users, and reports.
- **Mobile app** (Expo / React Native) — the same giving experience on phones.

All three talk to the **same** API described in these docs.

---

## Core concepts

### Zakat vs. Sadaqah

| | **Zakat** | **Sadaqah** |
|---|-----------|-------------|
| Meaning | Obligatory annual charity | Voluntary charity |
| Tied to a threshold? | **Yes** — only due if wealth ≥ *Nisab* | No |
| Rate | Category-dependent (2.5%, 5–10%, or in-kind) | Any amount the giver chooses |
| Can go to the "general fund"? | **No** | Yes |
| Recorded against a calculation? | Optionally links to a Zakat calculation | No |

Both are paid through the same **donations** endpoint; the `donation_type` field
distinguishes them.

### Nisab — the threshold that drives Zakat

The **Nisab** is the minimum wealth a person must hold before Zakat is due. It is
derived from the market price of gold and silver. The admin maintains Nisab
records per currency, and **the calculator always reads the currently `active`
record** — never a hardcoded number. Every calculation snapshots the exact Nisab
record it used, so a person's past calculations never change when the admin later
updates prices.

There are two ways a Nisab record is created:

1. **Manual** — the admin enters gold/silver prices. It goes **active immediately**
   and supersedes the previous active record.
2. **Auto-fetched** — a daily job pulls live prices and creates a record with
   status `pending_review`. It **never goes live on its own**; an admin must
   approve it. This gives admins a manual override even when auto-fetch is on.

See [zakat-calculation.md](./zakat-calculation.md) for the full engine.

### Recipients — where the money goes

When donating, the giver picks a `recipient_type`:

| `recipient_type` | Meaning | Needs `campaign_id`? |
|------------------|---------|----------------------|
| `council` | The default institution (Supreme Islamic Council of The Gambia) | no |
| `seeker` | An individual's campaign | **yes** |
| `mosque_campaign` | A mosque's campaign | **yes** |
| `split` | Automatically split across several targets | no (uses a `splits` array) |
| `general_fund` | Undirected Sadaqah | no — **Sadaqah only** |

When a completed donation is directed at a campaign, that campaign's
`raised_amount` is incremented — atomically and only once.

### Guest giving (no account required)

A person does **not** need to register to calculate Zakat or donate. They can:

- give **fully anonymously** (`is_anonymous: true` — their name is never stored or
  shown, even to the campaign owner), or
- give with just a **name for the receipt** (`guest_name`).

Guests receive a **signed receipt URL** instead of an account-based history page.
Registered users get history and receipts tied to their account.

---

## User roles

The `role` field on a user (see [data-model.md](./data-model.md)):

| Role | Who | Can do |
|------|-----|--------|
| `donor` | Default for anyone who registers | Give, see own history & receipts |
| `individual_seeker` | A person raising funds | Create/manage their own campaigns |
| `mosque_admin` | Runs a mosque | Register a mosque, manage its campaigns |
| `super_admin` | Platform owner | Everything under `/admin/*`, in every country |
| `country_admin` | Runs one country | `/admin/*` in their own country (see [countries.md](countries.md)) |

> **Security note:** public registration can never assign `super_admin` (or any
> elevated role beyond what's allowed). Registering a mosque promotes a plain
> `donor` to `mosque_admin` so they can manage that mosque's campaigns.

---

## Lifecycles (state machines)

**Campaign:** `pending` → (`active` | `rejected`) → optionally `completed` / `closed`.
A new campaign starts `pending`; an admin approves it to `active`. Only `active`
campaigns can receive donations and appear in public listings.

**Mosque:** `pending` → (`verified` | `rejected`). Only `verified` mosques appear
in the public list.

**Nisab rate:** `pending_review` → `active` (on approval), and any previously
`active` record for that currency becomes `superseded`. Manual entries skip
straight to `active`.

**Donation:** `pending` → (`completed` | `failed` | `refunded`). With the current
fake gateways, `initiate` returns a `completed` donation immediately.

---

## How the codebase is organised (for backend contributors)

Request flow — each layer has exactly one job:

```
Route → FormRequest (validation) → Controller (thin) → Service (business logic)
      → Model / Eloquent (data access) → ApiResource (response shape)
```

- **Controllers** (`app/Http/Controllers/Api/V1`) only call a service and return a
  resource — no business logic, no SQL.
- **Services** (`app/Services`) hold all business rules:
  `ZakatCalculatorService`, `NisabService`, `DonationService`,
  `CampaignService` + `CampaignApprovalService`,
  `MosqueService` + `MosqueVerificationService`, `ReportService`, and the
  `PaymentGateways/` adapters. Zakat category maths lives in `app/Services/Zakat/`.
- **FormRequests** (`app/Http/Requests`) hold all validation.
- **ApiResources** (`app/Http/Resources`) shape every JSON response.
- **Policies** (`app/Policies`) hold authorization (`can()` checks).
- **Jobs** (`app/Jobs`) — `FetchGoldSilverPricesJob` (scheduled daily).

### Monorepo layout

```
zakat-prodject/
├── api/        ← this Laravel API
│   └── docs/   ← you are here
└── admin/      ← React admin panel (Vite + TS, see admin/README.md)
  (mobile/  will live here as a sibling of api/)
```
