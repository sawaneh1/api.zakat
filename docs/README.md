# MyZakat API — Documentation

Welcome. This folder is the **single source of truth** for the MyZakat backend API.
It is written so that a human or an AI building the **web app** (Next.js), the
**web admin panel**, or the **mobile app** (Expo/React Native) can (1) understand
what the platform does, and (2) call the API without reading the source code.

> **What is MyZakat?** A platform for giving **Zakat** (obligatory charity) and
> **Sadaqah** (voluntary charity) in The Gambia. Anyone can calculate their Zakat
> and donate — **no account required**. Registered users additionally get history,
> receipts, and recurring giving. Admins manage the **Nisab** (the threshold that
> drives Zakat calculation), verify mosques, and approve campaigns.

## Read in this order

| # | Document | What it covers |
|---|----------|----------------|
| 1 | [overview.md](./overview.md) | The big picture — core concepts, user roles, glossary, and how the codebase is organised. **Start here.** |
| 2 | [conventions.md](./conventions.md) | How to talk to the API — base URL, versioning, headers, authentication, response envelopes, errors, pagination, rate limits, CORS. |
| 3 | [data-model.md](./data-model.md) | Every entity, its fields, the enums, and how they relate (with a diagram). |
| 4 | [zakat-calculation.md](./zakat-calculation.md) | The Zakat engine explained: monetary, agricultural, and livestock Zakat, with the fiqh rules and worked examples. |
| 5 | [api-reference.md](./api-reference.md) | **The endpoint reference** — every route, its auth, request body, and response, with copy-paste examples. |
| 6 | [integrations.md](./integrations.md) | **Jokoor Pay** (live payments + webhooks), gold/silver price feed, email — what is real vs. stubbed today. |
| 7 | [lessons.md](./lessons.md) | The **Zakat education module** — admin-authored lessons and FAQs, and the public endpoints the apps use to display them. |
| 8 | [organizations.md](./organizations.md) | **Multi-organization** support — the org directory, collection centers, the new roles (`org_admin`/`collector`), super-admin oversight, and the **audit trail**. |
| 9 | [collections.md](./collections.md) | **In-kind Zakat collection** — pickup vs self-delivery, the collection lifecycle/state machine, chain of custody, and the payer + org endpoints. |
| 10 | [cash-payments.md](./cash-payments.md) | **Cash payments** — staff recording of in-person cash, receipts, and how it flows into the same donations + reports. |
| 11 | [collectors.md](./collectors.md) | **Collectors** — org-admin collector management, the collector's own app surface, and OTP/signature payer confirmation. |
| 12 | [payouts.md](./payouts.md) | **Paying beneficiaries** — the ledger, payout accounts, four-eyes payouts via Jokoor, refunds, and SMS. |
| 13 | [countries.md](./countries.md) | How countries are kept apart, the country admin role, and giving to an organization. |

## The 60-second version

- **Base URL:** `http://127.0.0.1:8000/api/v1` (local). All routes are under `/api/v1`.
- **Auth:** optional. Send `Authorization: Bearer <token>` when you have one.
  Get a token from `POST /auth/register` or `POST /auth/login`.
- **Content type:** send `Accept: application/json` on every request (and
  `Content-Type: application/json` on POST/PATCH).
- **Guests can:** read the Nisab, calculate Zakat, and donate — with no token.
- **Registered users can additionally:** see their calculation & donation history.
- **Admins (`super_admin`) can:** manage Nisab, verify mosques, approve campaigns,
  manage users, and read reports.

## Try it immediately

Import [`myzakat.insomnia.yaml`](./myzakat.insomnia.yaml) into
[Insomnia](https://insomnia.rest/) — a ready-made collection of **every** endpoint
with example bodies, grouped by area.

Seeded demo accounts (local/non-production only, password `password`):

| Email | Role | Use for |
|-------|------|---------|
| `admin@myzakat.test` | `super_admin` | admin endpoints |
| `admin2@myzakat.test` | `super_admin` | second approver (requests and payouts need two) |
| `seeker@myzakat.test` | `individual_seeker` | creating campaigns |
| `donor@myzakat.test` | `donor` | logged-in giving/history |

## Running the API locally

```bash
cp .env.example .env
php artisan key:generate
# set your PostgreSQL credentials in .env, then:
php artisan migrate --seed     # creates tables + default Nisab, Council, demo users
php artisan serve              # http://127.0.0.1:8000
php artisan test               # runs the full test suite
```

## Status of the build (be honest with the client)

The API and its business rules are complete and tested. Two things are
**stubbed** and clearly isolated behind interfaces — they work end-to-end with
fake data and need real credentials to go live (see [integrations.md](./integrations.md)):

- **Payments** — every gateway currently marks a donation `completed` instantly.
- **Gold/silver prices** — the daily price job uses a mock feed.

Reset/verification **emails** are generated on the `log` mail driver until a real
mailer (SMTP/SES/Mailgun) is configured.
