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

- `price` and `price_before_discount` are decimal strings such as `"100.00"`. `price_before_discount` can be `null`.
- `duration` is a string such as `"12"`: the card's length in months (the checkout reads the number as months, see [How an account gets a card](#how-an-account-gets-a-card)).
- `active` (cards) and `is_active` (categories) are `0` or `1`.
- `image` is a full URL of the uploaded file.
- `order` is an integer or `null`.
- `issue_date` and `expiry_date` on bought cards are database strings such as `"2026-12-20 14:05:11"`, not ISO dates. `created_at` and `updated_at` are ISO strings everywhere.
- `keywords_count`, `benefits_count` and `cards_count` are integers added by the list queries.

Each keyword inside a card carries a `pivot` object (`card_id`, `keyword_id`, `created_at`, `updated_at`) from the `card_keywords` table. Ignore it.

Right after a create or an update, the fields you sent come back as you sent them (a multipart form sends every value as a string, so `"active": "1"`), not as the database stores them. Reload the record when you need the stored types.

---

## GET /api/cards

Active cards for the public site, sorted by the admin's `order`, then newest first. Paginated with `paginationResponse`.

### Request

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional, max 255 | Matches the title or the description. Arabic diacritics and letter forms (alef forms, alef maqsura, taa marbuta) are ignored on both sides |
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
- The list does not check the category's `is_active`: an active card in a switched-off category still shows.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"limit": ["The limit may not be greater than 100."]}}` | A rule failed, such as `limit` above 100 |

---

## GET /api/cards/featured

The first eight active cards for the home page, sorted by `order`, then newest first, with their benefits. Not paginated. No query fields.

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

No `keywords_count` or `benefits_count` here. An empty catalogue answers `200` with `"data": []`.

MySQL sorts a `null` `order` before any number, so cards without an `order` come first in this list and in `GET /api/cards`.

---

## GET /api/cards/{card}

One card with its benefits, keywords and category, for the card details page.

`{card}` is the card id (digits only). The route is public; send the Bearer token when an admin opens it, because a switched-off card (`active` = 0) is shown only to an admin.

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
| 404 | Laravel's model message (see [conventions.md](conventions.md#404)) | No card has this id |

---

## Public category lists

Three public `GET` routes list categories. Each category carries `cards_count`, the number of its cards (active or not). None of them takes the Bearer token into account.

| Path | What it returns | Shape |
| --- | --- | --- |
| `/api/card-categories` | All categories, newest first, 30 per page. Optional `is_active` filter | `paginationResponse` |
| `/api/card-categories/public` | The 12 newest active categories. Server-cached for up to 10 minutes | `successResponse` |
| `/api/card-categories/all` | Every category, active or not, newest first, not paginated | `successResponse` |

All three answer **404 with an empty body** when there is nothing to show, instead of `200` with an empty list. For `/api/card-categories` this also happens when the `is_active` filter matches nothing. Treat that 404 as "no categories" on these three routes.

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
| 404 | empty body | No category matches |
| 422 | `{"message": "...", "errors": {"is_active": ["The is active field must be true or false."]}}` | `is_active` is not `1` or `0` |

### GET /api/card-categories/public and GET /api/card-categories/all

No query fields. 200 OK:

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

`404` with an empty body when there are no (active) categories.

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
        "cvv": "407",
        "owner_id": 42,
        "issue_date": "2026-12-20 14:05:11",
        "usage_limit": null,
        "expiry_date": "2027-12-20 14:05:11",
        "current_usage": 0,
        "owner_type": "user",
        "card_number": "4821903377160452",
        "status": "active",
        "card_id": 14,
        "created_at": "2026-12-20T14:05:11.000000Z",
        "updated_at": "2026-12-20T14:05:11.000000Z",
        "card": {
          "id": 14,
          "title": "البطاقة الذهبية",
          "image": "https://api.example.com/images/cards/gold_6769a1f2c3b4d.png"
        }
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

