# AGENTS.md: aram-backend-v2

Read this file at the start of every session. It holds what an agent needs to work in this repo. The detailed coding rules are in [docs/CODING_RULES.md](docs/CODING_RULES.md).

## What this project is

- A REST API backend built with Laravel 12 (`laravel/framework` ^12, PHP ^8.2, developed on PHP 8.3). There is no frontend in this repo. The frontend is a separate app at `FRONTEND_URL`.
- Database: MySQL. The schema uses fulltext indexes, so SQLite does not work, not even for tests.
- Auth: Laravel Sanctum API tokens, plus Google sign-in through Socialite. Each token is one signed-in device (`App\Models\PersonalAccessToken`, `HasDeviceSessions`): devices are listed and signed out under `/api/auth/sessions`, a token stops after 30 idle days or 90 days in all, an account keeps at most 10, changing a password signs out the other devices, and banning a user signs out all of them. Limits are in `config/auth.php` (`sessions`).
- Search: SQL queries (`LIKE` and fulltext indexes, with `TextNormalizer` for Arabic letter variants). There is no search engine package.
- Realtime: Laravel broadcasting. The chat and notification events in `app/Events/Messaging` are queued on the `broadcasts` queue and sent after the database transaction commits, to Laravel Reverb, our own WebSocket server (`BROADCAST_CONNECTION=reverb`; history in [docs/REVERB_PLAN.md](docs/REVERB_PLAN.md)). Who may join each private channel is in `routes/channels.php`; clients sign subscriptions at `POST /api/broadcasting/auth` with their Sanctum token.
- Production: Docker on a VPS. `docker-compose.yml` runs the `app` (php-fpm), `queue`, `reverb` and `scheduler` containers from the one `Dockerfile`, plus `redis` as the cache store; Nginx on the host sits in front. See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).
- Mail: every mailable implements `ShouldQueue`, so the `queue` container sends it. Production sends through Resend's SMTP service. Queued jobs dispatched inside a database transaction wait for the commit (`after_commit` in `config/queue.php`).
- Backups: `spatie/laravel-backup`, written to the `google` disk.
- Payments: Stripe Checkout. `CheckoutService` prices the cart on the server and opens a session through `StripeGateway`; `POST /api/stripe/webhook` queues `FulfillInvoiceJob`. See the Stripe section of the coding rules.
- Route middleware aliases (in `bootstrap/app.php`): `checkAdmin` for admin routes, `check.api.key` for API-key routes, and `user.account` for routes whose data is keyed by `users.id` (organization tokens get 403). API routes are split by domain in `routes/api/{domain}.php`; `routes/api.php` only requires them. Each file holds its public routes, then its `auth:sanctum` group, then its admin group. Laravel matches routes in registration order: when a new route can match the same URL as an existing one (a fixed segment where the other has a `{param}`), register the fixed one first.

## Working rules for agents

