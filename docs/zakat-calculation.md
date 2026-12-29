# 4. The Zakat calculation engine

`POST /zakat/calculate` computes the **yearly Zakat on wealth** in a single call,
and returns a per-category breakdown plus a grand total. **Zakat al-Fitr is a
different duty with its own endpoint** (see below).

There are four families of yearly Zakat. A request may include any combination.

| Family | Input key(s) | Rate | Result form |
|--------|--------------|------|-------------|
| **Monetary** | `cash_amount`, `gold_grams`, `silver_grams`, `investments_amount`, `business_assets_amount`, `receivables_amount`, `debts_amount` | 2.5% | cash |
| **Agricultural produce** | `agriculture[]` | 5% / 7.5% / 10% | cash |
| **Livestock** | `livestock{}` | classical tables | in-kind (+ optional cash) |
| **Found treasure (rikaz)** | `treasure_amount` | 20%, no Nisab, no lunar year | cash |

`hawl_complete` (optional boolean) stores the giver's answer to "held for a lunar
year?". It never changes the figures; clients use `false` to show monetary and
livestock Zakat as not due yet.

> **How the result is structured.** The **monetary** result sits on the top-level
> calculation object (`total_zakatable_amount`, `zakat_due_amount`, `meets_nisab`).
> **Agriculture and livestock** each appear as an entry in the `items[]` array.
> `total_due_amount` is the grand total of everything payable in cash.

---

## Zakat al-Fitr (separate)

`GET /zakat/fitr?people=5`

Food for each person in the household, given before the Eid al-Fitr prayer. It has
no Nisab, no percentage and no lunar year, so it is never added to
`total_due_amount`; sending `fitr` to `/zakat/calculate` is refused (422).

