# Billing: frontend integration plan

Paying with Stripe Checkout (cards, paid bookings, services and agreed service deals), the payment result pages, the account's wallet and transaction history, withdraw requests, the currency list, and the admin screens for invoices, wallets, withdraw requests and currencies.

- Routes: `routes/api/billing.php`
- Controllers: `App\Http\Controllers\Billing\CheckoutController`, `InvoiceController`, `WalletController`, `TransactionController`, `WithdrawRequestController`, `CurrencyController`, `StripeWebhookController`
- Requests: `app/Http/Requests/Billing/`
- Services: `App\Services\Billing\CheckoutService`, `StripeGateway`, `Checkout\CartBuilder`, `WalletService`, `WithdrawRequestService`, and the queued job `App\Jobs\Billing\FulfillInvoiceJob`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

What a payment delivers (issued cards, the appointment, the service order) is shown in the Cards, Organizations and Services plans.

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| POST | `/api/payment/create-session` | Signed in (`book` is for user accounts only) | `orders` |
| GET | `/api/payment/invoices/{invoiceNumber}/status` | Signed in, owner of the invoice | none |
| POST | `/api/stripe/webhook` | Stripe only, never the frontend | none |
| GET | `/api/wallet` | Signed in | none |
| GET | `/api/transactions` | Signed in | none |
| POST | `/api/withdraw-requests` | Signed in | none |
| GET | `/api/currencies` | Public | none |
| GET | `/api/dashboard/invoices` | Admin | `admin` |
| POST | `/api/dashboard/wallets/{type}/{accountId}/deposit` | Admin | `admin` |
| POST | `/api/dashboard/wallets/{type}/{accountId}/pending` | Admin | `admin` |
| POST | `/api/dashboard/wallets/{type}/{accountId}/pending/release` | Admin | `admin` |
| GET | `/api/dashboard/withdraw-requests` | Admin | `admin` |
| GET | `/api/dashboard/withdraw-requests/{withdrawRequest}` | Admin | `admin` |
| POST | `/api/dashboard/withdraw-requests/{withdrawRequest}/approve` | Admin | `admin` |
| POST | `/api/dashboard/withdraw-requests/{withdrawRequest}/reject` | Admin | `admin` |
| POST | `/api/dashboard/currencies` | Admin | `admin` |
| GET | `/api/dashboard/currencies/{currency}` | Admin | `admin` |
| PUT | `/api/dashboard/currencies/{currency}` | Admin | `admin` |
| DELETE | `/api/dashboard/currencies/{currency}` | Admin | `admin` |

"Signed in" routes take a user or an organization token. Admin routes are under `/api/dashboard/...`.

Rate limits (`App\Providers\AppServiceProvider::configureRateLimiting`):

| Name | Limit |
| --- | --- |
| `orders` | 10 a minute per account. The counter is shared with the other `throttle:orders` routes: placing a service order and uploading order files (Services plan) |
| `admin` | 300 a minute per admin |

No Billing route uses `cache.public`.

## Validation shape for this domain

Two shapes, depending on the endpoint:

