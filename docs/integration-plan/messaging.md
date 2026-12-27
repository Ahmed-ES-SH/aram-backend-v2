# Messaging: frontend integration plan

Chat between accounts (conversations, messages, blocking), notifications, the public contact form, SMS, and the realtime channels on Laravel Reverb that push new messages, unread counts and notifications to the browser.

- Routes: `routes/api/messaging.php`, channel rules in `routes/channels.php`, broadcasting auth route from `bootstrap/app.php` (`withBroadcasting`)
- Controllers: `App\Http\Controllers\Messaging\ConversationController`, `MessageController`, `NotificationController`, `ContactMessageController`, `SMSController`
- Requests: `app/Http/Requests/Messaging/`
- Services: `app/Services/Messaging/` (`ConversationService`, `ChatService`, `NotificationService`, `SMSService`)
- Live events: `app/Events/Messaging/` (`MessageSent`, `UnreadMessageUpdated`, `NotificationSent`)
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

An account is a user or an organization. Every chat and notification route below works with both kinds of token unless it says otherwise. `{type}` in a path or channel name is `user` or `organization`, the `type` from the sign-in answer (Auth plan).

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| GET | `/api/conversations` | Signed in | none |
| POST | `/api/conversations` | Signed in | none |
| GET | `/api/conversations/{conversation}` | Signed in | none |
| GET | `/api/conversations/{conversation}/messages` | Signed in | none |
| PUT | `/api/conversations/active` | Signed in | none |
| DELETE | `/api/conversations/active` | Signed in | none |
| POST | `/api/conversations/{conversation}/block` | Signed in | none |
| DELETE | `/api/conversations/{conversation}/block` | Signed in | none |
| POST | `/api/messages` | Signed in | none |
| DELETE | `/api/messages/{message}` | Signed in | none |
| POST | `/api/conversations/{conversation}/read` | Signed in | none |
| POST | `/api/notifications` | Signed in | `notifications` |
| POST | `/api/notifications/read-all` | Signed in | none |
| GET | `/api/accounts/{type}/{id}/notifications` | Signed in | none |
| GET | `/api/accounts/{type}/{id}/notifications/latest` | Signed in | none |
| POST | `/api/contact-messages` | Public | `contact-forms` |
| POST | `/api/broadcasting/auth` | Signed in | none |
| POST | `/api/dashboard/notifications/bulk` | Admin | `admin` |
| GET | `/api/dashboard/contact-messages` | Admin | `admin` |
| GET | `/api/dashboard/contact-messages/{contactMessage}` | Admin | `admin` |
| PUT | `/api/dashboard/contact-messages/{contactMessage}` | Admin | `admin` |
| DELETE | `/api/dashboard/contact-messages/{contactMessage}` | Admin | `admin` |
| POST | `/api/dashboard/sms` | Admin | `admin` |
| POST | `/api/internal/send-sms` | API key | none |

Every `{conversation}`, `{message}`, `{contactMessage}` and `{id}` must be digits, and `{type}` must be `user` or `organization`; any other value answers `404` (no route).

Rate limits (`App\Providers\AppServiceProvider::configureRateLimiting`):

| Name | Limit |
| --- | --- |
| `notifications` | 20 a minute per account (type and id) |
| `contact-forms` | 3 a minute and 20 a day per IP |
| `admin` | 300 a minute per admin, shared by every `/api/dashboard/...` route |

No route in this domain uses `cache.public`.

## Errors every route shares

The error tables below list what is particular to an endpoint. These answers apply on top of them:

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | Any Signed in or Admin route, with a missing, expired or revoked token |
| 403 | `{"message": "Access denied. Admins only."}` | A `/api/dashboard/...` route with a token that is not an admin's, checked before the id in the URL |
| 404 | `{"message": "No query results for model [App\\Models\\Conversation] 999"}` | No record with the `{conversation}`, `{message}` or `{contactMessage}` in the URL. The message names the model (`Conversation`, `Message` or `ContactMessage`) |
| 404 | `{"message": "The route api/conversations/abc could not be found."}` | An id that is not digits, or a `{type}` other than `user` or `organization` |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | A route with a rate limit, over that limit |

These texts are English in every language, and so is every other fixed message in this plan unless its section says that it follows `Accept-Language`. The field texts inside `errors` do follow it, except `participants`.

## Validation shape for this domain