1. **Follow [docs/CODING_RULES.md](docs/CODING_RULES.md).** It covers structure, naming, validation, services, database, API responses, Stripe, security, jobs, tests and Git.
2. **Review every change with the guard skills before you present, commit or push it.** This is required in every session and for every change, however small. See [Guard review](#guard-review-required).
3. **English everywhere:** code, comments, docs, commit messages, PR text. The project owner also wants chat in English.
4. **Git:** never push to `main`. One branch and one PR per goal, named `{type}/{short-description}`. Conventional Commits. File moves (`git mv`) go in their own commit with no logic changes. End commit messages with the attribution trailer your tool requires.
5. **Refactor, don't rewrite:** keep observable behavior the same unless the task says to change it. A bug fix found during a refactor is flagged and done as its own change.
6. **Ask the owner first** before anything that touches production data (migrations already run in production, the `migrations` table, deleting records), adding a Composer package, or changing payment behavior beyond the task.
7. **Never commit** `.env` files, `.sql` dumps, backups or uploaded media. `public/images`, `public/videos` and `public/uploads` are ignored, and each folder keeps a `.gitkeep`.

## Guard review (required)

Every change gets a guard review before you present it, commit it or push it. No exceptions for small fixes, follow-up commits or docs-only changes.

| What changed | Guard to run |
| --- | --- |
| Production code: `app/`, `routes/`, `config/`, `bootstrap/`, `database/` (migrations, seeders) | `clean-code-guard` |
| Tests: `tests/`, and factories added for tests | `test-guard` |
| Docs: any `.md` file, docblocks, comments | `docs-guard` |

How to run them:

1. The skills live in `.claude/skills/{clean-code-guard,test-guard,docs-guard}/`. If your tool loads skills by name, load them. If it doesn't, open each `SKILL.md` and its `references/` and apply them yourself.
2. Read the skill files in the current session. Don't work from memory of an earlier session.
3. Run each guard on your whole diff (`git diff main...HEAD`), not only the last edit. Follow each skill's self-check, fix what it finds, and run it again after every later edit.
4. Report the result in your message to the owner and in the PR description, one line per guard, for example `clean-code-guard: 3 fixed, 2 flagged for author`. Use `not applicable` with the reason when a guard had nothing to review.

A PR without guard results is not ready for review.

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# Set DB_* in .env to a MySQL database, then:
php artisan migrate --seed
php artisan storage:link
```

`composer run dev` starts `php artisan serve`, a queue listener (`broadcasts` first, then `default`), the Reverb server and Vite together. The queue default is `database` (`QUEUE_CONNECTION`). Fill the `REVERB_APP_*` keys in `.env` first (any random strings work locally). Every queue worker, here and on the server, must list the `broadcasts` queue, or chat messages and notifications never go out live.

`.env.example` does not list every key the code reads yet. Keys read in code but missing from it include `BACK_END_URL`, `FRONTEND_URL`, `GOOGLE_*`, `SMS_API_KEY` and `BACKUP_ARCHIVE_PASSWORD`. Ask the owner for values. Never invent them.

## Tests and checks

```bash
vendor/bin/pint --test
php artisan migrate:fresh --env=testing
vendor/bin/pest
php artisan route:list
```

- Tests use Pest (`tests/Feature`, `tests/Unit`). Sign in with `actingAsAccount($userOrOrganization)` from `tests/Pest.php`; `Sanctum::actingAs()` does not take organizations.
- `tests/TestCase.php` fakes the live chat and notification events, so tests never open a connection. Check them with `Event::assertDispatched(MessageSent::class, ...)`. `phpunit.xml` sets `BROADCAST_CONNECTION=reverb` with test keys, so channel sign-in tests get real signatures.
- `tests/Feature/Security` covers who may call each protected route. Add a case there when you add one.
- `phpunit.xml` does not set a database, so tests use whatever `DB_*` the environment gives them. **Create `.env.testing` pointing at a separate MySQL database before running tests**, or `RefreshDatabase` wipes your dev database. `.env.testing` is not in `.gitignore` yet, so do not commit it.

## Refactor status

The approved plan has 5 phases, one PR each:

1. **Repo cleanup:** done (PR #1). Dumps, backups and media untracked; translations in `lang/`; seed data in `database/data/`; coding rules added.
2. **Database:** done (PR #3). Migration names sort correctly (production runs `php artisan migrations:rename-legacy` once before `migrate`); service pages are built from `database/data/service_pages/*.php`; seeders are split into `database/seeders/Core` (reference data and site content) and `database/seeders/Demo` (fake users and activity).
3. **Services and support:** done (PR #4). Services live in `app/Services/{Billing,Marketing,Media,Messaging,Organizations,Services}`; the `ApiResponse` trait is in `app/Support/Http` and `TextNormalizer` in `app/Support/Helpers`. `Media` holds `ImageService`, which every domain uses for uploads. Put new services in the matching domain folder.
4. **HTTP layer:** done (PR #5). Controllers, Requests and Resources live in `app/Http/{Controllers,Requests,Resources}/{Domain}`; the base `Controller` and `BaseFormRequest` stay where they were. Routes are in `routes/api/{domain}.php`.
5. **Naming and duplicates:** done in the Phase 5 PR. Misspelled class and method names fixed, unused controllers and classes removed, SMS sending goes through `SMSService`, and the whole codebase is formatted with Pint (that commit is in `.git-blame-ignore-revs`).

Two security passes followed (PRs #8 and #9): protected routes take the acting account from the login token, admin-only routes sit behind `checkAdmin`, and sign-in and code routes are rate limited. For chats, `Conversation::hasParticipant()` checks that an account is in a conversation; it accepts both the class name and the short alias as the stored participant type.

Then payments moved from Thawani to Stripe, as described in the coding rules, and the Thawani code was removed. Set `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` and `STRIPE_CURRENCY` (see `.env.example`) and run a queue worker, because fulfillment is a queued job.

Then the API was cleaned up one domain at a time (unused and duplicated code, Form Requests, REST URLs, comments, API docs), one PR per phase; the phases are in [docs/CLEANUP_PLAN.md](docs/CLEANUP_PLAN.md). Every route now has a REST URL, admin routes live under `/api/dashboard`, and the API docs are at `/docs/api`. The old URLs (283 of them) are still served as deprecated aliases that point to their successor. Remove them in one PR once the frontend calls only the new URLs; keep the old email verification link until sent emails no longer use it.

The next round, one phase per domain for performance, caching, security, table structure and multi-device sessions, is planned in [docs/PERFORMANCE_SECURITY_PLAN.md](docs/PERFORMANCE_SECURITY_PLAN.md).

The bugs found while writing the frontend integration plans, and the phases that fix them, are in [docs/INTEGRATION_BUGS_PLAN.md](docs/INTEGRATION_BUGS_PLAN.md). The bugs found after that, and the plan to fix them, are in [docs/BUG_FIX_PLAN_2.md](docs/BUG_FIX_PLAN_2.md).

Domains: Auth, Users, Organizations, Cards, Billing, Marketing, Services, Blog, Messaging, Content, Admin. `app/Models` stays flat, because model class names are stored in polymorphic columns such as `personal_access_tokens.tokenable_type`.

## Known issues

Check each against the code before relying on it. Remove an item here in the PR that fixes it.

- TLS: `AppServiceProvider` sets `verify => false` for the Google Drive client.
- Seeders that need an image pick a random file from a `public/images/*` folder through `Database\Seeders\Concerns\PicksSeedImage`. On a fresh clone those folders are empty, so seeded URLs point to `missing.png`. Copy `public/images` from the server for real images.
- `Demo/UsersSeeder` creates users, some with admin roles, all with the password `asd`. `DatabaseSeeder` skips Demo in production; keep it that way.
