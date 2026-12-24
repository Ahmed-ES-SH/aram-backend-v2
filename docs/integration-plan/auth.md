# Auth: frontend integration plan

Sign-in with email or phone and password, Google sign-in, password reset by emailed code, the signed-in account, sign-out, and the list of signed-in devices.

- Routes: `routes/api/auth.php`
- Controllers: `App\Http\Controllers\Auth\AuthController`, `App\Http\Controllers\Auth\SessionController`
- Requests: `app/Http/Requests/Auth/`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

Email verification and sign-up are in the Users plan, not here.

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

All three password routes share the `one-time-codes` and `password-reset-daily` counters, because the limits are keyed by email and IP, not by route.

## Validation shape for this domain

Every Auth Form Request extends Laravel's `FormRequest`, so a failed rule answers with Laravel's default 422 shape (`message` plus `errors` with an array per field). See [conventions.md](conventions.md#422-validation-laravels-default).

---

## POST /api/auth/login

Signs in a user or an organization and returns a token for this device.

### Request

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `login` | string | required, max 255 | An email, or a phone number of 8 to 15 digits with an optional leading `+` |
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

Users are checked before organizations, so when a user and an organization share an email or phone number, the user signs in (`AccountLoginService::attempt`).

### 200 OK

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
    "last_seen_at": null,
    "account_type": "user",
    "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
    "location": { "lat": 23.588, "lng": 58.3829 },
    "phone": "+96891234567",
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
        "title": "Al Noor Clinic",
        "image": "https://api.example.com/images/organizations/al-noor_6769a1f2c3b4d.jpg",
        "logo": "https://api.example.com/images/organizations/al-noor-logo_6769a1f2c3b4e.png",
        "account_type": "organization"
      }
    }
  ],
  "token": "12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO",
  "type": "user",
  "data": true
}
```

- `account` is the whole `users` (or `organizations`) row without `password`, `remember_token`, `email_verification_token`, `id_number` and `id_number_hash` (`User::$hidden`). `location` is an object when it was saved as JSON and a string when it was saved as plain text (`App\Casts\JsonLocation`; see the Users plan's [user object](users.md#the-user-object)). `image` is a full URL or `null`. Boolean columns without a cast, such as `is_signed` when read back from the database, come as `0` or `1`.
- Each notification has `is_read` as `true` or `false` and numeric ids (`Notification` casts). Its `sender` holds public fields only: `id`, `name`, `image` and `account_type` for a user, or `id`, `title`, `image`, `logo` and `account_type` for an organization (`AccountAccess::PUBLIC_FIELDS`).
- `type` is `user` or `organization`. Use it to pick the user or organization area of the frontend. `message` reads `User login successful` or `Organization login successful`.
- `unread_count` counts unread chat messages; `unread_notifications_count` and `notifications` cover unread notifications.
- Store `token` and send it as `Authorization: Bearer <token>`.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"login": ["The login field is required."]}}` | A rule above failed |
| 422 | `{"message": "Invalid login format"}` | `login` is neither an email nor a phone number |
| 401 | `{"message": "Invalid credentials"}` | No account matches, or the password is wrong |
| 403 | `{"message": "This account is not active."}` | A user whose `status` is `inactive` or `banned`. Organizations are never refused here |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than the `login` limit |

Messages follow `Accept-Language` (`lang/{ar,en}/account_auth.php`).

---

## Password reset by code

Three steps, all for user accounts only (organizations cannot reset here). The code has 6 digits (`PasswordResetCodeService::LENGTH`).

1. Ask for a code: `POST /api/auth/password/reset-code`.
2. Optional: check the code before showing the new-password form: `POST /api/auth/password/reset-code/verify`.
3. Set the new password: `POST /api/auth/password/reset`.

### POST /api/auth/password/reset-code

| Field | Type | Rules |
| --- | --- | --- |
| `email` | string | required, email |

```json
{ "email": "mariam.alhinai@example.com" }
```

200 OK, whether or not the email is registered, so the answer cannot be used to find accounts:

```json
{ "message": "A verification code has been sent to your email." }
```

A new request replaces the previous code. Errors: 422 (Laravel default shape) for a missing or malformed email, 429 with `Retry-After`.

### POST /api/auth/password/reset-code/verify

| Field | Type | Rules |
| --- | --- | --- |
| `email` | string | required, email, must exist in `users.email` |
| `otp` | string | required, exactly 6 characters |

```json
{ "email": "mariam.alhinai@example.com", "otp": "482913" }
```

200 OK. The code stays valid for step 3:

```json
{ "message": "The code was verified." }
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"email": ["The selected email is invalid."]}}` | A rule failed, including an email that is not registered |
| 422 | `{"message": "The code is incorrect."}` | Wrong code |
| 422 | `{"message": "The code has expired."}` | Expired code; send the person back to step 1 |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Limit reached |

### POST /api/auth/password/reset

| Field | Type | Rules |
| --- | --- | --- |
| `email` | string | required, email, must exist in `users.email` |
| `otp` | string | required, exactly 6 characters |
| `password` | string | required, min 8, max 255 |

