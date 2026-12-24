# Services: frontend integration plan

Service pages and their categories, the contact form on a service page, service forms and their submissions, service orders, their tracking, and the files added to an order. Admin screens for all of these.

- Routes: `routes/api/services.php`
- Controllers: `app/Http/Controllers/Services/` (`ServicePageController`, `ServiceCategoryController`, `ServicePageContactMessageController`, `ServiceFormController`, `ServiceFormFieldController`, `ServiceFormSubmissionController`, `ServiceOrderController`, `ServiceTrackingController`, `TempUploadController`)
- Requests: `app/Http/Requests/Services/`, plus `App\Http\Requests\Billing\CreateServiceOrderInvoiceRequest` and the category requests in `app/Http/Requests/Content/`
- Resources: `App\Http\Resources\Services\ServicePageResource`, `App\Http\Resources\Services\ServiceOrderResource`
- Services: `app/Services/Services/` (`ServicePageService`, `StoreServiceOrderService`, `TempUploadService`) and `App\Services\Billing\PendingOrderFileStore`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

Paying for a service goes through the Stripe checkout of the Billing plan: [billing.md](billing.md). This plan says when to call it and with which fields.

## Endpoints

Public and signed-in routes:

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| GET | `/api/service-pages` | Public | none |
| GET | `/api/service-pages/{id}` | Public | none |
| GET | `/api/service-pages/{slug}/form` | Public | none |
| POST | `/api/service-messages` | Public | `contact-forms` |
| GET | `/api/service-categories` | Public | none |
| GET | `/api/service-categories/featured` | Public | none |
| GET | `/api/service-categories/all` | Public | none |
| POST | `/api/service-orders` | Signed in | `orders` |
| GET | `/api/service-orders/mine` | Signed in | none |
| GET | `/api/service-orders/{serviceOrder}` | Signed in (owner or admin) | none |
| GET | `/api/service-orders/{orderId}/tracking` | Signed in (owner) | none |
| GET | `/api/invoices/{invoiceId}/tracking` | Signed in (owner) | none |
| GET | `/api/service-trackings/mine` | Signed in | none |
| GET | `/api/service-trackings/mine/active-count` | Signed in | none |
| GET | `/api/service-trackings/{serviceTracking}` | Signed in (owner or admin) | none |
| POST | `/api/service-trackings/{serviceTracking}/cancel` | Signed in (owner) | none |
| POST | `/api/service-forms/{serviceForm}/submissions` | Signed in | none |
| GET | `/api/form-submissions/mine` | Signed in | none |
| GET | `/api/form-submissions/{submission}` | Signed in (owner or admin) | none |
| POST | `/api/uploads/temp` | Signed in (order owner) | `orders` |
| DELETE | `/api/uploads/temp/{uuid}` | Signed in (order owner) | none |

"Signed in" routes take both user and organization tokens. "(owner)" means the record's `user_id` and `user_type` must match the token's account; "(owner or admin)" also lets an admin through.

