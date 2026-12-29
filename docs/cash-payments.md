# 10. Cash payments

Not everyone uses mobile money or cards. Staff can record **cash received in
person** — at an office, from a collector, or on a home visit — and it flows
through the exact same rules and reporting as online giving.

## How it works

A cash payment **is a donation** with `payment_method = "cash"`. Recording one:

1. Creates a `Donation` (status `completed` immediately — the money is already in
   hand), applying all the normal business rules (e.g. Zakat cannot go to the
   general fund; campaign `raised_amount` is updated).
2. Creates a `cash_payment` **receipt** capturing who received it, where, when, and
   the receipt number.
3. Writes a `cash_payment.recorded` entry to the audit trail.

Because it's a normal donation underneath, **cash automatically appears in the
admin financial reports** (`GET /admin/reports/summary` → `by_payment_method`),
clearly labelled `cash`.

## Endpoints (org staff)

Requires an authenticated `org_admin` or `collector` of the receiving
organization (or a `super_admin`).

### `POST /org/cash-payments`  🔑

**Body**

| Field | Type | Rules |
|-------|------|-------|
| organization_id | uuid | required — the org receiving the cash (must be yours) |
| donation_type | enum | required — `zakat` \| `sadaqah` \| `fitr` |
| recipient_type | enum | required — `council` \| `seeker` \| `mosque_campaign` \| `general_fund` |
| campaign_id | uuid | required for `seeker`/`mosque_campaign` |
| amount | number | required, > 0 |
| currency | string | optional (default GMD) |
| is_anonymous | bool | optional |
| guest_name | string | optional (the walk-in donor's name for the receipt) |
| receipt_number | string | optional — auto-generated (`RCP-…`) if omitted |
| payment_location | string | optional (e.g. "Banjul Head Office") |
| notes | string | optional |
| received_at | datetime | optional (defaults to now) |

**Response 201** → the cash payment, embedding the created `donation` (which
carries the signed `receipt_url`).

```json
{
  "data": {
    "id": "019f63…",
    "receipt_number": "RCP-9F2K7ADP",
    "organization_id": "019f63…",
    "received_by": "019f63…",
    "amount": "500.00",
    "currency": "GMD",
    "payment_location": "Banjul Head Office",
    "received_at": "2026-07-15T10:15:00.000000Z",
    "donation": {
      "id": "019f63…",
      "donation_type": "sadaqah",
      "recipient_type": "general_fund",
      "amount": "500.00",
      "payment_method": "cash",
      "status": "completed",
      "receipt_url": "https://…/donations/019f63…/receipt?signature=…"
    }
  }
}
```

### `GET /org/cash-payments`  🔑

List recorded cash payments, **scoped** to the staff member's organization (super
admins can filter with `?organization_id=`).

## Receipts & confirmations

- **Digital receipt (in app):** the embedded donation's `receipt_url` (signed) is
  shareable and works for guests.
- **Receipt number:** `receipt_number` is printed/quoted for the paper trail.
- **SMS / email confirmation:** runs on the `log` mail driver until a real mailer
  (and an SMS provider) is configured — see [integrations.md](./integrations.md).

## Notes

- The **staff member is only the recorder**, never the donor — the donation is a
  guest donation (or anonymous if chosen).
- Every cash payment is auditable: `cash_payment.recorded` in `GET /admin/audit-logs`.
