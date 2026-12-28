# Marketing: frontend integration plan

Promoters and their referral codes, referral visits, promoter reports, coupons (check, distribute, admin screens), newsletters, and the commission ratios.

- Routes: `routes/api/marketing.php`
- Controllers: `App\Http\Controllers\Marketing\PromoterController`, `PromoterTrackingController`, `PromotionActivityController`, `PromoterRatioController`, `CouponController`, `NewsletterController`
- Requests: `app/Http/Requests/Marketing/`
- Services: `app/Services/Marketing/`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

Newsletter sign-up, confirmation and the member list are in the Content plan (`routes/api/content.php`, `MemberController`). Sending `ref_code` at sign-up and checkout is described here in [The referral flow](#the-referral-flow); the full sign-up and checkout bodies are in the Users, Organizations and Billing plans.

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| POST | `/api/promotion-activities` | Public | `promoter-visits` |
| POST | `/api/promoters/track-visit` | Signed in | `promoter-visits` |
| POST | `/api/promoters/check-code` | Signed in | none |
| GET | `/api/promoters/{accountId}` | Signed in (own profile, or admin) | none |
| GET | `/api/promoters/me/activities` | Signed in | none |
| GET | `/api/coupons/account` | Signed in (own coupons, or admin) | none |
| POST | `/api/coupons/check` | Signed in | none |
| POST | `/api/coupons/distribute` | Signed in (organizations only) | none |
| GET | `/api/coupons/{coupon}` | Signed in (accounts it was given to, or admin) | none |
| GET | `/api/dashboard/promoters` | Admin | `admin` |
| GET | `/api/dashboard/promoters/search` | Admin | `admin` |
| POST | `/api/dashboard/promoters` | Admin | `admin` |
| PUT | `/api/dashboard/promoters/{promoter}` | Admin | `admin` |
| DELETE | `/api/dashboard/promoters/{promoter}` | Admin | `admin` |
| GET | `/api/dashboard/promoters/top` | Admin | `admin` |
| GET | `/api/dashboard/promoters/activities` | Admin | `admin` |
| GET | `/api/dashboard/promoters/activities-by-type` | Admin | `admin` |
| GET | `/api/dashboard/promoters/top-buyers` | Admin | `admin` |
| GET | `/api/dashboard/promoter-ratios` | Admin | `admin` |
| PUT | `/api/dashboard/promoter-ratios` | Admin | `admin` |
| GET | `/api/dashboard/coupons` | Admin | `admin` |
| GET | `/api/dashboard/coupons/active` | Admin | `admin` |
| POST | `/api/dashboard/coupons` | Admin | `admin` |
| POST | `/api/dashboard/coupons/send` | Admin | `admin` |
| PUT | `/api/dashboard/coupons/{coupon}` | Admin | `admin` |
| DELETE | `/api/dashboard/coupons/{coupon}` | Admin | `admin` |
| GET | `/api/dashboard/newsletters` | Admin | `admin` |
| POST | `/api/dashboard/newsletters` | Admin | `admin` |
| GET | `/api/dashboard/newsletters/{newsletter}` | Admin | `admin` |
| PUT | `/api/dashboard/newsletters/{newsletter}` | Admin | `admin` |
| DELETE | `/api/dashboard/newsletters/{newsletter}` | Admin | `admin` |
| POST | `/api/dashboard/newsletters/{newsletter}/send` | Admin | `admin` |

All admin routes live under `/api/dashboard/...`. No route in this domain uses `cache.public`.

Rate limits (`App\Providers\AppServiceProvider::configureRateLimiting`):

| Name | Limit |
| --- | --- |
| `promoter-visits` | 10 a minute per visitor address, and 500 a day per `ref_code` value (lower-cased) |
| `admin` | 300 a minute per admin (see [conventions.md](conventions.md#access-levels-used-in-the-plans)) |

A visitor address is the IPv4 address, or the /64 network of an IPv6 address (`App\Support\Http\VisitorAddress`). Both visit routes share the `promoter-visits` counters, because the limits are keyed by address and code, not by route.

These answers are the same on every route here, so the error tables below leave them out:

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | Any route but `POST /api/promotion-activities`, without a valid token |
| 403 | `{"message": "Access denied. Admins only."}` | A `/api/dashboard/...` route called by anyone but an admin, whatever id is in the URL |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Over the `admin` limit on a `/api/dashboard/...` route |

Two ids are easy to mix up:

- `{accountId}`, `promoter_id`, `account_id`: the id of the user or organization that promotes. Always paired with a type (`user` or `organization`), because a user and an organization with the same id can each have a promoter profile.
- `{promoter}` in the dashboard update and delete routes: the `id` of the promoter row itself.

## Validation shape for this domain

Every Marketing Form Request extends `App\Http\Requests\BaseFormRequest`, so a failed rule answers `422` with one message per field: `{"errors": {"field": "message"}}`. See [conventions.md](conventions.md#422-validation-from-a-baseformrequest).

One exception: `POST /api/dashboard/coupons/send` with neither `users` nor `organizations` answers Laravel's default shape, because that check runs in the service after validation (see [Send a coupon to accounts](#post-apidashboardcouponssend)).

Laravel's default validation messages follow `Accept-Language`, and so do the coupon messages of the coupon controller and services (`lang/en/coupons.php`, `lang/ar/coupons.php`); without the header they use `APP_LOCALE`, English by default (see [conventions.md](conventions.md#base-url-and-headers)). The custom messages of the coupon create and update requests, and the promoter, visit and newsletter messages, are fixed English texts and do not follow it. Each error table quotes the English text as the code has it, and the Arabic one where it follows the header.

---

## The promoter record

A promoter profile belongs to one user or one organization. The same row is returned in several places: in `data.promoter` of `GET /api/auth/me` (the Auth plan points here), in `GET /api/promoters/{accountId}` and in the admin lists. `POST /api/promoters/check-code` returns only two of its fields.

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | The promoter row id. Used only by the dashboard update and delete routes |
| `promoter_id` | integer | The account id of the user or organization |
| `promoter_type` | string | `user` or `organization` |
| `discount_percentage` | string (decimal, 2 places) | Discount a buyer gets at checkout with this code, for example `"5.00"` |
| `referral_code` | string | Unique |
| `status` | string | `active` or `disabled` |
| `total_visits` | integer | Visits counted by both visit routes (`POST /api/promotion-activities` and `POST /api/promoters/track-visit`) |
| `total_signups` | integer | Every referred sign-up, verified or not |
| `total_purchases` | integer | Paid purchases only |
| `total_purchases_services` | integer | No code in the API changes it; it stays `0`. It may be removed after the owner decides on the unused fields |
| `total_earnings` | string (decimal, 2 places) | Sum of `commission_amount` over the promoter's active activities: verified sign-ups and paid purchases |
| `created_at`, `updated_at` | string (ISO 8601) | |

Where the route loads the account (`withAccount`), the row also holds `promoter`: the account, with the same keys for both types:

```json
"promoter": {
  "id": 42,
  "name": "Mariam Al Hinai",
  "email": "mariam.alhinai@example.com",
  "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
  "phone": "+96891234567",
  "role": "user"
}
```

For an organization, `name` is its `title`, `image` its `logo`, `phone` its `phone_number`, and there is no `role`.

In `GET /api/auth/me`, the row has no nested `promoter`. For an `active` promoter, `total_signups`, `total_purchases` and `total_earnings` are recounted from the activity log before the answer (`PromoterStatsService::refresh`), with the rules in the table above; `is_promoter` is `true` only then. A `disabled` promoter's row is returned as stored, with `is_promoter: false`.

```json
"promoter": {
  "id": 7,
  "promoter_id": 42,
  "promoter_type": "user",
  "discount_percentage": "5.00",
  "referral_code": "MARIAM5",
  "status": "active",
  "total_visits": 31,
  "total_signups": 4,
  "total_purchases": 2,
  "total_purchases_services": 0,
  "total_earnings": "6.00",
  "created_at": "2026-11-10T08:00:00.000000Z",
  "updated_at": "2026-12-23T09:15:02.000000Z"
}
```

## The activity record

Every visit, sign-up and purchase brought in by a code is one row in `promotion_activities`. The admin lists return these rows. A promoter gets fewer fields, see [the promoter's own view](#the-promoters-own-view).

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | |
| `promoter_type`, `promoter_id` | string, integer | The promoting account |
| `activity_type` | string | `visit`, `signup` or `purchase` |
| `metadata` | object or null | Depends on how the row was made, see below |
| `is_active` | `0` or `1` | A sign-up becomes `1` when the new member verifies their email. A purchase becomes `1` when the payment is confirmed. A visit from `POST /api/promotion-activities` is `1` at once; one from `track-visit` stays `0` |
| `member_id`, `member_type` | integer, string, or null | The account that signed up or bought. `null` for visits |
| `ip_address` | string or null | |
| `country`, `device_type` | string or null | |
| `ref_code` | string or null | |
| `commission_amount` | string (decimal) or null | `null` on a visit from `track-visit` and on a purchase not yet paid. A sign-up holds its amount from the start, but it counts in `total_earnings` only once `is_active` is `1` |
| `activity_at` | string (ISO 8601) | |
| `created_at`, `updated_at` | string (ISO 8601) | |

`metadata` shapes:

- Visit from `POST /api/promotion-activities`: `ip_address`, `country`, `device_type`, `ref_code`, `activity_type`, `browser`.
- Visit from `POST /api/promoters/track-visit`: `url` (the `Referer` header) and `user_agent`.
- Sign-up: `user_id` (the new account's id) and `account_type`.
- Purchase: `data_type`, `items`, `country`, `device_type`, `total_invoice`, `before_discount`, `discount`, `invoice_id` (the invoice number) and `service_order_id`. `items` is the buyer's cart: a list of cards for `cards`, one object for the other types. For a booking it holds the organization, the time and the buyer's `notes`.

```json
{
  "id": 318,
  "promoter_type": "user",
  "promoter_id": 42,
  "activity_type": "signup",
  "metadata": { "user_id": 77, "account_type": "user" },
  "is_active": 1,
  "member_id": 77,
  "member_type": "user",
  "ip_address": "203.0.113.25",
  "country": null,
  "device_type": "mobile",
  "ref_code": "MARIAM5",
  "commission_amount": "1.00",
  "activity_at": "2026-12-21T14:02:10.000000Z",
  "created_at": "2026-12-21T14:02:10.000000Z",
  "updated_at": "2026-12-21T14:30:45.000000Z"
}
```

### The promoter's own view

`GET /api/promoters/me/activities`, and `GET /api/promoters/{accountId}?activities=1` for anyone but an admin, return only: `id`, `activity_type`, `ref_code`, `country`, `device_type`, `commission_amount`, `is_active`, `activity_at` and `created_at`, as above, plus:

| Field | Type | Notes |
| --- | --- | --- |
| `data_type` | string or null | What was bought: `cards`, `book`, `service` or `deal_service`. `null` for visits and sign-ups |
| `total_invoice` | string (decimal) or null | The amount the buyer paid, such as `"7.000"`. `null` for visits and sign-ups |

Who visited, signed up or bought is not in it (`OwnPromotionActivityResource`).

---

## The referral flow

```text
Promoter shares a frontend link that carries their code
  → visitor lands: record one visit
      guest:     POST /api/promotion-activities {ref_code, activity_type: "visit", ...}
      signed in: POST /api/promoters/track-visit {ref_code}
  → frontend keeps the code (for example in localStorage)
  → sign-up:   send ref_code with POST /api/users or POST /api/organizations/sign-up
  → checkout:  send ref_code with POST /api/payment/create-session
```

1. The link format is the frontend's choice. The API never builds a referral link; it only receives `ref_code`.
2. Record the visit once, when the page with the code first loads. Both routes add one to the promoter's `total_visits`. The same visitor address counts once in two days: `POST /api/promotion-activities` answers `403 IP already exists` for a repeat, `track-visit` answers `200` and does not count it. Treat both as done. Both routes answer `403` for a disabled promoter.
3. Keep the code until sign-up or checkout. A signed-in visitor can check it with `POST /api/promoters/check-code` and see `discount_percentage`; there is no public check route.
4. Sign-up: send `ref_code` (and `device_type`, if you have it) in the sign-up body of a user or an organization. For an `active` promoter, the API logs a `signup` activity with the current `signup_ratio` as `commission_amount` and adds one to `total_signups`. The activity turns `is_active: 1` when the new member verifies their email, and only then counts in `total_earnings`. An unknown code, or the code of a disabled promoter, is ignored; the sign-up goes through.
5. Checkout: send `ref_code` in `POST /api/payment/create-session`. For an `active` promoter, the buyer gets `discount_percentage` off the subtotal and a `purchase` activity is logged. When the payment is confirmed and the order is delivered, the activity turns `is_active: 1` and gets `purchase_ratio` as `commission_amount`. An invoice that ends as `refund_due` or `needs_review` (Billing plan) earns nothing. A promoter's own code gives them no discount and no commission. A code with `discount_percentage` 100 brings the total to 0, and checkout then answers 422 on `data_type` (`There is nothing to pay for.`). For an after-deal service order, send `ref_code` in the checkout call itself: a code that an admin put on the order's invoice gives no discount. In checkout, `ref_code` must exist in `promoters.referral_code`, or the request answers 422.

Visits earn no commission. Commissions are amounts stored on activities and summed into `total_earnings`; the Marketing code does not credit a wallet.

---

## POST /api/promotion-activities

Logs a visit through a referral code. Public: call it for a guest.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `ref_code` | string | required, max 255 | |
| `activity_type` | string | required, in: `visit` | Sign-ups and purchases are logged by the server, never here |
| `country` | string | optional, max 100 | Defaults to `بلد غير محدد` ("unknown country") in `metadata` |
| `device_type` | string | optional, max 100 | Defaults to `غير محدد` ("unknown") in `metadata` |
| `browser` | string | optional, max 100 | Stored in `metadata` only |

```http
POST /api/promotion-activities
Accept: application/json
Content-Type: application/json

{
  "ref_code": "MARIAM5",
  "activity_type": "visit",
  "country": "Oman",
  "device_type": "mobile",
  "browser": "Safari"
}
```

### 201 Created

The new activity, as saved. `commission_amount` is always `0`; any `commission_amount` in the body is ignored.

```json
{
  "data": {
    "promoter_id": 42,
    "promoter_type": "user",
    "ip_address": "203.0.113.25",
    "commission_amount": 0,
    "is_active": true,
    "activity_at": "2026-12-23T10:12:44.000000Z",
    "ref_code": "MARIAM5",
    "activity_type": "visit",
    "country": "Oman",
    "device_type": "mobile",
    "metadata": {
      "ip_address": "203.0.113.25",
      "country": "Oman",
      "device_type": "mobile",
      "ref_code": "MARIAM5",
      "activity_type": "visit",
      "browser": "Safari"
    },
    "updated_at": "2026-12-23T10:12:44.000000Z",
    "created_at": "2026-12-23T10:12:44.000000Z",
    "id": 319
  },
  "message": "Data Founded Successfully"
}
```

`country` and `device_type` appear at the top level only when sent. The visit adds one to the promoter's `total_visits`.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"ref_code": "The ref code field is required."}}` | No `ref_code` |
| 422 | `{"errors": {"activity_type": "The selected activity type is invalid."}}` | `activity_type` is not `visit` |
| 404 | `{"message": "Promoter not found"}` | No promoter has this code |
| 403 | `{"message": "Promoter is disabled"}` | The promoter's `status` is `disabled` |
| 403 | `{"message": "IP already exists"}` | This visitor address already has an activity for this promoter in the last two days |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | `promoter-visits` limit |

---

## POST /api/promoters/track-visit

Logs a visit for a signed-in visitor and adds one to the promoter's `total_visits`.

| Field | Type | Rules |
| --- | --- | --- |
| `ref_code` | string | required, must exist in `promoters.referral_code` |

```http
POST /api/promoters/track-visit
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "ref_code": "MARIAM5" }
```

The API reads the `Referer` and `User-Agent` headers the browser sends and stores them in `metadata`; `device_type` is worked out from the user agent (`mobile`, `tablet`, `desktop` or `unknown`).

### 200 OK

The same answer whether the visit was counted or was a repeat within two days:

```json
{ "data": { "message": "Visit tracked" }, "message": "Data Founded Successfully" }
```

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"ref_code": "The selected ref code is invalid."}}` | Unknown code |
| 422 | `{"errors": {"ref_code": "The ref code field is required."}}` | No `ref_code` |
| 403 | `{"message": "Promoter is disabled."}` | The promoter's `status` is `disabled`. The visit is not counted |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | `promoter-visits` limit |

---

## POST /api/promoters/check-code

Checks that a code belongs to an active promoter and returns the code and the discount it gives.

| Field | Type | Rules |
| --- | --- | --- |
| `ref_code` | string | required, must exist in `promoters.referral_code` |

```http
POST /api/promoters/check-code
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "ref_code": "MARIAM5" }
```

### 200 OK

```json
{
  "data": {
    "referral_code": "MARIAM5",
    "discount_percentage": "5.00"
  },
  "message": "Data Founded Successfully"
}
```

Use `discount_percentage` to show the buyer their discount. The promoter's account and totals are not in this answer.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"ref_code": "The selected ref code is invalid."}}` | Unknown code |
| 422 | `{"errors": {"ref_code": "The ref code field is required."}}` | No `ref_code` |
| 403 | `{"message": "Promoter is disabled."}` | The promoter's `status` is `disabled` |

---

## GET /api/promoters/{accountId}

Shows an account's promoter profile, optionally with a page of its activities. For the promoter's own page ("my referrals"), or an admin.

| Query / path | Type | Rules | Notes |
| --- | --- | --- | --- |
| `{accountId}` | integer | digits only | The user or organization id |
| `type` | string | required, in: `user`, `organization` | |
| `activities` | boolean | optional | `1` or `0` (`true`/`false` as text fail the rule). Adds a page of 10 activities |

```http
GET /api/promoters/42?type=user&activities=1&page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

```json
{
  "data": {
    "promoter": {
      "id": 7,
      "promoter_id": 42,
      "promoter_type": "user",
      "discount_percentage": "5.00",
      "referral_code": "MARIAM5",
      "status": "active",
      "total_visits": 31,
      "total_signups": 4,
      "total_purchases": 2,
      "total_purchases_services": 0,
      "total_earnings": "6.00",
      "created_at": "2026-11-10T08:00:00.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "promoter": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "email": "mariam.alhinai@example.com",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
        "phone": "+96891234567",
        "role": "user"
      }
    },
    "activities": {
      "data": [
        {
          "id": 318,
          "activity_type": "signup",
          "ref_code": "MARIAM5",
          "country": null,
          "device_type": "mobile",
          "commission_amount": "1.00",
          "is_active": 1,
          "activity_at": "2026-12-21T14:02:10.000000Z",
          "created_at": "2026-12-21T14:02:10.000000Z",
          "data_type": null,
          "total_invoice": null
        }
      ],
      "last_page": 4,
      "total": 37,
      "per_page": 10
    }
  },
  "message": "Data Founded Successfully"
}
```

This is what the promoter gets. For an admin, each activity is the full record of [the activity record](#the-activity-record). Without `activities`, `data` holds only `promoter`. The activities page uses `?page=N` and has no set order; `GET /api/promoters/me/activities` gives the same rows newest first. The totals here are the stored ones; `/api/auth/me` recounts them first.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"type": "The type field is required."}}` | No `type`. Another value answers `The selected type is invalid.` |
| 422 | `{"errors": {"activities": "The activities field must be true or false."}}` | `activities` is not `1` or `0` |
| 403 | `{"message": "You can only view your own promoter profile."}` | Not this account and not an admin |
| 404 | `{"message": "No query results for model [App\\Models\\Promoter]."}` | The account has no promoter profile |

---

## GET /api/promoters/me/activities

The signed-in account's own activities, newest first, 15 a page. No query besides `page`.

```http
GET /api/promoters/me/activities?page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

```json
{
  "data": [
    {
      "id": 319,
      "activity_type": "visit",
      "ref_code": "MARIAM5",
      "country": null,
      "device_type": "mobile",
      "commission_amount": null,
      "is_active": 0,
      "activity_at": "2026-12-23T08:41:00.000000Z",
      "created_at": "2026-12-23T08:41:00.000000Z",
      "data_type": null,
      "total_invoice": null
    }
  ],
  "pagination": {
    "total": 37,
    "per_page": 15,
    "current_page": 1,
    "last_page": 3,
    "next_page_url": "https://api.example.com/api/promoters/me/activities?page=2",
    "prev_page_url": null
  },
  "message": ""
}
```

A promoter with no activities gets `200` with `"data": []`. A disabled promoter can still read theirs.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "Promoter profile not found."}` | The account is not a promoter |

---

## Coupons

A coupon has a `type` that says who may use it, and a `benefit_type` that says what it gives.

| `type` | Who may use it |
| --- | --- |
| `user` | A user the coupon was given to, by an admin or by an organization |
| `general` | A user it was given to, or an organization it was given to |
| `organization` | An organization it was given to, or a user that organization passed it on to |

| `benefit_type` | What `POST /api/coupons/check` does |
| --- | --- |
| `free_card` | Issues the card in `card_id` to the account and answers `201`. Any card on sale may be chosen: an active card in an active card category |
| `percentage`, `fixed` | Records one use and answers `200` with the coupon. The API does not apply `discount_value` to any order or checkout; the frontend shows it |

An `organization` coupon that an admin gives straight to a user shows in that user's list, but `POST /api/coupons/check` refuses it with 403, because no organization passed it on. Give `organization` coupons to organizations only.

Both `benefit_type` rows may change after the owner decides which card a free-card coupon may give and how percentage and fixed coupons are applied.

Limits, all checked when the coupon is used:

- `usage_limit` on the coupon: total uses by everyone.
- `usage_limit` on the account's link (set by "send" or "distribute"): uses by that user.
- `usage_limit` on an organization's link: uses by the organization and by every user it passed the coupon to.

### The coupon record

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | |
| `title`, `description` | string | |
| `image` | string or null | Full URL |
| `code` | string | Unique |
| `type` | string | `user`, `organization` or `general` |
| `benefit_type` | string | `percentage`, `fixed` or `free_card` |
| `discount_value` | string (decimal, 2 places) or null | |
| `start_date`, `end_date` | string or null | `"2026-12-01 00:00:00"` format, in UTC. A coupon stops working at `end_date` itself, so one saved with the date alone ends as that day begins (see [create](#post-apidashboardcoupons)) |
| `usage_limit` | integer or null | |
| `status` | string | `active`, `inactive` or `expired` |
| `category_id` | integer | |
| `created_at`, `updated_at` | string (ISO 8601) | |

---

## GET /api/coupons/account

The active coupons given to one account, each with how many times that account used it. For the account itself or an admin.

| Query | Type | Rules |
| --- | --- | --- |
| `id` | integer | required |
| `type` | string | required, in: `user`, `organization` |

```http
GET /api/coupons/account?type=user&id=42
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

```json
{
  "data": [
    {
      "id": 5,
      "title": "Winter check-up",
      "description": "A free basic card for the winter season.",
      "image": "https://api.example.com/images/coupons/winter_6769b2e4a1c3f.png",
      "code": "WINTER26",
      "type": "user",
      "benefit_type": "free_card",
      "discount_value": null,
      "start_date": "2026-12-01 00:00:00",
      "end_date": "2027-02-28 23:59:59",
      "usage_limit": 100,
      "status": "active",
      "category_id": 3,
      "created_at": "2026-11-28T10:00:00.000000Z",
      "updated_at": "2026-11-28T10:00:00.000000Z",
      "usage_count": 0
    }
  ],
  "message": "Data Founded Successfully"
}
```

Only `status: active` coupons are listed; their dates and limits are not checked here, so compare `end_date` with the current time before you offer one. The list is not paginated.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"id": "The id field is required."}}` | No `id` |
| 422 | `{"errors": {"type": "The selected type is invalid."}}` | `type` is not `user` or `organization` |
| 403 | `{"message": "You can only view your own coupons."}` (`يمكنك عرض كوبوناتك فقط.`) | Not this account and not an admin |
| 404 | `{}` | The account has no active coupons. Show an empty state. This may change to `200` with `[]` after the owner decides |

---

## POST /api/coupons/check

Checks a code and uses it at once. There is no dry run: a successful call counts one use. Call it only when the person confirms.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `code` | string | required, max 50 | |
| `card_id` | integer | optional, must exist in `cards.id` | Required in practice for a `free_card` coupon: the card to issue. It must be on sale (active, in an active card category) |

For a free-card coupon:

```http
POST /api/coupons/check
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "code": "WINTER26", "card_id": 12 }
```

For a percentage or fixed coupon:

```http
POST /api/coupons/check
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "code": "SAVE10" }
```

### 201 Created, free card

The card is issued to the signed-in account (user or organization) at once, valid for the card's duration in months (12 when it has none). The answer does not hold the card; read the account's cards again to show it (Cards plan).

```json
{ "data": [], "message": "Code is valid and applied" }
```

With `Accept-Language: ar` the message of both success answers is `تم تطبيق الكوبون بنجاح`.

### 200 OK, percentage or fixed

```json
{
  "data": {
    "id": 9,
    "title": "Ten off",
    "description": "10 OMR off a service booking.",
    "image": null,
    "code": "SAVE10",
    "type": "general",
    "benefit_type": "fixed",
    "discount_value": "10.00",
    "start_date": "2026-12-01 00:00:00",
    "end_date": "2026-12-31 23:59:59",
    "usage_limit": null,
    "status": "active",
    "category_id": 3,
    "created_at": "2026-11-30T12:00:00.000000Z",
    "updated_at": "2026-11-30T12:00:00.000000Z"
  },
  "message": "Code is valid and applied"
}
```

### Errors

The refusals follow `Accept-Language`. Show `message` as it comes, and branch on the status, not on the text. A refused call uses nothing up.

| Status | Body (English) | Arabic `message` | When |
| --- | --- | --- | --- |
| 422 | `{"errors": {"code": "The code field is required."}}` | Laravel's Arabic text | No `code` |
| 422 | `{"errors": {"card_id": "The selected card id is invalid."}}` | Laravel's Arabic text | No card has this `card_id` |
| 404 | `{"message": "Coupon code is invalid."}` | `رمز الكوبون غير صحيح.` | No coupon has this code |
| 403 | `{"message": "You are not allowed to use this coupon."}` | `غير مصرح لك باستخدام هذا الكوبون` | The user was not given this coupon (or an organization tried a `user` coupon) |
| 403 | `{"message": "This organization is not allowed to use this coupon."}` | `هذه المنظمة غير مصرح لها باستخدام هذا الكوبون` | The organization was not given this coupon |
| 400 | `{"message": "This coupon is not active."}` | `هذا الكوبون غير مفعل` | `status` is not `active` |
| 400 | `{"message": "This coupon is not valid yet."}` | `لم يبدأ تاريخ صلاحية هذا الكوبون بعد` | Before `start_date` |
| 400 | `{"message": "This coupon has expired."}` | `انتهت صلاحية هذا الكوبون` | After `end_date` |
| 400 | `{"message": "This coupon has reached its usage limit."}` | `تجاوز هذا الكوبون الحد الأقصى للاستخدام` | The coupon's total `usage_limit` is used up |
| 400 | `{"message": "This organization has reached its usage limit for this coupon."}` | `تم الوصول إلى الحد الأقصى لاستخدام الكوبون لهذه المنظمة` | The organization's limit is used up |
| 400 | `{"message": "You have used this coupon as many times as you may."}` | `لقد استخدمت هذا الكوبون الحد الأقصى المسموح لك` | This user's own limit is used up |
| 400 | `{"message": "Choose the free card."}` | `بيانات البطاقة مطلوبة` | A `free_card` coupon without `card_id` |
| 400 | `{"message": "This card is not available."}` | `هذه البطاقة غير متاحة` | A `free_card` coupon whose `card_id` is a card that is not on sale |

---

## POST /api/coupons/distribute

An organization passes one of its coupons to a user. Any signed-in account can call it; only an organization that was given the coupon succeeds.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `coupon_id` | integer | required, must exist in `coupons.id` | |
| `user_id` | integer | required, must exist in `users.id` | |
| `usage_limit` | integer | optional, min 1 | The user's own limit. Defaults to the coupon's `usage_limit` |

```http
POST /api/coupons/distribute
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "coupon_id": 5, "user_id": 42, "usage_limit": 2 }
```

### 200 OK

```json
{ "data": [], "message": "Coupon distributed successfully to the user." }
```

The messages follow `Accept-Language` (Arabic: `تم توزيع الكوبون على المستخدم بنجاح.`). The user's link to the coupon is created or replaced: it now points to this organization, and the user's use count starts again at 0. The user's uses count against the organization's limit.

| Status | Body (English) | Arabic `message` | When |
| --- | --- | --- | --- |
| 422 | `{"errors": {"user_id": "The selected user id is invalid."}}` | Laravel's Arabic text | No user has this id. An unknown `coupon_id` answers `The selected coupon id is invalid.` |
| 422 | `{"errors": {"usage_limit": "The usage limit must be at least 1."}}` | Laravel's Arabic text | `usage_limit` below 1 |
| 403 | `{"message": "Only organizations can distribute coupons."}` | `يمكن للمنظمات فقط توزيع الكوبونات.` | A user token |
| 403 | `{"message": "You do not have this coupon to distribute."}` | `ليس لديك هذا الكوبون لتوزيعه.` | The organization was not given this coupon |

---

## GET /api/coupons/{coupon}

One coupon with its category and sub-categories. Only an admin, or an account the coupon was given to, can read it: a user with a link to it (from an admin or from an organization) or an organization that holds it. Admins also get the accounts it was given to.

```http
GET /api/coupons/5
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK, admin

```json
{
  "data": {
    "id": 5,
    "title": "Winter check-up",
    "description": "A free basic card for the winter season.",
    "image": "https://api.example.com/images/coupons/winter_6769b2e4a1c3f.png",
    "code": "WINTER26",
    "type": "user",
    "benefit_type": "free_card",
    "discount_value": null,
    "start_date": "2026-12-01 00:00:00",
    "end_date": "2027-02-28 23:59:59",
    "usage_limit": 100,
    "status": "active",
    "category_id": 3,
    "created_at": "2026-11-28T10:00:00.000000Z",
    "updated_at": "2026-11-28T10:00:00.000000Z",
    "sub_categories": [
      {
        "id": 14,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "FaTooth",
        "image": "https://api.example.com/images/subcategories/dental_6769a1f2c3a35.png",
        "is_active": 1,
        "parent_id": 3,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "coupon_id": 5, "subcategory_id": 14 }
      }
    ],
    "category": {
      "id": 3,
      "title_en": "Health",
      "title_ar": "صحة",
      "bg_color": "#E0F2FE",
      "icon_name": "FaHeartbeat",
      "image": "https://api.example.com/images/categories/health_6769a1f2c3a10.png",
      "is_active": 1,
      "created_at": "2026-09-01T08:00:00.000000Z",
      "updated_at": "2026-09-01T08:00:00.000000Z"
    },
    "users": [
      {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
        "email": "mariam.alhinai@example.com",
        "pivot": { "coupon_id": 5, "user_id": 42, "created_at": "2026-12-01T09:00:00.000000Z", "updated_at": "2026-12-01T09:00:00.000000Z" }
      }
    ],
    "organizations": [
      {
        "id": 7,
        "title": "Al Noor Clinic",
        "logo": "https://api.example.com/images/organizations/alnoor_6760c1d2e3f4a.png",
        "email": "info@alnoor.example.com",
        "pivot": { "coupon_id": 5, "organization_id": 7, "created_at": "2026-12-01T09:00:00.000000Z", "updated_at": "2026-12-01T09:00:00.000000Z" }
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

### 200 OK, an account it was given to

The same without `users` and `organizations`:

```json
{
  "data": {
    "id": 5,
    "title": "Winter check-up",
    "description": "A free basic card for the winter season.",
    "image": "https://api.example.com/images/coupons/winter_6769b2e4a1c3f.png",
    "code": "WINTER26",
    "type": "user",
    "benefit_type": "free_card",
    "discount_value": null,
    "start_date": "2026-12-01 00:00:00",
    "end_date": "2027-02-28 23:59:59",
    "usage_limit": 100,
    "status": "active",
    "category_id": 3,
    "created_at": "2026-11-28T10:00:00.000000Z",
    "updated_at": "2026-11-28T10:00:00.000000Z",
    "sub_categories": [
      {
        "id": 14,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "FaTooth",
        "image": "https://api.example.com/images/subcategories/dental_6769a1f2c3a35.png",
        "is_active": 1,
        "parent_id": 3,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "coupon_id": 5, "subcategory_id": 14 }
      }
    ],
    "category": {
      "id": 3,
      "title_en": "Health",
      "title_ar": "صحة",
      "bg_color": "#E0F2FE",
      "icon_name": "FaHeartbeat",
      "image": "https://api.example.com/images/categories/health_6769a1f2c3a10.png",
      "is_active": 1,
      "created_at": "2026-09-01T08:00:00.000000Z",
      "updated_at": "2026-09-01T08:00:00.000000Z"
    }
  },
  "message": "Data Founded Successfully"
}
```

### Errors

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "You can only view your own coupons."}` (`يمكنك عرض كوبوناتك فقط.`) | Not an admin, and the coupon was not given to this account |
| 404 | `{"message": "No query results for model [App\\Models\\Coupon] 999"}` | No coupon with this id |

---

## Admin: promoters

### GET /api/dashboard/promoters

All promoters, user and organization, 15 a page, each with its account in `promoter`. A promoter whose account was deleted is left out. `promoter.role` is the user's role (`user`, `admin` or `super_admin`) and is missing for an organization. The rows have no set order. No query besides `page`.

```http
GET /api/dashboard/promoters?page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": [
    {
      "id": 7,
      "promoter_id": 42,
      "promoter_type": "user",
      "discount_percentage": "5.00",
      "referral_code": "MARIAM5",
      "status": "active",
      "total_visits": 31,
      "total_signups": 4,
      "total_purchases": 2,
      "total_purchases_services": 0,
      "total_earnings": "6.00",
      "created_at": "2026-11-10T08:00:00.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "promoter": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "email": "mariam.alhinai@example.com",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
        "phone": "+96891234567",
        "role": "user"
      }
    }
  ],
  "pagination": { "total": 23, "per_page": 15, "current_page": 1, "last_page": 2, "next_page_url": "https://api.example.com/api/dashboard/promoters?page=2", "prev_page_url": null },
  "message": ""
}
```

`404 {}` when there are none. A page past the last one answers `200` with `"data": []`. The totals are the stored ones: `total_purchases` and `total_earnings` are recounted only when the promoter reads `GET /api/auth/me`.

### GET /api/dashboard/promoters/search

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | required, max 255 | Matches the referral code, or the account's name, email or phone. Arabic letter variants match each other |
| `page` | integer | optional | |

```http
GET /api/dashboard/promoters/search?query=noor&page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK, 15 a page, user and organization promoters, in no set order. This one is an organization, so its `promoter` has no `role`:

```json
{
  "data": [
    {
      "id": 12,
      "promoter_id": 7,
      "promoter_type": "organization",
      "discount_percentage": "5.00",
      "referral_code": "ALNOOR",
      "status": "active",
      "total_visits": 0,
      "total_signups": 0,
      "total_purchases": 0,
      "total_purchases_services": 0,
      "total_earnings": "0.00",
      "created_at": "2026-12-23T10:30:00.000000Z",
      "updated_at": "2026-12-23T10:30:00.000000Z",
      "promoter": {
        "id": 7,
        "name": "Al Noor Clinic",
        "email": "info@alnoor.example.com",
        "image": "https://api.example.com/images/organizations/alnoor_6760c1d2e3f4a.png",
        "phone": "+96824567890"
      }
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 15,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

Unlike the list, a search that matches the referral code also returns a promoter whose account was deleted, with `"promoter": null`. Handle that row.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"query": "The query field is required."}}` | No `query` |
| 404 | `{}` | Nothing matches |

### POST /api/dashboard/promoters

Gives a user or an organization a promoter profile. To pick a user, use `GET /api/dashboard/users/options?for_promoters=1` (Users plan), which lists only users with the role `user` who are not promoters yet. To pick an organization, use `GET /api/dashboard/organizations/options` (Organizations plan); it does not leave out promoters, so handle the 409 below.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `promoter_type` | string | required, in: `user`, `organization` | |
| `promoter_id` | integer | required | The account id. The account must exist |
| `referral_code` | string | required, max 255, unique among promoters | |
| `discount_percentage` | number | required, numeric, at most 2 decimal places, between 0 and 100 | A number or a numeric string: `5`, `7.5` and `"7.50"` all work. Stored with 2 decimals |
| `status` | string | required, in: `active`, `disabled` | |

```http
POST /api/dashboard/promoters
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "promoter_type": "organization",
  "promoter_id": 7,
  "referral_code": "ALNOOR",
  "discount_percentage": 5,
  "status": "active"
}
```

201 Created. The profile is nested twice, under `data.data`:

```json
{
  "data": {
    "message": "Promoter added successfully.",
    "data": {
      "promoter_type": "organization",
      "promoter_id": 7,
      "referral_code": "ALNOOR",
      "discount_percentage": 5,
      "status": "active",
      "updated_at": "2026-12-23T10:30:00.000000Z",
      "created_at": "2026-12-23T10:30:00.000000Z",
      "id": 12
    }
  },
  "message": "Data Founded Successfully"
}
```

The fields come back as sent (`5` here); later reads give `"5.00"`. The totals are not in this answer; they start at 0.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"promoter_type": "The selected promoter type is invalid."}}` | `promoter_type` is not `user` or `organization`. A bad `status` answers `The selected status is invalid.` |
| 422 | `{"errors": {"promoter_id": "The promoter id field is required."}}` | No `promoter_id`. Every other field left out answers the same way |
| 422 | `{"errors": {"referral_code": "The referral code has already been taken."}}` | `referral_code` already belongs to another promoter |
| 422 | `{"errors": {"discount_percentage": "The discount percentage must be between 0 and 100."}}` | Below 0 or above 100. More than 2 decimal places fails too |
| 404 | `{"message": "No query results for model [App\\Models\\Organization] 999"}` | No account of that type has this `promoter_id` (`App\\Models\\User` for a user) |
| 409 | `{"message": "This account already has a promoter profile."}` | The account is already a promoter |

### PUT /api/dashboard/promoters/{promoter}

`{promoter}` is the promoter row `id`. All fields optional.

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | in: `active`, `disabled` |
| `discount_percentage` | number | numeric, at most 2 decimal places, between 0 and 100 |
| `referral_code` | string | max 255, unique among promoters; sending this promoter's own code back is fine |

```http
PUT /api/dashboard/promoters/7
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "status": "disabled" }
```

200 OK, the whole updated row under `data.data`, without the account. The fields you sent come back as you sent them (`"discount_percentage": 7.5`, not `"7.50"`):

```json
{
  "data": {
    "message": "Promoter updated successfully.",
    "data": {
      "id": 7,
      "promoter_id": 42,
      "promoter_type": "user",
      "discount_percentage": "5.00",
      "referral_code": "MARIAM5",
      "status": "disabled",
      "total_visits": 31,
      "total_signups": 4,
      "total_purchases": 2,
      "total_purchases_services": 0,
      "total_earnings": "6.00",
      "created_at": "2026-11-10T08:00:00.000000Z",
      "updated_at": "2026-12-23T10:35:00.000000Z"
    }
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"referral_code": "The referral code has already been taken."}}` | Another promoter has this code |
| 422 | `{"errors": {"discount_percentage": "The discount percentage must be between 0 and 100."}}` | Below 0 or above 100 |
| 422 | `{"errors": {"status": "The selected status is invalid."}}` | `status` is not `active` or `disabled` |
| 404 | `{"message": "No query results for model [App\\Models\\Promoter] 999"}` | No promoter row has this id |

A disabled code gets no checkout discount, no purchase commission and no sign-up credit, and `check-code`, `promotion-activities` and `track-visit` refuse it.

### DELETE /api/dashboard/promoters/{promoter}

Deletes the profile, all its activities and its referral rows. There is no undo; to stop a code and keep its history, set `status` to `disabled` instead.

```http
DELETE /api/dashboard/promoters/7
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "data": "Promoter deleted successfully.", "message": "Data Founded Successfully" }
```

An unknown `{promoter}` answers `404 {"message": "No query results for model [App\\Models\\Promoter] 999"}`.

---

## Admin: promoter reports

### GET /api/dashboard/promoters/activities

One promoter's activities, newest first, 15 a page. Each activity also has `member`: the account that signed up, for `signup` rows, or `null`.

| Query | Type | Rules |
| --- | --- | --- |
| `account_type` | string | required, in: `user`, `organization` |
| `account_id` | integer | required |
| `page` | integer | optional, min 1 |

```http
GET /api/dashboard/promoters/activities?account_type=user&account_id=42&page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": [
    {
      "id": 318,
      "promoter_type": "user",
      "promoter_id": 42,
      "activity_type": "signup",
      "metadata": { "user_id": 77, "account_type": "user" },
      "is_active": 1,
      "member_id": 77,
      "member_type": "user",
      "ip_address": "203.0.113.25",
      "country": null,
      "device_type": "mobile",
      "ref_code": "MARIAM5",
      "commission_amount": "1.00",
      "activity_at": "2026-12-21T14:02:10.000000Z",
      "created_at": "2026-12-21T14:02:10.000000Z",
      "updated_at": "2026-12-21T14:30:45.000000Z",
      "member": {
        "id": 77,
        "name": "Salim Al Busaidi",
        "email": "salim.busaidi@example.com",
        "image": null,
        "phone": "+96899887766"
      }
    }
  ],
  "pagination": { "total": 37, "per_page": 15, "current_page": 1, "last_page": 3, "next_page_url": "https://api.example.com/api/dashboard/promoters/activities?page=2", "prev_page_url": null },
  "message": ""
}
```

For an organization member, `name` is its title, `image` its logo and `phone` its phone number. On a `purchase` row `member` is `null` here, though `member_id` and `member_type` are set; the next report gives the buyer. A promoter with no activities gets `200` with `"data": []`. `next_page_url` and `prev_page_url` carry only `page`, not `account_type` and `account_id`, so build the next request yourself.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"account_id": "The account id field is required."}}` | No `account_id` |
| 422 | `{"errors": {"account_type": "The selected account type is invalid."}}` | `account_type` is not `user` or `organization` |
| 404 | `{"message": "Promoter profile not found."}` | The account is not a promoter |