- For an organization, `owner` holds `id`, `title`, `logo` and `email` instead of `id`, `name`, `image` and `email`.
- `card_number` (16 digits) and `cvv` (3 digits, kept with leading zeros, such as `"007"`) are the card's real codes. Show them only on the owner's own card screen, masked by default, and never log them.
- `status` is `active`, `inactive` or `expired`. A scheduled job runs every hour and sets `expired` on active cards whose `expiry_date` has passed.
- `usage_limit` is `null` for a bought card; a card from a coupon carries the coupon's usage limit. `current_usage` counts uses.
- `card` is the catalogue card (`id`, `title`, `image` only).
- The rows come in no set order.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | empty body | The account owns no cards. Treat it as an empty list |
| 404 | `{"message": "Owner not found"}` | An admin asked for an account that does not exist |
| 403 | `{"message": "This action is unauthorized."}` (Laravel's default for a failed Form Request `authorize`) | The caller is not that account and not an admin |
| 422 | `{"message": "...", "errors": {"owner_type": ["The selected owner type is invalid."]}}` | A rule failed |
| 401 | `{"message": "Unauthenticated."}` | No valid token |

---

## How an account gets a card

The Cards domain has no "buy" endpoint. A bought card (a row in `owned_cards`) is created in two ways:

1. **Paying through the Billing checkout.** `POST /api/payment/create-session` with `data_type: "cards"` and `items: [{"id": <card id>, "quantity": <1-20>}]` (1 to 20 distinct cards). The API reads the price from the database, accepts only active cards (otherwise `422` with `"errors": {"items": ["One of the cards is not available."]}`), and answers `201` with `{"data": {"invoice_number": "...", "url": "..."}}`. Send the browser to `url` (Stripe). After Stripe confirms the payment, the webhook issues one owned card per unit of `quantity`, each with a new 16-digit `card_number`, a 3-digit `cvv`, `status` `active`, `issue_date` now and `expiry_date` now plus the card's `duration` in months (12 when `duration` has no number). Poll `GET /api/payment/invoices/{invoiceNumber}/status` until the invoice is `paid`, then load `GET /api/owned-cards`. Fields, errors and the rate limit (`orders`) are in the [Billing plan](billing.md).
2. **A free-card coupon.** `POST /api/coupons/check` (signed in) with `code` and `card_id` issues the card right away when the coupon's benefit is a free card. That route is in the Marketing plan.

An admin cannot delete a card or a category once any card in it has been bought (see the delete routes below); switch it off instead.

---

## GET /api/dashboard/cards

The admin card list: every card, active or not, newest first, 12 per page. Paginated with `paginationResponse`.

### Request

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional, max 255 | Title or description, same matching as the public list |
| `category_id` | integer | optional | |
| `active` | boolean | optional | `1` or `0` |
| `min_price` | number | optional, min 0 | `price >= min_price` |
| `max_price` | number | optional, min 0 | `price <= max_price` |
| `duration` | string | optional, max 255 | Exact match on the stored `duration`, such as `12` |
| `number_of_promotional_purchases` | integer | optional, min 0 | Exact match |
| `page` | integer | optional | From 1 |

A value of `0` for `min_price`, `max_price` or `number_of_promotional_purchases` is ignored (the filter is skipped for empty values, and `0` counts as empty). `active=0` does filter.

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
| 422 | Laravel default shape | A rule failed |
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
| `price` | number | required, min 0 | |
| `price_before_discount` | number | optional, min 0 | The crossed-out price |
| `duration` | integer | required, min 1 | Months |
| `image` | file | required, image, `jpg`, `jpeg`, `png` or `webp`, max 5048 KB | |
| `active` | boolean | required | Send `1` or `0` in a form |
| `order` | integer | optional | Sort position on the public lists. No rule checks the type: send a whole number or leave it out |
| `category_id` | integer | required, must exist in `card_categories` | |
| `benefits` | array or JSON string | optional | `[{"title": "..."}]`. Each `title` is a required string |
| `keywords` | array or JSON string | optional | `[{"keyword_id": 5}]`. Each `keyword_id` is a required integer that exists in `keywords` |

In a multipart form, send `benefits` and `keywords` as JSON strings; the request decodes them before validation. Keyword ids come from `GET /api/keywords` (Content domain). `number_of_promotional_purchases` cannot be set here.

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
keywords=[{"keyword_id":5}]
```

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
| 422 | `{"message": "...", "errors": {"price": ["السعر مطلوب."], "image": ["الصورة مطلوبة."]}}` | A rule failed. Most messages are fixed Arabic texts |

---

## PUT /api/dashboard/cards/{card}

Updates a card. Every field is optional; send only what changes. With an image, send `POST` with `_method=PUT` as `multipart/form-data` (see [conventions.md](conventions.md#files)); without one, a JSON `PUT` works.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title` | string | if sent: required, max 255 | |
| `description` | string | if sent: required | |
| `price` | number | if sent: required, min 0 | |
| `price_before_discount` | number | optional, min 0, can be `null` | |
| `duration` | integer | if sent: required, min 1 | Months |
| `image` | file | optional, image, `jpg`, `jpeg`, `png` or `webp`, **max 2048 KB** | Smaller than the 5048 KB on create. Replaces the old image |
| `active` | boolean | if sent: required | `1` or `0` |
| `order` | integer | optional | No type rule; send a whole number |
| `category_id` | integer | if sent: required, must exist in `card_categories` | |
| `benefits` | array or JSON string | optional | `[{"title": "..."}]`. Replaces **all** benefits |
| `keywords` | array or JSON string | optional | `[{"id": 5}]`. Replaces **all** keyword links |

Each keyword is read as **`id`** here, while create reads **`keyword_id`**. Sending `benefits: []` or `keywords: []` clears the list; leaving the field out keeps it.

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

### 200 OK

The whole card as stored, with the sent fields as sent, plus `benefits` and `keywords` (same item shape as in the create answer):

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

Replaced benefits get new ids.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape, Arabic messages for most rules | A rule failed |
| 404 | Laravel's model message | No card has this id |

---

## DELETE /api/dashboard/cards/{card}

Deletes a card with its image, benefits and keyword links. No body.

200 OK:

```json
{ "data": null, "message": "Card deleted successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 409 | `{"message": "This card has been bought, so it can only be deactivated."}` | Someone owns this card. Offer "Switch off" (`PUT` with `active: 0`) instead |
| 404 | Laravel's model message | No card has this id |

---

## GET /api/dashboard/card-categories/search

Searches categories by Arabic or English title, 30 per page. Paginated with `paginationResponse`, in no set order.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | required, max 255 | Part of `title_ar` (Arabic letter forms and diacritics ignored) or `title_en` |
| `page` | integer | optional | From 1 |

```http
GET /api/dashboard/card-categories/search?query=Heal
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK: the same body as `GET /api/card-categories` (items with `cards_count`). No match answers `200` with `"data": []`.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"query": ["The query field is required."]}}` | `query` missing or too long |

---

## POST /api/dashboard/card-categories

Creates a category. Send `multipart/form-data`; the image is required. 422 uses the `BaseFormRequest` shape.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title_en` | string | required, max 255 | |
| `title_ar` | string | required, max 255 | |
| `bg_color` | string | required, max 255 | No format check here, but update accepts only `#rgb` or `#rrggbb`. Send a hex color |
| `icon_name` | string | required, max 255 | An icon name the frontend knows how to draw |
| `image` | file | required, image, max 5048 KB | Any type the `image` rule accepts |

