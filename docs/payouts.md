# Payouts, ledger, refunds & SMS

How donated money gets from the MyZakat Jokoor account to the people and
organizations it was given for.

## The model in one paragraph

All online donations land in **one MyZakat Jokoor Pay account**. Each completed
donation **credits the beneficiary** it was meant for in an append-only
**ledger**, net of Jokoor's fee. Beneficiaries register a **payout account**
(Wave, AfriMoney or bank), which an admin **verifies**. Payouts are
**requested** (by the beneficiary, or by an admin on their behalf) and must be
**approved by a different person**. Jokoor then sends the money (Wave/AfriMoney)
or staff make a bank transfer and record the reference.

## Who gets credited

| Donation `recipient_type` | Beneficiary (payee) |
|---|---|
| `council`, `general_fund` | the organization with `is_default_recipient = true` (Supreme Islamic Council) |
| `seeker` | the campaign owner (approved seeker) — `payee_type=user` |
| `mosque_campaign` | the verified mosque (`payee_type=mosque`); the campaign owner if no mosque is linked |
| `split` | each allocation, resolved as above |

Credits are **net of the provider fee** (`donations.provider_fee`), split pro-rata
across allocations, so the ledger total always equals what is really in the
Jokoor balance. Fees (`config/zakat.php` → `fees`): mobile money 1%, card 6.5%
(min D6), rounded to the nearest Dalasi. Fake/cash payments have no fee.

If no default-recipient organization exists, the money is logged as
`ledger.unallocated` in the audit trail (never silently dropped).

## Balances

`balance = SUM(ledger_entries.amount)` per payee. Entry types:

| type | sign | when |
|---|---|---|
| `donation` | + | a donation completes (unique per donation+payee — retries can't double-credit) |
| `refund` | − | an admin refunds the donation |
| `payout` | − | a payout is **requested** (the money is reserved immediately) |
| `payout_reversal` | + | the payout is rejected or fails |

## Payout lifecycle (four-eyes)

```
requested ──approve (different person)──▶ processing ──Jokoor──▶ completed | failed(+reversal)
          │                            └─ bank ─▶ awaiting_transfer ──mark-transferred──▶ completed
          └──reject──▶ rejected (+reversal)
```

- Minimum payout: **D100** (Jokoor's Wave B2P minimum; `PAYOUT_MINIMUM_AMOUNT`).
- A payout can't exceed the balance (checked under a per-payee advisory lock).
- The requester can **never** approve their own payout.
- A new payout account is `pending` until a **different** person verifies it —
  protects against someone changing the payout number to their own.
- Bank account numbers are encrypted at rest and only ever returned masked.
- Wallet payouts go through Jokoor: we create a Jokoor *payout recipient* once
  per account (`provider_recipient_id`), then `POST /payouts/recipients/send`.
  The final status comes from the `payout.completed|failed` webhook (re-read via
  `GET /payouts/recipients/payouts/{id}`) or the admin "refresh" action.
- With `PAYMENT_DRIVER=fake`, wallet payouts complete instantly.

## Endpoints

Beneficiary (🔑 seeker / mosque owner / org_admin for their own payees):

| Method | Path | Notes |
|---|---|---|
| GET | `/payouts/balances` | every payee you control: balance, totals, accounts |
| GET | `/payouts?payee_type=&payee_id=` | payout history |
| GET | `/payouts/ledger?payee_type=&payee_id=` | ledger entries |
| POST | `/payouts` | `{payee_type, payee_id, amount, payout_account_id?, notes?}` |
| POST | `/payout-accounts` | `{payee_type, payee_id, method: wave\|afrimoney\|bank, account_name, phone \| bank_name+account_number, is_default?}` |
| DELETE | `/payout-accounts/{id}` | disables it |

Admin (🛡 super_admin): `GET /admin/beneficiaries`, `GET /admin/beneficiaries/{type}/{id}`,
`GET /admin/ledger`, `GET|POST /admin/payout-accounts`,
`POST /admin/payout-accounts/{id}/verify|reject`, `GET|POST /admin/payouts`,
`POST /admin/payouts/{id}/approve|reject|mark-transferred|refresh`,
`POST /admin/donations/{id}/refund {reason}`.

## Refunds

`POST /admin/donations/{id}/refund {reason}` — completed donations only. Refused
(422) if any beneficiary has already been paid that money out. Otherwise:
reverses the ledger credits and campaign `raised_amount`, then asks Jokoor to
refund the transaction (`POST /pay/transactions/{txn}/refund`). Cash refunds are
recorded only (money is returned in person).

## SMS

**Help requests.** The owner gets an SMS when the Council writes to them, and when
the request is approved or rejected. It never says what the request is about.
Several unread messages give one SMS, with a reminder for a message after 24 hours.
Sent right after the response, so no queue worker is needed; each attempt is in the
audit log as `campaign.owner_sms`. See `OwnerNotifier`.

`SMS_DRIVER=log` (default) writes messages to the log; `SMS_DRIVER=jokoor` sends
through Jokoor SMS (**needs a live `sk_live_` key**). Used for the
in-kind collection confirmation code (OTP) and for help requests.

## Not built yet (recommended next)

- **Recurring giving**: mobile money can't be auto-debited, so the plan is a
  monthly reminder (SMS/email) with a one-tap payment link, not a card-style
  subscription. `is_recurring` is stored, nothing is scheduled yet.
- **Scheduled payouts**: today payouts are requested on demand; a weekly batch
  that auto-requests every balance ≥ D100 is a small addition on `PayoutService`.
- **Donor "cover the fee"** option so recipients get 100% of the gift.
