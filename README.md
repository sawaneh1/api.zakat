# MyZakat Platform — API

Laravel 12 + PostgreSQL REST API for the MyZakat platform (Next.js web, web admin,
Expo/React Native mobile). Built to the attached System Architecture spec:
guest-friendly Zakat/Sadaqah giving, admin-managed Nisab, and pluggable local
payment providers.

## 📖 Full documentation

Comprehensive, client-facing API docs live in **[`docs/`](./docs/)** — start at
[`docs/README.md`](./docs/README.md). They explain what the platform does and how
to call every endpoint, for anyone building the web app, admin panel, or mobile
app. An importable Insomnia collection is at
[`docs/myzakat.insomnia.yaml`](./docs/myzakat.insomnia.yaml).

## Stack

- **Laravel 12** (PHP 8.2) — REST API under `/api/v1`
- **PostgreSQL 16** — UUID primary keys throughout
- **Sanctum** — token auth (all auth is optional; guests can calculate & donate)

## Architecture (one job per layer)

```
Route → FormRequest (validation) → Controller (thin) → Service (business logic)
      → Model / Eloquent (data) → ApiResource (response shape)
```

- **Controllers** only orchestrate a Service and return an ApiResource.
- **Services** hold every business rule (`app/Services`):
  - `ZakatCalculatorService` — multi-category engine (bcmath). Covers every form
    of Zakat an individual can owe: **monetary** (cash/gold/silver/trade/
    investments − debts, 2.5%), **agricultural produce** (ushr 5/7.5/10% by
    irrigation, 653 kg nisab), and **livestock** (camel/cattle/sheep threshold
    tables, paid in-kind with an optional cash equivalent). Always reads the
    ACTIVE `nisab_rates` row and snapshots `nisab_rate_id`; the per-category
    breakdown is stored in `zakat_calculation_items`. Category math lives in
    `app/Services/Zakat/`.
  - `NisabService` — manual create (goes active + supersedes), auto-fetch propose
    (pending_review), approve/reject. Enforces one active row per currency.
  - `DonationService` — zakat + sadaqah, guest + auth; updates
    `campaign.raised_amount` only inside the completion transaction, idempotently.
  - `CampaignService` / `CampaignApprovalService`,
    `MosqueService` / `MosqueVerificationService`, `ReportService`.
  - `PaymentGateways/` — `PaymentGatewayInterface` + one adapter per provider
    (QMoney, Wave, AfroMoney, Yoona, Nafa Wallet, Card, Bank Transfer), resolved by
    `PaymentGatewayFactory`.
- **Policies** — `CampaignPolicy`, `MosquePolicy`, `NisabPolicy` (+ an `admin`
  middleware gating the whole admin surface as defense-in-depth).
- **Jobs** — `FetchGoldSilverPricesJob` (scheduled daily) only ever creates a
  `pending_review` row; **never** auto-activates.

## Business rules enforced in the service layer

- Only ONE `nisab_rates` row per currency is `active` (service + a Postgres partial
  unique index as a backstop).
- `zakat_calculations` snapshot `nisab_rate_id`, so history is immutable.
- Only Sadaqah may use `recipient_type = general_fund`; Zakat cannot.
- `is_anonymous = true` always nulls out `guest_name`, even if one was supplied.

## Stubs (awaiting real credentials — do not treat as production-ready)

Both are behind interfaces so swapping in real logic never touches business code:

- **Payments** — `PAYMENT_DRIVER=fake` completes instantly (dev). `PAYMENT_DRIVER=jokoor` uses **Jokoor Pay** for real (see `docs/integrations.md`).
- **Gold/silver prices** — `FakePriceFetcher` returns mock prices
  (`PRICE_FETCH_DRIVER=fake`).

## Running locally

```bash
cp .env.example .env
php artisan key:generate
# set your Postgres credentials in .env, then:
php artisan migrate --seed        # seeds default GMD Nisab + the Council
php artisan test                  # 201 tests
php artisan serve
```

Seeded data: a default active GMD Nisab (87.48g gold / 612.36g silver / 2.5%) and
the "Supreme Islamic Council of The Gambia" as the default Zakat recipient.

The scheduled price job is registered in `routes/console.php`; run the scheduler
with `php artisan schedule:work` in development.

## Tests

- Unit: one per Service method with a calculation/business rule
  (`ZakatCalculatorService`, `NisabService`, `DonationService`).
- Feature: one per endpoint, including authorization boundaries.

## Manual API testing (Insomnia)

Import `docs/myzakat.insomnia.yaml` into Insomnia — a full collection (42
requests) grouped by area: Auth, Zakat, Donations, Campaigns, Mosques,
Institutions, Admin. Demo accounts are seeded in non-production:
`admin@myzakat.test`, `admin2@myzakat.test`, `seeker@myzakat.test`, `donor@myzakat.test` — all password
`password`. After importing, log in and paste the returned tokens into the
collection's Base Environment (`token`, `seeker_token`, `admin_token`).
# api.zakat
