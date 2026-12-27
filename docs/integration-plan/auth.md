# Auth: frontend integration plan

Sign-in with email or phone and password, Google sign-in, password reset by emailed code, the signed-in account, sign-out, and the list of signed-in devices.

- Routes: `routes/api/auth.php`
- Controllers: `App\Http\Controllers\Auth\AuthController`, `App\Http\Controllers\Auth\SessionController`
- Requests: `app/Http/Requests/Auth/`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

Related routes in other plans: user sign-up, email verification, and changing or checking a signed-in user's password are in the [Users plan](users.md); organization sign-up is in the [Organizations plan](organizations.md#organization-sign-up); signing realtime channels is in the [Messaging plan](messaging.md#post-apibroadcastingauth).

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| POST | `/api/auth/login` | Public | `login` |
| POST | `/api/auth/password/reset-code` | Public | `one-time-codes`, `password-reset-daily` |
| POST | `/api/auth/password/reset-code/verify` | Public | `one-time-codes`, `password-reset-daily` |
| POST | `/api/auth/password/reset` | Public | `one-time-codes`, `password-reset-daily` |
| GET | `/api/auth/google/redirect` | Public (browser navigation) | none |
| GET | `/api/auth/google/callback` | Google only | none |
| POST | `/api/auth/google/exchange` | Public | `google-exchange` |
| GET | `/api/auth/me` | Signed in | none |
| POST | `/api/auth/logout` | Signed in | none |
| GET | `/api/auth/sessions` | Signed in | none |
| DELETE | `/api/auth/sessions` | Signed in | none |
| DELETE | `/api/auth/sessions/{session}` | Signed in | none |

Rate limits (`App\Providers\AppServiceProvider::configureRateLimiting`):

| Name | Limit |
| --- | --- |
| `login` | 5 a minute per `login` value, and 20 a minute per IP |
| `one-time-codes` | 5 a minute per `email` value, and 20 a minute per IP |
| `password-reset-daily` | 20 a day per `email` value |
| `google-exchange` | 10 a minute per IP |

- Every request counts, successful and refused ones alike.
- All three password routes share the `one-time-codes` and `password-reset-daily` counters, because the limits are keyed by email and IP, not by route. `POST /api/email-verification` (Users plan) shares `one-time-codes` too.
- `Retry-After` can be up to a day when the daily limit is the one reached. Show a "try again later" message instead of a countdown when it is long.

## Validation shape for this domain

