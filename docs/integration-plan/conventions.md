# API conventions for the frontend

These rules hold for every domain plan in this folder. Each plan only repeats them where an endpoint differs.

## Base URL and headers

- Every route in the plans is relative to the API host, for example `https://api.example.com`. All paths start with `/api/`.
- Send `Accept: application/json` on every request. API routes answer errors as JSON either way (`bootstrap/app.php`, `shouldRenderJsonWhen`), but the header keeps validation and 404 answers in JSON too.
- Send `Content-Type: application/json` for JSON bodies, or `multipart/form-data` when an endpoint takes files.
- `Accept-Language: ar` or `Accept-Language: en` picks the language of messages and translated fields (`App\Http\Middleware\SetLocale`). Only the exact values `ar` and `en` work. Any other value, such as `en-US,en;q=0.9`, falls back to `APP_LOCALE`.

## Signing in and the token

- The API uses Laravel Sanctum personal access tokens only. There are no cookies, no session and no `/sanctum/csrf-cookie` call (`config/sanctum.php`, `'guard' => []`).
- After sign-in, send the token on every protected request:

  ```http
  Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
  ```

- Each token is one signed-in device. A token stops working after 30 days without use or 90 days in all, and an account keeps at most 10 devices: signing in on an 11th signs out the least recently used one (`config/auth.php`, `sessions`; the defaults can change through `AUTH_SESSION_*`).
- When a token is missing, expired or revoked, a protected route answers `401` with `{"message": "Unauthenticated."}`. Clear the stored token and send the person to sign in.
- Two kinds of account sign in through the same endpoint: a `user` and an `organization`. The sign-in answer says which in `type`. Some routes are for users only and answer `403` to an organization token (see below).

## Access levels used in the plans

| Label in the plans | Route middleware | What the frontend sees when it fails |
| --- | --- | --- |
| Public | none | — |
| Signed in | `auth:sanctum` | `401 {"message": "Unauthenticated."}` |
| User only | `auth:sanctum`, `user.account` | `403 {"message": "Only user accounts can use this."}` for an organization token |
| Admin | `auth:sanctum`, `checkAdmin` | `403 {"message": "Access denied. Admins only."}` for a non-admin |
| API key | `check.api.key` | `401 {"message": "Unauthorized"}` without the right `x-api-key` header. Server-to-server only, never from the browser. |

Admin means a user whose `role` is `admin` or `super_admin`; both have the same rights for now (`App\Support\Auth\AccountAccess::ADMIN_ROLES`). Admin routes live under `/api/dashboard/...` and share the `admin` rate limit of 300 requests a minute per admin (`throttle:admin`).

## Error shapes

The API answers errors in a few shapes. Each endpoint in the plans names the one it uses.

### 422 validation, from a `BaseFormRequest`

Many Form Requests extend `App\Http\Requests\BaseFormRequest`, which keeps the first message of each field and leaves out `message`:

```json
{
  "errors": {
    "email": "The email field is required.",
    "password": "The password field must be at least 8 characters."
  }
}
```

### 422 validation, Laravel's default

Form Requests that extend Laravel's `FormRequest` directly, and inline `$request->validate()` calls, answer with Laravel's default shape: a `message` plus a list of messages per field.

```json
{
  "message": "The email field is required. (and 1 more error)",
  "errors": {
    "email": ["The email field is required."],
    "password": ["The password field is required."]
  }
}
```

A frontend that reads both shapes can take `errors[field]` and use it as is when it is a string, or its first item when it is an array.

### Message-only errors

Controllers answer many business errors with a message only, in the request's language:

```json
{ "message": "Invalid credentials" }
```

### 404

A missing record in the URL (route model binding) answers `404` with Laravel's message, which names the model, for example `{"message": "No query results for model [App\\Models\\Article] 999"}`. Show your own "not found" text instead of this message. Some controllers answer `404` with `{"status": false, "message": "Resource not found"}` (`ApiResponse::notFoundResponse`).

### 404 for an empty list

Many list routes answer an empty result with `404` and an empty JSON body (`ApiResponse::noContentResponse()` sends `response()->json(null, 404)`), not `200` with an empty list. Treat that 404 as "nothing to show", not as an error. The owner may change this to `200` later, so handle both.

### 429 too many requests

