# Code Writing Rules — aram-backend-v2

Last updated: 2026-12-16

## General principles

These rules apply to every new line of code and to every file we touch during the refactor. When old code breaks a rule, fix it only inside the PR that already touches that file, not in a separate sweep.

- **Thin layers:** a Controller receives the request and returns the response. Business logic lives in Services, validation in Form Requests, and data shape in Resources.
- **One source of truth:** prices, totals and statuses are computed on the server, never taken from the client.
- **Explicit over magic:** typed properties, return types, enums instead of strings, and `final` classes by default.
- **Fail loudly:** no `catch` block that swallows an error silently, and no `@` error suppression.
- **Small reviewable changes:** one PR per goal. Never mix moving files and changing logic in the same PR.
- **English everywhere:** code, comments, commit messages, docs and API messages are written in English. User-facing text goes through translation files.

## Folder structure & naming

The project is split by domain inside the standard Laravel layers. The 11 domains are: Auth, Users, Organizations, Cards, Billing, Marketing, Services, Blog, Messaging, Content, Admin.

```
app/Http/Controllers/{Domain}/
app/Http/Requests/{Domain}/
app/Http/Resources/{Domain}/
app/Services/{Domain}/
app/Services/Media/       (ImageService: uploads shared by every domain)
app/DTOs/{Domain}/
app/Enums/
app/Jobs/{Domain}/
app/Events/{Domain}/
app/Listeners/{Domain}/
app/Policies/
app/Models/              (flat, no subfolders)
app/Support/Http/        (ApiResponse and other HTTP helpers)
app/Support/Helpers/
routes/api/{domain}.php
database/seeders/Core/
database/seeders/Demo/
database/data/
```

| Type | Pattern | Example |
| --- | --- | --- |
| Controller | `{Model}Controller` | `InvoiceController` |
| Form Request | `{Action}{Model}Request` | `StoreServiceOrderRequest` |
| Resource | `{Model}Resource` | `InvoiceResource` |
| Service | `{Subject}Service` | `CheckoutService` |
| DTO | `{Subject}Data` | `CheckoutData` |
| Enum | singular noun | `PaymentType` |
| Job | verb + noun | `FulfillInvoiceJob` |
| Event | past tense | `InvoicePaid` |
| Listener | verb + noun | `SendInvoiceReceipt` |
| Migration | `YYYY_MM_DD_HHMMSS_{action}_{table}` | `2026_12_20_120000_create_stripe_events_table` |
| Seeder | `{Subject}Seeder` | `ServicePageSeeder` |
| Route file | lowercase domain | `routes/api/billing.php` |

- Models stay flat in `app/Models`, because class names are stored in polymorphic columns such as `tokenable_type` in `personal_access_tokens`.
- Fix typos in class and file names when you move them (for example `StoreOrganiztionWithOfferRequest` becomes `StoreOrganizationWithOfferRequest`). No numbered copies like `ServicePageSeeder_1`.

## Controllers & routes

A Controller method should fit on one screen: take a Form Request, call a Service, return a Resource through `ApiResponse`.

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreInvoiceRequest;
use App\Http\Resources\Billing\InvoiceResource;
use App\Models\Invoice;
use App\Services\Billing\InvoiceService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