Admin routes, all under `/api/dashboard/...`, all Admin access with the shared `admin` limit (see [conventions.md](conventions.md#access-levels-used-in-the-plans)):

| Method | Path |
| --- | --- |
| GET | `/api/dashboard/service-pages` |
| POST | `/api/dashboard/service-pages` |
| GET | `/api/dashboard/service-pages/{id}` |
| PUT | `/api/dashboard/service-pages/{id}` |
| DELETE | `/api/dashboard/service-pages/{id}` |
| PUT | `/api/dashboard/service-messages/{message}` |
| DELETE | `/api/dashboard/service-messages/{message}` |
| POST | `/api/dashboard/service-categories` |
| GET | `/api/dashboard/service-categories/search` |
| GET | `/api/dashboard/service-categories/{id}` |
| PUT | `/api/dashboard/service-categories/{id}` |
| PUT | `/api/dashboard/service-categories/{id}/state` |
| DELETE | `/api/dashboard/service-categories/{id}` |
| GET | `/api/dashboard/service-orders` |
| GET | `/api/dashboard/service-orders/options` |
| POST | `/api/dashboard/service-orders/invoices` |
| GET | `/api/dashboard/service-orders/{serviceOrder}` |
| PUT | `/api/dashboard/service-orders/{serviceOrder}/status` |
| GET | `/api/dashboard/service-trackings` |
| POST | `/api/dashboard/service-trackings` |
| GET | `/api/dashboard/service-trackings/statistics` |
| GET | `/api/dashboard/service-trackings/options` |
| GET | `/api/dashboard/service-trackings/{serviceTracking}` |
| PUT | `/api/dashboard/service-trackings/{serviceTracking}` |
| DELETE | `/api/dashboard/service-trackings/{serviceTracking}` |
| PUT | `/api/dashboard/service-trackings/{serviceTracking}/status` |
| PUT | `/api/dashboard/service-trackings/{serviceTracking}/phase` |
| POST | `/api/dashboard/service-trackings/{serviceTracking}/advance-phase` |
| GET | `/api/dashboard/service-forms` |
| POST | `/api/dashboard/service-forms` |
| GET | `/api/dashboard/service-forms/{serviceForm}` |
| PUT | `/api/dashboard/service-forms/{serviceForm}` |
| DELETE | `/api/dashboard/service-forms/{serviceForm}` |
| POST | `/api/dashboard/service-forms/{serviceForm}/duplicate` |
| POST | `/api/dashboard/service-forms/{serviceForm}/toggle-active` |
| GET | `/api/dashboard/service-forms/{serviceForm}/fields` |
| POST | `/api/dashboard/service-forms/{serviceForm}/fields` |
| PUT | `/api/dashboard/service-forms/{serviceForm}/fields/order` |
| GET | `/api/dashboard/service-form-fields/types` |
| GET | `/api/dashboard/service-form-fields/{serviceFormField}` |
| PUT | `/api/dashboard/service-form-fields/{serviceFormField}` |
| DELETE | `/api/dashboard/service-form-fields/{serviceFormField}` |
| GET | `/api/dashboard/form-submissions` |
| GET | `/api/dashboard/form-submissions/statistics` |
| GET | `/api/dashboard/form-submissions/{submission}` |
| PUT | `/api/dashboard/form-submissions/{submission}/status` |
| DELETE | `/api/dashboard/form-submissions/{submission}` |

Rate limits (`App\Providers\AppServiceProvider::configureRateLimiting`):

| Name | Limit |
| --- | --- |
| `contact-forms` | 3 a minute and 20 a day per IP |
| `orders` | 10 a minute per account. The counter is shared with `POST /api/payment/create-session` (Billing), because all three routes use the same key |
| `admin` | 300 a minute per admin |

No route in this domain uses `cache.public`. The public service page list and page detail keep their own server cache for 10 minutes (`ServicePageController::PUBLIC_CACHE_SECONDS`), dropped on every admin edit to a page, a section, a form, a field, a category or a website video (`FlushesServicePageCache`). The frontend sees fresh data after each edit.

## Validation shape for this domain

The domain mixes three shapes. Each section names its own.

| Shape | Endpoints |
| --- | --- |
| `BaseFormRequest`: `{"errors": {"field": "msg"}}` ([conventions](conventions.md#422-validation-from-a-baseformrequest)) | Category store, update and state; admin order list query |
| Laravel default: `{"message": ..., "errors": {"field": ["msg"]}}` ([conventions](conventions.md#422-validation-laravels-default)) | Contact message store and status, order store, order status, temp upload, service page store and update, form store and update, field store, update and reorder, submission status, tracking store, update, status and phase, invoice creation |
| `{"success": false, "message": "Validation failed", "errors": {"fields.key": ["msg"]}}` | Form submission (`POST /api/service-forms/{serviceForm}/submissions`) |

Most custom messages in this domain are fixed English strings. Four follow `Accept-Language` (`ar` or `en`): the order refusal on `service_id`, the taken page `order`, the 409 on deleting a page with orders, and the empty category search. Laravel's default messages and the checkout's messages follow `Accept-Language` too. Do not match on message text.

---

## The ordering flow

```text
1. GET  /api/service-pages                      list of service cards
2. GET  /api/service-pages/{id}                 page detail; read payment_type
3. GET  /api/service-pages/{slug}/form          the form to show, with validation rules
4a. payment_type = "direct":
     POST /api/payment/create-session           Billing checkout, data_type=service
     → redirect to Stripe → webhook pays, creates the tracking, publishes the files
4b. payment_type = "after_deal":
     POST /api/service-orders                   order + tracking now, no price yet
     admin: POST /api/dashboard/service-orders/invoices   sets the price
     POST /api/payment/create-session           Billing checkout, data_type=deal_service, order_id
5. Optional, after the order exists:
     POST /api/uploads/temp                     add a file to the order
6. GET  /api/service-orders/mine, /api/service-orders/{id}, /api/service-orders/{id}/tracking
```

### Step 1 to 3: page and form

- `GET /api/service-pages/{id}` returns the page with a `form` block in the page-builder style (`text`, `textarea`, `image`, `file` types, no validation rules). It is the page's first active form, or `null` when the page has none.
- `GET /api/service-pages/{slug}/form` returns only an active form, with the field types the server validates against, each field's `validation` rules and its `visibility` rule. Build the order form from this one.

### Step 4: placing the order

**Direct services** (`payment_type: "direct"`) are bought through Billing's `POST /api/payment/create-session` with:

| Field | Value |
| --- | --- |
| `data_type` | `service` |
| `service_id` | the page `id`. The page must be `status: "active"` and `payment_type: "direct"`, otherwise 422 `{"message": "This service cannot be bought directly.", "errors": {"service_id": ["This service cannot be bought directly."]}}`, in the request's language |
| `service_metadata` | the form answers as an object, or as a JSON string in multipart. Stored as the order's `metadata` |
| `files[]` | up to 5 files, same rules as [`files[]` on the order](#post-apiservice-orders) |

The checkout creates the invoice and the order (`invoice_id` set, `payment_status: "pending"`), keeps the files private, and returns a Stripe URL. When the payment is confirmed, the webhook marks the invoice and order paid, creates the tracking, moves the order's pending files onto the tracking (`ProcessServicePayment`), and adds 1 to the page's `orders_count`. The answer shape and errors are in [billing.md](billing.md#post-apipaymentcreate-session); the result page polls [the invoice status](billing.md#get-apipaymentinvoicesinvoicenumberstatus).

**After-deal services** (`payment_type: "after_deal"`) start with `POST /api/service-orders` (below). An admin then sets the price with `POST /api/dashboard/service-orders/invoices`. The buyer pays with `POST /api/payment/create-session`, `data_type: "deal_service"`, `order_id: <order id>`. Checkout refuses an order that is not a deal, is already paid, or has no price yet: 422 `{"message": "This order has nothing to pay.", "errors": {"order_id": ["This order has nothing to pay."]}}`, in the request's language. The checkout charges the order's `price_after_deal` and creates its own invoice. After payment the order gets `payment_status: "paid"`, `deal_status: "approved"` and the checkout's invoice in `invoice_id`, and the files uploaded for the order are published onto its first tracking (`ProcessServiceDealPayment`). The invoice the admin created stays `pending`.

### Form answers in the order

The server does not check form answers when an order is placed: neither `POST /api/service-orders` nor the checkout applies the field rules. Check them in the frontend with the rules in [the field rules table](#server-rules-per-field-type).

The order detail builds `form_data` from `metadata.items.metadata` of the stored order metadata. To have the answers shown there, store them as a list at that path:

```json
{
  "items": {
    "metadata": [
      { "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" },
      { "key": "colors", "label": "Preferred colors", "value": ["green", "gold"], "type": "checkbox" }
    ]
  }
}
```

That object is `metadata` on `POST /api/service-orders`, and `service_metadata` on the checkout.

`POST /api/service-forms/{serviceForm}/submissions` is the one route that validates answers against the field rules. It saves a separate submission record that no order or tracking points to.

### Step 5: files added after the order

There is no upload before an order: `POST /api/uploads/temp` needs the `service_order_id` of an order the caller owns. Files sent with the order itself go in `files[]`.

- The file is kept private for 24 hours (`expires_at`), then stays on the server for 7 more days before a daily job deletes it (`uploads:prune-pending`, `PendingOrderFileStore::LIFETIME_HOURS`).
- It becomes a tracking file, with a public URL, when one of these happens (each takes every pending file of the order):
  - the direct-service checkout for that order is paid;
  - the after-deal checkout for that order is paid (the files go onto the order's first tracking);
  - an admin creates a tracking with that `service_order_id` (`POST /api/dashboard/service-trackings`).
- Publishing does not check `expires_at`; only the prune job removes old files.
- The upload answer's `id` (a UUID) is used only to delete the file before it is published.

### Step 6: tracking

Each order has one or more trackings. A tracking has a `status` (`pending`, `in_progress`, `completed`, `cancelled`) and a `current_phase` (`initiation`, `planning`, `execution`, `monitoring`, `review`, `delivery`, `support`, in this order). Admins move both. The owner can cancel a tracking while it is `pending`.

Tracking files are returned by the order detail (`GET /api/service-orders/{serviceOrder}`, `trackings[].files`), the order store answer and the admin tracking create answer. The other tracking routes do not load them.

---

## GET /api/service-pages

Active service pages (`status: "active"`) as cards, sorted by the page `order`. Not paginated.

| Query | Type | Notes |
| --- | --- | --- |
| `category_id` | integer | |
| `type` | string | `one_time` or `subscription` |
| `min_price`, `max_price` | number | Compared with `price` |
| `is_active` | boolean | `true`, `false`, `1`, `0` |
| `search` | string | Matches the page `slug` only. Arabic letter variants match each other. Searches skip the server cache |

Texts come in the `Accept-Language` language (`ar` or `en`, anything else reads as `en`) and fall back to English.

```http
GET /api/service-pages?category_id=3
Accept: application/json
Accept-Language: en
```

### 200 OK

```json
{
  "data": [
    {
      "id": 7,
      "slug": "logo-design",
      "price": "150.00",
      "price_before_discount": "200.00",
      "description": "A logo and brand kit made for your business.",
      "type": "one_time",
      "payment_type": "after_deal",
      "category": { "id": 3, "title_en": "Design", "title_ar": "تصميم", "icon_name": "pen" },
      "status": "active",
      "is_active": true,
      "title": "Logo design",
      "subtitle": "Stand out from day one",
      "badge": "Best seller",
      "image": "https://api.example.com/images/service-pages/gallery/logo_6769a1f2c3b4d.png"
    }
  ],
  "message": "Data Founded Successfully"
}
```

- `price` and `price_before_discount` are strings with two decimals.
- `title`, `subtitle`, `badge` and `description` come from the hero section and are `null` when the page has none. `image` is the first gallery image, or `null`.
- `category` is `null` for a page without a category.

Errors: none expected. An empty result is `"data": []`.

---

## GET /api/service-pages/{id}

One active page with all its sections. `{id}` is numeric.

```http
GET /api/service-pages/7
Accept: application/json
Accept-Language: en
```

### 200 OK

```json
{
  "data": {
    "id": 7,
    "slug": "logo-design",
    "orders_count": 12,
    "category": {
      "id": 3,
      "title_en": "Design",
      "title_ar": "تصميم",
      "bg_color": "#0f766e",
      "icon_name": "pen",
      "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png",
      "is_active": 1,
      "created_at": "2026-11-02T09:58:41.000000Z",
      "updated_at": "2026-11-02T09:58:41.000000Z"
    },
    "hero": {
      "badge": "Best seller",
      "title": "Logo design",
      "subtitle": "Stand out from day one",
      "description": "A logo and brand kit made for your business.",
      "watchBtn": "Watch the video",
      "exploreBtn": "See our work",
      "heroImage": "https://api.example.com/images/service-pages/hero_6769a1f2c3b4d.jpg",
      "backgroundImage": null
    },
    "gallery": {
      "images": [
        { "id": "31", "src": "https://api.example.com/images/service-pages/gallery/logo_6769a1f2c3b4d.png", "alt": "Cafe logo" }
      ]
    },
    "problemSection": {
      "title": "Is your brand hard to remember?",
      "subtitle": "Common problems we fix",
      "items": [
        { "icon": "eye-off", "title": "No clear identity", "description": "Customers do not recognise you." }
      ]
    },
    "solutionSection": {
      "title": "What you get",
      "subtitle": "Everything a new brand needs",
      "cta": "Order now",
      "features": [
        {
          "id": "brand-kit",
          "icon": "palette",
          "color": "#0f766e",
          "order": 0,
          "title": "Brand kit",
          "description": "Logo, colors and fonts in one file.",
          "image": null
        }
      ]
    },
    "stats": [{ "number": "250+", "label": "Logos delivered" }],
    "testimonials": {
      "title": "What clients say",
      "items": [{ "name": "Salim Al Harthy", "text": "Fast and clear.", "rating": 5, "avatar": null }]
    },
    "cta": {
      "ctaTitle": "Ready to start?",
      "ctaSubtitle": "Tell us about your brand.",
      "ctaButton1": "Order now",
      "ctaButton2": "Ask a question"
    },
    "form": {
      "id": 4,
      "title": "Logo brief",
      "fields": [
        {
          "id": "brand_name_15",
          "name": "brand_name",
          "type": "text",
          "label": "Brand name",
          "placeholder": "Your business name",
          "required": true,
          "width": "full",
          "rows": null,
          "options": [],
          "order": 0,
          "accept": null
        }
      ]
    },
    "video": null,
    "price": "150.00",
    "payment_type": "after_deal",
    "price_before_discount": "200.00",
    "whatsapp_number": "+96891234567"
  }
}
```

- No `message` key and no `type` key here. Read `type` from the list.
- Any section the page lacks is `null` (`hero`, `problemSection`, `solutionSection`, `cta`, `form`); `gallery.images`, `stats` and `testimonials.items` are empty lists.
- `category` is the whole category row; its `is_active` is `0` or `1`.
- `form` is the page's first active form, or `null` when no form is active. `form.fields[].type` maps the stored type: `short_text` → `text`, `long_text` → `textarea`, `image_upload` → `image`, `file_upload` → `file`; other types keep their name. `options` is a list of `{"value", "label"}`. Fields are not sorted: sort by `order`.
- `video` is the website video whose `video_id` equals the page slug (slugified), or `null`. When present it holds the `website_videos` row: `id`, `video_id`, `video_image`, `video_url`, `aspect_ratio`, `video_type` (`youtube` or `file`), `is_file` (`0` or `1`), `created_at`, `updated_at`.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"status": false, "message": "Service page not found"}` | No page with this id, or its `status` is `inactive` |

---

## GET /api/service-pages/{slug}/form

The active form of an active page, found by the page slug. Use it to render the order form.

```http
GET /api/service-pages/logo-design/form
Accept: application/json
Accept-Language: en
```

### 200 OK, with a form

```json
{
  "data": {
    "has_form": true,
    "form": {
      "id": 4,
      "name": "Logo brief",
      "description": "Tell us about your brand.",
      "version": 3,
      "fields": [
        {
          "key": "brand_name",
          "type": "short_text",
          "label": "Brand name",
          "placeholder": "Your business name",
          "required": true,
          "validation": { "min_length": 2, "max_length": 60 },
          "options": null,
          "visibility": null,
          "order": 0
        },
        {
          "key": "style",
          "type": "radio",
          "label": "Style",
          "placeholder": null,
          "required": true,
          "validation": null,
          "options": {
            "choices": [
              { "value": "modern", "label": "Modern" },
              { "value": "classic", "label": "Classic" }
            ]
          },
          "visibility": null,
          "order": 1
        },
        {
          "key": "classic_notes",
          "type": "long_text",
          "label": "What should feel classic?",
          "placeholder": null,
          "required": false,
          "validation": { "max_length": 500 },
          "options": null,
          "visibility": { "depends_on": "style", "condition": "equals", "value": "classic" },
          "order": 2
        }
      ]
    }
  },
  "message": "Data Founded Successfully"
}
```

### 200 OK, no active form

```json
{ "data": { "has_form": false, "form": null, "fields": [] }, "message": "Data Founded Successfully" }
```

- `fields` are not sorted: sort by `order`.
- `validation` is the field's stored rule object or `null`. Its keys are listed in [the field rules table](#server-rules-per-field-type).
- `options` is `{"choices": [...]}` or `null`.
- `visibility` is `{"depends_on": "<field key>", "condition": "equals|not_equals|contains|not_empty|empty", "value": ...}` or `null`. The server never applies it: a hidden required field is still required on a submission.
- A page can have more than one form. This route returns the first active one.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"status": false, "message": "Service not found"}` | No page with this slug, or the page is inactive |

### Server rules per field type

These are the rules `ServiceFormField::getValidationRules` builds for a submission. Apply the same in the frontend for orders. `required` comes from the field's `required`; otherwise the value may be empty.

| `type` | Server rule | `validation` keys used |
| --- | --- | --- |
| `short_text`, `long_text` | string | `min_length`, `max_length`, `pattern` (a regex without delimiters) |
| `email` | email | — |
| `number` | numeric | `min_value`, `max_value` |
| `url` | url | — |
| `date` | date | `min_date`, `max_date` |
| `time` | `H:i`, for example `14:30` | — |
| `datetime` | date | — |
| `phone` | string | `pattern` |
| `dropdown`, `radio` | one of the choice `value`s | — |
| `checkbox`, `multi_select` | array | — |
| `file_upload` | file | `file_size_kb`; `mime_types` (only the part after `/` is used, for example `image/png` → `png`). Without `mime_types`: `pdf, doc, docx, xls, xlsx, jpg, jpeg, png, webp` |
| `image_upload` | image file | as `file_upload`. Without `mime_types`: `jpg, jpeg, png, webp` |

---

## POST /api/service-messages

The contact form on a service page. Admins get a notification. Public.

| Field | Type | Rules |
| --- | --- | --- |
| `name` | string | required, max 255 |
| `email` | string | required, email, max 255 |
| `phone` | string | required, max 255 |
| `message` | string | required, max 5000 |
| `service_page_id` | integer | required, must exist in `service_pages.id` |

```http
POST /api/service-messages
Accept: application/json
Content-Type: application/json

{
  "name": "Mariam Al Hinai",
  "email": "mariam.alhinai@example.com",
  "phone": "+96891234567",
  "message": "Can you deliver the logo within a week?",
  "service_page_id": 7
}
```

### 201 Created

The body holds the saved message. `data.message` is the visitor's text; the outer `message` is the usual success text.

```json
{
  "data": {
    "id": 14,
    "name": "Mariam Al Hinai",
    "email": "mariam.alhinai@example.com",
    "phone": "+96891234567",
    "message": "Can you deliver the logo within a week?",
    "status": "pending",
    "service_page_id": 7,
    "created_at": "2026-12-22T18:00:00.000000Z",
    "updated_at": "2026-12-22T18:00:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

A new message is always `pending`; a `status` in the body is ignored.

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape | A rule failed |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 3 a minute or 20 a day from this IP |

---

## Service categories (public)

All three return category rows:

```json
{
  "id": 3,
  "title_en": "Design",
  "title_ar": "تصميم",
  "bg_color": "#0f766e",
  "icon_name": "pen",
  "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png",
  "is_active": 1,
  "created_at": "2026-11-02T09:58:41.000000Z",
  "updated_at": "2026-11-02T09:58:41.000000Z"
}
```

`is_active` is `0` or `1`. Titles are not translated: pick `title_en` or `title_ar` in the frontend.

| Route | What it returns | Shape |
| --- | --- | --- |
| `GET /api/service-categories` | Newest first, 30 a page. Active ones only, unless the Bearer token is an admin's | [`paginationResponse`](conventions.md#success-shapes) |
| `GET /api/service-categories/featured` | The 12 newest active categories | `{"data": [...], "message": "Data Founded Successfully"}` |
| `GET /api/service-categories/all` | All, newest first. Active ones only, unless the token is an admin's | `{"data": [...], "message": "Data Founded Successfully"}` |

The token is optional on all three. When there are no categories to return, all three answer `404` with an empty body `{}`. Treat that as an empty list. This may change after the owner decides how empty lists answer.

---

## POST /api/service-orders

Places an order for an `after_deal` service. Signed in. The order belongs to the caller; any `user_id` or `account_type` in the body is ignored. Send `multipart/form-data` when there are files.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `service_id` | integer | required; a page in `service_pages` with `status: "active"` and `payment_type: "after_deal"` | The page `id`. Any other page, or an unknown id, answers 422. Direct pages go through the checkout |
| `metadata` | object | required, a non-empty object. In multipart, send it as a JSON string | What the order stores as its `metadata`. Put the form answers at `items.metadata` (see [Form answers in the order](#form-answers-in-the-order)) |
| `files` | array | optional, at most 5 items | |
| `files.*` | file | file, mimes `pdf, doc, docx, xls, xlsx, jpg, jpeg, png, webp`, max 5120 KB | The type is read from the content |
| `invoice_type` | string | optional | Accepted and not used |

A `metadata` of the form `{"slug": "...", "metadata": {...}}` is also accepted: then only the inner `metadata` is stored, and `slug` is not used. Because of this, a top-level `metadata` key is always read as that wrapper, so do not use `metadata` as a key of your own at the top level.

```http
POST /api/service-orders
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

service_id=7
metadata={"items":{"metadata":[{"key":"brand_name","label":"Brand name","value":"Nakhla Cafe","type":"text"}]}}
files[0]=(brief.pdf)
files[1]=(sketch.png)
```

What happens, in one transaction:

1. An order with `status: "pending"`, `payment_status: "pending"`, `invoice_id: null`, `is_deal: 1`.
2. A tracking with `status: "pending"`, `current_phase: "initiation"`, `metadata: {"initial_setup": true}`.
3. Each file is saved in public `uploads/service-tracking/` and added to the tracking at once: images as `design_file`, others as `attachment`.
4. Every admin gets a notification.

### 201 Created

```json
{
  "data": {
    "service_page_id": "7",
    "user_id": 42,
    "user_type": "user",
    "metadata": {
      "items": {
        "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }]
      }
    },
    "status": "pending",
    "payment_status": "pending",
    "invoice_id": null,
    "is_deal": 1,
    "updated_at": "2026-12-23T09:20:11.000000Z",
    "created_at": "2026-12-23T09:20:11.000000Z",
    "id": 118,
    "tracking": [
      {
        "id": 95,
        "service_id": 7,
        "user_id": 42,
        "user_type": "user",
        "service_order_id": 118,
        "invoice_id": null,
        "status": "pending",
        "current_phase": "initiation",
        "metadata": { "initial_setup": true },
        "start_time": null,
        "end_time": null,
        "created_at": "2026-12-23T09:20:11.000000Z",
        "updated_at": "2026-12-23T09:20:11.000000Z",
        "files": [
          {
            "id": 210,
            "service_tracking_id": 95,
            "file_type": "attachment",
            "disk": "public",
            "path": "https://api.example.com/uploads/service-tracking/brief_6769a1f2c3b4d.pdf",
            "original_name": "brief.pdf",
            "mime_type": "application/pdf",
            "size": 48213,
            "uploaded_by": 42,
            "uploaded_by_type": "user",
            "created_at": "2026-12-23T09:20:11.000000Z",
            "updated_at": "2026-12-23T09:20:11.000000Z"
          }
        ]
      }
    ],
    "service": { "id": 7, "slug": "logo-design" }
  },
  "message": "Data Founded Successfully"
}
```

The order part is the saved model before a reload: `service_page_id` comes back as sent (a string in multipart). Keep `id` to upload more files and to open the order.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "This service cannot be ordered here. It is not published, or it is bought at checkout.", "errors": {"service_id": ["This service cannot be ordered here. It is not published, or it is bought at checkout."]}}` | The page is inactive, is a `direct` page, or does not exist. In the request's language |
| 422 | `{"message": "...", "errors": {"files.0": ["The files.0 must be a file of type: pdf, doc, docx, xls, xlsx, jpg, jpeg, png, webp."]}}` | Another rule failed. Field names follow the rules above |
| 401 | `{"message": "Unauthenticated."}` | No valid token |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 10 order, upload or checkout requests a minute from this account |
| 500 | `{"message": "Something went wrong. Please try again later."}` | Server error |

---

## GET /api/service-orders/mine

The caller's orders, newest first, 15 a page (fixed; `per_page` is ignored). Signed in.

### 200 OK

```json
{
  "data": [
    {
      "id": 118,
      "user_id": 42,
      "user_type": "user",
      "status": "pending",
      "deal_status": "pending",
      "price_after_deal": "120.00",
      "subscription_status": null,
      "payment_status": "pending",
      "invoice_id": 301,
      "service_page_id": 7,
      "metadata": { "items": { "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }] } },
      "is_deal": 1,
      "subscription_start_time": null,
      "subscription_end_time": null,
      "created_at": "2026-12-23T09:20:11.000000Z",
      "updated_at": "2026-12-23T11:02:40.000000Z",
      "tracking_count": 1,
      "service": {
        "id": 7,
        "slug": "logo-design",
        "price": "150.00",
        "price_before_discount": "200.00",
        "type": "one_time",
        "payment_type": "after_deal",
        "status": "active",
        "is_active": true,
        "whatsapp_number": "+96891234567",
        "orders_count": 12,
        "order": 1,
        "category_id": 3,
        "created_at": "2026-11-02T10:00:00.000000Z",
        "updated_at": "2026-12-20T08:12:00.000000Z",
        "gallery_images": [
          {
            "id": 31,
            "service_page_id": 7,
            "path": "https://api.example.com/images/service-pages/gallery/logo_6769a1f2c3b4d.png",
            "alt_ar": "شعار المقهى",
            "alt_en": "Cafe logo",
            "order": 0,
            "created_at": "2026-11-02T10:00:00.000000Z",
            "updated_at": "2026-11-02T10:00:00.000000Z"
          }
        ]
      },
      "invoice": {
        "id": 301,
        "invoice_number": "invoice_6769b0c2d1e2f",
        "total_invoice": "120.00",
        "amount_minor": null,
        "before_discount": null,
        "discount": null,
        "tax_amount": null,
        "ref_code": null,
        "invoice_type": "deal_service",
        "owner_id": 42,
        "owner_type": "user",
        "status": "pending",
        "payment_date": null,
        "currency": "OMR",
        "payment_method": "stripe",
        "gateway_session_id": null,
        "created_at": "2026-12-23T11:02:40.000000Z",
        "updated_at": "2026-12-23T11:02:40.000000Z"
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

- Order `status`: `pending`, `confirmed`, `in_progress`, `on_hold`, `completed`, `canceled`, `refunded` (set by admins). `payment_status`: `pending`, `paid`, `failed`. `deal_status`: `null`, `pending`, `approved`, `rejected`. `subscription_status`: `null`, `active`, `expired`.
- Money columns (`price_after_deal`, `total_invoice`, ...) are strings with two decimals. `is_deal` is `0` or `1`. `subscription_start_time` and `subscription_end_time` are database datetimes such as `"2026-12-23 11:05:00"`, or `null`.
- `invoice` is `null` until there is one. Its `status` is `pending`, `paid`, `canceled`, `refund_due` or `needs_review` (see [billing.md](billing.md)); `payment_date` is the time the payment arrived, or `null`. An after-deal order is ready to pay when `is_deal` is `1`, `payment_status` is `pending` and `price_after_deal` is not `null`.
- For a paid subscription service, the order's subscription runs 30 days from payment.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | The caller has no orders. Show an empty list. This may change after the owner decides how empty lists answer |

---

## GET /api/service-orders/{serviceOrder}

One order, through `ServiceOrderResource`. Signed in; the owner or an admin. The admin route `GET /api/dashboard/service-orders/{serviceOrder}` answers the same.

### 200 OK

```json
{
  "data": {
    "id": 118,
    "status": "in_progress",
    "metadata": { "items": { "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }] } },
    "owner": {
      "id": 42,
      "name": "Mariam Al Hinai",
      "email": "mariam.alhinai@example.com",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "account_type": "user"
    },
    "is_deal": 1,
    "created_at": "2026-12-23T09:20:11.000000Z",
    "invoice": {
      "number": "4c8e2a71-0b9d-4f3e-8a6c-5d2e1f7b9a30",
      "total": 120,
      "currency": "OMR",
      "status": "paid",
      "payment_method": "stripe"
    },
    "service": {
      "id": 7,
      "slug": "logo-design",
      "price": 150,
      "type": "one_time",
      "is_active": true,
      "whatsapp_number": "+96891234567",
      "image": "https://api.example.com/images/service-pages/gallery/logo_6769a1f2c3b4d.png"
    },
    "user": {
      "id": 42,
      "name": "Mariam Al Hinai",
      "email": "mariam.alhinai@example.com",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
    },
    "trackings": [
      {
        "id": 95,
        "status": "in_progress",
        "phase": "planning",
        "start_time": "2026-12-23T12:00:00.000000Z",
        "end_time": null,
        "metadata": { "initial_setup": true },
        "files": [
          {
            "id": 210,
            "service_tracking_id": 95,
            "file_type": "attachment",
            "disk": "public",
            "path": "https://api.example.com/uploads/service-tracking/brief_6769a1f2c3b4d.pdf",
            "original_name": "brief.pdf",
            "mime_type": "application/pdf",
            "size": 48213,
            "uploaded_by": 42,
            "uploaded_by_type": "user",
            "created_at": "2026-12-23T09:20:11.000000Z",
            "updated_at": "2026-12-23T09:20:11.000000Z"
          }
        ]
      }
    ],
    "form_data": [
      { "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }
    ]
  },
  "message": "Data Founded Successfully"
}
```

- `owner` and `user` describe the same account. For an organization, both hold `id`, `name` (the organization title), `email` and `image` (its logo); `owner` also has `account_type`.
- `invoice` is `null` while the order has none. `invoice.total` and `service.price` are numbers here. `invoice.status` takes the invoice statuses listed for [`/api/service-orders/mine`](#get-apiservice-ordersmine).
- `service.image` is the page's first gallery image, or `null` when the page has none.
- `trackings[].files` are the files a buyer or admin attached (`file_type`: `design_file` for images, `attachment` otherwise). `disk` is `public` or `public_path` depending on who added the file; use `path`, the full URL.
- `form_data` lists the items found at `metadata.items.metadata`; it is `[]` when the answers are stored elsewhere.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "You can only view your own orders."}` | Not the owner and not an admin |
| 404 | Laravel's model message | No such order |

---

## Temp uploads

### POST /api/uploads/temp

Adds one file to an order the caller owns. `multipart/form-data`.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `service_order_id` | integer | required, must exist in `service_orders.id` | The order must belong to the caller |
| `file` | file | required, file, max 10240 KB, MIME type `image/jpeg`, `image/png`, `image/gif`, `image/webp`, `application/pdf`, `application/msword`, `application/vnd.openxmlformats-officedocument.wordprocessingml.document`, `application/vnd.ms-excel`, `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` | One file per request. GIF is accepted here, unlike `files[]` on the order |

```http
POST /api/uploads/temp
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

service_order_id=118
file=(brand-guide.pdf)
```

#### 201 Created

```json
{
  "success": true,
  "message": "File uploaded successfully",
  "data": {
    "id": "9b1f3c2e-6a47-4d0b-9a8e-2f5c7d1e4b60",
    "original_name": "brand-guide.pdf",
    "mime_type": "application/pdf",
    "size": 1048576,
    "expires_at": "2026-12-24 09:30:00"
  }
}
```

- `id` is the upload's UUID. Keep it to delete the file before it is published.
- `expires_at` is UTC in `Y-m-d H:i:s` form, 24 hours after the upload. See [Step 5](#step-5-files-added-after-the-order) for when the file is published or pruned.
- The file is not public and has no URL until it is published onto a tracking.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape, for example `{"message": "...", "errors": {"file": ["The file must not be greater than 10MB."]}}` | A rule failed. Messages: `A file is required.`, `The uploaded item must be a file.`, `The file must not be greater than 10MB.`, `The file type is not allowed. Allowed types: images (JPEG, PNG, GIF, WebP), PDF, Word, Excel.`; a missing or unknown order gets Laravel's `required` or `exists` message |
| 422 | `{"success": false, "message": "Invalid file upload."}` | The upload did not arrive whole. Other texts from the same check: `File size exceeds maximum allowed size of 10MB.`, `File type not allowed. Allowed types: images, PDF, Word, Excel.` |
| 403 | `{"message": "This action is unauthorized."}` | The order belongs to another account |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | The shared `orders` limit |

### DELETE /api/uploads/temp/{uuid}

Deletes a file that is not published yet. Signed in; the order owner only.

```json
{ "success": true, "message": "File deleted successfully." }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"success": false, "message": "File not found or already attached."}` | No such UUID, already published (the pending row is removed when published), or the order belongs to another account |

---

## Service trackings (user)

A tracking row, as these routes return it:

```json
{
  "id": 95,
  "service_id": 7,
  "user_id": 42,
  "user_type": "user",
  "service_order_id": 118,
  "invoice_id": 301,
  "status": "in_progress",
  "current_phase": "planning",
  "metadata": { "initial_setup": true },
  "start_time": "2026-12-23T12:00:00.000000Z",
  "end_time": null,
  "created_at": "2026-12-23T09:20:11.000000Z",
  "updated_at": "2026-12-23T12:00:00.000000Z"
}
```

Relations, when a route loads them: `service` is the whole service page row (as in `/api/service-orders/mine`, without `gallery_images`), `invoice` is the whole invoice row or `null`, and `order` is the service order row named by `service_order_id` (as in `/api/service-orders/mine`, without `tracking_count`, `service` and `invoice`), or `null` for a tracking without an order. For the order's files and `form_data`, use `GET /api/service-orders/{serviceOrder}`.

### GET /api/service-trackings/mine

The caller's trackings, newest first, with `service`, `order` and `invoice`.

| Query | Type | Notes |
| --- | --- | --- |
| `status` | string | `pending`, `in_progress`, `completed`, `cancelled` |
| `current_phase` | string | A phase name |
| `active_only` | boolean | `pending` and `in_progress` only |
| `per_page` | integer | Default 10, 1 to 100 |
| `page` | integer | |

200 OK, a raw Laravel paginator inside `data`:

```json
{
  "success": true,
  "data": {
    "current_page": 1,
    "data": [
      { "id": 95, "service_id": 7, "status": "in_progress", "current_phase": "planning", "...": "the tracking row", "service": { "id": 7, "slug": "logo-design", "...": "the service page row" }, "order": { "id": 118, "status": "pending", "...": "the service order row" }, "invoice": null }
    ],
    "first_page_url": "https://api.example.com/api/service-trackings/mine?page=1",
    "from": 1,
    "last_page": 1,
    "last_page_url": "https://api.example.com/api/service-trackings/mine?page=1",
    "links": [],
    "next_page_url": null,
    "path": "https://api.example.com/api/service-trackings/mine",
    "per_page": 10,
    "prev_page_url": null,
    "to": 1,
    "total": 1
  }
}
```

### GET /api/service-trackings/mine/active-count

```json
{ "success": true, "data": { "active_count": 2 } }
```

Counts the caller's `pending` and `in_progress` trackings. Use it for a badge.

### GET /api/service-trackings/{serviceTracking}

One tracking with `service`, `order`, `invoice`, and the owner as `user` (the users row without its hidden columns, as in the Auth plan's `account`) or `organization`. The owner or an admin; the admin route `GET /api/dashboard/service-trackings/{serviceTracking}` is the same.

```json
{ "success": true, "data": { "id": 95, "...": "the tracking row", "service": { "...": "page row" }, "order": { "id": 118, "...": "the service order row" }, "invoice": null, "user": { "id": 42, "name": "Mariam Al Hinai", "...": "user columns" } } }
```

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"success": false, "message": "Unauthorized access to this tracking"}` | Not the owner and not an admin |
| 404 | Laravel's model message | No such tracking |

### POST /api/service-trackings/{serviceTracking}/cancel

Cancels a `pending` tracking of the caller. No body. Sets `status: "cancelled"` and `end_time`. The order itself keeps its status.

```json
{ "success": true, "message": "Tracking cancelled successfully", "data": { "id": 95, "status": "cancelled", "end_time": "2026-12-23T13:40:00.000000Z", "...": "the tracking row" } }
```

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"success": false, "message": "Unauthorized access to this tracking"}` | Not the caller's tracking (admins too) |
| 400 | `{"success": false, "message": "Only pending trackings can be cancelled"}` | Already started, completed or cancelled |

### GET /api/service-orders/{orderId}/tracking

The first tracking of an order, with `service` and `invoice`. The owner only.

```json
{ "success": true, "data": { "id": 95, "service_order_id": 118, "...": "the tracking row", "service": { "...": "page row" }, "invoice": null } }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"success": false, "message": "No tracking found for this order"}` | No tracking yet. A direct-service order has none until its payment is confirmed |
| 403 | `{"success": false, "message": "Unauthorized access to this tracking"}` | Another account's order |

### GET /api/invoices/{invoiceId}/tracking

The tracking of an invoice, by the invoice's numeric `id` (not `invoice_number`), with `service` and `order`. The owner only. A tracking has an invoice when a direct-service payment created it, or when an admin set its `invoice_id`.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"success": false, "message": "No tracking found for this invoice"}` | None |
| 403 | `{"success": false, "message": "Unauthorized access to this tracking"}` | Another account's tracking |

---

## Form submissions (user)

### POST /api/service-forms/{serviceForm}/submissions

Sends answers to a form; the server checks each against its field rules. `{serviceForm}` is the form `id`. Signed in. Use `multipart/form-data` when a field takes a file.

| Field | Type | Rules |
| --- | --- | --- |
| `fields` | object | One key per field `key`. Each value is checked with [the field rules](#server-rules-per-field-type) |
| `fields.<key>` | depends on type | Arrays for `checkbox` and `multi_select`; a file for `file_upload` and `image_upload` |

Keys not in the form are ignored.

```http
POST /api/service-forms/4/submissions
Accept: application/json
Accept-Language: en
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

fields[brand_name]=Nakhla Cafe
fields[style]=classic
fields[classic_notes]=Old Muscat doors
fields[logo_sample]=(sample.png)
```

#### 201 Created

```json
{
  "data": {
    "service_form_id": 4,
    "user_id": 42,
    "user_type": "user",
    "status": "pending",
    "updated_at": "2026-12-23T09:10:00.000000Z",
    "created_at": "2026-12-23T09:10:00.000000Z",
    "id": 57,
    "values": [
      { "id": 301, "submission_id": 57, "field_id": 15, "value": "Nakhla Cafe", "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z" },
      { "id": 302, "submission_id": 57, "field_id": 16, "value": "classic", "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z" },
      { "id": 303, "submission_id": 57, "field_id": 18, "value": "form_submissions/57/sample_6769a1f2c3b4d.png", "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z" }
    ]
  },
  "message": "Form submitted successfully"
}
```

- Only fields with a value are saved. Arrays are stored as JSON strings. A file value is a path on the public disk; the detail route turns it into a URL.
- The submission has no link to an order.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"success": false, "message": "Validation failed", "errors": {"fields.brand_name": ["Brand name is required"]}}` | A field failed. A missing required field reads `<label> is required`, with the label in the request's language; other messages are Laravel's defaults |
| 400 | `{"message": "This form is not available"}` | The form is inactive |
| 404 | Laravel's model message | No such form |

### GET /api/form-submissions/mine

The caller's submissions, newest first. Query: `status` (`pending`, `reviewed`, `approved`, `rejected`), `per_page` (default 10, 1 to 100), `page`. [`paginationResponse`](conventions.md#success-shapes) shape:

```json
{
  "data": [
    {
      "id": 57,
      "service_form_id": 4,
      "user_id": 42,
      "user_type": "user",
      "status": "pending",
      "service_tracking_id": null,
      "created_at": "2026-12-23T09:10:00.000000Z",
      "updated_at": "2026-12-23T09:10:00.000000Z",
      "form": { "id": 4, "name_ar": "موجز الشعار", "name_en": "Logo brief", "service_page_id": 7, "service_page": { "id": 7, "slug": "logo-design" } }
    }
  ],
  "pagination": { "total": 1, "per_page": 10, "current_page": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null },
  "message": ""
}
```

`form.service_page` holds the form's page `id` and `slug`.

### GET /api/form-submissions/{submission}

One submission. The owner or an admin; the admin route `GET /api/dashboard/form-submissions/{submission}` is the same.

```json
{
  "data": {
    "submission": {
      "id": 57,
      "service_form_id": 4,
      "status": "pending",
      "...": "the submission row",
      "form": { "id": 4, "service_page_id": 7, "name_ar": "موجز الشعار", "name_en": "Logo brief", "...": "the form row" },
      "values": [{ "id": 301, "field_id": 15, "value": "Nakhla Cafe", "...": "value row", "field": { "id": 15, "field_key": "brand_name", "...": "the field row" } }],
      "user": { "id": 42, "name": "Mariam Al Hinai", "...": "user columns" }
    },
    "values": [
      { "field_key": "brand_name", "field_type": "short_text", "label": "Brand name", "value": "Nakhla Cafe" },
      { "field_key": "logo_sample", "field_type": "image_upload", "label": "Logo sample", "value": "https://api.example.com/storage/form_submissions/57/sample_6769a1f2c3b4d.png" }
    ],
    "owner": { "id": 42, "name": "Mariam Al Hinai", "...": "user columns" }
  },
  "message": "Data Founded Successfully"
}
```

Show `data.values`: labels follow `Accept-Language`, files are full URLs, `checkbox` and `multi_select` values are arrays.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "Unauthorized"}` | Not the owner and not an admin |
| 404 | Laravel's model message | No such submission |

---

## Admin: service pages

### GET /api/dashboard/service-pages

All pages, any status. [`paginationResponse`](conventions.md#success-shapes), `per_page` default 15 (1 to 100).

| Query | Notes |
| --- | --- |
| `category_id`, `type`, `status`, `min_price`, `max_price`, `search` (slug) | As the public list, plus `status` (`active`, `inactive`) |
| `is_active` | boolean |
| `from_date`, `to_date` | `created_at` dates, `Y-m-d` |
| `sort_by` | `created_at`, `price`, `order`, `slug`, `updated_at`; anything else sorts by `order` |
| `sort_order` | `desc`, anything else is `asc` |

Each item: `id`, `slug`, `is_active`, `title` (hero title in the request language), `image` (first gallery image), `price`, `price_before_discount`, `type`, `payment_type`, `category` (`id`, `title_en`, `title_ar`, `icon_name`, `image`), `order`, `status`, `created_at`, `updated_at`.

### GET /api/dashboard/service-pages/{id}

The raw page with every section, for the edit form. Section names are snake_case and keep both languages:

```json
{
  "data": {
    "id": 7,
    "slug": "logo-design",
    "price": "150.00",
    "...": "the other service page columns",
    "hero_section": { "id": 7, "service_page_id": 7, "badge_ar": "الأكثر طلبا", "badge_en": "Best seller", "title_ar": "...", "title_en": "Logo design", "...": "hero columns", "hero_image": "https://api.example.com/images/service-pages/hero_6769a1f2c3b4d.jpg", "background_image": null },
    "problem_section": { "id": 3, "title_en": "...", "items": [{ "id": 9, "icon": "eye-off", "title_en": "...", "order": 0 }] },
    "solution_section": { "id": 3, "title_en": "...", "features": [{ "id": 11, "feature_key": "brand-kit", "icon": "palette", "color": "#0f766e", "order": 0, "preview_image": null }] },
    "gallery_images": [{ "id": 31, "path": "https://api.example.com/images/service-pages/gallery/logo_6769a1f2c3b4d.png", "alt_ar": "شعار المقهى", "alt_en": "Cafe logo", "order": 0 }],
    "stats": [{ "id": 5, "number": "250+", "label_ar": "شعار", "label_en": "Logos delivered", "order": 0 }],
    "testimonials": [{ "id": 8, "name_ar": "سالم", "name_en": "Salim Al Harthy", "text_ar": "...", "text_en": "Fast and clear.", "rating": 5, "avatar": null, "order": 0 }],
    "cta_section": { "id": 6, "testimonial_title_en": "What clients say", "cta_title_en": "Ready to start?", "...": "cta columns" },
    "category": { "id": 3, "title_en": "Design", "...": "category columns" },
    "contact_messages": [{ "id": 14, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "phone": "+96891234567", "message": "Can you deliver the logo within a week?", "status": "pending", "service_page_id": 7, "created_at": "2026-12-22T18:00:00.000000Z", "updated_at": "2026-12-22T18:00:00.000000Z" }],
    "video": null,
    "form": { "id": 4, "name_ar": "موجز الشعار", "name_en": "Logo brief", "version": 3, "is_active": true, "fields": [{ "id": 15, "field_key": "brand_name", "field_type": "short_text", "...": "field columns" }] }
  },
  "message": "Data Founded Successfully"
}
```

`contact_messages` is the only place the dashboard reads a page's contact messages; there is no separate list route. Their `status` is `pending`, `processing` or `completed`.

`form` here is the page's first form, active or not; the public routes show only an active one.

A missing id answers `404` with Laravel's model message.

### POST /api/dashboard/service-pages and PUT /api/dashboard/service-pages/{id}

Creates or updates a page with all its sections. Send `multipart/form-data`; for the update send `POST /api/dashboard/service-pages/{id}` with `_method=PUT` (see [conventions.md](conventions.md#files)). Each section can be a JSON string; the request decodes it before validation.

Main fields:

| Field | Store rules | Update rules |
| --- | --- | --- |
| `slug` | required, string, max 255, unique | sometimes, required, string, max 255, unique except this page |
| `price`, `price_before_discount` | required, numeric | sometimes, numeric |
| `type` | required, `one_time` or `subscription` | sometimes, same values |
| `payment_type` | required, `direct` or `after_deal` | sometimes, same values |
| `status` | required, `active` or `inactive` | sometimes, same values |
| `order` | required, integer, not used by another page | sometimes, integer, not used by another page |
| `category_id` | required, integer, must exist in `service_categories.id` | sometimes, must exist in `service_categories.id` |
| `is_active` | boolean | boolean |
| `whatsapp_number` | nullable, string, max 255 | same |
| `hero_image` | required, image, `jpg, jpeg, png, webp`, max 5120 KB | nullable, same file rules. Replaces the old image |
| `hero_background_image` | nullable, image, `jpg, jpeg, png, webp`, max 5120 KB | same. Replaces the old image. Shown as `hero.backgroundImage` on the public page |

Sections (each is an object; on update, a section that is not sent stays as it is):

| Section | Keys | Rules from the request |
| --- | --- | --- |
| `hero_section` | `badge_*`, `title_*`, `subtitle_*`, `description_*`, `watch_btn_*`, `explore_btn_*` (`_ar` and `_en`) | Store: required, with both languages of `badge`, `title`, `subtitle` (max 255) and `description` (string). Update: the same keys are required when sent. Both: `watch_btn_*` and `explore_btn_*` nullable, max 100. The images are the separate `hero_image` and `hero_background_image` files; on update, either file can be sent without `hero_section`. A page that has no hero section yet needs `hero_image` with its first one (422 on `hero_image`) |
| `problem_section` | `title_*`, `subtitle_*`, `items[]` of `icon` (max 50), `title_*` (max 255), `description_*`, `order` | Update: up to 10 items, each checked. On update, sending `items` replaces all items |
| `solution_section` | `title_*`, `subtitle_*`, `cta_text_*` (max 100), `features[]` of `id` (to keep one), `feature_key`, `icon` (max 50), `color` (max 50), `title_*`, `description_*`, `order`, `preview_image` (file or URL) | Up to 10 features. On update, features whose `id` is not sent are deleted |
| `gallery_images` | list of `{id?, alt_ar, alt_en, order}`, up to 20; the file of item `i` in `gallery_images[i][file]` or `gallery_images_files[i]` (up to 20) | Store and update: alt nullable, max 255; order nullable integer; each file an image, `jpg, jpeg, png, webp`, max 5120 KB. An item with an existing `id` updates that image; one without needs a file. Files without a `gallery_images` item are not saved |
| `deleted_images` | list of `{id, path}` | Update only. Deletes those gallery images and their files |
| `stats` | list of `{number (max 50), label_ar, label_en (max 100), order}` | Up to 10. On update, sending `stats` replaces all stats |
| `testimonials` | list of `{id?, name_*, text_*, rating (1 to 5), avatar (file or URL), order}` | Up to 20. Update checks each item (name max 255, text, rating); on update, items whose `id` is not sent are deleted |
| `cta_section` | `testimonial_title_*`, `cta_title_*`, `cta_subtitle_*`, `cta_button1_*`, `cta_button2_*` | object |
| `form` | `title: {ar, en}`, `fields[]` | See below |

To upload a testimonial avatar or a feature preview image as a file, send that section as nested form fields (`testimonials[0][avatar]`), not as one JSON string.

`form.fields[]` items: `name` (the field key), `type` (`text`, `textarea`, `email`, `image`, `file`, `number`, `dropdown`, `checkbox`, `radio`, or a stored type name), `label: {ar, en}`, `placeholder: {ar, en}`, `required`, `order`, `options` (list of `{value, label_ar, label_en}`), `width` (default `full`), `rows`, `accept`. On update, fields are matched by `name`: missing ones are deleted, and the form `version` goes up by 1. A new form is created active.

Answers:

- Store: `201`, update: `200`, both `{"data": <page with its sections and contact_messages>, "message": "Data Founded Successfully"}`, without `video` and `form` (read them with the GET).

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape | A rule failed |
| 400 | `{"message": "Another page already has this order number."}` | Another page has this `order`. In the request's language |
| 404 | Laravel's model message | Update only: no page with this id |
| 500 | `{"message": "Server Error"}` | Server error |

### DELETE /api/dashboard/service-pages/{id}

Deletes a page that has no orders and no trackings, with its sections, its images, its forms and its contact messages. Confirm with the admin first.

```json
{ "data": [], "message": "Service page deleted successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 409 | `{"message": "This service page has orders. Set its status to inactive instead of deleting it."}` | The page has orders or trackings. In the request's language. Offer `status: "inactive"` instead |
| 404 | Laravel's model message | No page with this id |

---

## Admin: service contact messages

### PUT /api/dashboard/service-messages/{message}

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, `pending`, `processing` or `completed` |

200: `{"data": <the message row>, "message": "Data Founded Successfully"}`. An invalid `status` answers 422 in the Laravel default shape. A missing message answers `404`.

### DELETE /api/dashboard/service-messages/{message}

200: `{"data": <the deleted message row>, "message": "Data Founded Successfully"}`.

---

## Admin: service categories

Store and update take `multipart/form-data`; for the update send `POST` with `_method=PUT`. All three write routes use the `BaseFormRequest` 422 shape.

### POST /api/dashboard/service-categories

| Field | Type | Rules |
| --- | --- | --- |
| `title_en`, `title_ar` | string | required, max 255 |
| `bg_color` | string | required, a hex color `#abc` or `#aabbcc` |
| `icon_name` | string | required, max 255 |
| `image` | file | required, image, `jpg, jpeg, png, webp`, max 5120 KB |
| `is_active` | boolean | optional; `1` or `0` in multipart. Without it the category starts inactive |

201: `{"data": <the category row>, "message": "Data Founded Successfully"}`, with every column of the [category row](#service-categories-public), `is_active` included (`0` or `1`). A category created inactive stays hidden from the public lists until `PUT .../state` turns it on.

### PUT /api/dashboard/service-categories/{id}

| Field | Type | Rules |
| --- | --- | --- |
| `title_en`, `title_ar`, `icon_name` | string | sometimes, max 255 |
| `bg_color` | string | sometimes, a hex color `#abc` or `#aabbcc` |
| `image` | file | sometimes, image, `jpg, jpeg, png, webp`, max 5120 KB. Replaces the old image |

200 with the category. A missing id answers `404` with Laravel's model message.

### PUT /api/dashboard/service-categories/{id}/state

| Field | Type | Rules |
| --- | --- | --- |
| `is_active` | boolean | required |

200 with the category. A missing id answers `404`.

### GET /api/dashboard/service-categories/{id}

200 with the category; `404` with Laravel's model message when missing.

### GET /api/dashboard/service-categories/search

| Query | Notes |
| --- | --- |
| `query` | Matches `title_ar` (Arabic letter variants match each other) or `title_en` |

[`paginationResponse`](conventions.md#success-shapes), 30 a page. Without `query`: `422 {"message": "Enter a search term."}`, in the request's language.

### DELETE /api/dashboard/service-categories/{id}

200: `{"data": {"name": "Design"}, "message": "Data Founded Successfully"}`. Pages in the category keep existing with `category_id: null`. A missing id answers `404` with Laravel's model message.

---

## Admin: service orders

### GET /api/dashboard/service-orders

[`paginationResponse`](conventions.md#success-shapes), `per_page` default 15 (1 to 100). Items are order rows as in `/api/service-orders/mine`, with `service` (page row plus `first_image`), `invoice`, `owner` (`id`, `name`, `email`, `image`, `account_type`) and `tracking_count`. Answers `404 {}` when nothing matches; this may change after the owner decides how empty lists answer.

| Query | Rules | Notes |
| --- | --- | --- |
| `status`, `payment_status`, `subscription_status` | nullable, string, max 50 | Exact match |
| `user_type` | nullable, `user` or `organization` | Exact match |
| `user_id`, `service_id` | nullable, integer | `service_id` is the page id |
| `order_type` | nullable, `0` or `1` | Matches `is_deal`: `1` for orders an admin prices (after-deal), `0` for orders bought at checkout |
| `date_from`, `date_to` | nullable, date | `created_at` dates |
| `sort_by` | nullable, `id`, `created_at`, `updated_at`, `status`, `payment_status` or `price_after_deal` | Default `created_at` |
| `sort_order` | nullable, `asc` or `desc` | Default `desc` |

A value outside these rules answers 422 in the `BaseFormRequest` shape, for example `{"errors": {"sort_by": "The selected sort by is invalid."}}`.

### GET /api/dashboard/service-orders/options

```json
{
  "data": {
    "statuses": ["pending", "confirmed", "in_progress", "on_hold", "completed", "canceled", "refunded"],
    "payment_statuses": ["pending", "paid", "failed"],
    "subscription_statuses": ["active", "expired"],
    "user_types": ["user", "organization"]
  },
  "message": "Data Founded Successfully"
}
```

### PUT /api/dashboard/service-orders/{serviceOrder}/status

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, one of the `statuses` above |

200: `{"data": {"id", "status", "metadata", "owner", "is_deal", "created_at", "form_data"}, "message": "Data Founded Successfully"}`. `owner` is the whole account row here. An invalid `status` answers 422 in the Laravel default shape. The order's trackings do not change.

### POST /api/dashboard/service-orders/invoices

Prices an after-deal order. Laravel default 422 shape.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `order_id` | integer | required, integer, must exist in `service_orders.id` | The order to price |
| `total_invoice` | number | required, numeric, min 0 | Becomes the order's `price_after_deal` |
| `before_discount`, `discount` | number | nullable, numeric, min 0 | |
| `tax_amount` | number | nullable, numeric, min 0 | Saved on the invoice |
| `ref_code` | string | nullable, must be a promoter `referral_code` | |
| `invoice_type` | string | required, `service` or `deal_service` | Send `deal_service` |

Other fields, such as `invoice_number`, `user_id` or `user_type`, are ignored. The invoice is billed to the account that placed the order. Its number is generated; it is `pending`, `payment_method: "stripe"`, in the Stripe currency (`STRIPE_CURRENCY`, upper case). The order gets this invoice in `invoice_id`, `price_after_deal` and `deal_status: "pending"`.

201: `{"data": <the invoice row>, "message": "Data Founded Successfully"}`.

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape | A rule failed |
| 409 | `{"message": "This order already has an invoice."}` | The order already has an invoice |

The buyer's checkout charges `price_after_deal` with an invoice of its own; this invoice stays `pending` (see [Step 4](#step-4-placing-the-order)).

---

## Admin: service trackings

Tracking routes answer `{"success": true, ...}`, except the create route. Their Form Requests use the Laravel default 422 shape.

### GET /api/dashboard/service-trackings

`{"success": true, "data": <raw paginator>}` with `service`, `order` and `invoice`. Query: `status`, `current_phase`, `service_id`, `user_type`, `user_id`, `from_date`, `to_date`, `sort_by` (`created_at`, `updated_at`, `status`, `current_phase`; others fall back to `created_at`), `sort_order` (`asc`, else `desc`), `per_page` (default 15).

### POST /api/dashboard/service-trackings

| Field | Type | Rules |
| --- | --- | --- |
| `service_id` | integer | required, must exist in `service_pages.id` |
| `user_id` | integer | required |
| `user_type` | string | required, `user` or `organization` |
| `service_order_id` | integer | nullable, must exist in `service_orders.id`. The order this tracking follows |
| `invoice_id` | integer | nullable, must exist in `invoices.id` |
| `status` | string | nullable, a tracking status; default `pending` |
| `current_phase` | string | nullable, a phase; default `initiation` |
| `metadata` | any | nullable |
| `start_time`, `end_time` | date | nullable; `end_time` after or equal to `start_time`. `start_time` is set to now whatever is sent |
| `files`, `files.*` | files | nullable array; each file max 10240 KB, the temp-upload MIME types. Saved as tracking files with a public URL |

Every pending upload of `service_order_id` is published onto the new tracking, beside the `files` sent with it. Send `multipart/form-data` when there are files. The user named by `user_id`/`user_type` gets a notification.

201: `{"data": <tracking row with files>, "message": "Data Founded Successfully"}`. Messages for the custom rules: `Service is required`, `Selected service does not exist`, `User is required`, `User type is required`, `User type must be either user or organization`, `Invalid status value`, `Invalid phase value`, `End time must be after or equal to start time`.

### PUT /api/dashboard/service-trackings/{serviceTracking}

All fields optional (`sometimes`): `service_id`, `user_id`, `user_type`, `status`, `current_phase` with the rules above; `invoice_id` (nullable, exists); `service_order_id` (nullable, must exist in `service_orders.id`); `metadata` (nullable, array); `start_time`, `end_time` (nullable, date); `files[]` (each max 10240 KB, the temp-upload MIME types). New files are saved as tracking files with a public URL. With files, send `POST` with `_method=PUT`.

200: `{"success": true, "message": "Service tracking updated successfully", "data": <tracking with service, order, invoice>}`.

### PUT /api/dashboard/service-trackings/{serviceTracking}/status

| Field | Rules |
| --- | --- |
| `status` | required, `pending`, `in_progress`, `completed`, `cancelled` |

Going from `pending` to `in_progress` sets `start_time`; `completed` or `cancelled` sets `end_time`. 200: `{"success": true, "message": "Status updated successfully", "data": <tracking>}`. Messages: `Status is required`, `Status must be one of: pending, in_progress, completed, cancelled`.

### PUT /api/dashboard/service-trackings/{serviceTracking}/phase

| Field | Rules |
| --- | --- |
| `current_phase` | required, a phase name |

200: `{"success": true, "message": "Phase updated successfully", "data": <tracking>}`. Messages: `Phase is required`, `Phase must be one of: initiation, planning, execution, monitoring, review, delivery, support`.

### POST /api/dashboard/service-trackings/{serviceTracking}/advance-phase

No body. 200: `{"success": true, "message": "Advanced to phase: planning", "data": <tracking>}`. At `support`: `400 {"success": false, "message": "Already at the final phase"}`.

### DELETE /api/dashboard/service-trackings/{serviceTracking}

200: `{"success": true, "message": "Service tracking deleted successfully"}`. Its file rows go too.

### GET /api/dashboard/service-trackings/statistics

Query: `from_date`, `to_date`.

```json
{
  "success": true,
  "data": {
    "total": 14,
    "pending": 3,
    "in_progress": 6,
    "completed": 4,
    "cancelled": 1,
    "by_phase": { "initiation": 3, "planning": 2, "execution": 4, "monitoring": 0, "review": 1, "delivery": 3, "support": 1 },
    "by_service": [{ "service_id": 7, "count": 9, "service": { "id": 7, "slug": "logo-design" } }]
  }
}
```

### GET /api/dashboard/service-trackings/options

```json
{
  "success": true,
  "data": {
    "statuses": ["pending", "in_progress", "completed", "cancelled"],
    "phases": ["initiation", "planning", "execution", "monitoring", "review", "delivery", "support"],
    "user_types": ["user", "organization"]
  }
}
```

---

## Admin: service forms and fields

### Forms

A form row: `id`, `service_page_id`, `name_ar`, `name_en`, `description_ar`, `description_en`, `version`, `is_active` (boolean), `created_at`, `updated_at`.

| Route | Body or query | Answer |
| --- | --- | --- |
| `GET /api/dashboard/service-forms` | Query `service_page_id`, `is_active`, `search` (Arabic or English name), `per_page` (default 15) | [`paginationResponse`](conventions.md#success-shapes); items with `service_page` (`id`, `slug`) and `fields`, newest first |
| `POST /api/dashboard/service-forms` | Fields below | `201 {"data": <form with fields>, "message": "Service form created successfully"}` |
| `GET /api/dashboard/service-forms/{serviceForm}` | — | `200` form with `service_page` and `fields` |
| `PUT /api/dashboard/service-forms/{serviceForm}` | Fields below, all optional | `200 {"data": <form with fields>, "message": "Service form updated successfully"}`; `version` goes up by 1 |
| `DELETE /api/dashboard/service-forms/{serviceForm}` | — | `200 {"data": [], "message": "Service form deleted successfully"}`. Its fields, submissions and answers are deleted too |
| `POST /api/dashboard/service-forms/{serviceForm}/duplicate` | — | `201 {"data": <new form with fields>, "message": "Service form duplicated successfully"}`. The copy is inactive, `version` 1, same page |
| `POST /api/dashboard/service-forms/{serviceForm}/toggle-active` | — | `200 {"data": <form>, "message": "Form activated"}` or `"Form deactivated"` |

| Field | Store rules | Update rules |
| --- | --- | --- |
| `service_page_id` | required, must exist in `service_pages.id` | sometimes, exists |
| `name_ar`, `name_en` | required, string, max 255 | sometimes, string, max 255 |
| `description_ar`, `description_en` | nullable, string | same |
| `is_active` | nullable, boolean; leave it out for the default `true` | nullable, boolean |

Store messages: `Service page is required`, `Selected service page does not exist`, `Arabic name is required`, `English name is required`. Both public routes show a page's first active form, so keep one active form per page.

### Fields

A field row: `id`, `service_form_id`, `field_key`, `field_type`, `label_ar`, `label_en`, `placeholder_ar`, `placeholder_en`, `options` (object or `null`), `validation_rules` (object or `null`), `order`, `visibility_logic` (object or `null`), `is_required` (boolean), `created_at`, `updated_at`.

| Route | Answer |
| --- | --- |
| `GET /api/dashboard/service-forms/{serviceForm}/fields` | `200` fields sorted by `order` |
| `POST /api/dashboard/service-forms/{serviceForm}/fields` | `201 {"data": <the saved field>, "message": "Field added successfully"}`. Without `order`, it goes last. The form `version` goes up |
| `GET /api/dashboard/service-form-fields/{serviceFormField}` | `200` the field |
| `PUT /api/dashboard/service-form-fields/{serviceFormField}` | `200 {"data": <field>, "message": "Field updated successfully"}`. The form `version` goes up |
| `DELETE /api/dashboard/service-form-fields/{serviceFormField}` | `200 {"data": [], "message": "Field deleted successfully"}`. Saved answers to this field are deleted too |
| `PUT /api/dashboard/service-forms/{serviceForm}/fields/order` | `200 {"data": <fields sorted>, "message": "Fields reordered successfully"}` |
| `GET /api/dashboard/service-form-fields/types` | Below |

Store fields (`StoreServiceFormFieldRequest`):

| Field | Rules |
| --- | --- |
| `field_key` | required, string, max 100, `^[a-z][a-z0-9_]*$`, unique within this form (422 `Field key already exists in this form`) |
| `field_type` | required, one of the types from `/types` |
| `label_ar`, `label_en` | required, string, max 255 |
| `placeholder_ar`, `placeholder_en` | nullable, string, max 255 |
| `options` | nullable, object; `options.choices` nullable array of `{value, label_ar, label_en}` (all strings, required when `choices` is sent) |
| `validation_rules` | nullable, object: `min_length` (integer ≥ 0), `max_length` (integer ≥ 1), `min_value`, `max_value` (numeric), `pattern` (string), `file_size_kb` (integer ≥ 1), `mime_types` (array, for example `["application/pdf", "image/png"]`), `min_date`, `max_date` (date) |
| `order` | nullable, integer ≥ 0 |
| `visibility_logic` | nullable, object: `depends_on` (string, required with it), `condition` (required with it: `equals`, `not_equals`, `contains`, `not_empty`, `empty`), `value` |
| `is_required` | nullable, boolean |

Messages: `Field key is required`, `Field key must start with a letter and contain only lowercase letters, numbers, and underscores`, `Field key already exists in this form`, `Field type is required`, `Invalid field type`, `Arabic label is required`, `English label is required`.

Update (`UpdateServiceFormFieldRequest`): the same fields, all optional; `validation_rules` and `visibility_logic` are any object (their keys are not checked); `field_key` must be unique within the field's own form, this field aside (message `Field key already exists in this form`).

Reorder body (inline validation, Laravel default 422 shape):

```json
{ "fields": [{ "id": 15, "order": 0 }, { "id": 16, "order": 1 }] }
```

`fields` required array; each `id` required and in `service_form_fields.id`, each `order` required integer ≥ 0. Ids of another form are skipped.

Types:

```json
{
  "data": {
    "field_types": ["short_text", "long_text", "email", "number", "dropdown", "checkbox", "radio", "file_upload", "image_upload", "url", "date", "multi_select", "phone", "time", "datetime"],
    "visibility_conditions": ["equals", "not_equals", "contains", "not_empty", "empty"]
  },
  "message": "Data Founded Successfully"
}
```

---

## Admin: form submissions

| Route | Answer |
| --- | --- |
| `GET /api/dashboard/form-submissions` | [`paginationResponse`](conventions.md#success-shapes), newest first, `per_page` default 15. Query: `service_form_id`, `status`, `user_type`, `from_date`, `to_date`. Items have `form` (`id`, `name_ar`, `name_en`, `service_page_id`, `service_page: {id, slug}`) |
| `GET /api/dashboard/form-submissions/statistics` | `{"data": {"total", "pending", "reviewed", "approved", "rejected", "by_form": [{"service_form_id", "count", "form": {"id", "name_en"}}]}, "message": "Data Founded Successfully"}`. Query: `service_form_id`, `from_date`, `to_date`; they apply to every count, `by_form` included |
| `GET /api/dashboard/form-submissions/{submission}` | As [the user detail](#get-apiform-submissionssubmission) |
| `PUT /api/dashboard/form-submissions/{submission}/status` | Body `status`: `pending`, `reviewed`, `approved`, `rejected`. `200 {"data": <submission>, "message": "Status updated successfully"}`. An invalid value answers 422 in the Laravel default shape |
| `DELETE /api/dashboard/form-submissions/{submission}` | `200 {"data": [], "message": "Submission deleted successfully"}`. Uploaded answer files are deleted from disk |

---

## Frontend notes

- Branch the order button on the page's `payment_type`: `direct` goes to the Billing checkout, `after_deal` to `POST /api/service-orders`.
- Send `metadata` on `POST /api/service-orders` as an object (a JSON string in multipart), and put form answers at `items.metadata` so the order detail shows them in `form_data`. Only active `after_deal` pages can be ordered there; handle the 422 on `service_id`.
- The server validates form answers only on form submissions. Validate the order form in the frontend with the field rules, and apply `visibility` yourself.
- Uploads need an order: use `files[]` with the order, and `POST /api/uploads/temp` only for files added later. An added file stays private until the order's payment is confirmed (direct or after-deal) or an admin creates a tracking for the order.
- Several lists answer `404 {}` when empty (`/api/service-orders/mine`, the category lists, the admin order list). Show an empty state, not an error. This may change after the owner decides how empty lists answer.
- Response envelopes differ by route: `{"data", "message"}`, `{"success", "data"}`, a raw paginator inside `data`, or `{"data", "pagination", "message"}`. Each section above shows which.
- Money comes as two-decimal strings on raw rows (`"150.00"`) and as numbers in `ServiceOrderResource` (`150`).
- A service page with orders or trackings cannot be deleted (409). Offer to set it `inactive` instead.
- After a direct-service payment, poll [the Billing invoice status](billing.md#get-apipaymentinvoicesinvoicenumberstatus) until it is `paid`, then load `/api/service-orders/mine`: the tracking exists only after the webhook ran.
- Deprecated aliases, do not call: `/api/add-service-message`, `/api/service/{slug}/form`, `/api/public-service-categories`, `/api/all-service-categories`, `/api/all-service-public-categories`, `/api/store-service-order`, `/api/user-service-orders`, `/api/user-service-orders/{id}`, `/api/my-service-trackings`, `/api/my-service-trackings/{id}`, `/api/my-active-trackings-count`, `/api/cancel-my-tracking/{id}`, `/api/tracking-by-order/{id}`, `/api/tracking-by-invoice/{id}`, `/api/submit-service-form/{id}`, `/api/my-form-submissions`, `/api/my-form-submission/{id}`, and every admin path in `routes/api/services.php` outside `/api/dashboard/...`.

## Checklist for the frontend agent

- [ ] Services list page with category filter (`/api/service-categories/featured` or `/all`) and price filter
- [ ] Service page from `/api/service-pages/{id}`, all sections, WhatsApp button when `whatsapp_number` is set
- [ ] Contact form posting to `/api/service-messages`, with 422 field errors and the 429 wait
- [ ] Order form built from `/api/service-pages/{slug}/form`: every field type, client-side rules, `visibility`
- [ ] Direct service: checkout call with `data_type=service`, `service_metadata`, `files[]`, then redirect to Stripe
- [ ] After-deal service: `POST /api/service-orders` with `metadata` and `files[]`, and the 422 for a page that cannot be ordered; "waiting for price" state until `price_after_deal` is set; then checkout with `data_type=deal_service`
- [ ] Add-file control on an order (`/api/uploads/temp`, delete by `id`), showing `expires_at`
- [ ] "My orders" list with the `404 {}` empty state, and order detail with invoice, trackings, files and `form_data`
- [ ] Tracking timeline with status and phase, active-count badge, cancel button for `pending` trackings
- [ ] "My form submissions" list and detail, if the site uses standalone form submissions
- [ ] Dashboard: service pages list, editor (multipart, `_method=PUT`, hero and background images) and delete, with the 409 for a page that has orders
- [ ] Dashboard: categories (create with optional `is_active`, edit, on/off, search, delete), contact messages status
- [ ] Dashboard: orders list with filters and options, order status, invoice creation for after-deal orders (409 when already priced)
- [ ] Dashboard: trackings list, create and update with files, status, phase, advance, statistics
- [ ] Dashboard: forms and fields editor (types, reorder, duplicate, toggle), submissions list, statistics and status