Each country sets its own `food`, `kg_per_person` and `price_per_person` with
`PATCH /admin/countries/{code}/fitr` (the owner, or that country's admin). New countries
start at 2.5 kg of rice and no price; no price means money is not accepted.

```
total_kg   = people × kg_per_person
cash_value = people × price_per_person
```

Someone who pays the money asks the organization to buy the food and give it out for
them. That is `donation_type: fitr` with `fitr_people`; `amount` must be at least
`cash_value`. The donation keeps `fitr_people` and `fitr_food_kg` as they were that
day. `GET /org/fitr` tells an organization how much food it owes for the last 180 days.

It may go to the council, an organization, or a person checked as `poor` or `needy`;
never to a mosque project or the general fund, and it is never recurring.

---

## Monetary Zakat (Zakat al-mal)

Pools liquid and trade wealth, subtracts debts, and charges **2.5%** if the net
meets the Nisab.

```
gross = cash + (gold_grams × gold_price_per_gram) + (silver_grams × silver_price_per_gram)
        + investments + business_assets + receivables
net   = max(0, gross − debts)
meets_nisab = net ≥ nisab_threshold_amount        (of the ACTIVE nisab_rates row)
zakat_due   = meets_nisab ? net × 2.5% : 0
```

- Gold/silver **grams** are valued using the prices in the active Nisab record —
  never hardcoded.
- `investments_amount` = value of shares/stocks/other investments.
- `business_assets_amount` = trade goods / inventory / receivables.
- The Nisab threshold itself = `min(gold value, silver value)` — the lower of the
  two, which is the majority position (more people become liable, more charity
  flows).

**Worked example** (default seeded GMD Nisab, threshold `31,842.72`):
`cash = 50,000`, `debts = 1,000` → `net = 49,000` ≥ threshold →
`zakat_due = 49,000 × 2.5% = 1,225.00`.

---

## Agricultural Zakat (ʿushr)

Due **at harvest** (no one-year holding period). The rate depends on how the crop
was irrigated:

| Irrigation | `irrigation` value | Rate |
|------------|--------------------|------|
| Rain / river / natural | `natural` | **10%** |
| Pumps / bought water (costly) | `artificial` | **5%** |
| Both | `mixed` | **7.5%** |

**Nisab:** 5 wasq ≈ **653 kg** of the crop (majority view). If you send
`quantity_kg`, the calculator enforces this threshold; if you omit it, the harvest
is assumed zakatable (the giver is calculating because it is). Send `harvest_value`,
`quantity_kg`, or both: with a weight, `due_in_kind` says how many kg to give.

`due = harvest_value × rate` (only if it meets Nisab).

Each crop is a separate object, so a farmer with several crops gets several items:

```json
"agriculture": [
  { "crop": "Rice",      "harvest_value": 20000, "irrigation": "natural",    "quantity_kg": 800 },
  { "crop": "Groundnut", "harvest_value": 12000, "irrigation": "artificial", "quantity_kg": 700 }
]
```

→ Rice `20,000 × 10% = 2,000`; Groundnut `12,000 × 5% = 600`.

---

## Livestock Zakat (an'am)

For **grazing** (sāʾima) animals held for a full lunar year. Zakat is classically
owed **in kind** (specific animals), so the calculator returns the animal
obligation (`animals_due` + a human-readable `due_in_kind`). If the giver supplies
a per-head market value, it also returns an **approximate `cash_equivalent`**
(`animals_due × value`) so they can pay through the app.

> The grazing + one-year conditions are the giver's to attest; the calculator
> assumes they hold when a count is provided.

### Sheep & goats — Nisab 40

| Head | Zakat |
|------|-------|
| < 40 | none |
| 40 – 120 | 1 sheep |
| 121 – 200 | 2 sheep |
| 201 – 300 | 3 sheep |
| > 300 | 1 more per additional 100 |

### Cattle — Nisab 30

| Head | Zakat |
|------|-------|
| < 30 | none |
| 30 – 39 | 1 *tabiʿ* (1-yr-old) |
| 40 – 59 | 1 *musinnah* (2-yr-old) |
| 60+ | combinations: one *tabiʿ* per 30, one *musinnah* per 40 (e.g. 60→2 tabiʿ, 70→1+1, 80→2 musinnah) |

### Camels — Nisab 5

| Head | Zakat |
|------|-------|
| < 5 | none |
| 5–9 / 10–14 / 15–19 / 20–24 | 1 / 2 / 3 / 4 **sheep** |
| 25 – 35 | 1 *bint makhāḍ* (1-yr she-camel) |
| 36 – 45 | 1 *bint labūn* (2-yr) |
| 46 – 60 | 1 *ḥiqqah* (3-yr) |
| 61 – 75 | 1 *jadhaʿah* (4-yr) |
| 76 – 90 | 2 *bint labūn* |
| 91 – 120 | 2 *ḥiqqah* |
| > 120 | 1 *bint labūn* per 40, 1 *ḥiqqah* per 50 |

**Livestock input:**

```json
"livestock": {
  "camels": 30, "camel_value": 45000,
  "cattle": 40, "cattle_value": 25000,
  "sheep":  40, "sheep_value": 5000
}
```

5–24 camels owe sheep, so their cash equivalent uses `sheep_value`, never
`camel_value`. The `*_value` fields are optional; omit them to get the in-kind obligation with no
cash equivalent.

---

## Full request → response example

**Request** — `POST /zakat/calculate`:

```json
{
  "currency": "GMD",
  "cash_amount": 50000,
  "debts_amount": 5000,
  "agriculture": [
    { "crop": "Rice", "harvest_value": 20000, "irrigation": "natural", "quantity_kg": 800 }
  ],
  "livestock": { "sheep": 40, "sheep_value": 5000 }
}
```

**Response** — `201 Created`:

```json
{
  "data": {
    "id": "019f63…",
    "nisab_rate_id": "019f63…",
    "cash_amount": "50000.00",
    "debts_amount": "5000.00",
    "total_zakatable_amount": "45000.00",
    "zakat_due_amount": "1125.00",
    "total_due_amount": "8125.00",
    "meets_nisab": true,
    "items": [
      {
        "category": "agriculture",
        "label": "Rice",
        "meets_nisab": true,
        "rate_percent": "10.00",
        "zakatable_amount": "20000.00",
        "due_amount": "2000.00",
        "animals_due": null,
        "due_in_kind": null,
        "cash_equivalent": null
      },
      {
        "category": "livestock_sheep",
        "label": "sheep",
        "meets_nisab": true,
        "rate_percent": null,
        "zakatable_amount": null,
        "due_amount": null,
        "animals_due": 1,
        "due_in_kind": "1 sheep/goat(s)",
        "cash_equivalent": "5000.00"
      }
    ],
    "nisab_rate": { "…": "the snapshotted active Nisab record" },
    "created_at": "2026-07-15T00:00:00.000000Z"
  }
}
```

`total_due_amount` = monetary `1,125` + agriculture `2,000` + livestock cash
equivalent `5,000` = **`8,125.00`**.

---

## Notes for client developers

- Show the three families as separate sections in the UI. Livestock is special:
  render `due_in_kind` prominently, and only show `cash_equivalent` when non-null.
- The **payable amount** for a "pay now" button is `total_due_amount`. Livestock
  with no `*_value` contributes nothing to that total (it has no cash figure).
- To pay Zakat, link the resulting calculation `id` to a donation via
  `zakat_calculation_id` (see [api-reference.md](./api-reference.md#donations)).
- The `cash_equivalent` for livestock is an **estimate** (head × your value),
  because the platform has no live animal prices. The in-kind figure is exact.
