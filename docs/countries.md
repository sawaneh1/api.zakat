# Countries

Every person, organization, mosque, request, payment, payout, Nisab rate and
audit entry belongs to one country (`country_code`, for example `GM`). Records
never move between countries and cannot be linked across them.

## Which country a request works in

| Caller | Country |
|---|---|
| Signed-in user, including `country_admin` | Always their own. `X-Country` is ignored. |
| `super_admin` (platform owner) | All countries, or the one in `X-Country`. |
| Guest | `X-Country`, or `ZAKAT_DEFAULT_COUNTRY` (`GM`). |

A record from another country answers **404**. An unknown country, or a paused
one for guests, answers **422**. The owner must send `X-Country` to create
something that has no parent record (an organization, a Nisab rate).

`ResolveCountry` sets this for each request, and the `BelongsToCountry` trait
applies it to every query. A new model with a `country_code` must use the trait;
`CountryTest` fails if it does not. Users are not limited automatically, because
sign-in has to find them: use `User::inCurrentCountry()` for lists.

## Roles

- `super_admin`: every country, countries themselves, shared lessons, and who is an admin.
- `country_admin`: everything else under `/admin/*`, inside their own country.

## Endpoints

- `GET /countries` 🌐: open countries.
- `GET /admin/countries` 🛡️: with an opening checklist. A country admin sees only theirs.
- `POST /admin/countries` (owner): `code`, `name`, `currency`, `phone_prefix`. Starts as `preparing`.
- `POST /admin/countries/{code}/status` (owner): `open` or `paused`. Opening needs a main organization and a Nisab.
- `POST /admin/countries/{code}/admins` (owner): `name`, `email`. Emails a link to choose a password.
- `POST /admin/organizations/{id}/make-main` (owner): receives undirected gifts in its country.

## Money

Each country has one currency. Countries may share a currency (XOF) but never a
Nisab rate. Online payment methods and the payout provider are set per country in
`config/zakat.php`; a country not listed there can only record cash, and its
payouts are sent by hand. Report totals across countries are in `by_country`;
do not add up different currencies.

## Giving to an organization

`POST /donations/initiate` with `recipient_type: "organization"` and an
`organization_id` credits that organization. It must be active and in the same
country. `council` still means the country's main organization.

Cash recorded for `council` or `general_fund` is kept by the organization that
took it (`recipient_type` becomes `organization`). It adds nothing to the payout
balance, because the organization already holds the money.