final class InvoiceController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly InvoiceService $invoices) {}

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        $invoice = $this->invoices->create($request->toData(), $request->user());

        return $this->successResponse(new InvoiceResource($invoice), 'Invoice created.', 201);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $this->authorize('view', $invoice);

        return $this->successResponse(new InvoiceResource($invoice->load('items')));
    }
}
```

- No queries, no `DB::transaction`, no file handling and no external HTTP calls inside a Controller.
- Use route model binding instead of `Model::find($id)` with a manual 404.
- Authorize with Policies (`$this->authorize()` or the `can` middleware), never with inline `if ($user->role === ...)` checks. Routes that accept both user and organization tokens use `App\Support\Auth\AccountAccess` (`owns`, `canManage`, `isAdmin`), so one owner check covers both account types. `Organization` is not an `Authenticatable` model, so helpers such as `Sanctum::actingAs()` refuse it.
- Take the acting account from `$request->user()`. Never trust a `user_id`, `organization_id` or account type sent in the body or URL to decide who is acting.
- Return Resources, never raw Models or arrays built by hand.
- Use resource controllers (`index`, `store`, `show`, `update`, `destroy`). A non-CRUD action gets a single-action controller with `__invoke`.

**Routes:** `routes/api.php` only loads one file per domain from `routes/api/`. New route groups declare their own prefix, name and middleware, such as `auth:sanctum` and admin. Older routes still use action-style URLs (`/dashboard/add-card`, `/update-card/{id}`); the domain cleanup in [CLEANUP_PLAN.md](CLEANUP_PLAN.md) moves them to REST URLs one domain at a time, following the rules for changing a URL below.

```php
// routes/api/billing.php
use App\Http\Controllers\Billing\CheckoutController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('billing')->name('billing.')->group(function () {
    Route::middleware('auth:sanctum')->group(function () {
        Route::apiResource('invoices', InvoiceController::class)->only(['index', 'store', 'show']);
        Route::post('checkout', CheckoutController::class)->name('checkout');
    });

    // Public: Stripe calls this, it has no user token.
    Route::post('stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');
});
```

- Every route has a name. URLs are kebab-case and plural (`/service-orders`).
- Webhooks are never behind `auth:sanctum`; they are protected by signature checks instead.
- Apply rate limits (`throttle`) on login, register, password reset and checkout.
- The HTTP verb carries the action, not the URL: `GET /cards`, `POST /cards`, `GET /cards/{card}`, `PUT /cards/{card}`, `DELETE /cards/{card}`. No `add-`, `update-`, `delete-` or `get-` in URLs.
- Admin routes that manage a resource use the `/dashboard` prefix with the same resource name, behind `auth:sanctum` and `checkAdmin`: `GET /dashboard/cards`, `POST /dashboard/cards`, `PUT /dashboard/cards/{card}`. Public and signed-in routes have no prefix.
- Updates that upload files are sent as `multipart/form-data` with `POST` and a `_method=PUT` field, because PHP does not parse multipart bodies on `PUT`. Register the route with `Route::put()`; Laravel's method spoofing routes the request there.

**Changing a URL:** the frontend is a separate app, so a URL change must never break it in the same release.

1. Register the new route and point the old URL at the same controller method as a deprecated alias, with the `deprecated` middleware naming the new URL. The alias keeps the old URL's other middleware (auth, throttle). The middleware adds the `Deprecation: true` and `Link: <new URL>; rel="successor-version"` headers, and the API docs mark the old URL deprecated and point to the new one.

   ```php
   Route::post('/send-otp', [AuthController::class, 'sendOTP'])
       ->middleware(['throttle:one-time-codes', 'deprecated:/api/auth/password/reset-code']);
   ```

2. List every changed URL in the PR as a table: method, old URL, new URL.
3. Deprecated aliases are removed in the last cleanup phase, once the frontend uses the new URLs.

## API documentation

The API reference is generated by [Scramble](https://scramble.dedoc.co) from the code: routes, middleware, Form Requests, Resources, return types and PHPDoc. There is no separate spec file to keep in sync, so the reference changes with the code.

- The docs are at `/docs/api` and the OpenAPI document at `/docs/api.json`. They are always on when `APP_ENV=local`; elsewhere only when `API_DOCS_PUBLIC=true`. The switch is read by the `viewApiDocs` gate in `App\Providers\ApiDocsServiceProvider`.
- Each endpoint is grouped as `{Domain} / {Controller}`, taken from the controller namespace.
- Routes behind `auth:sanctum` are documented as needing the bearer token; all others as public.
- Scramble reads validation rules from Form Requests and from inline `validate()` and `Validator::make()` calls. Rules built at runtime (a `$rules` variable filled in a loop) are invisible to it, so prefer a Form Request with a fixed `rules()` method.
- Give each controller action a one-line PHPDoc summary. Scramble shows the first line as the endpoint title and the rest as its description. Replace generated boilerplate such as "Display a listing of the resource":

```php
/**
 * List public cards.
 *
 * Only cards in active categories are returned, newest first.
 */
