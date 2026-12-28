# Services: frontend integration plan

Service pages and their categories, the contact form on a service page, service forms and their submissions, service orders, their tracking, and the files added to an order. Admin screens for all of these.

- Routes: `routes/api/services.php`
- Controllers: `app/Http/Controllers/Services/` (`ServicePageController`, `ServiceCategoryController`, `ServicePageContactMessageController`, `ServiceFormController`, `ServiceFormFieldController`, `ServiceFormSubmissionController`, `ServiceOrderController`, `ServiceTrackingController`, `TempUploadController`)
- Requests: `app/Http/Requests/Services/`, plus `App\Http\Requests\Billing\CreateServiceOrderInvoiceRequest` and the category requests in `app/Http/Requests/Content/`
- Resources: `App\Http\Resources\Services\ServicePageResource`, `App\Http\Resources\Services\ServiceOrderResource`
- Services: `app/Services/Services/` (`ServicePageService`, `StoreServiceOrderService`, `TempUploadService`) and `App\Services\Billing\PendingOrderFileStore`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

This file is long. Read [Endpoints](#endpoints) and [The ordering flow](#the-ordering-flow) first, then search for the heading of the endpoint you are building.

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

Examples in this plan use one token for a buyer (`12|...`) and one for an admin (`3|...`).

These answers can come from many routes, so the sections below do not repeat all of them:

| Status | Body | From |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | Every signed-in and admin route, without a valid token |
| 403 | `{"message": "Access denied. Admins only."}` | Every admin route, for any other account. It comes before the 404 for an unknown id |
| 404 | `{"message": "No query results for model [App\\Models\\ServiceOrder] 999"}` | Routes with a record id in the URL. Called "Laravel's model message" below; the model name differs per route |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Every route with a rate limit, all admin routes included |
| 500 | `{"message": "Something went wrong. Please try again later."}` or `{"message": "Server Error"}` | Any route, on a server error |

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

### Empty filters and page links

- **Leave an unused filter out of the query.** The list routes other than `GET /api/dashboard/service-orders` do not validate their query. An empty value (`?status=`) still counts as a filter, so the list usually comes back empty. An empty `min_price`, `max_price`, `from_date` or `to_date` answers `500`, and so does an empty `status` or `current_phase` on the tracking lists.
- **Build page links yourself.** `next_page_url` and `prev_page_url` on every list here hold only `page`: they drop the filters, the sort and `per_page`. Send the current query again with a new `page`.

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

**After-deal services** (`payment_type: "after_deal"`) start with `POST /api/service-orders` (below). An admin then sets the price with `POST /api/dashboard/service-orders/invoices`. The buyer pays with `POST /api/payment/create-session`, `data_type: "deal_service"`, `order_id: <order id>`. Checkout refuses an order that is not a deal, is already paid, or has no price yet: 422 `{"message": "This order has nothing to pay.", "errors": {"order_id": ["This order has nothing to pay."]}}`, in the request's language. The checkout charges the order's `price_after_deal` and creates its own invoice. After payment the order gets `payment_status: "paid"`, `deal_status: "approved"` and the checkout's invoice in `invoice_id`, the files uploaded for the order are published onto its first tracking, and the page's `orders_count` goes up by 1 (`ProcessServiceDealPayment`). The invoice the admin created becomes `canceled`. If the buyer pays the same order from two payment pages, the second payment is not delivered: its invoice becomes `refund_due`.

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

That object is `metadata` on `POST /api/service-orders`, and `service_metadata` on the checkout. A flat object such as `{"brand_name": "Nakhla Cafe"}` is saved too, but `form_data` stays `[]`.

The checkout body for a direct service, with the same answers:

```http
POST /api/payment/create-session
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: application/json

{
  "data_type": "service",
  "service_id": 9,
  "service_metadata": {
    "items": {
      "metadata": [{ "key": "card_name", "label": "Name on the card", "value": "Mariam Al Hinai", "type": "text" }]
    }
  }
}
```

And for an after-deal order once it has a price:

```json
{ "data_type": "deal_service", "order_id": 118 }
```

The answer to both is in [billing.md](billing.md#post-apipaymentcreate-session).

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

An empty result is `200` with `"data": []`. The query is not validated: an unknown `type` or `category_id` gives an empty list. An empty `min_price` or `max_price` answers `500` (see [Empty filters](#empty-filters-and-page-links)).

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
        },
        {
          "key": "logo_sample",
          "type": "image_upload",
          "label": "Logo sample",
          "placeholder": null,
          "required": false,
          "validation": null,
          "options": null,
          "visibility": null,
          "order": 3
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
- `options` is `{"choices": [...]}` or `null`. A field made by the dashboard's page editor has `{"choices": []}` when it takes no choices.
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
| `file_upload` | file | `file_size_kb`; `mime_types` (only the part after `/` is used, for example `image/png` → `png`; a type whose second part is not a file extension, such as `application/msword`, refuses every file). Without `mime_types`: `pdf, doc, docx, xls, xlsx, jpg, jpeg, png, webp` |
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
| 422 | `{"message": "The email must be a valid email address.", "errors": {"email": ["The email must be a valid email address."]}}` | A rule failed. Laravel default shape |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 3 a minute or 20 a day from this IP |

---

## Service categories (public)

All three return category rows (the `service_categories` table). `is_active` is `0` or `1`. Titles are not translated: pick `title_en` or `title_ar` in the frontend. The Bearer token is optional on all three; only an admin's token changes the answer.

### GET /api/service-categories

Newest first, 30 a page (fixed; `per_page` is ignored). Active ones only, unless the token is an admin's. Query: `page`.

```http
GET /api/service-categories?page=1
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 3, "title_en": "Design", "title_ar": "تصميم", "bg_color": "#0f766e", "icon_name": "pen",
      "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png", "is_active": 1,
      "created_at": "2026-11-02T09:58:41.000000Z", "updated_at": "2026-11-02T09:58:41.000000Z"
    }
  ],
  "pagination": { "total": 1, "per_page": 30, "current_page": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null },
  "message": ""
}
```

### GET /api/service-categories/featured

The 12 newest active categories, for everyone.

```http
GET /api/service-categories/featured
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 3, "title_en": "Design", "title_ar": "تصميم", "bg_color": "#0f766e", "icon_name": "pen",
      "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png", "is_active": 1,
      "created_at": "2026-11-02T09:58:41.000000Z", "updated_at": "2026-11-02T09:58:41.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

### GET /api/service-categories/all

Every category, newest first, not paginated. Active ones only, unless the token is an admin's. The dashboard uses this one to see inactive categories.

```http
GET /api/service-categories/all
Accept: application/json
```

200 OK, the same shape as `featured`:

```json
{
  "data": [
    {
      "id": 3, "title_en": "Design", "title_ar": "تصميم", "bg_color": "#0f766e", "icon_name": "pen",
      "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png", "is_active": 1,
      "created_at": "2026-11-02T09:58:41.000000Z", "updated_at": "2026-11-02T09:58:41.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | There are no categories to return, on all three routes. Treat it as an empty list. This may change after the owner decides how empty lists answer |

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

Without files, send JSON:

```http
POST /api/service-orders
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: application/json

{
  "service_id": 7,
  "metadata": {
    "items": {
      "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }]
    }
  }
}
```

What happens, in one transaction:

1. An order with `status: "pending"`, `payment_status: "pending"`, `invoice_id: null`, `is_deal: 1`.
2. A tracking with `status: "pending"`, `current_phase: "initiation"`, `metadata: {"initial_setup": true}`.
3. Each file is saved in public `uploads/service-tracking/` and added to the tracking at once: images as `design_file`, others as `attachment`.
4. Every admin gets a notification.

### 201 Created

This is the answer to the multipart example. The JSON one has `"service_page_id": 7` and `"files": []`.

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
          },
          {
            "id": 211,
            "service_tracking_id": 95,
            "file_type": "design_file",
            "disk": "public",
            "path": "https://api.example.com/uploads/service-tracking/sketch_6769a1f2c3b4e.png",
            "original_name": "sketch.png",
            "mime_type": "image/png",
            "size": 120934,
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

The caller's orders, newest first, 15 a page (fixed; `per_page` is ignored). Signed in. Query: `page`. There are no filters.

```http
GET /api/service-orders/mine?page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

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
- For a paid subscription service, the order's subscription runs 30 days from payment. A paid one-time service also gets a `subscription_start_time`; go by `subscription_status`, which stays `null` for it.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | The caller has no orders, or `page` is past the last page. Show an empty list. This may change after the owner decides how empty lists answer |

---

## GET /api/service-orders/{serviceOrder}

One order, through `ServiceOrderResource`. Signed in; the owner or an admin. The admin route `GET /api/dashboard/service-orders/{serviceOrder}` answers the same.

```http
GET /api/service-orders/118
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

An after-deal order that has been paid and is being worked on:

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

Deletes a file that is not published yet. Signed in; the order owner only. `{uuid}` is the `id` of the upload answer.

```http
DELETE /api/uploads/temp/9b1f3c2e-6a47-4d0b-9a8e-2f5c7d1e4b60
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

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
  "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
  "status": "in_progress", "current_phase": "planning",
  "metadata": { "initial_setup": true },
  "start_time": "2026-12-23T12:00:00.000000Z", "end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
  "updated_at": "2026-12-23T12:00:00.000000Z"
}
```

Relations, when a route loads them:

- `service` is the whole service page row, without its sections or images.
- `invoice` is the whole invoice row, or `null`. A tracking of an after-deal order has no invoice of its own (`invoice_id: null`), even after the deal is paid; read the order's invoice instead.
- `order` is the service order row named by `service_order_id`, or `null` for a tracking without an order. For the order's files and `form_data`, use `GET /api/service-orders/{serviceOrder}`.

### GET /api/service-trackings/mine

The caller's trackings, newest first, with `service`, `order` and `invoice`.

| Query | Type | Notes |
| --- | --- | --- |
| `status` | string | `pending`, `in_progress`, `completed`, `cancelled` |
| `current_phase` | string | A phase name |
| `active_only` | boolean | `1` or `true` for `pending` and `in_progress` only |
| `per_page` | integer | Default 10, 1 to 100 |
| `page` | integer | |

```http
GET /api/service-trackings/mine?active_only=1&per_page=10
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK, a raw Laravel paginator inside `data`. No trackings is `200` with an empty `data.data`, not `404`:

```json
{
  "success": true,
  "data": {
    "current_page": 1,
    "data": [
      {
        "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
        "status": "in_progress", "current_phase": "planning",
        "metadata": { "initial_setup": true },
        "start_time": "2026-12-23T12:00:00.000000Z", "end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
        "updated_at": "2026-12-23T12:00:00.000000Z",
        "service": {
          "id": 7, "slug": "logo-design", "price": "150.00", "price_before_discount": "200.00", "type": "one_time",
          "payment_type": "after_deal", "status": "active", "is_active": true, "whatsapp_number": "+96891234567",
          "orders_count": 12, "order": 1, "category_id": 3, "created_at": "2026-11-02T10:00:00.000000Z",
          "updated_at": "2026-12-20T08:12:00.000000Z"
        },
        "order": {
          "id": 118, "user_id": 42, "user_type": "user", "status": "pending", "deal_status": "pending",
          "price_after_deal": "120.00", "subscription_status": null, "payment_status": "pending", "invoice_id": 301,
          "service_page_id": 7,
          "metadata": {
            "items": { "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }] }
          },
          "is_deal": 1, "subscription_start_time": null, "subscription_end_time": null,
          "created_at": "2026-12-23T09:20:11.000000Z", "updated_at": "2026-12-23T11:02:40.000000Z"
        },
        "invoice": null
      }
    ],
    "first_page_url": "https://api.example.com/api/service-trackings/mine?page=1", "from": 1, "last_page": 1,
    "last_page_url": "https://api.example.com/api/service-trackings/mine?page=1",
    "links": [
      { "url": null, "label": "&laquo; Previous", "active": false },
      { "url": "https://api.example.com/api/service-trackings/mine?page=1", "label": "1", "active": true },
      { "url": null, "label": "Next &raquo;", "active": false }
    ],
    "next_page_url": null, "path": "https://api.example.com/api/service-trackings/mine", "per_page": 10, "prev_page_url": null,
    "to": 1, "total": 1
  }
}
```

`links` is Laravel's own list of page buttons. Build the pager from `current_page` and `last_page` instead.

An unknown `status` or `current_phase` answers `200` with an empty list. An empty one (`?status=`) answers `500` (see [Empty filters](#empty-filters-and-page-links)).

### GET /api/service-trackings/mine/active-count

Counts the caller's `pending` and `in_progress` trackings. Use it for a badge.

```http
GET /api/service-trackings/mine/active-count
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "success": true, "data": { "active_count": 2 } }
```

### GET /api/service-trackings/{serviceTracking}

One tracking with `service`, `order`, `invoice` and its owner. The owner or an admin; the admin route `GET /api/dashboard/service-trackings/{serviceTracking}` answers the same.

```http
GET /api/service-trackings/95
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "success": true,
  "data": {
    "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
    "status": "in_progress", "current_phase": "planning",
    "metadata": { "initial_setup": true },
    "start_time": "2026-12-23T12:00:00.000000Z", "end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
    "updated_at": "2026-12-23T12:00:00.000000Z",
    "service": {
      "id": 7, "slug": "logo-design", "price": "150.00", "price_before_discount": "200.00", "type": "one_time",
      "payment_type": "after_deal", "status": "active", "is_active": true, "whatsapp_number": "+96891234567", "orders_count": 12,
      "order": 1, "category_id": 3, "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-12-20T08:12:00.000000Z"
    },
    "order": {
      "id": 118, "user_id": 42, "user_type": "user", "status": "pending", "deal_status": "pending", "price_after_deal": "120.00",
      "subscription_status": null, "payment_status": "pending", "invoice_id": 301, "service_page_id": 7,
      "metadata": {
        "items": { "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }] }
      },
      "is_deal": 1, "subscription_start_time": null, "subscription_end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
      "updated_at": "2026-12-23T11:02:40.000000Z"
    },
    "invoice": null,
    "user": {
      "id": 42, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "role": "user", "status": "active",
      "failed_attempts": 0, "last_login_at": "2026-12-23T09:15:02.000000Z", "last_seen_at": null, "account_type": "user",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "location": { "lat": 23.588, "lng": 58.3829 },
      "phone": "+96891234567", "country": "Oman", "gender": "female", "birth_date": "1995-04-12", "social_id": null,
      "social_type": null, "is_signed": 1, "email_verified_at": "2026-11-02T10:00:00.000000Z",
      "email_verification_expires_at": null, "created_at": "2026-11-02T09:58:41.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z"
    }
  }
}
```

For a tracking of an organization, the owner comes in `organization` instead of `user`: the whole `organizations` row, as in the Auth plan's [`account`](auth.md#post-apiauthlogin).

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"success": false, "message": "Unauthorized access to this tracking"}` | Not the owner and not an admin |
| 404 | Laravel's model message | No such tracking |

### POST /api/service-trackings/{serviceTracking}/cancel

Cancels a `pending` tracking of the caller. No body. Sets `status: "cancelled"` and `end_time`. The order itself keeps its status.

```http
POST /api/service-trackings/95/cancel
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK, the tracking row without relations:

```json
{
  "success": true, "message": "Tracking cancelled successfully",
  "data": {
    "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
    "status": "cancelled", "current_phase": "initiation",
    "metadata": { "initial_setup": true },
    "start_time": null, "end_time": "2026-12-23T13:40:00.000000Z", "created_at": "2026-12-23T09:20:11.000000Z",
    "updated_at": "2026-12-23T13:40:00.000000Z"
  }
}
```

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"success": false, "message": "Unauthorized access to this tracking"}` | Not the caller's tracking (admins too) |
| 400 | `{"success": false, "message": "Only pending trackings can be cancelled"}` | Already started, completed or cancelled |
| 404 | Laravel's model message | No such tracking |

### GET /api/service-orders/{orderId}/tracking

The first tracking of an order, with `service` and `invoice`. The owner only: an admin gets 403 here for another account's order.

```http
GET /api/service-orders/118/tracking
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "success": true,
  "data": {
    "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
    "status": "in_progress", "current_phase": "planning",
    "metadata": { "initial_setup": true },
    "start_time": "2026-12-23T12:00:00.000000Z", "end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
    "updated_at": "2026-12-23T12:00:00.000000Z",
    "service": {
      "id": 7, "slug": "logo-design", "price": "150.00", "price_before_discount": "200.00", "type": "one_time",
      "payment_type": "after_deal", "status": "active", "is_active": true, "whatsapp_number": "+96891234567", "orders_count": 12,
      "order": 1, "category_id": 3, "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-12-20T08:12:00.000000Z"
    },
    "invoice": null
  }
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"success": false, "message": "No tracking found for this order"}` | No tracking yet, or no such order. A direct-service order has none until its payment is confirmed |
| 403 | `{"success": false, "message": "Unauthorized access to this tracking"}` | Another account's order |

### GET /api/invoices/{invoiceId}/tracking

The tracking of an invoice, by the invoice's numeric `id` (not `invoice_number`), with `service` and `order`. The owner only. A tracking has an invoice when a direct-service payment created it, or when an admin set its `invoice_id`.

```http
GET /api/invoices/305/tracking
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK, here for a direct service that was just paid:

```json
{
  "success": true,
  "data": {
    "id": 97, "service_id": 9, "user_id": 42, "user_type": "user", "service_order_id": 121, "invoice_id": 305,
    "status": "pending", "current_phase": "initiation",
    "metadata": { "initial_setup": true },
    "start_time": null, "end_time": null, "created_at": "2026-12-23T14:06:12.000000Z",
    "updated_at": "2026-12-23T14:06:12.000000Z",
    "service": {
      "id": 9, "slug": "business-cards", "price": "25.00", "price_before_discount": "30.00", "type": "one_time",
      "payment_type": "direct", "status": "active", "is_active": true, "whatsapp_number": "+96891234567", "orders_count": 41,
      "order": 2, "category_id": 3, "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-12-20T08:12:00.000000Z"
    },
    "order": {
      "id": 121, "user_id": 42, "user_type": "user", "status": "pending", "deal_status": null, "price_after_deal": null,
      "subscription_status": null, "payment_status": "paid", "invoice_id": 305, "service_page_id": 9,
      "metadata": {
        "items": { "metadata": [{ "key": "card_name", "label": "Name on the card", "value": "Mariam Al Hinai", "type": "text" }] }
      },
      "is_deal": 0, "subscription_start_time": "2026-12-23 14:06:12", "subscription_end_time": null,
      "created_at": "2026-12-23T14:04:30.000000Z", "updated_at": "2026-12-23T14:06:12.000000Z"
    }
  }
}
```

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

In multipart, send each choice of a `checkbox` or `multi_select` field as its own item: `fields[colors][]=green`, `fields[colors][]=gold`. Without files, the same answers can go as JSON:

```http
POST /api/service-forms/4/submissions
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: application/json

{
  "fields": { "brand_name": "Nakhla Cafe", "style": "classic", "classic_notes": "Old Muscat doors" }
}
```

#### 201 Created

```json
{
  "data": {
    "service_form_id": 4, "user_id": 42, "user_type": "user", "status": "pending", "updated_at": "2026-12-23T09:10:00.000000Z",
    "created_at": "2026-12-23T09:10:00.000000Z", "id": 57,
    "values": [
      {
        "id": 301, "submission_id": 57, "field_id": 15, "value": "Nakhla Cafe", "created_at": "2026-12-23T09:10:00.000000Z",
        "updated_at": "2026-12-23T09:10:00.000000Z"
      },
      {
        "id": 302, "submission_id": 57, "field_id": 16, "value": "classic", "created_at": "2026-12-23T09:10:00.000000Z",
        "updated_at": "2026-12-23T09:10:00.000000Z"
      },
      {
        "id": 303, "submission_id": 57, "field_id": 17, "value": "Old Muscat doors", "created_at": "2026-12-23T09:10:00.000000Z",
        "updated_at": "2026-12-23T09:10:00.000000Z"
      },
      {
        "id": 304, "submission_id": 57, "field_id": 18, "value": "form_submissions/57/sample_6769a1f2c3b4d.png",
        "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z"
      }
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
| 500 | `{"message": "Something went wrong. Please try again later."}` | Server error. One known cause: a field's `pattern` holds an unescaped `/` |

### GET /api/form-submissions/mine

The caller's submissions, newest first.

| Query | Type | Notes |
| --- | --- | --- |
| `status` | string | `pending`, `reviewed`, `approved`, `rejected` |
| `per_page` | integer | Default 10, 1 to 100 |
| `page` | integer | |

```http
GET /api/form-submissions/mine?status=pending
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK. No submissions is `200` with an empty `data`, not `404`:

```json
{
  "data": [
    {
      "id": 57, "service_form_id": 4, "user_id": 42, "user_type": "user", "status": "pending", "service_tracking_id": null,
      "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z",
      "form": {
        "id": 4, "name_ar": "موجز الشعار", "name_en": "Logo brief", "service_page_id": 7,
        "service_page": { "id": 7, "slug": "logo-design" }
      }
    }
  ],
  "pagination": { "total": 1, "per_page": 10, "current_page": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null },
  "message": ""
}
```

`form.service_page` holds the form's page `id` and `slug`.

### GET /api/form-submissions/{submission}

One submission. The owner or an admin; the admin route `GET /api/dashboard/form-submissions/{submission}` answers the same.

```http
GET /api/form-submissions/57
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": {
    "submission": {
      "id": 57, "service_form_id": 4, "user_id": 42, "user_type": "user", "status": "pending", "service_tracking_id": null,
      "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z",
      "form": {
        "id": 4, "service_page_id": 7, "name_ar": "موجز الشعار", "name_en": "Logo brief", "description_ar": "أخبرنا عن علامتك.",
        "description_en": "Tell us about your brand.", "version": 3, "is_active": true,
        "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-12-20T08:12:00.000000Z"
      },
      "values": [
        {
          "id": 301, "submission_id": 57, "field_id": 15, "value": "Nakhla Cafe", "created_at": "2026-12-23T09:10:00.000000Z",
          "updated_at": "2026-12-23T09:10:00.000000Z",
          "field": {
            "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
            "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
            "validation_rules": { "min_length": 2, "max_length": 60 },
            "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
            "updated_at": "2026-11-03T08:00:00.000000Z"
          }
        },
        {
          "id": 302, "submission_id": 57, "field_id": 16, "value": "classic", "created_at": "2026-12-23T09:10:00.000000Z",
          "updated_at": "2026-12-23T09:10:00.000000Z",
          "field": {
            "id": 16, "service_form_id": 4, "field_key": "style", "field_type": "radio", "label_ar": "النمط", "label_en": "Style",
            "placeholder_ar": null, "placeholder_en": null,
            "options": {
              "choices": [
                { "value": "modern", "label_ar": "حديث", "label_en": "Modern" },
                { "value": "classic", "label_ar": "كلاسيكي", "label_en": "Classic" }
              ]
            },
            "validation_rules": null, "order": 1, "visibility_logic": null, "is_required": true,
            "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-11-03T08:00:00.000000Z"
          }
        },
        {
          "id": 303, "submission_id": 57, "field_id": 17, "value": "Old Muscat doors",
          "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z",
          "field": {
            "id": 17, "service_form_id": 4, "field_key": "classic_notes", "field_type": "long_text",
            "label_ar": "ما الذي يجب أن يكون كلاسيكيا؟", "label_en": "What should feel classic?", "placeholder_ar": null,
            "placeholder_en": null, "options": null,
            "validation_rules": { "max_length": 500 },
            "order": 2,
            "visibility_logic": { "depends_on": "style", "condition": "equals", "value": "classic" },
            "is_required": false, "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-11-03T08:00:00.000000Z"
          }
        },
        {
          "id": 304, "submission_id": 57, "field_id": 18, "value": "form_submissions/57/sample_6769a1f2c3b4d.png",
          "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z",
          "field": {
            "id": 18, "service_form_id": 4, "field_key": "logo_sample", "field_type": "image_upload", "label_ar": "نموذج شعار",
            "label_en": "Logo sample", "placeholder_ar": null, "placeholder_en": null, "options": null, "validation_rules": null,
            "order": 3, "visibility_logic": null, "is_required": false, "created_at": "2026-11-03T08:00:00.000000Z",
            "updated_at": "2026-11-03T08:00:00.000000Z"
          }
        }
      ],
      "user": {
        "id": 42, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "role": "user", "status": "active",
        "failed_attempts": 0, "last_login_at": "2026-12-23T09:15:02.000000Z", "last_seen_at": null, "account_type": "user",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
        "location": { "lat": 23.588, "lng": 58.3829 },
        "phone": "+96891234567", "country": "Oman", "gender": "female", "birth_date": "1995-04-12", "social_id": null,
        "social_type": null, "is_signed": 1, "email_verified_at": "2026-11-02T10:00:00.000000Z",
        "email_verification_expires_at": null, "created_at": "2026-11-02T09:58:41.000000Z",
        "updated_at": "2026-12-23T09:15:02.000000Z"
      }
    },
    "values": [
      { "field_key": "brand_name", "field_type": "short_text", "label": "Brand name", "value": "Nakhla Cafe" },
      { "field_key": "style", "field_type": "radio", "label": "Style", "value": "classic" },
      {
        "field_key": "classic_notes", "field_type": "long_text", "label": "What should feel classic?", "value": "Old Muscat doors"
      },
      {
        "field_key": "logo_sample", "field_type": "image_upload", "label": "Logo sample",
        "value": "https://api.example.com/storage/form_submissions/57/sample_6769a1f2c3b4d.png"
      }
    ],
    "owner": {
      "id": 42, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "role": "user", "status": "active",
      "failed_attempts": 0, "last_login_at": "2026-12-23T09:15:02.000000Z", "last_seen_at": null, "account_type": "user",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "location": { "lat": 23.588, "lng": 58.3829 },
      "phone": "+96891234567", "country": "Oman", "gender": "female", "birth_date": "1995-04-12", "social_id": null,
      "social_type": null, "is_signed": 1, "email_verified_at": "2026-11-02T10:00:00.000000Z",
      "email_verification_expires_at": null, "created_at": "2026-11-02T09:58:41.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z"
    }
  },
  "message": "Data Founded Successfully"
}
```

- Show `data.values`: labels follow `Accept-Language`, files are full URLs, `checkbox` and `multi_select` values are arrays. `submission.values` holds the same answers as stored.
- `owner` is the account that sent the submission, the same as `submission.user`. For an organization, `submission.organization` replaces `submission.user`, and `owner` is the `organizations` row.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "Unauthorized"}` | Not the owner and not an admin |
| 404 | Laravel's model message | No such submission |

---

## Admin: service pages

### GET /api/dashboard/service-pages

All pages, any status. [`paginationResponse`](conventions.md#success-shapes).

| Query | Type | Notes |
| --- | --- | --- |
| `category_id` | integer | |
| `type` | string | `one_time` or `subscription` |
| `status` | string | `active` or `inactive` |
| `is_active` | boolean | `true`, `false`, `1`, `0` |
| `min_price`, `max_price` | number | Compared with `price` |
| `search` | string | Matches the page `slug` only |
| `from_date`, `to_date` | date | `created_at` dates, `Y-m-d` |
| `sort_by` | string | `created_at`, `price`, `order`, `slug`, `updated_at`; anything else sorts by `order` ascending |
| `sort_order` | string | `desc`; anything else is `asc` |
| `per_page` | integer | Default 15, 1 to 100 |
| `page` | integer | |

The query is not validated: a wrong value gives an empty list, not a 422. For empty values, see [Empty filters](#empty-filters-and-page-links).

```http
GET /api/dashboard/service-pages?status=active&sort_by=created_at&sort_order=desc&per_page=15
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK. No match is `200` with an empty `data`:

```json
{
  "data": [
    {
      "id": 7, "slug": "logo-design", "is_active": true, "title": "Logo design",
      "image": "https://api.example.com/images/service-pages/gallery/logo_6769a1f2c3b4d.png", "price": "150.00",
      "price_before_discount": "200.00", "type": "one_time", "payment_type": "after_deal",
      "category": {
        "id": 3, "title_en": "Design", "title_ar": "تصميم", "icon_name": "pen",
        "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png"
      },
      "order": 1, "status": "active", "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-12-20T08:12:00.000000Z"
    }
  ],
  "pagination": { "total": 1, "per_page": 15, "current_page": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null },
  "message": ""
}
```

`title` is the hero title in the request's language, or `null` when the page has no hero section. `image` is the first gallery image, or `null`. `category` is `null` for a page without one.

### GET /api/dashboard/service-pages/{id}

The raw page with every section, for the edit form. Section names are snake_case and keep both languages.

```http
GET /api/dashboard/service-pages/7
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

```json
{
  "data": {
    "id": 7, "slug": "logo-design", "price": "150.00", "price_before_discount": "200.00", "type": "one_time",
    "payment_type": "after_deal", "status": "active", "is_active": true, "whatsapp_number": "+96891234567", "orders_count": 12,
    "order": 1, "category_id": 3, "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-12-20T08:12:00.000000Z",
    "hero_section": {
      "id": 7, "service_page_id": 7, "badge_ar": "الأكثر طلبا", "badge_en": "Best seller", "title_ar": "تصميم الشعار",
      "title_en": "Logo design", "subtitle_ar": "تميز من اليوم الأول", "subtitle_en": "Stand out from day one",
      "description_ar": "شعار وهوية مصممان لنشاطك.", "description_en": "A logo and brand kit made for your business.",
      "watch_btn_ar": "شاهد الفيديو", "watch_btn_en": "Watch the video", "explore_btn_ar": "أعمالنا",
      "explore_btn_en": "See our work", "hero_image": "https://api.example.com/images/service-pages/hero_6769a1f2c3b4d.jpg",
      "background_image": null, "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-11-02T10:00:00.000000Z"
    },
    "problem_section": {
      "id": 3, "service_page_id": 7, "title_ar": "هل يصعب تذكر علامتك؟", "title_en": "Is your brand hard to remember?",
      "subtitle_ar": "مشاكل شائعة نحلها", "subtitle_en": "Common problems we fix", "created_at": "2026-11-02T10:00:00.000000Z",
      "updated_at": "2026-11-02T10:00:00.000000Z",
      "items": [
        {
          "id": 9, "problem_section_id": 3, "icon": "eye-off", "title_ar": "لا هوية واضحة", "title_en": "No clear identity",
          "description_ar": "العملاء لا يتعرفون عليك.", "description_en": "Customers do not recognise you.", "order": 0,
          "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-11-02T10:00:00.000000Z"
        }
      ]
    },
    "solution_section": {
      "id": 3, "service_page_id": 7, "title_ar": "ما ستحصل عليه", "title_en": "What you get",
      "subtitle_ar": "كل ما تحتاجه علامة جديدة", "subtitle_en": "Everything a new brand needs", "cta_text_ar": "اطلب الآن",
      "cta_text_en": "Order now", "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-11-02T10:00:00.000000Z",
      "features": [
        {
          "id": 11, "solution_section_id": 3, "feature_key": "brand-kit", "icon": "palette", "color": "#0f766e",
          "title_ar": "حزمة الهوية", "title_en": "Brand kit", "description_ar": "الشعار والألوان والخطوط في ملف واحد.",
          "description_en": "Logo, colors and fonts in one file.", "preview_image": null, "order": 0,
          "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-11-02T10:00:00.000000Z"
        }
      ]
    },
    "gallery_images": [
      {
        "id": 31, "service_page_id": 7, "path": "https://api.example.com/images/service-pages/gallery/logo_6769a1f2c3b4d.png",
        "alt_ar": "شعار المقهى", "alt_en": "Cafe logo", "order": 0, "created_at": "2026-11-02T10:00:00.000000Z",
        "updated_at": "2026-11-02T10:00:00.000000Z"
      }
    ],
    "stats": [
      {
        "id": 5, "service_page_id": 7, "number": "250+", "label_ar": "شعار", "label_en": "Logos delivered", "order": 0,
        "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-11-02T10:00:00.000000Z"
      }
    ],
    "testimonials": [
      {
        "id": 8, "service_page_id": 7, "name_ar": "سالم الحارثي", "name_en": "Salim Al Harthy", "text_ar": "سريع وواضح.",
        "text_en": "Fast and clear.", "rating": 5, "avatar": null, "order": 0, "created_at": "2026-11-02T10:00:00.000000Z",
        "updated_at": "2026-11-02T10:00:00.000000Z"
      }
    ],
    "cta_section": {
      "id": 6, "service_page_id": 7, "testimonial_title_ar": "ماذا يقول العملاء", "testimonial_title_en": "What clients say",
      "cta_title_ar": "هل أنت مستعد؟", "cta_title_en": "Ready to start?", "cta_subtitle_ar": "أخبرنا عن علامتك.",
      "cta_subtitle_en": "Tell us about your brand.", "cta_button1_ar": "اطلب الآن", "cta_button1_en": "Order now",
      "cta_button2_ar": "اسأل سؤالا", "cta_button2_en": "Ask a question", "created_at": "2026-11-02T10:00:00.000000Z",
      "updated_at": "2026-11-02T10:00:00.000000Z"
    },
    "category": {
      "id": 3, "title_en": "Design", "title_ar": "تصميم", "bg_color": "#0f766e", "icon_name": "pen",
      "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png", "is_active": 1,
      "created_at": "2026-11-02T09:58:41.000000Z", "updated_at": "2026-11-02T09:58:41.000000Z"
    },
    "contact_messages": [
      {
        "id": 14, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "phone": "+96891234567",
        "message": "Can you deliver the logo within a week?", "status": "pending", "service_page_id": 7,
        "created_at": "2026-12-22T18:00:00.000000Z", "updated_at": "2026-12-22T18:00:00.000000Z"
      }
    ],
    "video": null,
    "form": {
      "id": 4, "service_page_id": 7, "name_ar": "موجز الشعار", "name_en": "Logo brief", "description_ar": "أخبرنا عن علامتك.",
      "description_en": "Tell us about your brand.", "version": 3, "is_active": true, "created_at": "2026-11-03T08:00:00.000000Z",
      "updated_at": "2026-12-20T08:12:00.000000Z",
      "fields": [
        {
          "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
          "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
          "validation_rules": { "min_length": 2, "max_length": 60 },
          "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
          "updated_at": "2026-11-03T08:00:00.000000Z"
        },
        {
          "id": 16, "service_form_id": 4, "field_key": "style", "field_type": "radio", "label_ar": "النمط", "label_en": "Style",
          "placeholder_ar": null, "placeholder_en": null,
          "options": {
            "choices": [
              { "value": "modern", "label_ar": "حديث", "label_en": "Modern" },
              { "value": "classic", "label_ar": "كلاسيكي", "label_en": "Classic" }
            ]
          },
          "validation_rules": null, "order": 1, "visibility_logic": null, "is_required": true,
          "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-11-03T08:00:00.000000Z"
        },
        {
          "id": 17, "service_form_id": 4, "field_key": "classic_notes", "field_type": "long_text",
          "label_ar": "ما الذي يجب أن يكون كلاسيكيا؟", "label_en": "What should feel classic?", "placeholder_ar": null,
          "placeholder_en": null, "options": null,
          "validation_rules": { "max_length": 500 },
          "order": 2,
          "visibility_logic": { "depends_on": "style", "condition": "equals", "value": "classic" },
          "is_required": false, "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-11-03T08:00:00.000000Z"
        },
        {
          "id": 18, "service_form_id": 4, "field_key": "logo_sample", "field_type": "image_upload", "label_ar": "نموذج شعار",
          "label_en": "Logo sample", "placeholder_ar": null, "placeholder_en": null, "options": null, "validation_rules": null,
          "order": 3, "visibility_logic": null, "is_required": false, "created_at": "2026-11-03T08:00:00.000000Z",
          "updated_at": "2026-11-03T08:00:00.000000Z"
        }
      ]
    }
  },
  "message": "Data Founded Successfully"
}
```

- A section the page lacks is `null` (`hero_section`, `problem_section`, `solution_section`, `cta_section`, `category`, `video`, `form`) or `[]` (`gallery_images`, `stats`, `testimonials`, `contact_messages`).
- `contact_messages` is the only place the dashboard reads a page's contact messages; there is no separate list route. Their `status` is `pending`, `processing` or `completed`.
- `form` here is the page's first form, active or not; the public routes show only an active one.
- `video` is the website video whose `video_id` equals the slugified page slug, as on [the public page](#get-apiservice-pagesid).

| Status | Body | When |
| --- | --- | --- |
| 404 | Laravel's model message | No page with this id |

### POST /api/dashboard/service-pages and PUT /api/dashboard/service-pages/{id}

Creates or updates a page with all its sections. Send `multipart/form-data`; for the update send `POST /api/dashboard/service-pages/{id}` with `_method=PUT` (see [conventions.md](conventions.md#files)). Each section can be a JSON string; the request decodes it before validation. An update without files can be plain JSON with `PUT`.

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
| `is_active` | boolean, default `true` | boolean |
| `whatsapp_number` | nullable, string, max 255 | same. `null` or an empty value keeps the old number: it cannot be cleared |
| `hero_image` | required, image, `jpg, jpeg, png, webp`, max 5120 KB | nullable, same file rules. Replaces the old image |
| `hero_background_image` | nullable, image, `jpg, jpeg, png, webp`, max 5120 KB | same. Replaces the old image. Shown as `hero.backgroundImage` on the public page |

Sections (each is an object or a list; on update, a section that is not sent stays as it is). `*` in a key stands for both `ar` and `en`:

| Section | Keys | Rules from the request |
| --- | --- | --- |
| `hero_section` | `badge_*`, `title_*`, `subtitle_*`, `description_*`, `watch_btn_*`, `explore_btn_*` | Store: required, with both languages of `badge`, `title`, `subtitle` (max 255) and `description` (string). Update: each of these keys is optional, but cannot be empty when sent. Both: `watch_btn_*` and `explore_btn_*` nullable, max 100. The images are the separate `hero_image` and `hero_background_image` files; on update, either file can be sent without `hero_section`. A page that has no hero section yet needs `hero_image` with its first one (422 on `hero_image`) |
| `problem_section` | `title_*`, `subtitle_*`, `items[]` of `icon` (max 50), `title_*` (max 255), `description_*`, `order` | Store: the keys are not checked. Update: up to 10 items, each checked (`order` optional, the rest required). On update, sending `items` replaces all items |
| `solution_section` | `title_*` (max 255), `subtitle_*`, `cta_text_*` (max 100), `features[]` of `icon` (max 50), `color` (max 50), `title_*` (max 255), `description_*`, `order`, `preview_image` (file or URL), `feature_key` (max 50), `id` | Up to 10 features, each checked (`order`, `preview_image`, `feature_key` and `id` optional, the rest required). On update, `features` is the whole list (see below) |
| `gallery_images` | list of `{id?, alt_ar, alt_en, order}`, up to 20; the file of item `i` in `gallery_images[i][file]` or `gallery_images_files[i]` (up to 20) | Store and update: alt nullable, max 255; order nullable integer; each file an image, `jpg, jpeg, png, webp`, max 5120 KB. An item with the `id` of one of this page's images updates that image; one without needs a file, and is skipped without an error when it has none. Files without a `gallery_images` item are not saved |
| `deleted_images` | list of `{id}` | Update only. Deletes those gallery images and their files. Images that are not listed stay. An `id` of another page is ignored |
| `stats` | list of `{number (max 50), label_ar, label_en (max 100), order}` | Up to 10, each checked (`order` optional). On update, sending `stats` replaces all stats |
| `testimonials` | list of `{id, name_*, text_*, rating, avatar (file or URL), order}` | Up to 20, each checked: name max 255, text, rating an integer 1 to 5 (optional on store, where it defaults to 5); `id`, `avatar` and `order` optional. On update, `testimonials` is the whole list (see below) |
| `cta_section` | `testimonial_title_*`, `cta_title_*`, `cta_subtitle_*`, `cta_button1_*`, `cta_button2_*` | An object; the keys are not checked |
| `form` | `title: {ar, en}`, `fields[]` | See [The `form` section](#the-form-section) |

What the rules do not say:

- **Send every text of a section the first time.** The first `problem_section`, `solution_section` or `cta_section` of a page needs all its texts in both languages, because the columns are required in the database while the rules let them pass. That is `title_*` and `subtitle_*` for the problem and solution sections, `cta_text_*` for the solution section, and `testimonial_title_*`, `cta_title_*` and `cta_subtitle_*` for the CTA section. The same holds on create for every key of a problem item but `order`. A missing one answers `500`, not `422`. Only `cta_button1_*` and `cta_button2_*` (max 100) may be left out.
- **Do not send `solution_section.preview_image`.** The rules accept it, but the table has no such column, so it answers `500`. Preview images belong to the features.
- **Send every feature and testimonial with its `id` on update.** An item with the `id` of one of the page's own items keeps its row, and its image when `preview_image` or `avatar` is left out or sent back as the saved URL. An item without an `id`, or with one the page does not have (such as a temporary id of the form), is created. Existing items that are not in the list are deleted, with their image files. An image file is deleted only when no item names it any more.
- `feature_key`, shown as the feature's `id` on the public page, is saved as sent. Left out, a new feature gets `random0`, `random1` and so on, and an existing one keeps its key.

To upload a testimonial avatar or a feature preview image as a file, send that section as nested form fields (`testimonials[0][avatar]`), not as one JSON string. Each file must be an image, `jpg, jpeg, png, webp`, max 5120 KB; anything else answers 422.

#### The `form` section

`title` is `{ar, en}`. `fields[]` items:

| Key | Notes |
| --- | --- |
| `name` | The field key. Without it the key is `field_` and a generated part. Not checked: use the `field_key` pattern from [the field routes](#fields), and never the same name twice |
| `type` | `text`, `textarea`, `email`, `image`, `file`, `number`, `dropdown`, `checkbox`, `radio`, or a stored type name such as `multi_select`. An unknown type answers `500` |
| `label`, `placeholder` | `{ar, en}` |
| `required` | boolean, default `false` |
| `order` | integer; without it, the position in the list |
| `options` | list of `{value, label_ar, label_en}` |
| `width`, `rows`, `accept` | Shown on the public page's form block. `width` defaults to `full` |

- On create, and on update when the page has no form, a new active form is made. Otherwise the page's first form is changed and its `version` goes up by 1.
- On update, fields are matched by `name`: the ones not sent are deleted with their saved answers. Sending `form` without `fields` deletes every field.
- On update, the `validation_rules` and `options` of every field sent are written again from this body. Rules set through [the field routes](#fields), such as `max_length`, are lost, except the image types and 5 MB size that `type: "image"` sets. Leave `form` out of the page update when the form did not change.

#### Create: request example

```http
POST /api/dashboard/service-pages
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: multipart/form-data; boundary=----form

slug=premium-cards
price=25
price_before_discount=30
type=one_time
payment_type=direct
status=active
is_active=1
order=12
category_id=3
whatsapp_number=+96891234567
hero_section={"badge_ar":"جديد","badge_en":"New","title_ar":"بطاقات العمل","title_en":"Business cards","subtitle_ar":"انطباع أول قوي","subtitle_en":"A strong first impression","description_ar":"بطاقات مطبوعة على ورق فاخر.","description_en":"Cards printed on premium paper."}
hero_image=(hero.jpg)
gallery_images=[{"alt_ar":"الوجه الأمامي","alt_en":"Front side","order":0}]
gallery_images_files[0]=(front.png)
stats=[{"number":"48h","label_ar":"مدة الطباعة","label_en":"Printing time","order":0}]
form={"title":{"ar":"موجز البطاقة","en":"Card brief"},"fields":[{"name":"card_name","type":"text","label":{"ar":"الاسم على البطاقة","en":"Name on the card"},"required":true,"order":0}]}
```

The other sections as JSON strings, when the page has them:

```text
problem_section={"title_ar":"هل بطاقتك قديمة؟","title_en":"Is your card out of date?","subtitle_ar":"مشاكل شائعة","subtitle_en":"Common problems","items":[{"icon":"clock","title_ar":"رقم قديم","title_en":"Old number","description_ar":"العملاء لا يصلون إليك.","description_en":"Customers cannot reach you.","order":0}]}
cta_section={"testimonial_title_ar":"ماذا يقول العملاء","testimonial_title_en":"What clients say","cta_title_ar":"هل أنت مستعد؟","cta_title_en":"Ready to start?","cta_subtitle_ar":"اطلب بطاقتك.","cta_subtitle_en":"Order your cards.","cta_button1_ar":"اطلب الآن","cta_button1_en":"Order now"}
```

And the two sections that carry files, as nested form fields:

```text
solution_section[title_ar]=ما ستحصل عليه
solution_section[title_en]=What you get
solution_section[subtitle_ar]=كل ما تحتاجه
solution_section[subtitle_en]=Everything you need
solution_section[cta_text_ar]=اطلب الآن
solution_section[cta_text_en]=Order now
solution_section[features][0][icon]=palette
solution_section[features][0][color]=#0f766e
solution_section[features][0][title_ar]=ورق فاخر
solution_section[features][0][title_en]=Premium paper
solution_section[features][0][description_ar]=ورق 350 جم.
solution_section[features][0][description_en]=350 gsm paper.
solution_section[features][0][order]=0
solution_section[features][0][preview_image]=(paper.jpg)
testimonials[0][name_ar]=سالم الحارثي
testimonials[0][name_en]=Salim Al Harthy
testimonials[0][text_ar]=سريع وواضح.
testimonials[0][text_en]=Fast and clear.
testimonials[0][rating]=5
testimonials[0][order]=0
testimonials[0][avatar]=(salim.jpg)
```

#### Create: 201 Created

The page with its sections, `category` and `contact_messages`, without `video` and `form` (read them with the GET). The page's own columns are the saved model before a reload: `category_id` and `order` come back as sent (strings in multipart), and `orders_count` is missing.

```json
{
  "data": {
    "slug": "premium-cards", "is_active": true, "price": "25.00", "price_before_discount": "30.00", "category_id": "3",
    "type": "one_time", "payment_type": "direct", "order": "12", "status": "active", "whatsapp_number": "+96891234567",
    "updated_at": "2026-12-23T16:00:00.000000Z", "created_at": "2026-12-23T16:00:00.000000Z", "id": 12,
    "hero_section": {
      "id": 12, "service_page_id": 12, "badge_ar": "جديد", "badge_en": "New", "title_ar": "بطاقات العمل",
      "title_en": "Business cards", "subtitle_ar": "انطباع أول قوي", "subtitle_en": "A strong first impression",
      "description_ar": "بطاقات مطبوعة على ورق فاخر.", "description_en": "Cards printed on premium paper.", "watch_btn_ar": null,
      "watch_btn_en": null, "explore_btn_ar": null, "explore_btn_en": null,
      "hero_image": "https://api.example.com/images/service-pages/hero_6769d1a2b3c4d.jpg", "background_image": null,
      "created_at": "2026-12-23T16:00:00.000000Z", "updated_at": "2026-12-23T16:00:00.000000Z"
    },
    "problem_section": null, "solution_section": null,
    "gallery_images": [
      {
        "id": 44, "service_page_id": 12, "path": "https://api.example.com/images/service-pages/gallery/front_6769d1a2b3c4e.png",
        "alt_ar": "الوجه الأمامي", "alt_en": "Front side", "order": 0, "created_at": "2026-12-23T16:00:00.000000Z",
        "updated_at": "2026-12-23T16:00:00.000000Z"
      }
    ],
    "stats": [
      {
        "id": 21, "service_page_id": 12, "number": "48h", "label_ar": "مدة الطباعة", "label_en": "Printing time", "order": 0,
        "created_at": "2026-12-23T16:00:00.000000Z", "updated_at": "2026-12-23T16:00:00.000000Z"
      }
    ],
    "testimonials": [], "cta_section": null,
    "category": {
      "id": 3, "title_en": "Design", "title_ar": "تصميم", "bg_color": "#0f766e", "icon_name": "pen",
      "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png", "is_active": 1,
      "created_at": "2026-11-02T09:58:41.000000Z", "updated_at": "2026-11-02T09:58:41.000000Z"
    },
    "contact_messages": []
  },
  "message": "Data Founded Successfully"
}
```

#### Update: request example

One hero image, a new price and a new alt text; everything else stays:

```http
POST /api/dashboard/service-pages/12
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: multipart/form-data; boundary=----form

_method=PUT
price=22
hero_image=(hero-new.jpg)
gallery_images=[{"id":44,"alt_en":"Front of the card","order":0}]
```

To delete a gallery image, add `deleted_images=[{"id":44,"path":"https://api.example.com/images/service-pages/gallery/front_6769d1a2b3c4e.png"}]`. Only the `id` counts; `path` may be left out.

Without files, send JSON:

```http
PUT /api/dashboard/service-pages/12
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "status": "inactive", "price": 22 }
```

#### Update: 200 OK

The page read again from the database, with the same relations as the create answer. This is the answer to the multipart example:

```json
{
  "data": {
    "id": 12, "slug": "premium-cards", "price": "22.00", "price_before_discount": "30.00", "type": "one_time",
    "payment_type": "direct", "status": "active", "is_active": true, "whatsapp_number": "+96891234567", "orders_count": 0,
    "order": 12, "category_id": 3, "created_at": "2026-12-23T16:00:00.000000Z", "updated_at": "2026-12-23T16:30:00.000000Z",
    "hero_section": {
      "id": 12, "service_page_id": 12, "badge_ar": "جديد", "badge_en": "New", "title_ar": "بطاقات العمل",
      "title_en": "Business cards", "subtitle_ar": "انطباع أول قوي", "subtitle_en": "A strong first impression",
      "description_ar": "بطاقات مطبوعة على ورق فاخر.", "description_en": "Cards printed on premium paper.", "watch_btn_ar": null,
      "watch_btn_en": null, "explore_btn_ar": null, "explore_btn_en": null,
      "hero_image": "https://api.example.com/images/service-pages/hero-new_6769d8b2c3d4e.jpg", "background_image": null,
      "created_at": "2026-12-23T16:00:00.000000Z", "updated_at": "2026-12-23T16:30:00.000000Z"
    },
    "problem_section": null, "solution_section": null,
    "gallery_images": [
      {
        "id": 44, "service_page_id": 12, "path": "https://api.example.com/images/service-pages/gallery/front_6769d1a2b3c4e.png",
        "alt_ar": "الوجه الأمامي", "alt_en": "Front of the card", "order": 0, "created_at": "2026-12-23T16:00:00.000000Z",
        "updated_at": "2026-12-23T16:30:00.000000Z"
      }
    ],
    "stats": [
      {
        "id": 21, "service_page_id": 12, "number": "48h", "label_ar": "مدة الطباعة", "label_en": "Printing time", "order": 0,
        "created_at": "2026-12-23T16:00:00.000000Z", "updated_at": "2026-12-23T16:00:00.000000Z"
      }
    ],
    "testimonials": [], "cta_section": null,
    "category": {
      "id": 3, "title_en": "Design", "title_ar": "تصميم", "bg_color": "#0f766e", "icon_name": "pen",
      "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png", "is_active": 1,
      "created_at": "2026-11-02T09:58:41.000000Z", "updated_at": "2026-11-02T09:58:41.000000Z"
    },
    "contact_messages": []
  },
  "message": "Data Founded Successfully"
}
```

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The slug has already been taken.", "errors": {"slug": ["The slug has already been taken."]}}` | A rule failed. Laravel default shape; nested keys use dots, such as `hero_section.title_ar`, `stats.0.number` or `gallery_images_files.0` |
| 422 | `{"message": "The hero image field is required.", "errors": {"hero_image": ["The hero image field is required."]}}` | Create without `hero_image`. The first hero section of an existing page without it answers the same with `hero_image` in the text |
| 400 | `{"message": "Another page already has this order number."}` | Another page has this `order`. In the request's language |
| 404 | Laravel's model message | Update only: no page with this id |
| 500 | `{"message": "Server Error"}` | Server error, also for the missing section texts and the unknown field type above |

### DELETE /api/dashboard/service-pages/{id}

Deletes a page that has no orders and no trackings, with its sections, its images, its forms and its contact messages. Confirm with the admin first.

```http
DELETE /api/dashboard/service-pages/12
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

```json
{ "data": [], "message": "Service page deleted successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 409 | `{"message": "This service page has orders. Set its status to inactive instead of deleting it."}` | The page has orders or trackings. In the request's language. Offer `status: "inactive"` instead |
| 404 | Laravel's model message | No page with this id |

---

## Admin: service contact messages

There is no list route: read a page's messages from `contact_messages` in [the admin page detail](#get-apidashboardservice-pagesid).

### PUT /api/dashboard/service-messages/{message}

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, `pending`, `processing` or `completed` |

```http
PUT /api/dashboard/service-messages/14
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "status": "completed" }
```

200 OK, the message row:

```json
{
  "data": {
    "id": 14, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "phone": "+96891234567",
    "message": "Can you deliver the logo within a week?", "status": "completed", "service_page_id": 7,
    "created_at": "2026-12-22T18:00:00.000000Z", "updated_at": "2026-12-23T08:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The selected status is invalid.", "errors": {"status": ["The selected status is invalid."]}}` | Not one of the three, or missing (`The status field is required.`) |
| 404 | Laravel's model message | No such message |

### DELETE /api/dashboard/service-messages/{message}

```http
DELETE /api/dashboard/service-messages/14
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, the deleted message row:

```json
{
  "data": {
    "id": 14, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "phone": "+96891234567",
    "message": "Can you deliver the logo within a week?", "status": "completed", "service_page_id": 7,
    "created_at": "2026-12-22T18:00:00.000000Z", "updated_at": "2026-12-23T08:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | Laravel's model message | No such message |

---

## Admin: service categories

Store and update take `multipart/form-data`; for the update send `POST` with `_method=PUT`. All three write routes use the `BaseFormRequest` 422 shape. To list categories with the inactive ones, call [`GET /api/service-categories` or `/all`](#service-categories-public) with the admin token.

### POST /api/dashboard/service-categories

| Field | Type | Rules |
| --- | --- | --- |
| `title_en`, `title_ar` | string | required, max 255 |
| `bg_color` | string | required, a hex color `#abc` or `#aabbcc` |
| `icon_name` | string | required, max 255 |
| `image` | file | required, image, `jpg, jpeg, png, webp`, max 5120 KB |
| `is_active` | boolean | optional; `1` or `0` in multipart. Without it the category starts inactive |

```http
POST /api/dashboard/service-categories
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: multipart/form-data; boundary=----form

title_en=Printing
title_ar=طباعة
bg_color=#1d4ed8
icon_name=printer
image=(printing.png)
```

201 Created:

```json
{
  "data": {
    "id": 4, "title_en": "Printing", "title_ar": "طباعة", "bg_color": "#1d4ed8", "icon_name": "printer",
    "image": "https://api.example.com/images/cardcategories/printing_6769c3a1b2c3d.png", "is_active": 0,
    "created_at": "2026-12-23T10:05:00.000000Z", "updated_at": "2026-12-23T10:05:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

A category created inactive stays hidden from the public lists until `PUT .../state` turns it on.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"image": "The image field is required.", "bg_color": "The bg color format is invalid."}}` | A rule failed |

### PUT /api/dashboard/service-categories/{id}

| Field | Type | Rules |
| --- | --- | --- |
| `title_en`, `title_ar`, `icon_name` | string | sometimes, max 255 |
| `bg_color` | string | sometimes, a hex color `#abc` or `#aabbcc` |
| `image` | file | sometimes, image, `jpg, jpeg, png, webp`, max 5120 KB. Replaces the old image |

`is_active` is ignored here; use the state route. With a new image:

```http
POST /api/dashboard/service-categories/4
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: multipart/form-data; boundary=----form

_method=PUT
title_en=Print and packaging
image=(packaging.png)
```

Without a file, JSON works too:

```http
PUT /api/dashboard/service-categories/4
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "title_en": "Print and packaging" }
```

200 OK, here for the JSON example (with a new file, `image` holds the new URL):

```json
{
  "data": {
    "id": 4, "title_en": "Print and packaging", "title_ar": "طباعة", "bg_color": "#1d4ed8", "icon_name": "printer",
    "image": "https://api.example.com/images/cardcategories/printing_6769c3a1b2c3d.png", "is_active": 0,
    "created_at": "2026-12-23T10:05:00.000000Z", "updated_at": "2026-12-23T10:20:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"image": "The image must be a file of type: jpg, jpeg, png, webp."}}` | A rule failed |
| 404 | Laravel's model message | No category with this id |

### PUT /api/dashboard/service-categories/{id}/state

| Field | Type | Rules |
| --- | --- | --- |
| `is_active` | boolean | required |

```http
PUT /api/dashboard/service-categories/4/state
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "is_active": true }
```

200 OK:

```json
{
  "data": {
    "id": 4, "title_en": "Print and packaging", "title_ar": "طباعة", "bg_color": "#1d4ed8", "icon_name": "printer",
    "image": "https://api.example.com/images/cardcategories/printing_6769c3a1b2c3d.png", "is_active": 1,
    "created_at": "2026-12-23T10:05:00.000000Z", "updated_at": "2026-12-23T10:25:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"is_active": "The is active field is required."}}` | Missing or not a boolean |
| 404 | Laravel's model message | No category with this id |

### GET /api/dashboard/service-categories/{id}

```http
GET /api/dashboard/service-categories/3
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

```json
{
  "data": {
    "id": 3, "title_en": "Design", "title_ar": "تصميم", "bg_color": "#0f766e", "icon_name": "pen",
    "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png", "is_active": 1,
    "created_at": "2026-11-02T09:58:41.000000Z", "updated_at": "2026-11-02T09:58:41.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | Laravel's model message | No category with this id |

### GET /api/dashboard/service-categories/search

| Query | Notes |
| --- | --- |
| `query` | required. Matches part of `title_ar` or `title_en`. In `title_ar`, the letters ة/ه, ى/ي, أ/إ/آ/ا and ؤ/و match each other; a word with ئ finds nothing |
| `page` | 30 a page (fixed) |

```http
GET /api/dashboard/service-categories/search?query=design&page=1
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, active and inactive ones. No match is `200` with an empty `data`, not `404`:

```json
{
  "data": [
    {
      "id": 3, "title_en": "Design", "title_ar": "تصميم", "bg_color": "#0f766e", "icon_name": "pen",
      "image": "https://api.example.com/images/cardcategories/design_6769a1f2c3b4d.png", "is_active": 1,
      "created_at": "2026-11-02T09:58:41.000000Z", "updated_at": "2026-11-02T09:58:41.000000Z"
    }
  ],
  "pagination": { "total": 1, "per_page": 30, "current_page": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null },
  "message": ""
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Enter a search term."}` | `query` is missing or empty. In the request's language |

### DELETE /api/dashboard/service-categories/{id}

Pages in the category keep existing with `category_id: null`. Its image file is deleted.

```http
DELETE /api/dashboard/service-categories/4
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, with the English title of the deleted category:

```json
{
  "data": { "name": "Print and packaging" },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | Laravel's model message | No category with this id |

---

## Admin: service orders

### GET /api/dashboard/service-orders

[`paginationResponse`](conventions.md#success-shapes), `per_page` default 15 (1 to 100).

| Query | Rules | Notes |
| --- | --- | --- |
| `status`, `payment_status`, `subscription_status` | nullable, string, max 50 | Exact match |
| `user_type` | nullable, `user` or `organization` | Exact match |
| `user_id`, `service_id` | nullable, integer | `service_id` is the page id |
| `order_type` | nullable, `0` or `1` | Matches `is_deal`: `1` for orders an admin prices (after-deal), `0` for orders bought at checkout |
| `date_from`, `date_to` | nullable, date | `created_at` dates |
| `sort_by` | nullable, `id`, `created_at`, `updated_at`, `status`, `payment_status` or `price_after_deal` | Default `created_at` |
| `sort_order` | nullable, `asc` or `desc` | Default `desc` |

```http
GET /api/dashboard/service-orders?order_type=1&payment_status=pending&sort_by=created_at&sort_order=desc
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, order rows with `service` (the page row plus `first_image`), `invoice`, `owner` and `tracking_count`:

```json
{
  "data": [
    {
      "id": 118, "user_id": 42, "user_type": "user", "status": "pending", "deal_status": "pending", "price_after_deal": "120.00",
      "subscription_status": null, "payment_status": "pending", "invoice_id": 301, "service_page_id": 7,
      "metadata": {
        "items": { "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }] }
      },
      "is_deal": 1, "subscription_start_time": null, "subscription_end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
      "updated_at": "2026-12-23T11:02:40.000000Z", "tracking_count": 1,
      "service": {
        "id": 7, "slug": "logo-design", "price": "150.00", "price_before_discount": "200.00", "type": "one_time",
        "payment_type": "after_deal", "status": "active", "is_active": true, "whatsapp_number": "+96891234567",
        "orders_count": 12, "order": 1, "category_id": 3, "created_at": "2026-11-02T10:00:00.000000Z",
        "updated_at": "2026-12-20T08:12:00.000000Z",
        "first_image": {
          "id": 31, "service_page_id": 7, "path": "https://api.example.com/images/service-pages/gallery/logo_6769a1f2c3b4d.png",
          "alt_ar": "شعار المقهى", "alt_en": "Cafe logo", "order": 0, "created_at": "2026-11-02T10:00:00.000000Z",
          "updated_at": "2026-11-02T10:00:00.000000Z"
        }
      },
      "invoice": {
        "id": 301, "invoice_number": "invoice_6769b0c2d1e2f", "total_invoice": "120.00", "amount_minor": null,
        "before_discount": null, "discount": null, "tax_amount": null, "ref_code": null, "invoice_type": "deal_service",
        "owner_id": 42, "owner_type": "user", "status": "pending", "payment_date": null, "currency": "OMR",
        "payment_method": "stripe", "gateway_session_id": null, "created_at": "2026-12-23T11:02:40.000000Z",
        "updated_at": "2026-12-23T11:02:40.000000Z"
      },
      "owner": {
        "id": 42, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg", "account_type": "user"
      }
    }
  ],
  "pagination": { "total": 1, "per_page": 15, "current_page": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null },
  "message": ""
}
```

`first_image` is a gallery image row or `null`. `invoice` is `null` until there is one: an after-deal order without an invoice is waiting for a price. `owner` holds the same five keys for an organization, with its title in `name` and its logo in `image`.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | Nothing matches. Show an empty list. This may change after the owner decides how empty lists answer |
| 422 | `{"errors": {"sort_by": "The selected sort by is invalid."}}` | A value outside the rules. `BaseFormRequest` shape |

### GET /api/dashboard/service-orders/options

The values for the filter and status dropdowns.

```http
GET /api/dashboard/service-orders/options
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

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

### GET /api/dashboard/service-orders/{serviceOrder}

One order with its service, invoice, trackings, files and form answers.

```http
GET /api/dashboard/service-orders/118
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, exactly the answer of [`GET /api/service-orders/{serviceOrder}`](#get-apiservice-ordersserviceorder), which holds the full example.

| Status | Body | When |
| --- | --- | --- |
| 404 | Laravel's model message | No such order |

### PUT /api/dashboard/service-orders/{serviceOrder}/status

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, one of the `statuses` above |

```http
PUT /api/dashboard/service-orders/118/status
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "status": "confirmed" }
```

200 OK. `owner` is the whole account row here, and there is no `invoice`, `service`, `user` or `trackings`; keep the ones the page already has:

```json
{
  "data": {
    "id": 118, "status": "confirmed",
    "metadata": {
      "items": { "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }] }
    },
    "owner": {
      "id": 42, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "role": "user", "status": "active",
      "failed_attempts": 0, "last_login_at": "2026-12-23T09:15:02.000000Z", "last_seen_at": null, "account_type": "user",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "location": { "lat": 23.588, "lng": 58.3829 },
      "phone": "+96891234567", "country": "Oman", "gender": "female", "birth_date": "1995-04-12", "social_id": null,
      "social_type": null, "is_signed": 1, "email_verified_at": "2026-11-02T10:00:00.000000Z",
      "email_verification_expires_at": null, "created_at": "2026-11-02T09:58:41.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z"
    },
    "is_deal": 1, "created_at": "2026-12-23T09:20:11.000000Z",
    "form_data": [{"key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text"}]
  },
  "message": "Data Founded Successfully"
}
```

The order's trackings do not change, and `canceled` or `refunded` moves no money.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The selected status is invalid.", "errors": {"status": ["The selected status is invalid."]}}` | Not one of the statuses, or missing. Laravel default shape. The order spelling is `canceled`; a tracking uses `cancelled` |
| 404 | Laravel's model message | No such order |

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

```http
POST /api/dashboard/service-orders/invoices
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{
  "order_id": 118,
  "invoice_type": "deal_service",
  "total_invoice": 120
}
```

201 Created, the invoice as saved: the amounts come back as sent (numbers here), and as two-decimal strings on later reads:

```json
{
  "data": {
    "invoice_number": "invoice_6769b0c2d1e2f", "total_invoice": 120, "invoice_type": "deal_service", "before_discount": null,
    "discount": null, "ref_code": null, "tax_amount": null, "owner_id": 42, "owner_type": "user", "status": "pending",
    "currency": "OMR", "payment_method": "stripe", "updated_at": "2026-12-23T11:02:40.000000Z",
    "created_at": "2026-12-23T11:02:40.000000Z", "id": 301
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The total invoice field is required.", "errors": {"total_invoice": ["The total invoice field is required."]}}` | A rule failed |
| 409 | `{"message": "This order already has an invoice."}` | The order already has an invoice. English in both languages |

- No route changes the price after this. Ask the admin to confirm the amount before sending.
- The buyer's checkout charges `price_after_deal` with an invoice of its own; this invoice becomes `canceled` once the buyer has paid (see [Step 4](#step-4-placing-the-order)). `tax_amount` and `discount` are saved here only and are not charged, so put the final amount in `total_invoice`.

---

## Admin: service trackings

Tracking routes answer `{"success": true, ...}`, except the create route. Their Form Requests use the Laravel default 422 shape.

### GET /api/dashboard/service-trackings

| Query | Type | Notes |
| --- | --- | --- |
| `status`, `current_phase` | string | Exact match |
| `service_id`, `user_id` | integer | `service_id` is the page id |
| `user_type` | string | `user` or `organization` |
| `from_date`, `to_date` | date | `created_at` dates, `Y-m-d` |
| `sort_by` | string | `created_at`, `updated_at`, `status`, `current_phase`; anything else sorts by `created_at` |
| `sort_order` | string | `asc`; anything else is `desc` |
| `per_page` | integer | Default 15, 1 to 100 |
| `page` | integer | |

The query is not validated: an unknown value gives an empty list. For empty values, see [Empty filters](#empty-filters-and-page-links).

```http
GET /api/dashboard/service-trackings?status=in_progress&sort_by=updated_at&per_page=15
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, a raw paginator with `service`, `order` and `invoice`. No match is `200` with an empty `data.data`:

```json
{
  "success": true,
  "data": {
    "current_page": 1,
    "data": [
      {
        "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
        "status": "in_progress", "current_phase": "planning",
        "metadata": { "initial_setup": true },
        "start_time": "2026-12-23T12:00:00.000000Z", "end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
        "updated_at": "2026-12-23T12:00:00.000000Z",
        "service": {
          "id": 7, "slug": "logo-design", "price": "150.00", "price_before_discount": "200.00", "type": "one_time",
          "payment_type": "after_deal", "status": "active", "is_active": true, "whatsapp_number": "+96891234567",
          "orders_count": 12, "order": 1, "category_id": 3, "created_at": "2026-11-02T10:00:00.000000Z",
          "updated_at": "2026-12-20T08:12:00.000000Z"
        },
        "order": {
          "id": 118, "user_id": 42, "user_type": "user", "status": "pending", "deal_status": "pending",
          "price_after_deal": "120.00", "subscription_status": null, "payment_status": "pending", "invoice_id": 301,
          "service_page_id": 7,
          "metadata": {
            "items": { "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }] }
          },
          "is_deal": 1, "subscription_start_time": null, "subscription_end_time": null,
          "created_at": "2026-12-23T09:20:11.000000Z", "updated_at": "2026-12-23T11:02:40.000000Z"
        },
        "invoice": null
      }
    ],
    "first_page_url": "https://api.example.com/api/dashboard/service-trackings?page=1", "from": 1, "last_page": 1,
    "last_page_url": "https://api.example.com/api/dashboard/service-trackings?page=1",
    "links": [
      { "url": null, "label": "&laquo; Previous", "active": false },
      { "url": "https://api.example.com/api/dashboard/service-trackings?page=1", "label": "1", "active": true },
      { "url": null, "label": "Next &raquo;", "active": false }
    ],
    "next_page_url": null, "path": "https://api.example.com/api/dashboard/service-trackings", "per_page": 15,
    "prev_page_url": null, "to": 1, "total": 1
  }
}
```

The owner is only in `user_id` and `user_type` here; the detail route returns the account.

### POST /api/dashboard/service-trackings

| Field | Type | Rules |
| --- | --- | --- |
| `service_id` | integer | required, must exist in `service_pages.id` |
| `user_id` | integer | required. The server does not check that the account exists |
| `user_type` | string | required, `user` or `organization` |
| `service_order_id` | integer | nullable, must exist in `service_orders.id`. The order this tracking follows |
| `invoice_id` | integer | nullable, must exist in `invoices.id` |
| `status` | string | a tracking status; default `pending`. Leave it out for the default: `null` or an empty value answers `500` |
| `current_phase` | string | a phase; default `initiation`. Leave it out for the default, as `status` |
| `metadata` | object | nullable |
| `start_time`, `end_time` | date | nullable; `end_time` after or equal to `start_time`. `start_time` is set to now whatever is sent |
| `files`, `files.*` | files | nullable array; each file max 10240 KB, the temp-upload MIME types. Saved as tracking files with a public URL |

- Every pending upload of `service_order_id` is published onto the new tracking, beside the `files` sent with it. The server does not check that the order belongs to `user_id` or to `service_id`: take all three from the same order.
- The user named by `user_id`/`user_type` gets a notification.
- Send `multipart/form-data` when there are files, and send `metadata` there as nested fields (`metadata[note]=...`). A JSON string is accepted but stored as text, so later reads return `metadata` as a string.

```http
POST /api/dashboard/service-trackings
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: multipart/form-data; boundary=----form

service_id=7
user_id=42
user_type=user
service_order_id=118
metadata[note]=Second round of designs
files[0]=(contract.pdf)
```

Without files, JSON works too:

```http
POST /api/dashboard/service-trackings
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{
  "service_id": 7,
  "user_id": 42,
  "user_type": "user",
  "service_order_id": 118,
  "metadata": { "note": "Second round of designs" }
}
```

201 Created, here for the multipart example. The row is the saved model before a reload: ids come back as sent (strings in multipart), and a field that was not sent, such as `invoice_id`, is missing:

```json
{
  "data": {
    "service_id": "7", "user_id": "42", "user_type": "user", "service_order_id": "118", "status": "pending",
    "current_phase": "initiation",
    "metadata": { "note": "Second round of designs" },
    "start_time": "2026-12-23T15:10:00.000000Z", "updated_at": "2026-12-23T15:10:00.000000Z",
    "created_at": "2026-12-23T15:10:00.000000Z", "id": 98,
    "files": [
      {
        "id": 214, "service_tracking_id": 98, "file_type": "attachment", "disk": "public_path",
        "path": "https://api.example.com/uploads/service-tracking/contract_6769c9d4e5f6a.pdf", "original_name": "contract.pdf",
        "mime_type": "application/pdf", "size": 91240, "uploaded_by": 1, "uploaded_by_type": "user",
        "created_at": "2026-12-23T15:10:00.000000Z", "updated_at": "2026-12-23T15:10:00.000000Z"
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Service is required (and 1 more error)", "errors": {"service_id": ["Service is required"], "user_type": ["User type must be either user or organization"]}}` | A rule failed. The custom messages are `Service is required`, `Selected service does not exist`, `User is required`, `User type is required`, `User type must be either user or organization`, `Invalid status value`, `Invalid phase value`, `End time must be after or equal to start time` |
| 500 | `{"message": "Something went wrong. Please try again later."}` | Server error |

### GET /api/dashboard/service-trackings/{serviceTracking}

One tracking with its owner.

```http
GET /api/dashboard/service-trackings/95
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, exactly the answer of [`GET /api/service-trackings/{serviceTracking}`](#get-apiservice-trackingsservicetracking), which holds the full example. It has no files; read them from the order detail's `trackings[].files`. The files of a tracking without an order are returned only by the create answer.

| Status | Body | When |
| --- | --- | --- |
| 404 | Laravel's model message | No such tracking |

### PUT /api/dashboard/service-trackings/{serviceTracking}

All fields are optional:

| Field | Type | Rules |
| --- | --- | --- |
| `service_id` | integer | must exist in `service_pages.id` |
| `user_id` | integer | |
| `user_type` | string | `user` or `organization` |
| `service_order_id` | integer | nullable, must exist in `service_orders.id`. A new value does not publish that order's pending uploads |
| `invoice_id` | integer | nullable, must exist in `invoices.id` |
| `status`, `current_phase` | string | A tracking status, a phase. Changing `status` here sets no `start_time` or `end_time`; the status route does |
| `metadata` | object | nullable. Replaces the old object. In multipart, nested fields only: a JSON string answers 422 |
| `start_time`, `end_time` | date | nullable; `end_time` after or equal to `start_time` when both are sent |
| `files`, `files.*` | files | nullable array; each file max 10240 KB, the temp-upload MIME types. Added to the tracking with a public URL; old files stay |

```http
PUT /api/dashboard/service-trackings/98
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{
  "status": "in_progress",
  "current_phase": "execution",
  "end_time": "2027-01-10"
}
```

With files, send `POST` with `_method=PUT`:

```http
POST /api/dashboard/service-trackings/98
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: multipart/form-data; boundary=----form

_method=PUT
files[0]=(final-design.pdf)
```

200 OK, here for the JSON example. The answer never holds the files:

```json
{
  "success": true, "message": "Service tracking updated successfully",
  "data": {
    "id": 98, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
    "status": "in_progress", "current_phase": "execution",
    "metadata": { "note": "Second round of designs" },
    "start_time": "2026-12-23T15:10:00.000000Z", "end_time": "2027-01-10T00:00:00.000000Z",
    "created_at": "2026-12-23T15:10:00.000000Z", "updated_at": "2026-12-24T08:00:00.000000Z",
    "service": {
      "id": 7, "slug": "logo-design", "price": "150.00", "price_before_discount": "200.00", "type": "one_time",
      "payment_type": "after_deal", "status": "active", "is_active": true, "whatsapp_number": "+96891234567", "orders_count": 12,
      "order": 1, "category_id": 3, "created_at": "2026-11-02T10:00:00.000000Z", "updated_at": "2026-12-20T08:12:00.000000Z"
    },
    "order": {
      "id": 118, "user_id": 42, "user_type": "user", "status": "pending", "deal_status": "pending", "price_after_deal": "120.00",
      "subscription_status": null, "payment_status": "pending", "invoice_id": 301, "service_page_id": 7,
      "metadata": {
        "items": { "metadata": [{ "key": "brand_name", "label": "Brand name", "value": "Nakhla Cafe", "type": "text" }] }
      },
      "is_deal": 1, "subscription_start_time": null, "subscription_end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
      "updated_at": "2026-12-23T11:02:40.000000Z"
    },
    "invoice": null
  }
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Invalid phase value", "errors": {"current_phase": ["Invalid phase value"]}}` | A rule failed, with the messages of the create route |
| 404 | Laravel's model message | No such tracking |

### PUT /api/dashboard/service-trackings/{serviceTracking}/status

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, `pending`, `in_progress`, `completed`, `cancelled` |

Going from `pending` to `in_progress` sets `start_time`; `completed` or `cancelled` sets `end_time`. Any status can follow any other.

```http
PUT /api/dashboard/service-trackings/95/status
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "status": "in_progress" }
```

200 OK, the tracking row without relations:

```json
{
  "success": true, "message": "Status updated successfully",
  "data": {
    "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
    "status": "in_progress", "current_phase": "initiation",
    "metadata": { "initial_setup": true },
    "start_time": "2026-12-23T12:00:00.000000Z", "end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
    "updated_at": "2026-12-23T12:00:00.000000Z"
  }
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Status must be one of: pending, in_progress, completed, cancelled", "errors": {"status": ["Status must be one of: pending, in_progress, completed, cancelled"]}}` | Not one of the statuses. Missing: `Status is required` |
| 404 | Laravel's model message | No such tracking |

### PUT /api/dashboard/service-trackings/{serviceTracking}/phase

| Field | Type | Rules |
| --- | --- | --- |
| `current_phase` | string | required, a phase name. Any phase, forward or back |

```http
PUT /api/dashboard/service-trackings/95/phase
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "current_phase": "execution" }
```

200 OK:

```json
{
  "success": true, "message": "Phase updated successfully",
  "data": {
    "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
    "status": "in_progress", "current_phase": "execution",
    "metadata": { "initial_setup": true },
    "start_time": "2026-12-23T12:00:00.000000Z", "end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
    "updated_at": "2026-12-24T09:00:00.000000Z"
  }
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Phase is required", "errors": {"current_phase": ["Phase is required"]}}` | Missing. Unknown: `Phase must be one of: initiation, planning, execution, monitoring, review, delivery, support` |
| 404 | Laravel's model message | No such tracking |

### POST /api/dashboard/service-trackings/{serviceTracking}/advance-phase

Moves the tracking to the next phase. No body. The `status` does not change.

```http
POST /api/dashboard/service-trackings/95/advance-phase
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

```json
{
  "success": true, "message": "Advanced to phase: monitoring",
  "data": {
    "id": 95, "service_id": 7, "user_id": 42, "user_type": "user", "service_order_id": 118, "invoice_id": null,
    "status": "in_progress", "current_phase": "monitoring",
    "metadata": { "initial_setup": true },
    "start_time": "2026-12-23T12:00:00.000000Z", "end_time": null, "created_at": "2026-12-23T09:20:11.000000Z",
    "updated_at": "2026-12-24T10:00:00.000000Z"
  }
}
```

| Status | Body | When |
| --- | --- | --- |
| 400 | `{"success": false, "message": "Already at the final phase"}` | The phase is `support` |
| 404 | Laravel's model message | No such tracking |

### DELETE /api/dashboard/service-trackings/{serviceTracking}

Deletes the tracking and its file rows. The files themselves stay on the server.

```http
DELETE /api/dashboard/service-trackings/98
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

```json
{ "success": true, "message": "Service tracking deleted successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | Laravel's model message | No such tracking |

### GET /api/dashboard/service-trackings/statistics

Query: `from_date`, `to_date` (`created_at` dates, `Y-m-d`). They apply to every count.

```http
GET /api/dashboard/service-trackings/statistics?from_date=2026-12-01&to_date=2026-12-31
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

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
    "by_service": [
      { "service_id": 7, "count": 9, "service": { "id": 7, "slug": "logo-design" } },
      { "service_id": 9, "count": 5, "service": { "id": 9, "slug": "business-cards" } }
    ]
  }
}
```

### GET /api/dashboard/service-trackings/options

The values for the filter, status and phase dropdowns.

```http
GET /api/dashboard/service-trackings/options
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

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

A form row: `id`, `service_page_id`, `name_ar`, `name_en`, `description_ar`, `description_en`, `version`, `is_active` (boolean), `created_at`, `updated_at`. Both public routes show a page's first active form, so keep one active form per page.

#### GET /api/dashboard/service-forms

| Query | Type | Notes |
| --- | --- | --- |
| `service_page_id` | integer | |
| `is_active` | boolean | `true`, `false`, `1`, `0` |
| `search` | string | Part of the Arabic or English name |
| `per_page` | integer | Default 15, 1 to 100 |
| `page` | integer | |

```http
GET /api/dashboard/service-forms?service_page_id=7
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, newest first, with `service_page` and `fields`. No match is `200` with an empty `data`:

```json
{
  "data": [
    {
      "id": 4, "service_page_id": 7, "name_ar": "موجز الشعار", "name_en": "Logo brief", "description_ar": "أخبرنا عن علامتك.",
      "description_en": "Tell us about your brand.", "version": 3, "is_active": true, "created_at": "2026-11-03T08:00:00.000000Z",
      "updated_at": "2026-12-20T08:12:00.000000Z",
      "service_page": { "id": 7, "slug": "logo-design" },
      "fields": [
        {
          "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
          "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
          "validation_rules": { "min_length": 2, "max_length": 60 },
          "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
          "updated_at": "2026-11-03T08:00:00.000000Z"
        },
        {
          "id": 16, "service_form_id": 4, "field_key": "style", "field_type": "radio", "label_ar": "النمط", "label_en": "Style",
          "placeholder_ar": null, "placeholder_en": null,
          "options": {
            "choices": [
              { "value": "modern", "label_ar": "حديث", "label_en": "Modern" },
              { "value": "classic", "label_ar": "كلاسيكي", "label_en": "Classic" }
            ]
          },
          "validation_rules": null, "order": 1, "visibility_logic": null, "is_required": true,
          "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-11-03T08:00:00.000000Z"
        }
      ]
    }
  ],
  "pagination": { "total": 1, "per_page": 15, "current_page": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null },
  "message": ""
}
```

#### POST /api/dashboard/service-forms

| Field | Store rules | Update rules |
| --- | --- | --- |
| `service_page_id` | required, must exist in `service_pages.id` | sometimes, exists |
| `name_ar`, `name_en` | required, string, max 255 | sometimes, string, max 255 |
| `description_ar`, `description_en` | nullable, string | same |
| `is_active` | boolean; leave it out for the default `true`. `null` passes the rules and answers `500` | boolean, not `null` |

```http
POST /api/dashboard/service-forms
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{
  "service_page_id": 7,
  "name_ar": "نموذج الطباعة",
  "name_en": "Print brief",
  "description_en": "Paper and quantity."
}
```

201 Created. The row is the saved model before a reload: a field that was not sent is missing, and so is `version` (it is 1). `is_active` is missing too unless it was sent; read it as `true`:

```json
{
  "data": {
    "service_page_id": 7, "name_ar": "نموذج الطباعة", "name_en": "Print brief", "description_en": "Paper and quantity.",
    "updated_at": "2026-12-23T17:00:00.000000Z", "created_at": "2026-12-23T17:00:00.000000Z", "id": 6, "fields": []
  },
  "message": "Service form created successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Selected service page does not exist", "errors": {"service_page_id": ["Selected service page does not exist"]}}` | A rule failed. Other custom messages: `Service page is required`, `Arabic name is required`, `English name is required` |

#### GET /api/dashboard/service-forms/{serviceForm}

```http
GET /api/dashboard/service-forms/4
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

```json
{
  "data": {
    "id": 4, "service_page_id": 7, "name_ar": "موجز الشعار", "name_en": "Logo brief", "description_ar": "أخبرنا عن علامتك.",
    "description_en": "Tell us about your brand.", "version": 3, "is_active": true, "created_at": "2026-11-03T08:00:00.000000Z",
    "updated_at": "2026-12-20T08:12:00.000000Z",
    "service_page": { "id": 7, "slug": "logo-design" },
    "fields": [
      {
        "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
        "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
        "validation_rules": { "min_length": 2, "max_length": 60 },
        "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
        "updated_at": "2026-11-03T08:00:00.000000Z"
      },
      {
        "id": 16, "service_form_id": 4, "field_key": "style", "field_type": "radio", "label_ar": "النمط", "label_en": "Style",
        "placeholder_ar": null, "placeholder_en": null,
        "options": {
          "choices": [
            { "value": "modern", "label_ar": "حديث", "label_en": "Modern" },
            { "value": "classic", "label_ar": "كلاسيكي", "label_en": "Classic" }
          ]
        },
        "validation_rules": null, "order": 1, "visibility_logic": null, "is_required": true,
        "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-11-03T08:00:00.000000Z"
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

`fields` are not sorted here: sort by `order`, or use the fields route. `404` with Laravel's model message when there is no such form.

#### PUT /api/dashboard/service-forms/{serviceForm}

The fields of the store route, all optional.

```http
PUT /api/dashboard/service-forms/4
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "name_en": "Logo and brand brief" }
```

200 OK; `version` goes up by 1:

```json
{
  "data": {
    "id": 4, "service_page_id": 7, "name_ar": "موجز الشعار", "name_en": "Logo and brand brief",
    "description_ar": "أخبرنا عن علامتك.", "description_en": "Tell us about your brand.", "version": 4, "is_active": true,
    "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-12-23T17:00:00.000000Z",
    "fields": [
      {
        "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
        "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
        "validation_rules": { "min_length": 2, "max_length": 60 },
        "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
        "updated_at": "2026-11-03T08:00:00.000000Z"
      },
      {
        "id": 16, "service_form_id": 4, "field_key": "style", "field_type": "radio", "label_ar": "النمط", "label_en": "Style",
        "placeholder_ar": null, "placeholder_en": null,
        "options": {
          "choices": [
            { "value": "modern", "label_ar": "حديث", "label_en": "Modern" },
            { "value": "classic", "label_ar": "كلاسيكي", "label_en": "Classic" }
          ]
        },
        "validation_rules": null, "order": 1, "visibility_logic": null, "is_required": true,
        "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-11-03T08:00:00.000000Z"
      }
    ]
  },
  "message": "Service form updated successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Selected service page does not exist", "errors": {"service_page_id": ["Selected service page does not exist"]}}` | A rule failed |
| 404 | Laravel's model message | No such form |

#### DELETE /api/dashboard/service-forms/{serviceForm}

Its fields, submissions and answers are deleted too. Confirm with the admin first.

```http
DELETE /api/dashboard/service-forms/4
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, or `404` with Laravel's model message:

```json
{ "data": [], "message": "Service form deleted successfully" }
```

#### POST /api/dashboard/service-forms/{serviceForm}/duplicate

Copies the form with its fields, on the same page. No body. The copy is inactive with `version` 1.

```http
POST /api/dashboard/service-forms/4/duplicate
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

201 Created, or `404` with Laravel's model message:

```json
{
  "data": {
    "service_page_id": 7, "name_ar": "موجز الشعار", "name_en": "Logo brief", "description_ar": "أخبرنا عن علامتك.",
    "description_en": "Tell us about your brand.", "version": 1, "is_active": false, "updated_at": "2026-12-23T17:00:00.000000Z",
    "created_at": "2026-12-23T17:00:00.000000Z", "id": 8,
    "fields": [
      {
        "id": 31, "service_form_id": 8, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
        "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
        "validation_rules": { "min_length": 2, "max_length": 60 },
        "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-12-23T17:00:00.000000Z",
        "updated_at": "2026-12-23T17:00:00.000000Z"
      },
      {
        "id": 32, "service_form_id": 8, "field_key": "style", "field_type": "radio", "label_ar": "النمط", "label_en": "Style",
        "placeholder_ar": null, "placeholder_en": null,
        "options": {
          "choices": [
            { "value": "modern", "label_ar": "حديث", "label_en": "Modern" },
            { "value": "classic", "label_ar": "كلاسيكي", "label_en": "Classic" }
          ]
        },
        "validation_rules": null, "order": 1, "visibility_logic": null, "is_required": true,
        "created_at": "2026-12-23T17:00:00.000000Z", "updated_at": "2026-12-23T17:00:00.000000Z"
      }
    ]
  },
  "message": "Service form duplicated successfully"
}
```

#### POST /api/dashboard/service-forms/{serviceForm}/toggle-active

Turns an active form off and an inactive one on. No body. It does not turn off the page's other forms.

```http
POST /api/dashboard/service-forms/4/toggle-active
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, or `404` with Laravel's model message. The other way round, `message` is `Form activated`:

```json
{
  "data": {
    "id": 4, "service_page_id": 7, "name_ar": "موجز الشعار", "name_en": "Logo brief", "description_ar": "أخبرنا عن علامتك.",
    "description_en": "Tell us about your brand.", "version": 3, "is_active": false, "created_at": "2026-11-03T08:00:00.000000Z",
    "updated_at": "2026-12-23T17:00:00.000000Z"
  },
  "message": "Form deactivated"
}
```

### Fields

A field row: `id`, `service_form_id`, `field_key`, `field_type`, `label_ar`, `label_en`, `placeholder_ar`, `placeholder_en`, `options` (object or `null`), `validation_rules` (object or `null`), `order`, `visibility_logic` (object or `null`), `is_required` (boolean), `created_at`, `updated_at`.

#### GET /api/dashboard/service-forms/{serviceForm}/fields

```http
GET /api/dashboard/service-forms/4/fields
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, sorted by `order`, or `404` with Laravel's model message when there is no such form:

```json
{
  "data": [
    {
      "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
      "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
      "validation_rules": { "min_length": 2, "max_length": 60 },
      "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
      "updated_at": "2026-11-03T08:00:00.000000Z"
    },
    {
      "id": 16, "service_form_id": 4, "field_key": "style", "field_type": "radio", "label_ar": "النمط", "label_en": "Style",
      "placeholder_ar": null, "placeholder_en": null,
      "options": {
        "choices": [
          { "value": "modern", "label_ar": "حديث", "label_en": "Modern" },
          { "value": "classic", "label_ar": "كلاسيكي", "label_en": "Classic" }
        ]
      },
      "validation_rules": null, "order": 1, "visibility_logic": null, "is_required": true,
      "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-11-03T08:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

A field made by the page editor also has `width`, `rows` and `accept` inside `options`.

#### POST /api/dashboard/service-forms/{serviceForm}/fields

| Field | Rules |
| --- | --- |
| `field_key` | required, string, max 100, `^[a-z][a-z0-9_]*$`, unique within this form |
| `field_type` | required, one of the types from `/types` |
| `label_ar`, `label_en` | required, string, max 255 |
| `placeholder_ar`, `placeholder_en` | nullable, string, max 255 |
| `options` | nullable, object; `options.choices` nullable array of `{value, label_ar, label_en}` (all strings, required when `choices` is sent). Any other key in `options` is dropped |
| `validation_rules` | nullable, object: `min_length` (integer ≥ 0), `max_length` (integer ≥ 1), `min_value`, `max_value` (numeric), `pattern` (string), `file_size_kb` (integer ≥ 1), `mime_types` (array, for example `["application/pdf", "image/png"]`), `min_date`, `max_date` (date). Any other key is dropped |
| `order` | nullable, integer ≥ 0. Without it, the field goes last |
| `visibility_logic` | nullable, object: `depends_on` (string, required with it), `condition` (required with it: `equals`, `not_equals`, `contains`, `not_empty`, `empty`), `value` |
| `is_required` | boolean; leave it out for the default `false`. `null` passes the rules and answers `500` |

What the submission check does with these values, so the field editor can warn the admin:

- `pattern`: write a `/` as `\/`. With an unescaped one, every submission that answers the field gets a `500`.
- `mime_types`: the part after `/` must be a file extension, so only types such as `application/pdf`, `image/png`, `image/jpeg` and `image/webp` work. The Word and Excel types refuse every file. For those, leave `mime_types` out.
- A choice `value` of a `dropdown` or `radio` must not hold a comma: an answer with one is refused.

```http
POST /api/dashboard/service-forms/6/fields
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{
  "field_key": "paper",
  "field_type": "dropdown",
  "label_ar": "الورق",
  "label_en": "Paper",
  "options": {
    "choices": [
      { "value": "matte", "label_ar": "مطفي", "label_en": "Matte" },
      { "value": "glossy", "label_ar": "لامع", "label_en": "Glossy" }
    ]
  },
  "is_required": true
}
```

201 Created. The row is the saved model before a reload: an optional field that was not sent is missing. The form `version` goes up by 1:

```json
{
  "data": {
    "field_key": "paper", "field_type": "dropdown", "label_ar": "الورق", "label_en": "Paper",
    "options": {
      "choices": [
        { "value": "matte", "label_ar": "مطفي", "label_en": "Matte" },
        { "value": "glossy", "label_ar": "لامع", "label_en": "Glossy" }
      ]
    },
    "is_required": true, "service_form_id": 6, "order": 1, "updated_at": "2026-12-23T17:00:00.000000Z",
    "created_at": "2026-12-23T17:00:00.000000Z", "id": 40
  },
  "message": "Field added successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Field key already exists in this form", "errors": {"field_key": ["Field key already exists in this form"]}}` | A rule failed. Other custom messages: `Field key is required`, `Field key must start with a letter and contain only lowercase letters, numbers, and underscores`, `Field type is required`, `Invalid field type`, `Arabic label is required`, `English label is required` |
| 404 | Laravel's model message | No such form |

#### PUT /api/dashboard/service-forms/{serviceForm}/fields/order

| Field | Rules |
| --- | --- |
| `fields` | required, array |
| `fields.*.id` | required, must exist in `service_form_fields.id`. An id of another form is skipped |
| `fields.*.order` | required, integer ≥ 0 |

```http
PUT /api/dashboard/service-forms/4/fields/order
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "fields": [{ "id": 16, "order": 0 }, { "id": 15, "order": 1 }] }
```

200 OK, all the form's fields sorted. The form `version` goes up by 1:

```json
{
  "data": [
    {
      "id": 16, "service_form_id": 4, "field_key": "style", "field_type": "radio", "label_ar": "النمط", "label_en": "Style",
      "placeholder_ar": null, "placeholder_en": null,
      "options": {
        "choices": [
          { "value": "modern", "label_ar": "حديث", "label_en": "Modern" },
          { "value": "classic", "label_ar": "كلاسيكي", "label_en": "Classic" }
        ]
      },
      "validation_rules": null, "order": 0, "visibility_logic": null, "is_required": true,
      "created_at": "2026-11-03T08:00:00.000000Z", "updated_at": "2026-12-23T17:00:00.000000Z"
    },
    {
      "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
      "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
      "validation_rules": { "min_length": 2, "max_length": 60 },
      "order": 1, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
      "updated_at": "2026-12-23T17:00:00.000000Z"
    }
  ],
  "message": "Fields reordered successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The fields field is required.", "errors": {"fields": ["The fields field is required."]}}` | A rule failed. Laravel default shape |
| 404 | Laravel's model message | No such form |

#### GET /api/dashboard/service-form-fields/types

```http
GET /api/dashboard/service-form-fields/types
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

```json
{
  "data": {
    "field_types": ["short_text", "long_text", "email", "number", "dropdown", "checkbox", "radio", "file_upload", "image_upload", "url", "date", "multi_select", "phone", "time", "datetime"],
    "visibility_conditions": ["equals", "not_equals", "contains", "not_empty", "empty"]
  },
  "message": "Data Founded Successfully"
}
```

#### GET /api/dashboard/service-form-fields/{serviceFormField}

```http
GET /api/dashboard/service-form-fields/15
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, or `404` with Laravel's model message:

```json
{
  "data": {
    "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
    "label_en": "Brand name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
    "validation_rules": { "min_length": 2, "max_length": 60 },
    "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
    "updated_at": "2026-11-03T08:00:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

#### PUT /api/dashboard/service-form-fields/{serviceFormField}

The fields of the store route, all optional, with these differences:

- `field_key` must be unique within the field's own form, this field aside.
- `validation_rules` and `visibility_logic` are any object: their keys are not checked, and the object sent replaces the old one. `null` clears them.
- `options` keeps `choices` only: `width`, `rows` and `accept` set by the page editor are lost when `options` is sent. `options: null` changes nothing.
- `order` and `is_required` must not be `null`: that answers `500`.

```http
PUT /api/dashboard/service-form-fields/15
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{
  "label_en": "Business name",
  "validation_rules": { "min_length": 2, "max_length": 80 }
}
```

200 OK. The form `version` goes up by 1:

```json
{
  "data": {
    "id": 15, "service_form_id": 4, "field_key": "brand_name", "field_type": "short_text", "label_ar": "اسم العلامة",
    "label_en": "Business name", "placeholder_ar": "اسم نشاطك", "placeholder_en": "Your business name", "options": null,
    "validation_rules": { "min_length": 2, "max_length": 80 },
    "order": 0, "visibility_logic": null, "is_required": true, "created_at": "2026-11-03T08:00:00.000000Z",
    "updated_at": "2026-12-23T17:00:00.000000Z"
  },
  "message": "Field updated successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "Invalid field type", "errors": {"field_type": ["Invalid field type"]}}` | A rule failed. Also `Field key already exists in this form` and the `field_key` pattern message above |
| 404 | Laravel's model message | No such field |

#### DELETE /api/dashboard/service-form-fields/{serviceFormField}

Saved answers to this field are deleted too. The form `version` goes up by 1.

```http
DELETE /api/dashboard/service-form-fields/15
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, or `404` with Laravel's model message:

```json
{ "data": [], "message": "Field deleted successfully" }
```

---

## Admin: form submissions

### GET /api/dashboard/form-submissions

| Query | Type | Notes |
| --- | --- | --- |
| `service_form_id` | integer | |
| `status` | string | `pending`, `reviewed`, `approved`, `rejected` |
| `user_type` | string | `user` or `organization` |
| `from_date`, `to_date` | date | `created_at` dates, `Y-m-d` |
| `per_page` | integer | Default 15, 1 to 100 |
| `page` | integer | |

```http
GET /api/dashboard/form-submissions?service_form_id=4&status=pending
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, newest first. No match is `200` with an empty `data`:

```json
{
  "data": [
    {
      "id": 57, "service_form_id": 4, "user_id": 42, "user_type": "user", "status": "pending", "service_tracking_id": null,
      "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-23T09:10:00.000000Z",
      "form": {
        "id": 4, "name_ar": "موجز الشعار", "name_en": "Logo brief", "service_page_id": 7,
        "service_page": { "id": 7, "slug": "logo-design" }
      }
    }
  ],
  "pagination": { "total": 1, "per_page": 15, "current_page": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null },
  "message": ""
}
```

The sender is only in `user_id` and `user_type` here; the detail route returns the account and the answers.

### GET /api/dashboard/form-submissions/statistics

Query: `service_form_id`, `from_date`, `to_date`; they apply to every count, `by_form` included.

```http
GET /api/dashboard/form-submissions/statistics?service_form_id=4
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK:

```json
{
  "data": {
    "total": 9, "pending": 4, "reviewed": 2, "approved": 2, "rejected": 1,
    "by_form": [{"service_form_id": 4, "count": 9, "form": {"id": 4, "name_en": "Logo brief"}}]
  },
  "message": "Data Founded Successfully"
}
```

### GET /api/dashboard/form-submissions/{submission}

```http
GET /api/dashboard/form-submissions/57
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, exactly the answer of [`GET /api/form-submissions/{submission}`](#get-apiform-submissionssubmission), which holds the full example. `404` with Laravel's model message when there is no such submission.

### PUT /api/dashboard/form-submissions/{submission}/status

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, `pending`, `reviewed`, `approved` or `rejected` |

```http
PUT /api/dashboard/form-submissions/57/status
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
Content-Type: application/json

{ "status": "approved" }
```

200 OK, the submission row. The sender gets no notification:

```json
{
  "data": {
    "id": 57, "service_form_id": 4, "user_id": 42, "user_type": "user", "status": "approved", "service_tracking_id": null,
    "created_at": "2026-12-23T09:10:00.000000Z", "updated_at": "2026-12-24T09:30:00.000000Z"
  },
  "message": "Status updated successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The selected status is invalid.", "errors": {"status": ["The selected status is invalid."]}}` | Not one of the four, or missing. Laravel default shape |
| 404 | Laravel's model message | No such submission |

### DELETE /api/dashboard/form-submissions/{submission}

Deletes the submission, its answers and the files uploaded with it.

```http
DELETE /api/dashboard/form-submissions/57
Accept: application/json
Authorization: Bearer 3|aD5mN8qR1tV4xZ7cF0gJ2kL6pS9uW3yB5eH8iO1
```

200 OK, or `404` with Laravel's model message:

```json
{ "data": [], "message": "Submission deleted successfully" }
```

---

## Frontend notes

- Branch the order button on the page's `payment_type`: `direct` goes to the Billing checkout, `after_deal` to `POST /api/service-orders`.
- Send `metadata` on `POST /api/service-orders` as an object (a JSON string in multipart), and put form answers at `items.metadata` so the order detail shows them in `form_data`. Only active `after_deal` pages can be ordered there; handle the 422 on `service_id`.
- The server validates form answers only on form submissions. Validate the order form in the frontend with the field rules, and apply `visibility` yourself.
- Uploads need an order: use `files[]` with the order, and `POST /api/uploads/temp` only for files added later. An added file stays private until the order's payment is confirmed (direct or after-deal) or an admin creates a tracking for the order.
- Several lists answer `404 {}` when empty (`/api/service-orders/mine`, the category lists, the admin order list). Show an empty state, not an error. This may change after the owner decides how empty lists answer.
- Create answers often hold the saved model before a reload: numbers and ids come back as sent, and fields that were not sent are missing. The sections say where. After a create, read the record with its GET when the screen needs every field.
- In the page editor, send only what changed. Sending `solution_section.features`, `testimonials` or `form` rewrites the whole list, with the losses described in [the page update](#post-apidashboardservice-pages-and-put-apidashboardservice-pagesid).
- Leave empty filters out of list queries, and build page links from `current_page` (see [Empty filters and page links](#empty-filters-and-page-links)).
- Response envelopes differ by route: `{"data", "message"}`, `{"success", "data"}`, a raw paginator inside `data`, or `{"data", "pagination", "message"}`. Each section above shows which.
- Money comes as two-decimal strings on raw rows (`"150.00"`) and as numbers in `ServiceOrderResource` (`150`).
- A service page with orders or trackings cannot be deleted (409). Offer to set it `inactive` instead.
- After a direct-service payment, poll [the Billing invoice status](billing.md#get-apipaymentinvoicesinvoicenumberstatus) until it is `paid`, then load `/api/service-orders/mine`: the tracking exists only after the webhook ran.
- Deprecated aliases, do not call: `/api/add-service-message`, `/api/service/{slug}/form`, `/api/public-service-categories`, `/api/all-service-categories`, `/api/all-service-public-categories`, `/api/store-service-order`, `/api/user-service-orders`, `/api/user-service-orders/{id}`, `/api/my-service-trackings`, `/api/my-service-trackings/{id}`, `/api/my-active-trackings-count`, `/api/cancel-my-tracking/{id}`, `/api/tracking-by-order/{id}`, `/api/tracking-by-invoice/{id}`, `/api/submit-service-form/{id}`, `/api/my-form-submissions`, `/api/my-form-submission/{id}`, and every admin path in `routes/api/services.php` outside `/api/dashboard/...`. `POST /api/dashboard/service-pages/{id}` without `_method=PUT` is an alias too; with it, the request is the current `PUT` route.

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
- [ ] Dashboard: page editor sends images of features and testimonials again whenever it sends those lists, and leaves unchanged sections out
- [ ] Dashboard: categories (create with optional `is_active`, edit, on/off, search, delete), contact messages status
- [ ] Dashboard: orders list with filters and options, order status, invoice creation for after-deal orders (409 when already priced)
- [ ] Dashboard: trackings list, create and update with files, status, phase, advance, statistics
- [ ] Dashboard: forms and fields editor (types, reorder, duplicate, toggle), submissions list, statistics and status