### GET /api/dashboard/promoters/activities-by-type

One promoter's activities of one type, 15 a page, each with its `member`. The rows have no set order.

| Query | Type | Rules |
| --- | --- | --- |
| `promoter_id` | integer | required, must exist in `promoters.promoter_id` |
| `promoter_type` | string | required, in: `user`, `organization` |
| `activity_type` | string | required, in: `signup`, `purchase`, `visit` |
| `page` | integer | optional |

```http
GET /api/dashboard/promoters/activities-by-type?promoter_type=user&promoter_id=42&activity_type=purchase&page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK. Here a paid card purchase:

```json
{
  "data": [
    {
      "id": 322,
      "promoter_type": "user",
      "promoter_id": 42,
      "activity_type": "purchase",
      "metadata": {
        "data_type": "cards",
        "items": [{ "id": 12, "title": "Gold card", "price": "20.00", "quantity": 1, "duration": "12" }],
        "country": "Oman",
        "device_type": "mobile",
        "total_invoice": "19.000",
        "before_discount": "20.000",
        "discount": "1.000",
        "invoice_id": "7d0f3c1e-5b1a-4a57-9d0e-2f4b8c6a1e93",
        "service_order_id": null
      },
      "is_active": 1,
      "member_id": 77,
      "member_type": "user",
      "ip_address": null,
      "country": "Oman",
      "device_type": "mobile",
      "ref_code": "MARIAM5",
      "commission_amount": "1.00",
      "activity_at": "2026-12-20T16:05:00.000000Z",
      "created_at": "2026-12-20T16:01:30.000000Z",
      "updated_at": "2026-12-20T16:05:00.000000Z",
      "member": {
        "id": 77,
        "name": "Salim Al Busaidi",
        "email": "salim.busaidi@example.com",
        "image": null,
        "role": "user"
      }
    }
  ],
  "pagination": {
    "total": 2,
    "per_page": 15,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

- `member` is `{id, name, email, image, role}` for a user and `{id, name, email, image}` for an organization. There is no `phone` here. It is `null` on a visit, and when the member's account was deleted.
- A purchase not yet paid is listed too, with `is_active: 0` and `commission_amount: null`.
- Page links carry only `page`; add the other three queries yourself.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"promoter_id": "The selected promoter id is invalid."}}` | No promoter has this account id |
| 422 | `{"errors": {"activity_type": "The selected activity type is invalid."}}` | `activity_type` is not one of the three |
| 404 | `{}` | No activity of this type |

### GET /api/dashboard/promoters/top

The five promoters with the highest sum of commissions from paid purchases. Purchases not yet paid are left out. No query.

```http
GET /api/dashboard/promoters/top
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": {
    "data": [
      {
        "id": 42,
        "name": "Mariam Al Hinai",
        "sales": "2.00",
        "avatar": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
        "trend": ["1.00", "1.00"]
      }
    ],
    "total": 23
  },
  "message": "Data Founded Successfully"
}
```

- `id` is the promoter's account id. `sales` is the sum of purchase commissions, not sales value.
- `avatar` is `/defaults/male-noimage.jpg` (a path, not a URL) when the account has no image. `name` is `null` when the account was deleted.
- `trend` lists each paid purchase's commission, oldest payment first; use it for a sparkline.
- `total` counts all promoters.
- With no paid purchase yet, the inner `data` is `[]`, still with 200.
- The row does not say whether the promoter is a user or an organization, so `id` alone is not enough to link to a profile.

### GET /api/dashboard/promoters/top-buyers

The five members whose paid purchases earned one promoter the most commission. Purchases not yet paid are left out.

| Query | Type | Rules |
| --- | --- | --- |
| `promoter_id` | integer | required (the account id) |
| `promoter_type` | string | required, in: `user`, `organization` |

```http
GET /api/dashboard/promoters/top-buyers?promoter_type=user&promoter_id=42
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": [
    {
      "member_id": 77,
      "member_type": "user",
      "member": {
        "id": 77,
        "name": "Salim Al Busaidi",
        "email": "salim.busaidi@example.com",
        "image": null,
        "phone": "+96899887766"
      },
      "purchases": 2,
      "total_commission": 2,
      "last_purchase_at": "2026-12-20T16:05:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

`purchases` counts the member's paid purchases. `total_commission` is the sum of the commissions they earned the promoter, as a number, not what the member paid. `member` is `null` when that account was deleted. An empty list answers `200` with `"data": []`, also for an account that is not a promoter.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"promoter_id": "The promoter id field is required."}}` | No `promoter_id` |
| 422 | `{"errors": {"promoter_type": "The selected promoter type is invalid."}}` | `promoter_type` is not `user` or `organization` |

---

## Admin: commission ratios

One settings row holds the amount stored as `commission_amount` on new activities.

| Field | Used for |
| --- | --- |
| `signup_ratio` | Each referred sign-up (user or organization), earned once the member verifies their email |
| `purchase_ratio` | Each paid purchase: cards, services and service deals |
| `visit_ratio` | Not used: visits earn nothing |
| `service_ratio` | Not used: service purchases use `purchase_ratio` |

The two unused ratios may be removed after the owner decides. Changing a ratio does not change commissions already stored. A sign-up takes the ratio in force when it is logged; a purchase takes the one in force when its payment is confirmed. Without the settings row, commissions are recorded as 0 and an error is logged.

### GET /api/dashboard/promoter-ratios

```http
GET /api/dashboard/promoter-ratios
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": {
    "id": 1,
    "visit_ratio": "1.00",
    "signup_ratio": "1.00",
    "purchase_ratio": "1.00",
    "service_ratio": "1.00",
    "created_at": "2026-08-26T02:08:14.000000Z",
    "updated_at": "2026-12-23T10:40:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

`404 {"message": "No query results for model [App\\Models\\PromoterRatio] 1"}` when the settings row has not been seeded.

### PUT /api/dashboard/promoter-ratios

| Field | Type | Rules |
| --- | --- | --- |
| `signup_ratio` | number | optional, numeric, min 0 |
| `purchase_ratio` | number | optional, numeric, min 0 |
| `visit_ratio` | number | optional, numeric, min 0 |
| `service_ratio` | number | optional, numeric, min 0 |

```http
PUT /api/dashboard/promoter-ratios
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "signup_ratio": 4 }
```

200 OK with the whole row. The fields you sent come back as you sent them (`4`); the others keep the `"1.00"` format. Read the row again if you need one format.

```json
{
  "data": {
    "id": 1,
    "visit_ratio": "1.00",
    "signup_ratio": 4,
    "purchase_ratio": "1.00",
    "service_ratio": "1.00",
    "created_at": "2026-08-26T02:08:14.000000Z",
    "updated_at": "2026-12-23T10:42:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"signup_ratio": "The signup ratio must be at least 0."}}` | A negative value |
| 422 | `{"errors": {"signup_ratio": "The signup ratio must be a number."}}` | Not a number, or an empty field |
| 404 | `{"message": "No query results for model [App\\Models\\PromoterRatio] 1"}` | The settings row has not been seeded |

---

## Admin: coupons

### GET /api/dashboard/coupons

Newest first, 12 a page, each with `category` and `sub_categories_count`.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional, max 255 | Matches code, title and description; Arabic letter variants match |
| `type` | string | optional, in: `user`, `organization`, `general` | |
| `benefit_type` | string | optional, in: `percentage`, `fixed`, `free_card` | |
| `status` | string | optional, in: `active`, `inactive`, `expired` | |
| `category_id` | string | optional, max 255 | One id, or several separated by commas: `3,5` |
| `dateFrom`, `dateTo` | date | optional | Keeps coupons whose `start_date` or `end_date` falls in the range. A coupon that starts before the range and ends after it is left out. With one of the two, keeps coupons that start or end on that side of it |
| `page` | integer | optional | |

```http
GET /api/dashboard/coupons?status=active&benefit_type=fixed&category_id=3,5&page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": [
    {
      "id": 9,
      "title": "Ten off",
      "description": "10 OMR off a service booking.",
      "image": null,
      "code": "SAVE10",
      "type": "general",
      "benefit_type": "fixed",
      "discount_value": "10.00",
      "start_date": "2026-12-01 00:00:00",
      "end_date": "2026-12-31 23:59:59",
      "usage_limit": null,
      "status": "active",
      "category_id": 3,
      "created_at": "2026-11-30T12:00:00.000000Z",
      "updated_at": "2026-11-30T12:00:00.000000Z",
      "sub_categories_count": 2,
      "category": {
        "id": 3,
        "title_en": "Health",
        "title_ar": "صحة",
        "bg_color": "#E0F2FE",
        "icon_name": "FaHeartbeat",
        "image": "https://api.example.com/images/categories/health_6769a1f2c3a10.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z"
      }
    }
  ],
  "pagination": { "total": 14, "per_page": 12, "current_page": 1, "last_page": 2, "next_page_url": "https://api.example.com/api/dashboard/coupons?page=2", "prev_page_url": null },
  "message": ""
}
```

`next_page_url` does not keep the filters; add them yourself. The list also reads `benefitType` as an older name of `benefit_type`; send `benefit_type`.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"status": "The selected status is invalid."}}` | A filter value is not in its list |
| 422 | `{"errors": {"dateFrom": "The date from is not a valid date."}}` | A bad date |
| 404 | `{}` | Nothing matches, or a page past the last one |

### GET /api/dashboard/coupons/active

Coupons with `status: active` that have started and not yet ended at the moment of the call, each with `category`. Not paginated, in no set order.

| Query | Type | Rules |
| --- | --- | --- |
| `query` | string | optional, max 255 (plain match on code, title and description) |

```http
GET /api/dashboard/coupons/active?query=winter
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": [
    {
      "id": 5,
      "title": "Winter check-up",
      "description": "A free basic card for the winter season.",
      "image": "https://api.example.com/images/coupons/winter_6769b2e4a1c3f.png",
      "code": "WINTER26",
      "type": "user",
      "benefit_type": "free_card",
      "discount_value": null,
      "start_date": "2026-12-01 00:00:00",
      "end_date": "2027-02-28 23:59:59",
      "usage_limit": 100,
      "status": "active",
      "category_id": 3,
      "created_at": "2026-11-28T10:00:00.000000Z",
      "updated_at": "2026-11-28T10:00:00.000000Z",
      "category": {
        "id": 3,
        "title_en": "Health",
        "title_ar": "صحة",
        "bg_color": "#E0F2FE",
        "icon_name": "FaHeartbeat",
        "image": "https://api.example.com/images/categories/health_6769a1f2c3a10.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z"
      }
    }
  ],
  "message": "Data Founded Successfully"
}
```

An empty result is `200` with `"data": []`. `422 {"errors": {"query": "The query may not be greater than 255 characters."}}` for a longer `query`.

### POST /api/dashboard/coupons

Creates a coupon. Send `multipart/form-data` when it has an image; then send the arrays as JSON strings.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `code` | string | required, max 50, unique | |
| `title` | string | required, max 255 | |
| `description` | string | required | |
| `image` | file | optional, image: jpg, jpeg, png or webp, max 5120 KB (5 MB) | A text value, such as an image URL, answers 422 |
| `type` | string | required, in: `user`, `organization`, `general` | |
| `benefit_type` | string | required, in: `percentage`, `fixed`, `free_card` | |
| `discount_value` | number | optional, numeric, min 0 | Not required by the API even for `percentage` and `fixed`; require it in the form |
| `start_date` | date | required, on or before `end_date` | |
| `end_date` | date | required, on or after `start_date` | Send the time too, `2027-02-28 23:59:59`. A date alone is saved as `00:00:00`, so the coupon would not work on its last day. Both dates are read as UTC, 4 hours behind Oman, so the end of a day in Oman is `19:59:59`. Send this format, not `toISOString()`: a value ending in `Z` passes the rule, but it goes to MySQL as sent and MySQL can refuse it with a 500 |
| `category_id` | integer | required, must exist in `categories.id` | |
| `usage_limit` | integer | optional, min 1 | Total uses by everyone |
| `status` | string | required, in: `active`, `inactive`, `expired` | |
| `sub_categories` | array of integers | optional, each must exist in `sub_categories.id` | Array or JSON string |
| `users` | array of `{id}` | optional, each `id` must exist in `users.id` | Array or JSON string. Gives the coupon to these users |
| `organizations` | array of `{id}` | optional, each `id` must exist in `organizations.id` | Array or JSON string. Gives the coupon to these organizations |

```http
POST /api/dashboard/coupons
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

