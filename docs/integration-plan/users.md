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
| POST | `/api/users` | Public (an admin token may pick `role`) | none |
| POST | `/api/email-verification` | Public | `one-time-codes` |
| GET | `/api/email-verification/{id}` | Public (link in the email, browser navigation) | none |
| GET | `/api/users/lookup` | Signed in, organizations and admins only | none |
| GET | `/api/users/{id}` | Signed in | none |
| PUT | `/api/users/{id}` | Signed in, the user themselves or an admin | none |
| POST | `/api/users/{id}/password/check` | Signed in, the user themselves only | none |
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
| `one-time-codes` | 5 a minute per `email` value, and 20 a minute per IP. Shared with the password reset routes in the Auth plan |
| `family-requests` | 10 an hour per signed-in user |
| `admin` | 300 a minute per admin |

None of the routes in this domain uses `cache.public`. Admin routes live under `/api/dashboard/users`. An admin edits a user through `PUT /api/users/{id}`, which has no dashboard path.

A Form Request whose `authorize()` refuses the caller answers `403 {"message": "This action is unauthorized."}`. A missing user in `/api/users/{id}` or `/api/dashboard/users/{id}` answers `404` with Laravel's model message (`findOrFail`), see [conventions.md](conventions.md#404).

## Validation shape for this domain

Two shapes, by Form Request:

| Shape | Requests |
| --- | --- |
| `BaseFormRequest`: `{"errors": {"field": "message"}}` ([conventions](conventions.md#422-validation-from-a-baseformrequest)) | `StoreUserRequest` (sign-up), `UpdateUserRequest` (profile update), `LookupUsersRequest` (user lookup) |
| Laravel's default: `{"message": "...", "errors": {"field": ["message"]}}` ([conventions](conventions.md#422-validation-laravels-default)) | `SendEmailVerificationRequest`, `CheckUserPasswordRequest`, `StoreFamilyMemberRequest`, `StoreTodoRequest`, `UpdateTodoRequest`, `ListUserOptionsRequest`, `SearchUsersRequest` |

Rule messages come from `lang/{ar,en}/validation.php` and follow `Accept-Language`. Many business messages in this domain are fixed strings in one language; each section says which.

---

## The user object

Several endpoints return a whole `users` row. It has the same columns as `account` in the Auth plan's login answer:

```json
{
  "id": 42,
  "id_number": "$2y-xxx-xxx-xx",
  "name": "Mariam Al Hinai",
  "email": "mariam.alhinai@example.com",
  "role": "user",
  "status": "active",
  "failed_attempts": 0,
  "last_login_at": "2026-12-23T09:15:02.000000Z",
  "last_seen_at": null,
  "account_type": "user",
  "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
  "location": { "lat": 23.5880, "lng": 58.3829 },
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

- `password`, `remember_token`, `email_verification_token` and `id_number_hash` are never sent (`User::$hidden`).
- `id_number` is stored as a bcrypt hash and read back masked to its first three characters (`User::getIdNumberAttribute`), so for accounts that registered through `POST /api/users` it always reads `$2y-xxx-xxx-xx`. It cannot be shown back to the user. `null` when none was given.
- `image` is a full URL or `null`.
- `role` is `user`, `admin` or `super_admin`. `status` is `active`, `inactive` or `banned`. `account_type` is `user` or `organization` (the column default is `user`).
- `birth_date` is a plain `YYYY-MM-DD` string. Boolean columns, such as `is_signed`, come as `0` or `1`.
- `location` is stored through an `array` cast, and the sign-up and profile forms send it as a string. Two cases:
  - Plain text, for example `"Al Khuwair, Muscat"`, comes back as that string everywhere.
  - A JSON string, for example `"{\"lat\":23.588,\"lng\":58.3829}"`, comes back as an object from `POST /api/users` and `GET /api/users/{id}` (`UserController::withDecodedLocation`), but as the raw JSON string from `PUT /api/users/{id}`, the admin search, and the Auth plan's login and `/api/auth/me`. Read `location` with a helper that parses it when it is a string holding JSON.

---

## POST /api/users

Creates a user account (sign-up). It does not sign the person in and returns no token, and it sends no verification email: call [`POST /api/email-verification`](#post-apiemail-verification) next.

Send `multipart/form-data` when `image` is included, otherwise JSON.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `name` | string | required, unique in `users.name` | Two users cannot share a name |
| `email` | string | required, email, unique in `users.email` and in `organizations.email` | |
| `password` | string | required, string, min 8 | No confirmation field; check the match in the frontend |
| `phone` | string | required, digits only, 10 to 15 (`^[0-9]{10,15}$`), unique in `users.phone` and in `organizations.phone_number` | No `+`, spaces or dashes |
| `gender` | string | required, `male` or `female` | |
| `birth_date` | string | required, a date | Send `YYYY-MM-DD` |
| `id_number` | string | optional, max 50, not already registered (whitespace is ignored when comparing) | Stored only as hashes |
| `image` | file | optional, Laravel's `image` rule, max 4096 KB | Profile picture |
| `country` | string | optional | |
| `location` | string | optional | Plain text or a JSON string, see [the user object](#the-user-object) |
| `ref_code` | string | optional | A promoter's referral code |
| `device_type` | string | optional | Stored on the referral record only, when `ref_code` matches |
| `role` | string | optional. Without an admin token: only `user`. With an admin's Bearer token: `admin`, `user` or `super_admin` | Leave it out on the public sign-up form |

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
    "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
    "phone": "96891234567",
    "country": "Oman",
    "gender": "female",
    "birth_date": "1995-04-12",
    "location": { "lat": 23.588, "lng": 58.3829 },
    "updated_at": "2026-12-23T09:58:41.000000Z",
    "created_at": "2026-12-23T09:58:41.000000Z",
    "id": 42
  },
  "message": "Data Founded Successfully"
}
```

`data` holds only the fields that were sent and stored, plus `id`, `created_at` and `updated_at`. Columns left to their database defaults, such as `role`, `status` and `email_verified_at`, are not in this answer. `id_number` appears, masked, when it was sent. Call `GET /api/users/{id}` after sign-in for the full row.

Side effects:

- A `ref_code` that matches a promoter records a referral and a sign-up activity for that promoter (`ReferralSignupService::record`). An unknown code is ignored without an error. The activity counts for the promoter once the new user verifies the email.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"email": "The email has already been taken."}}` | A rule failed. One message per field |
| 422 | `{"errors": {"id_number": "This ID number is already registered."}}` | The ID number is already on another user |
| 422 | `{"errors": {"role": "The selected role is invalid."}}` | `role` other than `user` without an admin token |

---

## Email verification

```text
Frontend → POST /api/email-verification {email}
         ← 200, the API mails a link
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