```json
{
  "email": "mariam.alhinai@example.com",
  "otp": "482913",
  "password": "N3w-S3cure-pass!"
}
```

200 OK. The code is used up:

```json
{ "status": true, "message": "Password has been reset successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 400 | `{"status": false, "message": "Invalid or expired OTP"}` | Wrong or expired code |
| 422 | Laravel default shape | A rule failed |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Limit reached |

There is no `password_confirmation` field: check that the two inputs match in the frontend. The reset does not sign the person in, and it signs the account out on every device (`HasDeviceSessions`: a password change keeps only the caller's token, and this caller has none). Send the person to the sign-in form.

---

## Google sign-in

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

Make `state` a fresh random value for each sign-in and keep it, for example in `sessionStorage`. A `state` in another format answers 422 instead of redirecting.

```text
https://api.example.com/api/auth/google/redirect?state=Zq3v9Lk2Xb7Wm4Rt8Ny1Pd6H
```

### Step 2: the callback page at `{FRONTEND_URL}/auth/callback`

The frontend must have a page at `/auth/callback`. `FRONTEND_URL` is set on the API server (`config('app.frontend_url')`). The API sends the browser there with one of:

- Success: `?code=<one-time code>&state=<your state>`
- Failure: `?error=<error code>&state=<your state>`

`state` comes back only when it matched the format in step 1. Compare it with the value you stored and refuse the sign-in when it differs or is missing.

| `error` value | Meaning | What to show |
| --- | --- | --- |
| `google_email_unverified` | Google has not verified this email | Ask the person to verify the email with Google or sign in another way |
| `account_email_unverified` | An account with this email exists but has not verified it | Ask the person to sign in with their password and verify their email first |
| `linked_to_other_google_account` | The account is already linked to another Google account | Ask the person to use that Google account |
| `google_login_failed` | Anything else, such as denied consent | A general "Google sign-in failed" message |

A first Google sign-in with a new email creates a user, marked as verified. A first Google sign-in with the email of an existing, verified user links Google to that user and signs it out on every other device (`GoogleAccountResolver::link`).

### Step 3: POST /api/auth/google/exchange

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `code` | string | required, max 255 | The `code` from step 2. It works once, for 2 minutes (`GoogleSignInCodeService::LIFETIME_SECONDS`) |
| `device_name` | string | optional, max 100 | As in login |

```json
{ "code": "f3Kq8...one-time-code...Zt2", "device_name": "Safari on iPhone" }
```

200 OK: the same body as `POST /api/auth/login`, with `type` always `user`.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The sign-in code is wrong or has expired. Sign in with Google again."}` | Wrong, expired or used code |
| 422 | Laravel default shape | `code` missing or too long |
| 403 | `{"message": "This account is not active."}` | Banned or inactive user |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 10 a minute from this IP |

Call the exchange once, right after the callback page loads, and remove `code` from the address bar afterwards.

`GET /api/auth/google/callback` is called by Google, never by the frontend.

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
    "...": "the same columns as account in the login answer",
    "promoter": null
  },
  "unread_count": 3,
  "unread_notifications_count": 1,
  "type": "user",
  "is_promoter": false
}
```

- `data` holds the same columns as `account` in the login answer, plus `promoter`: the account's promoter record, or `null`. The promoter fields are in the Marketing plan.
- `is_promoter` is `true` only when the promoter record exists and its `status` is `active`. Then the stored promotion totals are recounted before the answer.
- For an organization, `type` is `organization` and `data` also holds `sub_categories`, `categories`, `keywords` and `benefits` (arrays).

### Errors

`401 {"message": "Unauthenticated."}` when the token is missing, expired or revoked.

---

## POST /api/auth/logout

Revokes the token of this request only. Other devices stay signed in. No body.

200 OK:

```json
{ "message": "Logged out successfully" }
```

Delete the stored token afterwards, whatever the answer. A `401` means the token was already gone.

---

## Signed-in devices

Each device is one token. Build a "Devices" page in account settings from these three routes.

### GET /api/auth/sessions

Most recently used first. `is_current` marks the device making the request.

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

Not paginated: an account has at most 10 devices. `device_name` is `auth_token` when sign-in sent no `device_name`.

### DELETE /api/auth/sessions/{session}

Signs out one device. `{session}` is the `id` from the list.

200 OK:

```json
{ "message": "The device was signed out." }
```

`404` when the id is not one of this account's devices. Signing out the current device works like logout: drop the stored token.

### DELETE /api/auth/sessions

Signs out every other device. The current one stays signed in.

200 OK:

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
- [ ] Forgot-password flow: email, code (6 digits), new password with a match check
- [ ] Google button that navigates to `/api/auth/google/redirect` with a stored random `state`
- [ ] `/auth/callback` page: checks `state`, shows `error` messages, exchanges `code` once
- [ ] Logout button calling `/api/auth/logout`
- [ ] Devices page: list, sign out one, sign out all others
