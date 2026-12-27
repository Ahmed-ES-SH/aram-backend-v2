# Admin: frontend integration plan

The admin dashboard home page: six totals and three charts.

- Routes: `routes/api/admin.php`
- Controller: `App\Http\Controllers\Admin\DashboardMainPageController`
- City list for the organizations chart: `App\Support\Locations\OmanCities`
- Month and "unknown city" names: `lang/en/dashboard.php`, `lang/ar/dashboard.php`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| GET | `/api/dashboard/stats` | Admin | `admin` |
| GET | `/api/dashboard/charts` | Admin | `admin` |

- Admin means a signed-in user whose `role` is `admin` or `super_admin` (`checkAdmin`, see [conventions.md](conventions.md#access-levels-used-in-the-plans)). An organization token is never an admin.
- The `admin` limit is 300 requests a minute per admin (`App\Providers\AppServiceProvider::configureRateLimiting`). The counter is shared by every admin route in every domain, because they all use the same `throttle:admin` limiter.
- Neither route reads a query parameter or a body. Extra parameters are ignored, and neither route answers 422.
- `GET /api/dashboard/charts` reads `Accept-Language` for its month and city names (see [conventions.md](conventions.md#base-url-and-headers)). `GET /api/dashboard/stats` holds no names, so the header changes nothing there.

## Caching

Both answers are cached on the server for 5 minutes (`DashboardMainPageController::CACHE_SECONDS`). The stats have one cache key, `admin:stats`. The charts have one per language, `admin:charts:ar` and `admin:charts:en`, so the Arabic and English charts are cached apart and can briefly show different numbers. The cache is shared by all admins and nothing clears it early, so a record added or removed shows up within 5 minutes, not at once. Fetching more often than every 5 minutes returns the same numbers.

## Shared errors

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | Token missing, expired or revoked |
| 403 | `{"message": "Access denied. Admins only."}` | A user whose `role` is `user`, or any organization token |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 300 admin requests in a minute |
| 500 | `{"message": "Server Error"}` | An unexpected failure, such as the database being down |

Neither route adds an error of its own, and every `message` here is English in every language. The rate limit is checked before the role, so an account that is not an admin also gets 429 instead of 403 once it passes the limit.

No token, or one that no longer works:

```http
HTTP/1.1 401 Unauthorized
Content-Type: application/json

{"message": "Unauthenticated."}
```

A signed-in account that is not an admin:

```http
HTTP/1.1 403 Forbidden
Content-Type: application/json

{"message": "Access denied. Admins only."}
```

Too many requests, here with 42 seconds left to wait:

```http
HTTP/1.1 429 Too Many Requests
Content-Type: application/json
Retry-After: 42

{"message": "Too Many Attempts."}
```

---

## GET /api/dashboard/stats

Six totals for the dashboard cards.

### Request

No path parameters, query parameters or body.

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

Every value is an integer: a plain count of all rows in one table, with no filter on status, role or date. A deleted record is no longer counted, with one exception: deleting a user or an organization leaves its row in `promoters`. Which accounts and statuses each total counts may change after the owner decides.

| Key | Type | Counts |
| --- | --- | --- |
| `usersCount` | integer | All rows in `users`: every role (`user`, `admin`, `super_admin`) and every status (`active`, `inactive`, `banned`). Organizations are not included. |
| `organizationsCount` | integer | All rows in `organizations`, whatever their `status` (`published`, `not_published`, `under_review`). |
| `promotersCount` | integer | All rows in `promoters`: user and organization promoters, `active` and `disabled`. It includes promoters whose account was deleted, which the promoter list in [marketing.md](marketing.md) leaves out, so this total can be higher than the list's. |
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

No path parameters, query parameters or body. `Accept-Language` picks the language of the month and city names.

```http
GET /api/dashboard/charts
Accept: application/json
Accept-Language: en
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

With `Accept-Language: en`:

```json
{
  "data": {
    "users": [
      { "month": "January", "users": 18 },
      { "month": "February", "users": 22 },
      { "month": "March", "users": 27 },
      { "month": "April", "users": 31 },
      { "month": "May", "users": 29 },
      { "month": "June", "users": 35 },
      { "month": "July", "users": 40 },
      { "month": "August", "users": 38 },
      { "month": "September", "users": 44 },
      { "month": "October", "users": 41 },
      { "month": "November", "users": 46 },
      { "month": "December", "users": 41 }
    ],
    "services": [
      { "id": 1, "slug": "nfc-cards", "service": "nfc-cards", "usage": 152 },
      { "id": 5, "slug": "web-development", "service": "web-develo...", "usage": 37 },
      { "id": 2, "slug": "mobile-app-development", "service": "mobile-app...", "usage": 29 },
      { "id": 4, "slug": "digital-marketing", "service": "digital-ma...", "usage": 21 },
      { "id": 3, "slug": "ecommerce-solutions", "service": "ecommerce-...", "usage": 14 },
      { "id": 7, "slug": "graphic-design", "service": "graphic-de...", "usage": 9 },
      { "id": 8, "slug": "video-production", "service": "video-prod...", "usage": 3 },
      { "id": 6, "slug": "web-development-v2", "service": "web-develo...", "usage": 0 }
    ],
    "organizations": [
      { "name": "Muscat", "value": 48, "color": "#FF5733" },
      { "name": "Salalah", "value": 11, "color": "#33C1FF" },
      { "name": "Sohar", "value": 9, "color": "#8D33FF" },
      { "name": "Nizwa", "value": 6, "color": "#33FF8A" },
      { "name": "Sur", "value": 4, "color": "#FF33A8" },
      { "name": "Barka", "value": 3, "color": "#1F77B4" },
      { "name": "Al Buraimi", "value": 2, "color": "#9467BD" },
      { "name": "Unknown city", "value": 8, "color": "#9CA3AF" }
    ]
  },
  "message": "Data Founded Successfully"
}
```

With `Accept-Language: ar` the shape is the same, and only `month` and `name` change:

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
      { "id": 1, "slug": "nfc-cards", "service": "nfc-cards", "usage": 152 },
      { "id": 5, "slug": "web-development", "service": "web-develo...", "usage": 37 },
      { "id": 2, "slug": "mobile-app-development", "service": "mobile-app...", "usage": 29 },
      { "id": 4, "slug": "digital-marketing", "service": "digital-ma...", "usage": 21 },
      { "id": 3, "slug": "ecommerce-solutions", "service": "ecommerce-...", "usage": 14 },
      { "id": 7, "slug": "graphic-design", "service": "graphic-de...", "usage": 9 },
      { "id": 8, "slug": "video-production", "service": "video-prod...", "usage": 3 },
      { "id": 6, "slug": "web-development-v2", "service": "web-develo...", "usage": 0 }
    ],
    "organizations": [
      { "name": "مسقط", "value": 48, "color": "#FF5733" },
      { "name": "صلالة", "value": 11, "color": "#33C1FF" },
      { "name": "صحار", "value": 9, "color": "#8D33FF" },
      { "name": "نزوى", "value": 6, "color": "#33FF8A" },
      { "name": "صور", "value": 4, "color": "#FF33A8" },
      { "name": "بركاء", "value": 3, "color": "#1F77B4" },
      { "name": "البريمي", "value": 2, "color": "#9467BD" },
      { "name": "مدينة غير محددة", "value": 8, "color": "#9CA3AF" }
    ]
  },
  "message": "Data Founded Successfully"
}
```

On a new site with no service pages and no organizations, `services` and `organizations` are empty arrays with status 200, not a 404. `users` still has its 12 months (the one sign-up below is the admin's own account):

```json
{
  "data": {
    "users": [
      { "month": "January", "users": 0 },
      { "month": "February", "users": 0 },
      { "month": "March", "users": 0 },
      { "month": "April", "users": 0 },
      { "month": "May", "users": 0 },
      { "month": "June", "users": 0 },
      { "month": "July", "users": 0 },
      { "month": "August", "users": 0 },
      { "month": "September", "users": 0 },
      { "month": "October", "users": 0 },
      { "month": "November", "users": 0 },
      { "month": "December", "users": 1 }
    ],
    "services": [],
    "organizations": []
  },
  "message": "Data Founded Successfully"
}
```

`message` is always the English text `Data Founded Successfully`, whatever `Accept-Language` says. Do not show it.

### `data.users`: sign-ups per month, this year

Always 12 items, January first and December last.

| Key | Type | Meaning |
| --- | --- | --- |
| `month` | string | The month's name in the language of the request (`lang/*/dashboard.php`). |
| `users` | integer | Rows in `users` whose `created_at` falls in that month of the current year. Same rows as `usersCount`: all roles and statuses, no organizations. Months with no sign-ups, including months still to come, are `0`. |

| # | `en` | `ar` |
| --- | --- | --- |
| 1 | `January` | `يناير` |
| 2 | `February` | `فبراير` |
| 3 | `March` | `مارس` |
| 4 | `April` | `أبريل` |
| 5 | `May` | `مايو` |
| 6 | `June` | `يونيو` |
| 7 | `July` | `يوليو` |
| 8 | `August` | `أغسطس` |
| 9 | `September` | `سبتمبر` |
| 10 | `October` | `أكتوبر` |
| 11 | `November` | `نوفمبر` |
| 12 | `December` | `ديسمبر` |

"This year" and the months are in Oman time (`config/app.php`, `'booking_timezone' => 'Asia/Muscat'`, UTC+4). A sign-up at 21:00 UTC on 31 March counts in April, and one at 21:00 UTC on 31 December counts in January of the next year.

### `data.services`: paid orders per service

One item per row in `service_pages`, active or not, sorted by `usage` from highest to lowest. Services with the same `usage` come in no fixed order. An empty array when there are no service pages.

| Key | Type | Meaning |
| --- | --- | --- |
| `id` | integer | The service page's id. Unique: use it as the chart key. |
| `slug` | string | The service page's full `slug`. |
| `service` | string | A short axis label: the `slug` cut to its first 10 characters with `...` added when it is longer (`Str::limit($slug, 10)`). A slug of 10 characters or fewer comes whole. |
| `usage` | integer | The page's `orders_count`: the number of its orders that were paid. It goes up by one each time a service order is paid, by direct payment or after a deal (`ProcessServicePayment`, `ProcessServiceDealPayment`). All time, not this year only. |

Two slugs that share their first 10 characters get the same `service` label. With the seeded pages, `web-development` and `web-development-v2` both read `web-develo...`. Tell them apart by `id`, or show `slug` (or your own shortening of it) in tooltips.

### `data.organizations`: organizations per city

One item per Omani city that has at least one organization, then one "unknown city" item when some organizations have no city. Cities with none are left out, so the array can be empty. The values add up to `organizationsCount` (when both answers were cached at the same time, see [Caching](#caching)).

| Key | Type | Meaning |
| --- | --- | --- |
| `name` | string | The city's name in the language of the request: one of the 18 names below, or `Unknown city` (`ar`: `مدينة غير محددة`) for the last item. |
| `value` | integer | Organizations whose stored `city` is this city, any status. For the unknown-city item, organizations with no city. |
| `color` | string | The city's own hex color from the table below. It does not change when other cities gain or lose organizations. The unknown-city item is always `#9CA3AF`. |

How the city is set: when an organization saves its `location`, the API stores in `organizations.city` the nearest of 18 city centres to `location.coordinates` (`Organization::booted`, `OmanCities::nearestTo`). An organization with no coordinates has no city and is counted in the unknown-city item.

The city items follow this fixed order, not the count, and the unknown-city item is always last:

| # | `en` | `ar` | `color` |
| --- | --- | --- | --- |
| 1 | `Muscat` | `مسقط` | `#FF5733` |
| 2 | `Salalah` | `صلالة` | `#33C1FF` |
| 3 | `Sohar` | `صحار` | `#8D33FF` |
| 4 | `Nizwa` | `نزوى` | `#33FF8A` |
| 5 | `Sur` | `صور` | `#FF33A8` |
| 6 | `Ibri` | `عبري` | `#FFC133` |
| 7 | `Barka` | `بركاء` | `#1F77B4` |
| 8 | `Rustaq` | `الرستاق` | `#2CA02C` |
| 9 | `Khasab` | `خصب` | `#D62728` |
| 10 | `Al Buraimi` | `البريمي` | `#9467BD` |
| 11 | `Bidbid` | `بدبد` | `#8C564B` |
| 12 | `Adam` | `آدم` | `#17BECF` |
| 13 | `Haima` | `هيما` | `#BCBD22` |
| 14 | `Masirah` | `مصيرة` | `#E377C2` |
| 15 | `Jalan Bani Bu Ali` | `جعلان بني بو علي` | `#005F73` |
| 16 | `Shinas` | `شناص` | `#CA6702` |
| 17 | `Liwa` | `لوى` | `#3A0CA3` |
| 18 | `Mahdah` | `محضة` | `#6A994E` |
| last | `Unknown city` | `مدينة غير محددة` | `#9CA3AF` |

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
- Send `Accept-Language: ar` or `Accept-Language: en` with the charts request, matching the interface. Set it yourself: a browser that sends its own value, such as `ar-OM,ar;q=0.9`, does not match. Without `ar` or `en` the names come in the server's default language, `APP_LOCALE`, which is `en` in `.env.example`. Refetch the charts when the admin switches language.
- Only the organizations chart carries colors, and each city keeps its own. Pick your own colors for the other two charts.
- The services chart carries slugs, not service titles. Key the bars by `id`; `service` is a ready-made short label that can repeat. To show titles, match `id` against the service list in [services.md](services.md).
- Show the error cases as for any admin screen: sign-in on 401, an "admins only" page on 403, a wait from `Retry-After` on 429, and a retry button on 500.
- The old URLs `/api/dashboard-main-page-stats` and `/api/charts-data` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Dashboard page reachable only for accounts with `role` `admin` or `super_admin`; handles 401, 403, 429 and 500
- [ ] Six total cards from `/api/dashboard/stats`, one per key
- [ ] Sign-ups bar or line chart from `data.users` (12 months, January to December)
- [ ] Services bar chart from `data.services`, keyed by `id`, in the order given, with the full `slug` in tooltips
- [ ] Organizations pie or donut chart from `data.organizations`, using each item's `color`, including the last "unknown city" item
- [ ] Empty states for an empty `services` or `organizations` array
- [ ] `Accept-Language` sent with the charts request, matching the interface; charts refetched when the language changes
- [ ] No refresh more often than every 5 minutes