A rate-limited route answers `429` with `{"message": "Too Many Attempts."}` and a `Retry-After` header in seconds. Wait that long before the next try. CORS exposes `Retry-After`, `Deprecation` and `Link` to the browser (`config/cors.php`, `exposed_headers`).

### 5xx

Server errors answer `{"message": "Something went wrong. Please try again later."}` when they go through `ApiResponse::errorResponse`, or Laravel's `{"message": "Server Error"}` otherwise. Neither carries details.

## Success shapes

There is no single envelope. The common ones are:

- `ApiResponse::successResponse`: `{"data": ..., "message": "Data Founded Successfully"}`. The message text varies.
- `ApiResponse::paginationResponse`:

  ```json
  {
    "data": [ ... ],
    "pagination": {
      "total": 57,
      "per_page": 12,
      "current_page": 2,
      "last_page": 5,
      "next_page_url": "https://api.example.com/api/articles?page=3",
      "prev_page_url": "https://api.example.com/api/articles?page=1"
    },
    "message": ""
  }
  ```

- A Laravel API Resource collection: `{"data": [ ... ]}`, or for a paginated collection `{"data": [...], "links": {...}, "meta": {...}}`.
- A raw Laravel paginator, returned as is: `{"current_page": 1, "data": [...], "first_page_url": ..., "last_page": ..., "per_page": ..., "total": ..., ...}`.

Each endpoint in the plans shows the shape it returns. Pages are chosen with `?page=N`, starting at 1.

The page links keep the request's other query parameters, so `next_page_url` is the next page of the same filtered list and can be called as it is.

## How search matches

Every text search compares through `App\Support\Helpers\TextNormalizer`, so the same rules hold in each domain:

- The term is found anywhere in the searched fields, in any letter case.
- أ, إ, آ and ا match each other. So do ى, ئ and ي, ؤ and و, and ة and ه: `عايله` finds `عائلة`.
- Tashkeel and the tatweel (ـ) don't count, in the term or in the stored text.
- `%` and `_` are looked for as they are.

## Deprecated URLs

The API still serves 283 old URLs as aliases of the current ones. An alias answers exactly like its successor and adds two headers:

```http
Deprecation: true
Link: </api/auth/login>; rel="successor-version"
```

Call only the current URLs in the plans. The aliases will be removed in one change once the frontend has moved (`App\Http\Middleware\DeprecatedRoute`, `docs/CLEANUP_PLAN.md`).

## Public response cache

Some public `GET` routes use `cache.public:{group},{seconds}` (`App\Http\Middleware\CachePublicResponse`). For a guest, the answer can come from a cache for up to the stated time; a signed-in request always gets fresh data. A query parameter that the route does not list, or a value longer than 40 characters, skips the cache. The plans mark these routes.

## Files

- Endpoints that take files expect `multipart/form-data`. Each plan lists the field names, types and size limits from the Form Request.
- Most image fields use one shared rule: jpg, jpeg, png or webp, up to 5 MB (`App\Support\Helpers\UploadRules::image()`). Documents take pdf, doc, docx, xls, xlsx or those image types up to 5 MB, and videos take mp4, webm or mov up to 40 MB, unless a plan gives a field its own limit. Each plan names the rule of every file field.
- On an update, an image field changes only with a new file. The saved URL sent back as text is ignored. On a create, text in an image field answers 422.
- The server takes 40 MB a file, 50 MB a request and 50 files a request (`docker/php/uploads.ini`, `docker/nginx/aram.conf`). A file over the limit answers 422 with `The image failed to upload.` (with the field's own name). A request over 50 MB answers `413`, from Nginx as HTML, so check the total size before sending; save a page with many large images in two steps.
- PHP only parses `multipart/form-data` bodies on `POST`. Where a plan's route is `PUT` or `PATCH` and you send files, send `POST` with a `_method=PUT` (or `PATCH`) field in the form data; Laravel treats it as that method.

## Realtime

Live chat and notifications go through Laravel Reverb (a Pusher-protocol WebSocket server). Private channels are signed at `POST /api/broadcasting/auth` with the Bearer token. The channels and events are in the Messaging plan.

## The API reference

The API also has generated reference docs at `/docs/api` (Scramble). Outside the local environment they show only when `scramble.public` is true (`config/scramble.php`, the `viewApiDocs` gate). Use them to check a single field; use these plans for the flow and the frontend notes.
