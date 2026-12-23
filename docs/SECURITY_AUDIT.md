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
| Auth and sessions | Done | 1 high, 2 medium, 1 low, 1 informational (1 rejected) |
| Users | Done | 3 medium, 1 low |
| Billing | Done | 2 medium, 1 low |
| Marketing | Done | 1 medium, 2 low |
| Organizations | Done | 2 medium, 2 low |
| Services | Done | 3 medium, 1 low |
| Cards | Done | 1 low |
| Messaging | Done | 2 low |
| Blog | Done | 1 low |
| Content | Done | 1 low |
| Admin, config and uploads | Done | 1 medium, 2 low, 1 informational |

## Where to start

32 findings: 1 high, 14 medium, 15 low and 2 informational. One more candidate, AUTH-6, was checked and rejected. These five give the most protection for the least work:

1. **AUTH-1:** stop Google sign-in from joining an existing account unless its email is verified, together with USERS-2 and ORG-2 (clear the verified flag when an email changes, ask for the current password).
2. **SVC-1 and MKT-1:** stop commissions being set from the request; drop `activity_id` and rate limit or stop paying for bare visits.
3. **USERS-1 and USERS-3:** stop any account from listing every user's email and phone, and hide family profiles until a request is accepted.
4. **ADM-1, SVC-2, BILL-2 and SVC-3:** one shared upload rule: an allow list of types, SVG saved as `.bin`, private storage until needed, rate limits and cleanup.
5. **BILL-1 and ORG-1:** run the booking time checks on paid bookings, and allow one review per user per organization.

## Summary of findings

| ID | Domain | Severity | Verdict | Title |
| --- | --- | --- | --- | --- |
| AUTH-1 | Auth | High | fixed (Phase 1) | Google sign-in joins an account that someone else registered with the same email |
| AUTH-2 | Auth | Medium | fixed (Phase 1) | Password reset code can be guessed over time |
| AUTH-3 | Auth | Medium | fixed (Phase 1) | A user account with an organization's email or phone blocks the organization from signing in |
| AUTH-4 | Auth | Low | fixed (Phase 6) | Google sign-in is not tied to the browser that started it |
| AUTH-5 | Auth | Informational | fixed (Phase 4) | Sign-up and the reset form reveal which emails are registered |
| AUTH-6 | Auth | None | rejected | A password reset leaves every signed-in device signed in (not true; see the section) |
| USERS-1 | Users | Medium | fixed (Phase 4) | Any signed-in account can list every user's email and phone |
| USERS-2 | Users | Medium | fixed (Phase 1) | Changing the email keeps it marked verified and needs no password |
| USERS-3 | Users | Medium | fixed (Phase 4) | A family request reveals a user's phone and birth date before they accept |
| USERS-4 | Users | Low | fixed (Phase 4) | The same ID number can register many accounts |
| BILL-1 | Billing | Medium | fixed (Phase 3) | A paid booking skips every check on the chosen time |
| BILL-2 | Billing | Medium | fixed (Phase 2) | Checkout stores up to 10 files of any type per call, with no rate limit and no cleanup |
| BILL-3 | Billing | Low | fixed (Phase 6) | A promoter can use their own referral code on their own purchases |
| MKT-1 | Marketing | Medium | fixed (Phases 3 and 6) | Anyone can earn a promoter visit commissions by sending requests from new IP addresses |
| MKT-2 | Marketing | Low | fixed (Phase 6) | Organizations get a server error when they use a coupon |
| MKT-3 | Marketing | Low | fixed (Phase 3) | The signed-in visit counter adds one on every call |
| ORG-1 | Organizations | Medium | fixed (Phase 5) | One user can post unlimited reviews for any organization without a booking |
| ORG-2 | Organizations | Medium | fixed (Phase 1) | An organization's email and password change without its current password, and the new email stays verified |
| ORG-3 | Organizations | Low | fixed (Phase 4) | The public organization profile shows sign-in data and internal fields |
| ORG-4 | Organizations | Low | accepted (owner decision) | Organizations can publish their own offers as active |
| SVC-1 | Services | Medium | fixed (Phase 3) | Any account can rewrite any promoter activity, and its commission, through a service order |
| SVC-2 | Services | Medium | fixed (Phase 2) | Files sent through service forms keep an HTML or SVG extension and are served from the API domain |
| SVC-3 | Services | Medium | fixed (Phase 2) | Service orders are free to create, unlimited, and accept any file type |
| SVC-4 | Services | Low | fixed (Phase 5) | The public service contact form has no rate limit and alerts every admin each time |
| CARD-1 | Cards | Low | fixed (Phase 6) | A card that is switched off can still be read by its id |
| MSG-1 | Messaging | Low | fixed (Phase 5) | Any account can open a conversation with anyone and then send them notifications with any text, even after being blocked |
| MSG-2 | Messaging | Low | fixed (Phase 5) | The public contact form has no rate limit |
| BLOG-1 | Blog | Low | fixed (Phase 6) | Users can comment on draft and archived articles, and anyone can read those comments |
| CONT-1 | Content | Low | fixed (Phase 5) | Anyone can sign any email up for the newsletter, and members cannot unsubscribe themselves |
| ADM-1 | Uploads | Medium | fixed (Phase 2) | SVG uploads keep their extension and are served from the API domain |
| ADM-2 | Config | Low | fixed (Phase 6) | Error answers include internal exception messages, and the deploy guide does not switch debug off |
| ADM-3 | Admin | Low | accepted for now (owner decision) | Every admin can change or delete any other admin, including super admins |
| ADM-4 | Config | Informational | fixed (Phase 6) | The CORS settings allow localhost with credentials and cover only one path |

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