- `POST /api/payment/create-session` uses `CreateCheckoutRequest`, which extends Laravel's `FormRequest`: Laravel's default 422 shape (`message` plus an array per field). Its business errors (an unavailable card, a time that cannot be booked) use the same shape. See [conventions.md](conventions.md#422-validation-laravels-default).
- The invoice list, wallet, transaction, withdraw and currency requests (`AccountQueryRequest`, `ListInvoicesRequest`, `AdjustWalletRequest`, `StoreWithdrawRequest`, `ListWithdrawRequestsRequest`, `RejectWithdrawRequest`, `StoreCurrencyRequest`, `UpdateCurrencyRequest`) extend `BaseFormRequest`: `{"errors": {"field": "message"}}`. See [conventions.md](conventions.md#422-validation-from-a-baseformrequest).

Rule messages and the Billing business messages (`lang/{ar,en}/billing.php`, and the booking-time errors) follow `Accept-Language`. The examples below show the `en` texts. Do not match on a message's text; use the status and the field. These stay fixed English texts whatever the language: `Data Founded Successfully`, `Forbidden` on the invoice status, `Invalid signature` on the webhook, `Access denied. Admins only.`, and Laravel's own `Unauthenticated.`, `This action is unauthorized.`, 404 messages and `Too Many Attempts.`.

## Errors shared by the endpoints

The error tables below list what is particular to each endpoint. These hold for every endpoint of the access level:

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | Signed in and Admin routes: the token is missing, expired or revoked |
| 403 | `{"message": "Access denied. Admins only."}` | Admin routes: a user who is not an admin, or any organization token. Checked before the id in the URL, so a non-admin gets 403 for an unknown id too |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Routes with a rate limit, when it is passed |
| 500 | `{"message": "Server Error"}` | An unexpected failure |

`GET /api/currencies` is public and has no error of its own.

## Money

- Prices are stored as decimals with 2 places and come back as strings, for example `"12.50"`. Parse them with `Number()` before doing maths.
- The payment currency is set on the server (`config('services.stripe.currency')`, `STRIPE_CURRENCY`, default `omr`). It is not chosen by the frontend. Invoices store it in upper case, for example `OMR`.
- Stripe is charged in the currency's smallest unit (`App\Support\Billing\Money`). OMR has 3 decimal places, so `12.50` OMR is charged as `12500` baisa. The frontend never sends or sees minor units.
- Wallet balances are in the same decimal form. The wallet has no currency field.
- Wallet, transaction and withdraw amounts are stored with 2 decimal places (`decimal(10,2)`). Send at most 2 decimals; extra ones are rounded away.

---

## Paying with Stripe Checkout

The frontend names what to buy. The server prices it from the database, records a `pending` invoice, opens a Stripe Checkout Session and returns its URL. The browser pays on Stripe's page. Stripe then calls the webhook, which queues `FulfillInvoiceJob`; the job checks the amount and delivers the purchase. Coming back to the success page does not complete anything: the frontend polls the invoice status until it changes.

```text
Frontend → POST /api/payment/create-session {data_type, ...}
         ← 201 {data: {invoice_number, url}}
Browser  → url (Stripe Checkout, open for 60 minutes)
Paid     → {FRONTEND_URL}/successpayment?invoice_number=<uuid>&payment_type=<data_type>&session_id=cs_test_...
Cancel   → {FRONTEND_URL}/paymentfailed?invoice_number=<uuid>&payment_type=<data_type>
Stripe   → POST /api/stripe/webhook → queued FulfillInvoiceJob → invoice status "paid"
Frontend → GET /api/payment/invoices/{invoice_number}/status (poll) until status is not "pending"
           (it ends as "paid", "refund_due", "needs_review" or "canceled")
```

`FRONTEND_URL` is set on the API server (`config('app.frontend_url')`, trailing slash removed). The frontend must have pages at `/successpayment` and `/paymentfailed`.

### POST /api/payment/create-session

Send only ids and quantities. Prices sent by the client are ignored (`CartBuilder` reads them from the database).

Send JSON, or `multipart/form-data` for a `service` with files. Leave out the fields that belong to another `data_type`: do not send them as `null` or as empty form fields. `items`, `organization_id`, `start_time`, `service_id` and `order_id` are checked whenever they are present, and an empty value fails with 422 (only `notes`, `service_metadata`, `files`, `ref_code`, `country` and `device_type` may be `null`).

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `data_type` | string | required, one of `cards`, `book`, `service`, `deal_service` | What is bought |
| `items` | array | required when `data_type` is `cards`; array, 1 to 20 rows | Cards to buy |
| `items.*.id` | integer | required, no repeats in the list | A card id |
| `items.*.quantity` | integer | required, 1 to 20 | |
| `organization_id` | integer | required when `data_type` is `book`; must exist in `organizations` | |
| `start_time` | string | required when `data_type` is `book`; format `Y-m-d H:i` or `Y-m-d H:i:s` | The appointment start, as a clock time in Oman without a zone, for example `2026-12-28 10:00` or `2026-12-28 10:00:00`. A time that has passed in Oman is refused |
| `notes` | string | optional, max 1000 | Saved on the appointment (`book`) |
| `service_id` | integer | required when `data_type` is `service`; must exist in `service_pages` | |
| `service_metadata` | object | optional | The service form answers (`service`), in the shape shown in [the service example](#request-examples). In `multipart/form-data`, send it as a JSON string; the server decodes it. A string that is not valid JSON answers 422 |
| `files` | file[] | optional, at most 5 files | Attached to the new service order (`service` only; ignored for other types) |
| `files.*` | file | `pdf`, `doc`, `docx`, `xls`, `xlsx`, `jpg`, `jpeg`, `png`, `webp`; max 5120 KB each | |
| `order_id` | integer | required when `data_type` is `deal_service`; must exist in `service_orders` | A service order with an agreed price |
| `ref_code` | string | optional, must exist in `promoters.referral_code` | A promoter's referral code |
| `country` | string | optional, max 100 | Stored for referral reports |
| `device_type` | string | optional, max 50 | Stored for referral reports |

What each `data_type` needs and checks (`App\Services\Billing\Checkout\CartBuilder`):

| `data_type` | Send | Price used | Refused when |
| --- | --- | --- | --- |
| `cards` | `items` | Each card's `price` × quantity | A card does not exist or is not `active` |
| `book` | `organization_id`, `start_time`, optional `notes` | The organization's `confirmation_price` | The caller is an organization (403); the organization has `booking_status` off or no `confirmation_price`; `start_time` has passed in Oman; the 30-minute slot is outside its `open_at`–`close_at` hours, already booked, or blocked by the organization |
| `service` | `service_id`, optional `service_metadata` and `files` | The service page's `price` | The service is not `active`, or its `payment_type` is not `direct` (`after_deal` services are paid through `deal_service`) |
| `deal_service` | `order_id` | The order's `price_after_deal` | The order belongs to another account (403); it is not a deal, its `payment_status` is not `pending`, or it has no `price_after_deal` |

A `ref_code` of an `active` promoter takes that promoter's `discount_percentage` off the whole order. A promoter's own code gives no discount. A code that exists but whose promoter is not `active` passes validation and gives no discount.

#### Request examples

Every `data_type` is sent to the same URL with the same headers. `ref_code`, `country` and `device_type` may be added to any of them.

`cards`:

```http
POST /api/payment/create-session
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "data_type": "cards",
  "items": [
    { "id": 3, "quantity": 2 }
  ],
  "ref_code": "SAVE10",
  "country": "Oman",
  "device_type": "desktop"
}
```

`book` (a user token only):

```http
POST /api/payment/create-session
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "data_type": "book",
  "organization_id": 7,
  "start_time": "2026-12-28 10:00:00",
  "notes": "First visit"
}
```

`start_time` is the time on the clock in Oman (`config('app.booking_timezone')`, `Asia/Muscat`), the same clock as the organization's `open_at` and `close_at`. Send it without a zone or offset, and do not convert it to UTC.

`service` without files, as JSON:

```http
POST /api/payment/create-session
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "data_type": "service",
  "service_id": 12,
  "service_metadata": {
    "items": {
      "metadata": [
        { "key": "brand_name", "label": "Brand name", "value": "Al Noor Trading", "type": "text" },
        { "key": "colors", "label": "Preferred colors", "value": ["blue", "white"], "type": "checkbox" }
      ]
    }
  }
}
```

`service_metadata` is stored on the order as it is sent, and the server does not check the answers. The order detail builds its `form_data` only from a list at `items.metadata`, so keep this shape; answers sent as a flat object are stored but do not show there. The keys, labels and types come from the service's form ([Services plan](services.md#form-answers-in-the-order)).

`service` with files, as `multipart/form-data` (let the browser set the `Content-Type` with its boundary):

```text
data_type=service
service_id=12
service_metadata={"items":{"metadata":[{"key":"brand_name","label":"Brand name","value":"Al Noor Trading","type":"text"}]}}
files[]=<brief.pdf>
files[]=<logo.png>
```

`deal_service` (the account that placed the order):

```http
POST /api/payment/create-session
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "data_type": "deal_service",
  "order_id": 118
}
```

`order_id` is the `id` of an after-deal service order whose price an admin has set (`price_after_deal`, Services plan). Files for such an order are uploaded to the order, not sent here.

#### 201 Created

```json
{
  "data": {
    "invoice_number": "9b2f6c1e-4d7a-4b8e-9f3a-2c5d8e1f0a7b",
    "url": "https://checkout.stripe.com/c/pay/cs_test_a1B2c3D4e5F6g7H8"
  }
}
```

The answer has the same shape for every `data_type`.

- Keep `invoice_number` (for example in `sessionStorage`); it also comes back in the redirect URLs.
- Send the browser to `url` with a full page navigation (`window.location.href = url`). The Stripe session expires 60 minutes after it is created (`StripeGateway::SESSION_LIFETIME_MINUTES`).
- The answer has no total. The amount to pay shows on Stripe's page, and later in the status endpoint.
- Side effects at this point: a `pending` invoice; for `service`, a new service order with `status` and `payment_status` `pending`, and the uploaded files; when the `ref_code` gave a discount, a referral purchase record for the promoter (Marketing plan). The promoter's commission is added only once the invoice is `paid`.
- Each call opens a new Stripe page with its own invoice and does not close an earlier one, which can still be paid until it expires. For one `deal_service` order, do not leave two payment pages open: the server does not stop both from being paid.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The items field is required when data type is cards.", "errors": {"items": ["The items field is required when data type is cards."]}}` | A rule above failed |
| 422 | `errors["items.0.quantity"]`: `The items.0.quantity must be at least 1.` | A rule on a row failed. The key holds the row's position, as it does for `items.0.id` and `files.0` |
| 422 | `errors.organization_id`, `errors.service_id` or `errors.order_id`: `The selected organization id is invalid.` (`service id`, `order id`) | No such record |
| 422 | `errors.ref_code`: `The selected ref code is invalid.` | No promoter has this code |
| 422 | `{"message": "One of the cards is not available.", "errors": {"items": ["One of the cards is not available."]}}` | A card is missing, not active, or in a switched-off category |
| 422 | `errors.organization_id`: `This organization does not take paid bookings.` | Booking is off or the organization has no price |
| 422 | `errors.start_time`: `This organization is not taking bookings.` | The organization is not `published` |
| 422 | `errors.start_time`: `Selected time has already passed.` | `start_time` is before now in Oman |
| 422 | `errors.start_time`: `Selected time is outside working hours.` | The slot is outside `open_at`–`close_at` |
| 422 | `errors.start_time`: `This time slot is already booked.` | The slot overlaps a pending or confirmed appointment, or a time the organization blocked |
| 422 | `errors.service_id`: `This service cannot be bought directly.` | Inactive service, or not `direct` |
| 422 | `errors.order_id`: `This order has nothing to pay.` | Not a deal, already paid, or no agreed price |
| 422 | `errors.data_type`: `There is nothing to pay for.` | The total is 0 |
| 403 | `{"message": "This action is unauthorized."}` | `book` with an organization token, or `deal_service` for another account's order |
| 502 | `{"message": "The payment page could not be opened. Please try again."}` | Stripe refused the session. The invoice is set to `canceled` |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than the `orders` limit |

The rows that show only `errors.<field>` have the same full body as the first row: `message`, and the text in an array under the field. A 403 is decided before the 422 rules.

The `start_time` messages come from `AppointmentService` (`whyNotOffered`, `whyUnbookable`) in the language of `Accept-Language`, like the other messages in this table.

### The return pages

Stripe sends the browser back to one of two frontend pages (`App\Services\Billing\StripeGateway::createCheckout`):

| Page | Query | When |
| --- | --- | --- |
| `{FRONTEND_URL}/successpayment` | `invoice_number`, `payment_type`, `session_id` | The person paid on Stripe |
| `{FRONTEND_URL}/paymentfailed` | `invoice_number`, `payment_type` | The person pressed back or cancel on Stripe |

- `payment_type` is the `data_type` that was sent (`cards`, `book`, `service`, `deal_service`). Use it to pick the text and the link to the bought item.
- `session_id` is Stripe's Checkout Session id (`cs_test_...`). No API route takes it; the frontend can ignore it.
- Arriving on `/successpayment` does not mean the order is delivered. Show "processing" and poll the status endpoint.
- On `/paymentfailed`, the invoice stays `pending` until Stripe expires the session (up to 60 minutes after it was created), then becomes `canceled`. Do not poll there. Offer a "Try again" button that calls `POST /api/payment/create-session` again; that creates a new invoice.

### GET /api/payment/invoices/{invoiceNumber}/status

The payment result page polls this until `status` is no longer `pending`.

| Path | Type | Notes |
| --- | --- | --- |
| `invoiceNumber` | string | The `invoice_number` UUID |

```http
GET /api/payment/invoices/9b2f6c1e-4d7a-4b8e-9f3a-2c5d8e1f0a7b/status
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

#### 200 OK

```json
{
  "data": {
    "invoice_number": "9b2f6c1e-4d7a-4b8e-9f3a-2c5d8e1f0a7b",
    "status": "paid",
    "invoice_type": "cards",
    "total": "22.50",
    "currency": "OMR"
  }
}
```

While the payment is being processed, the same body comes with another `status`:

```json
{
  "data": {
    "invoice_number": "9b2f6c1e-4d7a-4b8e-9f3a-2c5d8e1f0a7b",
    "status": "pending",
    "invoice_type": "cards",
    "total": "22.50",
    "currency": "OMR"
  }
}
```

| `status` | Meaning | What to show |
| --- | --- | --- |
| `pending` | Not paid yet, or paid and still being delivered | Keep polling |
| `paid` | Paid and delivered | Success, with a link to the cards, the appointment or the service order |
| `refund_due` | Paid, but not delivered: for `book`, the time was taken by someone else during payment; for `deal_service`, the order was already paid from another payment page | The payment could not be used and an admin will refund it |
| `needs_review` | A payment arrived, but its amount or currency is not the one the invoice asked for. Nothing was delivered | The payment is being checked by the team, who will contact the person. Do not offer to pay again |
| `canceled` | The Stripe session expired, a delayed payment failed, or Stripe refused to open the session | The payment did not go through; offer to try again |

- `invoice_type` is the `data_type` of the purchase. `total` is the amount after any discount, as a decimal string. `currency` is upper case.
- Fulfillment is asynchronous: the webhook queues `FulfillInvoiceJob`, which retries up to 5 times (backoff 10, 60, 300 seconds) when delivery fails. A delayed payment method reports `unpaid` at first and is delivered only when Stripe confirms it later. An invoice can therefore stay `pending` for minutes or longer. Poll every 2 to 3 seconds for about a minute, then stop and show "Your payment is being processed" with a way to check again later.
- Stop polling on `paid`, `refund_due`, `needs_review` and `canceled`; none of them changes again through the API.
- If Stripe's amount or currency does not match the invoice, the job delivers nothing and sets the invoice to `needs_review` for an admin.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "Forbidden"}` | The invoice belongs to another account. Admins get this too |
| 404 | `{"message": "No query results for model [App\\Models\\Invoice]."}` | Unknown invoice number |

No Billing route lists an account's own invoices. The invoice of a `service` purchase also shows inside its order (Services plan). Admins find `refund_due` and `needs_review` invoices with [`GET /api/dashboard/invoices`](#admin-invoices).

### POST /api/stripe/webhook

Stripe calls this; the frontend never does. It has no token: the `Stripe-Signature` header is checked with the webhook secret (`StripeWebhookController`). Each Stripe event is handled once (`stripe_events.event_id` is unique).

What Stripe sends, cut down to the fields the API reads:

```http
POST /api/stripe/webhook
Content-Type: application/json
Stripe-Signature: t=1798020000,v1=<signature>

{
  "id": "evt_1",
  "object": "event",
  "type": "checkout.session.completed",
  "data": {
    "object": {
      "id": "cs_test_a1B2c3D4e5F6g7H8",
      "object": "checkout.session",
      "payment_status": "paid",
      "amount_total": 22500,
      "currency": "omr",
      "metadata": { "invoice_number": "9b2f6c1e-4d7a-4b8e-9f3a-2c5d8e1f0a7b" }
    }
  }
}
```

200 OK, also for an event that was already handled or that the API does not use:

```json
{ "received": true }
```

400 when the signature or the body is not valid:

```json
{ "message": "Invalid signature" }
```

| Stripe event | Effect |
| --- | --- |
| `checkout.session.completed` with `payment_status` `paid` | Queues `FulfillInvoiceJob` |
| `checkout.session.async_payment_succeeded` | Queues `FulfillInvoiceJob` |
| `checkout.session.expired`, `checkout.session.async_payment_failed` | A `pending` invoice becomes `canceled` |

What delivery does, by `invoice_type`. Each records the time of payment on the invoice (`payment_date`, nullable); the status endpoint does not return it.

- `cards`: issues the cards to the payer (Cards plan) and records a `purchase` transaction `out` for the payer with the amount paid.
- `book`: creates an appointment with `status` `pending` and `is_paid` true, records a `book` transaction `out` for the user with the amount paid (after any referral discount) and `in` for the organization with the organization's full `confirmation_price`, and adds that full price to the organization's `pending_balance`. If the time was taken meanwhile, the invoice becomes `refund_due` and nothing is booked. A time that started while the person was paying is still booked.
- `service`: marks the service order paid, creates its tracking, attaches the files sent with the checkout to it, and records a `purchase` transaction `out` for the payer with the amount paid (Services plan).
- `deal_service`: marks the deal order paid and approved, attaches the files uploaded for the order to its tracking, and records a `purchase` transaction `out` for the payer with the amount paid (Services plan). The invoice an admin priced the order with becomes `canceled`. If the order was already paid by another invoice, this one becomes `refund_due` and nothing is delivered again.
- When the purchase used a referral code that gave a discount, the promoter's purchase commission is recorded once the invoice is `paid` (Marketing plan).

---

## GET /api/wallet

Shows a wallet. Without query fields it is the signed-in account's wallet (user or organization). The wallet is created with zero balances the first time it is read.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `user_id` | integer | required with `type`; integer | Another account's id. Admins only |
| `type` | string | required with `user_id`; `user` or `organization` | |

Sending both fields for an account that is not the caller's own answers 403 unless the caller is an admin. Leave both out for the caller's own wallet; an empty `user_id=` or `type=` answers 422.

```http
GET /api/wallet
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

An admin reading another account's wallet:

```http
GET /api/wallet?user_id=7&type=organization
Accept: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5
```

### 200 OK

```json
{
  "data": {
    "id": 5,
    "user_id": 42,
    "account_type": "user",
    "available_balance": "30.50",
    "pending_balance": "20.00",
    "created_at": "2026-11-10T08:12:44.000000Z",
    "updated_at": "2026-12-20T14:03:10.000000Z",
    "total_balance": 50.5
  },
  "message": "Data Founded Successfully"
}
```

- `available_balance` can be withdrawn. `pending_balance` is money not yet released (for example an organization's paid bookings); an admin moves it to `available_balance`.
- `total_balance` is a number, the sum of both. The two balances are decimal strings; on the very first read, when the wallet is just created, they come as the number `0`:

  ```json
  {
    "data": {
      "user_id": 42,
      "account_type": "user",
      "available_balance": 0,
      "pending_balance": 0,
      "updated_at": "2026-12-23T10:00:00.000000Z",
      "created_at": "2026-12-23T10:00:00.000000Z",
      "id": 5,
      "total_balance": 0
    },
    "message": "Data Founded Successfully"
  }
  ```

- `user_id` holds the account id for both users and organizations; `account_type` says which.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"type": "The type field is required when user id is present."}}` | Only one of `user_id` and `type` |
| 422 | `{"errors": {"user_id": "The user id field is required when type is present."}}` | `type` without `user_id` |
| 422 | `{"errors": {"type": "The selected type is invalid."}}` | An admin sent both fields, with a `type` other than `user` or `organization`. Anyone else gets the 403 below |
| 422 | `{"errors": {"user_id": "The user id must be an integer."}}` | An admin sent both fields, with a `user_id` that is not an integer. Anyone else gets the 403 below |
| 403 | `{"message": "This action is unauthorized."}` | Another account's wallet, and the caller is not an admin |
| 404 | `{"message": "No query results for model [App\\Models\\User] 999"}` | An admin named an account that does not exist (`Organization` for `type` `organization`) |

---

## GET /api/transactions

The wallet's history, newest first, 15 a page. Takes the same optional `user_id` and `type` query fields as `GET /api/wallet`, with the same rules and errors, plus `page`.

```http
GET /api/transactions?page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK

```json
{
  "data": [
    {
      "id": 318,
      "user_id": 42,
      "account_type": "user",
      "type": "withdrawal",
      "amount": "25.50",
      "direction": "out",
      "status": "pending",
      "source_type": "withdraw_requests",
      "source_id": 14,
      "note": "Withdrawal request",
      "meta": null,
      "created_at": "2026-12-22T11:40:05.000000Z",
      "updated_at": "2026-12-22T11:40:05.000000Z"
    },
    {
      "id": 301,
      "user_id": 42,
      "account_type": "user",
      "type": "deposit",
      "amount": "50.00",
      "direction": "in",
      "status": "completed",
      "source_type": null,
      "source_id": null,
      "note": "Simulated deposit",
      "meta": { "method": "manual" },
      "created_at": "2026-12-18T09:00:00.000000Z",
      "updated_at": "2026-12-18T09:00:00.000000Z"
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

| Field | Values |
| --- | --- |
| `type` | `deposit`, `withdrawal`, `purchase`, `sale`, `commission`, `refund`, `transfer`, `book` |
| `direction` | `in` (money in) or `out` (money out). `amount` is always positive |
| `status` | `pending`, `completed`, `failed` |
| `source_type`, `source_id` | Set for withdrawals (`withdraw_requests` and the request id); otherwise usually `null` |
| `meta` | An object or `null` |

An admin reads another account's history with both query fields, on every page:

```http
GET /api/transactions?user_id=7&type=organization&page=2
Accept: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5
```

`next_page_url` and `prev_page_url` carry only `page`. Without `user_id` and `type` they would show the admin's own history, so add both again or build the URL from `current_page` and `last_page`.

What the API records today:

| `type` | `direction` | `status` | `note` | Recorded when |
| --- | --- | --- | --- | --- |
| `purchase` | `out` | `completed` | `null` | A `cards`, `service` or `deal_service` payment is delivered. For `cards`, `source_type` is `invoices` and `source_id` the invoice id |
| `book` | `out` for the user, `in` for the organization | `completed` | `null` | A paid booking is made |
| `withdrawal` | `out` | `pending`, then `completed` or `failed` | `Withdrawal request`; when `failed`, the admin's reason if one was given | A withdraw request is sent, then decided |
| `deposit` | `in` | `completed` | `Simulated deposit` | An admin deposits |
| `sale` | `in` | `pending`; it stays so after a release | `Service sale - pending earnings` | An admin adds pending balance |
| `transfer` | `in` | `completed` | `Released from pending to available` | An admin releases pending balance |

The API records no `commission` or `refund` transaction yet, though both are allowed values. Apart from the reason on a rejected withdrawal, the notes are fixed English texts; label the rows by `type` instead.

Transactions are a history, not only wallet movements: a Stripe purchase (`purchase`, `book` with `direction` `out`) is listed but does not change the payer's wallet. Its `amount` is what the payer paid, after any referral discount. The organization's `book` transaction (`direction` `in`) holds the full booking price.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | The account has no transactions at all. Show an empty list. A `page` past the last one answers 200 with an empty `data` |
| 422, 403 | As in `GET /api/wallet` | Bad `user_id`/`type`, or another account's history for a non-admin |

The 404 for an empty history may become a 200 with an empty list after the owner decides; handle both.

---

## POST /api/withdraw-requests

Asks to withdraw money from the signed-in account's available balance. The amount leaves `available_balance` at once and a `pending` withdrawal is recorded. An admin then approves or rejects it; a rejection returns the amount.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `amount` | number | required, numeric, at least 1 | Must not be more than `available_balance` |
| `bank_number` | string | required, max 255 | The account or IBAN the money goes to |
| `method` | string | required, max 50 | For example `bank` or `paypal` |
| `details` | any | optional | Extra payout details, stored as given in `meta.details` (`[]` when left out) |

```http
POST /api/withdraw-requests
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "amount": 25.5,
  "bank_number": "OM810180000001299123456",
  "method": "bank",
  "details": { "bank_name": "Bank Muscat", "account_holder": "Mariam Al Hinai" }
}
```

### 200 OK

```json
{
  "data": {
    "transaction": {
      "user_id": 42,
      "account_type": "user",
      "type": "withdrawal",
      "direction": "out",
      "amount": 25.5,
      "status": "pending",
      "note": "Withdrawal request",
      "source_type": "withdraw_requests",
      "source_id": 14,
      "updated_at": "2026-12-22T11:40:05.000000Z",
      "created_at": "2026-12-22T11:40:05.000000Z",
      "id": 318
    },
    "withdrawRequest": {
      "user_id": 42,
      "account_type": "user",
      "amount": 25.5,
      "bank_number": "OM810180000001299123456",
      "status": "pending",
      "meta": {
        "method": "bank",
        "details": { "bank_name": "Bank Muscat", "account_holder": "Mariam Al Hinai" }
      },
      "updated_at": "2026-12-22T11:40:05.000000Z",
      "created_at": "2026-12-22T11:40:05.000000Z",
      "id": 14
    }
  },
  "message": "Withdrawal request submitted successfully."
}
```

The status is `200`, not `201`. The two records are returned as they were saved, so `amount` is a number here (it is a decimal string when read back later). Refetch `GET /api/wallet` afterwards to show the new balance.

Withdraw request `status` values: `pending`, then `approved` or `rejected`. Its transaction goes from `pending` to `completed` (approved) or `failed` (rejected). There is no route for an account to list its own withdraw requests; show them from `GET /api/transactions` (`type` `withdrawal`). When an admin rejects one with a `note`, that note replaces the transaction's `note`: show it as the reason.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"amount": "The amount must be at least 1.", "bank_number": "The bank number field is required."}}` | A rule above failed; one message for each field |
| 422 | `{"message": "Insufficient balance"}` (`ar`: `الرصيد غير كاف`) | `amount` is more than `available_balance` |

---

## GET /api/currencies

The list of currencies, not paginated. Public.

```http
GET /api/currencies
Accept: application/json
```

### 200 OK

```json
{
  "data": [
    {
      "id": 1,
      "name": "Omani Rial",
      "code": "OMR",
      "symbol": "ر.ع.",
      "exchange_rate": "1.0000",
      "is_default": true,
      "created_at": "2026-08-09T14:23:14.000000Z",
      "updated_at": "2026-08-09T14:23:14.000000Z"
    },
    {
      "id": 2,
      "name": "US Dollar",
      "code": "USD",
      "symbol": "$",
      "exchange_rate": "2.6008",
      "is_default": false,
      "created_at": "2026-08-09T14:25:02.000000Z",
      "updated_at": "2026-12-01T10:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

- `exchange_rate` is a decimal string with 4 places, against the base currency. `is_default` is `true` or `false`. Use the currency with `is_default` `true` as the default one.
- With no currencies saved, the answer is 200 with an empty `data` array.
- This list is for display only. Stripe always charges in the server's currency (see [Money](#money)).

---

## Admin: invoices

### GET /api/dashboard/invoices

Lists invoices, newest first, 20 a page. It only shows them. Use it for the payments an admin settles by hand: `refund_due` (refund it in Stripe) and `needs_review` (the amount did not match).

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `status` | string | optional; `pending`, `canceled`, `paid`, `refund_due` or `needs_review` | |
| `invoice_type` | string | optional; `cards`, `book`, `service` or `deal_service` | |
| `page` | integer | optional | |

```http
GET /api/dashboard/invoices?status=refund_due
Accept: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5
```

#### 200 OK

```json
{
  "data": [
    {
      "id": 88,
      "invoice_number": "0b7e4c52-6f0e-4f0e-9a53-0d7c1c5f8e21",
      "invoice_type": "deal_service",
      "status": "refund_due",
      "total_invoice": "40.00",
      "currency": "OMR",
      "payment_date": "2026-12-28T09:15:02.000000Z",
      "created_at": "2026-12-28T09:12:40.000000Z",
      "owner": {
        "id": 42,
        "account_type": "user",
        "name": "Sara Ali",
        "email": "sara@example.com"
      }
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 20,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

- `owner` is `null` if the account was deleted. For an organization, `name` is its title.
- With no matching invoice, `data` is empty.
- The page links keep the filters.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"status": "The selected status is invalid."}}` | `status` or `invoice_type` is not one of the values |

---

## Admin: wallets

Three routes change an account's balances. Each records a transaction for that account.

| Path part | Rules |
| --- | --- |
| `{type}` | `user` or `organization`; anything else does not match the route (404) |
| `{accountId}` | digits only; the user or organization id |

All three take one field:

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `amount` | number | required, numeric, from 1 to 99999999.99 | The balance cannot pass `99999999.99` either |

### POST /api/dashboard/wallets/{type}/{accountId}/deposit

Adds `amount` to `available_balance`. Records a `deposit` transaction, `in`, `completed`, with `meta` `{"method": "manual"}`.

```http
POST /api/dashboard/wallets/organization/7/deposit
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5

{ "amount": 50 }
```

200 OK:

```json
{ "message": "Deposit successful" }
```

### POST /api/dashboard/wallets/{type}/{accountId}/pending

Adds `amount` to `pending_balance`. Records a `sale` transaction, `in`, `pending`.

```http
POST /api/dashboard/wallets/organization/7/pending
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5

{ "amount": 20 }
```

200 OK:

```json
{ "message": "Pending balance added" }
```

### POST /api/dashboard/wallets/{type}/{accountId}/pending/release

Moves `amount` from `pending_balance` to `available_balance`. Records a `transfer` transaction, `in`, `completed`.

```http
POST /api/dashboard/wallets/organization/7/pending/release
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5

{ "amount": 7 }
```

200 OK:

```json
{ "message": "Pending balance released" }
```

The answers hold only the message. Refetch the wallet to show the new balances.

To show an account's wallet and history in the dashboard, call `GET /api/wallet?user_id={id}&type={type}` and `GET /api/transactions?user_id={id}&type={type}` with the admin token.

### Errors (the three wallet routes)

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"amount": "The amount must be at least 1."}}` | A rule failed |
| 422 | `{"message": "The balance would be larger than a wallet can hold.", "errors": {"amount": ["The balance would be larger than a wallet can hold."]}}` | The new balance would pass `99999999.99`. Nothing changes. Note the array, as in Laravel's default shape |
| 422 | `{"message": "Not enough pending balance."}` | Release: `pending_balance` is smaller than `amount`. Nothing changes |
| 404 | `{"message": "No query results for model [App\\Models\\Organization] 7"}` | No such account (the model name is `User` for `type` `user`) |
| 404 | `{"message": "The route api/dashboard/wallets/... could not be found."}` | `{type}` is not one of the two values, or `{accountId}` is not a number |

---

## Admin: withdraw requests

### GET /api/dashboard/withdraw-requests

Newest first, 20 a page. Returned as a raw Laravel paginator (see [conventions.md](conventions.md#success-shapes)).

| Query | Type | Notes |
| --- | --- | --- |
| `status` | string | optional; `pending`, `approved` or `rejected` |
| `user_id` | integer | optional, integer; an account id. Needs `account_type` beside it |
| `account_type` | string | required with `user_id`; `user` or `organization`. Sent alone, it lists the requests of that kind of account |
| `page` | integer | |

`user_id` and `account_type` together name one account: a user and an organization can share an id.

```http
GET /api/dashboard/withdraw-requests?status=pending
Accept: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5
```

#### 200 OK

```json
{
  "current_page": 1,
  "data": [
    {
      "id": 14,
      "user_id": 42,
      "account_type": "user",
      "amount": "25.50",
      "status": "pending",
      "bank_number": "OM810180000001299123456",
      "note": null,
      "meta": {
        "method": "bank",
        "details": { "bank_name": "Bank Muscat", "account_holder": "Mariam Al Hinai" }
      },
      "created_at": "2026-12-22T11:40:05.000000Z",
      "updated_at": "2026-12-22T11:40:05.000000Z",
      "user": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "email": "mariam.alhinai@example.com",
        "role": "user",
        "status": "active",
        "failed_attempts": 0,
        "last_login_at": "2026-12-22T09:15:02.000000Z",
        "last_seen_at": null,
        "account_type": "user",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
        "location": { "lat": 23.588, "lng": 58.3829 },
        "phone": "+96891234567",
        "country": "Oman",
        "gender": "female",
        "birth_date": "1995-04-12",
        "social_id": null,
        "social_type": null,
        "is_signed": 1,
        "email_verified_at": "2026-11-02T10:00:00.000000Z",
        "email_verification_expires_at": null,
        "created_at": "2026-11-02T09:58:41.000000Z",
        "updated_at": "2026-12-22T09:15:02.000000Z"
      }
    }
  ],
  "first_page_url": "https://api.example.com/api/dashboard/withdraw-requests?page=1",
  "from": 1,
  "last_page": 1,
  "last_page_url": "https://api.example.com/api/dashboard/withdraw-requests?page=1",
  "links": [
    { "url": null, "label": "&laquo; Previous", "active": false },
    { "url": "https://api.example.com/api/dashboard/withdraw-requests?page=1", "label": "1", "active": true },
    { "url": null, "label": "Next &raquo;", "active": false }
  ],
  "next_page_url": null,
  "path": "https://api.example.com/api/dashboard/withdraw-requests",
  "per_page": 20,
  "prev_page_url": null,
  "to": 1,
  "total": 1
}
```

- `user` is the whole row of the account that asked, whether a user or an organization (`account_type` says which). It is `null` if the account was deleted. The user fields are explained in [the user object](users.md#the-user-object) and the organization fields in [the organization object](organizations.md#the-organization-object); an organization has `title` instead of `name`, as in the example of the next route.
- `amount` is a decimal string here.
- With no matching request, the answer is 200 with an empty `data` array and `total` 0, not 404.
- `note` is the admin's rejection note, or `null`.
- The page links (`first_page_url`, `next_page_url` and the others) carry only `page`. Add the filters again when you follow them.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"account_type": "The account type field is required when user id is present."}}` | `user_id` without `account_type` |
| 422 | `{"errors": {"status": "The selected status is invalid."}}` | `status` is not one of the three values. A bad `account_type` or a `user_id` that is not an integer answers the same way on its own field |

### GET /api/dashboard/withdraw-requests/{withdrawRequest}

One request, with the same fields as a list row, at the top level (no `data` wrapper).

```http
GET /api/dashboard/withdraw-requests/15
Accept: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5
```

200 OK, here a rejected request of an organization:

```json
{
  "id": 15,
  "user_id": 7,
  "account_type": "organization",
  "amount": "120.00",
  "status": "rejected",
  "bank_number": "OM440270000001234567890",
  "note": "The IBAN does not match the account holder.",
  "meta": { "method": "bank", "details": [] },
  "created_at": "2026-12-21T08:20:00.000000Z",
  "updated_at": "2026-12-22T09:00:00.000000Z",
  "user": {
    "id": 7,
    "email": "info@alnoor-clinic.example.com",
    "title": "Al Noor Clinic",
    "description": "Family medicine and physiotherapy.",
    "accaptable_message": null,
    "unaccaptable_message": null,
    "location": { "address": "Al Khuwair, Muscat", "coordinates": { "lat": 23.59, "lng": 58.43 } },
    "city": "مسقط",
    "phone_number": "+96824556677",
    "confirmation_price": "7.00",
    "confirmation_status": 1,
    "open_at": "09:00",
    "close_at": "17:00",
    "url": null,
    "image": "https://api.example.com/images/organizations/al-noor_6769a1f2c3b4d.jpg",
    "logo": "https://api.example.com/images/organizations/al-noor-logo_6769a1f2c3b4e.png",
    "email_verified": 1,
    "email_verified_at": "2026-10-05T07:30:00.000000Z",
    "email_verification_expires_at": null,
    "active": 1,
    "status": "published",
    "rating": "4.50",
    "reviews_count": 12,
    "order": 7,
    "number_of_reservations": 31,
    "is_signed": 1,
    "failed_attempts": 0,
    "last_login_at": "2026-12-22T06:40:00.000000Z",
    "last_seen_at": null,
    "booking_status": 1,
    "account_type": "organization",
    "created_at": "2026-10-05T07:12:00.000000Z",
    "updated_at": "2026-12-22T06:40:00.000000Z"
  }
}
```

404 for an unknown id: `{"message": "No query results for model [App\\Models\\WithdrawRequest] 999"}`.

### POST /api/dashboard/withdraw-requests/{withdrawRequest}/approve

No body. Marks the request `approved` and its transaction `completed`. The wallet does not change (the amount already left it when the request was made). Pay the person outside the system. The API sends the account no notification of the decision, here or on a rejection.

```http
POST /api/dashboard/withdraw-requests/14/approve
Accept: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5
```

200 OK:

```json
{ "message": "Withdrawal request approved successfully." }
```

### POST /api/dashboard/withdraw-requests/{withdrawRequest}/reject

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `note` | string | optional, nullable, text, max 1000 characters | The reason. The two admin routes above return it, and the account reads it as the `note` of its transaction |

```http
POST /api/dashboard/withdraw-requests/15/reject
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5

{ "note": "The IBAN does not match the account holder." }
```

Marks the request `rejected`, saves `note` on it and on its transaction, returns `amount` to the account's `available_balance` and marks the transaction `failed`.

200 OK:

```json
{ "message": "Withdrawal request rejected and amount returned." }
```

### Errors (approve and reject)

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"note": "The note may not be greater than 1000 characters."}}` | Reject: `note` is too long; `The note must be a string.` when it is not text. Nothing changes |
| 422 | `{"message": "This request has already been processed."}` | The request is no longer `pending` (another admin may have decided it). Refetch the list |
| 404 | `{"message": "No query results for model [App\\Models\\WithdrawRequest] 999"}` | Unknown id |

---

## Admin: currencies

### POST /api/dashboard/currencies

| Field | Type | Rules |
| --- | --- | --- |
| `name` | string | required, max 255 |
| `code` | string | required, max 10, unique in `currencies.code` |
| `symbol` | string | required, max 10 |
| `exchange_rate` | number | required, numeric, at least 0 |
| `is_default` | boolean | optional; when sent, `true` or `false` (not `null`) |

```http
POST /api/dashboard/currencies
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5

{ "name": "Euro", "code": "EUR", "symbol": "€", "exchange_rate": 2.4512, "is_default": false }
```

201 Created. The saved record is returned as the public list shows it (`exchange_rate` a decimal string, `is_default` a boolean; `false` when it was left out):

```json
{
  "data": {
    "id": 3,
    "name": "Euro",
    "code": "EUR",
    "symbol": "€",
    "exchange_rate": "2.4512",
    "is_default": false,
    "created_at": "2026-12-23T10:05:00.000000Z",
    "updated_at": "2026-12-23T10:05:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

Errors: `422 {"errors": {"code": "The code has already been taken."}}`, `422 {"errors": {"is_default": "The is default field is required."}}` for `"is_default": null`, and the other rule messages in the same shape.

### GET /api/dashboard/currencies/{currency}

```http
GET /api/dashboard/currencies/3
Accept: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5
```

200 OK:

```json
{
  "data": {
    "id": 3,
    "name": "Euro",
    "code": "EUR",
    "symbol": "€",
    "exchange_rate": "2.4512",
    "is_default": false,
    "created_at": "2026-12-23T10:05:00.000000Z",
    "updated_at": "2026-12-23T10:05:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

### PUT /api/dashboard/currencies/{currency}

Send only the fields to change. Same fields as create; each sent field is required to have a value (`is_default` too: `true` or `false`, not `null`), and `code` must stay unique among the other currencies.

```http
PUT /api/dashboard/currencies/3
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5

{ "exchange_rate": 2.4630 }
```

200 OK, with the whole updated currency:

```json
{
  "data": {
    "id": 3,
    "name": "Euro",
    "code": "EUR",
    "symbol": "€",
    "exchange_rate": "2.4630",
    "is_default": false,
    "created_at": "2026-12-23T10:05:00.000000Z",
    "updated_at": "2026-12-23T11:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

Errors: the same 422 answers as create, for the fields that were sent.

### DELETE /api/dashboard/currencies/{currency}

```http
DELETE /api/dashboard/currencies/3
Accept: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5
```

200 OK, with the deleted currency:

```json
{
  "data": {
    "id": 3,
    "name": "Euro",
    "code": "EUR",
    "symbol": "€",
    "exchange_rate": "2.4630",
    "is_default": false,
    "created_at": "2026-12-23T10:05:00.000000Z",
    "updated_at": "2026-12-23T11:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

### Unknown currency

The three routes with `{currency}` answer 404 for an id that does not exist: `{"message": "No query results for model [App\\Models\\Currency] 999"}`.

### The default currency

Making a currency the default (`"is_default": true` on create or update) sets `is_default` to `false` on the previous default, in the same step. Sending `false` changes no other currency. Turning the default off, or deleting it, leaves the list with no default, so handle a list where no currency has `is_default` `true`. After any of these, refetch the list.

---

## Frontend notes

- Never send prices, totals or discounts to `create-session`; they are ignored. Show prices from the catalogue data (cards, organization, service page, or the order's `price_after_deal`) and let Stripe's page show the final amount.
- Disable the pay button after the first click: each call creates a new pending invoice and counts toward the `orders` limit of 10 a minute.
- For `book`, send `start_time` as `YYYY-MM-DD HH:MM` or `YYYY-MM-DD HH:MM:SS`, the clock time in Oman, without a time zone offset. Do not convert the picked time to UTC. The server compares it with the time now in Oman and with the organization's `open_at` and `close_at`. Hide the booking payment from organization accounts.
- For a `service`, send the form answers in `service_metadata` as `{"items": {"metadata": [{key, label, value, type}]}}`; any other shape leaves `form_data` empty on the order. With files, send `multipart/form-data` with `service_metadata` as a JSON string. Files are sent with the checkout, not uploaded first.
- `/successpayment` shows "processing" and polls the status endpoint; `/paymentfailed` shows "payment cancelled" and a try-again button. Neither page should call any route to complete or cancel an order.
- After a `paid` status, refetch what was bought: the account's cards, appointments or service orders (other plans).
- The wallet screen: show `available_balance` as withdrawable and `pending_balance` as on hold. After a withdraw request, refetch the wallet and the transactions.
- Treat `404 {}` from `/api/transactions` as an empty history, and a 200 with an empty `data` the same way.
- Stop polling the invoice status on `paid`, `refund_due`, `needs_review` and `canceled`. For `needs_review`, tell the person the payment is being checked; do not offer to pay again.
- Send `Accept-Language: ar` or `en`; Billing messages come back in that language. Show them as they are, and branch on the status and the field, never on the text.
- The old URLs `/api/user-transactions`, `/api/wallet/withdraw`, `/api/wallet/deposit`, `/api/wallet/add-pending`, `/api/wallet/release-pending`, `GET /api/withdraw-requests`, `GET /api/withdraw-requests/{id}`, `/api/admin/withdraw-requests/{id}/approve`, `/api/admin/withdraw-requests/{id}/reject`, `/api/dashboard/add-currency` and `/api/dashboard/update-currency/{currency}` are deprecated aliases. Do not call them. (`POST /api/withdraw-requests` is current.)

## Checklist for the frontend agent

- [ ] Pay buttons for cards (cart of ids and quantities), paid bookings, direct services and agreed service deals, each posting the right `data_type` and fields
- [ ] Paid booking sends `start_time` as the Oman clock time (`YYYY-MM-DD HH:MM[:SS]`, no zone) and shows the `start_time` errors (passed, outside hours, taken) at the time picker
- [ ] Optional referral code field sent as `ref_code`; 422 on an unknown code shown at the field
- [ ] 422 messages shown at their fields (Laravel default shape), 403, 502 and 429 with `Retry-After`
- [ ] Redirect to the returned `url`, with `invoice_number` kept
- [ ] `/successpayment` page polling `GET /api/payment/invoices/{invoice_number}/status`, with texts for `paid`, `refund_due`, `needs_review`, `canceled` and a long `pending`
- [ ] `/paymentfailed` page with a try-again action
- [ ] Wallet page: available, pending and total balances
- [ ] Transactions list with pagination, empty state on 404, and labels for `type`, `direction` and `status`; an admin's view of another account sends `user_id` and `type` on every page
- [ ] Withdraw form: amount (at most the available balance), bank number, method, optional details; handles `Insufficient balance`
- [ ] Currency list from `/api/currencies` where a currency picker or symbol is needed
- [ ] Admin: invoices list with `status` and `invoice_type` filters, starting on `refund_due` and `needs_review`
- [ ] Admin: account wallet view with deposit, add pending and release pending forms
- [ ] Admin: withdraw requests list with `status` filter, an account filter that sends `user_id` and `account_type` together, and pagination, detail view, approve, reject with a note, and the "already processed" case
- [ ] Admin: currencies list, create, edit, delete; refetch the list after a default change
