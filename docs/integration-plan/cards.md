# Cards: frontend integration plan

The public card catalogue (membership cards and their categories), the cards an account has bought, and the admin screens that manage cards and categories.

- Routes: `routes/api/cards.php`
- Controllers: `App\Http\Controllers\Cards\CardController`, `App\Http\Controllers\Cards\CardCategoryController`, `App\Http\Controllers\Cards\OwnedCardController`
- Requests: `app/Http/Requests/Cards/`, plus `App\Http\Requests\Content\StoreCategoryRequest` and `UpdateCategoryRequest` for creating and editing a category
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

Buying a card goes through the Billing checkout, and a coupon can give a card for free. Both are described in [How an account gets a card](#how-an-account-gets-a-card); the endpoints themselves are in the [Billing plan](billing.md) and the Marketing plan.

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| GET | `/api/cards` | Public | none |
| GET | `/api/cards/featured` | Public | none |
| GET | `/api/cards/{card}` | Public (admins also see switched-off cards) | none |
| GET | `/api/card-categories` | Public | none |
| GET | `/api/card-categories/public` | Public | none |
| GET | `/api/card-categories/all` | Public | none |
| GET | `/api/owned-cards` | Signed in (the owner or an admin) | none |
| GET | `/api/dashboard/cards` | Admin | `admin` |
| POST | `/api/dashboard/cards` | Admin | `admin` |
| PUT | `/api/dashboard/cards/{card}` | Admin | `admin` |
| DELETE | `/api/dashboard/cards/{card}` | Admin | `admin` |
| GET | `/api/dashboard/card-categories/search` | Admin | `admin` |
| POST | `/api/dashboard/card-categories` | Admin | `admin` |
| GET | `/api/dashboard/card-categories/{category}` | Admin | `admin` |
| PUT | `/api/dashboard/card-categories/{category}` | Admin | `admin` |
| PATCH | `/api/dashboard/card-categories/{category}/state` | Admin | `admin` |
| DELETE | `/api/dashboard/card-categories/{category}` | Admin | `admin` |

The `admin` limit is 300 requests a minute per admin (`App\Providers\AppServiceProvider::configureRateLimiting`). No route here uses `cache.public`. Two public lists, `/api/cards/featured` and `/api/card-categories/public`, are cached on the server for up to 10 minutes (`VersionedCache`, group `cards`); any write to a card, category, card benefit or keyword drops that cache at once, so an admin edit shows on the next request.

## Validation shape for this domain

Two shapes are used:

- The card routes, the category list (`GET /api/card-categories`), the category search, the state change and `/api/owned-cards` use Form Requests that extend Laravel's `FormRequest`: 422 answers with `message` plus an array per field. See [conventions.md](conventions.md#422-validation-laravels-default).
- Creating and editing a category (`POST` and `PUT /api/dashboard/card-categories...`) use `StoreCategoryRequest` and `UpdateCategoryRequest`, which extend `BaseFormRequest`: 422 answers `{"errors": {"field": "message"}}` with one string per field and no `message`. See [conventions.md](conventions.md#422-validation-from-a-baseformrequest).

`StoreCardRequest` and `UpdateCardRequest` have fixed Arabic messages for most rules (for example `"price": ["السعر مطلوب."]`), whatever `Accept-Language` says. Rules without a custom message use the normal English or Arabic text.

## Field types in responses

These models have no casts, and the database is MySQL, so the raw column types come back:

- `price` and `price_before_discount` are decimal strings such as `"100.00"`, in the payment currency (`omr` by default, see [Money](billing.md#money)). `price_before_discount` can be `null`.
- `duration` is a string such as `"12"`: the card's length in months (the checkout reads the number as months, see [How an account gets a card](#how-an-account-gets-a-card)).
- `active` (cards) and `is_active` (categories) are `0` or `1`.
- `image` is a full URL of the uploaded file.
- `order` is an integer or `null`.
- `issue_date` and `expiry_date` on bought cards are database strings such as `"2026-12-20 14:05:11"`, not ISO dates; they are in UTC. `created_at` and `updated_at` are ISO strings in UTC everywhere.
- `keywords_count`, `benefits_count` and `cards_count` are integers added by the list queries.

Each keyword inside a card carries a `pivot` object (`card_id`, `keyword_id`, `created_at`, `updated_at`) from the `card_keywords` table. Ignore it.

Right after a card create or a card update, the fields you sent come back as you sent them (a multipart form sends every value as a string, so `"active": "1"`), not as the database stores them. Reload the card when you need the stored types. The category routes answer with the category as stored.

## How search matches

`query` on `GET /api/cards`, `GET /api/dashboard/cards` and `GET /api/dashboard/card-categories/search` finds the text anywhere in the searched fields, in any letter case. ة and ه, ى and ي, أ إ آ and ا, ؤ and و match each other. Three limits of the current code:

- A `query` that contains ئ, such as `عائلية`, finds nothing, even when a title has that word. The code turns ئ into ي in the query but not in the stored text.
- Arabic diacritics are removed from the query only. A title stored with diacritics (`خَصم`) is not found by `خصم`.
- `%` and `_` in the query are wildcards: `query=%` (sent as `%25`) matches every row.

---

## GET /api/cards

Active cards of active categories for the public site, sorted by the admin's `order` (cards without an `order` last), then newest first. Paginated with `paginationResponse`.

### Request

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional, max 255 | Part of the title or the description. See [How search matches](#how-search-matches) |
| `category_id` | integer | optional | Only cards of this category |
| `limit` | integer | optional, 1 to 100 | Cards per page. Default 12 |
| `page` | integer | optional | Page number, from 1 |

```http
GET /api/cards?category_id=3&query=ذهب&limit=12&page=1
Accept: application/json
Accept-Language: ar
```

### 200 OK

```json
{
  "data": [
    {
      "id": 14,
      "title": "البطاقة الذهبية",
      "description": "خصومات في العيادات والمختبرات الشريكة في مسقط وصلالة.",
      "price_before_discount": "120.00",
      "price": "100.00",
      "number_of_promotional_purchases": 0,
      "duration": "12",
      "image": "https://api.example.com/images/cards/gold_6769a1f2c3b4d.png",
      "order": 1,
      "active": 1,
      "category_id": 3,
      "created_at": "2026-11-10T08:30:00.000000Z",
      "updated_at": "2026-12-01T12:00:00.000000Z",
      "keywords_count": 1,
      "benefits_count": 3,
      "keywords": [
        {
          "id": 5,
          "title": "dental",
          "pivot": {
            "card_id": 14,
            "keyword_id": 5,
            "created_at": "2026-11-10T08:30:00.000000Z",
            "updated_at": "2026-11-10T08:30:00.000000Z"
          }
        }
      ]
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 12,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

- The list has no benefits; use `benefits_count` on the list and `GET /api/cards/{card}` for the details page.
- An empty result is `200` with `"data": []`.
- `next_page_url` and `prev_page_url` carry only `page`, not `query`, `category_id` or `limit`. Build page links from your own state.
- Cards of a switched-off category (`is_active` = 0) are left out, even when they are active themselves.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | See below | A rule failed, such as `limit` above 100 |

```json
{
  "message": "The limit may not be greater than 100.",
  "errors": { "limit": ["The limit may not be greater than 100."] }
}
```

---

## GET /api/cards/featured

The first eight active cards of active categories for the home page, sorted by `order` (cards without an `order` last), then newest first, with their benefits. Not paginated. No query fields.

```http
GET /api/cards/featured
Accept: application/json
```

### 200 OK

```json
{
  "data": [
    {
      "id": 14,
      "title": "البطاقة الذهبية",
      "description": "خصومات في العيادات والمختبرات الشريكة في مسقط وصلالة.",
      "price_before_discount": "120.00",
      "price": "100.00",
      "number_of_promotional_purchases": 0,
      "duration": "12",
      "image": "https://api.example.com/images/cards/gold_6769a1f2c3b4d.png",
      "order": 1,
      "active": 1,
      "category_id": 3,
      "created_at": "2026-11-10T08:30:00.000000Z",
      "updated_at": "2026-12-01T12:00:00.000000Z",
      "keywords": [
        {
          "id": 5,
          "title": "dental",
          "pivot": { "card_id": 14, "keyword_id": 5, "created_at": "2026-11-10T08:30:00.000000Z", "updated_at": "2026-11-10T08:30:00.000000Z" }
        }
      ],
      "benefits": [
        {
          "id": 31,
          "title": "خصم 20% على فحوصات المختبر",
          "card_id": 14,
          "created_at": "2026-11-10T08:30:00.000000Z",
          "updated_at": "2026-11-10T08:30:00.000000Z"
        }
      ]
    }
  ],
  "message": "Data Founded Successfully"
}
```

No `keywords_count` or `benefits_count` here. An empty catalogue answers `200` with `"data": []`. The route has no error answers of its own.

---

## GET /api/cards/{card}

One card with its benefits, keywords and category, for the card details page.

`{card}` is the card id (digits only). The route is public; send the Bearer token when an admin opens it, because a switched-off card (`active` = 0) is shown only to an admin. A missing or expired token is no error here: the caller counts as a guest. This route checks only the card's own `active`: an active card of a switched-off category still opens here, although the public lists leave it out.

```http
GET /api/cards/14
Accept: application/json
```

### 200 OK

```json
{
  "data": {
    "id": 14,
    "title": "البطاقة الذهبية",
    "description": "خصومات في العيادات والمختبرات الشريكة في مسقط وصلالة.",
    "price_before_discount": "120.00",
    "price": "100.00",
    "number_of_promotional_purchases": 0,
    "duration": "12",
    "image": "https://api.example.com/images/cards/gold_6769a1f2c3b4d.png",
    "order": 1,
    "active": 1,
    "category_id": 3,
    "created_at": "2026-11-10T08:30:00.000000Z",
    "updated_at": "2026-12-01T12:00:00.000000Z",
    "benefits_count": 2,
    "benefits": [
      { "id": 31, "title": "خصم 20% على فحوصات المختبر", "card_id": 14, "created_at": "2026-11-10T08:30:00.000000Z", "updated_at": "2026-11-10T08:30:00.000000Z" },
      { "id": 32, "title": "استشارة أسنان مجانية كل سنة", "card_id": 14, "created_at": "2026-11-10T08:30:00.000000Z", "updated_at": "2026-11-10T08:30:00.000000Z" }
    ],
    "keywords": [
      {
        "id": 5,
        "title": "dental",
        "created_at": "2026-10-01T09:00:00.000000Z",
        "updated_at": "2026-10-01T09:00:00.000000Z",
        "pivot": { "card_id": 14, "keyword_id": 5, "created_at": "2026-11-10T08:30:00.000000Z", "updated_at": "2026-11-10T08:30:00.000000Z" }
      }
    ],
    "category": {
      "id": 3,
      "title_en": "Health",
      "title_ar": "صحة",
      "bg_color": "#0f766e",
      "icon_name": "heart",
      "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
      "is_active": 1,
      "created_at": "2026-10-01T09:00:00.000000Z",
      "updated_at": "2026-10-01T09:00:00.000000Z"
    }
  },
  "message": "Data Founded Successfully"
}
```

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "Card not found."}` | The card is switched off and the caller is not an admin |
| 404 | `{"message": "No query results for model [App\\Models\\Card] 999"}` (see [conventions.md](conventions.md#404)) | No card has this id |

---

## Public category lists

Three public `GET` routes list categories. Each category carries `cards_count`, the number of its cards (active or not). None of them takes the Bearer token into account.

| Path | What it returns | Shape |
| --- | --- | --- |
| `/api/card-categories` | All categories, newest first, 30 per page. Optional `is_active` filter | `paginationResponse` |
| `/api/card-categories/public` | The 12 newest active categories. Server-cached for up to 10 minutes | `successResponse` |
| `/api/card-categories/all` | Every category, active or not, newest first, not paginated | `successResponse` |

All three answer **404 with an empty JSON body (`{}`)** when there is nothing to show, instead of `200` with an empty list. For `/api/card-categories` this also happens when the `is_active` filter matches nothing. Treat that 404 as "no categories" on these three routes. This may change to `200` with an empty list after the owner decides.

### GET /api/card-categories

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `is_active` | boolean | optional | `1` for active only, `0` for inactive only. Send `1` or `0`: the `boolean` rule refuses the strings `true` and `false` |
| `page` | integer | optional | From 1 |

```http
GET /api/card-categories?is_active=1&page=1
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 3,
      "title_en": "Health",
      "title_ar": "صحة",
      "bg_color": "#0f766e",
      "icon_name": "heart",
      "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
      "is_active": 1,
      "created_at": "2026-10-01T09:00:00.000000Z",
      "updated_at": "2026-10-01T09:00:00.000000Z",
      "cards_count": 4
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 30,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | No category matches |
| 422 | `{"message": "The is active field must be true or false.", "errors": {"is_active": ["The is active field must be true or false."]}}` | `is_active` is not `1` or `0` |

### GET /api/card-categories/public

No query fields.

```http
GET /api/card-categories/public
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 3,
      "title_en": "Health",
      "title_ar": "صحة",
      "bg_color": "#0f766e",
      "icon_name": "heart",
      "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
      "is_active": 1,
      "created_at": "2026-10-01T09:00:00.000000Z",
      "updated_at": "2026-10-01T09:00:00.000000Z",
      "cards_count": 4
    }
  ],
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | There is no active category |

### GET /api/card-categories/all

No query fields. Switched-off categories are in the list too, so a public page has to filter on `is_active` or use `/api/card-categories/public`.

```http
GET /api/card-categories/all
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 9,
      "title_en": "Travel",
      "title_ar": "سفر",
      "bg_color": "#1d4ed8",
      "icon_name": "plane",
      "image": "https://api.example.com/images/cardcategories/travel_676a10f4b8c21.png",
      "is_active": 0,
      "created_at": "2026-12-23T10:20:00.000000Z",
      "updated_at": "2026-12-23T10:20:00.000000Z",
      "cards_count": 0
    },
    {
      "id": 3,
      "title_en": "Health",
      "title_ar": "صحة",
      "bg_color": "#0f766e",
      "icon_name": "heart",
      "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
      "is_active": 1,
      "created_at": "2026-10-01T09:00:00.000000Z",
      "updated_at": "2026-10-01T09:00:00.000000Z",
      "cards_count": 4
    }
  ],
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | There is no category at all |

Pick the title by language in the frontend: the API sends both `title_en` and `title_ar` and does not translate them by `Accept-Language`.

---

## GET /api/owned-cards

The cards an account has bought, 12 per page, with the owner's public details. For a "My cards" page and for the admin's view of an account.

Access: signed in, and the caller must be the named account itself or an admin (`ListOwnedCardsRequest::authorize`, `AccountAccess::canManage`). User and organization tokens both work.

### Request

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `owner_id` | integer | required | The account id |
| `owner_type` | string | required, `user` or `organization` | Use the `type` from sign-in or `/api/auth/me` |
| `page` | integer | optional | From 1 |

```http
GET /api/owned-cards?owner_id=42&owner_type=user&page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

This route builds its own body: `data.cards`, `data.owner` and a `pagination` block **without** `next_page_url` and `prev_page_url`, and no `message`.

```json
{
  "data": {
    "cards": [
      {
        "id": 77,
        "owner_id": 42,
        "issue_date": "2026-12-20 14:05:11",
        "usage_limit": null,
        "expiry_date": "2027-12-20 14:05:11",
        "current_usage": 0,
        "owner_type": "user",
        "status": "active",
        "card_id": 14,
        "created_at": "2026-12-20T14:05:11.000000Z",
        "updated_at": "2026-12-20T14:05:11.000000Z",
        "card": {
          "id": 14,
          "title": "البطاقة الذهبية",
          "image": "https://api.example.com/images/cards/gold_6769a1f2c3b4d.png"
        },
        "card_number": "**** **** **** 0452"
      }
    ],
    "owner": {
      "id": 42,
      "name": "Mariam Al Hinai",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "email": "mariam.alhinai@example.com"
    }
  },
  "pagination": {
    "current_page": 1,
    "per_page": 12,
    "total": 1,
    "last_page": 1
  }
}
```

- For `owner_type=organization`, `owner` has other keys:

  ```json
  {
    "id": 7,
    "title": "Al Noor Medical Center",
    "logo": "https://api.example.com/images/logo-organizations/alnoor_6769a1f2c3b4d.png",
    "email": "info@alnoor.example.com"
  }
  ```

- `card_number` comes masked: `**** **** **** ` and the last four digits of the 16-digit number (`OwnedCardResource`). It is the last key of each row. Show it as it is; the API never sends the full number. The card's 3-digit security code is never sent either. Whether the owner may see the full number may change after the owner decides.
- `status` is `active`, `inactive` or `expired`. A scheduled job runs every hour and sets `expired` on active cards whose `expiry_date` has passed.
- `usage_limit` is `null` for a bought card; a card from a coupon carries the coupon's usage limit. `current_usage` is `0` on every issued card, and nothing in the API raises it today, so do not show it as a count of uses.
- `card` is the catalogue card (`id`, `title`, `image` only).
- The rows come in no set order.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | The account owns no cards. Treat it as an empty list. This may change to `200` with an empty list after the owner decides |
| 404 | `{"message": "Owner not found"}` | An admin asked for an account that does not exist |
| 403 | `{"message": "This action is unauthorized."}` (Laravel's default for a failed Form Request `authorize`) | The caller is not that account and not an admin |
| 422 | See below | A rule failed |
| 401 | `{"message": "Unauthenticated."}` | No valid token |

The 422 answer to `GET /api/owned-cards?owner_type=company`:

```json
{
  "message": "The owner id field is required. (and 1 more error)",
  "errors": {
    "owner_id": ["The owner id field is required."],
    "owner_type": ["The selected owner type is invalid."]
  }
}
```

---

## How an account gets a card

The Cards domain has no "buy" endpoint. A bought card (a row in `owned_cards`) is created in two ways:

1. **Paying through the Billing checkout.** `POST /api/payment/create-session` with `data_type: "cards"` and `items: [{"id": <card id>, "quantity": <1-20>}]` (1 to 20 distinct cards). The API reads the price from the database, accepts only active cards (otherwise `422` with `"errors": {"items": ["One of the cards is not available."]}`, in the language of `Accept-Language`), and answers `201` with `{"data": {"invoice_number": "...", "url": "..."}}`. The checkout checks only the card's own `active`, not its category's. Send the browser to `url` (Stripe). After Stripe confirms the payment in full, the API issues one owned card per unit of `quantity`, each with a new 16-digit card number and security code, `status` `active`, `issue_date` now and `expiry_date` now plus the card's `duration` in months (12 when `duration` has no number). Poll `GET /api/payment/invoices/{invoiceNumber}/status` and stop on `paid`, `canceled`, `refund_due` or `needs_review`. Only `paid` means the cards were issued: then load `GET /api/owned-cards`. `needs_review` means the payment arrived with another amount or currency, nothing was issued, and an admin has to look at it. Fields, errors and the rate limit (`orders`) are in the [Billing plan](billing.md).
2. **A free-card coupon.** `POST /api/coupons/check` (signed in) with `code` and `card_id` issues the card right away when the coupon's benefit is a free card. The card must be on sale: active and in an active category. Otherwise the route answers `400` with `{"message": "This card is not available."}` (in the language of `Accept-Language`). That route is in the Marketing plan.

An admin cannot delete a card or a category once any card in it has been bought (see the delete routes below); switch it off instead.

---

## GET /api/dashboard/cards

The admin card list: every card, active or not, newest first, 12 per page. Paginated with `paginationResponse`.

### Request

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional, max 255 | Part of the title or the description. See [How search matches](#how-search-matches) |
| `category_id` | integer | optional | |
| `active` | boolean | optional | `1` or `0` |
| `min_price` | number | optional, min 0 | `price >= min_price` |
| `max_price` | number | optional, min 0 | `price <= max_price` |
| `duration` | integer | optional, min 1 | Months. Exact match on the stored `duration`, such as `12` |
| `number_of_promotional_purchases` | integer | optional, min 0 | Exact match |
| `page` | integer | optional | From 1 |

`0` is a real filter value: `min_price=0`, `max_price=0`, `number_of_promotional_purchases=0` and `active=0` all filter.

```http
GET /api/dashboard/cards?active=1&min_price=50&page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

The same item fields as `GET /api/cards` (with `keywords_count`, `benefits_count` and `keywords` holding `id`, `title` and `pivot`), plus the whole `category` object:

```json
{
  "data": [
    {
      "id": 15,
      "title": "Family card",
      "description": "Discounts for up to five family members.",
      "price_before_discount": null,
      "price": "180.00",
      "number_of_promotional_purchases": 0,
      "duration": "12",
      "image": "https://api.example.com/images/cards/family_676a0c11e2f3a.png",
      "order": null,
      "active": 1,
      "category_id": 3,
      "created_at": "2026-12-02T10:00:00.000000Z",
      "updated_at": "2026-12-02T10:00:00.000000Z",
      "keywords_count": 0,
      "benefits_count": 2,
      "keywords": [],
      "category": {
        "id": 3,
        "title_en": "Health",
        "title_ar": "صحة",
        "bg_color": "#0f766e",
        "icon_name": "heart",
        "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
        "is_active": 1,
        "created_at": "2026-10-01T09:00:00.000000Z",
        "updated_at": "2026-10-01T09:00:00.000000Z"
      }
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 12,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The active field must be true or false.", "errors": {"active": ["The active field must be true or false."]}}` | A rule failed, such as `active=yes` |
| 401 | `{"message": "Unauthenticated."}` | No valid token |
| 403 | `{"message": "Access denied. Admins only."}` | Not an admin |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Over the `admin` limit |

The 401, 403 and 429 rows hold for every `/api/dashboard/...` route below and are not repeated.

---

## POST /api/dashboard/cards

Creates a card. Send `multipart/form-data`, because the image is required.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title` | string | required, max 255 | |
| `description` | string | required | |
| `price` | number | required, min 0 | Up to `999999.99`, stored with 2 decimals. See [Limits the API does not check](#limits-the-api-does-not-check) |
| `price_before_discount` | number | optional, min 0, can be `null` | The crossed-out price. Same limits as `price` |
| `duration` | integer | required, min 1 | Months |
| `image` | file | required, image, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB (5 MB) | |
| `active` | boolean | required | Send `1` or `0` in a form |
| `order` | integer | optional, whole number, min 0, can be `null` | Sort position on the public lists. Cards without one come after the ordered ones |
| `category_id` | integer | required, must exist in `card_categories` | |
| `benefits` | array or JSON string | optional | `[{"title": "..."}]`. Each `title` is a required string |
| `keywords` | array or JSON string | optional | `[{"id": 5}]`. Each `id` is a required integer that exists in `keywords`. `{"keyword_id": 5}` is still read as `{"id": 5}` |

In a multipart form, send `benefits` and `keywords` as JSON strings; the request decodes them before validation. A bad keyword is reported on `errors["keywords.N.id"]`, where `N` is its position from 0, also when it was sent as `keyword_id`. Keyword ids come from `GET /api/keywords` (Content domain). `number_of_promotional_purchases` cannot be set here.

```http
POST /api/dashboard/cards
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

title=Family card
description=Discounts for up to five family members.
price=180
price_before_discount=220
duration=12
active=1
order=2
category_id=3
image=<family.png>
benefits=[{"title":"Free yearly check-up"},{"title":"15% off pharmacy items"}]
keywords=[{"id":5}]
```

#### Limits the API does not check

These pass validation and then fail or change in the database. Check them in the form, on create and on update:

- `price` or `price_before_discount` of `1000000` or more, or `order` above `2147483647`: the route answers `500` with `{"message": "Server Error"}`.
- The same keyword id twice in `keywords` on **create**: `500` too, and no card is saved. Update drops the repeat.
- More than 2 decimals in a price: stored rounded (`12.345` becomes `12.35`), while the create or update answer still shows the number you sent.

### 201 Created

```json
{
  "data": {
    "title": "Family card",
    "description": "Discounts for up to five family members.",
    "price_before_discount": "220",
    "price": "180",
    "duration": "12",
    "image": "https://api.example.com/images/cards/family_676a0c11e2f3a.png",
    "active": "1",
    "order": "2",
    "category_id": "3",
    "updated_at": "2026-12-23T10:12:40.000000Z",
    "created_at": "2026-12-23T10:12:40.000000Z",
    "id": 15,
    "benefits": [
      { "id": 40, "title": "Free yearly check-up", "card_id": 15, "created_at": "2026-12-23T10:12:40.000000Z", "updated_at": "2026-12-23T10:12:40.000000Z" },
      { "id": 41, "title": "15% off pharmacy items", "card_id": 15, "created_at": "2026-12-23T10:12:40.000000Z", "updated_at": "2026-12-23T10:12:40.000000Z" }
    ],
    "keywords": [
      {
        "id": 5,
        "title": "dental",
        "created_at": "2026-10-01T09:00:00.000000Z",
        "updated_at": "2026-10-01T09:00:00.000000Z",
        "pivot": { "card_id": 15, "keyword_id": 5, "created_at": "2026-12-23T10:12:40.000000Z", "updated_at": "2026-12-23T10:12:40.000000Z" }
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

The values are the ones sent (strings from the form). Fields not sent, such as `order` or `number_of_promotional_purchases`, are missing from this answer. The card, its benefits and its keyword links are saved in one transaction.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "السعر مطلوب. (and 1 more error)", "errors": {"price": ["السعر مطلوب."], "image": ["الصورة مطلوبة."]}}` | A rule failed. Most messages are fixed Arabic texts |
| 422 | `{"message": "The selected keywords.0.id is invalid.", "errors": {"keywords.0.id": ["The selected keywords.0.id is invalid."]}}` | A keyword id does not exist |
| 500 | `{"message": "Server Error"}` | A value over the [limits above](#limits-the-api-does-not-check), or a repeated keyword id |

---

## PUT /api/dashboard/cards/{card}

Updates a card. Every field is optional; a field left out keeps its value. With an image, send `POST` with `_method=PUT` as `multipart/form-data` (see [conventions.md](conventions.md#files)); without one, a JSON `PUT` works.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title` | string | if sent: required, max 255 | |
| `description` | string | if sent: required | |
| `price` | number | if sent: required, min 0 | |
| `price_before_discount` | number | optional, min 0, can be `null` | |
| `duration` | integer | if sent: required, min 1 | Months |
| `image` | file | optional, image, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB (5 MB) | Same rule as on create. Replaces the old image. Leave the field out to keep the image: sending the current URL back answers 422 |
| `active` | boolean | if sent: required | `1` or `0` |
| `order` | integer | optional, whole number, min 0, can be `null` | `null` removes the card's position |
| `category_id` | integer | if sent: required, must exist in `card_categories` | |
| `benefits` | array or JSON string | optional | `[{"title": "..."}]`. Replaces **all** benefits |
| `keywords` | array or JSON string | optional | `[{"id": 5}]`, the same as on create (`keyword_id` is read too). Replaces **all** keyword links |

Sending `benefits: []` or `keywords: []` clears the list; leaving the field out keeps it. A bad keyword is reported on `errors["keywords.N.id"]`.

```http
PUT /api/dashboard/cards/15
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: application/json

{
  "price": 160,
  "benefits": [{ "title": "Free yearly check-up" }],
  "keywords": [{ "id": 5 }, { "id": 8 }]
}
```

With a new image, the same route takes a form. Send `price_before_discount` or `order` empty to store `null`, and `benefits=[]` or `keywords=[]` to clear a list:

```http
POST /api/dashboard/cards/15
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

_method=PUT
price=160
image=<family-new.webp>
benefits=[{"title":"Free yearly check-up"}]
keywords=[{"id":5},{"id":8}]
```

### 200 OK

The whole card as stored, with the sent fields as sent, plus `benefits` and `keywords` (same item shape as in the create answer). This is the answer to the JSON example:

```json
{
  "data": {
    "id": 15,
    "title": "Family card",
    "description": "Discounts for up to five family members.",
    "price_before_discount": "220.00",
    "price": 160,
    "number_of_promotional_purchases": 0,
    "duration": "12",
    "image": "https://api.example.com/images/cards/family_676a0c11e2f3a.png",
    "order": 2,
    "active": 1,
    "category_id": 3,
    "created_at": "2026-12-23T10:12:40.000000Z",
    "updated_at": "2026-12-23T11:02:05.000000Z",
    "benefits": [
      { "id": 42, "title": "Free yearly check-up", "card_id": 15, "created_at": "2026-12-23T11:02:05.000000Z", "updated_at": "2026-12-23T11:02:05.000000Z" }
    ],
    "keywords": [
      { "id": 5, "title": "dental", "created_at": "2026-10-01T09:00:00.000000Z", "updated_at": "2026-10-01T09:00:00.000000Z", "pivot": { "card_id": 15, "keyword_id": 5, "created_at": "2026-12-23T10:12:40.000000Z", "updated_at": "2026-12-23T10:12:40.000000Z" } },
      { "id": 8, "title": "pharmacy", "created_at": "2026-10-01T09:00:00.000000Z", "updated_at": "2026-10-01T09:00:00.000000Z", "pivot": { "card_id": 15, "keyword_id": 8, "created_at": "2026-12-23T11:02:05.000000Z", "updated_at": "2026-12-23T11:02:05.000000Z" } }
    ]
  },
  "message": "Data Founded Successfully"
}
```

Replaced benefits get new ids. After the form example, `price` is the string `"160"` and `image` is the URL of the new file.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "السعر يجب أن يكون رقم.", "errors": {"price": ["السعر يجب أن يكون رقم."]}}` | A rule failed. Arabic messages for most rules |
| 404 | `{"message": "No query results for model [App\\Models\\Card] 999"}` | No card has this id |
| 500 | `{"message": "Server Error"}` | A value over the [limits the API does not check](#limits-the-api-does-not-check) |

---

## DELETE /api/dashboard/cards/{card}

Deletes a card with its image, benefits and keyword links. No body.

```http
DELETE /api/dashboard/cards/15
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "data": null, "message": "Card deleted successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 409 | `{"message": "This card has been bought, so it can only be deactivated."}` | Someone owns this card. Offer "Switch off" (`PUT` with `active: 0`) instead |
| 404 | `{"message": "No query results for model [App\\Models\\Card] 999"}` | No card has this id |

---

## GET /api/dashboard/card-categories/search

Searches categories by Arabic or English title, 30 per page. Paginated with `paginationResponse`, in no set order.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | required, max 255 | Part of `title_ar` or `title_en`. See [How search matches](#how-search-matches) |
| `page` | integer | optional | From 1 |

```http
GET /api/dashboard/card-categories/search?query=Heal
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": [
    {
      "id": 3,
      "title_en": "Health",
      "title_ar": "صحة",
      "bg_color": "#0f766e",
      "icon_name": "heart",
      "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
      "is_active": 1,
      "created_at": "2026-10-01T09:00:00.000000Z",
      "updated_at": "2026-10-01T09:00:00.000000Z",
      "cards_count": 4
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 30,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

No match answers `200` with `"data": []`, not the 404 of the public category lists. The page links leave out `query`; build them from your own state.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The query field is required.", "errors": {"query": ["The query field is required."]}}` | `query` missing or too long |

---

## POST /api/dashboard/card-categories

Creates a category. Send `multipart/form-data`; the image is required. 422 uses the `BaseFormRequest` shape.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title_en` | string | required, max 255 | |
| `title_ar` | string | required, max 255 | |
| `bg_color` | string | required, must match `#rgb` or `#rrggbb` (for example `#1d4ed8`) | Same rule as on update |
| `icon_name` | string | required, max 255 | An icon name the frontend knows how to draw |
| `image` | file | required, image, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB (5 MB) | |
| `is_active` | boolean | optional | `1` shows the category on the site at once. Left out, the category starts **inactive** (`0`); switch it on later with [the state route](#patch-apidashboardcard-categoriescategorystate) |

```http
POST /api/dashboard/card-categories
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

title_en=Travel
title_ar=سفر
bg_color=#1d4ed8
icon_name=plane
is_active=1
image=<travel.png>
```

### 201 Created

```json
{
  "data": {
    "id": 9,
    "title_en": "Travel",
    "title_ar": "سفر",
    "bg_color": "#1d4ed8",
    "icon_name": "plane",
    "image": "https://api.example.com/images/cardcategories/travel_676a10f4b8c21.png",
    "is_active": 1,
    "created_at": "2026-12-23T10:20:00.000000Z",
    "updated_at": "2026-12-23T10:20:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

The answer is the category as stored, so `is_active` is `0` or `1` (`0` when it was not sent).

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"image": "The image field is required.", "bg_color": "The bg color format is invalid."}}` | A rule failed, such as a `bg_color` that is not hex |

---

## GET /api/dashboard/card-categories/{category}

One category with all its cards (active or not), for the admin's category page. `{category}` is the category id (digits only).

```http
GET /api/dashboard/card-categories/3
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": {
    "id": 3,
    "title_en": "Health",
    "title_ar": "صحة",
    "bg_color": "#0f766e",
    "icon_name": "heart",
    "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
    "is_active": 1,
    "created_at": "2026-10-01T09:00:00.000000Z",
    "updated_at": "2026-10-01T09:00:00.000000Z",
    "cards": [
      {
        "id": 14,
        "title": "البطاقة الذهبية",
        "description": "خصومات في العيادات والمختبرات الشريكة في مسقط وصلالة.",
        "price_before_discount": "120.00",
        "price": "100.00",
        "number_of_promotional_purchases": 0,
        "duration": "12",
        "image": "https://api.example.com/images/cards/gold_6769a1f2c3b4d.png",
        "order": 1,
        "active": 1,
        "category_id": 3,
        "created_at": "2026-11-10T08:30:00.000000Z",
        "updated_at": "2026-12-01T12:00:00.000000Z"
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

No `cards_count` here; use `cards.length`. The cards carry no benefits or keywords. A category without cards has `"cards": []`.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\CardCategory] 999"}` | No category has this id |

---

## PUT /api/dashboard/card-categories/{category}

Updates a category. Every field is optional. With an image, send `POST` with `_method=PUT` as `multipart/form-data`; without one, a JSON `PUT` works. 422 uses the `BaseFormRequest` shape.

| Field | Type | Rules |
| --- | --- | --- |
| `title_en` | string | optional, max 255 |
| `title_ar` | string | optional, max 255 |
| `bg_color` | string | optional, must match `#rgb` or `#rrggbb` (for example `#0f766e`) |
| `icon_name` | string | optional, max 255 |
| `image` | file | optional, image, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB (5 MB). Replaces the old image. Leave it out to keep the image: sending the current URL back answers 422 |

`is_active` is not changed here; use the state route.

```http
PUT /api/dashboard/card-categories/3
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: application/json

{ "title_en": "Wellness", "bg_color": "#15803d" }
```

With a new image:

```http
POST /api/dashboard/card-categories/3
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

_method=PUT
title_en=Wellness
bg_color=#15803d
image=<wellness.png>
```

200 OK, the category as stored now (no `cards`, no `cards_count`). After the form example, `image` is the URL of the new file:

```json
{
  "data": {
    "id": 3,
    "title_en": "Wellness",
    "title_ar": "صحة",
    "bg_color": "#15803d",
    "icon_name": "heart",
    "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
    "is_active": 1,
    "created_at": "2026-10-01T09:00:00.000000Z",
    "updated_at": "2026-12-23T10:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"bg_color": "The bg color format is invalid."}}` | A rule failed |
| 404 | `{"message": "No query results for model [App\\Models\\CardCategory] 999"}` | No category has this id |

---

## PATCH /api/dashboard/card-categories/{category}/state

Turns a category on or off for the public site. JSON body; 422 uses Laravel's default shape.

| Field | Type | Rules |
| --- | --- | --- |
| `is_active` | boolean | required |

```http
PATCH /api/dashboard/card-categories/3/state
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: application/json

{ "is_active": false }
```

200 OK, the category as stored now, with all its `cards`:

```json
{
  "data": {
    "id": 3,
    "title_en": "Health",
    "title_ar": "صحة",
    "bg_color": "#0f766e",
    "icon_name": "heart",
    "image": "https://api.example.com/images/cardcategories/health_6761b0a7d2e1f.png",
    "is_active": 0,
    "created_at": "2026-10-01T09:00:00.000000Z",
    "updated_at": "2026-12-23T10:40:00.000000Z",
    "cards": [
      {
        "id": 14,
        "title": "البطاقة الذهبية",
        "description": "خصومات في العيادات والمختبرات الشريكة في مسقط وصلالة.",
        "price_before_discount": "120.00",
        "price": "100.00",
        "number_of_promotional_purchases": 0,
        "duration": "12",
        "image": "https://api.example.com/images/cards/gold_6769a1f2c3b4d.png",
        "order": 1,
        "active": 1,
        "category_id": 3,
        "created_at": "2026-11-10T08:30:00.000000Z",
        "updated_at": "2026-12-01T12:00:00.000000Z"
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

The cards keep their own `active` value; only the category changes.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The is active field is required.", "errors": {"is_active": ["The is active field is required."]}}` | `is_active` missing or not a boolean |
| 404 | `{"message": "No query results for model [App\\Models\\CardCategory] 999"}` | No category has this id |

Switching a category off removes it from `/api/card-categories/public` and from the `is_active=1` list, and removes its cards from `/api/cards` and `/api/cards/featured`. Free-card coupons refuse its cards too. Its active cards still open on `GET /api/cards/{card}` and can still be bought through the checkout, which checks only the card's own `active`.

---

## DELETE /api/dashboard/card-categories/{category}

Deletes a category and its image. The database deletes all its cards too, with their benefits and keyword links, and the cards' images are removed. No body.

```http
DELETE /api/dashboard/card-categories/9
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK, with the deleted category's English title:

```json
{ "data": { "name": "Travel" }, "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 409 | `{"message": "A card in this category has been bought, so the category can only be deactivated."}` | Someone owns a card of this category. Offer the state route instead |
| 404 | `{"message": "No query results for model [App\\Models\\CardCategory] 999"}` | No category has this id |

Warn the admin before the call that every card in the category goes with it.

---

## Frontend notes

- Show `price_before_discount` crossed out only when it is not `null` and above `price`. Parse prices with `Number()`; they are decimal strings.
- `duration` is months, as a string. Show "12 months" and the like.
- Treat `active`/`is_active` as truthy `1`/`0`, and also as `"1"`/`"0"` right after a card create or update.
- On the three public category lists and on `/api/owned-cards`, a `404` with `{}` means "nothing to show", not an error page.
- The public lists show only active cards of active categories. Cards without an `order` come after the ordered ones.
- After a card purchase, wait for the invoice to be `paid` before reading `/api/owned-cards`; the cards are issued after Stripe confirms the payment, not by the checkout call. Stop polling on `canceled`, `refund_due` and `needs_review` as well, and show that no card was issued.
- `card_number` on `/api/owned-cards` is already masked (`**** **** **** 1234`) and there is no security code. Show the number as it comes.
- Admin forms: send keywords as `[{"id": 5}]` on create and on update. Card and category images are `jpg`, `jpeg`, `png` or `webp`, up to 5 MB. `order` is a whole number from 0. `bg_color` is a hex color on create and update. A new category is inactive unless the form sends `is_active=1`.
- Check in the card form what the API does not: prices below `1000000` with at most 2 decimals, and no keyword picked twice (see [Limits the API does not check](#limits-the-api-does-not-check)).
- Searching for a word with ئ finds nothing today (see [How search matches](#how-search-matches)). Do not read an empty result as proof that the card does not exist.
- Checkout and coupon messages follow `Accept-Language`; do not match on their text.
- Card form errors come mostly in Arabic whatever the language; category form errors come as one string per field.
- The old URLs `/api/public-cards`, `/api/eight-public-cards`, `/api/get-card/{card}`, `/api/card-categories-by-state`, `/api/all-card-categories`, `/api/cards-account`, `/api/dashboard/add-card`, `/api/dashboard/update-card/{card}`, `/api/dashboard/delete-card/{card}`, `/api/add-card-category`, `POST /api/card-categories/search`, `/api/card-category/{category}`, `/api/update-card-category/{category}` and `/api/delete-card-category/{category}` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Card catalogue page: `GET /api/cards` with search, category filter and paging built from local state
- [ ] Category filter chips from `GET /api/card-categories/public` (404 with `{}` = none), titles picked by language
- [ ] Home page section from `GET /api/cards/featured`
- [ ] Card details page from `GET /api/cards/{card}` with benefits and category; 404 shows a "card not available" state
- [ ] "Buy" button that starts the Billing checkout with `data_type: "cards"` and the chosen quantity
- [ ] Payment result page that polls the invoice status until `paid`, `canceled`, `refund_due` or `needs_review`, then links to "My cards" on `paid`
- [ ] "My cards" page from `GET /api/owned-cards` with the caller's own id and `type`; 404 with `{}` = no cards; the masked number as sent; status and expiry shown
- [ ] Admin view of the cards an account owns, from `GET /api/owned-cards` with that account's id and type; `Owner not found` and the empty 404 told apart by `message`
- [ ] Admin card list with filters (`query`, `category_id`, `active`, price range, `duration`)
- [ ] Admin card form (create and edit) with image (5 MB), benefits list, keyword picker from `GET /api/keywords` sending `id`, whole-number `order`, `active`
- [ ] Admin card delete that handles 409 by offering to switch the card off
- [ ] Admin category list, search, create (hex color, optional `is_active`), edit, on/off switch, and delete with a warning and 409 handling