public function index(): JsonResponse
```

- A Resource whose name does not match its model needs `@mixin \App\Models\{Model}` so Scramble can read the model's columns.
- Run `php artisan scramble:analyze` before opening a PR. It lists endpoints it could not fully document; fix the ones your change touches.

## Form Requests

Every endpoint that accepts input has its own Form Request. Code after validation reads only from `validated()`.

```php
final class StoreServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceOrder::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('is_active', true)],
            'quantity'   => ['required', 'integer', 'min:1', 'max:100'],
            'notes'      => ['nullable', 'string', 'max:2000'],
            'files'      => ['nullable', 'array', 'max:5'],
            'files.*'    => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function toData(): ServiceOrderData
    {
        return ServiceOrderData::fromArray($this->validated());
    }
}
```

- Never accept a price, total, discount or status from the client. Accept IDs and quantities, and compute the rest on the server.
- Never use `$request->all()` or `$request->input()` after validation.
- Every rule is strict: type, length, range and existence. No field without a rule.
- File rules always set `mimes` and `max`.
- Validation messages come from translation files, not hard-coded strings.

## Services, DTOs & Enums

A Service holds the business logic of one subject. It never receives a `Request` and never returns a `JsonResponse`.

- Inject dependencies through the constructor. No `new SomeService()` and no `app()` calls inside methods.
- Wrap writes that must succeed together in `DB::transaction()` inside the Service.
- Throw domain exceptions (for example `InvoiceAlreadyPaidException`) instead of returning `false` or error arrays.
- One public method per use case, with a clear name such as `createCheckout()` or `markAsPaid()`.

**DTOs:** `final readonly` classes, built from `validated()` or from an external API response. They carry data between layers instead of loose arrays.

```php
final readonly class CheckoutData
{
    /** @param list<CheckoutItemData> $items */
    public function __construct(
        public PaymentType $type,
        public array $items,
        public ?string $promoCode = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            type: PaymentType::from($data['type']),
            items: array_map(CheckoutItemData::fromArray(...), $data['items']),
            promoCode: $data['promo_code'] ?? null,
        );
    }
}
```

**Enums:** every fixed value (type, status, role) is a backed enum, cast in the Model’s `casts()`.

```php
enum PaymentType: string
{
    case Cards = 'cards';
    case Book = 'book';
    case Service = 'service';
    case DealService = 'deal_service';
}
```

Then use `Rule::enum(PaymentType::class)` in validation and `match` on the enum in logic, so a missing case (such as a forgotten `deal_service` branch) fails loudly.

## Models & database

Models stay flat in `app/Models` with no subfolders, because their class names are stored in polymorphic columns such as `tokenable_type` in `personal_access_tokens`.

- Always declare an explicit `$fillable`. Never use `$guarded = []`.
- Declare casts in the `casts()` method, including enums, dates, booleans and money. A `location` column uses `App\Casts\JsonLocation`.
- Register `Relation::enforceMorphMap()` in a service provider, so polymorphic columns store short aliases instead of class names.
- Enable `Model::preventLazyLoading(! app()->isProduction())` and fix every N+1 with `with()`.
- List endpoints always `paginate()`. Never return `->get()` on an unbounded table.
- Read a client's page size with `App\Support\Http\PerPage::from()`, which keeps `per_page` between 1 and 100.
- Put reusable query conditions in local scopes (`scopeActive`), not in Controllers.
- Cache public, read-mostly data with `App\Support\Cache\VersionedCache::remember()` under one group per page or list, and call `VersionedCache::flush()` for that group from the events of every model the cached data shows (one small trait per group that calls `VersionedCache::flushWhenWritten()` from its boot method, such as `FlushesCardCache`; a model can use several). Bulk queries fire no model events, so code that uses them flushes the group itself. Never cache data for one account under a shared key.

**Migrations:**

- File name format is `YYYY_MM_DD_HHMMSS_{action}_{table}.php`, zero-padded, so files sort in the right order.
- Never edit a migration that has already run in production. Add a new one.
- Every migration has a working `down()`.
- Foreign keys use `foreignId()->constrained()` with an explicit `cascadeOnDelete()`, `nullOnDelete()` or `restrictOnDelete()`. Use `restrictOnDelete()` where a cascade would delete something a customer paid for, such as `owned_cards.card_id`, and answer the delete with 409.
- `php artisan migrate:fresh` must pass on an empty database before any PR is merged.

**Seeders:** two folders only. `database/seeders/Core` holds data the app needs to run (roles, settings, categories). `database/seeders/Demo` holds sample data for local work and is never run in production. Large static data lives in `database/data/`.

## API responses & errors

One response shape for the whole API. Clients read `success`, then `data`, `message` and `pagination`.

```json
// Success
{ "success": true, "message": "Invoice created.", "data": { "id": 15, "total": 12500 } }

