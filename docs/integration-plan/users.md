# Users: frontend integration plan

Sign-up, email verification, the user profile and its password check, the user lookup for organizations, family members, the to-do list, and the admin user screens.

- Routes: `routes/api/users.php`
- Controllers: `App\Http\Controllers\Users\UserController`, `EmailVerificationController`, `FamilyMemberController`, `TodoController`
- Requests: `app/Http/Requests/Users/`
- Resource: `App\Http\Resources\Users\PublicUserResource`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

Sign-in, password reset and signed-in devices are in the [Auth plan](auth.md).

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| POST | `/api/users` | Public (an admin token may pick `role`) | `sign-ups` |
| POST | `/api/email-verification` | Public | `one-time-codes` |
| GET | `/api/email-verification/{id}` | Public (link in the email, browser navigation) | none |
| GET | `/api/users/lookup` | Signed in, organizations and admins only | none |
| GET | `/api/users/{id}` | Signed in | none |
| PUT | `/api/users/{id}` | Signed in, the user themselves or an admin | none |
| POST | `/api/users/{id}/password/check` | Signed in, the user themselves only | `password-checks` |
| GET | `/api/family-members` | User only | none |
| GET | `/api/family-members/pending` | User only | none |
| POST | `/api/family-members` | User only | `family-requests` |
| POST | `/api/family-members/{id}/accept` | User only | none |
| POST | `/api/family-members/{id}/reject` | User only | none |
| DELETE | `/api/family-members/{id}` | User only | none |
| GET | `/api/todos` | User only | none |
| POST | `/api/todos` | User only | none |
| GET | `/api/todos/{id}` | User only | none |
| PUT | `/api/todos/{id}` | User only | none |
| DELETE | `/api/todos/{id}` | User only | none |
| GET | `/api/dashboard/users` | Admin | `admin` |
| GET | `/api/dashboard/users/options` | Admin | `admin` |
| GET | `/api/dashboard/users/search` | Admin | `admin` |
| GET | `/api/dashboard/users/ids` | Admin | `admin` |
| GET | `/api/dashboard/users/active-ids` | Admin | `admin` |
| GET | `/api/dashboard/users/count` | Admin | `admin` |
| DELETE | `/api/dashboard/users/{id}` | Admin | `admin` |

Rate limits (`App\Providers\AppServiceProvider::configureRateLimiting`):

| Name | Limit |
| --- | --- |
| `sign-ups` | 5 a minute and 50 a day per IP. Every request counts, refused ones too |
| `one-time-codes` | 5 a minute per `email` value, and 20 a minute per IP. Shared with the password reset routes in the Auth plan |
| `password-checks` | 5 a minute per signed-in account. Every check counts, right or wrong |
| `family-requests` | 10 an hour per signed-in user |
| `admin` | 300 a minute per admin |

None of the routes in this domain uses `cache.public`. Admin routes live under `/api/dashboard/users`. An admin edits a user through `PUT /api/users/{id}`, which has no dashboard path.

### Headers