There is no `is_active` field: a new category starts **inactive** (the column defaults to `0`). Call [the state route](#patch-apidashboardcard-categoriescategorystate) to show it on the site.

```http
POST /api/dashboard/card-categories
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

title_en=Travel
title_ar=سفر
bg_color=#1d4ed8
icon_name=plane
image=<travel.png>
```

### 201 Created

```json
{
  "data": {
    "title_en": "Travel",
    "title_ar": "سفر",
    "bg_color": "#1d4ed8",
    "icon_name": "plane",
    "image": "https://api.example.com/images/cardcategories/travel_676a10f4b8c21.png",
    "updated_at": "2026-12-23T10:20:00.000000Z",
    "created_at": "2026-12-23T10:20:00.000000Z",
    "id": 9
  },
  "message": "Data Founded Successfully"
}
```

`is_active` is not in this answer; it is `0` in the database.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"image": "The image field is required.", "title_ar": "The title ar field is required."}}` | A rule failed |

---

## GET /api/dashboard/card-categories/{category}

One category with all its cards (active or not), for the admin's category page.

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

No `cards_count` here; use `cards.length`. The cards carry no benefits or keywords.

| Status | Body | When |
| --- | --- | --- |
| 404 | Laravel's model message | No category has this id |

---

## PUT /api/dashboard/card-categories/{category}

Updates a category. Every field is optional. With an image, send `POST` with `_method=PUT` as `multipart/form-data`; without one, a JSON `PUT` works. 422 uses the `BaseFormRequest` shape.

| Field | Type | Rules |
| --- | --- | --- |
| `title_en` | string | optional, max 255 |
| `title_ar` | string | optional, max 255 |
| `bg_color` | string | optional, must match `#rgb` or `#rrggbb` (for example `#0f766e`) |
| `icon_name` | string | optional, max 255 |
| `image` | file | optional, image, max 5048 KB. Replaces the old image |