code=WINTER26
title=Winter check-up
description=A free basic card for the winter season.
type=user
benefit_type=free_card
start_date=2026-12-01 00:00:00
end_date=2027-02-28 23:59:59
category_id=3
usage_limit=100
status=active
sub_categories=[14,15]
users=[{"id":42},{"id":77}]
image=(file winter.png)
```

201 Created with the coupon. This answer holds only the fields you sent, as you sent them: without a file there is no `image` key, and here there is no `discount_value`. `sub_categories`, `users` and `organizations` are saved but not in it. Read `GET /api/coupons/{coupon}` for the full row. Links made here have no per-account limit; use [send](#post-apidashboardcouponssend) to set one.

```json
{
  "data": {
    "code": "WINTER26",
    "title": "Winter check-up",
    "description": "A free basic card for the winter season.",
    "type": "user",
    "benefit_type": "free_card",
    "start_date": "2026-12-01 00:00:00",
    "end_date": "2027-02-28 23:59:59",
    "category_id": "3",
    "usage_limit": "100",
    "status": "active",
    "updated_at": "2026-12-23T10:50:00.000000Z",
    "created_at": "2026-12-23T10:50:00.000000Z",
    "id": 5,
    "image": "https://api.example.com/images/coupons/winter_6769b2e4a1c3f.png"
  },
  "message": "Data Founded Successfully"
}
```

Multipart values come back as strings (`"3"`); a JSON body keeps its types.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"code": "This coupon code is already taken."}}` | Duplicate code |
| 422 | `{"errors": {"code": "Coupon code is required."}}` | Missing code |
| 422 | `{"errors": {"category_id": "The category id field is required."}}` | A missing field with no message of its own: `type`, `benefit_type`, `start_date`, `end_date`, `category_id`, `status` |
| 422 | `{"errors": {"title": "Coupon title is required."}}` | Missing title |
| 422 | `{"errors": {"description": "Coupon description is required."}}` | Missing description |
| 422 | `{"errors": {"type": "Coupon type must be either user or organization , general"}}` | Bad `type` |
| 422 | `{"errors": {"benefit_type": "Benefit type must be one of: percentage, fixed, free_card."}}` | Bad `benefit_type` |
| 422 | `{"errors": {"discount_value": "Discount value must be numeric."}}` | Not a number |
| 422 | `{"errors": {"start_date": "Start date must be before or equal to end date."}}` | Dates reversed (`end_date` gets its own message too) |
| 422 | `{"errors": {"category_id": "Selected category does not exist."}}` | Unknown category |
| 422 | `{"errors": {"status": "Status must be active, inactive, or expired."}}` | Bad `status` |
| 422 | `{"errors": {"image": "The image must be an image."}}` | Not an image (svg counts as not an image). Another image type, such as gif, answers `The image must be a file of type: jpg, jpeg, png, webp.`; over 5 MB answers `The image may not be greater than 5120 kilobytes.` |
| 422 | `{"errors": {"users.0.id": "The selected users.0.id is invalid."}}` | An unknown user. The same shape for `organizations.0.id`; an unknown sub-category answers on `sub_categories.0` |