The examples show the request line, the token and the body. Send `Accept: application/json` and `Accept-Language: ar` or `en` on every call too, and `Content-Type: application/json` with every JSON body ([conventions](conventions.md#base-url-and-headers)). `<token>` stands for the token from sign-in.

### Errors every route shares

The error tables below list only what is particular to an endpoint. These answers apply on top of them:

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | Any route here except the three Public ones, with a missing, expired or revoked token |
| 403 | `{"message": "Only user accounts can use this."}` | An organization token on a `family-members` or `todos` route. Fixed English |
| 403 | `{"message": "Access denied. Admins only."}` | A token that is not an admin's on a `/api/dashboard/users` route, checked before the id in the URL. Fixed English |
| 403 | `{"message": "This action is unauthorized."}` | A Form Request refuses the caller; each section says who. Checked before the fields. Fixed English |
| 404 | `{"message": "No query results for model [App\\Models\\User] 999"}` | No user with the `{id}` of `/api/users/{id}` or `/api/dashboard/users/{id}` (`findOrFail`), see [conventions.md](conventions.md#404) |
| 404 | `{"message": "The route api/users/abc could not be found."}` | An `{id}` that is not a whole number |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | A route with a rate limit, over that limit |

## Validation shape for this domain

Two shapes, by Form Request:

| Shape | Requests |
| --- | --- |
| `BaseFormRequest`: `{"errors": {"field": "message"}}` ([conventions](conventions.md#422-validation-from-a-baseformrequest)) | `StoreUserRequest` (sign-up), `UpdateUserRequest` (profile update), `LookupUsersRequest` (user lookup) |
| Laravel's default: `{"message": "...", "errors": {"field": ["message"]}}` ([conventions](conventions.md#422-validation-laravels-default)) | `SendEmailVerificationRequest`, `CheckUserPasswordRequest`, `StoreFamilyMemberRequest`, `StoreTodoRequest`, `UpdateTodoRequest`, `ListUserOptionsRequest`, `SearchUsersRequest` |

Rule messages come from `lang/{ar,en}/validation.php` and follow `Accept-Language`. The email-verification and family messages, and the wrong-password message of the password check, come from `lang/{ar,en}/account_auth.php` and `lang/{ar,en}/family.php` and follow it too. The other business messages are fixed English strings; each section says which.

---

## The user object

Several endpoints return a whole `users` row. It has the same columns as `account` in the Auth plan's login answer:

```json
{
  "id": 42,
  "name": "Mariam Al Hinai",
  "email": "mariam.alhinai@example.com",
  "role": "user",
  "status": "active",
  "failed_attempts": 0,
  "last_login_at": "2026-12-23T09:15:02.000000Z",
  "last_seen_at": "2026-12-23T09:40:00.000000Z",
  "account_type": "user",
  "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
  "location": { "lat": 23.588, "lng": 58.3829 },
  "phone": "96891234567",
  "country": "Oman",
  "gender": "female",
  "birth_date": "1995-04-12",
  "social_id": null,
  "social_type": null,
  "is_signed": 1,
  "email_verified_at": "2026-11-02T10:00:00.000000Z",
  "email_verification_expires_at": null,
  "created_at": "2026-11-02T09:58:41.000000Z",
  "updated_at": "2026-12-23T09:15:02.000000Z"
}
```

- `password`, `remember_token`, `email_verification_token`, `id_number` and `id_number_hash` are never sent (`User::$hidden`). The ID number is stored only as hashes, so it cannot be shown back to the user.
- `image` is a full URL or `null`. For an account made with Google sign-in it is the Google picture's URL.
- `last_login_at`, `last_seen_at`, `phone`, `country`, `gender`, `birth_date`, `location`, `social_id`, `social_type`, `email_verified_at` and `email_verification_expires_at` can be `null`. An account made with Google sign-in starts with no `phone`, `country`, `gender`, `birth_date` or `location` (`GoogleAccountResolver::create`), so ask for them on the profile page. `social_type` is `google` for a linked Google account.
- `role` is `user`, `admin` or `super_admin`. `status` is `active`, `inactive` or `banned`. `account_type` is `user` or `organization` (the column default is `user`).
- `birth_date` is a plain `YYYY-MM-DD` string. Boolean columns, such as `is_signed`, come as `0` or `1`.
- `location` is sent by the sign-up and profile forms as a string, and is read back the same way on every route that returns the user, the admin search and the Auth plan's login and `/api/auth/me` included (`App\Casts\JsonLocation`):
  - A JSON string, for example `"{\"lat\":23.588,\"lng\":58.3829}"`, comes back as an object: `{"lat": 23.588, "lng": 58.3829}`.
  - Plain text, for example `"Al Khuwair, Muscat"`, comes back as that string.
  - `null` when none was given.

---

## POST /api/users

Creates a user account (sign-up). It does not sign the person in and returns no token, and it sends no verification email: call [`POST /api/email-verification`](#post-apiemail-verification) next.

Send `multipart/form-data` when `image` is included, otherwise JSON.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `name` | string | required, unique in `users.name` | Two users cannot share a name. Keep it to 3 to 255 characters in the form: sign-up does not check the length, the profile update refuses fewer than 3, and more than 255 does not fit the column and answers 500 |
| `email` | string | required, email, unique in `users.email` and in `organizations.email` | |
| `password` | string | required, string, min 8 | No confirmation field; check the match in the frontend |
| `phone` | string | required, digits only, 10 to 15 (`^[0-9]{10,15}$`), unique in `users.phone` and in `organizations.phone_number` | No `+`, spaces or dashes |
| `gender` | string | required, `male` or `female` | |
| `birth_date` | string | required, a date | Send exactly `YYYY-MM-DD`. Other date formats can pass the rule and still be refused by the database with a 500 |
| `id_number` | string | optional, max 50, not already registered (whitespace is ignored when comparing) | Stored only as hashes and never returned |
| `image` | file | optional, Laravel's `image` rule (jpg, jpeg, png, gif, bmp or webp), max 4096 KB | Profile picture |
| `country` | string | optional | Up to 255 characters; the length is not checked, and a longer value answers 500 |
| `location` | string | optional | Plain text or a JSON string, see [the user object](#the-user-object) |
| `ref_code` | string | optional | A promoter's referral code |
| `device_type` | string | optional | Stored on the referral record only, when `ref_code` matches |
| `role` | string | optional. Without an admin token: only `user`. With an admin's Bearer token: `admin`, `user` or `super_admin` | Leave it out on the public sign-up form. Never send it empty or `null`: that passes the rule and answers 500 |

```http
POST /api/users
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Accept-Language: en

name=Mariam Al Hinai
email=mariam.alhinai@example.com
password=S3cure-pass!
phone=96891234567
gender=female
birth_date=1995-04-12
country=Oman
location={"lat":23.588,"lng":58.3829}
ref_code=SALIM2026
image=<file mariam.jpg>
```

### 201 Created

```json
{
  "data": {
    "name": "Mariam Al Hinai",
    "email": "mariam.alhinai@example.com",
    "phone": "96891234567",
    "country": "Oman",
    "gender": "female",
    "birth_date": "1995-04-12",
    "location": { "lat": 23.588, "lng": 58.3829 },
    "updated_at": "2026-12-23T09:58:41.000000Z",
    "created_at": "2026-12-23T09:58:41.000000Z",
    "id": 42,
    "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
  },
  "message": "Data Founded Successfully"
}
```

`data` holds only the fields that were sent and stored, plus `id`, `created_at` and `updated_at`, and `image` when a picture was uploaded. Columns left to their database defaults, such as `role`, `status` and `email_verified_at`, are not in this answer. `id_number` is never in it. `location` follows [the user object](#the-user-object). Call `GET /api/users/{id}` after sign-in for the full row.

### Created by an admin

The same route with an admin's Bearer token can set `role`. JSON works when there is no picture:

```http
POST /api/users
Authorization: Bearer <token>
Content-Type: application/json

{
  "name": "Khalid Al Rawahi",
  "email": "khalid.alrawahi@example.com",
  "password": "An0ther-pass!",
  "phone": "96893456789",
  "gender": "male",
  "birth_date": "1988-09-21",
  "role": "admin"
}
```

201 Created. `role` is in the answer because it was sent:

```json
{
  "data": {
    "name": "Khalid Al Rawahi",
    "email": "khalid.alrawahi@example.com",
    "phone": "96893456789",
    "gender": "male",
    "birth_date": "1988-09-21",
    "role": "admin",
    "updated_at": "2026-12-23T11:20:00.000000Z",
    "created_at": "2026-12-23T11:20:00.000000Z",
    "id": 43
  },
  "message": "Data Founded Successfully"
}
```

### Side effects

- A `ref_code` that matches an active promoter records a referral and a sign-up activity for that promoter (`ReferralSignupService::record`). An unknown code, or the code of a disabled promoter, is ignored without an error. The activity counts for the promoter once the new user verifies the email.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"email": "The email has already been taken.", "phone": "The phone format is invalid."}}` | A rule failed. One message per field, for every field that failed |
| 422 | `{"errors": {"image": "The image may not be greater than 4096 kilobytes."}}` | The picture is too large |
| 422 | `{"errors": {"image": "The image failed to upload."}}` | The picture is over the server's own PHP upload limit, which can be lower than 4096 KB. The `Dockerfile` sets no `upload_max_filesize`, so PHP's default of 2 MB applies there. Shrink pictures below 2 MB before sending |
| 422 | `{"errors": {"id_number": "This ID number is already registered."}}` | The ID number is already on another user. Fixed English |
| 422 | `{"errors": {"role": "The selected role is invalid."}}` | `role` other than `user` without an admin token |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than the `sign-ups` limit from one IP |

---

## Email verification

```text
Frontend → POST /api/email-verification {email}
         ← 200 always; the API mails a link when the account exists and is not verified
Person opens the link → GET /api/email-verification/{id}?token=...&account_type=user
         → 302 to {FRONTEND_URL}/login                       (verified)
         → 302 to {FRONTEND_URL}/login?verification=<reason> (refused)
```

The same routes serve organizations: the email is looked up among users first, then organizations.

Sign-in does not require a verified email (the Auth plan's login checks only `status`). Verification matters for Google sign-in, which refuses an existing account with an unverified email.

### POST /api/email-verification

| Field | Type | Rules |
| --- | --- | --- |
| `email` | string | required, email |

```http
POST /api/email-verification
Content-Type: application/json

{ "email": "mariam.alhinai@example.com" }
```

200 OK, in the language of `Accept-Language`:

```json
{ "message": "If this email has an account that is not verified yet, a verification link was sent to it." }
```

The answer is the same whether the email has no account, an unverified account or a verified one, so it does not tell who is registered. Show "if this email is registered and not verified yet, check your inbox". A link is mailed only to an account that exists and is not verified yet. Each such call issues a new link and the earlier link stops working. A link works for 48 hours (`EmailVerificationTokenService::LIFETIME_HOURS`). The email is queued, so it can arrive a little later.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"email": ["The email must be a valid email address."]}}` | A rule failed |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than the `one-time-codes` limit |

### GET /api/email-verification/{id}

Opened by the person from the link in the email, in the browser, on the API's domain. The frontend never calls it.

| Query | Notes |
| --- | --- |
| `token` | 64 characters, from the email |
| `account_type` | `user` looks up a user; any other value looks up an organization |

```http
GET /api/email-verification/42?token=<64 characters>&account_type=user
```

```http
HTTP/1.1 302 Found
Location: {FRONTEND_URL}/login
```

The API answers with a redirect to the frontend:

| Redirect to | Meaning | What to show on the login page |
| --- | --- | --- |
| `{FRONTEND_URL}/login` | Verified | A "your email is verified, sign in" message is optional; the URL carries no flag |
| `{FRONTEND_URL}/login?verification=not_found` | No account with this id | "This link is not valid" |
| `{FRONTEND_URL}/login?verification=already_verified` | Already verified | "Your email is already verified, sign in" |
| `{FRONTEND_URL}/login?verification=invalid` | Wrong, missing or expired token | "This link has expired" and a button that calls `POST /api/email-verification` again |

The frontend must have a `/login` page that reads `verification` from the query string. A request that asks for JSON gets one of these instead of the refused redirects, in the language of `Accept-Language`:

| Status | Body (English) | Reason |
| --- | --- | --- |
| 404 | `{"message": "This account does not exist."}` | `not_found` |
| 400 | `{"message": "This account is already verified."}` | `already_verified` |
| 400 | `{"message": "The verification link is invalid or has expired."}` | `invalid` |

---

## GET /api/users/lookup

Finds users with the `user` role, for an organization adding a member (or an admin). Searches name, email, phone and country, ignoring Arabic letter variants. 20 per page.

| Query | Type | Rules |
| --- | --- | --- |
| `query` | string | required, min 3, max 255 |
| `page` | integer | optional |

```http
GET /api/users/lookup?query=Mariam
Accept: application/json
Authorization: Bearer <token>
```

### 200 OK

```json
{
  "data": [
    { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg" },
    { "id": 57, "name": "Mariam Al Balushi", "image": null }
  ],
  "pagination": {
    "total": 2,
    "per_page": 20,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

A row includes `email` and `phone` only when `query` is exactly that user's email (case-insensitive) or phone:

```json
{ "id": 42, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "image": null, "phone": "96891234567" }
```

`next_page_url` and `prev_page_url` carry only `page`; add `query` yourself when you load the next page.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | A user token that is not an admin |
| 422 | `{"errors": {"query": "The query must be at least 3 characters."}}` | A rule failed |
| 404 | `{}` | No user matched, or `page` is past the last one. Treat it as an empty list |

---

## GET /api/users/{id}

Returns a user. The user themselves and admins get [the whole row](#the-user-object). Any other signed-in account, an organization included, gets the public profile only.

```http
GET /api/users/57
Authorization: Bearer <token>
```

### 200 OK, public profile

```json
{
  "data": {
    "id": 57,
    "name": "Mariam Al Balushi",
    "image": null
  },
  "message": "Data Founded Successfully"
}
```

### 200 OK, own profile or admin

```json
{
  "data": {
    "id": 42,
    "name": "Mariam Al Hinai",
    "email": "mariam.alhinai@example.com",
    "role": "user",
    "status": "active",
    "failed_attempts": 0,
    "last_login_at": "2026-12-23T09:15:02.000000Z",
    "last_seen_at": "2026-12-23T09:40:00.000000Z",
    "account_type": "user",
    "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
    "location": { "lat": 23.588, "lng": 58.3829 },
    "phone": "96891234567",
    "country": "Oman",
    "gender": "female",
    "birth_date": "1995-04-12",
    "social_id": null,
    "social_type": null,
    "is_signed": 1,
    "email_verified_at": "2026-11-02T10:00:00.000000Z",
    "email_verification_expires_at": null,
    "created_at": "2026-11-02T09:58:41.000000Z",
    "updated_at": "2026-12-23T09:15:02.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

Tell the two apart by checking for `email` in `data`.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\User] 999"}` | No user with this id |

---

## PUT /api/users/{id}

Updates a profile. Allowed for the user themselves and for admins. Send JSON, or to upload `image` send `POST /api/users/{id}` as `multipart/form-data` with `_method=PUT`.

Send only the fields that changed. An unchanged `name`, `email` or `phone` passes, because each is checked as unique among the other users only, but some values from `GET /api/users/{id}` are refused with 422 when they are sent back as they came:

| Value read | Sent back as is | Do this |
| --- | --- | --- |
| `location` as an object | `"The location must be a string."` | Send `JSON.stringify(location)` |
| `image` as a URL | `"The image must be a file."` | Leave `image` out unless there is a new file |
| `gender` or `birth_date` as `null` (Google accounts) | `"The selected gender is invalid."`, `"The birth date is not a valid date."` | Leave the field out until the person fills it in |
| `name` that another user has too, or shorter than 3 characters | `"The name has already been taken."`, `"The name must be at least 3 characters."` | Leave it out when unchanged. Google sign-in and sign-up can save such names |

An empty string counts as `null`: it clears `phone`, `country` and `location`, and answers 422 for `name`, `email`, `password`, `gender` and `birth_date`. Leave an empty `password` input out of the request.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `name` | string | sometimes, string, min 3, max 255, unique in `users.name` (own row excluded) | |
| `email` | string | sometimes, email, unique in `users.email` (own row excluded) and in `organizations.email` | See side effects |
| `password` | string | sometimes, string, min 8 | See side effects |
| `current_password` | string | required when `password` is sent, or `email` differs from the current one (case-insensitive); must match the password | Only when the caller edits their own account. Left out of validation when an admin edits another user |
| `image` | file | nullable, file, Laravel's `image` rule (jpg, jpeg, png, gif, bmp or webp), max 4096 KB | Replaces the old picture, whose file is deleted. An empty or `null` `image` leaves the picture as it is; this route cannot remove it |
| `phone` | string | nullable, digits only, 10 to 15, unique in `users.phone` (own row excluded) and in `organizations.phone_number` | `null` clears it |
| `country` | string | nullable | `null` clears it. Up to 255 characters; the length is not checked, and a longer value answers 500 |
| `gender` | string | sometimes, `male` or `female` | |
| `birth_date` | string | sometimes, a date | Exactly `YYYY-MM-DD`, as for sign-up |
| `location` | string | nullable | `null` clears it. Plain text or a JSON string, see [the user object](#the-user-object) |
| `role` | string | admins only: sometimes, `user`, `admin` or `super_admin` | `super_admin` has the same rights as `admin` for now |
| `status` | string | admins only: sometimes, `active`, `inactive` or `banned` | |
| `failed_attempts` | integer | admins only: sometimes | The type is not checked: a value that is not a number can answer 500 |
| `last_login_at` | string | admins only: sometimes | A date and time. Not checked either: a value that is not a date can answer 500 |

When a non-admin sends `role`, `status`, `failed_attempts` or `last_login_at`, the fields are dropped without an error. `is_signed` is dropped for everyone: the API keeps it in step with the signed-in devices. `id_number` cannot be changed.

Profile details:

```http
PUT /api/users/42
Authorization: Bearer <token>
Content-Type: application/json

{
  "name": "Mariam Al Hinai",
  "country": "Oman",
  "location": "{\"lat\":23.588,\"lng\":58.3829}"
}
```

A new picture, which can carry other fields too:

```http
POST /api/users/42
Authorization: Bearer <token>
Content-Type: multipart/form-data; boundary=----form

_method=PUT
image=<file mariam.jpg>
```

A new password:

```http
PUT /api/users/42
Authorization: Bearer <token>
Content-Type: application/json

{
  "password": "N3w-secure-pass!",
  "current_password": "S3cure-pass!"
}
```

An admin editing another user:

```http
PUT /api/users/42
Authorization: Bearer <token>
Content-Type: application/json

{ "role": "user", "status": "banned" }
```

A new email, whose answer is shown below:

```http
PUT /api/users/42
Authorization: Bearer <token>
Content-Type: application/json

{
  "email": "mariam.hinai@example.com",
  "current_password": "S3cure-pass!"
}
```

### 200 OK

[The whole user row](#the-user-object), read again after the save:

```json
{
  "data": {
    "id": 42,
    "name": "Mariam Al Hinai",
    "email": "mariam.hinai@example.com",
    "role": "user",
    "status": "active",
    "failed_attempts": 0,
    "last_login_at": "2026-12-23T09:15:02.000000Z",
    "last_seen_at": "2026-12-23T09:40:00.000000Z",
    "account_type": "user",
    "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
    "location": { "lat": 23.588, "lng": 58.3829 },
    "phone": "96891234567",
    "country": "Oman",
    "gender": "female",
    "birth_date": "1995-04-12",
    "social_id": null,
    "social_type": null,
    "is_signed": 1,
    "email_verified_at": null,
    "email_verification_expires_at": "2026-12-25T10:05:00.000000Z",
    "created_at": "2026-11-02T09:58:41.000000Z",
    "updated_at": "2026-12-23T10:05:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

Side effects:

- **New email:** the account becomes unverified (`email_verified_at` is `null`), a verification link is mailed to the new address, and a notice goes to the old address (`ReverifiesChangedEmail`). Show "check your new inbox to verify it". A change of letter case only is saved without any of this, and needs no `current_password`.
- **New password:** every other device of this user is signed out; the device that made the change stays signed in (`HasDeviceSessions`). When an admin changes another user's password, all of that user's devices are signed out.
- **`status` set to `inactive` or `banned` by an admin:** the user is signed out on every device (`User::booted`).

An account made with Google sign-in has a random password that nobody knows (`GoogleAccountResolver::create`), so its owner cannot give `current_password`. Send them through the password reset in the [Auth plan](auth.md#password-reset-by-code) first; after that they can change the email or password here.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | Not this user and not an admin, or an organization token |
| 422 | `{"errors": {"current_password": "The current password field is required."}}` | Changing own email or password without it |
| 422 | `{"errors": {"current_password": "The current password is incorrect."}}` | Wrong current password. Fixed English |
| 422 | `{"errors": {"image": "The image may not be greater than 4096 kilobytes."}}` | The picture is too large |
| 422 | `{"errors": {"image": "The image failed to upload."}}` | The picture is over the server's own PHP upload limit, which can be lower than 4096 KB. The `Dockerfile` sets no `upload_max_filesize`, so PHP's default of 2 MB applies there. Shrink pictures below 2 MB before sending |
| 422 | `{"errors": {"name": "The name has already been taken."}}` | A rule failed, for example a name, email or phone that another user has. One message per field |
| 404 | `{"message": "No query results for model [App\\Models\\User] 999"}` | An admin sent an id that does not exist |

---

## POST /api/users/{id}/password/check

Checks the caller's own password, for example before showing a sensitive form. Only the user themselves; an admin gets 403 for another user.

| Field | Type | Rules |
| --- | --- | --- |
| `password` | string | required, string |

```http
POST /api/users/42/password/check
Authorization: Bearer <token>
Content-Type: application/json

{ "password": "S3cure-pass!" }
```

### 200 OK

```json
{
  "data": { "Message": "Password is Correct" },
  "message": "Done"
}
```

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The password is incorrect.", "errors": {"password": ["The password is incorrect."]}}` | Wrong password. The text follows `Accept-Language` |
| 422 | `{"message": "The password field is required.", "errors": {"password": ["The password field is required."]}}` | Missing password |
| 403 | `{"message": "This action is unauthorized."}` | `{id}` is not the caller |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 5 checks a minute. Right and wrong checks both count |

Show the wrong-password message under the password field. Both 422s use Laravel's default shape.

---

## Family members

A family link starts as a pending request from one user to another. Accepting it stores the link in both directions, so each side lists the other. Rows are `family_members` records:

| Field | Notes |
| --- | --- |
| `id` | The link's id. Use it in the accept, reject and delete URLs |
| `user_id` | The user who sent the request (the owner of this row) |
| `family_member_id` | The user it was sent to |
| `relationship` | Free text up to 50 characters, such as `brother`, or `null` |
| `status` | `pending`, `accepted` or `rejected` |
| `created_at`, `updated_at` | ISO 8601 |

All family routes are User only: an organization token gets `403 {"message": "Only user accounts can use this."}` (fixed English). Business messages follow `Accept-Language` and `message` is always a string. Notifications to the other user are saved and pushed live; the channel, the event and the `sender` fields are in the [Messaging plan](messaging.md). Their texts are stored in Arabic, like every notification.

### GET /api/family-members

Every link where the signed-in user is either side, whatever its status.

```http
GET /api/family-members
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": [
    {
      "id": 15,
      "user_id": 42,
      "family_member_id": 57,
      "relationship": "sister",
      "status": "accepted",
      "created_at": "2026-12-20T08:00:00.000000Z",
      "updated_at": "2026-12-20T09:30:00.000000Z",
      "member": { "id": 57, "name": "Aisha Al Hinai", "image": null, "birth_date": "1998-07-03", "phone": "96892345678", "gender": "female" },
      "user": { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg", "birth_date": "1995-04-12", "phone": "96891234567", "gender": "female" }
    },
    {
      "id": 16,
      "user_id": 57,
      "family_member_id": 42,
      "relationship": "sister",
      "status": "accepted",
      "created_at": "2026-12-20T09:30:00.000000Z",
      "updated_at": "2026-12-20T09:30:00.000000Z",
      "member": { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg", "birth_date": "1995-04-12", "phone": "96891234567", "gender": "female" },
      "user": { "id": 57, "name": "Aisha Al Hinai", "image": null, "birth_date": "1998-07-03", "phone": "96892345678", "gender": "female" }
    },
    {
      "id": 21,
      "user_id": 42,
      "family_member_id": 63,
      "relationship": "brother",
      "status": "pending",
      "created_at": "2026-12-22T17:10:00.000000Z",
      "updated_at": "2026-12-22T17:10:00.000000Z",
      "member": { "id": 63, "name": "Salim Al Hinai", "image": null },
      "user": { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg" }
    }
  ],
  "message": "Data Founded Successfully"
}
```

- Not paginated. An empty list is `"data": []` with 200.
- An accepted link appears twice, once per direction. For each row, the other person is `member` when `user_id` is the signed-in user, otherwise `user`. Group rows by the other person's id to show one entry per relative.
- `birth_date`, `phone` and `gender` of both users are shown only on `accepted` rows.
- `rejected` rows are listed too.

### GET /api/family-members/pending

Pending requests sent to the signed-in user.

```http
GET /api/family-members/pending
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": [
    {
      "id": 24,
      "user_id": 63,
      "family_member_id": 42,
      "relationship": "brother",
      "status": "pending",
      "created_at": "2026-12-23T07:45:00.000000Z",
      "updated_at": "2026-12-23T07:45:00.000000Z",
      "user": { "id": 63, "name": "Salim Al Hinai", "image": null },
      "member": { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg" }
    }
  ],
  "message": "Data Founded Successfully"
}
```

- `user` is the sender and `member` is the signed-in user (the recipient). Both hold only `id`, `name` and `image`. Show the sender from `user`; no extra lookup is needed.
- `404 {}` when there are no pending requests. Treat it as an empty list.

### POST /api/family-members

Sends a family request.

| Field | Type | Rules | Messages (English) |
| --- | --- | --- | --- |
| `family_member_id` | integer | required, integer, not the caller's own id, an existing user id | `The family member ID is required.`, `You cannot add yourself as a family member.`, `The selected family member does not exist.` |
| `relationship` | string | optional, string, max 50 | `The relationship may not be greater than 50 characters.` |

The messages come from `lang/{ar,en}/family.php` and follow `Accept-Language`. The `integer` and `string` rules use the standard messages from `lang/{ar,en}/validation.php`.

```http
POST /api/family-members
Authorization: Bearer <token>
Content-Type: application/json

{ "family_member_id": 63, "relationship": "brother" }
```

#### 201 Created

```json
{
  "data": {
    "user_id": 42,
    "family_member_id": 63,
    "relationship": "brother",
    "status": "pending",
    "updated_at": "2026-12-22T17:10:00.000000Z",
    "created_at": "2026-12-22T17:10:00.000000Z",
    "id": 21,
    "user": { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg" },
    "member": { "id": 63, "name": "Salim Al Hinai", "image": null }
  },
  "message": "Data Founded Successfully"
}
```

The other user gets a notification. When the caller's own earlier request to this user was rejected, the same row is opened again as `pending`: it keeps its `id` and `created_at`, takes the new `relationship`, and the answer is still 201.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The selected family member does not exist.", "errors": {"family_member_id": ["The selected family member does not exist."]}}` | A rule failed |
| 422 | `{"message": "You cannot add yourself as a family member.", "errors": {"family_member_id": ["You cannot add yourself as a family member."]}}` | `family_member_id` is the caller |
| 422 | `{"message": "A family relation already exists between you and this user."}` | An accepted link exists in either direction |
| 422 | `{"message": "A family request is already pending between you and this user."}` | A pending request exists in either direction |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 10 requests in an hour |

A rejected request does not block a new one, in either direction.

### POST /api/family-members/{id}/accept

`{id}` is the request's `id`. Only the user the request was sent to can accept it. No body.

```http
POST /api/family-members/24/accept
Authorization: Bearer <token>
```

200 OK:

```json
{ "data": [], "message": "Family request accepted successfully." }
```

Stores the reverse link as `accepted` and notifies the sender.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "There is no pending family request with this id for you."}` | No pending request with this id was sent to the caller |

### POST /api/family-members/{id}/reject

`{id}` is the request's `id`. Only the user the request was sent to can reject it. No body.

```http
POST /api/family-members/24/reject
Authorization: Bearer <token>
```

200 OK:

```json
{ "data": [], "message": "Family request rejected successfully." }
```

The sender is notified.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "There is no pending family request with this id for you."}` | No pending request with this id was sent to the caller |

### DELETE /api/family-members/{id}

Removes a link or cancels a request. `{id}` is a row's `id`; either side may delete it, whatever its status. Deleting an `accepted` row also deletes the reverse row. The other user is not notified.

```http
DELETE /api/family-members/15
Authorization: Bearer <token>
```

200 OK:

```json
{ "data": [], "message": "Family relation or request deleted successfully." }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "There is no family relation with this id for you."}` | No row with this id where the caller is either side |

---

## To-dos

The signed-in user's own to-do list. User only. A to-do of another user answers 404.

A to-do:

| Field | Notes |
| --- | --- |
| `id`, `user_id` | |
| `title` | string |
| `description` | string or `null` |
| `priority` | `low`, `medium` or `high` |
| `is_completed` | `true` or `false` |
| `created_at`, `updated_at` | ISO 8601 |

### GET /api/todos

High priority first, then medium, then low; newest first within a priority. Not paginated. An empty list is `"data": []` with 200.

```http
GET /api/todos
Authorization: Bearer <token>
```

200 OK:

```json
{
  "status": true,
  "data": [
    {
      "id": 7,
      "user_id": 42,
      "title": "Book the dental check-up",
      "description": "Al Noor Clinic, morning slot",
      "priority": "high",
      "is_completed": false,
      "created_at": "2026-12-22T10:00:00.000000Z",
      "updated_at": "2026-12-22T10:00:00.000000Z"
    },
    {
      "id": 5,
      "user_id": 42,
      "title": "Renew the card",
      "description": null,
      "priority": "medium",
      "is_completed": true,
      "created_at": "2026-12-18T16:20:00.000000Z",
      "updated_at": "2026-12-21T08:05:00.000000Z"
    }
  ]
}
```

### POST /api/todos

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title` | string | required, max 255 | |
| `description` | string | optional | |
| `priority` | string | optional, `low`, `medium` or `high` | Defaults to `medium` |

```http
POST /api/todos
Authorization: Bearer <token>
Content-Type: application/json

{ "title": "Call the clinic", "priority": "high" }
```

201 Created:

```json
{
  "status": true,
  "message": "Todo created successfully",
  "data": {
    "title": "Call the clinic",
    "priority": "high",
    "user_id": 42,
    "is_completed": false,
    "updated_at": "2026-12-23T10:12:00.000000Z",
    "created_at": "2026-12-23T10:12:00.000000Z",
    "id": 8
  }
}
```

`description` is in `data` only when it was sent.

### GET /api/todos/{id}

```http
GET /api/todos/8
Authorization: Bearer <token>
```

200 OK:

```json
{
  "status": true,
  "data": {
    "id": 8,
    "user_id": 42,
    "title": "Call the clinic",
    "description": null,
    "priority": "high",
    "is_completed": false,
    "created_at": "2026-12-23T10:12:00.000000Z",
    "updated_at": "2026-12-23T10:12:00.000000Z"
  }
}
```

### PUT /api/todos/{id}

Send the fields to change; fields left out keep their values.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title` | string | sometimes, required, max 255 | Cannot be emptied |
| `description` | string | nullable | `null` clears it |
| `is_completed` | boolean | boolean | `true`, `false`, `1` or `0`. `null` answers 422 |
| `priority` | string | sometimes, `low`, `medium` or `high` | `null` answers 422 |

```http
PUT /api/todos/8
Authorization: Bearer <token>
Content-Type: application/json

{ "is_completed": true }
```

200 OK:

```json
{
  "status": true,
  "message": "Todo updated successfully",
  "data": {
    "id": 8,
    "user_id": 42,
    "title": "Call the clinic",
    "description": null,
    "priority": "high",
    "is_completed": true,
    "created_at": "2026-12-23T10:12:00.000000Z",
    "updated_at": "2026-12-23T11:40:00.000000Z"
  }
}
```

### DELETE /api/todos/{id}

```http
DELETE /api/todos/8
Authorization: Bearer <token>
```

200 OK:

```json
{ "status": true, "message": "Todo deleted successfully" }
```

### To-do errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"status": false, "message": "Todo not found"}` | Show, update or delete of an id that is not the caller's. The to-do messages are fixed English |
| 422 | `{"message": "The title field is required.", "errors": {"title": ["The title field is required."]}}` | A rule failed |
| 422 | `{"message": "The selected priority is invalid.", "errors": {"priority": ["The selected priority is invalid."]}}` | `priority` other than `low`, `medium` or `high` |
| 403 | `{"message": "Only user accounts can use this."}` | Organization token |

---

## Admin user screens

All under `/api/dashboard/users`, Admin access, `admin` rate limit. A non-admin gets `403 {"message": "Access denied. Admins only."}`, checked before the id in the URL.

The list, `/options` and `/search` answer `404` with the body `{}` when there is nothing to list (`ApiResponse::noContentResponse`). Treat that as an empty list, not as an error.

### GET /api/dashboard/users

All users, newest first, 30 per page. No filters. The only query parameter is `page` (integer, optional).

```http
GET /api/dashboard/users?page=1
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": [
    {
      "id": 42,
      "name": "Mariam Al Hinai",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "email": "mariam.alhinai@example.com",
      "phone": "96891234567",
      "role": "user",
      "status": "active",
      "gender": "female",
      "created_at": "2026-11-02T09:58:41.000000Z"
    }
  ],
  "pagination": {
    "total": 57,
    "per_page": 30,
    "current_page": 1,
    "last_page": 2,
    "next_page_url": "https://api.example.com/api/dashboard/users?page=2",
    "prev_page_url": null
  },
  "message": ""
}
```

`404 {}` for a `page` past the last one.

### GET /api/dashboard/users/options

A user picker: `id`, `name`, `email` and `image`, 20 per page.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | nullable, max 255 | Searches name, email, phone and country |
| `for_promoters` | boolean | nullable, boolean | Send `1`. Lists only `user`-role users who are not promoters yet |
| `page` | integer | optional | |

```http
GET /api/dashboard/users/options?query=hinai&for_promoters=1
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": [
    { "id": 42, "name": "Mariam Al Hinai", "email": "mariam.alhinai@example.com", "image": null }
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

With `for_promoters`, an empty result is 200 with `"data": []`. Without it, no match is `404 {}`, and a `page` past the last one is 200 with `"data": []`. As in the lookup, `next_page_url` and `prev_page_url` carry only `page`: add `query` and `for_promoters` yourself.

In a query string `for_promoters` must be `1` or `0`; the words `true` and `false` arrive as text and answer 422:

```json
{
  "message": "The for promoters field must be true or false.",
  "errors": { "for_promoters": ["The for promoters field must be true or false."] }
}
```

### GET /api/dashboard/users/search

Searches all users by name, email, phone or country. 30 per page. Each row is [the whole user row](#the-user-object).

| Query | Type | Rules |
| --- | --- | --- |
| `query` | string | required, max 255 |
| `page` | integer | optional |

```http
GET /api/dashboard/users/search?query=Mariam
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": [
    {
      "id": 42,
      "name": "Mariam Al Hinai",
      "email": "mariam.alhinai@example.com",
      "role": "user",
      "status": "active",
      "failed_attempts": 0,
      "last_login_at": "2026-12-23T09:15:02.000000Z",
      "last_seen_at": "2026-12-23T09:40:00.000000Z",
      "account_type": "user",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "location": { "lat": 23.588, "lng": 58.3829 },
      "phone": "96891234567",
      "country": "Oman",
      "gender": "female",
      "birth_date": "1995-04-12",
      "social_id": null,
      "social_type": null,
      "is_signed": 1,
      "email_verified_at": "2026-11-02T10:00:00.000000Z",
      "email_verification_expires_at": null,
      "created_at": "2026-11-02T09:58:41.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z"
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

As in the lookup, `next_page_url` and `prev_page_url` carry only `page`: add `query` yourself. A `page` past the last one is 200 with `"data": []`.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | No user matched. Treat it as an empty list |
| 422 | `{"message": "The query field is required.", "errors": {"query": ["The query field is required."]}}` | `query` is missing or empty |

### GET /api/dashboard/users/ids

Every user id, as plain numbers. Not paginated, no parameters.

```http
GET /api/dashboard/users/ids
Authorization: Bearer <token>
```

200 OK:

```json
{ "data": [3, 7, 42, 57], "message": "Data Founded Successfully" }
```

### GET /api/dashboard/users/active-ids

Ids of users whose `status` is `active`, each as an object. Not paginated, no parameters.

```http
GET /api/dashboard/users/active-ids
Authorization: Bearer <token>
```

200 OK:

```json
{ "data": [{ "id": 3 }, { "id": 42 }], "message": "Data Founded Successfully" }
```

An empty result is 200 with `"data": []`.

### GET /api/dashboard/users/count

The number of users, admins included, whatever their `status`. No parameters.

```http
GET /api/dashboard/users/count
Authorization: Bearer <token>
```

200 OK. `data` is a number:

```json
{ "data": 57, "message": "Data Founded Successfully" }
```

### DELETE /api/dashboard/users/{id}

Deletes the user and their picture file. The database deletes everything tied to them by a foreign key with `cascade`, including family links, to-dos, appointments, organization reviews, article comments, and **every article they wrote**. This cannot be undone, and nothing stops an admin from deleting their own account, so confirm in the UI and say what goes. To block someone and keep their content, set `status` to `banned` with `PUT /api/users/{id}` instead.

```http
DELETE /api/dashboard/users/42
Authorization: Bearer <token>
```

200 OK. `data` holds the deleted user's id. The message is fixed English:

```json
{ "data": { "id": 42 }, "message": "User deleted successfully." }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\User] 999"}` | No user with this id |

---

## Frontend notes

- `POST /api/users` is sign-up and is public. The old admin list at `GET /api/users` is a deprecated alias of `GET /api/dashboard/users`; do not call `GET /api/users`.
- After sign-up, call `POST /api/email-verification` with the same email and show "check your inbox", then send the person to sign in. Offer a "send the link again" button that calls the same route and respects `Retry-After`. Its 200 does not say whether a link was sent, so do not show "email not found" or "already verified" from it.
- Sign-up is limited to 5 tries a minute and 50 a day per IP, refused tries included. Validate the form before sending, and show a "try again later" message on 429 with `Retry-After`.
- The `/login` page must read `?verification=` (see [the verify route](#get-apiemail-verificationid)).
- Shrink the picture below 2 MB before sending it (see [the update route's errors](#put-apiusersid)).
- Validate `phone` in the form as 10 to 15 digits with no `+`. The API refuses anything else.
- The profile form should send only the fields that changed, with `location` as a string and no empty `password` (see [the update route](#put-apiusersid)). Ask for the current password when the email or password changes. After a password change other devices are signed out; after an email change, show that the new address needs verifying. Leave `image` out to keep the picture; there is no way to remove it.
- An admin creating another admin uses `POST /api/users` with the admin's Bearer token and `role`. An admin changing a role uses `PUT /api/users/{id}` with `role` `user`, `admin` or `super_admin`.
- A wrong password on `POST /api/users/{id}/password/check` answers 422 on `errors.password`, and more than 5 checks a minute answer 429. Neither means the session ended.
- The email-verification, family and wrong-password messages follow `Accept-Language`, and `message` is always a string. The to-do messages, the sign-up `id_number` message, the profile's wrong `current_password` message, the user delete message, the password check's success answer and the `403` access messages are fixed English. The family notifications are stored in Arabic.
- `location` is an object when it was sent as a JSON string, and a string when it was plain text, on every route (see [the user object](#the-user-object)). `id_number` is never returned.
- Treat `404` with body `{}` from the lookup, the pending family list and the admin list, options and search as "nothing found". This may change to `200` with an empty list after the owner decides.
- The old URLs `/api/register`, `/api/send-verify-email`, `/api/verify-email/{id}`, `/api/add-family-member`, `/api/family/{id}/accept`, `/api/family/{id}/reject`, `DELETE /api/family/{id}`, `/api/users-for-center`, `/api/user/{id}`, `/api/update-user/{id}`, `GET /api/users`, `/api/users-with-selected-data`, `/api/get-public-users-ids`, `/api/users-ids`, `/api/search-for-user-by-name` and `/api/delete-user/{id}` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Sign-up form: name, email, password with a match check, phone (digits only), gender, birth date, optional country, location, ID number, picture and `ref_code` (from the referral link); shows per-field 422 messages from the `{"errors": {"field": "message"}}` shape, and a "try again later" message on 429
- [ ] After sign-up: calls `POST /api/email-verification`, shows the same "check your inbox" text for every 200, and a resend button with `Retry-After` handling
- [ ] `/login` page handles `?verification=not_found|already_verified|invalid`
- [ ] Profile page: loads `GET /api/users/{id}`, edits with `PUT` (multipart with `_method=PUT` for the picture), sends only changed fields and `location` as a string, asks for `current_password` on email or password change
- [ ] Public profile view for other users (`id`, `name`, `image`)
- [ ] Organization "find a user" picker on `GET /api/users/lookup` (min 3 characters, 404 `{}` as empty)
- [ ] Password check before sensitive forms: wrong password shown from `errors.password` (422), 429 with `Retry-After`
- [ ] Family page: list grouped by the other person, pending requests showing the sender from `user`, send request (10 an hour, again after a rejection), accept, reject, remove
- [ ] To-do list: list, add, edit, toggle `is_completed`, delete
- [ ] Admin users table on `GET /api/dashboard/users` with pages, search, delete with a confirmation that names what is deleted with the user (the answer gives the deleted `id`)
- [ ] Admin user edit on `PUT /api/users/{id}` with role (`user`, `admin`, `super_admin`) and status, and a create form on `POST /api/users`
- [ ] Admin pickers on `/options` (with `for_promoters=1` for new promoters), and the ids and count endpoints where a screen needs them
