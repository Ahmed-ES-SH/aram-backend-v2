# Billing: frontend integration plan

Paying with Stripe Checkout (cards, paid bookings, services and agreed service deals), the payment result pages, the account's wallet and transaction history, withdraw requests, the currency list, and the admin screens for wallets, withdraw requests and currencies.

- Routes: `routes/api/billing.php`
- Controllers: `App\Http\Controllers\Billing\CheckoutController`, `WalletController`, `TransactionController`, `WithdrawRequestController`, `CurrencyController`, `StripeWebhookController`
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
- The wallet, transaction, withdraw and currency requests (`AccountQueryRequest`, `AdjustWalletRequest`, `StoreWithdrawRequest`, `StoreCurrencyRequest`, `UpdateCurrencyRequest`) extend `BaseFormRequest`: `{"errors": {"field": "message"}}`. See [conventions.md](conventions.md#422-validation-from-a-baseformrequest).
- `POST .../reject` and the admin withdraw-request list read their inputs without validation.

Rule messages follow `Accept-Language`. The other Billing messages below are fixed English texts in the code.

## Money

- Prices are stored as decimals with 2 places and come back as strings, for example `"12.50"`. Parse them with `Number()` before doing maths.
- The payment currency is set on the server (`config('services.stripe.currency')`, `STRIPE_CURRENCY`, default `omr`). It is not chosen by the frontend. Invoices store it in upper case, for example `OMR`.
- Stripe is charged in the currency's smallest unit (`App\Support\Billing\Money`). OMR has 3 decimal places, so `12.50` OMR is charged as `12500` baisa. The frontend never sends or sees minor units.
- Wallet balances are in the same decimal form. The wallet has no currency field.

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
```

`FRONTEND_URL` is set on the API server (`config('app.frontend_url')`, trailing slash removed). The frontend must have pages at `/successpayment` and `/paymentfailed`.

### POST /api/payment/create-session

Send only ids and quantities. Prices sent by the client are ignored (`CartBuilder` reads them from the database).

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `data_type` | string | required, one of `cards`, `book`, `service`, `deal_service` | What is bought |
| `items` | array | required when `data_type` is `cards`; array, 1 to 20 rows | Cards to buy |
| `items.*.id` | integer | required, no repeats in the list | A card id |
| `items.*.quantity` | integer | required, 1 to 20 | |
| `organization_id` | integer | required when `data_type` is `book`; must exist in `organizations` | |
| `start_time` | string (date) | required when `data_type` is `book`; a date after now | The appointment start. Send `YYYY-MM-DD HH:MM:SS` |
| `notes` | string | optional, max 1000 | Saved on the appointment (`book`) |
| `service_id` | integer | required when `data_type` is `service`; must exist in `service_pages` | |
| `service_metadata` | object | optional | The service form answers (`service`). In `multipart/form-data`, send it as a JSON string; the server decodes it |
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
| `book` | `organization_id`, `start_time`, optional `notes` | The organization's `confirmation_price` | The caller is an organization (403); the organization has `booking_status` off or no `confirmation_price`; the 30-minute slot is outside its `open_at`–`close_at` hours or already taken |
| `service` | `service_id`, optional `service_metadata` and `files` | The service page's `price` | The service is not `active`, or its `payment_type` is not `direct` (`after_deal` services are paid through `deal_service`) |
| `deal_service` | `order_id` | The order's `price_after_deal` | The order belongs to another account (403); it is not a deal, its `payment_status` is not `pending`, or it has no `price_after_deal` |

A `ref_code` of an `active` promoter takes that promoter's `discount_percentage` off the whole order. A promoter's own code gives no discount. A code that exists but whose promoter is not `active` passes validation and gives no discount.

JSON example (cards):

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

Booking example body:

```json
{
  "data_type": "book",
  "organization_id": 7,
  "start_time": "2026-12-28 10:00:00",
  "notes": "First visit"
}
```

Service with files, as `multipart/form-data`:

```text
data_type=service
service_id=12
service_metadata={"company_name":"Al Noor Trading","colors":"blue and white"}
files[]=<brief.pdf>
files[]=<logo.png>
```

`service_metadata` holds whatever the service's form collects; its keys come from the service form (Services plan).

#### 201 Created

```json
{
  "data": {
    "invoice_number": "9b2f6c1e-4d7a-4b8e-9f3a-2c5d8e1f0a7b",
    "url": "https://checkout.stripe.com/c/pay/cs_test_a1B2c3D4e5F6g7H8"
  }
}
```

- Keep `invoice_number` (for example in `sessionStorage`); it also comes back in the redirect URLs.
- Send the browser to `url` with a full page navigation (`window.location.href = url`). The Stripe session expires 60 minutes after it is created (`StripeGateway::SESSION_LIFETIME_MINUTES`).
- The answer has no total. The amount to pay shows on Stripe's page, and later in the status endpoint.
- Side effects at this point: a `pending` invoice; for `service`, a new service order with `status` and `payment_status` `pending`, and the uploaded files; when the `ref_code` gave a discount, a referral purchase record for the promoter (Marketing plan).

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"items": ["The items field is required when data type is cards."]}}` | A rule above failed |
| 422 | `{"message": "One of the cards is not available.", "errors": {"items": ["One of the cards is not available."]}}` | A card is missing or not active |
| 422 | `errors.organization_id`: `This organization does not take paid bookings.` | Booking is off or the organization has no price |
| 422 | `errors.start_time`: `Selected time is outside working hours.` | The slot is outside `open_at`–`close_at` |
| 422 | `errors.start_time`: `This time slot is already booked.` | The slot overlaps another appointment |
| 422 | `errors.service_id`: `This service cannot be bought directly.` | Inactive service, or not `direct` |
| 422 | `errors.order_id`: `This order has nothing to pay.` | Not a deal, already paid, or no agreed price |
| 422 | `errors.data_type`: `There is nothing to pay for.` | The total is 0 |
| 403 | `{"message": "This action is unauthorized."}` | `book` with an organization token, or `deal_service` for another account's order |
| 502 | `{"message": "The payment page could not be opened. Please try again."}` | Stripe refused the session. The invoice is set to `canceled` |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than the `orders` limit |

The `start_time` messages are always in English (`AppointmentService::whyUnbookable`, the `en` text), whatever `Accept-Language` says.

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

| `status` | Meaning | What to show |
| --- | --- | --- |
| `pending` | Not paid yet, or paid and still being delivered | Keep polling |
| `paid` | Paid and delivered | Success, with a link to the cards, the appointment or the service order |
| `refund_due` | Paid, but the booked time was taken by someone else during payment. Only for `book` | The booking could not be made and an admin will refund the payment |
| `canceled` | The Stripe session expired, a delayed payment failed, or Stripe refused to open the session | The payment did not go through; offer to try again |

- `invoice_type` is the `data_type` of the purchase. `total` is the amount after any discount, as a decimal string. `currency` is upper case.
- Fulfillment is asynchronous: the webhook queues `FulfillInvoiceJob`, which retries up to 5 times (backoff 10, 60, 300 seconds) when delivery fails. A delayed payment method reports `unpaid` at first and is delivered only when Stripe confirms it later. An invoice can therefore stay `pending` for minutes or longer. Poll every 2 to 3 seconds for about a minute, then stop and show "Your payment is being processed" with a way to check again later.
- If Stripe's amount or currency does not match the invoice, the job does not deliver and the invoice stays `pending`.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "Forbidden"}` | The invoice belongs to another account |
| 404 | `{"message": "No query results for model [App\\Models\\Invoice]."}` | Unknown invoice number |
| 401 | `{"message": "Unauthenticated."}` | No valid token |

### POST /api/stripe/webhook

Stripe calls this; the frontend never does. It has no token: the `Stripe-Signature` header is checked with the webhook secret (`StripeWebhookController`). It answers `{"received": true}`, or `400 {"message": "Invalid signature"}`. Each Stripe event is handled once (`stripe_events.event_id` is unique).

| Stripe event | Effect |
| --- | --- |
| `checkout.session.completed` with `payment_status` `paid` | Queues `FulfillInvoiceJob` |
| `checkout.session.async_payment_succeeded` | Queues `FulfillInvoiceJob` |
| `checkout.session.expired`, `checkout.session.async_payment_failed` | A `pending` invoice becomes `canceled` |

What delivery does, by `invoice_type`:

- `cards`: issues the cards to the payer (Cards plan).
- `book`: creates an appointment with `status` `pending` and `is_paid` true, records a `book` transaction `out` for the user and `in` for the organization, and adds the price to the organization's `pending_balance`. If the time was taken meanwhile, the invoice becomes `refund_due` and nothing is booked.
- `service`: marks the service order paid and records a `purchase` transaction `out` for the payer (Services plan).
- `deal_service`: marks the deal order paid and approved and records a `purchase` transaction `out` for the payer (Services plan).

---

## GET /api/wallet

Shows a wallet. Without query fields it is the signed-in account's wallet (user or organization). The wallet is created with zero balances the first time it is read.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `user_id` | integer | required with `type`; integer | Another account's id. Admins only |
| `type` | string | required with `user_id`; `user` or `organization` | |

Sending both fields for an account that is not the caller's own answers 403 unless the caller is an admin.

```http
GET /api/wallet
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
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
- `total_balance` is a number, the sum of both. The two balances are decimal strings; on the very first read, when the wallet is just created, they come as the number `0`.
- `user_id` holds the account id for both users and organizations; `account_type` says which.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"type": "The type field is required when user id is present."}}` | Only one of `user_id` and `type` |
| 422 | `{"errors": {"type": "The selected type is invalid."}}` | `type` is not `user` or `organization` |
| 403 | `{"message": "This action is unauthorized."}` | Another account's wallet, and the caller is not an admin |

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

Transactions are a history, not only wallet movements: a Stripe purchase (`purchase`, `book` with `direction` `out`) is listed but does not change the payer's wallet.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | The account has no transactions at all. Show an empty list |
| 422, 403 | As in `GET /api/wallet` | Bad `user_id`/`type`, or another account's history for a non-admin |

---

## POST /api/withdraw-requests

Asks to withdraw money from the signed-in account's available balance. The amount leaves `available_balance` at once and a `pending` withdrawal is recorded. An admin then approves or rejects it; a rejection returns the amount.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `amount` | number | required, numeric, at least 1 | Must not be more than `available_balance` |
| `bank_number` | string | required, max 255 | The account or IBAN the money goes to |
| `method` | string | required, max 50 | For example `bank` or `paypal` |
| `details` | any | optional | Extra payout details, stored as given in `meta.details` |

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

Withdraw request `status` values: `pending`, then `approved` or `rejected`. Its transaction goes from `pending` to `completed` (approved) or `failed` (rejected). There is no route for an account to list its own withdraw requests; show them from `GET /api/transactions` (`type` `withdrawal`).

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"amount": "The amount must be at least 1."}}` | A rule above failed |
| 422 | `{"message": "Insufficient balance"}` | `amount` is more than `available_balance` |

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
      "is_default": 1,
      "created_at": "2026-08-09T14:23:14.000000Z",
      "updated_at": "2026-08-09T14:23:14.000000Z"
    },
    {
      "id": 2,
      "name": "US Dollar",
      "code": "USD",
      "symbol": "$",
      "exchange_rate": "2.6008",
      "is_default": 0,
      "created_at": "2026-08-09T14:25:02.000000Z",
      "updated_at": "2026-12-01T10:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

- `exchange_rate` is a decimal string with 4 places, against the base currency. `is_default` comes as `0` or `1`.
- This list is for display only. Stripe always charges in the server's currency (see [Money](#money)).

---

## Admin: wallets

Three routes change an account's balances. Each records a transaction for that account.

| Path part | Rules |
| --- | --- |
| `{type}` | `user` or `organization`; anything else does not match the route (404) |
| `{accountId}` | digits only; the user or organization id |

All three take one field:

| Field | Type | Rules |
| --- | --- | --- |
| `amount` | number | required, numeric, at least 1 |

```http
POST /api/dashboard/wallets/organization/7/pending/release
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|aB4cD5eF6gH7iJ8kL9mN0oP1qR2sT3uV4wX5

