# Security audit

A security review of aram-backend-v2, one domain at a time. This file is updated after each domain.

## Method

- **Guide:** the Cloudflare [security-audit skill](https://github.com/cloudflare/security-audit-skill) (commit `ff8913c`). Its attack classes and its rules for findings are followed by hand, one domain at a time. Its multi-agent run and its network steps (advisory lookups, dependency downloads) were not used.
- **Base:** `main` at `7ac1314` (after PR #52).
- **How:** read each domain's routes, form requests, controllers, services and models from the request to the database. Where it was cheap and safe, a finding was proved with a throwaway Pest test against the local test database. Those tests are not committed.
- **Verdicts:**
  - `confirmed`: the trace is complete and a local test reproduced it.
  - `likely`: the trace is complete from the code, but it was not reproduced.
  - `needs_validation`: it depends on something this review could not see, such as server or provider settings.
- **Severity:** critical, high, medium, low or informational, judged for this project's own users.
- **Out of scope:** the frontend (new-aram-front), the server and Docker host, and third-party packages.

## Progress

| Domain | Status | Findings |
| --- | --- | --- |
| Auth and sessions | Done | 1 high, 2 medium, 2 low, 1 informational |
| Users | To do | |
| Billing | To do | |
| Marketing | To do | |
| Organizations | To do | |
| Services | To do | |
| Cards | To do | |
| Messaging | To do | |
| Blog | To do | |
| Content | To do | |
| Admin, config and uploads | To do | |

## Summary of findings

| ID | Domain | Severity | Verdict | Title |
| --- | --- | --- | --- | --- |
| AUTH-1 | Auth | High | confirmed | Google sign-in joins an account that someone else registered with the same email |
| AUTH-2 | Auth | Medium | likely | Password reset code can be guessed over time |
| AUTH-3 | Auth | Medium | confirmed | A user account with an organization's email or phone blocks the organization from signing in |
| AUTH-4 | Auth | Low | likely | Google sign-in is not tied to the browser that started it |
| AUTH-5 | Auth | Informational | likely | Sign-up and the reset form reveal which emails are registered |
| AUTH-6 | Auth | Low | likely | A password reset leaves every signed-in device signed in |

---

## Auth and sessions

**Files read:** `routes/api/auth.php`, `app/Http/Controllers/Auth/AuthController.php`, `app/Http/Controllers/Auth/SessionController.php`, `app/Services/Auth/AccountLoginService.php`, `app/Services/Auth/PasswordResetCodeService.php`, `app/Services/Auth/GoogleSignInCodeService.php`, `app/Services/Auth/AccountSessionService.php`, `app/Models/PersonalAccessToken.php`, `app/Http/Requests/Users/StoreUserRequest.php`, `app/Http/Requests/Auth/SendPasswordResetCodeRequest.php`, and the rate limiters in `AppServiceProvider`.

### AUTH-1: Google sign-in joins an account that someone else registered with the same email

- **Severity:** high. **Verdict:** confirmed.
- **Trace:**
  1. `POST /api/users` is open to guests. `StoreUserRequest` accepts any email, and login never checks `email_verified_at`.
  2. `GET /api/auth/google/callback` runs `User::firstOrCreate(['email' => $googleUser->getEmail()], [...])` in `AuthController::handleGoogleCallback`.
  3. When a row with that email already exists, it is returned as is. Google's `email_verified` flag, the stored `social_id`, and the account's own `email_verified_at` are never checked. The existing password is kept.
- **Attack:** someone signs up with `victim@example.com` and a password they choose. They cannot open the victim's mailbox, but they don't need to. Later, the real owner of that address signs in with Google and lands in the same account. The attacker can still sign in with their password and sees everything the victim does there (wallet, bookings, messages, cards).
- **Proof:** a local test registered a user with an email and a password, ran the Google callback for the same email, got that same account id from `/api/auth/google/exchange`, and then signed in with the first password.
- **Fix:**
  - Link Google to an existing account only when that account's email is already verified, or when its `social_id` already matches Google's id.
  - Otherwise, don't link: answer `google_login_failed` with a message asking the person to sign in with their password, or verify the account by email first.
  - When an account is linked for the first time, revoke its other tokens and set a new random password.
  - Read Google's `email_verified` claim (`$googleUser->user['email_verified']`) and refuse the sign-in when it is false.
  - Store `social_id` on linking and compare it on later sign-ins.

### AUTH-2: Password reset code can be guessed over time

- **Severity:** medium. **Verdict:** likely.
- **Trace:** `POST /api/auth/password/reset-code/verify` and `POST /api/auth/password/reset` check a 5-digit code (`PasswordResetCodeService`, `random_int`, valid for 5 minutes, stored hashed). There is no count of wrong tries for a code. The only limit is `throttle:one-time-codes`: 5 a minute per email and 20 a minute per IP. Sending a new code shares the same limit.
- **Attack:** an attacker who knows a user's email asks for a code, then tries codes at the allowed rate, asking for a fresh code when one expires. That is about 7,200 guesses a day against 100,000 possible codes. The chance of a hit is about 7% a day for each account, and higher with several IPs, since the per-email limit is the real bound. A hit lets them set the password and take the account.
- **Fix:**
  - Use 6 digits or more.
  - Store a wrong-try count with the code, and delete the code after 5 wrong tries.
  - Add a daily cap per email for both sending and checking codes, for example 10 a day.
  - Revoke the account's tokens after a successful reset (AUTH-6).

### AUTH-3: A user account with an organization's email or phone blocks the organization from signing in

- **Severity:** medium. **Verdict:** confirmed.
- **Trace:**
  1. `StoreUserRequest` checks that `email` is unique in `users` only, and does not check `phone` for uniqueness at all.
  2. `AccountLoginService::findAccount` looks up a `User` by email or phone first, and looks at `Organization` only when no user matches.
- **Attack:** anyone can sign up as a user with an organization's public email or phone. From then on, the organization's own login finds the user row, the password doesn't match, and the organization gets 401. The organization cannot sign in until an admin removes the user. Two users sharing a phone number cause the same problem for each other.
- **Proof:** a local test created an organization, then a user with the same email. The organization's correct password then got 401.
- **Fix:**
  - Keep login identifiers unique across both tables: check `organizations.email` and `organizations.phone` in `StoreUserRequest`, and `users.email` and `users.phone` in the organization sign-up request.
  - Add a unique index on `users.phone` after cleaning up duplicates.
  - Optionally, let the client send the account type at login so the lookup is never ambiguous.

### AUTH-4: Google sign-in is not tied to the browser that started it

- **Severity:** low. **Verdict:** likely.
- **Trace:** `AuthController` calls `Socialite::driver('google')->stateless()` for both the redirect and the callback, so no `state` value ties the callback to the browser that began the sign-in.
- **Attack:** an attacker starts Google sign-in with their own Google account, stops at the callback, and gets a victim to open that callback link. The victim's frontend then receives a code for the attacker's account and signs in to it. If the victim doesn't notice, what they enter (cards, messages, payment details) is saved in the attacker's account. The one-time code added in Phase 1 limits this, because the code expires in 2 minutes and works once.
- **Fix:** keep the flow stateless on the API, but have the frontend create a random `state`, keep it in its own storage, send it through `/api/auth/google/redirect?state=...` (passed on with `->with(['state' => ...])`), and refuse a callback whose `state` doesn't match before it calls `/api/auth/google/exchange`.

### AUTH-5: Sign-up and the reset form reveal which emails are registered

- **Severity:** informational. **Verdict:** likely.
- **Trace:** `SendPasswordResetCodeRequest` validates `email` with `exists:users,email`, so an unknown email gets a 422 saying so. Sign-up answers "The email has already been taken." Both are rate limited.
- **Impact:** someone can check whether a person has an account, which helps targeted phishing and AUTH-1.
- **Fix:** have the reset endpoint always answer 200 with the same message, and send a code only when the email exists. The sign-up message is usual and can stay.

### AUTH-6: A password reset leaves every signed-in device signed in

- **Severity:** low. **Verdict:** likely.
- **Trace:** `PasswordResetCodeService::resetPassword` updates the password and deletes the code, but leaves the account's tokens in place. A password change from the profile already revokes the other tokens (Phase 1).
- **Impact:** a person who resets their password because someone else got into their account stays exposed. Whoever is already signed in keeps their token for up to 90 days.
- **Fix:** after the new password is saved, delete the account's tokens (`$user->tokens()->delete()`), and say so in the reset success message.

### Checked and sound

- Signing out one device (`SessionController::destroy`) is scoped to the caller's own tokens, so one account cannot end another's session.
- Tokens expire after 30 days unused or 90 days at most, and each account keeps at most 10 devices.
- Logout deletes the current token. The Google code is single use under a lock (fixed in PR #52).
- Passwords are hashed by the model casts, and banned or inactive accounts cannot sign in or redeem a Google code.
- A password change from the profile revokes the account's other tokens (Phase 1). The reset flow does not (AUTH-6).