Every Messaging Form Request extends `App\Http\Requests\BaseFormRequest`, so a failed rule answers `422` with one message per field. See [conventions.md](conventions.md#422-validation-from-a-baseformrequest).

```json
{ "errors": { "conversation_id": "The selected conversation id is invalid." } }
```

Two Form Requests also check who is calling, before the rules run: `StoreConversationRequest` (start a conversation) and `SendNotificationRequest` (send a notification). When that check fails, the answer is Laravel's `403 {"message": "This action is unauthorized."}`, even when fields are missing.

## Empty lists answer 404

Three list routes answer `404` with an empty JSON object `{}` when there is nothing to list (`ApiResponse::noContentResponse`): `GET /api/conversations`, `GET /api/accounts/{type}/{id}/notifications/latest` and `GET /api/dashboard/contact-messages`. Treat that `404` as an empty list, not as an error. `GET /api/accounts/{type}/{id}/notifications` answers `200` with `"data": []` instead. The `404` for an empty list may change to `200` after the owner decides.

## The message object

Chat messages read from the database come with these columns (`messages` table). `GET /api/conversations/{conversation}` and `GET /api/conversations/{conversation}/messages` return them in this shape:

```json
{
  "id": 311,
  "message": "Is Thursday at 4 pm still free?",
  "message_type": "text",
  "is_read": true,
  "attachment": null,
  "conversation_id": 15,
  "sender_type": "user",
  "sender_id": 42,
  "receiver_type": "organization",
  "receiver_id": 7,
  "created_at": "2026-12-23T09:12:40.000000Z",
  "updated_at": "2026-12-23T09:30:02.000000Z"
}
```

- `message_type` is `text`, `pdf`, `image` or `audio`. `message` can be `null` (a message with only an attachment).
- `is_read` is `true` or `false`. `id`, `conversation_id`, `sender_id` and `receiver_id` are numbers.
- `attachment` is a full URL, `{APP_URL}/attachments/messages/{file name}_{unique id}.{extension}`, or `null`.
- `sender_type` and `receiver_type` are `user` or `organization`.

---

## Conversations

A conversation has exactly two participants. Starting one between the same two accounts again returns the existing one.

### GET /api/conversations

Lists the caller's conversations.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `participant_id` | integer | optional | Admin only: list another account's conversations. Defaults to the caller |
| `participant_type` | string | optional, `user` or `organization` | Admin only, with `participant_id`. Defaults to the caller's type |

```http
GET /api/conversations
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

An admin listing the conversations of organization 7:

```http
GET /api/conversations?participant_id=7&participant_type=organization
Accept: application/json
Authorization: Bearer <admin token>
```

#### 200 OK

```json
{
  "data": [
    {
      "id": 15,
      "participant": {
        "id": 7,
        "type": "organization",
        "name": "Al Noor Clinic",
        "image": "https://api.example.com/images/organizations/al-noor_6761c0d2a9b1e.png"
      },
      "last_message": {
        "id": 312,
        "message": "Yes, Thursday at 4 pm works.",
        "message_type": "text",
        "attachment": null,
        "sender_id": 7,
        "sender_type": "organization",
        "created_at": "2026-12-23T09:20:11.000000Z"
      },
      "unread_count": 1,
      "updated_at": "2026-12-23T09:20:11.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

- `participant` is the other side. For an organization, `name` is its `title` and `image` its `logo`. `image` can be `null`. `name` and `image` are left out when that account no longer exists.
- `last_message` is `null` for a conversation with no messages.
- `unread_count` counts messages the other side sent that the caller has not read.
- Not paginated: every conversation comes back.
- An admin can list another account's conversations but not open them: the other conversation routes answer `404` to anyone who is not a participant, admins included.
- The list is sorted by the conversation's `updated_at`, newest first. Sending a message sets `updated_at` to that time, so this is latest-activity order; a conversation with no messages keeps the time it was started. Deleting a message does not change it.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | The account has no conversations |
| 403 | `{"message": "You can only list your own conversations."}` | A non-admin sent another account's `participant_id` or `participant_type` |
| 422 | `{"message": "Invalid participant_type"}` | An admin sent a `participant_type` other than `user` or `organization` |

### POST /api/conversations

Starts a conversation, or returns the existing one between the same two accounts (in either order). The caller must be one of the two participants.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `participant_one_id` | integer | required, must exist in `users` or `organizations` (by `participant_one_type`) | |
| `participant_one_type` | string | required, `user` or `organization` | |
| `participant_two_id` | integer | required, must exist in `users` or `organizations` (by `participant_two_type`) | |
| `participant_two_type` | string | required, `user` or `organization` | |

Put the caller in one slot and the other account in the other.

```http
POST /api/conversations
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "participant_one_type": "user",
  "participant_one_id": 42,
  "participant_two_type": "organization",
  "participant_two_id": 7
}
```

#### 201 Created, new conversation

```json
{
  "data": {
    "participant_one_id": 42,
    "participant_one_type": "App\\Models\\User",
    "participant_two_id": 7,
    "participant_two_type": "App\\Models\\Organization",
    "updated_at": "2026-12-23T09:05:00.000000Z",
    "created_at": "2026-12-23T09:05:00.000000Z",
    "id": 15,
    "participant_one": {
      "id": 42,
      "name": "Mariam Al Hinai",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "account_type": "user"
    },
    "participant_two": {
      "id": 7,
      "title": "Al Noor Clinic",
      "image": "https://api.example.com/images/organizations/al-noor-cover_6761c0d2a7f03.jpg",
      "logo": "https://api.example.com/images/organizations/al-noor_6761c0d2a9b1e.png",
      "account_type": "organization"
    }
  },
  "message": "Conversation created successfully."
}
```

#### 201 Created, existing conversation

The status is `201` here too. The message differs, and the body also has `deleted_by` (always `null` for now) and `messages`: the newest 50 messages, oldest first, in [the message object](#the-message-object) shape.

```json
{
  "data": {
    "id": 15,
    "deleted_by": null,
    "participant_one_type": "App\\Models\\User",
    "participant_one_id": 42,
    "participant_two_type": "App\\Models\\Organization",
    "participant_two_id": 7,
    "created_at": "2026-12-20T14:02:33.000000Z",
    "updated_at": "2026-12-20T14:02:33.000000Z",
    "participant_one": {
      "id": 42,
      "name": "Mariam Al Hinai",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "account_type": "user"
    },
    "participant_two": {
      "id": 7,
      "title": "Al Noor Clinic",
      "image": "https://api.example.com/images/organizations/al-noor-cover_6761c0d2a7f03.jpg",
      "logo": "https://api.example.com/images/organizations/al-noor_6761c0d2a9b1e.png",
      "account_type": "organization"
    },
    "messages": [
      {
        "id": 311,
        "message": "Is Thursday at 4 pm still free?",
        "message_type": "text",
        "is_read": true,
        "attachment": null,
        "conversation_id": 15,
        "sender_type": "user",
        "sender_id": 42,
        "receiver_type": "organization",
        "receiver_id": 7,
        "created_at": "2026-12-23T09:12:40.000000Z",
        "updated_at": "2026-12-23T09:30:02.000000Z"
      }
    ]
  },
  "message": "Conversation already exists."
}
```

- `participant_one` and `participant_two` hold only public fields: `id` and `account_type`, with `name` and `image` for a user or `title`, `image` and `logo` for an organization. An organization's `image` is its cover picture; show `logo` as its avatar. All three pictures can be `null`.
- `participant_one_type` and `participant_two_type` hold PHP class names for conversations started through this route, not `user` / `organization` (older rows may hold the short names). Use only `data.id` from this answer and load the screen with `GET /api/conversations/{conversation}`.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | The caller is in neither slot, or the type/id fields are missing |
| 422 | `{"errors": {"participant_two_id": "The selected participant two id is invalid."}}` | An id does not exist for its type, or another rule failed |
| 422 | `{"errors": {"participants": "Participants must be different."}}` | Both slots are the same account |

### GET /api/conversations/{conversation}

The chat screen: the other participant, who has blocked whom, and the newest 50 messages.

```http
GET /api/conversations/15
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

#### 200 OK

```json
{
  "data": {
    "id": 15,
    "participant": {
      "id": 7,
      "title": "Al Noor Clinic",
      "logo": "https://api.example.com/images/organizations/al-noor_6761c0d2a9b1e.png",
      "is_signed": 1,
      "is_online": true,
      "last_seen_at": "2026-12-23T09:18:44.000000Z"
    },
    "blocked": {
      "by_me": false,
      "by_other": false
    },
    "messages": [
      {
        "id": 311,
        "message": "Is Thursday at 4 pm still free?",
        "message_type": "text",
        "is_read": true,
        "attachment": null,
        "conversation_id": 15,
        "sender_type": "user",
        "sender_id": 42,
        "receiver_type": "organization",
        "receiver_id": 7,
        "created_at": "2026-12-23T09:12:40.000000Z",
        "updated_at": "2026-12-23T09:30:02.000000Z"
      },
      {
        "id": 312,
        "message": "Yes, Thursday at 4 pm works.",
        "message_type": "text",
        "is_read": false,
        "attachment": null,
        "conversation_id": 15,
        "sender_type": "organization",
        "sender_id": 7,
        "receiver_type": "user",
        "receiver_id": 42,
        "created_at": "2026-12-23T09:20:11.000000Z",
        "updated_at": "2026-12-23T09:20:11.000000Z"
      }
    ],
    "has_more_messages": false
  },
  "message": "Data Founded Successfully"
}
```

- `participant` is the other side, or `null` when that account no longer exists. A user comes as `id`, `name`, `image`; an organization as `id`, `title`, `logo`. Both have `is_signed` (`0` or `1`), `is_online` and `last_seen_at` (or `null`).
- `is_online` is `true` when the account was seen in the last 5 minutes (`ConversationService::ONLINE_MINUTES`). It is computed when you load this route; there is no live presence event.
- `blocked.by_me` and `blocked.by_other` say who has blocked. While either is `true`, sending answers `403`.
- `messages` are the newest 50, oldest first. When `has_more_messages` is `true`, load older ones with the next route.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "This conversation does not exist."}` | The caller is not a participant, an admin included. The message follows `Accept-Language` on every route that gives it |
| 404 | `{"message": "No query results for model [App\\Models\\Conversation] 999"}` | No conversation with that id |

### GET /api/conversations/{conversation}/messages

Older messages, for scrolling up.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `before_id` | integer | optional, min 1 | Returns messages older than this id. Leave it out for the newest |
| `limit` | integer | optional, 1 to 100 | Defaults to 50 |

Pass the `id` of the oldest message you already show as `before_id`.

```http
GET /api/conversations/15/messages?before_id=311&limit=50
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

#### 200 OK

```json
{
  "data": [
    {
      "id": 290,
      "message": null,
      "message_type": "pdf",
      "is_read": true,
      "attachment": "https://api.example.com/attachments/messages/lab-results_6768f0a1b2c3d.pdf",
      "conversation_id": 15,
      "sender_type": "user",
      "sender_id": 42,
      "receiver_type": "organization",
      "receiver_id": 7,
      "created_at": "2026-12-21T16:40:05.000000Z",
      "updated_at": "2026-12-21T16:41:30.000000Z"
    }
  ],
  "has_more": true
}
```

Oldest first. `has_more` says whether older messages remain. There is no `message` key in this answer. With nothing older, the answer is `200` with `{"data": [], "has_more": false}`.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "This conversation does not exist."}` | The caller is not a participant |
| 404 | `{"message": "No query results for model [App\\Models\\Conversation] 999"}` | No conversation with that id |
| 422 | `{"errors": {"limit": "The limit may not be greater than 100."}}` | `limit` over 100 |
| 422 | `{"errors": {"before_id": "The before id must be an integer."}}` | `before_id` is not a whole number |

### PUT /api/conversations/active and DELETE /api/conversations/active

Tells the API which conversation the caller has open. While a conversation is open, new messages in it do not send the caller an `UnreadMessageUpdated` event (see [Realtime](#realtime)). The mark lasts 30 minutes (`ConversationService::setActive`); one account has one open conversation at a time.

PUT body:

| Field | Type | Rules |
| --- | --- | --- |
| `conversation_id` | integer | required, must exist in `conversations` |

```http
PUT /api/conversations/active
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "conversation_id": 15 }
```

PUT 200 OK:

```json
{
  "message": "Conversation marked as active",
  "participant": { "id": 42, "type": "user" },
  "conversation_id": 15
}
```

`conversation_id` comes back as you sent it, so send a number.

DELETE takes no body:

```http
DELETE /api/conversations/active
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

DELETE 200 OK, also when nothing was marked as open:

```json
{
  "message": "Active conversation cleared",
  "participant": { "id": 42, "type": "user" }
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"conversation_id": "The selected conversation id is invalid."}}` | PUT with a missing or unknown id |
| 404 | `{"message": "This conversation does not exist."}` | PUT for a conversation the caller is not part of |

### POST /api/conversations/{conversation}/block and DELETE /api/conversations/{conversation}/block

Block or unblock the other side of the conversation. Users and organizations can both block.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `blocked_user` | integer | optional, integer | When sent, it must be the other participant's id. The other participant is blocked either way |

```http
POST /api/conversations/15/block
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

With the optional check that you are blocking the right account:

```http
POST /api/conversations/15/block
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "blocked_user": 7 }
```

POST 200 OK:

```json
{ "data": "User has been blocked successfully", "message": "Data Founded Successfully" }
```

```http
DELETE /api/conversations/15/block
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

DELETE 200 OK:

```json
{ "data": "User has been unblocked successfully", "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "This conversation does not exist."}` | The caller is not a participant |
| 404 | `{"message": "No query results for model [App\\Models\\Conversation] 999"}` | No conversation with that id |
| 422 | `{"message": "blocked_user must be the other participant of this conversation."}` | `blocked_user` is someone else |
| 422 | `{"errors": {"blocked_user": "The blocked user must be an integer."}}` | `blocked_user` is not an integer |
| 400 | `{"message": "User is already blocked"}` | POST when the caller has already blocked |
| 404 | `{"message": "No block record found"}` | DELETE when the caller has not blocked |

- A block by either side stops messages both ways: `POST /api/messages` answers `403 {"message": "This conversation is blocked."}` for both participants.
- DELETE lifts only the caller's own block. When both sides blocked, the conversation stays blocked until both unblock.
- A blocked conversation also stops non-admin notifications between the two accounts (see [POST /api/notifications](#post-apinotifications)).

---

## Messages

### POST /api/messages

Sends a message in a conversation the caller is part of. The receiver is always the other participant; any `sender_*` or `receiver_*` fields in the request are ignored.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `conversation_id` | integer | required, must exist in `conversations` | |
| `message` | string | optional, nullable | No length rule, but the column holds 65,535 bytes (about 32,000 Arabic letters); a longer text answers `500`. Long texts also miss the live events, see [Long messages](#long-messages-are-not-pushed-live) |
| `message_type` | string | required, one of `text`, `pdf`, `image`, `audio` | Not checked against the file |
| `attachment` | file | optional, mimes `jpg`, `jpeg`, `png`, `mp3`, `webm`, `pdf`, `docx`, max 21960 KB | Send as `multipart/form-data`. The server's own upload limit can be far lower, see the errors below |

Nothing requires `message` or `attachment`, so check in the frontend that at least one is there. Pick `message_type` from the file: `image` for jpg/jpeg/png, `audio` for mp3/webm, `pdf` for pdf. There is no type for docx.

Text message:

```http
POST /api/messages
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "conversation_id": 15,
  "message": "Is Thursday at 4 pm still free?",
  "message_type": "text"
}
```

With an attachment:

```http
POST /api/messages
Accept: application/json
Content-Type: multipart/form-data; boundary=----aram
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

conversation_id=15
message_type=pdf
attachment=@lab-results.pdf
```

#### 201 Created

```json
{
  "message": "Message sent successfully",
  "data": {
    "conversation_id": 15,
    "message": "Is Thursday at 4 pm still free?",
    "message_type": "text",
    "sender_id": 42,
    "sender_type": "user",
    "receiver_id": 7,
    "receiver_type": "organization",
    "updated_at": "2026-12-23T09:12:40.000000Z",
    "created_at": "2026-12-23T09:12:40.000000Z",
    "id": 311
  }
}
```

With an attachment, the answer to the second request above:

```json
{
  "message": "Message sent successfully",
  "data": {
    "conversation_id": 15,
    "message_type": "pdf",
    "sender_id": 42,
    "sender_type": "user",
    "receiver_id": 7,
    "receiver_type": "organization",
    "updated_at": "2026-12-23T09:14:05.000000Z",
    "created_at": "2026-12-23T09:14:05.000000Z",
    "id": 313,
    "attachment": "https://api.example.com/attachments/messages/lab-results_676929cd1f0a4.pdf"
  }
}
```

- The saved model is returned as built, so `is_read` is missing (it is `0` in the database), `message` is missing when you did not send it, and `attachment` is present only when a file was sent.
- Ids are numbers, also when the request was `multipart/form-data`.
- The file name in `attachment` keeps only `A-Z`, `a-z`, `0-9`, `_` and `-` of the original, cut at 80 characters; every other character becomes `_`, so an Arabic file name is lost. To show the original name, send it as the `message` text.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"attachment": "The attachment must be a file of type: jpg, jpeg, png, mp3, webm, pdf, docx."}}` | A rule failed |
| 422 | `{"errors": {"attachment": "The attachment may not be greater than 21960 kilobytes."}}` | File too large |
| 422 | `{"errors": {"attachment": "The attachment failed to upload."}}` | The file is over the server's own PHP upload limit. The `Dockerfile` sets no `upload_max_filesize`, so PHP's default of 2 MB applies there |
| 413 | A message only, no `errors` | The whole request is over PHP's `post_max_size`, 8 MB by default and also not set in the `Dockerfile` |
| 422 | `{"errors": {"message_type": "The selected message type is invalid."}}` | `message_type` is not one of the four values |
| 422 | `{"errors": {"conversation_id": "The selected conversation id is invalid."}}` | No conversation with that id |
| 404 | `{"message": "This conversation does not exist."}` | The caller is not a participant |
| 403 | `{"message": "This conversation is blocked."}` | Either side has blocked |
| 500 | `{"message": "Something went wrong. Please try again later."}` | Saving the message or the file failed. When only the file failed, the message row is already saved without its attachment, so reload the conversation before offering "Send again" |

Side effects:

- The conversation's `updated_at` becomes the time of this message, which moves it to the top of `GET /api/conversations`.
- `MessageSent` goes out on `conversation.{conversation_id}` to both participants, the sender included.
- Unless the receiver has this conversation open (PUT `/api/conversations/active`), `UnreadMessageUpdated` goes out on the receiver's `account.{type}.{id}` channel with their unread count in this conversation.

### DELETE /api/messages/{message}

Deletes one of the caller's own messages and its attachment file. No body.

```http
DELETE /api/messages/311
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "message": "Message deleted successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "You can only delete your own messages."}` | The caller did not send it. Admins get this too |
| 404 | `{"message": "No query results for model [App\\Models\\Message] 999"}` | No message with that id |

No live event goes out. The other participant still sees the message until they reload the conversation.

### POST /api/conversations/{conversation}/read

Marks every unread message the other participant sent in this conversation as read. No body. Call it when the chat screen opens and when a new message arrives while it is open.

```http
POST /api/conversations/15/read
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "message": "All unread messages marked as read.", "updated_count": 3 }
```

When nothing was unread:

```json
{ "message": "No unread messages found.", "updated_count": 0 }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "This conversation does not exist."}` | The caller is not a participant |
| 404 | `{"message": "No query results for model [App\\Models\\Conversation] 999"}` | No conversation with that id |

No live event goes out, so the sender is not told live that the message was read.

---

## Notifications

### POST /api/notifications

Sends a notification to one account. The sender is always the caller.

| Field | Type | Rules |
| --- | --- | --- |
| `content` | string | required, max 500 |
| `recipient_id` | integer | required, must exist in `users` or `organizations` (by `recipient_type`) |
| `recipient_type` | string | required, `user` or `organization` |

An admin may notify any account. Anyone else may notify only an account they share an unblocked conversation with; otherwise the answer is `403`.

```http
POST /api/notifications
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "recipient_type": "organization",
  "recipient_id": 7,
  "content": "I sent the lab results in our chat."
}
```

#### 200 OK

```json
{
  "data": {
    "content": "I sent the lab results in our chat.",
    "recipient_id": 7,
    "recipient_type": "organization",
    "sender_id": 42,
    "sender_type": "user",
    "updated_at": "2026-12-23T09:25:00.000000Z",
    "created_at": "2026-12-23T09:25:00.000000Z",
    "id": 902
  },
  "message": "Data Founded Successfully"
}
```

`is_read` is missing from this answer; it is `false` in the database.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | Not an admin, and no unblocked conversation with the recipient (also when the recipient fields are missing) |
| 422 | `{"errors": {"content": "Notification content is required."}}` | A rule failed |
| 422 | `{"errors": {"recipient_id": "This recipient does not exist."}}` | An admin named an account that does not exist for `recipient_type` |
| 422 | `{"errors": {"content": "The content may not be greater than 500 characters."}}` | `content` over 500 characters |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 20 a minute from this account |
| 500 | `{"message": "Something went wrong. Please try again later."}` | Saving failed |

Every message in `errors` is one string in the language of `Accept-Language` (`ar` or `en`).

Side effect: `NotificationSent` goes out on `notifications.{recipient_type}.{recipient_id}`.

### POST /api/notifications/read-all

Marks all of the caller's notifications as read. No body.

```http
POST /api/notifications/read-all
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "data": "All notifications have been marked as read.", "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No unread notifications found."}` | Nothing was unread. Treat it as success |

There is no route to mark one notification as read.

### GET /api/accounts/{type}/{id}/notifications

An account's notifications, newest first, 30 a page. Only the account itself or an admin may read them. Pages with `?page=N`.

```http
GET /api/accounts/user/42/notifications?page=1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

#### 200 OK

```json
{
  "data": [
    {
      "id": 901,
      "content": "تم قبول الحجز الخاص بك.",
      "is_read": false,
      "sender_type": "organization",
      "sender_id": 7,
      "recipient_type": "user",
      "recipient_id": 42,
      "created_at": "2026-12-22T18:20:00.000000Z",
      "updated_at": "2026-12-22T18:20:00.000000Z",
      "sender": {
        "id": 7,
        "name": "Al Noor Clinic",
        "image": "https://api.example.com/images/organizations/al-noor_6761c0d2a9b1e.png"
      },
      "recipient": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
      }
    }
  ],
  "pagination": {
    "total": 31,
    "per_page": 30,
    "current_page": 1,
    "last_page": 2,
    "next_page_url": "https://api.example.com/api/accounts/user/42/notifications?page=2",
    "prev_page_url": null
  },
  "message": ""
}
```

- `sender` and `recipient` have only `id`, `name` and `image`, for both account types; for an organization, `name` is its `title` and `image` its `logo`. Either is `null` when that account no longer exists.
- `is_read` is `true` or `false`.
- Notifications the API writes itself (appointments, payments, service orders, family requests and the others) have Arabic `content`, whatever `Accept-Language` says. An organization's answer to a booking uses its own accept or reject message when it has one.
- An account with no notifications, or a page past the last one, gets `200` with `"data": []`.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "You do not have access to these notifications."}` | Another account's notifications, and the caller is not an admin |

### GET /api/accounts/{type}/{id}/notifications/latest

The ten newest notifications, for a header dropdown. Same access rule and item shape as the list above, without pagination.

```http
GET /api/accounts/user/42/notifications/latest
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

#### 200 OK

```json
{
  "data": [
    {
      "id": 901,
      "content": "تم قبول الحجز الخاص بك.",
      "is_read": false,
      "sender_type": "organization",
      "sender_id": 7,
      "recipient_type": "user",
      "recipient_id": 42,
      "created_at": "2026-12-22T18:20:00.000000Z",
      "updated_at": "2026-12-22T18:20:00.000000Z",
      "sender": {
        "id": 7,
        "name": "Al Noor Clinic",
        "image": "https://api.example.com/images/organizations/al-noor_6761c0d2a9b1e.png"
      },
      "recipient": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
      }
    }
  ],
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | No notifications. Show an empty dropdown |
| 403 | `{"message": "You do not have access to these notifications."}` | Another account's notifications, and the caller is not an admin |

The header badges start from `GET /api/auth/me` (Auth plan): `unread_notifications_count` for notifications and `unread_count` for chat messages.

---

## POST /api/contact-messages

The public contact form. No token.

| Field | Type | Rules |
| --- | --- | --- |
| `name` | string | optional, max 255 |
| `email` | string | required, email, max 255 |
| `phone_number` | string | required, max 20 |
| `subject` | string | optional, max 255 |
| `message` | string | required, max 5000 |

```http
POST /api/contact-messages
Accept: application/json
Content-Type: application/json
Accept-Language: en

{
  "name": "Salim Al Busaidi",
  "email": "salim.albusaidi@example.com",
  "phone_number": "96892345678",
  "subject": "Card renewal",
  "message": "My card expires next week. How do I renew it?"
}
```

### 201 Created

```json
{
  "data": {
    "name": "Salim Al Busaidi",
    "email": "salim.albusaidi@example.com",
    "phone_number": "96892345678",
    "subject": "Card renewal",
    "message": "My card expires next week. How do I renew it?",
    "updated_at": "2026-12-23T10:02:17.000000Z",
    "created_at": "2026-12-23T10:02:17.000000Z",
    "id": 58
  },
  "message": "Data Founded Successfully"
}
```

- The new message's `status` is `pending` in the database but is not in this answer.
- `name` and `subject` are missing from the answer when you did not send them.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"email": "The email must be a valid email address."}}` | A rule failed; every field that failed is in `errors` |
| 422 | `{"errors": {"phone_number": "The phone number must be a string."}}` | `phone_number` sent as a JSON number |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 3 a minute or 20 a day from this IP. The service page contact form (`POST /api/service-messages`, Services plan) counts toward the same limit |

---

## Realtime

New chat messages, unread counts and notifications are pushed over Laravel Reverb, a WebSocket server that speaks the Pusher protocol. The browser connects with `laravel-echo` and `pusher-js`, and signs each private channel at `POST /api/broadcasting/auth` with its Bearer token. Browsers only listen: client events (whispers such as "typing…") are refused (`config/reverb.php`, `accept_client_events_from` is `none`).

### Connection settings

The frontend needs four public values:

| Echo option | In production ([DEPLOYMENT.md](../DEPLOYMENT.md)) | Locally (`.env.example`) |
| --- | --- | --- |
| `key` | The backend's `REVERB_APP_KEY`. Public; never put `REVERB_APP_SECRET` in the frontend | The same |
| `wsHost` | The public WebSocket host, for example `ws.example.com` | `localhost` |
| `wsPort` / `wssPort` | `443` | `8080` |
| `forceTLS` | `true` | `false` |

In production, do not copy the backend's `REVERB_HOST`, `REVERB_PORT` and `REVERB_SCHEME`: there they are `reverb`, `8080` and `http`, the address the API uses inside Docker, which a browser cannot reach.

Keep the four values in frontend env vars, for example `NEXT_PUBLIC_REVERB_APP_KEY`, `NEXT_PUBLIC_REVERB_HOST`, `NEXT_PUBLIC_REVERB_PORT`, `NEXT_PUBLIC_REVERB_SCHEME`, and the API host in `NEXT_PUBLIC_API_URL`.

The frontend's host name must be listed in the backend's `REVERB_ALLOWED_ORIGINS`, and its origin in `CORS_ALLOWED_ORIGINS` (for the auth request); otherwise the socket or the auth call is refused.

```ts
// lib/echo.ts — create it in the browser only ('use client' + useEffect): pusher-js needs window.
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export function createEcho(token: string) {
  (window as any).Pusher = Pusher;

  return new Echo({
    broadcaster: 'reverb',
    key: process.env.NEXT_PUBLIC_REVERB_APP_KEY,
    wsHost: process.env.NEXT_PUBLIC_REVERB_HOST,
    wsPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 443),
    wssPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 443),
    forceTLS: (process.env.NEXT_PUBLIC_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: `${process.env.NEXT_PUBLIC_API_URL}/api/broadcasting/auth`,
    auth: { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } },
  });
}
```

Disconnect the instance (`echo.disconnect()`) on sign-out or account switch, and create a new one with the new token.

The API's CORS allows only the headers `Content-Type`, `X-Requested-With`, `Authorization`, `Accept`, `Accept-Language` and `Origin` (`config/cors.php`). Do not add others to API requests; for example, an `X-Socket-ID` header would fail the preflight.

### POST /api/broadcasting/auth

Called by Echo / pusher-js when you subscribe to a private channel; the frontend does not call it by hand. It runs behind `auth:sanctum` with the `api` middleware.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `channel_name` | string | required | The full name, with the `private-` prefix |
| `socket_id` | string | required | The id Reverb gave this connection, two numbers with a dot. pusher-js fills it in |

pusher-js sends the two fields as a form; the route takes JSON too:

```http
POST /api/broadcasting/auth
Accept: application/json
Content-Type: application/x-www-form-urlencoded
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

socket_id=1234.5678&channel_name=private-conversation.15
```

200 OK, the app key and a signature, which pusher-js passes on to Reverb:

```json
{ "auth": "your-reverb-app-key:d865572ee60fe330de90248f21d644cdbad02b413c0aa48488ff149ac4ea57fd" }
```

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | Token missing, expired or revoked: clear it and sign in again |
| 403 | `{"message": ""}` | The account may not join that channel: another account's id or type, a conversation it is not part of or that does not exist, a channel name not in the table below, or no `channel_name` |

Echo reports `401` and `403` through `.error(callback)` on the channel.

### Channels

Pass the name without the `private-` prefix to `echo.private(...)`; Echo adds it.

| Channel (Echo name) | Who may join (`routes/channels.php`) | Events |
| --- | --- | --- |
| `conversation.{conversationId}` | The two participants of that conversation | `MessageSent` |
| `account.{type}.{id}` | Only the account itself (`type` and `id` must match the token's account) | `UnreadMessageUpdated` |
| `notifications.{type}.{id}` | Only the account itself | `NotificationSent` |

Ids must be digits. An admin cannot join another account's channels. Join `account.*` and `notifications.*` once after sign-in, for the whole app; join `conversation.{id}` while a chat screen is open.

Every event sets a name with `broadcastAs()`, so Echo listeners need a leading dot: `.listen('.MessageSent', ...)`. With raw pusher-js, `bind('MessageSent', ...)` takes no dot.

```ts
const echo = createEcho(token);

echo.private(`account.${type}.${accountId}`)
  .listen('.UnreadMessageUpdated', (e) => updateUnreadBadge(e.conversation_id, e.unread_count));

echo.private(`notifications.${type}.${accountId}`)
  .listen('.NotificationSent', (e) => prependNotification(e));

const chat = echo.private(`conversation.${conversationId}`)
  .listen('.MessageSent', (e) => appendMessageOnce(e))
  .error((err) => console.warn('chat channel refused', err));

// On leaving the chat screen:
echo.leave(`conversation.${conversationId}`);
```

Events are queued on the `broadcasts` queue and sent after the database transaction commits, so they arrive shortly after the HTTP answer, not inside it. The payloads below show every key the event class sends.

There are only these three events. Nothing is sent live when a message is deleted or read, when a conversation is started, blocked or unblocked, when notifications are marked as read, or when a contact message comes in.

#### Long messages are not pushed live

Reverb refuses an event whose request is over 10,000 bytes (`max_request_size` in `config/reverb.php`). The message is still saved and the REST answers show it, but neither `MessageSent` nor `UnreadMessageUpdated` arrives. An Arabic letter takes about 7 bytes in that request, so by calculation the limit is near 1,300 Arabic letters or 9,000 Latin ones. Cap the message input at 1,000 characters, and reload the open conversation when the tab regains focus or the socket reconnects. The admin bulk notification has the same limit.

### Event: MessageSent

Channel `private-conversation.{conversation_id}`. Sent for every new message, to both participants, the sender included: skip a message whose `id` you already show.

```json
{
  "id": 312,
  "conversation_id": 15,
  "sender_id": 7,
  "sender_type": "organization",
  "receiver_id": 42,
  "message": "Yes, Thursday at 4 pm works.",
  "message_type": "text",
  "is_read": false,
  "attachment": null,
  "created_at": "2026-12-23T09:20:11.000000Z"
}
```

- `is_read` is always `false`, and ids are numbers, as in the REST answers.
- There is no `receiver_type` and no `updated_at`.
- `attachment` is the file's full URL, or `null`. `message` is `null` for a message with only an attachment.

### Event: UnreadMessageUpdated

Channel `private-account.{receiver_type}.{receiver_id}`. Sent to the receiver of a new message, unless the receiver has that conversation marked as open.

```json
{
  "conversation_id": 15,
  "unread_count": 2,
  "message": {
    "id": 312,
    "conversation_id": 15,
    "sender_id": 7,
    "sender_type": "organization",
    "message": "Yes, Thursday at 4 pm works.",
    "is_read": false,
    "attachment": null,
    "created_at": "2026-12-23T09:20:11.000000Z"
  }
}
```

- `unread_count` is the receiver's unread count in this one conversation, not the total. Replace that conversation's `unread_count` in the list with it, and recount the total badge from the list.
- `message.created_at` is ISO 8601 in UTC, like every other date in this domain.
- `message` has no `message_type`.

### Event: NotificationSent

Channel `private-notifications.{recipient_type}.{recipient_id}`. Sent for every saved notification, from `POST /api/notifications`, the admin bulk send, and the other domains that notify accounts (appointments, payments, service orders and their tracking, service page contact messages, family requests, expired subscriptions).

```json
{
  "content": "تم قبول الحجز الخاص بك.",
  "recipient_id": 42,
  "recipient_type": "user",
  "sender_id": 7,
  "sender_type": "organization",
  "sender": {
    "id": 7,
    "title": "Al Noor Clinic",
    "image": "https://api.example.com/images/organizations/al-noor-cover_6761c0d2a7f03.jpg",
    "logo": "https://api.example.com/images/organizations/al-noor_6761c0d2a9b1e.png",
    "account_type": "organization"
  },
  "created_at": "2026-12-22T18:20:00.000000Z",
  "is_read": false
}
```

- There is no notification `id`. To show it with its id, refetch `/notifications/latest`, or add it to the list as is and reload later.
- `sender` holds public fields only, out of `id`, `name`, `image`, `title`, `logo` and `account_type`; an email, phone, birth date or location never comes. From `POST /api/notifications` and the bulk send it has `id`, `name`, `image` and `account_type` for both account types (for an organization, `name` is its title and `image` its logo). From the other domains a user has `name` and `image`, an organization `title`, `image` (its cover picture) and `logo`, as in the example, and `account_type` can be missing. `sender` can be `null`. Read `sender?.name ?? sender?.title` for the name and `sender?.logo ?? sender?.image` for the avatar, `logo` first, or an organization shows its cover picture.

The same event from `POST /api/notifications`, sent by a user:

```json
{
  "content": "I sent the lab results in our chat.",
  "recipient_id": 7,
  "recipient_type": "organization",
  "sender_id": 42,
  "sender_type": "user",
  "sender": {
    "id": 42,
    "name": "Mariam Al Hinai",
    "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
    "account_type": "user"
  },
  "created_at": "2026-12-23T09:25:00.000000Z",
  "is_read": false
}
```

---

## Admin: dashboard routes

These routes live under `/api/dashboard/...` and need an admin token (see [conventions.md](conventions.md#access-levels-used-in-the-plans)).

### POST /api/dashboard/notifications/bulk

Sends the same notification to many accounts of one type.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `recipient_type` | string | required, `user` or `organization` | Type of every recipient |
| `user_ids` | array of integers | required, at least 1 item; every id must exist in `users` or `organizations` (by `recipient_type`) | |
| `content` | string | required | No length rule. The column holds 65,535 bytes; a longer text answers `500`. Keep it under 1,000 characters so that it also goes out [live](#long-messages-are-not-pushed-live) |
| `sender_id` | integer | required with `sender_type` | The account shown as sender. Leave both out for the admin |
| `sender_type` | string | required with `sender_id`, `user` or `organization` | |

```http
POST /api/dashboard/notifications/bulk
Accept: application/json
Content-Type: application/json
Authorization: Bearer <admin token>

{
  "recipient_type": "user",
  "user_ids": [42, 43],
  "content": "The clinic directory now lists weekend opening hours."
}
```

With another account as the sender, here organization 7:

```http
POST /api/dashboard/notifications/bulk
Accept: application/json
Content-Type: application/json
Authorization: Bearer <admin token>

{
  "recipient_type": "user",
  "user_ids": [42, 43],
  "content": "We are open on Saturdays from this week.",
  "sender_type": "organization",
  "sender_id": 7
}
```

#### 200 OK

One notification per account in `user_ids`, a repeated id included once. The answer to the first request, sent by admin 1:

```json
{
  "data": [
    {
      "recipient_id": 42,
      "recipient_type": "user",
      "content": "The clinic directory now lists weekend opening hours.",
      "sender_id": 1,
      "sender_type": "user",
      "is_read": false,
      "updated_at": "2026-12-23T11:00:00.000000Z",
      "created_at": "2026-12-23T11:00:00.000000Z",
      "id": 903
    },
    {
      "recipient_id": 43,
      "recipient_type": "user",
      "content": "The clinic directory now lists weekend opening hours.",
      "sender_id": 1,
      "sender_type": "user",
      "is_read": false,
      "updated_at": "2026-12-23T11:00:00.000000Z",
      "created_at": "2026-12-23T11:00:00.000000Z",
      "id": 904
    }
  ],
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"user_ids": "The user ids field is required."}}` | `user_ids` missing or empty |
| 422 | `{"errors": {"user_ids": "One or more recipients do not exist."}}` | An id does not exist for `recipient_type`; nothing is saved |
| 422 | `{"errors": {"sender_type": "The sender type field is required when sender id is present."}}` | `sender_id` without `sender_type` |
| 422 | `{"errors": {"sender_id": "The sender id field is required when sender type is present."}}` | `sender_type` without `sender_id` |
| 404 | `{"message": "Sender not found."}` | The named sender does not exist |
| 500 | `{"message": "Something went wrong. Please try again later."}` | Saving failed |

Side effect: one `NotificationSent` per recipient.

### Contact messages

#### GET /api/dashboard/contact-messages

Newest first, 30 a page, `?page=N`.

```http
GET /api/dashboard/contact-messages?page=1
Accept: application/json
Authorization: Bearer <admin token>
```

200 OK. `name` and `subject` are `null` when the sender left them out.

```json
{
  "data": [
    {
      "id": 58,
      "name": "Salim Al Busaidi",
      "email": "salim.albusaidi@example.com",
      "phone_number": "96892345678",
      "subject": "Card renewal",
      "message": "My card expires next week. How do I renew it?",
      "status": "pending",
      "created_at": "2026-12-23T10:02:17.000000Z",
      "updated_at": "2026-12-23T10:02:17.000000Z"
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

`404 {}` when there are no contact messages (also for a page past the last one).

#### GET /api/dashboard/contact-messages/{contactMessage}

```http
GET /api/dashboard/contact-messages/58
Accept: application/json
Authorization: Bearer <admin token>
```

200 OK:

```json
{
  "data": {
    "id": 58,
    "name": "Salim Al Busaidi",
    "email": "salim.albusaidi@example.com",
    "phone_number": "96892345678",
    "subject": "Card renewal",
    "message": "My card expires next week. How do I renew it?",
    "status": "pending",
    "created_at": "2026-12-23T10:02:17.000000Z",
    "updated_at": "2026-12-23T10:02:17.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\ContactMessage] 999"}` | No contact message with that id |

#### PUT /api/dashboard/contact-messages/{contactMessage}

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, one of `pending`, `under_review`, `resolved` |

```http
PUT /api/dashboard/contact-messages/58
Accept: application/json
Content-Type: application/json
Authorization: Bearer <admin token>

{ "status": "under_review" }
```

200 OK with the updated row:

```json
{
  "data": {
    "id": 58,
    "name": "Salim Al Busaidi",
    "email": "salim.albusaidi@example.com",
    "phone_number": "96892345678",
    "subject": "Card renewal",
    "message": "My card expires next week. How do I renew it?",
    "status": "under_review",
    "created_at": "2026-12-23T10:02:17.000000Z",
    "updated_at": "2026-12-23T11:40:52.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"status": "The selected status is invalid."}}` | Another value |
| 422 | `{"errors": {"status": "The status field is required."}}` | No `status` |
| 404 | `{"message": "No query results for model [App\\Models\\ContactMessage] 999"}` | No contact message with that id |

#### DELETE /api/dashboard/contact-messages/{contactMessage}

```http
DELETE /api/dashboard/contact-messages/58
Accept: application/json
Authorization: Bearer <admin token>
```

200 OK with the deleted row:

```json
{
  "data": {
    "id": 58,
    "name": "Salim Al Busaidi",
    "email": "salim.albusaidi@example.com",
    "phone_number": "96892345678",
    "subject": "Card renewal",
    "message": "My card expires next week. How do I renew it?",
    "status": "under_review",
    "created_at": "2026-12-23T10:02:17.000000Z",
    "updated_at": "2026-12-23T11:40:52.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\ContactMessage] 999"}` | No contact message with that id |

### POST /api/dashboard/sms

Sends a text message through the SMS gateway (`SMSService`, settings `ISMARTSMS_*` on the server).

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `message` | string | required, max 918 | |
| `numbers` | array of strings | required; each item a string of digits only | Send `"96890000000"`, not a number and not `+968...` |
| `lang` | integer | optional, `0` or `64` | `0` English (default), `64` Arabic |
| `schedule` | string | optional, format `m/d/Y H:i:s` | Send later, for example `12/24/2026 09:00:00`. Leave out to send now |
| `referenceIds` | string | optional | Passed to the gateway as is |

```http
POST /api/dashboard/sms
Accept: application/json
Content-Type: application/json
Authorization: Bearer <admin token>

{
  "message": "مرحبا، تم تأكيد موعدك يوم الخميس الساعة 4 مساء.",
  "numbers": ["96891234567", "96892345678"],
  "lang": 64
}
```

An English message to send later:

```http
POST /api/dashboard/sms
Accept: application/json
Content-Type: application/json
Authorization: Bearer <admin token>

{
  "message": "Your appointment is tomorrow at 4 pm.",
  "numbers": ["96891234567"],
  "lang": 0,
  "schedule": "12/24/2026 09:00:00"
}
```

200 OK, with a made-up `return_code`:

```json
{ "status": "success", "return_code": "1" }
```

`200` comes only when the gateway answered with a 2xx status. That alone does not prove that the message was delivered: `return_code` is the gateway's response body as a string, and its codes are the gateway's own, so show it to the admin.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"numbers.0": "The numbers.0 format is invalid."}}` | A number with other characters. The key holds the position in `numbers` |
| 422 | `{"errors": {"numbers.0": "The numbers.0 must be a string."}}` | A number sent as a JSON number |
| 422 | `{"errors": {"schedule": "The schedule does not match the format m/d/Y H:i:s."}}` | Another date format |
| 502 | `{"status": "error", "message": "The SMS could not be sent. Please try again later."}` | The gateway can't be reached or answers with an error status. The message follows `Accept-Language` |

## Internal: POST /api/internal/send-sms

Same fields and answers as `POST /api/dashboard/sms`, for other servers. It is authorised by the `x-api-key` header, which must equal the backend's `SMS_API_KEY`, and takes no Bearer token. It has no rate limit. The browser never calls it and the frontend never holds that key.

```http
POST /api/internal/send-sms
Accept: application/json
Content-Type: application/json
x-api-key: YOUR_SMS_API_KEY

{
  "message": "Your appointment is tomorrow at 4 pm.",
  "numbers": ["96891234567"]
}
```

200 OK:

```json
{ "status": "success", "return_code": "1" }
```

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthorized"}` | `x-api-key` missing or wrong, or no `SMS_API_KEY` set on the server |
| 422, 502 | As for `POST /api/dashboard/sms` | |

---

## Frontend notes

- Read 422 errors as `errors[field]`, always one string in this domain.
- A conversation the caller is not part of answers `404 {"message": "This conversation does not exist."}` on every route that names it, so it looks like one that does not exist. Sending in a blocked conversation answers `403`.
- Treat `404 {}` from `GET /api/conversations`, `/notifications/latest` and `/api/dashboard/contact-messages`, and `404` from `POST /api/notifications/read-all`, as "nothing there", not as errors.
- Chat screen flow: `GET /api/conversations/{id}`, then `POST /api/conversations/{id}/read`, `PUT /api/conversations/active`, and subscribe to `conversation.{id}`. On leaving (route change, unmount, tab hidden): `DELETE /api/conversations/active` and `echo.leave(...)`. The open mark expires after 30 minutes, so send the PUT again when the tab regains focus.
- When a `MessageSent` arrives from the other side while the chat is open, append it and call `POST /api/conversations/{id}/read`. The sender also gets its own message on the channel: add the message once, by `id`, whether it came from the POST answer or the event.
- Deleting a message and reading messages send no live event. The other side sees the change only after reloading.
- When `blocked.by_me` or `blocked.by_other` is `true`, disable the message input and show who blocked. Offer "Unblock" only when `blocked.by_me` is `true`.
- `GET /api/conversations` and the notification lists use `name` and `image` for both account types; `GET /api/conversations/{id}`, `POST /api/conversations` and `NotificationSent` from other domains use `name` and `image` for a user but `title` and `logo` for an organization. In the last two an organization also has `image`, its cover picture, so pick `logo` before `image` for an avatar.
- The conversation list comes in latest-activity order; keep the API's order. Move a conversation to the top when a message is sent or arrives in it.
- Dates are ISO 8601 in UTC, in REST answers and events.
- `is_read` of messages and notifications is `true` or `false`, and their ids are numbers, in REST answers and events.
- Use `type` and `id` from the sign-in answer for the account and notifications channels and the `/api/accounts/{type}/{id}/...` routes.
- `GET /api/contact-messages` is a deprecated admin alias; the current public form route is `POST /api/contact-messages`. Do not call the other deprecated aliases either: `/api/add-contact-message`, `/api/notifications/{id}/{type}`, `/api/last-ten-notifications/{id}/{type}`, `/api/make-notifications-readed/{id}`, `/api/start-conversation`, `/api/conversation/show`, `/api/active-conversation`, `/api/clear-active-conversation`, `/api/user/{id}/conversations`, `DELETE /api/conversations/{conversation}/unblock`, `/api/send-message`, `/api/conversation/mark-as-read`, `/api/send-multiple-notification`, `/api/contact-message/{contactMessage}`, `/api/update-contact-message/{contactMessage}`.

## Checklist for the frontend agent

- [ ] Echo client from `NEXT_PUBLIC_REVERB_*` env, created in the browser only, with the Bearer token on `/api/broadcasting/auth`; recreated on sign-in and disconnected on sign-out
- [ ] App-wide listeners after sign-in: `.UnreadMessageUpdated` on `account.{type}.{id}` and `.NotificationSent` on `notifications.{type}.{id}`
- [ ] Conversation list: `GET /api/conversations`, 404 as empty, in the API's order (latest activity first), per-conversation unread badges updated from `UnreadMessageUpdated`
- [ ] "Message" button on a profile that calls `POST /api/conversations` with the caller and the other account, then opens `data.id`
- [ ] Chat screen: load, mark read, mark active, listen to `.MessageSent` with de-duplication by `id`, clear active and leave on exit
- [ ] Scroll-up history with `GET /api/conversations/{id}/messages?before_id=...` until `has_more` is `false`
- [ ] Composer: text, or a file as `multipart/form-data` (jpg, jpeg, png, mp3, webm, pdf, docx up to 21960 KB, or the server's lower PHP limit) with a matching `message_type`; text capped at 1,000 characters; shows 403, 404, 413 and 422 messages
- [ ] Attachments shown by type: image preview, audio player, PDF/document link
- [ ] Delete own message (`DELETE /api/messages/{id}`) and remove it locally
- [ ] Block and unblock from the chat header, with the input disabled while blocked
- [ ] Notifications dropdown from `/notifications/latest` (404 as empty), full page from `/notifications` with pagination, "Mark all as read" with 404 as success, live prepend from `.NotificationSent`
- [ ] Public contact form with field errors and the 429 wait
- [ ] Admin: contact messages list, detail, status change, delete
- [ ] Admin: bulk notification form (recipient type, ids, content)
- [ ] Admin: SMS form (digits-only numbers, language, optional schedule in `m/d/Y H:i:s`), with the `502` message when the gateway fails