{ "amount": 7 }
```

| Path | Effect | Transaction recorded | 200 body |
| --- | --- | --- | --- |
| `POST /api/dashboard/wallets/{type}/{accountId}/deposit` | `available_balance` + amount | `deposit`, `in`, `completed`, note `Simulated deposit`, `meta` `{"method": "manual"}` | `{"message": "Deposit successful"}` |
| `POST /api/dashboard/wallets/{type}/{accountId}/pending` | `pending_balance` + amount | `sale`, `in`, `pending`, note `Service sale - pending earnings` | `{"message": "Pending balance added"}` |
| `POST /api/dashboard/wallets/{type}/{accountId}/pending/release` | `pending_balance` − amount, `available_balance` + amount | `transfer`, `in`, `completed`, note `Released from pending to available` | `{"message": "Pending balance released"}` |

To show an account's wallet and history in the dashboard, call `GET /api/wallet?user_id={id}&type={type}` and `GET /api/transactions?user_id={id}&type={type}` with the admin token.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"amount": "The amount must be at least 1."}}` | A rule failed |
| 422 | `{"message": "Not enough pending balance."}` | Release: `pending_balance` is smaller than `amount`. Nothing changes |
| 404 | `{"message": "No query results for model [App\\Models\\Organization] 7"}` | No such account (the model name is `User` for `type` `user`) |
| 403 | `{"message": "Access denied. Admins only."}` | Not an admin |