Every Auth Form Request extends Laravel's `FormRequest`, so a failed rule answers with Laravel's default 422 shape (`message` plus `errors` with an array per field). The `state` check of the Google redirect answers in the same shape. See [conventions.md](conventions.md#422-validation-laravels-default).

A login without `login` and `password`, for example:

```json
{
  "message": "The login field is required. (and 1 more error)",
  "errors": {
    "login": ["The login field is required."],
    "password": ["The password field is required."]
  }
}
```

Other 422 answers in this domain are business errors with a `message` and no `errors`, so read `errors` only when it is there.

---

## POST /api/auth/login

Signs in a user or an organization and returns a token for this device.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `login` | string | required, max 255 | An email, or a phone number of 8 to 15 digits with an optional leading `+`. No spaces or dashes |
| `password` | string | required, max 255 | |
| `device_name` | string | optional, max 100 | Shown in the device list. Defaults to `auth_token` |

```http
POST /api/auth/login
Accept: application/json
Content-Type: application/json
Accept-Language: en

{
  "login": "mariam.alhinai@example.com",
  "password": "S3cure-pass!",
  "device_name": "Chrome on Windows"
}
```

- Users are checked before organizations, so when a user and an organization share an email or phone number, the user signs in (`AccountLoginService::attempt`).
- A phone number must match the saved one exactly. Users' numbers are saved as digits only, so `96891234567` signs in and `+96891234567` does not. An organization's number is saved the way it was typed at sign-up, with or without the `+`.
- Sign-in does not need a verified email. Read `account.email_verified_at` (`null` when not verified) to show a "verify your email" notice, and resend the link with [`POST /api/email-verification`](users.md#post-apiemail-verification).

### 200 OK, user

```json
{
  "message": "User login successful",
  "account": {
    "id": 42,
    "name": "Mariam Al Hinai",
    "email": "mariam.alhinai@example.com",
    "role": "user",
    "status": "active",
    "failed_attempts": 0,
    "last_login_at": "2026-12-23T09:15:02.000000Z",
    "last_seen_at": "2026-12-22T19:41:07.000000Z",
    "account_type": "user",
    "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
    "location": { "lat": 23.588, "lng": 58.3829 },
    "phone": "96891234567",
    "country": "Oman",
    "gender": "female",
    "birth_date": "1995-04-12",
    "social_id": null,
    "social_type": null,
    "is_signed": true,
    "email_verified_at": "2026-11-02T10:00:00.000000Z",
    "email_verification_expires_at": null,
    "created_at": "2026-11-02T09:58:41.000000Z",
    "updated_at": "2026-12-23T09:15:02.000000Z"
  },
  "unread_count": 3,
  "unread_notifications_count": 1,
  "notifications": [
    {
      "id": 901,
      "content": "Your appointment was confirmed.",
      "is_read": false,
      "sender_type": "organization",
      "sender_id": 7,
      "recipient_type": "user",
      "recipient_id": 42,
      "created_at": "2026-12-22T18:20:00.000000Z",
      "updated_at": "2026-12-22T18:20:00.000000Z",
      "sender": {
        "id": 7,
        "title": "Al Noor Dental Clinic",
        "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
        "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
        "account_type": "organization"
      }
    }
  ],
  "token": "12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO",
  "type": "user",
  "data": true
}
```

### 200 OK, organization

The same keys around another `account`: the whole [organization object](organizations.md#the-organization-object), private fields included. Its categories, keywords and benefits are not here; `GET /api/auth/me` adds them.

```json
{
  "message": "Organization login successful",
  "account": {
    "id": 7,
    "email": "alnoor.clinic@example.com",
    "title": "Al Noor Dental Clinic",
    "description": "Family dental care in Al Khuwair.",
    "accaptable_message": "Your booking is confirmed. See you soon.",
    "unaccaptable_message": "Sorry, this time is not available.",
    "location": { "address": "Al Khuwair, Muscat", "coordinates": { "lat": 23.5957, "lng": 58.4305 } },
    "city": "مسقط",
    "phone_number": "+96824123456",
    "confirmation_price": "5.00",
    "confirmation_status": 1,
    "open_at": "09:00",
    "close_at": "21:00",
    "url": "https://alnoor.example.com",
    "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
    "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
    "email_verified": 1,
    "email_verified_at": "2026-10-01T08:20:00.000000Z",
    "email_verification_expires_at": null,
    "active": 1,
    "status": "published",
    "rating": "4.50",
    "reviews_count": 12,
    "order": 3,
    "number_of_reservations": 48,
    "is_signed": true,
    "failed_attempts": 0,
    "last_login_at": "2026-12-23T09:15:02.000000Z",
    "last_seen_at": "2026-12-22T18:40:00.000000Z",
    "booking_status": 1,
    "account_type": "organization",
    "created_at": "2026-10-01T08:00:00.000000Z",
    "updated_at": "2026-12-23T09:15:02.000000Z"
  },
  "unread_count": 0,
  "unread_notifications_count": 1,
  "notifications": [
    {
      "id": 902,
      "content": "You have a new booking request.",
      "is_read": false,
      "sender_type": "user",
      "sender_id": 42,
      "recipient_type": "organization",
      "recipient_id": 7,
      "created_at": "2026-12-23T08:02:00.000000Z",
      "updated_at": "2026-12-23T08:02:00.000000Z",
      "sender": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
        "account_type": "user"
      }
    }
  ],
  "token": "31|pQ7vT2sLmN4rB8wYcZ1aH6jD3fG5eU0iOkX9",
  "type": "organization",
  "data": true
}
```

### Reading the answer

- For a user, `account` is the whole `users` row without `password`, `remember_token`, `email_verification_token`, `id_number` and `id_number_hash` (`User::$hidden`). `location` is an object when it was saved as JSON and a string when it was saved as plain text (`App\Casts\JsonLocation`; see the Users plan's [user object](users.md#the-user-object)). `image` is a full URL or `null`; it can be a Google address for someone who signed up with Google.
- `is_signed` is `true` in this answer and `1` in `GET /api/auth/me`. The other boolean columns come as `0` or `1`.
- Each notification has `is_read` as `true` or `false` and numeric ids (`Notification` casts). Its `sender` holds public fields only: `id`, `name`, `image` and `account_type` for a user, or `id`, `title`, `image`, `logo` and `account_type` for an organization (`AccountAccess::PUBLIC_FIELDS`). `sender` is `null` when that account was deleted.
- `type` is `user` or `organization`. Use it to pick the user or organization area of the frontend. `message` reads `User login successful` or `Organization login successful` in English, and is one text for both in Arabic, so never branch on it.
- `unread_count` counts unread chat messages; `unread_notifications_count` and `notifications` cover unread notifications. `notifications` holds every unread one, not a page, and is `[]` when there are none.
- Store `token` and send it as `Authorization: Bearer <token>`.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"login": ["The login field is required."]}}` | A rule above failed |
| 422 | `{"message": "Invalid login format"}` | `login` is neither an email nor a phone number |
| 401 | `{"message": "Invalid credentials"}` | No account matches, or the password is wrong |
| 403 | `{"message": "This account is not active."}` | The password is right, but the user's `status` is `inactive` or `banned`. Organizations are never refused here, whatever their `status` or `active` |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than the `login` limit |

Messages follow `Accept-Language` (`lang/{ar,en}/account_auth.php`).

---

## Password reset by code

Three steps, all for user accounts only. The API has no password reset for organizations: an organization's email gets the 200 answer in step 1 but no code, and a 422 on `email` in steps 2 and 3. Say on the form that it is for user accounts.

1. Ask for a code: `POST /api/auth/password/reset-code`.
2. Optional: check the code before showing the new-password form: `POST /api/auth/password/reset-code/verify`.
3. Set the new password: `POST /api/auth/password/reset`.

How a code behaves (`PasswordResetCodeService`):

- It has 6 digits and can start with `0`. Keep it as a string and send it as a JSON string; a JSON number fails validation.
- It works for 5 minutes from step 1, through step 3 as well. Checking it in step 2 does not extend it.
- The fifth wrong guess, in step 2 or 3, deletes it. From then on even the right code answers "The code is incorrect." until the person asks for a new one, so offer "Send a new code" next to that message.
- It works for someone who signed up with Google too, and gives them a password they can sign in with.

### POST /api/auth/password/reset-code

| Field | Type | Rules |
| --- | --- | --- |
| `email` | string | required, email |

```http
POST /api/auth/password/reset-code
Accept: application/json
Content-Type: application/json
Accept-Language: en

{ "email": "mariam.alhinai@example.com" }
```

200 OK, whether or not the email is registered, so the answer cannot be used to find accounts:

```json
{ "message": "A verification code has been sent to your email." }
```

A new request replaces the previous code. The email is queued, so it can arrive a little later.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The email must be a valid email address.", "errors": {"email": ["The email must be a valid email address."]}}` | `email` is missing or malformed |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Limit reached |

### POST /api/auth/password/reset-code/verify

| Field | Type | Rules |
| --- | --- | --- |
| `email` | string | required, email, must exist in `users.email` |
| `otp` | string | required, exactly 6 characters |

```http
POST /api/auth/password/reset-code/verify
Accept: application/json
Content-Type: application/json
Accept-Language: en

{ "email": "mariam.alhinai@example.com", "otp": "048291" }
```

200 OK. The code stays valid for step 3:

```json
{ "message": "The code was verified." }
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The otp must be 6 characters.", "errors": {"otp": ["The otp must be 6 characters."]}}` | A rule failed |
| 422 | `{"message": "The selected email is invalid.", "errors": {"email": ["The selected email is invalid."]}}` | No user has this email |
| 422 | `{"message": "The code is incorrect."}` | Wrong code, no code was asked for, or the code was deleted after five wrong guesses |
| 422 | `{"message": "The code has expired."}` | The right code, more than 5 minutes old; send the person back to step 1 |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Limit reached |

### POST /api/auth/password/reset

| Field | Type | Rules |
| --- | --- | --- |
| `email` | string | required, email, must exist in `users.email` |
| `otp` | string | required, exactly 6 characters |
| `password` | string | required, min 8, max 255 |

```http
POST /api/auth/password/reset
Accept: application/json
Content-Type: application/json
Accept-Language: en

{
  "email": "mariam.alhinai@example.com",
  "otp": "048291",
  "password": "N3w-S3cure-pass!"
}
```

200 OK. The code is used up:

```json
{ "status": true, "message": "Password has been reset successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 400 | `{"status": false, "message": "Invalid or expired OTP"}` | Wrong, expired or deleted code. This route does not say which |
| 422 | `{"message": "The password must be at least 8 characters.", "errors": {"password": ["The password must be at least 8 characters."]}}` | A rule failed. The code is not used up |
| 422 | `{"message": "The selected email is invalid.", "errors": {"email": ["The selected email is invalid."]}}` | No user has this email |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Limit reached |

There is no `password_confirmation` field: check that the two inputs match in the frontend. The reset does not sign the person in, and it signs the account out on every device. Send the person to the sign-in form. Send this request without an `Authorization` header: a password change keeps the caller's own token (`HasDeviceSessions`), so a Bearer token of the same account would stay signed in.

---

## Google sign-in

For user accounts only; it never signs in an organization. Put the Google button on the user sign-in form, not on an organization form: Google sign-in with an organization's email creates a separate user account with that email, and from then on `POST /api/auth/login` with that email finds the user, not the organization.

The API runs the Google side and hands the frontend a one-time code. The frontend trades that code for a token.

```text
Browser → GET /api/auth/google/redirect?state=<random>
        → Google consent screen
        → GET /api/auth/google/callback (Google calls the API)
        → 302 to {FRONTEND_URL}/auth/callback?code=<one-time code>&state=<random>
Frontend → POST /api/auth/google/exchange {code}
        ← token, same body as /api/auth/login
```

### Step 1: GET /api/auth/google/redirect

Send the browser to this URL with a full page navigation (set `window.location`), not `fetch`. It answers `302` to Google.

| Query | Type | Rules |
| --- | --- | --- |
| `state` | string | optional, 16 to 128 characters from `A-Z a-z 0-9 - _` |

Make `state` a fresh random value for each sign-in and keep it, for example in `sessionStorage`.

```http
GET /api/auth/google/redirect?state=Zq3v9Lk2Xb7Wm4Rt8Ny1Pd6H
```

```http
HTTP/1.1 302 Found
Location: https://accounts.google.com/o/oauth2/auth?client_id=...&redirect_uri=...&scope=...&response_type=code&state=Zq3v9Lk2Xb7Wm4Rt8Ny1Pd6H
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The state format is invalid.", "errors": {"state": ["The state format is invalid."]}}` | `state` is in another format. The browser shows this JSON instead of Google, so check the value before you navigate |

### Step 2: the callback page at `{FRONTEND_URL}/auth/callback`

The frontend must have a page at `/auth/callback`. `FRONTEND_URL` is set on the API server (`config('app.frontend_url')`). The API sends the browser there with one of:

- Success: `?code=<one-time code>&state=<your state>`
- Failure: `?error=<error code>&state=<your state>`

```text
https://app.example.com/auth/callback?code=Qm7Rk2Vx...64-characters...9TzLp&state=Zq3v9Lk2Xb7Wm4Rt8Ny1Pd6H
https://app.example.com/auth/callback?error=account_email_unverified&state=Zq3v9Lk2Xb7Wm4Rt8Ny1Pd6H
```

`state` comes back only when it matched the format in step 1. Compare it with the value you stored and refuse the sign-in when it differs or is missing.

| `error` value | Meaning | What to show |
| --- | --- | --- |
| `google_email_unverified` | Google has not verified this email | Ask the person to verify the email with Google or sign in another way |
| `account_email_unverified` | An account with this email exists but has not verified it | Ask the person to sign in with their password and verify their email first |
| `linked_to_other_google_account` | The account is already linked to another Google account | Ask the person to use that Google account |
| `google_login_failed` | Anything else, such as denied consent | A general "Google sign-in failed" message |

A first Google sign-in with a new email creates a user, marked as verified, with the name and picture from Google. `phone`, `country`, `gender`, `birth_date` and `location` are `null` until the person fills them in through [`PUT /api/users/{id}`](users.md#put-apiusersid). A first Google sign-in with the email of an existing, verified user links Google to that user and signs it out on every device it was signed in on (`GoogleAccountResolver::link`).

### Step 3: POST /api/auth/google/exchange

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `code` | string | required, max 255 | The `code` from step 2. It works once, for 2 minutes (`GoogleSignInCodeService::LIFETIME_SECONDS`) |
| `device_name` | string | optional, max 100 | As in login |

```http
POST /api/auth/google/exchange
Accept: application/json
Content-Type: application/json
Accept-Language: en

{ "code": "Qm7Rk2Vx...64-characters...9TzLp", "device_name": "Safari on iPhone" }
```

200 OK: the same body as [`POST /api/auth/login`](#200-ok-user), with `type` always `user`. For someone who has just signed up with Google:

```json
{
  "message": "User login successful",
  "account": {
    "id": 58,
    "name": "Salim Al Harthy",
    "email": "salim.alharthy@example.com",
    "role": "user",
    "status": "active",
    "failed_attempts": 0,
    "last_login_at": "2026-12-23T09:20:11.000000Z",
    "last_seen_at": null,
    "account_type": "user",
    "image": "https://lh3.googleusercontent.com/a/example-avatar=s96-c",
    "location": null,
    "phone": null,
    "country": null,
    "gender": null,
    "birth_date": null,
    "social_id": "100000000000000000001",
    "social_type": "google",
    "is_signed": true,
    "email_verified_at": "2026-12-23T09:20:08.000000Z",
    "email_verification_expires_at": null,
    "created_at": "2026-12-23T09:20:08.000000Z",
    "updated_at": "2026-12-23T09:20:11.000000Z"
  },
  "unread_count": 0,
  "unread_notifications_count": 0,
  "notifications": [],
  "token": "13|Tz5mK8qW2xR7vN4cJ9bL1pY6hG3dF0sAeUiO",
  "type": "user",
  "data": true
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The sign-in code is wrong or has expired. Sign in with Google again."}` | Wrong, expired or used code |
| 422 | `{"message": "The code field is required.", "errors": {"code": ["The code field is required."]}}` | A rule failed |
| 403 | `{"message": "This account is not active."}` | Banned or inactive user |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 10 a minute from this IP |

Call the exchange once, right after the callback page loads, and remove `code` from the address bar afterwards.

### GET /api/auth/google/callback

Google sends the browser here with its own `code` (or `error`) and the `state` from step 1. The frontend never calls it. It always answers `302` to the page in step 2, failures included:

```http
HTTP/1.1 302 Found
Location: https://app.example.com/auth/callback?code=Qm7Rk2Vx...64-characters...9TzLp&state=Zq3v9Lk2Xb7Wm4Rt8Ny1Pd6H
```

---

## GET /api/auth/me

Returns the account behind the token. Call it on app start to restore the session.

```http
GET /api/auth/me
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

### 200 OK, user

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
    "last_seen_at": "2026-12-23T09:15:03.000000Z",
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
    "updated_at": "2026-12-23T09:15:02.000000Z",
    "promoter": null
  },
  "unread_count": 3,
  "unread_notifications_count": 1,
  "type": "user",
  "is_promoter": false
}
```

`data` holds the same columns as `account` in the login answer, plus `promoter`: the account's promoter record, or `null`. There is no `token` and no `notifications` list here; keep the token you have, and read the notifications through the [Messaging plan](messaging.md).

For a promoter, `promoter` is filled in:

```json
"promoter": {
  "id": 7,
  "promoter_id": 42,
  "promoter_type": "user",
  "discount_percentage": "5.00",
  "referral_code": "MARIAM5",
  "status": "active",
  "total_visits": 31,
  "total_signups": 4,
  "total_purchases": 2,
  "total_purchases_services": 0,
  "total_earnings": "6.00",
  "created_at": "2026-11-10T08:00:00.000000Z",
  "updated_at": "2026-12-23T09:15:02.000000Z"
}
```

`is_promoter` is `true` only when the promoter record exists and its `status` is `active`. Then the stored promotion totals are recounted before the answer. A `disabled` promoter still has a `promoter` object, with `is_promoter: false`. The fields are explained in the [Marketing plan](marketing.md#the-promoter-record).

### 200 OK, organization

`data` holds the same columns as `account` in the organization's login answer, with `is_signed` as `1`, plus `promoter` and four arrays: `sub_categories`, `categories`, `keywords` and `benefits`. Each array is `[]` when it has no items.

```json
{
  "data": {
    "id": 7,
    "email": "alnoor.clinic@example.com",
    "title": "Al Noor Dental Clinic",
    "...": "the other columns of account in the organization's login answer",
    "sub_categories": [
      {
        "id": 8,
        "title_en": "Cleaning",
        "title_ar": "تنظيف",
        "bg_color": "#FFFFFF",
        "icon_name": "FaTooth",
        "image": "https://api.example.com/images/subcategories/cleaning_6769a1f2c3b4e.png",
        "is_active": 1,
        "parent_id": 2,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "organization_id": 7, "subcategory_id": 8 }
      }
    ],
    "categories": [
      {
        "id": 2,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#FFFFFF",
        "icon_name": "FaTooth",
        "image": "https://api.example.com/images/categories/dental_6769a1f2c3b4d.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "organization_id": 7, "category_id": 2 }
      }
    ],
    "keywords": [
      {
        "id": 4,
        "title": "Teeth whitening",
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": {
          "organization_id": 7,
          "keyword_id": 4,
          "created_at": "2026-10-01T08:00:00.000000Z",
          "updated_at": "2026-10-01T08:00:00.000000Z"
        }
      }
    ],
    "benefits": [
      {
        "id": 11,
        "title": "Free first check-up",
        "organization_id": 7,
        "created_at": "2026-10-01T08:00:00.000000Z",
        "updated_at": "2026-10-01T08:00:00.000000Z"
      }
    ],
    "promoter": null
  },
  "unread_count": 0,
  "unread_notifications_count": 1,
  "type": "organization",
  "is_promoter": false
}
```

### Errors

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | The token is missing, expired or revoked |

---

## POST /api/auth/logout

Revokes the token of this request only. Other devices stay signed in. No body.

```http
POST /api/auth/logout
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "message": "Logged out successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | The token was already gone |

Delete the stored token afterwards, whatever the answer.

---

## Signed-in devices

Each device is one token. Build a "Devices" page in account settings from these three routes. They serve users and organizations alike, and all answer `401 {"message": "Unauthenticated."}` without a valid token.

### GET /api/auth/sessions

Most recently used first. `is_current` marks the device making the request. No query parameters.

```http
GET /api/auth/sessions
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": [
    {
      "id": 12,
      "device_name": "Chrome on Windows",
      "ip_address": "192.0.2.10",
      "user_agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) ...",
      "signed_in_at": "2026-12-20T08:00:00.000000Z",
      "last_used_at": "2026-12-23T09:15:02.000000Z",
      "expires_at": "2027-01-22T09:15:02.000000Z",
      "is_current": true
    },
    {
      "id": 9,
      "device_name": "auth_token",
      "ip_address": "198.51.100.4",
      "user_agent": "Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) ...",
      "signed_in_at": "2026-11-30T17:40:11.000000Z",
      "last_used_at": "2026-12-01T07:02:54.000000Z",
      "expires_at": "2026-12-31T07:02:54.000000Z",
      "is_current": false
    }
  ]
}
```

- Not paginated: an account has at most 10 devices.
- `device_name` is `auth_token` when sign-in sent no `device_name`. Show a name made from `user_agent` then.
- `last_used_at` is `null` for a device that signed in and has made no request since. It is updated at most once a minute, so it can be up to a minute behind.
- `ip_address` and `user_agent` are from the sign-in, not the latest request, and can be `null` for a device that signed in before the API recorded them.
- `expires_at` moves forward as the device is used. A row whose `expires_at` has passed can stay in the list for up to two days until the API deletes it; hide it or show it as signed out.

### DELETE /api/auth/sessions/{session}

Signs out one device. `{session}` is the `id` from the list. No body.

```http
DELETE /api/auth/sessions/9
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "message": "The device was signed out." }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\PersonalAccessToken]."}` | The id is not one of this account's devices, or was already signed out. Reload the list |

Signing out the current device works like logout: drop the stored token.

### DELETE /api/auth/sessions

Signs out every other device. The current one stays signed in. No body.

```http
DELETE /api/auth/sessions
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK, also when there was no other device:

```json
{ "message": "All other devices were signed out." }
```

---

## Frontend notes

- Keep the token where your app's security model wants it (for example memory plus `localStorage`, or an httpOnly cookie set by your own Next.js server). The API itself never sets a cookie.
- On any `401` from a protected route, clear the token and go to sign-in. A user who is banned or set inactive is signed out on every device at once, so their next request answers `401`.
- Changing the password from account settings signs out the other devices (Users plan).
- Branch on `type` after sign-in and after `/api/auth/me`, not on `account_type` or `role`. Use `role` (`admin`, `super_admin`) only to show the admin dashboard.
- The old URLs `/api/login`, `/api/send-otp`, `/api/verify-otp`, `/api/reset-password`, `/api/current-user` and `/api/logout` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Sign-in form posting `login`, `password` and a `device_name` built from the browser
- [ ] Shows field errors from 422, the 401 and 403 messages, and a wait from `Retry-After` on 429
- [ ] Token stored and sent as a Bearer header; cleared on 401
- [ ] App start calls `/api/auth/me` and routes by `type`
- [ ] "Verify your email" notice when `account.email_verified_at` is `null`
- [ ] Forgot-password flow for users: email, code (6 digits kept as a string, 5 minutes), "Send a new code", new password with a match check
- [ ] Google button on the user form only, that navigates to `/api/auth/google/redirect` with a stored random `state`
- [ ] `/auth/callback` page: checks `state`, shows `error` messages, exchanges `code` once
- [ ] Logout button calling `/api/auth/logout`
- [ ] Devices page: list, sign out one, sign out all others