```json
{ "email": "mariam.alhinai@example.com" }
```

200 OK:

```json
{ "message": "Email Send Successfully" }
```

Each call issues a new link and the earlier link stops working. A link works for 48 hours (`EmailVerificationTokenService::LIFETIME_HOURS`). The email is queued, so it can arrive a little later.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"email": ["The email must be a valid email address."]}}` | A rule failed |
| 404 | `{"status": false, "message": "User Not Found With This Email"}` | No user or organization has this email |
| 400 | `{"message": "تم تفعيل الحساب مسبقًا."}` | The email is already verified. The text is always Arabic ("The account is already activated.") |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than the `one-time-codes` limit |

### GET /api/email-verification/{id}

Opened by the person from the link in the email, in the browser, on the API's domain. The frontend never calls it.

| Query | Notes |
| --- | --- |
| `token` | 64 characters, from the email |
| `account_type` | `user` looks up a user; any other value looks up an organization |

The API answers with a redirect to the frontend:

| Redirect to | Meaning | What to show on the login page |
| --- | --- | --- |
| `{FRONTEND_URL}/login` | Verified | A "your email is verified, sign in" message is optional; the URL carries no flag |
| `{FRONTEND_URL}/login?verification=not_found` | No account with this id | "This link is not valid" |
| `{FRONTEND_URL}/login?verification=already_verified` | Already verified | "Your email is already verified, sign in" |
| `{FRONTEND_URL}/login?verification=invalid` | Wrong, missing or expired token | "This link has expired" and a button that calls `POST /api/email-verification` again |

The frontend must have a `/login` page that reads `verification` from the query string. A request that asks for JSON gets `404 {"message": "الحساب غير موجود."}`, `400 {"message": "تم تفعيل الحساب مسبقًا."}` or `400 {"message": "رمز التحقق غير صالح."}` instead of the refused redirects.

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
Authorization: Bearer 31|pQ7vT2sLmN4rB8wYcZ1aH6jD3fG5eU0iOkX9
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
| 404 | `{}` | No user matched. Treat it as an empty list |

---

## GET /api/users/{id}

Returns a user. The user themselves and admins get [the whole row](#the-user-object). Any other signed-in account, an organization included, gets the public profile only.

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
    "...": "the rest of the columns in the user object"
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

Send only the fields that changed. `name` and `email` are checked as unique without excluding the user's own row, so sending the current name or email answers 422 "has already been taken".

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `name` | string | sometimes, min 3, unique in `users.name` | |
| `email` | string | sometimes, email, unique in `users.email` and `organizations.email` | See side effects |
| `password` | string | sometimes, string, min 8 | See side effects |
| `current_password` | string | required when `password` is sent, or `email` differs from the current one (case-insensitive); must match the password | Only when the caller edits their own account. Left out of validation when an admin edits another user |
| `image` | file | nullable, Laravel's `image` rule, max 4096 KB | Replaces the old picture |
| `phone` | string | nullable, digits only, 10 to 15, unique in `users.phone` (own row excluded) and in `organizations.phone_number` | |
| `country` | string | nullable | |
| `gender` | string | sometimes, `male` or `female` | |
| `birth_date` | string | sometimes, a date | `YYYY-MM-DD` |
| `location` | string | nullable | Plain text or a JSON string |
| `is_signed` | any | sometimes | Do not send; the API keeps it in step with the signed-in devices |
| `role` | string | admins only: sometimes, `admin` or `user` | `super_admin` cannot be set here |
| `status` | string | admins only: sometimes, `active`, `inactive` or `banned` | |
| `failed_attempts` | any | admins only: sometimes | |
| `last_login_at` | any | admins only: sometimes | |

When a non-admin sends `role`, `status`, `failed_attempts` or `last_login_at`, the fields are dropped without an error. `id_number` cannot be changed.

```http
PUT /api/users/42
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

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
    "email_verified_at": null,
    "email_verification_expires_at": "2026-12-25T10:05:00.000000Z",
    "location": "{\"lat\":23.588,\"lng\":58.3829}",
    "...": "the rest of the columns in the user object"
  },
  "message": "Data Founded Successfully"
}
```

Side effects:

- **New email:** the account becomes unverified (`email_verified_at` is `null`), a verification link is mailed to the new address, and a notice goes to the old address (`ReverifiesChangedEmail`). Show "check your new inbox to verify it".
- **New password:** every other device of this user is signed out; the device that made the change stays signed in (`HasDeviceSessions`). When an admin changes another user's password, all of that user's devices are signed out.
- **`status` set to `inactive` or `banned` by an admin:** the user is signed out on every device (`User::booted`).

### Errors

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | Not this user and not an admin, or an organization token |
| 422 | `{"errors": {"current_password": "The current password field is required."}}` | Changing own email or password without it |
| 422 | `{"errors": {"current_password": "The current password is incorrect."}}` | Wrong current password |
| 422 | `{"errors": {"name": "The name has already been taken."}}` | A rule failed. One message per field |
| 404 | `{"message": "No query results for model [App\\Models\\User] 999"}` | An admin sent an id that does not exist |

---

## POST /api/users/{id}/password/check

Checks the caller's own password, for example before showing a sensitive form. Only the user themselves; an admin gets 403 for another user.

| Field | Type | Rules |
| --- | --- | --- |
| `password` | string | required, string |

```json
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
| 401 | `{"message": "Password does not match"}` | Wrong password. The token is still valid |
| 403 | `{"message": "This action is unauthorized."}` | `{id}` is not the caller |
| 422 | `{"message": "...", "errors": {"password": ["The password field is required."]}}` | Missing password |