// Paginated list
{
  "success": true,
  "message": "",
  "data": [ ... ],
  "pagination": { "total": 120, "per_page": 15, "current_page": 1, "last_page": 8 }
}

// Error
{
  "success": false,
  "message": "The given data was invalid.",
  "code": "validation_failed",
  "errors": { "quantity": ["The quantity must be at least 1."] }
}
```

- `ApiResponse` moves to `app/Support/Http` and is the only way Controllers build JSON.
- Use correct HTTP status codes: 200, 201, 204, 401, 403, 404, 409, 422, 429, 500.
- Handle exceptions in one place, in `bootstrap/app.php` with `withExceptions()`, and map them to this shape.
- Never send `$e->getMessage()`, stack traces or SQL errors to the client. Log them and return a generic message.
- Machine-readable `code` values are snake\_case and stable, so the frontend can rely on them.

## Payments with Stripe

An order is never fulfilled because the browser came back to a success URL. It is fulfilled only when a verified Stripe webhook says the payment succeeded.

```
app/Services/Billing/Contracts/PaymentGateway.php
app/Services/Billing/StripeGateway.php
app/Services/Billing/CheckoutService.php
app/Services/Billing/Checkout/CartBuilder.php
app/Support/Billing/Money.php
app/Http/Controllers/Billing/CheckoutController.php
app/Http/Controllers/Billing/StripeWebhookController.php
app/Jobs/Billing/FulfillInvoiceJob.php
app/Models/StripeEvent.php
```

1. The client sends only item IDs, quantities and an optional referral code (`ref_code`). `CartBuilder` loads prices from the database, and `CheckoutService` computes the total.
2. The server creates a pending invoice, then a Stripe Checkout Session through the `PaymentGateway` contract, with the invoice number in `metadata`.
3. The client is redirected to Stripe. The success page only shows “processing” and polls `GET /api/payment/invoices/{invoiceNumber}/status`.
4. `StripeWebhookController` verifies the signature with `Webhook::constructEvent()` using the webhook secret. An invalid signature returns 400.
5. The event ID is stored in a `stripe_events` table with a unique `event_id`, in the same transaction that handles the event. A duplicate event is acknowledged and ignored.
6. On `checkout.session.completed` (when paid) or `checkout.session.async_payment_succeeded`, the controller dispatches `FulfillInvoiceJob`. The job locks the invoice with `lockForUpdate()`, checks it is still pending and that the amount matches, then fulfills it once.

- Amounts are integers in the smallest currency unit. Never use floats for money. `Money::toMinor()` converts a stored price; OMR has three decimals, and Stripe accepts only amounts whose last digit is 0.
- Keys live in `config/services.php` under `stripe.secret`, `stripe.webhook_secret` and `stripe.currency`, read from env only there.
- Return 200 to Stripe quickly. Heavy work happens in the queued job.
- Test with `stripe listen --forward-to` locally and in Pest with `Tests\Support\FakeStripeHttpClient` in place of Stripe's HTTP client.

## Security, config & files

**Config:**

- Call `env()` only inside `config/*.php`. Everywhere else use `config()`, so `config:cache` works.
- Every new env key is added to `.env.example` with an empty or safe value.
- No secrets, keys or real credentials in the repo, in code or in seeders.
- `APP_DEBUG=false` in production.

**Security:**

- Never disable TLS verification (`verify => false`). Set explicit `timeout()` and `retry()` on every outgoing HTTP call.
- Every model action is authorized through a Policy or `AccountAccess`.
- The frontend lives on another domain and signs in with Bearer tokens only. Do not set cookies, start sessions or add Sanctum's `EnsureFrontendRequestsAreStateful`. A link or redirect that sends the browser to the frontend uses `config('app.frontend_url')`.
- Sign-in and one-time-code routes use the rate limiters from `AppServiceProvider`: `login` for a login, `one-time-codes` for codes sent by email, and `google-exchange` for the one-time code that finishes a Google sign-in, which is limited by IP because the request names no account. Password reset code routes add `password-reset-daily` (20 a day per email).
- A request that lets an account change its own email or password uses `App\Http\Requests\Concerns\ConfirmsCurrentPassword`, so it asks for `current_password`. An admin changing another account is not asked.
- Login looks up users before organizations by email or phone, so a new or changed email or phone is checked against both `users` and `organizations`.
- Google sign-in goes through `GoogleAccountResolver`, which never joins an existing account whose email is not verified.
- Passwords are at least 8 characters, on every route that sets one.
- A response that another account or a guest can read lists or hides fields on purpose: email, phone, birth date, sign-in activity (`failed_attempts`, `last_login_at`, `last_seen_at`) and internal ids stay with the account itself and admins. For organizations, hide `Organization::PRIVATE_PROFILE_FIELDS`.
- Call `validate()` before a `try` block, never inside one whose `catch (Exception)` would turn a 422 into a 500.
- `LIKE` searches escape `%` and `_` in the search term.
- A unique check on a value stored hashed uses a fixed keyed hash (`App\Support\Auth\IdNumberHash`), never bcrypt, which differs every time.
- Every way to make a booking calls `AppointmentService::whyUnbookable()` (working hours, booked and blocked times), and checks again after locking the organization's row before it saves.
- Appointment times and working hours are clock times in Oman, saved without a zone. Compare them with the current time through `config('app.booking_timezone')`, never with `now()` alone.
- Only `ProcessBookPaymentService` marks a booking paid, after Stripe confirms the payment.
- Commissions and referrals are recorded by the server from a `ref_code`, never from an activity id or amount sent by a client. Visit routes use the `promoter-visits` limiter, and an IPv6 visitor is counted by its /64 network (`App\Support\Http\VisitorAddress`).
- Sign-up routes use the `sign-ups` limiter and password checks use `password-checks`. A route that takes an email from a guest answers the same way whether or not the email has an account.
- Public forms and anything one account can send to another use a rate limiter from `AppServiceProvider`: `contact-forms` for the public contact forms, `newsletter` for sign-ups, `reviews` for reviews and `notifications` for notifications. Free text has a `max` length.
- One account keeps one review per organization (unique index); posting again updates it.
- Only accounts that share an unblocked conversation can notify each other (`Conversation::openBetween()`).
- A link in an email that changes something without a sign-in (newsletter confirm and unsubscribe) is a signed route with `signed:relative`, because behind the proxy the request's scheme and host can differ from `APP_URL`.
- No two users and no two organizations share a phone number: sign-up and update requests check both tables, and a unique index backs it.
- Admin checks and admin lookups use `AccountAccess::isAdmin()` and `User::admins()`, which include `super_admin`. Do not compare `role` with `'admin'` alone.
- A promoter's own referral code gives them no discount and no commission (`Promoter::isAccount()`). A bare visit earns no commission.
- Return a server error with `errorResponse($message, 500)`: it logs the message and answers with a fixed one, so exception messages never reach the client.
- Use `lockForUpdate()` inside a transaction for anything that changes money, stock or a status that must change once.
- Never build SQL with string concatenation. Use the query builder or bindings.
- Hash passwords with `Hash::make()`, and never log passwords, tokens or card data.

**Files:**

- Use `Storage::disk()` only. No `public_path()` or `move()` for uploads.
- Private files (contracts, service tracking files) go to a private disk and are served with `temporaryUrl()` or a signed route.
- Validate every uploaded file with a rule from `App\Support\Helpers\UploadRules` (`image()`, `document()`, `video()`), or a stricter `mimes` list. Never accept a bare `file`.
- Name stored files `UploadExtension::safeBaseName($file).'_'.uniqid().'.'.UploadExtension::for($file)`. `UploadExtension::for()` keeps only image, document, audio and video extensions and saves anything else as `.bin`. Do not use `store()` or `hashName()`, which keep whatever extension Laravel guesses, such as `.svg` or `.html`.
- Older code still saves into `public/` with `move()`, named the same way, until it moves to `Storage`.
- Files uploaded for a service order go through `PendingOrderFileStore`: private until the order is paid or its tracking starts, then `attachTo()` moves them to the public folder and adds them to the tracking.
- Save relative paths in the database, never full URLs. Build URLs at response time.
- No uploads, backups or `.sql` dumps are ever committed to git.

## Jobs, events & mail

Any slow work (email, external APIs, image processing, payment fulfillment) runs in a queued Job, not inside the request.

- Dispatch jobs with `afterCommit()`, so they never run before the database transaction is saved.
- Every job is idempotent: running it twice gives the same result as running it once.
- Set `$tries`, `backoff()` and a `failed()` method on every job.
- Pass IDs or small DTOs to jobs, not large Models with loaded relations.
- Events are named in the past tense (`InvoicePaid`, `UserRegistered`). Listeners do one thing each.
- Mailables implement `ShouldQueue`. Their views live in `resources/views/emails/{domain}/`.

## Tests & code quality

Any behavior we fix or add gets a test in the same PR.

- Write tests with Pest. Feature tests for endpoints, unit tests for Services with real logic.
- The test database is MySQL, not SQLite, because the schema uses fulltext indexes.
- Every Model has a Factory. Tests build their own data and never depend on Demo seeders.
- Fake external services: `Http::fake()`, `Queue::fake()`, `Mail::fake()`, `Storage::fake()`, and a fake `PaymentGateway`.
- Payment tests cover a valid webhook, an invalid signature, a duplicate event and an amount mismatch.

**Commands that must pass before a PR:**

```bash
vendor/bin/pint --test
php artisan migrate:fresh --env=testing
vendor/bin/pest
php artisan route:list
```

Larastan (level 5, with a baseline for old code) is added after Phase 4 of the restructure. New code must not add to the baseline.

## Git & PR checklist

No direct pushes to `main`. Every change goes through a branch and a reviewed PR.

- Branch names follow `{type}/{short-description}`, for example `refactor/phase-1-repo-cleanup` or `fix/payment-webhook-auth`.
- Commit messages follow Conventional Commits: `feat:`, `fix:`, `refactor:`, `chore:`, `test:`, `docs:`.
- File moves use `git mv` in their own commit, with no logic changes, so history stays readable.
- Keep a PR under about 400 lines of logic changes. Moves and generated files don’t count.
- Each PR description says what changed, why, and how it was tested.
- Every change gets a guard review before it is presented, committed or pushed: `clean-code-guard` on production code, `test-guard` on tests, and `docs-guard` on docs. Fix what they flag or note why not in the PR. The full procedure is in [AGENTS.md](../AGENTS.md#guard-review-required).

**Checklist:**

- [ ] Pint passes with no changes
- [ ] `migrate:fresh` passes on an empty database
- [ ] All Pest tests pass, and new behavior has tests
- [ ] No `env()` outside `config/`
- [ ] No prices, totals or statuses taken from the client
- [ ] New env keys added to `.env.example`
- [ ] No uploads, dumps or secrets in the diff
- [ ] Routes, Controllers and Requests sit in the right domain folder
- [ ] Guard skills run on the diff (clean-code, test, docs)