`is_active` is not changed here; use the state route.

```http
PUT /api/dashboard/card-categories/3
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: application/json

{ "title_en": "Wellness", "bg_color": "#15803d" }
```

200 OK, the category as stored now (no `cards`, no `cards_count`):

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
| 404 | Laravel's model message | No category has this id |

---

## PATCH /api/dashboard/card-categories/{category}/state

Turns a category on or off for the public site. JSON body; 422 uses Laravel's default shape.

| Field | Type | Rules |
| --- | --- | --- |
| `is_active` | boolean | required |

```json
{ "is_active": true }
```

200 OK: the category as stored now, with its `cards` (the same body as `GET /api/dashboard/card-categories/{category}`).

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"is_active": ["The is active field is required."]}}` | `is_active` missing or not a boolean |
| 404 | Laravel's model message | No category has this id |

Switching a category off removes it from `/api/card-categories/public` and from the `is_active=1` list. Its cards stay on `/api/cards` and `/api/cards/featured` while they are active themselves.

---

## DELETE /api/dashboard/card-categories/{category}

Deletes a category and its image. The database deletes all its cards too, with their benefits and keyword links. No body.

200 OK, with the deleted category's English title:

```json
{ "data": { "name": "Travel" }, "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 409 | `{"message": "A card in this category has been bought, so the category can only be deactivated."}` | Someone owns a card of this category. Offer the state route instead |
| 404 | Laravel's model message | No category has this id |

Warn the admin before the call that every card in the category goes with it.

---

## Frontend notes

- Show `price_before_discount` crossed out only when it is not `null` and above `price`. Parse prices with `Number()`; they are decimal strings.
- `duration` is months, as a string. Show "12 months" and the like.
- Treat `active`/`is_active` as truthy `1`/`0`, and also as `"1"`/`"0"` right after a create or update.
- On the three public category lists and on `/api/owned-cards`, a `404` with an empty body means "nothing to show", not an error page.
- Cards without an `order` come before ordered ones on the public lists. Ask admins to set `order` on every active card, or show the order field as required in the admin form.
- After a card purchase, wait for the invoice to be `paid` before reading `/api/owned-cards`; the cards are issued by the payment webhook, not by the checkout call.
- `card_number` and `cvv` are real card codes. Keep them out of logs, analytics and error reports, and mask them on screen until the owner asks to reveal them.
- Admin forms: create sends keywords as `keyword_id`, update as `id`. Image limit is 5048 KB on create and 2048 KB on update. A new category starts inactive.
- Card form errors come mostly in Arabic whatever the language; category form errors come as one string per field.
- The old URLs `/api/public-cards`, `/api/eight-public-cards`, `/api/get-card/{card}`, `/api/card-categories-by-state`, `/api/all-card-categories`, `/api/cards-account`, `/api/dashboard/add-card`, `/api/dashboard/update-card/{card}`, `/api/dashboard/delete-card/{card}`, `/api/add-card-category`, `POST /api/card-categories/search`, `/api/card-category/{category}`, `/api/update-card-category/{category}` and `/api/delete-card-category/{category}` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Card catalogue page: `GET /api/cards` with search, category filter and paging built from local state
- [ ] Category filter chips from `GET /api/card-categories/public` (404 = none), titles picked by language
- [ ] Home page section from `GET /api/cards/featured`
- [ ] Card details page from `GET /api/cards/{card}` with benefits and category; 404 shows a "card not available" state
- [ ] "Buy" button that starts the Billing checkout with `data_type: "cards"` and the chosen quantity
- [ ] Payment result page that polls the invoice status, then links to "My cards"
- [ ] "My cards" page from `GET /api/owned-cards` with the caller's own id and `type`; 404 empty body = no cards; masked number and code; status and expiry shown
- [ ] Admin card list with filters (`query`, `category_id`, `active`, price range, `duration`)
- [ ] Admin card form (create and edit) with image, benefits list, keyword picker from `GET /api/keywords`, `order`, `active`
- [ ] Admin card delete that handles 409 by offering to switch the card off
- [ ] Admin category list, search, create, edit, on/off switch, and delete with a warning and 409 handling
