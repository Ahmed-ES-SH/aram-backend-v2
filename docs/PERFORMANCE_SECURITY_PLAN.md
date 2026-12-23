# Performance, caching, security and data model plan

This plan follows the domain cleanup in [CLEANUP_PLAN.md](CLEANUP_PLAN.md). The cleanup made every domain readable and RESTful; this round makes each domain fast, cached, safe and correctly modelled, and lets one account stay signed in on several devices at once.

Each domain is one phase, one branch and one PR. The next phase starts only after the owner has reviewed the previous one. Phase 0 is shared groundwork (Redis, the scheduler, queued mail) that every domain phase relies on, so it goes first.

Findings were read from the code on `main` at `15e0246`. Query counts come from a local run that called every non-deprecated `GET /api` route once as an admin on a database filled by `DatabaseSeeder` (173 routes, highest count 16 queries). The cleanup phases already removed most N+1 queries, so the remaining performance work is about indexes, search, caching and writes, not query counts.

## Contents

- [What "multiple logged-in users" means here](#what-multiple-logged-in-users-means-here)
- [Rules for every phase](#rules-for-every-phase)
- [Suggested order](#suggested-order)
- [Phase 0: Foundation](#phase-0-foundation)
- [Phase 1: Auth and sessions](#phase-1-auth-and-sessions)
- [Phase 2: Users](#phase-2-users)
- [Phase 3: Billing](#phase-3-billing)
- [Phase 4: Marketing](#phase-4-marketing)
- [Phase 5: Organizations](#phase-5-organizations)
- [Phase 6: Services](#phase-6-services)
- [Phase 7: Cards](#phase-7-cards)
- [Phase 8: Messaging](#phase-8-messaging)
- [Phase 9: Blog](#phase-9-blog)
- [Phase 10: Content](#phase-10-content)
- [Phase 11: Admin](#phase-11-admin)
- [Decisions for the owner](#decisions-for-the-owner)

## What "multiple logged-in users" means here

This plan reads it as: **one account (a user or an organization) can be signed in on several devices and browsers at the same time, each with its own session that the account can see and sign out of.** Today that half works: every login creates a new Sanctum token and logout deletes only the current one (`AuthController::logout`), but tokens never expire (`config/sanctum.php`, `'expiration' => null`), nothing lists them, and one shared `is_signed` flag on the account is set to 0 when any single device signs out (`AccountLoginService::issueToken`, `AuthController::logout`).

Another reading is **one person switching between their user account and an organization account in the same browser** (an account switcher). The API already accepts tokens from both account types at once, so that is mostly frontend work; Phase 1 keeps it possible by returning `type` with every session. If this is what you meant, say so and Phase 1 adds a "switch account" endpoint.

## Rules for every phase

1. **Migrations are new files.** No existing migration is edited, so a database that has already run them upgrades with `php artisan migrate`. Every migration has a working `down()`. Data is copied before a column is dropped, in the same migration.
2. **Indexes match real queries.** Each new index names the query it serves in the PR.
3. **Account ownership goes through one pattern.** Many tables store an owner as `user_id` + `account_type` (or `user_type`, `owner_type`) with the values `user` and `organization`. These are already the morph map aliases set in `AppServiceProvider::boot`, so each model gets a `morphTo` relation on the existing columns (`morphTo('account', 'account_type', 'user_id')`) instead of two `belongsTo` relations that ignore the type. Columns are renamed only where the owner agrees (see [Decisions](#decisions-for-the-owner)).
4. **Counters and balances change with atomic SQL.** `increment()`/`decrement()` or a row lock, never read, add, save.
5. **Cache through one helper.** Phase 0 adds the Redis store; the first phase that caches adds the helper and its tag convention; domains cache read-mostly public data and flush their tag from model events. Nothing per-user is cached under a shared key.
6. **Tests.** Every fix gets a Pest feature test. New protected routes get a case in `tests/Feature/Security`. Performance fixes get a query-count test (the first phase that needs one adds the helper). Migrations are checked with `migrate:fresh` and a full `migrate:rollback`.
7. **Guards.** clean-code-guard, test-guard and docs-guard on the whole diff, with results in the PR.
8. **Frontend impact is listed in the PR.** Any change to a response shape or a new required field is listed so the frontend can follow. No frontend code is touched from this repo.

## Suggested order

| Order | Phase | Why here |
| --- | --- | --- |
| 1 | 0 Foundation | Redis, the scheduler and queued mail that later phases use. |
| 2 | 1 Auth and sessions | Your multi-session ask, and token security that every other domain depends on. |
| 3 | 3 Billing | Money: wallet locking and double refunds. |
| 4 | 4 Marketing | Coupon limits and promoter relations feed Billing. |
| 5 | 2 Users | Profile privacy and email verification. |
| 6 | 5 Organizations | Ratings, bookings and the heaviest public lists. |
| 7 | 6 Services | Counters, caching of service pages. |
| 8 | 7 Cards | Card number generation and storage. |
| 9 | 8 Messaging | Blocks and presence (uses Phase 1 sessions). |
| 10 | 9 Blog | View counts and unique reactions. |
| 11 | 10 Content | Caching reference data, wide "column_N" tables. |
| 12 | 11 Admin | Dashboard numbers read from every other domain, so it goes last. |

## Phase 0: Foundation

**Status:** Done (PR #40).

**Findings**

- The cache store is the database (`CACHE_STORE=database` in `.env.example`), and so are the rate limiters that use it. The app caches almost nothing: three `Cache::` users in `app/` (`FetchOrganizationsData`, `ChatService`, `ConversationService`), and `ServicePage` forgets keys (`service_page_{slug}_ar`) that nothing writes.
- `docker-compose.yml` has no scheduler container, so `subscriptions:check-expired` and `app:expire-cards-command` (`routes/console.php`) never run in production.
- The deploy does not run `php artisan optimize` (config, route, event and view caches). `env()` is still read outside `config/` in `app/Services/Services/StoreServiceOrderService.php` and `TempUploadService.php` (see Known issues in `AGENTS.md`); those calls return null once config is cached.
- Every mail is sent during the request: 9 `Mail::` calls, and none of the 3 classes in `app/Mail` implements `ShouldQueue`. Several of them run inside a database transaction (for example `AppointmentService::create`).
- Queue connections have `'after_commit' => false` (`config/queue.php`), so a job dispatched inside a transaction can run before the transaction commits.

**Changes**

- Add a `redis` service to `docker-compose.yml` and the phpredis extension to the image; the server sets `CACHE_STORE=redis` (local development keeps `database`). Keep `QUEUE_CONNECTION=database` unless you want Redis queues too (decision below).
- Add a `scheduler` service running `php artisan schedule:work`.
- Read `BACK_END_URL` through `config('app.backend_url')` instead of `env()`, then cache config, routes and events when each container starts (`docker/entrypoint.sh`).
- Queue every mailable (`ShouldQueue`, with mailables for the three appointment emails that were sent from inline views) and set `after_commit` to `true` for the queue connections.
- Send mail through Resend's SMTP service (owner's choice, 2026-12-20), configured in `docs/DEPLOYMENT.md`; no new package.
- The cache helper (tag names, TTLs, a flush-on-save trait) and an `expectQueryCount()` test helper land with the first phase that uses them, so neither ships without a caller.

**Migrations:** none.

**Risks:** Redis becomes a required service on the VPS. Queued mail needs the `queue` container running (it already runs for broadcasts). Resend's free plan sends at most 100 emails a day, which a large newsletter can use up.

**Tests:** an architecture test that every class in `App\Mail` is queued; the three appointment emails are queued to the right recipient; uploaded file URLs start with `config('app.backend_url')`.

## Phase 1: Auth and sessions

**Status:** in review (PR #41). Built as planned, except:

- The device name is stored in the token's existing `name` column, so `personal_access_tokens` gets no `device_name` column.
- `is_signed` stays, now meaning "signed in on at least one device"; `last_seen_at` is recorded from now on. Phase 8 switches Messaging from `is_signed` to an online state built on `last_seen_at`.
- Failed sign-ins are counted, but nothing locks the account: a lock would let anyone lock out any account by guessing, and `throttle:login` already slows guessing.
- `EnsureFrontendRequestsAreStateful` is untouched until the owner says whether the frontend uses Bearer tokens only. Update, Dec 23, 2026: no route signs in with a session (login only issues tokens), and the frontend moves to another domain, so the middleware was removed and `sanctum.guard` is now empty.
- Found while testing: a new Google user could never sign up, because `users.password` is required and Google sign-up set none. New Google users now get a random password they can replace with a reset code.

**Findings**

- Tokens never expire (`config/sanctum.php` `expiration` is null) and there is no way to list or revoke other devices.
- `is_signed` is one flag per account: login sets 1 (`AccountLoginService::issueToken`), any device's logout sets 0 (`AuthController::logout`) while other devices stay signed in. Messaging shows it as the online state (`ConversationService`, `is_signed` in the participant data).
- Login does not check the account's status: `AccountLoginService::attempt` signs in `banned` and `inactive` users (`users.status`), and nothing revokes their existing tokens.
- Password reset does not revoke existing tokens (`PasswordResetCodeService::resetPassword`), so a stolen token survives a reset. Reset codes are stored in plain text in `password_reset_tokens`.
- Google sign-in puts the token in the redirect URL (`AuthController::handleGoogleCallback`), where it lands in browser history and server logs.
- Sanctum writes `last_used_at` on every authenticated request (`vendor/laravel/sanctum/src/Guard.php`), one extra `UPDATE` per API call.
- `EnsureFrontendRequestsAreStateful` is in the API middleware (`bootstrap/app.php`) with `sanctum.guard` set to `web`, a session guard whose provider is `users` only. If the frontend sends Bearer tokens, this middleware is unused; if it relies on cookies, organizations cannot use it. Needs your answer (see Decisions).
- `users.failed_attempts` and `users.last_login_at` exist but nothing writes them.

**Changes**

- Sessions: login (and Google sign-in) accepts an optional `device_name`. Each token stores device name, IP, user agent and `expires_at`. New routes under `/api/auth/sessions`: list my sessions (current one marked), `DELETE /api/auth/sessions/{id}`, and `DELETE /api/auth/sessions` to sign out every other device.
- Expiry: tokens expire after a configurable number of days of no use (`SANCTUM_IDLE_DAYS`, default 30) and after a hard maximum (`SANCTUM_MAX_DAYS`, default 90). `sanctum:prune-expired` runs daily on the scheduler. A cap of active tokens per account (default 10) removes the oldest.
- A custom `PersonalAccessToken` model writes `last_used_at` at most once a minute.
- Replace `is_signed` with `last_seen_at` (updated with the same throttle) and an `is_online` value derived from it; Messaging reads that instead (Phase 8 switches its responses).
- Login refuses `banned`/`inactive` accounts; changing status to either revokes all their tokens. Password reset and password change revoke all other tokens.
- Store reset codes hashed (`Hash::make`, checked with `Hash::check`).
- Google sign-in redirects with a short-lived one-time code instead of the token; the frontend exchanges it at `POST /api/auth/google/exchange`.
- Write `last_login_at` on login and `failed_attempts` on failure; lock the account for a short time after repeated failures (on top of the existing `throttle:login`).

**Migrations**

- `personal_access_tokens`: add `device_name`, `ip_address`, `user_agent`; index `expires_at`.
- `users` and `organizations`: add `last_seen_at`; drop `is_signed` after the data copy (or keep it until Phase 8, see Risks). Add `failed_attempts`/`last_login_at` to `organizations` so both account types behave the same.

**Risks:** Frontend changes: send `device_name`, handle 401 on expiry, use the new Google exchange step, read `is_online`. Dropping `is_signed` breaks clients that read it, so the column stays until Phase 8 ships.

**Tests:** two logins give two sessions; listing shows both; revoking one keeps the other; signing out others keeps the current one; expired tokens get 401; banned login refused and tokens revoked; reset revokes tokens; `last_used_at` written once per minute (query-count test); Google exchange code works once.

## Phase 2: Users

**Status:** in review (PR #44, built on PR #43). Built as planned, except:

- Search is unchanged. A fulltext index matches whole words and word starts, so a search for part of a phone number or the middle of a name would stop matching; the owner decides whether that trade is worth the speed.
- `users.account_type` stays: `Transaction` and `WithdrawRequest` rows are still written from it.
- `User::coupons()` is removed instead of fixed, because nothing called it.
- Todos are also limited to user accounts, for the same reason as family links.
- Found while building: the verification token was not hidden when a user or organization was serialized, so any signed-in account could read another user's token from `/api/users/{id}`. Both models now hide it.

**Findings**

- `GET /api/users/{id}` returns any user's full profile (email, phone, birth date, location) to any signed-in account (`UserController::show`).
- Family routes use `$request->user()->id` without checking the account type (`FamilyMemberController::index` and the other actions), so an organization token acts as the user with the same id.
- Email verification tokens are `sha1(time())` (`EmailVerificationController::send`, `CreateOrganizationService`), which can be guessed from the send time.
- `EmailVerificationController::verify` compares the stored token with the query token by `!==`, so an account whose token is null (for example a Google sign-up) is verified by a link with no token. For organizations it writes `email_verified_at`, a column `organizations` does not have (it has `email_verified`), so organization verification answers 500.
- `User::coupons()` points at a `coupon_user` table that does not exist (the table is `coupon_users`). Nothing calls it today.
- `User::promoter()` is `hasOne(Promoter::class, 'promoter_id')` with no type check, so user 5 gets organization 5's promoter row (`AuthController::getCurrentUser` reads it). `Organization` has no `promoter()` relation, so organizations are never reported as promoters.
- `users.account_type` duplicates what the table already says (every row is a user).
- User search (`User::scopeSearchNormalized`) wraps each column in six `REPLACE()` calls, so MySQL scans every row; the fulltext index on `users` is never used.

**Changes**

- `/users/{id}`: owner or admin gets the full profile; everyone else gets a public `UserPublicResource` (name, image).
- Family routes refuse organization tokens (403), like the Blog and Messaging fixes.
- Verification: random 64-character tokens stored hashed with an expiry; refuse a missing or empty token; organizations use the same `email_verified_at` column (migration below).
- Fix `coupons()` to `coupon_users` or remove it; add a type-aware `promoter()` relation to both models (`morphOne`, see Phase 4).
- Search: a `search_text` column filled by `TextNormalizer` on save, with a fulltext index, queried with `whereFullText`. The same pattern is reused by every domain's search.

**Migrations:** `organizations.email_verified_at` (copied from `email_verified`); `users.search_text` + fulltext index; drop `users.account_type` (decision below).

**Risks:** The public profile shape is smaller, so any frontend page that reads another user's email breaks on purpose.

**Tests:** profile visibility per role; organization token refused on family routes; verification with empty/wrong/expired token refused; organization verification works; search finds Arabic variants through the new column.

## Phase 3: Billing

**Status:** in review (PR #42, built on PR #41). Built as planned, except:

- The `orders` table and `ServiceTracking::order()` stay: dropping a table deletes data, so it waits for the owner's word.
- `provisional_data` gets indexes instead of moving into the invoice, so checkout and fulfillment are unchanged.
- No index on `invoices (owner_type, owner_id, status)`: no query reads invoices by owner yet.
- `User::wallet()` and `Organization::wallet()` are removed instead of rewritten, because nothing called them.

**Findings**

- `wallets`, `transactions` and `withdraw_requests` have no index on `(account_type, user_id)`. `Wallet::lockedFor` locks with `lockForUpdate()` after a lookup on those columns; without an index InnoDB scans and locks far more rows than one wallet, so wallet writes for different accounts wait on each other.
- `Wallet::forAccount` uses `firstOrCreate` with no unique key, so two first requests at once can create two wallets for one account.
- `WithdrawRequestController::approve` and `reject` check `status !== 'pending'` before the transaction and without a lock, so two admin clicks at once can refund the same request twice (`reject` adds the amount back to the wallet).
- `Wallet`, `Transaction` and `WithdrawRequest` relations are `belongsTo(User::class)` and `belongsTo(Organization::class, 'user_id')`, both ignoring `account_type`.
- `ProvisionalData` (`provisional_data`) holds checkout state keyed by `uniqueId` and `payment_id` with no index on either; `expire_at` is a string column.
- The `orders` table is a leftover with a `faild` status value; its only use is `ServiceTracking::order()`.
- The Stripe webhook dispatches `FulfillInvoiceJob` inside its transaction (`StripeWebhookController`), which is safe only once Phase 0 sets `after_commit`.

**Changes**

- Move wallet credit/debit/release from `WalletController` into a `WalletService` used by every payment service.
- `approve`/`reject` re-read the request with `lockForUpdate()` inside the transaction and check `pending` there.
- `morphTo('account', 'account_type', 'user_id')` on the three models; `Wallet` gets `account()`, and `User`/`Organization` get `morphOne` wallets.
- Fold `provisional_data` into the invoice (a `checkout_payload` JSON column) or index it; drop `orders` and `ServiceTracking::order()` after checking no data is needed.

**Migrations:** unique `(account_type, user_id)` on `wallets` (after merging any duplicates); indexes `(account_type, user_id, created_at)` on `transactions`, `(account_type, user_id, status)` on `withdraw_requests`, `(owner_type, owner_id, status)` on `invoices`; `provisional_data` indexes or fold; drop `orders`.

**Risks:** The unique wallet index fails if duplicate wallets exist; the migration merges them first (sums balances) and logs what it merged. Payment behavior must not change; Stripe Checkout and the webhook keep their URLs.

**Tests:** double reject refunds once; concurrent `forAccount` creates one wallet (unique violation handled); wallet relations resolve the right account type; fulfillment still works end to end with the existing webhook tests.

## Phase 4: Marketing

**Status:** in review (PR #43, built on PR #42). Built as planned, except:

- Activities keep `promoter_id` as the account id and get a composite foreign key on (`promoter_type`, `promoter_id`) instead of pointing at `promoters.id`, so no activity query changes. The migration restores the ids that referral sign-ups stored wrongly (from each row's referral code) and stops if any row still matches no promoter.
- The promoter ratio is not cached yet: it is one row read by primary key, and the cache helper comes with the first phase that needs it.
- Promoter search keeps the `REPLACE()` pattern until Phase 2 adds the `search_text` column pattern.
- Found while building: referral sign-ups (`ReferralSignupService`) stored `promoters.id` as the promoter and no member, so the activity named the wrong promoter and never turned active when the member verified their email.

**Findings**

- `promoters.promoter_id` is unique on its own, so a user and an organization with the same id cannot both be promoters; `promotion_activities.promoter_id` is a foreign key to that column (not to `promoters.id`).
- `Promoter::promoter()` and `PromotionActivity::promoter()` are `belongsTo(User::class, 'promoter_id')`, ignoring `promoter_type`.
- `CouponService::send` calls `CouponUser::upsert` and `CouponOrganization::upsert` on `(user_id, coupon_id)` and `(organization_id, coupon_id)`, but those tables have no unique index on those columns, so MySQL inserts duplicates instead of updating.
- Coupon usage limits are checked by counting `coupon_usages` (`CouponValidationService`) and recorded later, with no lock, so two checkouts at once can both pass the last free use.
- Card number and CVV generation is copied in `CouponUsageService` and `ProcessCardsPaymentService` (see Phase 7).
- Promoter search uses the `REPLACE()` pattern (`Promoter::scopeSearchInPromoterData`).

**Changes**

- Promoters keyed by `(promoter_type, promoter_id)`; activities point at `promoters.id`; `morphTo('account', 'promoter_type', 'promoter_id')`; `User`/`Organization` get `morphOne(Promoter::class, 'account', ...)`.
- Unique indexes on the coupon pivots so `upsert` works.
- Lock the coupon row (`lockForUpdate`) when recording a use and re-check the limit there.
- Cache the promoter ratio settings (one row, read on every activity).

**Migrations:** add `promoters.id`-based FK on `promotion_activities` (copy ids, then swap the FK); replace the unique on `promoter_id` with `(promoter_type, promoter_id)`; unique `(coupon_id, user_id)` on `coupon_users`, `(coupon_id, organization_id)` on `coupon_organizations`, `(coupon_id, subcategory_id)` on `coupon_categories` (each after removing duplicates); index `(member_type, member_id)` on `promotion_activities`.

**Risks:** The promoter FK swap touches every activity row; it runs in one migration with a count check.

**Tests:** user and organization with the same id both promoters; distributing twice updates instead of duplicating; the last coupon use is given once; `/auth/me` reports the right promoter.

## Phase 5: Organizations

**Status:** in review (PR #45, built on PR #44). Built as planned, except:

- The migration recalculates `rating` and `reviews_count` once, so no separate command is needed. `rating` is no longer accepted from the create and update requests, for admins too, because it now follows the reviews.
- List caching, trimmed list resources and fulltext search are left for a later pass: caching needs the cache helper, which no phase has added yet, and search has the same trade as Phase 2.
- No index on `offers (status, end_date)`: no scheduled job filters offers by those columns, and the admin filter matches date ranges an index can't serve.
- No unique key on reviews: one review per user per organization is still an open decision.
- Found while building: the free-slot list counted cancelled and rejected bookings as taken, a failed booking returned the exception text to the caller, and the unlike route took an organization token as if it were the user with the same id. All three are fixed.

**Findings**

- `organizations.rating` is never recalculated from reviews (only an admin can set it, `UpdateOrganizationRequest`), but public lists filter and sort by it (`FetchOrganizationsData`).
- `UpdateOrganizationRequest::rules` reads `$this->route('id')`, but the route parameter is `{organization}`, so the `unique` rules for `email` and `order` ignore nothing and reject an organization that sends its own unchanged email.
- `AppointmentService::create` books a slot without checking for an overlapping booking, and sends mail and a notification inside the transaction.
- `review_likes_checks` has no unique `(user_id, review_id)`; `organization_reviews` has no unique `(user_id, organization_id)` if one review per user is the rule (decision below).
- Public lists are the largest responses in the probe: `/api/organizations` and `/api/organizations/active` about 34 KB a page, `/api/dashboard/organizations` 64 KB. `published_organizations` is cached for 3 seconds (`FetchOrganizationsData::organizationWithSelectedData`).
- Organization search uses the `REPLACE()` pattern (`Organization::scopeSearchNormalized`, `OfferController`); the fulltext index on `organizations` is unused.
- Missing indexes for frequent filters: `organizations.status`, `appointments (organization_id, start_time)`, `offers (status, end_date)`.

**Changes**

- `rating` and a new `reviews_count` updated in a transaction when a review is created, changed or deleted, plus a command to recalculate them once.
- Fix the route parameter in the update request.
- Booking: lock the organization's appointments for the day and refuse overlaps (409); mail after commit (queued in Phase 0).
- Cache public lists per filter set for a few minutes under an `organizations` tag, flushed on organization, category or review changes; trim list resources to the fields the cards show.
- Search via `search_text` (Phase 2 pattern).

**Migrations:** `organizations.reviews_count`; indexes above; uniques on review likes (and reviews if confirmed); `organizations.search_text` + fulltext.

**Risks:** Cached lists can be a few minutes old for guests; writes flush them, so only time-based fields (open now) can lag.

**Tests:** rating follows reviews; overlapping booking refused; own-email update accepted; list cache flushed on update; query-count tests on public lists.

## Phase 6: Services

**Status:** in review (PR #46, built on PR #45). Built as planned, except:

- The cache helper is `App\Support\Cache\VersionedCache`. It keeps a version per group instead of cache tags, because the database cache store used in development has no tags. A flush writes a new version after the transaction commits, and old entries expire on their own.
- Public page and list entries last 10 minutes. Every model the public page shows uses `FlushesServicePageCache`, and `ServicePageService::update` flushes too, because it replaces some sections with bulk deletes that fire no model events. Free-text searches are not cached.
- The `service_orders` index is `(user_type, user_id, created_at)`, which matches the order list's sort, plus `(subscription_status, subscription_end_time)` for the hourly expiry job.
- No `morphTo` on tracking and form submissions: the two controllers that load the owner already choose `user` or `organization` by type, and the response keys the frontend reads depend on that.
- Search is unchanged, for the reason given in Phase 2.
- Found while building: the public page `GET /api/service-pages/{id}` returned every message visitors had sent about the page, with names, emails and phones, under `messages`. Only the admin page returns them now.

**Findings**

- `service_pages.orders_count` is updated by read, add, save (`ProcessServicePayment`, `ProcessServiceDealPayment`).
- `GET /api/service-pages/{id}` runs 14 queries and is public and read-mostly; the `ServicePage` model already forgets per-language cache keys that are never written.
- `service_orders` has no index on `(user_type, user_id)`; `ServiceOrder`, `ServiceTracking` and `ServiceFormSubmission` have `user()` and `organization()` relations on the same `user_id` column, each ignoring the type.
- Service page search uses the `REPLACE()` pattern (`ServicePage::scopeSearchNormalized`).

**Changes**

- `increment('orders_count')`.
- Cache the public service page per slug and language (the keys `ServicePage` already forgets), and the public service list, under a `services` tag flushed by every service page section model.
- `morphTo('account', 'user_type', 'user_id')` on the three models.

**Migrations:** index `(user_type, user_id, status)` on `service_orders`; `service_pages.search_text` + fulltext.

**Risks:** Service page sections are many small models; each must flush the tag, which the trait handles.

**Tests:** concurrent payments count twice; page cache hit runs 0 queries after the first call and is flushed on edit; owner relations by type.

## Phase 7: Cards

**Status:** in review (PR #47, built on PR #46). Built as planned, except:

- The generator is `App\Services\Cards\OwnedCardIssuer`. It makes up to 5 tries, each in its own savepoint, and then rethrows the duplicate key error.
- Deleting a bought card, or a category that holds one, answers 409. Soft deletes were not added: `cards.active` already hides a card.
- `price_before_discount` is now nullable, which matches what the API already accepts.
- Only the featured cards and the public category list are cached. They are the home-page lists, and their queries take no free input. The paged card list is not cached. Every write to a card, category, benefit or keyword flushes the cache.
- No `morphTo` on owned cards: the one list of them already filters by both owner columns and loads the owner by type.
- The owned card indexes are `(owner_type, owner_id)` for that list and `(status, expiry_date)` for the daily expiry job. Neither query filters by status together with the owner.

**Findings**

- `owned_cards.cvv` is an `integer`, so a generated CVV such as `007` is stored as `7` (`CouponUsageService` pads it to three digits first).
- Card numbers come from four `random_int` groups with no retry, so a collision with the unique `card_number` index is a 500. The generator is copied in two services.
- `owned_cards` has no index on `(owner_type, owner_id)`; there is no owner relation by type.
- Deleting a card or a card category cascades to `owned_cards`, deleting cards people bought (`owned_cards.card_id` `onDelete('cascade')`).
- `cards.price_before_discount` is `NOT NULL` while validation allows null (noted in Phase 3 of the cleanup).
- Public card and category lists are read-mostly and uncached.

**Changes**

- One `CardNumberGenerator` with retry on collision; CVV as a 3-character string.
- `morphTo('owner', 'owner_type', 'owner_id')`.
- Change the cascade to `restrict` (or soft deletes on `cards`, decision below) so bought cards survive.
- Cache public card lists under a `cards` tag.

**Migrations:** `owned_cards.cvv` to `char(3)` (left-padded during the change); index `(owner_type, owner_id, status)`; FK change on `owned_cards.card_id`; `cards.price_before_discount` nullable or validation made required (decision).

**Risks:** Restricting deletes means admins must deactivate cards instead of deleting them once bought.

**Tests:** CVV keeps leading zeros; generator retries on collision; deleting a bought card refused; owner relation by type.

## Phase 8: Messaging

**Status:** in review (PR #48, built on PR #47). Built as planned, except:

- The new columns are `blocker_type`/`blocker_id` and `blocked_type`/`blocked_id`, with one block per side per conversation. Existing rows take each side's type from the conversation's participants. Where both participants share the id, the side stays a user, as the old foreign keys said. Duplicate rows are dropped, keeping the newest.
- The blocked side is always the other participant, so `blocked_user` is optional and, when sent, must be that participant's id (422 otherwise).
- Found while building: a block was stored but never checked, so both sides could keep sending messages. `POST /api/messages` now answers 403 in a conversation where either side has blocked the other, and the conversation shows `blocked.by_me` and `blocked.by_other`.
- Participants keep `is_signed` and gain `is_online` (seen in the last 5 minutes) and `last_seen_at`, so the frontend can move over before `is_signed` goes. A Reverb presence channel is left as a decision.
- The messages index replaces `(receiver_type, receiver_id)` with `(receiver_type, receiver_id, is_read)`. That is the same prefix with `is_read` added, so the unread counts read only the index.

**Findings**

- `ConversationService::blockUser` checks participation by id only (`participant_one_id`/`participant_two_id`, no type), and `conversation_blocks.blocked_by` and `blocked_user` are foreign keys to `users`, so organizations cannot block or be blocked correctly.
- Participant data sends `is_signed` (`ConversationService`), the shared flag Phase 1 replaces.
- The earlier performance work (PR #28) already pages messages and groups unread counts.

**Changes**

- Blocks become morph pairs (`blocked_by_type`/`blocked_by_id`, `blocked_type`/`blocked_id`) and use `Conversation::hasParticipant()`.
- Online state from Phase 1 `last_seen_at`; optionally a Reverb presence channel per conversation for live online dots (decision).
- Index `(receiver_type, receiver_id, is_read)` on `messages` for unread counts, checked with `EXPLAIN` first.

**Migrations:** `conversation_blocks` morph columns (copy existing rows as `user`), drop the user FKs; `messages` index if `EXPLAIN` shows a scan.

**Risks:** Response field `is_signed` becomes `is_online`; listed for the frontend.

**Tests:** organization blocks a user and is blocked; blocking by a non-participant with the same id refused; online state follows activity.

## Phase 9: Blog

**Status:** in review (PR #49, built on PR #48). Built as planned, except:

- `App\Services\Blog\ArticleViewCounter` counts a view only on a published article, once an hour per account or, for guests, per IP. It increments in SQL, so a view doesn't change `updated_at` or drop the list caches.
- Comment likes rely on the new unique key inside a transaction instead of `insertOrIgnore`, so a second like still answers 400 as before. Unlike decrements only when a row was removed. Article reactions already lock their counts row, so they keep their code and gain only the unique keys.
- `article_interactions.article_id` is unique too: two first reactions at once could make two counts rows. The migration keeps the oldest and recounts every counter from the reactions that remain.
- `ArticleInteractions::toArray()` adds `totalReactions` next to `total_reactions` until the frontend reads the new name.
- Cached for 5 minutes: the top, latest and random articles. Cached for 10 minutes: the public and full category lists. Writes to articles, categories and tags drop the cache. View counts and author edits show once an entry expires.
- Articles gain `(status, created_at)` and `(status, views)` indexes.

**Findings**

- `articles.views` is sorted on (`ArticleController`, three lists) but nothing ever increments it, so "most viewed" is creation order.
- `user_article_interactions` has no unique `(user_id, article_id)` and `comment_likes` none on `(user_id, comment_id)`, so double clicks can count twice.
- `article_interactions.totalReactions` is the only camelCase column in the schema.
- No index on `articles (status, created_at)` for the public lists.

**Changes**

- Count a view once per visitor per hour (cache key by article and IP or account) with `increment('views')`.
- Unique keys on the two tables, with `insertOrIgnore` in the services.
- Rename `totalReactions` to `total_reactions`.
- Cache published article lists and categories under a `blog` tag.

**Migrations:** the uniques (after removing duplicates), the rename, the index.

**Risks:** The column rename changes a response field unless the resource keeps the old name (it will, until the frontend moves).

**Tests:** views counted once per window; double reaction stored once; caches flushed on publish.

## Phase 10: Content

**Status:** in review (PR #50, built on PR #49). Caching only. The schema changes wait on decisions 9 and 10 below, because each one changes what the admin screens send or read.

- `App\Http\Middleware\CachePublicResponse` (`cache.public:{group},{seconds}`) caches the 200 JSON answer of every public content route for 10 minutes. The key is the URL and the language. A signed-in caller, by token or by session, skips the cache, because category lists show inactive rows to admins. A request with any parameter the routes don't read, such as a free-text search, or with a value over 40 characters, skips it too (changed after the code review of 2026-12-22, with a 256 MB cap on Redis).
- Every content model uses `FlushesContentCache`. A model that feeds more than one cache uses more than one trait, because `VersionedCache::flushWhenWritten()` replaced the shared trait. For example, `WebsiteVideo` flushes both service pages and content.
- The organization counts on category lists can lag by up to 10 minutes after an organization changes its categories, because those changes are pivot syncs in several services.
- `/api/keywords` keeps its full list, cached, because paging it would change what the frontend receives.
- Tests share one `queriesFor()` helper in `tests/Pest.php`.

**Findings**

- Public reference lists are read on most pages and never cached: categories, sub-categories, service categories, slides, footer links, FAQ, home page, about, policies, website videos, variable data.
- `GET /api/keywords` returns all keywords in one unpaginated response (about 57 KB in the probe).
- `home_pages` and `variable_data` store content in numbered generic columns (`column_1` to `column_30`, built in a loop in their migrations), so the schema does not say what each value is.
- Misspelled columns: `abouts.thired_section_*`, `social_accounts.instgram_*`, `organizations.accaptable_message`/`unaccaptable_message`.
- `privacy_policies`/`organization_privacy_policies` and `terms_conditions`/`organization_terms_conditions` are the same shape twice.
- Category search uses `REPLACE()` (`SearchesTitle`), and the fulltext indexes on the category tables are unused.

**Changes**

- Cache every public reference list under a `content` tag (long TTL, flushed on write).
- Paginate or search-only `/api/keywords`.
- Replace `column_N` with named keys: a `home_page_sections`/`site_settings` key–value table (key, locale, value), keeping the current response shape through a resource.
- Rename the misspelled columns, keeping the old names in responses until the frontend moves.
- Merge policies and terms into one table each with an `audience` column (`site`, `organization`), or keep them apart (decision).

**Migrations:** the key–value table with a data copy; renames; the policy/terms merge if chosen; `search_text` on category tables.

**Risks:** The `column_N` move touches the admin home page editor; the old update endpoint keeps working through a mapping until the frontend moves.

**Tests:** each cached list hit runs no queries and is flushed on write; home page response identical before and after the data move.

## Phase 11: Admin

**Status:** in review (PR #51, built on PR #50). Built as planned, except:

- The stored field is `organizations.city`. An `Organization` saving event sets it whenever `location` changes, and the migration fills it for existing rows. Some rows hold their location JSON encoded twice, and `App\Support\Locations\OmanCities::nearestTo()` reads both forms. On the seeded probe database the chart gives the same cities and counts as before.
- The stats and the charts are cached for 5 minutes with a plain key. Nothing flushes them, because they read from every domain.
- Every admin route group has `throttle:admin`: 300 requests a minute per admin.
- Final check: `EXPLAIN` on the seeded database shows the new indexes in use for the public organization list, unread counts, owned cards and an account's service orders. On tables of a few rows (articles, transactions), MySQL scans instead, as expected at that size. No `GET` route answers with a 500 caused by the code. The one 500 in the probe is the invoice status route, and only because no Stripe key is set locally. In development the probe counts cache and rate-limit reads as queries, because the cache store there is the database. In production it is Redis.

**Findings**

- Dashboard numbers and charts are computed live on each request (`DashboardMainPageController`); `getCentersDistribution()` loads the `location` of every organization to count them in PHP.
- Admin routes have no rate limit of their own.

**Changes**

- Cache stats and charts for a few minutes under an `admin-stats` tag; count organization locations with a grouped query on a stored region field.
- `throttle` on admin routes.
- Final pass: confirm every domain's indexes with `EXPLAIN` on the slowest queries, and list any phase item that moved.

**Migrations:** `organizations.region` (or similar) filled from `location`, if the chart needs it.

**Risks:** Cached numbers lag by the TTL.

**Tests:** stats cached and flushed; chart query count constant as organizations grow.

## Decisions for the owner

1. Multi-session meaning: several devices per account (this plan), or an account switcher too?
2. Does the frontend authenticate with Bearer tokens only? If yes, `EnsureFrontendRequestsAreStateful` comes out of the API middleware in Phase 1. **Answer:** Bearer tokens only, on another domain (Dec 23, 2026). The middleware is out.
3. Redis for queues as well as cache, or cache only?
4. Rename owner columns (`user_id` + `account_type` → `account_id` + `account_type`) or keep the names and only add `morphTo` relations (this plan's default)?
5. One review per user per organization?
6. Bought cards: block deleting the card, or soft delete cards?
7. Policies and terms: merge the site and organization tables or keep them apart?
8. Token lifetime defaults: 30 days idle, 90 days maximum, 10 devices per account?
9. Content columns: replace `home_pages.column_N` and `variable_data.column_N` with named keys, and rename the misspelled columns (`thired_section_*`, `instgram_*`, `accaptable_message`)? Each needs the admin screens to send the new names, so the API would accept both names for a while.
10. `/api/keywords`: page it or make it search-only? Today it returns every keyword, which the frontend may rely on.