This 401 does not mean the session ended. Exclude this route from the global "401 means sign out" handler, or check for the message `Password does not match`.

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

All family routes are User only: an organization token gets `403 {"message": "Only user accounts can use this."}`. Notifications to the other user are saved and pushed live; the channel and event are in the Messaging plan. Their texts are in Arabic.

### GET /api/family-members

Every link where the signed-in user is either side, whatever its status.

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
      "member": { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg" }
    }
  ],
  "message": "Data Founded Successfully"
}
```

- `member` is the signed-in user (the recipient), not the sender. The sender is only `user_id`. Get the sender's name and picture from `GET /api/users/{user_id}`, which returns the public profile.
- `404 {}` when there are no pending requests. Treat it as an empty list.

### POST /api/family-members

Sends a family request.

| Field | Type | Rules | Messages (fixed English) |
| --- | --- | --- | --- |
| `family_member_id` | integer | required, an existing user id | `The family member ID is required.`, `The selected family member does not exist.` |
| `relationship` | string | optional, max 50 | `The relationship may not be greater than 50 characters.` |

```json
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

The other user gets a notification.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"family_member_id": ["The selected family member does not exist."]}}` | A rule failed |
| 422 | `{"message": {"en": "You cannot add yourself as a family member.", "ar": "لا يمكنك إضافة نفسك كأحد أفراد العائلة."}}` | `family_member_id` is the caller |
| 422 | `{"message": {"en": "A family relation already exists between you and this user.", "ar": "..."}}` | An accepted link exists |
| 422 | `{"message": {"en": "A family request is already pending between you and this user.", "ar": "..."}}` | A pending request exists in either direction, or the caller's own earlier request to this user was rejected |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 10 requests in an hour |

Here `message` is an object with `en` and `ar`. Pick the text by the app's language.

To send a request again after the other user rejected it, delete the rejected row first with `DELETE /api/family-members/{id}`.

### POST /api/family-members/{id}/accept

`{id}` is the request's `id`. Only the user the request was sent to can accept it. No body.

200 OK:

```json
{ "data": [], "message": "Family request accepted successfully." }
```

Stores the reverse link as `accepted` and notifies the sender.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "Pending family request not found or you are not authorized to accept it."}` | No pending request with this id was sent to the caller |