- **Severity:** none. **Verdict:** rejected.
- **Why it was raised:** `PasswordResetCodeService::resetPassword` saves the new password without deleting tokens itself.
- **Why it does not hold:** the `HasDeviceSessions` trait on both account models listens for any saved password change and deletes the account's other tokens. A reset has no signed-in caller, so it deletes them all. `tests/Feature/Auth/DeviceSessionsTest.php` already covers this ("signs out every device when the password is reset with a code").
- **Fix:** none needed.

### Checked and sound

- Signing out one device (`SessionController::destroy`) is scoped to the caller's own tokens, so one account cannot end another's session.
- Tokens expire after 30 days unused or 90 days at most, and each account keeps at most 10 devices.
- Logout deletes the current token. The Google code is single use under a lock (fixed in PR #52).
- Passwords are hashed by the model casts, and banned or inactive accounts cannot sign in or redeem a Google code.
- Any saved password change, from the profile or a reset code, signs out the account's other devices (`HasDeviceSessions`).

---

## Users

**Files read:** `routes/api/users.php`, `app/Http/Controllers/Users/UserController.php`, `EmailVerificationController.php`, `FamilyMemberController.php`, `TodoController.php`, every request in `app/Http/Requests/Users/`, `app/Services/Auth/EmailVerificationTokenService.php`, and `app/Models/User.php`.

### USERS-1: Any signed-in account can list every user's email and phone

- **Severity:** medium. **Verdict:** confirmed.
- **Trace:** `GET /api/users/lookup` (and the old `/api/users-for-center`) sits under `auth:sanctum` only. `SearchUsersRequest::authorize()` returns true. `UserController::usersForCenter` returns `id, name, email, image, phone` for every user with the `user` role whose name, email or phone matches `LIKE %query%`. The query is not escaped, so `%` or `@` matches everyone.
- **Attack:** any user or organization signs in, calls `/api/users/lookup?query=%25`, and pages through the email and phone number of every user on the platform.
- **Proof:** a local test signed in as an ordinary user and got all users back, with their emails, from `?query=%`.
- **Fix:**
  - Allow this route only to the accounts that need it. The name says centers, so organizations (and admins) only, for example with a form request `authorize()` that checks the account type.
  - Escape `%` and `_` in the search term, and ask for at least 3 characters.
  - Return the phone and email only on an exact match, or not at all, if the picker only needs a name and picture.

### USERS-2: Changing the email keeps it marked verified and needs no password

- **Severity:** medium. **Verdict:** confirmed.
- **Trace:** `PUT /api/users/{id}` with `UpdateUserRequest` accepts `email` and `password` from the user themselves without the current password. `UserController::update` saves them and never clears `email_verified_at`.
- **Attack:**
  - Anyone holding a stolen token (a shared device, a leaked token) can set a new email and password, take the account over for good, and receive its reset codes.
  - The new email shows as verified though nobody proved they own it. That also undoes the obvious fix for AUTH-1: an attacker could set their email to a victim's unused address and look verified when the victim later signs in with Google.
- **Proof:** a local test changed a verified user's email and password with no current password; the email stayed verified.
- **Fix:**
  - Ask for `current_password` when the email or password changes (the `checkPassword` endpoint already exists for this).
  - When the email changes, clear `email_verified_at` and send a new verification link, or keep the change pending until the new address is confirmed.
  - Send a notice to the old address when the email changes.

### USERS-3: A family request reveals a user's phone and birth date before they accept

- **Severity:** medium. **Verdict:** confirmed.
- **Trace:** `POST /api/family-members` takes any `family_member_id`. `FamilyMemberController::store` creates a pending link and returns it with `member:id,name,image,birth_date,phone,gender` loaded. `index` returns the same columns for pending links in both directions.
- **Attack:** any user sends requests to user ids one after another and collects each person's phone and birth date, without the other person ever accepting. Each request also sends the target a notification, and there is no rate limit, so it can be used to spam people.
- **Proof:** a local test sent one request and found the target's phone and birth date in the response.
- **Fix:**
  - Show only `id, name, image` while a link is pending, and the full profile only once it is accepted.
  - Add a rate limit on sending requests, for example 10 an hour per user.

### USERS-4: The same ID number can register many accounts

- **Severity:** low. **Verdict:** confirmed.
- **Trace:** `StoreUserRequest` checks `id_number` with `unique:users,id_number`, but `UserController::store` saves it with `Hash::make`. A bcrypt hash is different every time, so the unique check compares the plain number with hashes and never matches.
- **Impact:** a person can open many accounts with one national ID, which matters if the ID is meant to limit offers, cards or referrals to one per person. Referral credit (see Marketing) could be farmed this way.
- **Fix:** store a keyed hash that is the same every time, such as `hash_hmac('sha256', $idNumber, config('app.key'))`, in a column with a unique index, and check uniqueness against that value.

### Checked and sound

- Sign-up cannot set `role` unless an admin sends it, and only admins can change `role` and `status`.
- `GET /api/users/{id}` gives other accounts only `id, name, image`. Password checks are limited to the account itself.
- Email verification tokens are random, stored as a hash, compared in constant time and expire after 48 hours.
- Todos are scoped to their owner on every route. Family links can only be accepted or rejected by the person they were sent to, and deleted by either side.
- **Note for later domains:** `password`, `remember_token` and `email_verification_token` are hidden on the user model, but `id_number` (a hash), `social_id` and `email_verification_expires_at` are not. Any route that returns a whole user model to someone else would leak them; later domains check for this.

---

## Billing

**Files read:** `routes/api/billing.php`, every controller in `app/Http/Controllers/Billing/`, every request in `app/Http/Requests/Billing/`, `CheckoutService`, `Checkout/CartBuilder`, `PendingOrderFileStore`, `ProcessBookPaymentService`, `ProcessCardsPaymentService`, `WithdrawRequestService`, `WalletService`, `app/Jobs/Billing/FulfillInvoiceJob.php`, `app/Support/Helpers/UploadExtension.php`, and `app/Models/Wallet.php`.

### BILL-1: A paid booking skips every check on the chosen time

- **Severity:** medium. **Verdict:** likely.
- **Trace:**
  1. `POST /api/payment/create-session` with `data_type=book` validates only `start_time` as `date|after:now` (`CreateCheckoutRequest`).
  2. `CartBuilder::booking` checks that the organization takes paid bookings, and nothing about the time.
  3. After payment, `ProcessBookPaymentService::processBookPayment` calls `Appointment::create` with that time directly.
  The free booking route goes through `slotIsTaken`, working hours and blocked times (fixed in PR #52); this path uses none of them.
- **Impact:** a user can pay for a time that is already booked, blocked by the organization, or outside its working hours, and the booking is created anyway. The organization then has two people at once or a booking on a day it closed, and the money is already in its pending balance.
- **Fix:** run the same time checks as the free booking flow in `CartBuilder::booking`, before the Stripe session is created, and again in `ProcessBookPaymentService` under a lock. If the time was taken while the user paid, mark the invoice for refund instead of creating the booking.

### BILL-2: Checkout stores up to 10 files of any type per call, with no rate limit and no cleanup

- **Severity:** medium. **Verdict:** likely.
- **Trace:**
  1. `POST /api/payment/create-session` has no `throttle` middleware. `CreateCheckoutRequest` allows `files` (up to 10) with only `file|max:5096`, so any file type up to about 5 MB each.
  2. `CheckoutService::createServiceOrder` passes them to `PendingOrderFileStore::store`, which moves them into `public/uploads/service-tracking` before payment, under the client's own file name plus a unique suffix.
  3. Each row gets `expires_at` one day later, but no scheduled command deletes expired files or unpaid orders.
  4. Each call also creates an invoice, a service order and a Stripe Checkout session.
- **Impact:** any signed-in account can upload about 50 MB per request without paying, as often as it likes, until the disk is full. The files are public in the web root. Executable extensions are renamed to `.bin`, but types such as SVG are kept, which is covered in the uploads part of this audit.
- **Fix:**
  - Add a rate limit to the checkout route, for example 10 a minute per account.
  - Allow only the file types orders need (`mimes:pdf,jpg,png,docx` or similar).
  - Keep pending files in private storage (`storage/app`) until the payment succeeds.
  - Add a scheduled command that deletes expired pending files, unpaid service orders and old `provisional_data` rows.

### BILL-3: A promoter can use their own referral code on their own purchases

- **Severity:** low. **Verdict:** needs_validation (depends on the business rule).
- **Trace:** `CartBuilder::withReferralDiscount` applies the discount of any active promoter's code, and `PromotionService::recordPurchase` logs a purchase commission for that promoter. Neither checks that the payer is not the promoter.
- **Impact:** a promoter gets their discount on everything they buy and also earns a purchase commission on it.
- **Fix:** if self-referral is not allowed, skip the discount and the commission when the promoter's account is the payer.

### Checked and sound

- The Stripe webhook verifies the signature, and the Stripe library refuses to verify when `STRIPE_WEBHOOK_SECRET` is empty, so events cannot be forged when the secret is missing. Each event is handled once.
- Fulfillment runs only when the paid amount and currency match the invoice exactly, under a row lock, so a payment cannot be delivered twice or for less.
- Prices come from the database, never from the request. Paying for a deal order is limited to the order's owner, and booking payments to user accounts.
- Withdrawals lock the wallet and check the balance in the same transaction, so two requests at once cannot spend the same money. Approving or rejecting locks the request, so it is handled once.
- A wallet, its transactions and an invoice's status can be read only by their owner or an admin. All balance changes by hand are admin only.

---

## Marketing

**Files read:** `routes/api/marketing.php`, every controller in `app/Http/Controllers/Marketing/`, the requests in `app/Http/Requests/Marketing/` used by public and signed-in routes, `PromotionService`, `ReferralSignupService`, `CouponAuthorizationService`, `CouponUsageService` and `CouponValidationService`.

### MKT-1: Anyone can earn a promoter visit commissions by sending requests from new IP addresses

- **Severity:** medium (if visit commissions are paid out). **Verdict:** confirmed.
- **Trace:**
  1. `POST /api/promotion-activities` needs no sign-in and has no rate limit.
  2. `PromotionActivityController::store` refuses a visit only when the same IP visited the same promoter in the last 2 days (`PromotionService::visitedRecently`).
  3. `PromotionService::recordActivity` saves each other visit as active, with `commission_amount` set to the current `visit_ratio`. These amounts make up the promoter's earnings (`PromoterStatsService`).
- **Attack:** a promoter sends the request with their own code from many addresses (cheap proxies, or a single IPv6 network, which holds billions of addresses) and collects a commission for each one. The `country`, `device_type` and `browser` fields come from the request, so the dashboard shows whatever the sender chose.
- **Proof:** a local test sent 30 requests from 30 IP addresses with no token and got 30 paid visits.
- **Fix:**
  - Add a rate limit to the route (for example 30 a minute per IP and a few hundred a day per code).
  - Count visits only once a visitor does something real (signs up, verifies or buys), or pay no money for bare visits.
  - Check that the trusted proxy setting matches the Docker setup, so `getClientIp()` is the visitor's address and cannot be set with an `X-Forwarded-For` header.
  - Treat IPv6 addresses by their /64 network when checking repeats.

### MKT-2: Organizations get a server error when they use a coupon

- **Severity:** low (a feature that does not work, not a hole). **Verdict:** likely.
- **Trace:** `POST /api/coupons/check` lets any signed-in account in (`CheckCouponRequest::authorize()` returns true). `CouponController::check` passes `$request->user()` to `CouponAuthorizationService::authorize(User $user, ...)` and `CouponUsageService::apply(User $user, ...)`. For an organization that is an `Organization` model, so PHP throws a `TypeError`. The controller catches only `Exception`, so the answer is 500. The "organization uses its own coupon" branch in `authorizeOrganizationCoupon` can never run.
- **Fix:** accept `User|Organization` in both services and check the account type with `AccountAccess::type()` instead of the `account_type` column, then add a test for an organization using a coupon of type `organization` and `general`.

### MKT-3: The signed-in visit counter adds one on every call

- **Severity:** low. **Verdict:** likely.
- **Trace:** `POST /api/promoters/track-visit` (`PromoterTrackingController`) increments `promoters.total_visits` and logs an activity on every call, with no repeat check and no rate limit. It pays no commission.
- **Impact:** any signed-in account can inflate any promoter's visit count and fill the activities table.
- **Fix:** apply the same repeat check as the public route and a rate limit, or remove one of the two visit routes so there is one way to count a visit.

### Checked and sound

- The public activity route accepts only `visit`. Sign-ups and purchases are recorded by the server.
- A coupon can only be used by an account it was given to, and the per-user and total limits are checked (per-user fixed in PR #52). Seeing a coupon's code does not let anyone use it.
- Only an organization that holds a coupon can pass it on. Coupon recipients and their emails are shown to admins only.
- A promoter profile and its activities can be read only by the promoter or an admin. All coupon, newsletter, ratio and promoter management is admin only.
- **Related:** cheap sign-ups (USERS-4) and a sign-up commission that becomes active once an email is verified make sign-up commissions easy to farm too, if they are paid out.

---

## Organizations

**Files read:** `routes/api/organizations.php`, `OrganizationController`, `AppointmentController`, `OfferController`, `OrganizationReviewController`, `ReviewLikesCheckController`, the organization requests used by public and signed-in routes, `CreateOrganizationService`, `UpdateOrganizationService`, `AppointmentResponseService`, `CancelAppointmentService`, the organization fetch service, and `app/Models/Organization.php`.

### ORG-1: One user can post unlimited reviews for any organization without a booking

- **Severity:** medium. **Verdict:** confirmed.
- **Trace:** `POST /api/organization-reviews` checks only that the caller is a user (`StoreOrganizationReview::authorize`). `OrganizationReviewController::store` saves every review. The `organization_reviews` table has no unique key on `(user_id, organization_id)`, and nothing checks that the user ever booked with the organization. Each review updates the organization's `rating` and `reviews_count`, which decide the "top" lists.
- **Attack:** one account posts dozens of five-star reviews for its own organization, or one-star reviews for a competitor. With cheap sign-ups (USERS-4) it can be spread across many accounts.
- **Proof:** a local test posted five reviews from one user for one organization; all five were saved and counted.
- **Fix:**
  - Allow one review per user per organization: a unique index on `(user_id, organization_id)`, and update instead of insert when one exists.
  - Optionally, allow reviews only from users with a past confirmed or completed appointment at that organization.
  - Add a rate limit on posting reviews.

### ORG-2: An organization's email and password change without its current password, and the new email stays verified

- **Severity:** medium. **Verdict:** confirmed.
- **Trace:** `PUT /api/organizations/{id}` with `UpdateOrganizationRequest` accepts `email` and `password` from the organization itself, with no current password. `UpdateOrganizationService` saves them and leaves `email_verified_at` as it was. The new email is checked for uniqueness only among organizations, not users.
- **Impact:** the same as USERS-2. A stolen token is enough to take the account over for good, and the new address shows as verified though nobody proved they own it. Choosing a user's email as the new address also locks the organization out of its own login (AUTH-3).
- **Proof:** a local test changed a verified organization's email and password with no current password; the email stayed verified.
- **Fix:** ask for `current_password` for email and password changes, clear `email_verified_at` and send a new link when the email changes, check the email against `users` too, and send a notice to the old address. Sign-up allows passwords of 3 characters (`min:3`); raise this to at least 8 for both account types.

### ORG-3: The public organization profile shows sign-in data and internal fields

- **Severity:** low. **Verdict:** confirmed.
- **Trace:** `GET /api/organizations/{id}` (`OrganizationController::show`) returns the whole model to guests. The model hides only `password`, `remember_token` and `email_verification_token`.
- **Impact:** anyone can read `failed_attempts`, `last_login_at` and `last_seen_at` (when the organization signs in and whether someone is trying to guess its password), plus internal columns such as `verification_code`, `user_id`, `coupon_id`, `usage_limit` and `current_usage`.
- **Proof:** a local test read `failed_attempts` and `last_login_at` from the public profile as a guest.
- **Fix:** return a resource with an explicit list of public fields, and add the sign-in fields to `$hidden` on both account models. The unused `verification_code` column can be dropped.

### ORG-4: Organizations can publish their own offers as active

- **Severity:** low. **Verdict:** needs_validation (depends on whether admins must approve offers).
- **Trace:** `StoreOfferRequest` lets an organization send `status` (`waiting`, `active` or `expired`), and `OfferController::store` saves it. Admins have their own route to change an offer's status, which suggests review was intended. `GET /api/organizations/{id}/offers/all` also shows any signed-in account every offer of an organization, including waiting and expired ones.
- **Fix:** if offers need approval, ignore `status` from organizations and always start at `waiting`; limit the `all` list to the organization itself and admins.

### Checked and sound

- An organization can respond only to its own appointments (the service checks that the appointment belongs to it). Cancelling and deleting are limited to the user or organization in the appointment.
- An account's appointment list is limited to the account itself or an admin. Blocking times is limited to the organization.
- Profile updates, deletes and password checks are limited to the organization (or an admin for updates and deletes), and status, order and verification fields are admin only.
- Sign-up checks the email against both users and organizations, and saves only validated fields.
- A review can be deleted only by its author or an admin, and likes are unique per user and review. The list of liked reviews is shown only to the user themselves.
- The public booked-times calendar shows times and statuses only, no user details.

---

## Services

**Files read:** `routes/api/services.php`, `ServiceOrderController`, `ServiceTrackingController`, `ServiceFormSubmissionController`, `TempUploadController`, `ServicePageController`, `ServicePageContactMessageController`, their requests, `StoreServiceOrderService`, `TempUploadService`, `app/Models/ServiceFormField.php`, `PromoterStatsService`, and `docker/nginx/aram.conf`.

### SVC-1: Any account can rewrite any promoter activity, and its commission, through a service order

- **Severity:** medium. **Verdict:** confirmed.
- **Trace:**
  1. `POST /api/service-orders` accepts `activity_id` with only `exists:promotion_activities,id` (`StoreServiceOrderRequest`).
  2. `StoreServiceOrderService::store` loads that activity and updates it: `commission_amount` becomes the purchase ratio, `is_active` becomes false, and `country`, `ip_address` and `device_type` come from the request's `metadata`.
  3. Nothing checks that the activity belongs to the caller or to this order. `PromoterStatsService` adds up `commission_amount` for earnings whether the activity is active or not.
- **Attack:** a promoter collects cheap visit activities (MKT-1), then sends a free service order for each one, turning every visit commission into a purchase commission. Anyone can also overwrite another promoter's activities and their IP and country, which corrupts the reports.
- **Proof:** a local test had an unrelated user send a service order with another promoter's activity id. The activity's commission changed from the visit ratio to the purchase ratio, and its IP became the value the user sent.
- **Fix:** drop `activity_id` from the request. Record the referral on the server from the order's own `ref_code`, the way checkout does (`PromotionService::recordPurchase`), and credit the commission only when the order is paid.

### SVC-2: Files sent through service forms keep an HTML or SVG extension and are served from the API domain

- **Severity:** medium. **Verdict:** likely.
- **Trace:** `POST /api/service-forms/{form}/submissions` saves `file_upload` and `image_upload` fields with `$file->store('form_submissions/{id}', 'public')`. Laravel names the file after the extension it guesses from the content, so an HTML page is saved as `.html` (proved locally with `hashName()`). `ServiceFormField::getValidationRules` adds only `file`, plus `mimes` when an admin set them on the field. These uploads skip `UploadExtension`, which the rest of the code uses for exactly this reason. The `public` disk is served from `/storage` on the API domain.
- **Impact:** a user uploads an HTML or SVG file with a script, then sends the link (on the API's own domain) to an admin or another user. The script runs on that domain. The nginx sample config returns 404 for any `.php` other than `index.php`, so a `.php` upload does not run there; a server set up differently would run it.
- **Fix:**
  - Name these files with `UploadExtension::for($file)` like every other upload, and add `svg`, `xml`, `xhtml` and `svgz` to its list of extensions saved as `.bin`.
  - Give file fields a default list of allowed types when the admin sets none.
  - Serve user uploads with `Content-Disposition: attachment` and `X-Content-Type-Options: nosniff`, or from a separate domain.

### SVC-3: Service orders are free to create, unlimited, and accept any file type

- **Severity:** medium. **Verdict:** likely.
- **Trace:** `POST /api/service-orders` has no rate limit. `StoreServiceOrderRequest` allows any number of files of any type up to about 5 MB each (`files.*` is `file|max:5096`). `StoreServiceOrderService` writes them to `public/uploads/service-tracking` and sends a notification to every admin for each order. Sending no files makes the request fail with 500 (`foreach` on null), a separate bug.
- **Impact:** the same disk-filling risk as BILL-2, plus a stream of admin notifications. Executable extensions are renamed, but SVG is kept (SVC-2).
- **Fix:** add a rate limit, a limit on the number of files and an allow list of types (as `TempUploadService` already has), keep files in private storage, and treat a missing `files` field as an empty list.

### SVC-4: The public service contact form has no rate limit and alerts every admin each time

- **Severity:** low. **Verdict:** likely.
- **Trace:** `POST /api/service-messages` needs no sign-in, has no `throttle` middleware, and creates a notification for each admin. The request also accepts `status` from the sender.
- **Fix:** add a rate limit (the `newsletter` limiter is a good model), drop `status` from the public request, and consider a CAPTCHA if spam starts.

### Checked and sound

- A service order, its tracking, its files and form submissions can be read only by their owner or an admin, including the lookups by order and invoice.
- Only the owner can cancel their own tracking. All status, phase and admin changes are admin only.
- Temporary uploads check the file type against an allow list, are tied to the caller's own order, and can be deleted only by that order's owner.
- Public service pages show only active pages.

---

## Cards

**Files read:** `routes/api/cards.php`, `CardController`, `CardCategoryController`, `OwnedCardController`, `ListOwnedCardsRequest`, and the card parts of `ProcessCardsPaymentService` and `CouponUsageService`.

### CARD-1: A card that is switched off can still be read by its id

- **Severity:** low. **Verdict:** likely.
- **Trace:** the public lists (`GET /api/cards`, `/api/cards/featured`) show only `active` cards, but `GET /api/cards/{card}` (`CardController::show`) returns any card with its benefits, keywords and price.
- **Impact:** cards that are being prepared or were withdrawn can be read by guessing ids. They cannot be bought, because checkout accepts only active cards.
- **Fix:** answer 404 for inactive cards on the public route, unless the caller is an admin.

### Checked and sound

- An account's owned cards can be read only by the account itself or an admin.
- Cards are issued only after a payment that matches the invoice, or through a coupon the account was given, with the price taken from the database.
- All card and category management is admin only.

---

## Messaging

**Files read:** `routes/api/messaging.php`, `routes/channels.php`, `ConversationController`, `MessageController`, `NotificationController`, `ContactMessageController`, `SMSController`, their requests, `ConversationService`, `ChatService`, and `app/Http/Middleware/CheckApiKey.php`.

### MSG-1: Any account can open a conversation with anyone and then send them notifications with any text, even after being blocked

- **Severity:** low. **Verdict:** likely.
- **Trace:**
  1. `POST /api/conversations` lets the caller start a conversation with any account; the other participant's id is not even checked to exist (`StoreConversationRequest` has no `exists` rule).
  2. `POST /api/notifications` (`SendNotificationRequest::authorize`) allows any account that shares a conversation with the recipient, with free text and no length or rate limit.
  3. The check ignores blocks: `MessageController::store` refuses messages in a blocked conversation, but notifications still go through.
- **Impact:** anyone can push notifications with their own wording (for example a fake "payment problem, open this link") to any user or organization, and keep doing so after being blocked.
- **Fix:**
  - Refuse notifications when the conversation is blocked, limit `content` (for example 500 characters) and add a rate limit.
  - Consider letting only admins and the server send free-text notifications, and having user-to-user contact go through messages only.
  - Add `exists` checks for both participants when a conversation is created.

### MSG-2: The public contact form has no rate limit

- **Severity:** low. **Verdict:** likely.
- **Trace:** `POST /api/contact-messages` (and the old `/api/add-contact-message`) needs no sign-in and has no `throttle` middleware.
- **Fix:** add the same kind of limit as the newsletter sign-up (5 a minute per IP), together with SVC-4.

### Checked and sound

- Private broadcast channels check that the listener is a participant of the conversation or the owner of the account, and accept digit-only ids.
- Reading a conversation, its messages, and marking it read are limited to its participants. The sender of a message is always the caller and the receiver is always the other participant.
- Message attachments are limited to a short list of file types and go through the shared upload code.
- Notifications can be read only by their account or an admin. Bulk notifications and admin SMS are admin only.
- The internal SMS route compares its API key in constant time and refuses every request when no key is set.

---

## Blog

**Files read:** `routes/api/blog.php`, `ArticleController`, `ArticleCommentController`, `ArticleInteractionsController`, their requests, and `ArticleReactionService`.

### BLOG-1: Users can comment on draft and archived articles, and anyone can read those comments

- **Severity:** low. **Verdict:** likely.
- **Trace:** `StoreArticleComment` checks only that `article_id` exists, and `ArticleCommentController::index` lists the comments of any article id, so a draft's comments are public while the draft itself is not (`ArticleController::canSee`). `parent_id` is checked only for existence, so a reply can point at a comment on another article.
- **Impact:** the titles of unpublished work can leak through comment threads, and replies can show up under the wrong article.
- **Fix:** accept and list comments only for published articles (admins excepted), and require `parent_id` to belong to the same article.

### Checked and sound

- Drafts and archived articles, by id or by status, are visible to admins only. Public lists show published articles only, and authors are shown with their name and picture only (fixed in PR #52).
- Only users can comment and react, and only the author can edit a comment (fixed in PR #52).
- Reaction counts change under a row lock, one reaction per user and article.
- All article and category management is admin only.

---

## Content

**Files read:** `routes/api/content.php`, `MemberController`, `HomePageController`, `SlideController`, `VariableDataController`, `AboutController`, `CachePublicResponse`, and `resources/views/emails/newsletter.blade.php`.

### CONT-1: Anyone can sign any email up for the newsletter, and members cannot unsubscribe themselves

- **Severity:** low. **Verdict:** likely.
- **Trace:** `POST /api/members` saves any email straight away (`MemberController::subscribe`), with no confirmation mail. The only way to leave is the admin route `DELETE /api/dashboard/members/{id}`; the newsletter mail has no unsubscribe link.
- **Impact:** a person can be signed up without asking and then has no way to stop the mails, which hurts the sender's reputation with mail providers (including the Resend free plan) and goes against common anti-spam rules.
- **Fix:** send a confirmation link and add members only after it is opened, and put a signed unsubscribe link (`URL::signedRoute`) in every newsletter mail.

### Checked and sound

- Every public Content route only reads, apart from the newsletter sign-up, which is rate limited.
- Public lists show active slides, approved FAQs and active categories only. The public response cache never stores a signed-in reply and skips unknown query parameters (fixed in PR #52).
- The newsletter mail escapes its text before adding line breaks.
- All content editing is admin only.

---

## Admin, config and uploads

**Files read:** `app/Http/Middleware/CheckAdmin.php`, `app/Support/Auth/AccountAccess.php`, `app/Support/Helpers/UploadExtension.php`, `app/Services/Media/ImageService.php`, `UpdateOrganizationRequest`, `bootstrap/app.php`, `config/cors.php`, `config/sanctum.php`, `.env.example`, `docker-compose.yml`, `docker/nginx/aram.conf` and `docs/DEPLOYMENT.md`.

### ADM-1: SVG uploads keep their extension and are served from the API domain

- **Severity:** medium. **Verdict:** confirmed.
- **Trace:** `UploadExtension::for` saves a file under the extension guessed from its content, and renames only server-side script types (`php`, `html` and others) to `.bin`. SVG is not on that list. `UpdateOrganizationRequest` accepts `image` and `logo` as any `file`, and `ImageService::ImageUploaderwithvariable` moves them into `public/images/...` on the API domain. The organization's logo URL is then shown to everyone.
- **Attack:** an organization uploads an SVG "logo" that contains a script. Anyone who opens the logo URL (an admin reviewing organizations, for example) runs that script on the API's domain.
- **Proof:** a local test passed an SVG with a script, sent under the name `logo.png`, to `UploadExtension::for` and got `svg` back.
- **Fix:**
  - Add `svg`, `svgz`, `xml`, `xhtml`, `xht`, `mht` and `mhtml` to the list saved as `.bin`, or better, keep an allow list of extensions per upload (images: `jpg`, `jpeg`, `png`, `webp`, `gif`).
  - Validate `image` and `logo` with `image|mimes:jpg,jpeg,png,webp` on every request that takes them.
  - Have nginx send `X-Content-Type-Options: nosniff` for `/images`, `/uploads` and `/storage`, and a `Content-Security-Policy: default-src 'none'` header for those folders.
  - `ImageService` also keeps the client's own file name in the saved name. Clean it as `TempUploadService` does (letters, digits, `_` and `-` only).

### ADM-2: Error answers include internal exception messages, and the deploy guide does not switch debug off

- **Severity:** low. **Verdict:** likely.
- **Trace:** 64 places in `app/Http/Controllers` return `$e->getMessage()` in a 500 answer, whatever `APP_DEBUG` is. A database error then shows table and column names and parts of the query. `.env.example` sets `APP_DEBUG=true` and `APP_ENV=local`, and `docs/DEPLOYMENT.md` does not say to change them. With `APP_ENV=local`, the API docs at `/docs/api` are also public.
- **Fix:** answer 500 with a fixed message and log the exception instead, and add `APP_ENV=production`, `APP_DEBUG=false` and `LOG_LEVEL=warning` to the server `.env` list in `docs/DEPLOYMENT.md`.

### ADM-3: Every admin can change or delete any other admin, including super admins

- **Severity:** low. **Verdict:** likely.
- **Trace:** `AccountAccess::canManage` lets any admin manage any user, and `UpdateUserRequest` lets admins change `email`, `password`, `role` and `status`. `StoreUserRequest` lets an admin create a `super_admin`. `super_admin` has no powers beyond `admin`.
- **Impact:** one stolen admin token is enough to take over or remove every other admin account.
- **Fix:** decide what `super_admin` is for. If it is the owner, let only a super admin change or delete admins and create admins, and keep an audit log of admin actions on accounts.

### ADM-4: The CORS settings allow localhost with credentials and cover only one path

- **Severity:** informational. **Verdict:** likely.
- **Trace:** `config/cors.php` lists `http://localhost:3000` beside the live domains with `supports_credentials` true, and `paths` contains only `sanctum/csrf-cookie`, so browser calls to `/api/*` get no CORS headers.
- **Fix:** read the allowed origins from `.env` so production lists only the live domains, and add `api/*` to `paths` if the browser calls the API directly.
- **Correction (Phase 6):** `paths` already contains `api/*`; the audit read a filtered copy of the file. Only the origins needed a change.

### Checked and sound

- Every `/dashboard` route uses `auth:sanctum`, `checkAdmin` and the admin rate limit, and the admin check accepts only users with an admin role.
- php-fpm, Reverb, MySQL and Redis listen on 127.0.0.1 only, and the sample nginx config runs no PHP file other than `index.php`, so an uploaded `.php` cannot run there.
- nginx passes the client's address to php-fpm directly over FastCGI, so the IP used for rate limits cannot be set with a header.
- Deleting an old image takes only the file's base name, so it cannot reach outside its folder.

