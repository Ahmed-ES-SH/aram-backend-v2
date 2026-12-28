# Realtime migration plan: Pusher to Laravel Reverb

Status: done in code. Step 1 (PR #23) and step 2 (PR #25) were merged on 2026-12-19. The site is not live yet, so steps 3 to 5 happen together: the frontend moves to Echo (new-aram-front, branch `feat/reverb-echo`) and the backend drops the `pusher` connection and the `/api/pusher/auth` alias (branch `chore/remove-pusher-connection`). The staged rollout in Section 8 was written for a live site and is kept for reference.

This plan moves the live chat and notification events of aram-backend-v2 from the Pusher PHP SDK to Laravel broadcasting served by Laravel Reverb, and removes Pusher from the application logic. It follows the rules in [CODING_RULES.md](CODING_RULES.md) and the guard review in `AGENTS.md`. It was written against `main` at `2809bca` (PR #21 merged).

## Contents

1. [Starting point, before step 1](#1-starting-point-before-step-1)
2. [Target design](#2-target-design)
3. [Phases and pull requests](#3-phases-and-pull-requests)
4. [Backend changes, file by file](#4-backend-changes-file-by-file)
5. [Tests](#5-tests)
6. [Running Reverb in production](#6-running-reverb-in-production)
7. [Frontend changes (Next.js)](#7-frontend-changes-nextjs)
8. [Rollout, breakage and rollback](#8-rollout-breakage-and-rollback)
9. [How the performance findings fit](#9-how-the-performance-findings-fit)
10. [Risks](#10-risks)
11. [Open questions for the owner](#11-open-questions-for-the-owner)

## 1. Starting point, before step 1

This is the code on `main` at `2809bca`. The services called the Pusher SDK directly; Laravel broadcasting was not used. Step 1 replaces the rows below as Section 4 describes.

| Piece | Where | What it does |
| --- | --- | --- |
| Pusher client | `app/Providers/AppServiceProvider.php` (`register`) | One `Pusher\Pusher` singleton built from `config('broadcasting.connections.pusher.*')`. |
| Chat message | `app/Services/Messaging/ChatService.php` (`sendMessage`) | Saves the message, then triggers `MessageSent` on `private-conversation.{conversation_id}`. |
| Unread counter | same method | Unless the receiver has this chat open (cache key `participant:{type}:{id}:active_conversation`), counts the receiver's unread messages in the chat and triggers `UnreadMessageUpdated` on `private-account.{receiver_type}.{receiver_id}`. |
| Notification | `app/Services/Messaging/NotificationService.php` (`sendNotification`, `sendMultipleNotifications`) | Saves a `Notification` row and triggers `NotificationSent` on `private-notifications.{type}.{id}`; the bulk method does both once per recipient in a loop. |
| Channel auth | `app/Http/Controllers/Messaging/PusherAuthController.php`, route `POST /api/pusher/auth` (`auth:sanctum`) | Signs `private-conversation.{id}` for a participant (`Conversation::hasParticipant`) and `private-account.{type}.{id}` / `private-notifications.{type}.{id}` for the owner (`AccountAccess::owns`); anything else gets 403. |
| Dead code | `app/Events/NotificationSent.php`, `routes/channels.php` | Not used. `routes/channels.php` is not loaded by `bootstrap/app.php`. |
| Config | `config/broadcasting.php` | Only a `pusher` connection. Reads `BROADCAST_DRIVER`, while `.env.example` sets `BROADCAST_CONNECTION=log`. |

Callers of `NotificationService` (all keep their current calls):

- `NotificationController` (`send`, `sendBulk`), `FamilyMemberController`, `ServiceTrackingController`, `ServicePageContactMessageController`
- `AppointmentService`, `AppointmentResponseService`, `CancelAppointmentService`
- `ProcessBookPaymentService`, `ProcessServicePayment`, `ProcessServiceDealPayment`, `StoreServiceOrderService`
- `SendSubscriptionExpiredNotification` (queued listener)

Facts that shape the design:

- Every event is sent inside the HTTP request, one HTTP call to Pusher per event. A Pusher failure makes `ChatService` and `NotificationService` return `success => false` after the row is already saved.
- Eight callers send a notification inside a database transaction: `AppointmentService`, `AppointmentResponseService`, `CancelAppointmentService`, `ProcessBookPaymentService`, `ProcessServicePayment`, `ProcessServiceDealPayment`, `StoreServiceOrderService` and `FamilyMemberController`. Before step 1 the push went out before the commit, so a rollback could leave a pushed notification that was never saved.
- The `sender` sent with a notification is whatever model the caller passes. `NotificationController` selects `id, name, email, image, account_type`; most other callers pass the full `User` or `Organization` row.
- The `NotificationSent` payload has no notification `id`, and `sendNotification` sends `created_at` as the send time, not the row's value.
- Ten test files mock `Pusher\Pusher`.

## 2. Target design

- **Broadcasting:** three event classes in `app/Events/Messaging/` replace the SDK calls. They keep today's channel names, event names and payload keys, so a client only changes where it connects.

  | Event class | Channel | `broadcastAs()` | Payload |
  | --- | --- | --- | --- |
  | `MessageSent` | `private-conversation.{id}` | `MessageSent` | same keys as today |
  | `UnreadMessageUpdated` | `private-account.{type}.{id}` | `UnreadMessageUpdated` | same keys as today |
  | `NotificationSent` | `private-notifications.{type}.{id}` | `NotificationSent` | same keys as today |

- **Queued, after commit:** each event implements `ShouldBroadcast` and `ShouldDispatchAfterCommit` and goes to a dedicated `broadcasts` queue. The request no longer waits on the socket server, and nothing is pushed for a transaction that rolls back. The payload is built when the event is created, so a queued event sends exactly what the request saw (the sender's selected columns stay as selected, and a message deleted before the worker runs still goes out as sent).
- **Server:** Reverb, self-hosted next to the API. Laravel's `reverb` broadcaster speaks the Pusher protocol, so the server side uses the same signing scheme.
- **Channel auth:** the rules move from `PusherAuthController` to `routes/channels.php`, loaded with `withBroadcasting()` behind `auth:sanctum`. The new URL is `POST /api/broadcasting/auth`. `POST /api/pusher/auth` stays as a deprecated alias of it until Phase 11 (see [open question 2](#11-open-questions-for-the-owner)).
- **Accounts:** `$request->user()` under `auth:sanctum` is the token's owner, a `User` or an `Organization`, so the channel callbacks keep using `Conversation::hasParticipant()` and `AccountAccess::owns()` unchanged.
- **Dependencies:** `laravel/reverb` is added. The direct `pusher/pusher-php-server` requirement is removed from `composer.json`, but the package stays installed because `laravel/reverb` requires it (Laravel's Reverb broadcaster is the Pusher broadcaster pointed at Reverb). No application code imports it after this change.
- **Switchable during rollout:** the event classes work with both the `pusher` and the `reverb` connections. Until the frontend has moved, production can keep `BROADCAST_CONNECTION=pusher` and switch with one environment change.

## 3. Phases and pull requests

| Step | Repo | Branch | What it does | Visible change |
| --- | --- | --- | --- | --- |
| 1 | backend | `feat/reverb-broadcasting` | Event classes, channel auth, Reverb package and config, queue, tests, docs. Pusher SDK calls removed from the services. Both connections configured. | None while `BROADCAST_CONNECTION=pusher`. |
| 2 | server | none | Run Reverb and a queue worker for `broadcasts` in production (Section 6). | None yet. |
| 3 | frontend | `feat/reverb-realtime` | Echo client configured from env, `.MessageSent` style listeners, new auth URL (Section 7). | None until switched. |
| 4 | both | none | Switch: backend `BROADCAST_CONNECTION=reverb`, frontend env to the Reverb host, in one deploy window. | Live events now come from Reverb. |
| 5 | backend | `chore/remove-pusher-connection` | After a few quiet days: delete the `pusher` connection and `PUSHER_*` keys, update `AGENTS.md`. The `/api/pusher/auth` alias goes in Phase 11 with the other aliases. | None. |

Step 1 is one PR because the event classes, the channel file and the tests depend on each other. If it is too large to review, it splits into "events and channel auth on the pusher connection" and "add Reverb"; both keep production working.

## 4. Backend changes, file by file

### Packages and config

- `composer require laravel/reverb` (current release v1.15.0, supports Laravel 12). `AGENTS.md` rule 6 asks for the owner's OK before adding a Composer package; approving this plan is that OK.
- Remove `"pusher/pusher-php-server"` from `require` in `composer.json` (it stays in `composer.lock` through Reverb).
- `config/reverb.php`: published with `php artisan vendor:publish --tag=reverb-config` (not `reverb:install`, which also edits `.env`). Changes from the default:
  - `allowed_origins`: read from `REVERB_ALLOWED_ORIGINS` (comma separated host names, wildcards allowed, for example `app.example.com`), defaulting to `*` only for local work. Reverb matches the connection's origin host against this list.
  - `accept_client_events_from`: `none`. The app does not use client-to-client events, so no browser can send events through Reverb.
- `config/broadcasting.php`: replace with the Laravel 12 layout. `default` reads `BROADCAST_CONNECTION` (the name `.env.example` already uses) and falls back to `null`, so an app with no broadcast keys still boots; the connections are `reverb`, `pusher` (until step 5), `log` and `null`. The `pusher` host now follows the cluster (`api-{cluster}.pusher.com`), as Laravel's default does.
- `.env.example`: `BROADCAST_CONNECTION=reverb` and the keys below. Production `.env` must set `BROADCAST_CONNECTION=pusher` in step 1 (replacing any `BROADCAST_DRIVER` line); without it nothing goes out live.

  | Key | Used by | Value |
  | --- | --- | --- |
  | `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | API and Reverb | Generated by `reverb:install`; the key is public, the secret is not. |
  | `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | API, to publish events to Reverb | The address the API reaches Reverb at. On the same machine this can be `127.0.0.1`, `8080`, `http`. |
  | `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT` | Reverb process | `0.0.0.0` (or `127.0.0.1` behind a proxy), `8080`. |
  | `REVERB_ALLOWED_ORIGINS` | Reverb process | The frontend host names. |

### Events (`app/Events/Messaging/`)

New `MessageSent`, `UnreadMessageUpdated` and `NotificationSent`. Sketch of one; the other two follow the same shape. In the code, `broadcastQueue()` and the retry settings (`$tries = 3`, `$backoff = [1, 5]`) live in the shared trait `App\Events\Messaging\Concerns\UsesBroadcastQueue`:

```php
<?php

namespace App\Events\Messaging;

use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class MessageSent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    private int $conversationId;

    /** @var array<string, mixed> */
    private array $payload;

    // Built now, not on the worker, so the client gets the message as it was saved.
    public function __construct(Message $message)
    {
        $this->conversationId = $message->conversation_id;
        $this->payload = [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'sender_id' => $message->sender_id,
            'sender_type' => $message->sender_type,
            'receiver_id' => $message->receiver_id,
            'message' => $message->message,
            'message_type' => $message->message_type,
            'is_read' => false,
            'attachment' => $message->attachment ?? null,
            'created_at' => $message->created_at,
        ];
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('conversation.'.$this->conversationId);
    }

    public function broadcastAs(): string
    {
        return 'MessageSent';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }
}
```

`NotificationSent` takes the saved `Notification` and the sender, and stores `$sender?->toArray()` so the sender keeps the columns the caller selected. The old unused `app/Events/NotificationSent.php` is deleted.

### Services

- `ChatService`: drop the `Pusher` dependency; after saving, `broadcast(new MessageSent($message))`, and when the receiver does not have the chat open, compute the unread count as today and `broadcast(new UnreadMessageUpdated($message, $unreadCount))`.
- `NotificationService`: drop the `Pusher` dependency; `broadcast(new NotificationSent(...))` in both methods. The bulk method keeps its loop for now (see [Section 9](#9-how-the-performance-findings-fit)).
- Both: translate the Arabic comments to English and type the constructor properties while the methods are open, as the cleanup rules ask. The `try/catch` that turns any error into `success => false` stays as is in this PR; it is flagged for the Messaging follow-up because it hides real errors.
- `AppServiceProvider`: delete the `Pusher` singleton and its import.

### Channel auth

`routes/channels.php` (replaces the dead rule):

```php
<?php

use App\Models\Conversation;
use App\Support\Auth\AccountAccess;
use Illuminate\Support\Facades\Broadcast;

// $account is the owner of the Sanctum token: a User or an Organization.
// Ids must be plain digits, as the old controller's regex required.

Broadcast::channel('conversation.{conversationId}', fn ($account, string $conversationId): bool => ctype_digit($conversationId)
    && (bool) Conversation::find($conversationId)?->hasParticipant($account));

Broadcast::channel('account.{type}.{id}', fn ($account, string $type, string $id): bool => ctype_digit($id)
    && AccountAccess::owns($account, $type, $id));

Broadcast::channel('notifications.{type}.{id}', fn ($account, string $type, string $id): bool => ctype_digit($id)
    && AccountAccess::owns($account, $type, $id));
```

`bootstrap/app.php`, after `withRouting()`:

```php
->withBroadcasting(
    __DIR__.'/../routes/channels.php',
    ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
)
```

This registers `POST /api/broadcasting/auth` (Laravel's `BroadcastController@authenticate`). It takes the same `socket_id` and `channel_name` fields and returns the same `{"auth": "..."}` body as today. A channel the account may not join, or a name that matches no rule, gets 403, as today; only the error message text changes.

`routes/api/messaging.php`: `PusherAuthController` is deleted and the old URL becomes an alias with the repo's deprecation pattern:

```php
use Illuminate\Broadcasting\BroadcastController;

Route::post('/pusher/auth', [BroadcastController::class, 'authenticate'])
    ->middleware($deprecated('broadcasting/auth'));
```

### Queue

- Broadcasts use the default queue connection (`database` today) and the `broadcasts` queue.
- Workers run `php artisan queue:work --queue=broadcasts,default`, so a slow Stripe fulfillment job never delays a chat message. With the `database` driver a waiting worker polls; `--sleep=1` keeps the delay under about a second. Moving the queue to Redis later removes the polling and is not part of this plan.
- If chat latency through the queue is not acceptable, `MessageSent` and `UnreadMessageUpdated` can implement `ShouldBroadcastNow` instead, a one-line change per class. Notifications stay queued either way.

### Docs

- `AGENTS.md`: the Realtime line, the "Mock `Pusher\Pusher`" testing note, the `.env.example` key list, and a run line for `php artisan reverb:start` and the worker. `composer run dev` also starts Reverb and listens on `broadcasts` first.
- `docs/CLEANUP_PLAN.md`: Phase 11 also removes the `/api/pusher/auth` alias.
- The PR lists the changed URL (`POST /api/pusher/auth` to `POST /api/broadcasting/auth`) for the frontend, as every cleanup PR does.

## 5. Tests

- `phpunit.xml`: add `BROADCAST_CONNECTION=reverb` and placeholder `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST=127.0.0.1`. Channel rules are registered on the default connection at boot, so the test default must be a connection that checks them (`log` and `null` sign everything).
- The ten files that mock `Pusher\Pusher` call `Event::fake([...])` for the three events instead, one for one. A test that forgets fails loudly on the connection, as it does today with the Pusher mock.
- `MessagingFixesTest` (active chat skips the unread event) and the "private channels" case in `MessagingChannelAccessTest` assert with `Event::assertDispatched(MessageSent::class, fn ($e) => $e->broadcastOn()->name === "private-conversation.{$id}")` and `Event::assertNotDispatched(UnreadMessageUpdated::class)`.
- New tests per event (`tests/Feature/Messaging/LiveEventsTest.php`): channel name, `broadcastAs()`, payload keys equal to today's, queue name and retries.
- A test that a notification sent inside a transaction that rolls back dispatches nothing, and one that it is dispatched once the transaction commits.
- `MessagingChannelAccessTest` "signs a private channel only for its own participants" runs against `/api/broadcasting/auth` and against the `/api/pusher/auth` alias, for a user and for an organization, with a valid `socket_id` such as `1234.5678`. It keeps today's allow and deny cases, plus: no token gets 401, a forged type such as `private-account.admin.1` gets 403, and an id with extra characters such as `private-notifications.user.5x` gets 403.
- Guards: `test-guard` on the test diff, `clean-code-guard` on `app/`, `routes/`, `config/`, `bootstrap/`, `docs-guard` on `AGENTS.md` and the plan, reported in the PR.

## 6. Running Reverb in production

The owner deploys with Docker on a VPS. That setup (three containers from one image, host Nginx, the server `.env`, deploy commands) is in [DEPLOYMENT.md](DEPLOYMENT.md); the general notes below still apply.

Reverb is a long-running PHP process (`php artisan reverb:start`). It cannot run on hosting that only runs PHP per request (most shared hosting). The setup depends on [open question 1](#11-open-questions-for-the-owner). For a VPS or a Docker host:

| Process | Command | Notes |
| --- | --- | --- |
| API | `php-fpm` (current `Dockerfile`) | Unchanged. |
| Queue worker | `php artisan queue:work --queue=broadcasts,default --sleep=1` | Already needed for Stripe fulfillment; it now also sends live events. |
| Reverb | `php artisan reverb:start --host=127.0.0.1 --port=8080` | Under Supervisor or as its own container from the same image. |

- **TLS:** Nginx (or the platform's proxy) terminates TLS and forwards WebSocket upgrades to port 8080, on a subdomain such as `ws.example.com` or on the API domain under `/app` and `/apps`. Clients then use `wss://` on 443.
- **Health:** Reverb answers `GET /up`; point the uptime check or container health check at it.
- **Deploys:** `php artisan reverb:restart` and `php artisan queue:restart` after each deploy, so both pick up new code. With Docker, recreating the containers does the same (see [DEPLOYMENT.md](DEPLOYMENT.md)).
- **Limits and scaling:** one Reverb process is enough for this app's size. Past roughly a thousand open connections, raise the open-file limit and install the `uv` extension; more than one Reverb server needs Redis and `REVERB_SCALING_ENABLED=true`. Neither is needed now.

The details (Nginx block, Supervisor `minfds`, `ulimit`, `ext-uv`) are in the [Laravel Reverb production docs](https://laravel.com/docs/12.x/reverb#production); the plan follows them as written.

## 7. Frontend changes (Next.js)

I have not seen the frontend repo, so this section names what must change, not where. Packages: `laravel-echo` (2.x) and `pusher-js` (8.x).

What changes:

1. Connect to Reverb instead of Pusher's cluster: key, host, port and scheme from `NEXT_PUBLIC_REVERB_*` env.
2. Auth URL `${API_URL}/api/broadcasting/auth`, with the Sanctum token as `Authorization: Bearer`.
3. Channel names stay. With Echo, `echo.private('conversation.5')` subscribes to `private-conversation.5`; do not add the `private-` prefix yourself.
4. Event names stay. Because the backend sets `broadcastAs()`, Echo listeners need a leading dot: `.listen('.MessageSent', ...)`. Without the dot Echo prepends `App\Events\` and never matches. Raw `pusher-js` `bind('MessageSent')` takes no dot.
5. Create the client only in the browser (`'use client'` plus `useEffect`), because `pusher-js` needs `window`; disconnect and recreate it on sign-out or account switch.

```ts
// lib/echo.ts (client-only)
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export function createEcho(token: string) {
  (window as any).Pusher = Pusher;

  return new Echo({
    broadcaster: 'reverb',
    key: process.env.NEXT_PUBLIC_REVERB_APP_KEY,
    wsHost: process.env.NEXT_PUBLIC_REVERB_HOST,
    wsPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 80),
    wssPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 443),
    forceTLS: (process.env.NEXT_PUBLIC_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: `${process.env.NEXT_PUBLIC_API_URL}/api/broadcasting/auth`,
    auth: { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } },
  });
}

// Usage in a client component:
// const echo = createEcho(token);
// echo.private(`conversation.${conversationId}`).listen('.MessageSent', onMessage);
// echo.private(`account.${accountType}.${accountId}`).listen('.UnreadMessageUpdated', onUnread);
// echo.private(`notifications.${accountType}.${accountId}`).listen('.NotificationSent', onNotification);
// return () => echo.disconnect();
```

Failure path: a 403 from the auth URL means the account may not join that channel (wrong id or type, or another account's channel); a 401 means the token is missing or expired. Echo reports both through `.error(callback)` on the channel; on 401 the client refreshes the token and recreates the Echo instance.

If the frontend uses `pusher-js` directly, it can keep doing so: set `wsHost`, `wsPort`, `wssPort`, `forceTLS`, `enabledTransports` and `channelAuthorization.endpoint`, and keep its `bind()` calls.

## 8. Rollout, breakage and rollback

Order:

1. Merge and deploy backend step 1 with `BROADCAST_CONNECTION=pusher` and the `broadcasts` worker running. Check that the current frontend still gets messages and notifications live.
2. Start Reverb in production and check `GET /up` and a test subscription.
3. Merge the frontend change with its env still pointing at Pusher, or deploy it together with step 4.
4. In one window: set `BROADCAST_CONNECTION=reverb` on the API, run `php artisan config:cache` and `queue:restart`, deploy the frontend with the Reverb env.
5. Keep the Pusher app for a few days, then do backend step 5 and close the Pusher account.

What breaks if the backend switches to Reverb before the frontend: messages and notifications are still saved, and the REST endpoints work, but nothing arrives live. Events go to Reverb while browsers listen on Pusher, and subscriptions signed with the Reverb secret are refused by Pusher. Users see new items only after a reload. Browsers that loaded the old bundle before the switch behave the same way until they reload.

Rollback, before step 5: set `BROADCAST_CONNECTION=pusher` and the frontend env back, then `config:cache` and `queue:restart`. No code revert and no data change. After step 5: revert that PR first.

Prerequisite from the earlier security work (PR #22): the frontend must already use the `private-` channels and the signed auth URL. If it has not shipped that yet, the frontend change here covers it in the same release.

## 9. How the performance findings fit

The read-only performance check found five points. This plan changes one of them as a side effect and leaves the rest for a separate PR, because they change query and response shapes the frontend reads, not the live transport:

| Finding | Effect of this plan |
| --- | --- |
| Bulk notifications: one insert and one Pusher call per recipient, in the request | Partly fixed: the network calls move to the queue. The request still writes one notification row and one job row per recipient. A follow-up can move the whole bulk send into one queued job and answer 202. |
| Opening a chat returns every message, unpaged | Not touched. |
| Notification list loads sender and recipient per row (66 queries for 30) | Not touched. |
| Chat list runs one unread count per chat (28 queries for 20 chats) | Not touched. |
| Organizations show without name or picture in the chat list | Not touched (a bug, not performance). |

Recommended order: this migration first, then the performance PR, so the bulk-send change is designed on top of queued broadcasting. The two do not depend on each other otherwise, so the order can be swapped.

## 10. Risks

| Risk | Mitigation |
| --- | --- |
| Hosting cannot run a long-lived process. | Answer open question 1 before step 2. If it cannot, stay on Pusher; the event classes from step 1 still remove the SDK from the logic. |
| No queue worker running means no live events. | The worker is already required for Stripe; add the `broadcasts` queue to its command and a check on `jobs` table growth. |
| Production `.env` has no `BROADCAST_CONNECTION=pusher`. | First line of step 1's deploy notes; without it the default is `null` (or `log`, if the server copied `.env.example`) and nothing goes out live. |
| Payload grows past Reverb's request limit (`max_request_size`, 100,000 bytes; it was 10,000 when this was written). | Callers that pass a full `User` or `Organization` as sender send every visible column. Pusher has the same 10 KB limit today, so current payloads fit; trimming the sender to `id, name, image, account_type` is recommended as its own change (it also stops sending the sender's email and other fields to the recipient). |
| Echo listeners miss events because of the missing dot. | Section 7, point 4; covered by a manual check in step 4. |
| A rolled-back transaction used to push a notification anyway. | Fixed by `ShouldDispatchAfterCommit`; this is a behavior change and the PR says so. |
| Chat latency through the database queue. | `--sleep=1` on the worker, or `ShouldBroadcastNow` for the two chat events. |

## 11. Open questions for the owner

1. **Hosting:** answered on 2026-12-19: Docker on a VPS. Step 2 follows [DEPLOYMENT.md](DEPLOYMENT.md).
2. **Old auth URL:** answered: no client used `/api/pusher/auth`, so it is removed with the `pusher` connection.
3. **Frontend:** answered: `new-aram-front` used `pusher-js` directly on public channels. It now uses Laravel Echo on the private channels (`app/lib/echo.ts`, `useEchoEvent`).
4. **Chat delivery:** queued on `broadcasts` (recommended) or sent in the request with `ShouldBroadcastNow`?
5. **Performance PR:** after this migration (recommended), before it, or not now?