### POST /api/family-members/{id}/reject

`{id}` is the request's `id`. Only the user the request was sent to can reject it. No body.

200 OK. The message is always Arabic ("The invitation was rejected."):

```json
{ "data": [], "message": "تم رفض الدعوة بنجاح." }
```

The sender is notified.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "لم يتم العثور على طلب عائلي معلق أو أنك غير مخول لرفضه."}` | No pending request with this id was sent to the caller. Always Arabic |

### DELETE /api/family-members/{id}

Removes a link or cancels a request. `{id}` is a row's `id`; either side may delete it, whatever its status. Deleting an `accepted` row also deletes the reverse row.

200 OK. The body is malformed (see the note): show your own success text.

```json
{
  "data": [[], 200, "Family relation/request deleted successfully."],
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "Family relation not found or you are not authorized to delete it."}` | No row with this id where the caller is either side |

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

High priority first, then medium, then low; newest first within a priority. Not paginated.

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

```json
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

Send only the fields that change.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title` | string | sometimes, required, max 255 | Cannot be emptied |
| `description` | string | nullable | `null` clears it |
| `is_completed` | boolean | boolean | `true`, `false`, `1` or `0` |
| `priority` | string | nullable, `low`, `medium` or `high` | Do not send `null`: the column does not allow it |

```json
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

200 OK:

```json
{ "status": true, "message": "Todo deleted successfully" }
```

### To-do errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"status": false, "message": "Todo not found"}` | Show, update or delete of an id that is not the caller's |
| 422 | `{"message": "...", "errors": {"title": ["The title field is required."]}}` | A rule failed |
| 403 | `{"message": "Only user accounts can use this."}` | Organization token |

---

## Admin user screens

All under `/api/dashboard/users`, Admin access, `admin` rate limit. A non-admin gets `403 {"message": "Access denied. Admins only."}`, checked before the id in the URL.

Several of these answer `404` with the body `{}` when there is nothing to list (`ApiResponse::noContentResponse`). Treat that as an empty list, not as an error.

### GET /api/dashboard/users

All users, newest first, 30 per page. No filters.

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

`404 {}` when there are no users.

### GET /api/dashboard/users/options

A user picker: `id`, `name`, `email` and `image`, 20 per page.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | nullable, max 255 | Searches name, email, phone and country |
| `for_promoters` | boolean | nullable, boolean | Send `1`. Lists only `user`-role users who are not promoters yet |
| `page` | integer | optional | |

```http
GET /api/dashboard/users/options?query=hinai&for_promoters=1
```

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

With `for_promoters`, an empty result is 200 with `"data": []`. Without it, an empty result is `404 {}`. A `for_promoters` value other than `true`, `false`, `1`, `0`, `"1"` or `"0"` answers 422 (Laravel default shape); in a query string use `1` or `0`.

### GET /api/dashboard/users/search

