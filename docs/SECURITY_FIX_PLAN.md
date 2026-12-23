# Security fix plan

This plan fixes the 32 findings in [SECURITY_AUDIT.md](SECURITY_AUDIT.md). The audit stays as the record of what was found; this file says in which order to fix it.

The fixes are grouped by risk, not by domain, so the most dangerous problems are closed first. Each phase is one branch and one PR, and the next phase starts only after the owner has reviewed the previous one. Finding IDs (for example AUTH-1) point to the audit, which has the full trace for each one.

## Contents

- [Rules for every phase](#rules-for-every-phase)
- [Order](#order)
- [Phase 1: Account takeover](#phase-1-account-takeover)
- [Phase 2: Uploads](#phase-2-uploads)
- [Phase 3: Money and commissions](#phase-3-money-and-commissions)
- [Phase 4: Personal data](#phase-4-personal-data)
- [Phase 5: Rate limits and spam](#phase-5-rate-limits-and-spam)
- [Phase 6: Smaller fixes](#phase-6-smaller-fixes)
- [Decisions for the owner](#decisions-for-the-owner)

## Rules for every phase

1. **Each finding gets a regression test** that fails without the fix. The local proofs from the audit become real Pest tests in `tests/Feature/Security`.
2. **Migrations are new files** with a working `down()`, checked with `migrate:fresh` and `migrate:rollback`.
3. **A security fix found while working on another phase goes in its own commit.**
4. **Guards:** clean-code-guard, test-guard and docs-guard run on the whole diff, with results in the PR.
5. **Frontend impact is listed in each PR.** No frontend code is touched from this repo.
6. **When a phase is merged,** its findings are marked fixed in `SECURITY_AUDIT.md`, with the PR number.

## Order

| Phase | Findings | Why here |
| --- | --- | --- |
| 1 Account takeover | AUTH-1, AUTH-2, AUTH-3, USERS-2, ORG-2 | The only high finding, and the ways to take over or lock out an account. |
| 2 Uploads | ADM-1, SVC-2, BILL-2, SVC-3 | Scripts that run on the API domain, and disk filling. One shared upload rule fixes all four. |
| 3 Money and commissions | SVC-1, MKT-1, MKT-3, BILL-1, BILL-3 | Commissions set from the request, and paid bookings that skip the time checks. |
| 4 Personal data | USERS-1, USERS-3, ORG-3, AUTH-5, USERS-4 | Emails, phones, birth dates and sign-in data shown to the wrong people. |
| 5 Rate limits and spam | ORG-1, MSG-1, MSG-2, SVC-4, CONT-1 | Fake reviews, notification spam and open public forms. |
| 6 Smaller fixes | MKT-2, ORG-4, CARD-1, BLOG-1, AUTH-4, ADM-2, ADM-3, ADM-4 | Low-risk bugs, leaks and settings. |

## Phase 1: Account takeover

**Status:** Done (PR #54). The unique index on `users.phone` waits for decision 1. AUTH-6 was dropped: the audit's claim did not hold.

**Findings:** AUTH-1 (high), AUTH-2, AUTH-3, USERS-2, ORG-2.

**Changes**

- **Google sign-in (AUTH-1):**
  - Refuse the sign-in when Google says the email is not verified (`$googleUser->user['email_verified']`).
  - Find the account by `social_id` first. When only the email matches, link Google only if that account's email is verified; otherwise redirect with an error code that tells the person to sign in with their password and verify their email first.
  - When Google is linked to an existing account for the first time, save `social_id` and `social_type` and revoke the account's other tokens.
- **Email and password changes (USERS-2, ORG-2):**
  - Ask for `current_password` when a user or organization changes `email` or `password`. Admins changing another account are exempt.
  - When the email changes, clear `email_verified_at` (and `email_verified` on organizations), send a new verification link, and send a notice to the old address.
  - Check a new organization email against `users` as well as `organizations`.
  - Raise the minimum password length to 8 for sign-up and changes, for both account types.
- **Password reset (AUTH-2):**
  - Use 6-digit codes, store a wrong-try count with each code, and delete the code after 5 wrong tries.
  - Add a daily cap per email for sending and checking codes.
- **Login identifiers shared across account types (AUTH-3):**
  - Check user sign-up against `organizations.email` and `organizations.phone_number`, and user profile changes the same way.
  - Check organization sign-up and changes against `users.phone`.
  - Add a unique index on `users.phone` once duplicates are resolved (decision below).

**Migrations:**
- Add `attempts` to `password_reset_tokens`.
- Add a unique index on `users.phone` (only after the owner decides how to handle duplicates).

**Frontend impact:**
- The profile and organization edit forms send `current_password` when changing email or password.
- Google sign-in can return a new error code for an existing unverified account.
- Reset codes become 6 digits.
- Signing up with a phone number or email that an organization uses now returns 422.

**Tests:** each audit proof for AUTH-1, AUTH-3, USERS-2 and ORG-2 as a failing-first test; a code is dead after 5 wrong tries; Google refuses an unverified Google email.

**Risks:** existing accounts that share a phone number need cleaning before the unique index. Users who signed up but never verified their email can no longer join that account through Google until they verify.

## Phase 2: Uploads

**Status:** Done (PR #55). SVG is refused everywhere (decision 3, the safer choice). The cleanup command deletes expired pending files only: unpaid service orders and `provisional_data` rows are kept, because deal orders wait unpaid for an admin's price and a late Stripe payment still needs its row. Files are refused by type rather than renamed; anything that gets past a route's rule is saved as `.bin`.

**Findings:** ADM-1, SVC-2, BILL-2, SVC-3.

**Changes**

- **One upload rule:**
  - Replace the deny list in `UploadExtension` with an allow list per kind of upload: images (`jpg`, `jpeg`, `png`, `webp`, `gif`) and documents (`pdf`, `doc`, `docx`, `xls`, `xlsx`). Anything else is refused, not renamed.
  - Clean client file names the way `TempUploadService` does (letters, digits, `_` and `-` only), in `ImageService` and `PendingOrderFileStore` too.
- **Validation:**
  - Use `image|mimes:jpg,jpeg,png,webp` for organization `image` and `logo` and every other image field.
  - Give checkout and service order `files` the document allow list and a limit of 5 files.
  - Give service form file fields a default allow list when the admin sets none.
- **Form submissions (SVC-2):** save with the shared naming code instead of `$file->store()`.
- **Pending files (BILL-2, SVC-3):**
  - Keep checkout and service order files in private storage (`storage/app/private`) until the order is paid or accepted, then move them to where they are shown.
  - Add a scheduled command that deletes expired pending files, unpaid service orders older than a day and old `provisional_data` rows.
  - Treat a missing `files` field on a service order as no files instead of answering 500.
- **Rate limits:** checkout and service orders each get a limit (for example 10 a minute per account).
- **Server:** in `docker/nginx/aram.conf`, send `X-Content-Type-Options: nosniff` and `Content-Security-Policy: default-src 'none'` for `/images`, `/uploads` and `/storage`, and note it in `docs/DEPLOYMENT.md`.

**Migrations:** none.

**Frontend impact:**
- Uploads of other file types now return 422.
- Checkout and service orders accept at most 5 files.
- Files uploaded before payment are no longer public until the order goes through.

**Tests:** SVG and HTML files are refused on every upload route; a PHP file is refused; the cleanup command deletes expired pending files and keeps attached ones; a service order without files succeeds; the rate limits answer 429.

**Risks:** files already on disk are not touched. Admins who rely on uploading SVG logos lose that, unless you want SVG for admins only (decision below).

## Phase 3: Money and commissions

**Status:** Done (PR #56). SVC-1, MKT-3 and BILL-1 are fixed. MKT-1 is fixed in part: visits are rate limited and counted once per visitor, but whether a bare visit still pays a commission waits for decision 4. BILL-3 waits for decision 5, so self-referral is unchanged. `/api/promoters/track-visit` was kept, with the same repeat check and limit as the public route, so the frontend needs no change.

**Findings:** SVC-1, MKT-1, MKT-3, BILL-1, BILL-3.

**Changes**

- **Service orders (SVC-1):** drop `activity_id` from `StoreServiceOrderRequest`. Record the referral on the server from a `ref_code`, as checkout does, and credit the purchase commission only when the order is paid.
- **Visits (MKT-1, MKT-3):**
  - Rate limit the public visit route (per IP and per referral code).
  - Treat IPv6 addresses by their /64 network when checking repeats.
  - Remove the signed-in `track-visit` route, or give it the same repeat check, so there is one way to count a visit.
  - Depending on the decision below, pay no commission for a bare visit, or only once it leads to a sign-up.
- **Paid bookings (BILL-1):**
  - Move the booking time checks (taken, blocked, working hours) into one method that both booking paths call.
  - Run it before the Stripe session is created and again, under a lock, when the payment arrives.
  - If the time was taken in between, mark the invoice for a refund and notify an admin instead of creating the booking.
- **Self-referral (BILL-3):** depending on the decision below, skip the discount and the commission when the payer is the promoter.

**Migrations:** possibly a `needs_refund` flag (or status value) on invoices for BILL-1.

**Frontend impact:**
- Service orders no longer take `activity_id`.
- Checkout for a booking returns 422 when the time is not free.
- `/api/promoters/track-visit` may be removed.

**Tests:** the SVC-1 and MKT-1 audit proofs as failing-first tests; a paid booking for a blocked or taken time is refused at checkout; a payment for a time taken in the meantime does not create a second booking.

**Risks:** promoter earnings shown today may include commissions set through SVC-1 and MKT-1; they are not recalculated unless you ask.

## Phase 4: Personal data

**Status:** Done (PR #57). The user lookup is for organizations and admins (decision 6, the safer choice). The models' `$hidden` lists were left as they are, because admins and the account itself still read those fields; the public organization profile hides them instead. `id_number_hash` is also hidden from every response.

**Findings:** USERS-1, USERS-3, ORG-3, AUTH-5, USERS-4.

**Changes**

- **User lookup (USERS-1):**
  - Allow `/api/users/lookup` (and its old alias) only to the accounts that need it (organizations and admins, per the decision below).
  - Escape `%` and `_` in the search term and require at least 3 characters.
  - Return email and phone only on an exact match.
- **Family requests (USERS-3):** show only `id, name, image` while a link is pending; show phone, birth date and gender only once it is accepted. Rate limit sending requests.
- **Public organization profile (ORG-3):** return an explicit list of public fields; add `failed_attempts`, `last_login_at`, `last_seen_at` and `verification_code` to `$hidden` on both account models, and `id_number` and `social_id` on users.
- **Reset form (AUTH-5):** always answer 200 with the same message, and send a code only when the email exists.
- **ID numbers (USERS-4):** store a keyed hash (`hash_hmac('sha256', $idNumber, config('app.key'))`) in a column with a unique index, and check uniqueness against it.

**Migrations:**
- Add `id_number_hash` to `users` with a unique index.
- Copy nothing over, because the existing bcrypt hashes cannot be turned into the new hash. Existing users keep their old value until they enter their ID number again.
- Drop the unused `organizations.verification_code` column.

**Frontend impact:**
- The center user picker may lose access for some account types.
- Pending family requests show fewer fields.
- The public organization profile loses internal fields.
- The reset form no longer says when an email is unknown.

**Tests:** the USERS-1, USERS-3 and ORG-3 audit proofs as failing-first tests; a second sign-up with the same ID number is refused.

**Risks:** if the frontend reads any field removed from the public organization profile, that screen needs updating. Duplicate ID numbers that already exist are not found.

## Phase 5: Rate limits and spam

**Status:** Done (PR #58). One review per user and organization is enough (decision 7, the less strict choice): reviews do not need a past appointment. New members confirm by email (decision 10, the suggested choice); members who signed up before this change count as confirmed. A newsletter goes only to confirmed members among the addresses the admin sends it to, and the answer counts the ones skipped. Limits: 10 reviews an hour per account, 20 notifications a minute per account, 3 public contact messages a minute and 20 a day per IP address, and 3 newsletter sign-ups a day per address.

**Findings:** ORG-1, MSG-1, MSG-2, SVC-4, CONT-1.

**Changes**

- **Reviews (ORG-1):** one review per user per organization (update when one exists), a rate limit on posting, and, depending on the decision below, reviews only from users with a past appointment there.
- **Notifications (MSG-1):**
  - Refuse notifications in a blocked conversation.
  - Limit `content` to 500 characters and rate limit sending.
  - Check that both participants exist when a conversation is created.
- **Public forms (MSG-2, SVC-4):** rate limit the contact form and the service contact form like the newsletter sign-up, and drop `status` from the public service contact request.
- **Newsletter (CONT-1):** add members only after they open a confirmation link, and put a signed unsubscribe link in every newsletter mail.

**Migrations:**
- A unique index on `organization_reviews (user_id, organization_id)`, after merging existing duplicates: keep the newest review from each user, then recalculate `rating` and `reviews_count`.
- Add `confirmed_at` to `members`.

**Frontend impact:**
- Posting a second review updates the first one.
- Newsletter sign-up shows "check your email" instead of "subscribed".
- Notifications longer than 500 characters return 422.

**Tests:** the ORG-1 audit proof as a failing-first test; a blocked participant cannot send a notification; an unconfirmed member gets no newsletter; the unsubscribe link removes the member.

**Risks:** merging duplicate reviews changes organization ratings.

## Phase 6: Smaller fixes

**Status:** In review (branch `fix/security-phase-6-smaller-fixes`). It also carries the owner's answers of Dec 23, 2026 (see Decisions): no shared phone numbers (unique `users.phone` and `organizations.phone_number`; the migration stops if duplicates exist instead of changing them), no commission for a bare visit, no discount or commission on a promoter's own code, no admin approval of offers (ORG-4 is accepted as it is), and `super_admin` keeps the same rights as `admin` for now (ADM-3 is accepted for now; every admin lookup now includes super admins). `api/*` was already in the CORS `paths`. Google sign-in passes a `state` back only when the frontend sends one, so the frontend works as before until it starts sending it.

**Findings:** MKT-2, ORG-4, CARD-1, BLOG-1, AUTH-4, ADM-2, ADM-3, ADM-4.

**Changes**

- **Organization coupons (MKT-2):** accept `User|Organization` in `CouponAuthorizationService` and `CouponUsageService`, and check the account type with `AccountAccess::type()`.
- **Offers (ORG-4):** depending on the decision below, start organization offers at `waiting`, and limit the full offer list to the organization and admins.
- **Cards (CARD-1):** answer 404 for inactive cards on the public route, except for admins.
- **Comments (BLOG-1):** accept and list comments only for published articles, and require `parent_id` to belong to the same article.
- **Google sign-in state (AUTH-4):** pass a `state` value from the frontend through the redirect and back, so the frontend can refuse a callback it did not start.
- **Error answers (ADM-2):** answer 500 with a fixed message and log the exception, and add `APP_ENV=production`, `APP_DEBUG=false` and `LOG_LEVEL=warning` to the server settings in `docs/DEPLOYMENT.md`.
- **Admin roles (ADM-3):** depending on the decision below, let only super admins create, change or delete admin accounts.
- **CORS (ADM-4):** read allowed origins from `.env` so production lists only the live domains, and add `api/*` to `paths` if the browser calls the API directly.

**Migrations:** none.

**Frontend impact:**
- Organizations can use coupons.
- Google sign-in sends and checks `state`.
- 500 errors no longer carry internal messages.

**Tests:** an organization can use an organization coupon; an inactive card returns 404 to guests; a comment on a draft is refused; an admin cannot change a super admin (if decided).

**Risks:** low. The CORS change can break the frontend if its domain is not listed in `.env`.

## Decisions for the owner

1. **Shared phone numbers (AUTH-3):** may two accounts share a phone number? If not, how should existing duplicates be handled before the unique index? **Answer:** No (Dec 23, 2026). Existing duplicates are not changed: the migration stops and counts them.
2. **Google and unverified accounts (AUTH-1):** refuse to link and ask for a password sign-in (suggested), or link and reset the password?
3. **SVG uploads (Phase 2):** refuse SVG everywhere (suggested), or allow it for admins only?
4. **Visit commissions (MKT-1):** pay nothing for bare visits (suggested), pay only when a visit leads to a sign-up, or keep paying with rate limits? **Answer:** Pay nothing for bare visits (Dec 23, 2026).
5. **Self-referral (BILL-3):** may a promoter use their own code on their own purchases? **Answer:** No (Dec 23, 2026).
6. **User lookup (USERS-1):** which accounts need `/api/users/lookup`: organizations, admins, or both?
7. **Reviews (ORG-1):** reviews only after an appointment, or one review per user is enough?
8. **Offers (ORG-4):** must an admin approve new organization offers? **Answer:** No (Dec 23, 2026).
9. **Super admins (ADM-3):** what is `super_admin` for? If it is the owner, only super admins manage admins. **Answer:** A role above admin, kept with the same rights as admin for now (Dec 23, 2026). The code changes when super admins need more rights.
10. **Newsletter (CONT-1):** confirmation by email for new members (suggested)?
