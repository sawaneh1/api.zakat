# 6. Integrations — payments, prices, email, webhooks

What is real, what is stubbed, and exactly where to plug in real credentials. The
design principle: **every external dependency sits behind an interface**, so
turning on the real thing never touches business logic.

---

## Payment gateways

**Live provider: [Jokoor Pay](https://jokoor.com/pay)** — one aggregator for Wave,
QMoney, AfriMoney, Yonna Wallet (plus APS Wallet / Sutura Money on its hosted
page) and Visa/Mastercard in The Gambia.

| Driver | `PAYMENT_DRIVER` | Behaviour |
|--------|------------------|-----------|
| Fake | `fake` (default) | Every adapter completes instantly with a fake ref — local dev and the test suite. |
| Jokoor | `jokoor` | `wave`, `qmoney`, `afromoney`, `yoona`, `card` go through `JokoorGateway` (hosted checkout + signed webhook). `bank_transfer` and `nafa_wallet` are **refused** (422) until real adapters exist. |

Jokoor fees (Nov 2026, [jokoor.com/pay/pricing](https://jokoor.com/pay/pricing)):
mobile money **1%** (settles instantly), cards **6.5% (min D 6)** (settles in 2–3
business days). No setup or monthly fees.

**Design**

- `PaymentGatewayInterface` — `charge(Donation)`, `verify(reference)`, `method()`.
- `PaymentGatewayFactory` maps a `payment_method` to its adapter; with the
  `jokoor` driver, the methods in `config('zakat.jokoor_methods')` resolve to
  `JokoorGateway`.
- `Jokoor\JokoorClient` (HTTP: `POST /checkouts`, `GET /checkouts/{id}`) and
  `Jokoor\JokoorSignature` (webhook HMAC).
- `DonationService` depends only on the interface.

### Live payment flow (Jokoor)

```
client ──POST /donations/initiate──▶ API ──POST /checkouts──▶ Jokoor
       ◀── donation {status: pending, payment_url} ──
client ──redirect to payment_url──▶ donor pays (Wave / card / …)
Jokoor ──POST /webhooks/jokoor (signed)──▶ API ──GET /checkouts/{id}──▶ Jokoor
                                            └─ succeeded → donation completed,
                                               campaign raised_amount += amount
Jokoor ──redirects donor to JOKOOR_SUCCESS_URL──▶ client polls
       POST /donations/{id}/confirm until status ≠ pending → receipt
```

Safety rules enforced in `DonationService` / `JokoorWebhookController`:

- The **webhook body is only a trigger** — the final status is always re-read from
  Jokoor's API, never trusted from the payload.
- Webhook signature is required (`Jokoor-Signature: t=…,v1=HMAC-SHA256("t.body")`),
  timestamps older than 5 min are rejected (replay protection), and the endpoint
  **fails closed** (503) if `JOKOOR_WEBHOOK_SECRET` is unset.
- The paid **amount, currency and reference** must match the donation, or it is
  marked failed and audit-logged (`donation.payment_mismatch`).
- `/confirm` ignores a client-supplied `reference` once the donation has one, so
  nobody can point a donation at someone else's paid checkout.
- Completion is idempotent; a late `payment.failed` never undoes a completed
  donation.
- One checkout per donation (`idempotency_key = myzakat_donation_{id}`).

### Going live checklist (Jokoor)

1. Register at [pay.jokoor.com](https://pay.jokoor.com) and submit the business
   documents (live keys are issued after approval).
2. In the Jokoor dashboard, create a webhook endpoint
   `https://<api-host>/api/v1/webhooks/jokoor` for `payment.succeeded`,
   `payment.failed`, `payout.completed` and `payout.failed`; copy the `whsec_…` secret (shown once).
3. Set `.env`: `PAYMENT_DRIVER=jokoor`, `JOKOOR_SECRET_KEY=sk_test_…` (then
   `sk_live_…`), `JOKOOR_WEBHOOK_SECRET=whsec_…`,
   `JOKOOR_SUCCESS_URL` / `JOKOOR_FAILURE_URL` =
   `https://<web-host>/donate/return/{donation}`.
4. `php artisan migrate` (adds checkout/fee columns and the payout tables).
   Payouts, the ledger, refunds and SMS are described in [payouts.md](./payouts.md).
5. Run one test-mode payment per method end-to-end before switching to live keys.

---

## Gold / silver price feed

**Status: stubbed.** `PRICE_FETCH_DRIVER=fake` → `FakePriceFetcher` returns fixed
mock prices.

**Design**

- `App\Services\PriceFeeds\PriceFetcherInterface` — `fetch(currency)`.
- `FakePriceFetcher` — the mock implementation.
- `App\Jobs\FetchGoldSilverPricesJob` — scheduled **daily** (registered in
  `routes/console.php`). It fetches prices and creates a Nisab row with
  `status = pending_review, source = auto_fetched`. **It never auto-activates** —
  an admin must approve it.

**To go live:** add a real `PriceFetcherInterface` implementation (calling your
market-data API) and bind it in `AppServiceProvider` by `PRICE_FETCH_DRIVER`. The
job and admin flow are unchanged.

Run the scheduler in development with `php artisan schedule:work`.

---

## Email

**Status: log driver.** Password-reset and email-verification messages are
generated and written to the Laravel log (`storage/logs/laravel.log`) until a real
mailer is set. Configure SMTP/SES/Mailgun via the standard `MAIL_*` env vars to
send real email — no code change needed.

---

## Environment variables

| Var | Purpose | Default |
|-----|---------|---------|
| `DB_*` | PostgreSQL connection | — |
| `ZAKAT_DEFAULT_CURRENCY` | fallback currency | `GMD` |
| `PAYMENT_DRIVER` | `fake` or `jokoor` | `fake` |
| `JOKOOR_SECRET_KEY` / `JOKOOR_WEBHOOK_SECRET` | Jokoor Pay API key + webhook secret | — |
| `JOKOOR_SUCCESS_URL` / `JOKOOR_FAILURE_URL` | donor return URL; `{donation}` → id | — |
| `PRICE_FETCH_DRIVER` | `fake` (only option today) | `fake` |
| `PRICE_FETCH_ENDPOINT` / `PRICE_FETCH_API_KEY` | real price API (unused while fake) | — |
| `CORS_ALLOWED_ORIGINS` | comma-separated client origins | `*` |
| `MAIL_*` | mailer configuration | log driver |

---

## Summary: production readiness checklist

- [x] Real payment gateway implemented (Jokoor Pay) with signed webhooks.
- [ ] Get Jokoor live keys, register the webhook, set `PAYMENT_DRIVER=jokoor`.
- [ ] Implement a real `PriceFetcherInterface` (or keep Nisab fully manual).
- [ ] Configure a real mailer (`MAIL_*`).
- [ ] Set `CORS_ALLOWED_ORIGINS` to the real client origins (not `*`).
- [ ] Set `APP_ENV=production`, `APP_DEBUG=false`; demo seed accounts are then
      skipped automatically.