### POST /api/dashboard/coupons/send

Gives a coupon to users and organizations, with a per-account limit.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `coupon_id` | integer | required, must exist in `coupons.id` | |
| `users` | array of `{id}` | optional, each `id` must exist in `users.id` | Array or JSON string |
| `organizations` | array of `{id}` | optional, each `id` must exist in `organizations.id` | Array or JSON string |
| `usage_limit` | integer | optional, min 1 | Each account's limit. Defaults to the coupon's `usage_limit` |

```http
POST /api/dashboard/coupons/send
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "coupon_id": 5,
  "users": [{ "id": 42 }, { "id": 77 }],
  "organizations": [{ "id": 7 }],
  "usage_limit": 2
}
```

200 OK:

```json
{ "data": [], "message": "Coupon successfully assigned." }
```

The messages follow `Accept-Language` (Arabic: `تم إرسال الكوبون بنجاح.`). Sending again to an account updates its link: the new limit applies and its use count starts again at 0. A user who got the coupon from an organization stays linked to it, so their uses still count against that organization's limit. No email or notification goes out; tell the accounts some other way if needed.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"coupon_id": "The selected coupon id is invalid."}}` | No coupon has this id (BaseFormRequest shape) |
| 422 | `{"errors": {"users.0.id": "The selected users.0.id is invalid."}}` | An unknown user, or `organizations.0.id` for an unknown organization (BaseFormRequest shape) |
| 422 | `{"message": "At least one user or organization must be selected.", "errors": {"targets": ["At least one user or organization must be selected."]}}` | Neither `users` nor `organizations` given (Laravel default shape). Arabic: `يجب اختيار مستخدم أو منظمة واحدة على الأقل.` |