Searches all users by name, email, phone or country. 30 per page. Each row is [the whole user row](#the-user-object).

| Query | Type | Rules |
| --- | --- | --- |
| `query` | string | required, max 255 |
| `page` | integer | optional |

```http
GET /api/dashboard/users/search?query=Mariam
```

The answer has the `paginationResponse` shape with `per_page` 30. `404 {}` when nothing matches. 422 (Laravel default shape) without `query`. As in the lookup, `next_page_url` carries only `page`.

### GET /api/dashboard/users/ids

```json
{ "data": [3, 7, 42, 57], "message": "Data Founded Successfully" }
```

Every user id. `404 {}` when there are no users.

### GET /api/dashboard/users/active-ids

Ids of users whose `status` is `active`, each as an object:

```json
{ "data": [{ "id": 3 }, { "id": 42 }], "message": "Data Founded Successfully" }
```

An empty result is 200 with `"data": []`.

### GET /api/dashboard/users/count

```json
{ "data": 57, "message": "Data Founded Successfully" }
```

### DELETE /api/dashboard/users/{id}

Deletes the user and their picture file. Their family links and to-dos are deleted with them (foreign keys with `cascade`). Nothing stops an admin from deleting their own account: confirm in the UI.

200 OK. `data` is a two-item list, the word `name` and the deleted user's name:

```json
{ "data": ["name", "Mariam Al Hinai"], "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\User] 999"}` | No user with this id |

---

## Frontend notes

- `POST /api/users` is sign-up and is public. The old admin list at `GET /api/users` is a deprecated alias of `GET /api/dashboard/users`; do not call `GET /api/users`.
- After sign-up, call `POST /api/email-verification` with the same email and show "check your inbox", then send the person to sign in. Offer a "send the link again" button that calls the same route and respects `Retry-After`.
- The `/login` page must read `?verification=` (see [the verify route](#get-apiemail-verificationid)).
- Validate `phone` in the form as 10 to 15 digits with no `+`. The API refuses anything else.
- On the profile form, send only changed fields, and ask for the current password when the email or password changes. After a password change other devices are signed out; after an email change, show that the new address needs verifying.
- An admin creating another admin uses `POST /api/users` with the admin's Bearer token and `role`. An admin changing a role uses `PUT /api/users/{id}` with `role` `admin` or `user`.
- A `401` from `POST /api/users/{id}/password/check` is a wrong password, not an expired token.
- Business messages in this domain do not all follow `Accept-Language`: the email-verification 400s, the family reject messages and the family notifications are always Arabic, the other family and to-do messages are always English, and the family 422s carry both as `{"en", "ar"}`. Prefer your own translated texts keyed by status and route.
- Read `location` through a helper that parses a JSON string (see [the user object](#the-user-object)).
- Treat `404` with body `{}` from the lookup, the pending family list and the admin lists as "nothing found".
- The old URLs `/api/register`, `/api/send-verify-email`, `/api/verify-email/{id}`, `/api/add-family-member`, `/api/family/{id}/accept`, `/api/family/{id}/reject`, `DELETE /api/family/{id}`, `/api/users-for-center`, `/api/user/{id}`, `/api/update-user/{id}`, `GET /api/users`, `/api/users-with-selected-data`, `/api/get-public-users-ids`, `/api/users-ids`, `/api/search-for-user-by-name` and `/api/delete-user/{id}` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Sign-up form: name, email, password with a match check, phone (digits only), gender, birth date, optional country, location, ID number, picture and `ref_code` (from the referral link); shows per-field 422 messages from the `{"errors": {"field": "message"}}` shape
- [ ] After sign-up: calls `POST /api/email-verification`, shows "check your inbox" and a resend button with `Retry-After` handling
- [ ] `/login` page handles `?verification=not_found|already_verified|invalid`
- [ ] Profile page: loads `GET /api/users/{id}`, edits with `PUT` (multipart with `_method=PUT` for the picture), sends only changed fields, asks for `current_password` on email or password change
- [ ] Public profile view for other users (`id`, `name`, `image`)
- [ ] Organization "find a user" picker on `GET /api/users/lookup` (min 3 characters, 404 `{}` as empty)
- [ ] Password check before sensitive forms, without signing out on its 401
- [ ] Family page: list grouped by the other person, pending requests with the sender loaded from `GET /api/users/{user_id}`, send request (10 an hour), accept, reject, remove
- [ ] To-do list: list, add, edit, toggle `is_completed`, delete
- [ ] Admin users table on `GET /api/dashboard/users` with pages, search, delete with confirmation
- [ ] Admin user edit on `PUT /api/users/{id}` with role and status, and a create form on `POST /api/users`
- [ ] Admin pickers on `/options` (with `for_promoters=1` for new promoters), and the ids and count endpoints where a screen needs them
