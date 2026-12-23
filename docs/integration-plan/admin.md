# Admin: frontend integration plan

The admin dashboard home page: six totals and three charts.

- Routes: `routes/api/admin.php`
- Controller: `App\Http\Controllers\Admin\DashboardMainPageController`
- City list for the organizations chart: `App\Support\Locations\OmanCities`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| GET | `/api/dashboard/stats` | Admin | `admin` |
| GET | `/api/dashboard/charts` | Admin | `admin` |

- Admin means a signed-in user whose `role` is `admin` or `super_admin` (`checkAdmin`, see [conventions.md](conventions.md#access-levels-used-in-the-plans)). An organization token is never an admin.
- The `admin` limit is 300 requests a minute per admin (`App\Providers\AppServiceProvider::configureRateLimiting`). The counter is shared by every admin route in every domain, because they all use the same `throttle:admin` limiter.
- Neither route reads a query parameter or a body. Extra parameters are ignored, and neither route answers 422.

## Caching

Both answers are cached on the server for 5 minutes (`DashboardMainPageController::CACHE_SECONDS`, cache keys `admin:stats` and `admin:charts`). The cache is shared by all admins and nothing clears it early, so a record added or removed shows up within 5 minutes, not at once. Fetching more often than every 5 minutes returns the same numbers.

## Shared errors

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | Token missing, expired or revoked |
| 403 | `{"message": "Access denied. Admins only."}` | A user whose `role` is `user`, or any organization token |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 300 admin requests in a minute |

---

## GET /api/dashboard/stats

Six totals for the dashboard cards.

### Request

```http
GET /api/dashboard/stats
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

```json
{
  "data": {
    "usersCount": 1284,
    "organizationsCount": 91,
    "promotersCount": 63,
    "servicesCount": 8,
    "offersCount": 57,
    "couponsCount": 24
  },
  "message": "Data Founded Successfully"
}
```

Every value is an integer: a plain count of all rows in one table, with no filter on status, role or date. None of these models uses soft deletes, so a deleted record is no longer counted.

| Key | Type | Counts |
| --- | --- | --- |
| `usersCount` | integer | All rows in `users`: every role (`user`, `admin`, `super_admin`) and every status (`active`, `inactive`, `banned`). Organizations are not included. |
| `organizationsCount` | integer | All rows in `organizations`, whatever their `status` (`published`, `not_published`, `under_review`). |
| `promotersCount` | integer | All rows in `promoters`: user and organization promoters, `active` and `disabled`. |
| `servicesCount` | integer | All rows in `service_pages`, active or not. |
| `offersCount` | integer | All rows in `offers`: `waiting`, `active` and `expired`. |
| `couponsCount` | integer | All rows in `coupons`: `active`, `inactive` and `expired`. |

`message` is always the English text `Data Founded Successfully`, whatever `Accept-Language` says. Do not show it.

### Errors

See [Shared errors](#shared-errors).

---

## GET /api/dashboard/charts

Data for three charts: user sign-ups per month this year, paid orders per service, and organizations per city.

### Request

```http
GET /api/dashboard/charts
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

```json
{
  "data": {
    "users": [
      { "month": "يناير", "users": 18 },
      { "month": "فبراير", "users": 22 },
      { "month": "مارس", "users": 27 },
      { "month": "أبريل", "users": 31 },
      { "month": "مايو", "users": 29 },
      { "month": "يونيو", "users": 35 },
      { "month": "يوليو", "users": 40 },
      { "month": "أغسطس", "users": 38 },
      { "month": "سبتمبر", "users": 44 },
      { "month": "أكتوبر", "users": 41 },
      { "month": "نوفمبر", "users": 46 },
      { "month": "ديسمبر", "users": 41 }
    ],
    "services": [
      { "service": "nfc-cards", "usage": 152 },
      { "service": "web-develo...", "usage": 37 },
      { "service": "mobile-app...", "usage": 29 },
      { "service": "digital-ma...", "usage": 21 },
      { "service": "ecommerce-...", "usage": 14 },
      { "service": "graphic-de...", "usage": 9 },
      { "service": "video-prod...", "usage": 3 },
      { "service": "web-develo...", "usage": 0 }
    ],
    "organizations": [
      { "name": "مسقط", "value": 48, "color": "#FF5733" },
      { "name": "صلالة", "value": 11, "color": "#33C1FF" },
      { "name": "صحار", "value": 9, "color": "#8D33FF" },
      { "name": "نزوى", "value": 6, "color": "#33FF8A" },
      { "name": "صور", "value": 4, "color": "#FF33A8" },
      { "name": "بركاء", "value": 3, "color": "#FFC133" },
      { "name": "البريمي", "value": 2, "color": "#FF5733" }
    ]
  },
  "message": "Data Founded Successfully"
}
```

### `data.users`: sign-ups per month, this year

Always 12 items, January first and December last.

| Key | Type | Meaning |
| --- | --- | --- |
| `month` | string | The month's Arabic name: `يناير`, `فبراير`, `مارس`, `أبريل`, `مايو`, `يونيو`, `يوليو`, `أغسطس`, `سبتمبر`, `أكتوبر`, `نوفمبر`, `ديسمبر`, in that order. Arabic in every language. |
| `users` | integer | Rows in `users` whose `created_at` falls in that month of the current year. Same rows as `usersCount`: all roles and statuses, no organizations. Months with no sign-ups, including months still to come, are `0`. |

"This year" and the months are in UTC (`config/app.php`, `'timezone' => 'UTC'`), so a sign-up late on 31 December in Oman time can count in January of the next year.

### `data.services`: paid orders per service

One item per row in `service_pages`, active or not, sorted by `usage` from highest to lowest. Services with the same `usage` come in no fixed order. An empty array when there are no service pages.

| Key | Type | Meaning |
| --- | --- | --- |
| `service` | string | The service page's `slug`, cut to its first 10 characters with `...` added when it is longer (`Str::limit($slug, 10)`). A slug of 10 characters or fewer comes whole. |
| `usage` | integer | The page's `orders_count`: the number of its orders that were paid. It goes up by one each time a service order is paid, by direct payment or after a deal (`ProcessServicePayment`, `ProcessServiceDealPayment`). All time, not this year only. |

Two slugs that share their first 10 characters get the same label. With the seeded pages, `web-development` and `web-development-v2` both read `web-develo...`. The item carries no id and no full slug, so use the array index as the chart key, not `service`.

### `data.organizations`: organizations per city

One item per Omani city that has at least one organization. Cities with none are left out, so the array can be empty.

| Key | Type | Meaning |
| --- | --- | --- |
| `name` | string | The city's Arabic name. Arabic in every language. One of the 18 names below. |
| `value` | integer | Organizations whose stored `city` is this city, any status. |
| `color` | string | A hex color for the slice, given by position: `#FF5733`, `#33C1FF`, `#8D33FF`, `#33FF8A`, `#FF33A8`, `#FFC133`, then the same six again from the 7th item. |

How the city is set: when an organization saves its `location`, the API stores in `organizations.city` the nearest of 18 city centres to `location.coordinates` (`Organization::booted`, `OmanCities::nearestTo`). An organization with no coordinates has no city and is not counted here, so the sum of `value` can be lower than `organizationsCount`.

The items follow this fixed city order, not the count: `مسقط`, `صلالة`, `صحار`, `نزوى`, `صور`, `عبري`, `بركاء`, `الرستاق`, `خصب`, `البريمي`, `بدبد`, `آدم`, `هيما`, `مصيرة`, `جعلان بني بو علي`, `شناص`, `لوى`, `محضة`. Because colors go by position among the cities present, a city's color can change when another city gains or loses its last organization.

### Errors

See [Shared errors](#shared-errors).

---

## Other admin screens

This plan covers only the dashboard home page. The other admin screens, also under `/api/dashboard/...` with the same access and `admin` rate limit, are documented in the plan of their domain, in this folder:

- [users.md](users.md): users
- [organizations.md](organizations.md): organizations, appointments, offers, reviews
- [cards.md](cards.md): cards
- [billing.md](billing.md): wallets, transactions, withdraw requests, currencies
- [marketing.md](marketing.md): promoters, coupons, newsletters, commission ratios
- [services.md](services.md): service pages, categories, forms, orders
- [blog.md](blog.md): articles, categories, tags, comments
- [messaging.md](messaging.md): chat, notifications, contact messages
- [content.md](content.md): website texts, images, videos, slides and the rest of the site content

## Frontend notes

- Load both routes when the dashboard opens. There is no point refreshing them more often than every 5 minutes (see [Caching](#caching)). A "last updated" note on the page helps admins understand why a record they just added is not counted yet.
- City and month names come in Arabic only. For an English interface, map them in the frontend: the 12 month names and 18 city names are listed above and do not change without a code change.
- Only the organizations chart carries colors. Pick your own colors for the other two charts.
- The services chart shows truncated slugs, not service titles. To show titles, match against the service list in [services.md](services.md) yourself; the chart item has no id to join on, and truncated labels can repeat.
- Show the 401, 403 and 429 cases as for any admin screen: sign-in on 401, an "admins only" page on 403, and a wait from `Retry-After` on 429.
- The old URLs `/api/dashboard-main-page-stats` and `/api/charts-data` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Dashboard page reachable only for accounts with `role` `admin` or `super_admin`; handles 401, 403 and 429
- [ ] Six total cards from `/api/dashboard/stats`, one per key
- [ ] Sign-ups bar or line chart from `data.users` (12 months, January to December)
- [ ] Services bar chart from `data.services`, keyed by index, in the order given
- [ ] Organizations pie or donut chart from `data.organizations`, using each item's `color`
- [ ] Empty states for an empty `services` or `organizations` array
- [ ] English labels for months and cities when the interface is in English
- [ ] No refresh more often than every 5 minutes