### PUT /api/dashboard/coupons/{coupon}

All fields optional. Send `POST` with `_method=PUT` in multipart form data when it has a new image (see [conventions.md](conventions.md#files)).

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `code` | string | max 50, unique except this coupon | Sending the current code back is fine |
| `title` | string | max 255 | |
| `description` | string | | |
| `image` | file | image: jpg, jpeg, png or webp, max 5120 KB (5 MB) | Replaces the old file. Leave it out to keep the current image: its URL sent back as text answers 422, and `null` changes nothing, so an image cannot be removed |
| `type` | string | in: `user`, `organization`, `general` | |
| `benefit_type` | string | in: `percentage`, `fixed`, `free_card` | |
| `discount_value` | number | numeric, min 0 | |
| `start_date` | date | on or before `end_date` | Either date can be sent alone: it is then checked against the other, saved date |
| `end_date` | date | on or after `start_date` | |
| `category_id` | integer | integer, must exist in `categories.id`; may not be `null` | `null` answers `422 {"errors": {"category_id": "The category id field is required."}}` |
| `usage_limit` | integer | min 1 | |
| `status` | string | in: `active`, `inactive`, `expired` | |
| `sub_categories` | array of integers | each must exist in `sub_categories.id` | Replaces the list when it is not empty. An empty list leaves it as it is |

The accounts a coupon was given to cannot be changed here; use send. No route takes a coupon back from an account; set `status` to `inactive` to stop it for everyone.

```http
PUT /api/dashboard/coupons/5
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "title": "Winter check-up",
  "end_date": "2027-03-31 23:59:59",
  "sub_categories": [14]
}
```

With a new image:

```http
POST /api/dashboard/coupons/5
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

_method=PUT
sub_categories=[14]
image=(file winter-2.png)
```

200 OK with the stored coupon and its `sub_categories`, without `category`. This is the answer to the first request:

```json
{
  "data": {
    "id": 5,
    "title": "Winter check-up",
    "description": "A free basic card for the winter season.",
    "image": "https://api.example.com/images/coupons/winter_6769b2e4a1c3f.png",
    "code": "WINTER26",
    "type": "user",
    "benefit_type": "free_card",
    "discount_value": null,
    "start_date": "2026-12-01 00:00:00",
    "end_date": "2027-03-31 23:59:59",
    "usage_limit": 100,
    "status": "active",
    "category_id": 3,
    "created_at": "2026-11-28T10:00:00.000000Z",
    "updated_at": "2026-12-23T11:05:00.000000Z",
    "sub_categories": [
      {
        "id": 14,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "FaTooth",
        "image": "https://api.example.com/images/subcategories/dental_6769a1f2c3a35.png",
        "is_active": 1,
        "parent_id": 3,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "coupon_id": 5, "subcategory_id": 14 }
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"code": "This coupon code is already taken."}}` | Another coupon has this code |
| 422 | `{"errors": {"type": "Coupon type must be either user, organization, or general."}}` | Bad `type` |
| 422 | `{"errors": {"end_date": "End date must be after or equal to start date."}}` | Before the sent or saved `start_date`. A late `start_date` answers `Start date must be before or equal to end date.` |
| 422 | `{"errors": {"title": "The title must be a string."}}` | `title` sent empty or `null` |
| 422 | the other messages as in create | The same rules |
| 404 | `{"message": "No query results for model [App\\Models\\Coupon] 999"}` | No coupon has this id |

### DELETE /api/dashboard/coupons/{coupon}

Deletes the coupon, its image, its links to accounts and sub-categories, and its use records. Cards already issued with it stay.

```http
DELETE /api/dashboard/coupons/5
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "success": true, "message": "Coupon deleted successfully." }
```

The message follows `Accept-Language` (Arabic: `تم حذف الكوبون بنجاح.`). An unknown coupon answers `404 {"message": "No query results for model [App\\Models\\Coupon] 999"}`.

---

## Admin: newsletters

A newsletter has a subject, an intro and up to three sections, each with a title, a text and an image. It goes only to newsletter members who confirmed their address. Members sign up through `POST /api/members` (Content plan); `GET /api/dashboard/members/emails` lists the confirmed addresses, which is the list to send to.

### The newsletter record

| Field | Type |
| --- | --- |
| `id` | integer |
| `subject` | string |
| `content` | string or null |
| `section_1_title`, `section_2_title`, `section_3_title` | string or null |
| `section_1_description`, `section_2_description`, `section_3_description` | string or null |
| `section_1_image`, `section_2_image`, `section_3_image` | string (full URL) or null |
| `created_at`, `updated_at` | string (ISO 8601) |

### GET /api/dashboard/newsletters

All newsletters, newest first. Not paginated. With none, `200` with `"data": []`.

```http
GET /api/dashboard/newsletters
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": [
    {
      "id": 4,
      "subject": "December news",
      "content": "Here is what is new this month.",
      "section_1_title": "New clinics",
      "section_1_description": "Three clinics joined in Muscat.",
      "section_1_image": "https://api.example.com/images/newsletters/clinics_6769c3a1b2d4e.jpg",
      "section_2_title": null,
      "section_2_description": null,
      "section_2_image": null,
      "section_3_title": null,
      "section_3_description": null,
      "section_3_image": null,
      "created_at": "2026-12-20T09:00:00.000000Z",
      "updated_at": "2026-12-20T09:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

### POST /api/dashboard/newsletters

Send `multipart/form-data` when it has images.

| Field | Type | Rules |
| --- | --- | --- |
| `subject` | string | required, max 255 |
| `content` | string | optional |
| `section_1_title`, `section_2_title`, `section_3_title` | string | optional, max 255 |
| `section_1_description`, `section_2_description`, `section_3_description` | string | optional |
| `section_1_image`, `section_2_image`, `section_3_image` | file | optional, image: jpg, jpeg, png or webp, max 5120 KB (5 MB) |

```http
POST /api/dashboard/newsletters
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

subject=December news
content=Here is what is new this month.
section_1_title=New clinics
section_1_description=Three clinics joined in Muscat.
section_1_image=(file clinics.jpg)
```

201 Created. This answer holds only the fields you sent, image fields as full URLs; later reads hold every field, `null` when empty.

```json
{
  "data": {
    "subject": "December news",
    "content": "Here is what is new this month.",
    "section_1_title": "New clinics",
    "section_1_description": "Three clinics joined in Muscat.",
    "updated_at": "2026-12-20T09:00:00.000000Z",
    "created_at": "2026-12-20T09:00:00.000000Z",
    "id": 4,
    "section_1_image": "https://api.example.com/images/newsletters/clinics_6769c3a1b2d4e.jpg"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"subject": "The subject field is required."}}` | No subject |
| 422 | `{"errors": {"section_1_title": "The section 1 title may not be greater than 255 characters."}}` | A title or the subject is too long |
| 422 | `{"errors": {"section_1_image": "The section 1 image must be a file of type: jpg, jpeg, png, webp."}}` | Another image type. A file that is not an image, or a text value, answers `The section 1 image must be an image.`; over 5 MB answers `The section 1 image may not be greater than 5120 kilobytes.` |

### GET /api/dashboard/newsletters/{newsletter}

```http
GET /api/dashboard/newsletters/4
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": {
    "id": 4,
    "subject": "December news",
    "content": "Here is what is new this month.",
    "section_1_title": "New clinics",
    "section_1_description": "Three clinics joined in Muscat.",
    "section_1_image": "https://api.example.com/images/newsletters/clinics_6769c3a1b2d4e.jpg",
    "section_2_title": null,
    "section_2_description": null,
    "section_2_image": null,
    "section_3_title": null,
    "section_3_description": null,
    "section_3_image": null,
    "created_at": "2026-12-20T09:00:00.000000Z",
    "updated_at": "2026-12-20T09:00:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

An unknown id answers `404 {"message": "No query results for model [App\\Models\\Newsletter] 999"}`.

### PUT /api/dashboard/newsletters/{newsletter}

Same fields as create, all optional; `subject`, when sent, may not be empty. Send `POST` with `_method=PUT` in multipart form data for new images. A new image replaces the old file. A text field sent as `null` is cleared. An image cannot be removed: `null` changes nothing, and its URL sent back as text answers 422, so leave out the image fields you do not change.

```http
PUT /api/dashboard/newsletters/4
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "subject": "December news from Aram",
  "section_1_description": "Four clinics joined in Muscat."
}
```

With a new image:

```http
POST /api/dashboard/newsletters/4
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

_method=PUT
section_2_title=New offers
section_2_image=(file offers.png)
```

200 OK with the whole newsletter. This is the answer to the first request:

```json
{
  "data": {
    "id": 4,
    "subject": "December news from Aram",
    "content": "Here is what is new this month.",
    "section_1_title": "New clinics",
    "section_1_description": "Four clinics joined in Muscat.",
    "section_1_image": "https://api.example.com/images/newsletters/clinics_6769c3a1b2d4e.jpg",
    "section_2_title": null,
    "section_2_description": null,
    "section_2_image": null,
    "section_3_title": null,
    "section_3_description": null,
    "section_3_image": null,
    "created_at": "2026-12-20T09:00:00.000000Z",
    "updated_at": "2026-12-21T07:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"subject": "The subject field is required."}}` | `subject` sent empty |
| 422 | the title and image messages as in create | The same rules |
| 404 | `{"message": "No query results for model [App\\Models\\Newsletter] 999"}` | No newsletter has this id |

### DELETE /api/dashboard/newsletters/{newsletter}

Deletes the newsletter and its section images.

```http
DELETE /api/dashboard/newsletters/4
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "data": null, "message": "Data Founded Successfully" }
```

An unknown id answers `404 {"message": "No query results for model [App\\Models\\Newsletter] 999"}`.

### POST /api/dashboard/newsletters/{newsletter}/send

Emails the newsletter to the given addresses that belong to confirmed members. Each email carries the member's own unsubscribe link.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `emails` | array of strings | required, at least 1 item, each a valid email | Array or JSON string. Duplicates are sent once |

```http
POST /api/dashboard/newsletters/4/send
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "emails": ["a.alharthy@example.com", "s.albalushi@example.com", "not.a.member@example.com"] }
```

200 OK:

```json
{ "message": "Newsletter sent successfully", "sent": 2, "skipped": 1 }
```

- `sent` counts addresses of confirmed members; `skipped` counts the rest (unknown or unconfirmed). Show both.
- When no address belongs to a confirmed member, the answer is still 200, with `"sent": 0`.
- The API keeps no record of who got a newsletter, and a second call sends it again. Disable the button while a call runs, and ask before sending twice.
- The emails are queued, so they leave when the queue worker runs, not during the request.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"emails": "The emails field is required."}}` | No list, or an empty one |
| 422 | `{"errors": {"emails.2": "The emails.2 must be a valid email address."}}` | An item is not an email |
| 404 | `{"message": "No query results for model [App\\Models\\Newsletter] 999"}` | No newsletter has this id |

---

## Frontend notes

- Ids: `GET /api/promoters/{accountId}` and the report queries take the account id plus a type. The dashboard update and delete routes take the promoter row `id`. Keep both in the admin table.
- Read `GET /api/auth/me` for the signed-in promoter's own card: `is_promoter`, `data.promoter.referral_code` and the recounted totals. Build the share link from `referral_code`.
- Record a referral visit once per landing. Use `POST /api/promotion-activities` for guests and `POST /api/promoters/track-visit` for signed-in visitors. Ignore `403` (`IP already exists` or a disabled promoter) and `429`: the visit is already counted, the code earns nothing, or the visitor is over the limit, and none of these should block the page.
- Keep the code and send it as `ref_code` at sign-up and at checkout. At checkout, drop it if the API answers 422 on `ref_code`.
- `POST /api/coupons/check` uses the coupon. Ask the person to confirm before you call it, and for a `free_card` coupon let them pick the card first and send `card_id`.
- Coupon messages follow `Accept-Language`; send the header so the person gets their language, and branch on the status, not on the text.
- Coupon images and newsletter section images take jpg, jpeg, png or webp up to 5 MB. Check type and size in the form before upload.
- Several lists answer `404 {}` when they are empty (`noContentResponse`): `GET /api/coupons/account`, `GET /api/dashboard/coupons`, `GET /api/dashboard/promoters`, `GET /api/dashboard/promoters/search`, `GET /api/dashboard/promoters/activities-by-type`. Show an empty state for these, not an error. This may change to `200` with an empty list after the owner decides, so treat both as empty.
- Paged answers in this domain build `next_page_url` and `prev_page_url` with `page` only. Search and filter queries (`query`, `status`, `account_id` and so on) are not in them; add them yourself.
- `discount_percentage` on promoter create and update is a number from 0 to 100 with at most 2 decimals; a plain `5` works. A taken `referral_code` answers 422 on that field.
- The promoter totals count paid purchases only, and `total_earnings` counts sign-ups only once the member verified their email. The top promoters and top buyers reports count paid purchases only.
- Coupon form: send `end_date` with a time, or the coupon ends as its last day begins. Convert both dates from Oman time to UTC and send them as `YYYY-MM-DD HH:MM:SS`: a last day of 28 February in Oman is `2027-02-28 19:59:59`.
- Edit forms: never send a saved image URL back in an image field. Send the field only when the person picked a new file.
- Decimal fields (`discount_percentage`, `total_earnings`, `commission_amount`, `discount_value`, the ratios) come as strings such as `"5.00"`. Parse before doing math.
- The old URLs `/api/promotion-visit`, `/api/get-promoter/{accountId}`, `/api/check-promoter-code`, `/api/promoter-activities`, `/api/account-coupons`, `/api/check-coupon`, `/api/distribute-coupon`, `/api/get-coupon/{coupon}`, `/api/newsletters...`, `/api/get-ratios`, `/api/update-ratios`, `/api/promoter-data`, `/api/top-promoters-data`, `/api/promoter-activities-by-type`, `/api/top-referred-buyers`, `/api/promoters` (admin list), `/api/search-for-promoter`, `/api/add-promoter`, `/api/update-promoter/{promoter}`, `/api/delete-promoter/{promoter}`, `/api/dashboard/active-coupons`, `/api/dashboard/add-coupon`, `/api/dashboard/send-coupon`, `/api/dashboard/update-coupon/{coupon}` and `/api/dashboard/delete-coupon/{coupon}` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Landing page reads the referral code from the link, records one visit (guest or signed-in route) and keeps the code
- [ ] Sign-up forms (user and organization) send the kept `ref_code` and a `device_type`
- [ ] Checkout sends the kept `ref_code`; a signed-in buyer can see the discount from `check-code`
- [ ] Promoter area: card from `/api/auth/me`, share link, own activities from `/api/promoters/me/activities` with paging
- [ ] "My coupons" page from `/api/coupons/account`, with an empty state on 404; coupon details from `/api/coupons/{coupon}`, with 403 handled
- [ ] Coupon redeem flow with confirmation, card picker for `free_card` (cards on sale only), and the 400/403/404 messages in the request's language
- [ ] Organization screen to pass a coupon to a user (`/api/coupons/distribute`)
- [ ] Admin promoters: list (user and organization promoters, `role` only for users), search, create (number `discount_percentage`, 422 on a taken code), enable/disable, delete
- [ ] Admin promoter reports: activities, activities by type, top promoters (with `trend`), top buyers (`total_commission`)
- [ ] Admin commission ratios form (signup and purchase are the ones in use)
- [ ] Admin coupons: filtered list with paging, active list, create/edit with image (jpg, jpeg, png or webp, 5 MB) and sub-categories, either date editable alone, `end_date` sent with its time, send to accounts with a limit, delete
- [ ] Admin newsletters: list, create/edit with three illustrated sections, delete, send to confirmed member emails and show `sent`/`skipped`