---

## Admin: withdraw requests

### GET /api/dashboard/withdraw-requests

Newest first, 20 a page. Returned as a raw Laravel paginator (see [conventions.md](conventions.md#success-shapes)).

| Query | Type | Notes |
| --- | --- | --- |
| `status` | string | `pending`, `approved` or `rejected`. Not validated: another value returns an empty page |
| `user_id` | integer | An account id. Not validated, and it matches users and organizations with that id |
| `page` | integer | |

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
        "...": "the account's other columns, as in the Auth plan's login answer"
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

- `user` is the account that asked, whether a user or an organization (`account_type` says which; an organization has `title` instead of `name`). It is `null` if the account was deleted.
- `note` is the admin's rejection note, or `null`.

### GET /api/dashboard/withdraw-requests/{withdrawRequest}

One request, with the same fields as a list row, at the top level (no `data` wrapper). `404` when the id does not exist.

### POST /api/dashboard/withdraw-requests/{withdrawRequest}/approve

No body. Marks the request `approved` and its transaction `completed`. The wallet does not change (the amount already left it when the request was made). Pay the person outside the system.

200 OK:

```json
{ "message": "Withdrawal request approved successfully." }
```

### POST /api/dashboard/withdraw-requests/{withdrawRequest}/reject

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `note` | string | optional, not validated | The reason, saved on the request for the account |

```json
{ "note": "The IBAN does not match the account holder." }
```

Marks the request `rejected`, saves `note`, returns `amount` to the account's `available_balance` and marks its transaction `failed`.

200 OK:

```json
{ "message": "Withdrawal request rejected and amount returned." }
```

### Errors (approve and reject)

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "This request has already been processed."}` | The request is no longer `pending` (another admin may have decided it). Refetch the list |
| 404 | Laravel's model message | Unknown id |
| 403 | `{"message": "Access denied. Admins only."}` | Not an admin |

---

## Admin: currencies

### POST /api/dashboard/currencies

| Field | Type | Rules |
| --- | --- | --- |
| `name` | string | required, max 255 |
| `code` | string | required, max 10, unique in `currencies.code` |
| `symbol` | string | required, max 10 |
| `exchange_rate` | number | required, numeric, at least 0 |
| `is_default` | boolean | optional |

```json
{ "name": "Euro", "code": "EUR", "symbol": "€", "exchange_rate": 2.4512, "is_default": false }
```

201 Created. The new record is returned with the values as sent (here `exchange_rate` is a number and `is_default` a boolean; read back later they are a string and `0`/`1`):

```json
{
  "data": {
    "name": "Euro",
    "code": "EUR",
    "symbol": "€",
    "exchange_rate": 2.4512,
    "is_default": false,
    "updated_at": "2026-12-23T10:05:00.000000Z",
    "created_at": "2026-12-23T10:05:00.000000Z",
    "id": 3
  },
  "message": "Data Founded Successfully"
}
```

Errors: `422 {"errors": {"code": "The code has already been taken."}}` and the other rule messages in the same shape.

### GET /api/dashboard/currencies/{currency}

200 OK: `{"data": {<one currency, as in the public list>}, "message": "Data Founded Successfully"}`. `404` for an unknown id.

### PUT /api/dashboard/currencies/{currency}

Send only the fields to change. Same fields as create; each sent field (other than `is_default`) is required to have a value, and `code` must stay unique among the other currencies.

```json
{ "exchange_rate": 2.4630 }
```

200 OK: `{"data": {<the updated currency>}, "message": "Data Founded Successfully"}`. Errors: 422 in the `BaseFormRequest` shape, 404 for an unknown id.

### DELETE /api/dashboard/currencies/{currency}

200 OK with the deleted currency: `{"data": {<the deleted currency>}, "message": "Data Founded Successfully"}`. `404` for an unknown id.

Setting `is_default` on one currency does not clear it on the others. Send `true` or `false`, never `null`.

---

## Frontend notes

- Never send prices, totals or discounts to `create-session`; they are ignored. Show prices from the catalogue data (cards, organization, service page, or the order's `price_after_deal`) and let Stripe's page show the final amount.
- Disable the pay button after the first click: each call creates a new pending invoice and counts toward the `orders` limit of 10 a minute.
- For `book`, send `start_time` as `YYYY-MM-DD HH:MM:SS` without a time zone offset. The server compares it with the organization's `open_at` and `close_at` as plain clock times. Hide the booking payment from organization accounts.
- For a `service` with files, send `multipart/form-data` with `service_metadata` as a JSON string. Files are sent with the checkout, not uploaded first.
- `/successpayment` shows "processing" and polls the status endpoint; `/paymentfailed` shows "payment cancelled" and a try-again button. Neither page should call any route to complete or cancel an order.
- After a `paid` status, refetch what was bought: the account's cards, appointments or service orders (other plans).
- The wallet screen: show `available_balance` as withdrawable and `pending_balance` as on hold. After a withdraw request, refetch the wallet and the transactions.
- Treat `404 {}` from `/api/transactions` as an empty history.
- Messages from Billing controllers are English only. Map them to your own texts by status and field if the UI is in Arabic.
- The old URLs `/api/user-transactions`, `/api/wallet/withdraw`, `/api/wallet/deposit`, `/api/wallet/add-pending`, `/api/wallet/release-pending`, `GET /api/withdraw-requests`, `GET /api/withdraw-requests/{id}`, `/api/admin/withdraw-requests/{id}/approve`, `/api/admin/withdraw-requests/{id}/reject`, `/api/dashboard/add-currency` and `/api/dashboard/update-currency/{currency}` are deprecated aliases. Do not call them. (`POST /api/withdraw-requests` is current.)

## Checklist for the frontend agent

- [ ] Pay buttons for cards (cart of ids and quantities), paid bookings, direct services and agreed service deals, each posting the right `data_type` and fields
- [ ] Optional referral code field sent as `ref_code`; 422 on an unknown code shown at the field
- [ ] 422 messages shown at their fields (Laravel default shape), 403, 502 and 429 with `Retry-After`
- [ ] Redirect to the returned `url`, with `invoice_number` kept
- [ ] `/successpayment` page polling `GET /api/payment/invoices/{invoice_number}/status`, with texts for `paid`, `refund_due`, `canceled` and a long `pending`
- [ ] `/paymentfailed` page with a try-again action
- [ ] Wallet page: available, pending and total balances
- [ ] Transactions list with pagination, empty state on 404, and labels for `type`, `direction` and `status`
- [ ] Withdraw form: amount (at most the available balance), bank number, method, optional details; handles `Insufficient balance`
- [ ] Currency list from `/api/currencies` where a currency picker or symbol is needed
- [ ] Admin: account wallet view with deposit, add pending and release pending forms
- [ ] Admin: withdraw requests list with `status` filter and pagination, detail view, approve, reject with a note, and the "already processed" case
- [ ] Admin: currencies list, create, edit, delete
