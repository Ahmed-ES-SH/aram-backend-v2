# Second bug fix plan

The reviews of the 11 integration plans on 2026-12-27 listed 81 problems. The notes written after the first round of fixes list 48 more, and 5 bugs from [the first plan](INTEGRATION_BUGS_PLAN.md) still wait for a decision. This plan checks all 134 against the code on `main` (`453b420`) and says how to fix each one without creating a new bug.

The owner asked for the fixes of groups 1 to 9 on 2026-12-28. The groups table shows where each one stands.

| Result of the check | Entries |
| --- | --- |
| Real, to fix | 114 |
| The same bug listed twice, merged | 10 |
| Dropped: already fixed, or meant to be that way | 10 |

Of the 114, 98 are ready to fix in groups 1 to 9. The other 16 wait in group 10 for a [choice by the owner](#choices-for-the-owner). Two bugs in groups 1 and 2 also need a choice.

**Reading the IDs.** `USER-101` is entry 1 of the 2026-12-27 list for Users. `USER-201` is the first Users note written after the first fixes. IDs without a hundred, such as `MKT-2`, are from the first plan.

**How the bugs were proved.** The list came from reading the code, and each entry was read again for this plan. No application test has been run yet. The parts that need only MySQL 8.0 and PHP 8.3 were run, and are marked **(run)**. Every other bug is proved by its test, which must fail before the fix (rule 2).

## Rules for every group

1. One branch and one pull request per group. A group that would pass about 400 changed lines of logic is split, as `CODING_RULES.md` asks. Groups merge in order.
2. **Write the test first and see it fail on `main`.** If it passes, the bug is not real: drop the fix and record that here.
3. **Pin today's correct behaviour before changing a file.** Each group names the behaviour to pin. Those tests must pass before and after the fix.
4. An existing test may not be changed to make a fix pass, except the ones this plan names.
5. A stricter rule applies to new or changed values only. A saved value that breaks the new rule must not stop its owner from saving other fields.
6. `null` for a column that cannot be null answers 422, as the first round did (`BILL-3`, `USER-13`). `null` for a nullable column clears it.
7. Data repairs are Artisan commands with a `--dry-run`, never part of a migration. New columns are nullable, in new migrations with a working `down()`.
8. A file is deleted only after the database change has committed, and never while a saved row still uses it.
9. The pull request updates the domain's file in `docs/integration-plan/` and lists every changed answer for the frontend. No frontend code is touched.

### What must pass before a group merges

- `vendor/bin/pint --test`, `php artisan migrate:fresh --env=testing`, `vendor/bin/pest` (the whole suite, 763 tests on 2026-12-24, plus the new ones), `php artisan route:list` and `php artisan scramble:analyze`.
- clean-code-guard, test-guard and docs-guard on the group's whole diff.
- The group's own gate, given below.
- The owner's word to merge.

**Undo.** Each group is one merge commit, so `git revert -m 1` takes it back. A group that needs more than that says so.

## Groups

| Group | Fixes | Branch | Why here | Status |
| --- | --- | --- | --- | --- |
| [1 Data loss](#group-1-data-loss) | 7 | `fix/data-loss` | Each day of editing can destroy files or rows | In review |
| [2 Payments](#group-2-payments) | 12 | `fix/payments` | A buyer can be charged twice | In review |
| [3 Accounts and privacy](#group-3-accounts-and-privacy) | 9 | `fix/accounts-privacy` | Lock-outs and leaked details | In review |
| [4 Uploads](#group-4-uploads) | 9 | `fix/upload-limits` | Most uploads over 2 MB fail on the server | In review |
| [5 Organizations and dates](#group-5-organizations-and-dates) | 12 | `fix/organizations-dates` | Wrong bookings, offers and coupons | In review |
| [6 Search and lists](#group-6-search-and-lists) | 15 | `fix/search-lists` | Shared causes across all domains | In review |
| [7 Input limits](#group-7-input-limits) | 10 | `fix/input-limits` | 500 answers that should be 422 | In review |
| [8 Service forms and trackings](#group-8-service-forms-and-trackings) | 13 | `fix/service-forms` | Builds on the page saving fixed in group 1 | In review |
| [9 Small fixes](#group-9-small-fixes) | 11 | `fix/small-bugs` | No dependency | In review |
| [10 After the choices](#group-10-after-the-choices) | 16 | one branch per choice | Waits for the owner | Waits for the owner's choices |

Dependencies: 3 before 5 (both change the organization requests), 4 before 8 (file rules), 1 before 8 (`ServicePageService`), 2 before the price correction in group 10. The rest are independent, but merge in order so each is tested on top of the last.

### Group 1: Data loss

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| SVC-101 High | `UpdateServicePageRequest` has no rule for `solution_section.features.*.id` or `testimonials.*.id`, so `validated()` drops the ids. `ServicePageService::updateSolutionSection()` and `updateTestimonials()` then delete every row and its image, and create rows whose URL points at the deleted file. | Add `nullable` rules for both ids. Match ids only among the page's own rows, as the code already does. Collect files to delete, leave out any file a kept or re-sent row still names, and delete the rest after the commit. |
| SVC-102 Medium | `feature_key` has no rule in either request, so it is always saved as `random0`, `random1`. | Add `nullable`, `string`, `max:50` (the column's length) to both requests. |
| SVC-202 High | `updateGallerySection()` finds gallery rows with `ServicePageGalleryImage::find($id)` and deletes the file named in the client's `path`. An edit of one page can change or delete another page's images. | Look rows up through `$servicePage->galleryImages()`. Take the file to delete from the row, never from the request. Ignore ids of other pages. |
| SVC-114 Low | `features.*.preview_image` and `testimonials.*.avatar` are only `nullable`: any file type is stored. | When the value is a file, apply `UploadRules::image()`. When it is text, apply `string`. |
| CONT-102 High | `WebsiteVideoController::updateVideo()` deletes the old file whenever `video_url` is sent, also when it is the same link. | Delete the old file only when the saved link changed and no other video uses it, after the commit. |
| CONT-209 Low | Clearing an About image with `null` leaves the file on disk. | Delete the old file after the save when the column became `null`. |
| CONT-101 High | `offers.category_id` and `coupons.category_id` cascade, so `CategoryController::destroy()` also deletes every offer and coupon of the category, with the coupons' usage records. | [Choice 1](#choices-for-the-owner). Recommended: answer 409 while it is the main category of an offer or a coupon. |

**What could break, and what prevents it**

- The dashboard may send a temporary id for a new row, such as `new-1`. An `integer` or `exists` rule would refuse the whole save. The id rule is therefore `nullable` only, and an id that isn't one of the page's rows creates a new row, as today.
- A dashboard that never sends ids re-sends each row with its old image URL. Its rows are still replaced, but the files must survive. That is why re-sent files are left out of the deletion.
- `ServicePage` answers are cached. Bulk deletes fire no model events, so the `VersionedCache::flush()` at the top of `update()` stays.
- Nearly every category is linked to an organization. Refusing for those links too would make deleting impossible, so they are removed with the category, as today. Only offers and coupons, which would be destroyed, block the delete.
- A 409 on a category delete changes the dashboard's flow. It copies the 409 that card and blog categories already answer.

**Tests that fail today:** save a page twice with ids and expect the same row ids, keys and image files; save without ids and expect the files to exist; edit page A with a gallery id of page B and expect B unchanged; save a video with its own link and expect the file; delete a category that has an offer and expect 409 with the offer still there.

**Pin first:** removing one feature deletes only its file; replacing an image deletes the old one; a new video file replaces the old file; a category without offers or coupons is deleted with its sub-category images and its links to organizations (`ContentUpdateTest` covers the images). `ServicePageRulesTest` and `ServicePageCacheTest` stay unchanged.

**Frontend:** `feature_key` starts to be saved. A category delete can answer 409. Nothing else changes.

**Damaged data:** `php artisan uploads:report-missing` lists the service page and website video rows whose file is missing, and changes nothing. Lost images must be uploaded again; nothing can restore them. Features saved as `random0` and so on get their real key when an admin saves them with one.

**Gate:** the missing-file report shows no new row after a full edit of a seeded page.

### Group 2: Payments

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| BILL-101 High | `CartBuilder::dealService()` allows a checkout while the order is `pending`, so one order can have two open payment pages. `ProcessServiceDealPayment` never checks the order again: both are charged and both are delivered. | In `ProcessServiceDealPayment`, read the order with `lockForUpdate()`. If that locked row is already `paid`, set this invoice to `refund_due`, log it as critical and stop, as `ProcessBookPaymentService::holdForRefund()` does. |
| SVC-201 Medium | The admin's invoice for an after-deal order stays `pending` forever, because the checkout makes its own invoice. Its `tax_amount` and `discount` are never charged. | When the deal is paid, cancel the order's earlier invoice if it is `pending` and has no `gateway_session_id`. What is charged is [choice 6](#choices-for-the-owner). |
| BILL-104 Medium | No route lists invoices, so `refund_due` and `needs_review` payments show only in the server log. | New admin route `GET /api/dashboard/invoices`, filtered by `status` and `invoice_type`, paginated. It shows, and changes nothing. |
| CARD-201 Medium | `CartBuilder::cards()` and `CardController::show()` check only the card's own `active`, so a card in a switched-off category can be opened and bought. | Use `Card::onPublicSite()` in both. Admins still see every card. |
| MKT-202 Medium | `PromotionService::creditPurchase()` runs `PromoterRatio::findOrFail(1)` inside the delivery transaction. A missing settings row stops a paid order from being delivered. `ReferralSignupService` fails on the same missing row. | A missing row means a commission of 0 and a logged error. |
| MSG-206 Medium | Services look up admin id 1 as the sender. Without that user, `$sender->id` fails, inside the paid transaction in `ProcessServicePayment` and `ProcessServiceDealPayment`. | `User::notificationSender()` returns the first admin. The recipients are the admins, so without one there is nobody to notify. |
| BILL-103 Low | `ProcessCardsPaymentService` records no `Transaction`, while services and bookings do. | Create one for the invoice's owner (`owner_id`, `owner_type`), in the same transaction. |
| BILL-105 Low | An admin's `GET /api/wallet` for an account that does not exist creates a wallet. | Answer 404 when the named account does not exist. An existing account still gets its wallet on the first read. |
| BILL-106 Low | The note of a rejected withdrawal is saved on the request only, which the account cannot read. | Save it in the failed transaction's `note` column too, which `GET /api/transactions` returns. |
| BILL-107 Low | `AdjustWalletRequest` has no maximum. Balances are `decimal(10,2)`, so a large amount answers 500. | Add `max:99999999.99`, and answer 422 when the new balance would pass it. |
| BILL-108 Low | `CreateCheckoutRequest` turns invalid JSON in `service_metadata` into `null` and saves an order without answers. | Answer 422 on invalid JSON. |
| BILL-202 Low | `CartBuilder` reads the refusal with `$refusal[app()->getLocale()]`, which fails for a language other than `ar` or `en`. | Fall back to English. |

**What could break, and what prevents it**

- **Deadlock.** The job already holds the invoice's lock, then takes the order's. Every other path must take them in that order. `StoreServiceOrderService::createInvoice()` locks only the order and inserts a new invoice, so it is safe. A route that locks the order and then updates its invoices would not be.
- **Stale read.** Inside the transaction MySQL can return the order as it was before the other payment committed. The check must use the row returned by the locking read, not one loaded earlier.
- **Retries.** The job runs up to 5 times. A `refund_due` invoice is in `Invoice::SETTLED_STATUSES`, so a retry stops, and `creditPromoter()` runs only for `paid`. No second commission, transaction or `orders_count`.
- **Late payments.** A `canceled` invoice whose payment arrives late is still delivered on purpose. Only an invoice that never had a Stripe session may be cancelled by SVC-201.
- **Cards already in a payment page** when their category is switched off are still delivered: the buyer has paid. The new check is in the checkout only.
- Refusing a second checkout while one is open would stop a buyer who closed the page from paying for an hour. This plan does not do that.

**Tests that fail today:** two invoices for one order both pay: expect one `paid`, one `refund_due`, one transaction, one commission, `orders_count` plus 1; run the job again for the second and expect no change; pay with no `promoter_ratios` row and with no admin id 1 and expect delivery; buy a card in a switched-off category and expect 422; pay a deal that has an admin invoice and expect that invoice `canceled`.

**Pin first:** a single deal payment, a repeated webhook, a late webhook for a canceled invoice, an amount mismatch and a booking whose time was taken. The existing cases of `FulfillInvoiceJobTest`, `StripeWebhookTest` and `CheckoutTest` stay unchanged. One fixture had to change: `checkoutCard()` in `CheckoutTest` made its category switched off, by the column's default, and CARD-201 refuses such a card.

**Frontend:** buyers of cards see a new row in their transactions. A second payment shows the status `refund_due`. Failed withdrawals carry a note. New admin list.

**Damaged data:** `php artisan invoices:report-double-deals` lists paid `deal_service` invoices of the same owner and amount as likely double payments. An invoice does not name its order, so an admin decides. `php artisan transactions:backfill-cards` adds the missing transaction of each paid card invoice, once per invoice; run it with `--dry-run` first.

**Gate:** the double payment test also runs with two real database connections, to prove the lock and the order of the locks. Then one test payment of each kind in Stripe's test mode.

### Group 3: Accounts and privacy

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| MKT-101 High | `PromotionService::recordPurchase()` copies the whole checkout metadata into the activity. `GET /api/promoters/me/activities` and `GET /api/promoters/{accountId}?activities=1` return it, with the buyer's booking notes and the visitor's `ip_address`. | A resource for promoters with a fixed list: `id`, `activity_type`, `ref_code`, `country`, `device_type`, `commission_amount`, `is_active`, `activity_at`, `created_at` and, for a purchase, its `data_type` and total. Admins keep the full record. |
| AUTH-101 High | `GoogleAccountResolver::resolve()` looks only at users. A Google sign-in with an organization's email creates a user, and sign-in by email looks at users first, so the organization is locked out. | Refuse with a new error code, `organization_email`, when no user has the email and an organization does. |
| AUTH-102 Medium | `VerifyPasswordResetCodeRequest` has `exists:users,email`, so the answer tells which emails are registered. | Remove the rule. `PasswordResetCodeService::status()` already answers an unknown email like a wrong code. |
| AUTH-103 Medium | Organization phones accept any text, but `AccountLoginService` accepts only `^\+?[0-9]{8,15}$`. Such an organization cannot sign in by phone. | Use that pattern in the three organization requests. On update, only when the phone changes. |
| AUTH-104 Medium | Reset codes work for users only. An organization has no way back in. | `send()` and `resetPassword()` look for a user, then an organization: the order sign-in uses. |
| USER-107 Medium | `ReverifiesChangedEmail` compares emails with case, `ConfirmsCurrentPassword` without. Changing only the case removes the verification without asking for the password. | Compare without case in both places of the trait. |
| ADM-101 Medium | The `admin` rate limit counts by id without the account type. Organization 1 can use up admin 1's limit. `family-requests` and `reviews` have the same key. | Add `AccountAccess::type()` to the three keys, as the other limiters do. |
| MKT-104 Medium | `CouponController::check()` returns the message of any exception with 400, so a database error's text can reach the client. | A `CouponRefused` exception for the coupon services' own refusals. Any other error is reported and answered by Laravel as 500 `Server Error`. |
| MKT-201 Low | `EmailVerificationController` activates the member's first activity of any type. | Only the `signup` activity. |

**What could break, and what prevents it**

- `creditPromoter()` reads `activity_id` from the provisional data, not from the activity, so hiding metadata cannot stop a commission. A test pins this.
- `Organization` has no `hashed` cast and `User` has one. `Hash::make()` is right for the organization and would be wrong for the user. Tests sign both in with the new password.
- Where an old user and organization share an email, the reset changes the user, the account that sign-in finds. The repair list below settles those by hand.
- `resetPassword()` for an account deleted after the code was mailed must answer "invalid code", not 404.
- An organization saved with a phone the new pattern refuses can still save its other fields.
- Every coupon refusal must keep its status and text. `MarketingFixesTest` and `MarketingIntegrityTest` cover most; add the missing ones before moving them to the new exception.
- `reset-code/verify` for an unknown email answers with `message` instead of `errors.email`. The frontend must show `message` there, as it does for a wrong code.

**Tests that fail today:** a promoter's activities hold no metadata, IP address or notes, at the new and the old URLs; Google sign-in with an organization's email creates no user; an unknown and a known email get the same answer at both reset steps; an organization resets its password and its old devices are signed out; `Ali@x.com` to `ali@x.com` keeps the verification; 300 calls by organization 1 leave admin 1 free; a forced query error at the coupon check answers 500 without the error's text.

**Pin first:** `AccountTakeoverTest`, `PasswordResetCodeTest`, `PromoterStatsTest`, and the admin's full activity list.

**Frontend:** a new Google error code, fewer fields for promoters, the reset error in `message`, and password reset for organizations.

**Damaged data:** `php artisan accounts:report-sign-in-problems` lists organizations whose email a user also has, and organization phones that cannot sign in. With `--fix-phones` it removes spaces and dashes from a phone when the result is unique among users and organizations. It never deletes an account.

**Gate:** the security tests in `tests/Feature/Security` pass unchanged.

### Group 4: Uploads

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| USER-101 High | The `Dockerfile` sets no PHP limits, so PHP's defaults apply: 2 MB a file and 8 MB a request. Nginx allows 50 MB. Every larger upload fails. | A `docker/php/uploads.ini` copied to `$PHP_INI_DIR/conf.d/`: `upload_max_filesize = 40M`, `post_max_size = 50M`, `max_file_uploads = 50`. |
| BLOG-201 Medium | Article images may be 40 MB, of any image type. | `UploadRules::image()` (5 MB, jpg, png or webp), in the same pull request as USER-101. |
| CONT-104 Medium | `UpdateVariableDataRequest::fileColumns()` uses `hasFile()`, which is false for a failed upload. The column gets no rule and is emptied. | Treat a failed upload as a file, so its rule answers 422. Read its type only when it is valid. |
| MSG-104 Medium | `ChatService::sendMessage()` has no transaction: if the attachment cannot be stored, the message stays without it. | Wrap both in a transaction. Delete the stored file if a later step fails. |
| MSG-106 Medium | The Nginx rule that sends `nosniff` and a sandbox policy for uploaded files covers `images`, `uploads`, `videos` and `storage`, not `attachments`. | A rule of its own for `attachments`: `nosniff` and no scripts, but no `sandbox`. |
| USER-201 Low | Profile pictures use their own rule with 4 MB. | `UploadRules::image()`. |
| ORG-201 Low | Offer images stop at 2 MB. | `UploadRules::image()`. |
| CONT-201 Low | `video_image` accepts gif and bmp. | `UploadRules::image()`. |
| CONT-202 Low | Text in an image field answers 422 in some routes and is ignored in others. | On update, ignore text in every image field, as `UpdateAboutContentRequest::imageRules()` does. On create, still answer 422. |

**What could break, and what prevents it**

- Raising the PHP limit alone would make the 40 MB article rule real. That is why both are in one pull request.
- A service page may carry 20 gallery images and two hero images, over PHP's default of 20 files. PHP drops the rest without an error, hence `max_file_uploads`. Their total must still stay under 50 MB; the dashboard has to save in two steps above that.
- Refusing text in every image field would break a dashboard that sends the saved link back. Ignoring it breaks no one.
- `UploadRules::image()` refuses gif and bmp, which profile pictures and article images accept today. Saved files stay as they are; only new uploads are checked.
- Live events are sent after the commit (`ShouldDispatchAfterCommit`), so a transaction in the chat cannot announce a message that was rolled back.
- A `sandbox` policy can stop the browser's own PDF viewer, and PDFs are opened from the chat. So `attachments` gets no `sandbox`; the API saves nothing there that a browser would run.

**Tests that fail today:** a failed upload in variable data answers 422 and keeps the old value; an attachment that cannot be stored leaves no message; a 6 MB or gif article image answers 422; a 4.5 MB profile picture is accepted.

**Pin first:** `UploadSafetyTest`, and a chat message with and without an attachment.

**Frontend:** article images over 5 MB, and gif or bmp files, answer 422. `conventions.md` (Files) says nothing about PHP's limits today; it gets the new ones.

**Undo:** rebuild the image after the revert.

**Gate:** Pest cannot see the server's limits. Build the image, check `php -i` in the container, and upload a 5 MB image, a 39 MB video and 22 page images through Nginx.

### Group 5: Organizations and dates

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| ORG-101 High | `CreateOrganizationService::storeOrganizationWithOffer()` saves `$request->input('offer')` unchecked, so a sign-up can set `status`, `usage_limit` and `number_of_uses` on its offer. | Use `$request->validated('offer')` without `image` and `categories`, which are saved separately. |
| ORG-102 High | `AppointmentService::whyNotOffered()` checks `booking_status` but not `status`, so an unpublished organization takes bookings, paid ones too. | Refuse unless the organization is `published`. |
| ORG-105 Medium | `Offer::scopePubliclyVisible()` checks only the end date: a future offer is public. | Also require `start_date` to be today or earlier, in Oman. |
| ORG-202 Medium | Offer dates use the UTC date, a day behind Oman from 00:00 to 04:00. | Use today's date in `app.booking_timezone` in the rules and in the scope. Offer dates are `date` columns too, so convert them like `birth_date` below. |
| ORG-103 Medium | `open_at` and `close_at` are text, and `FetchOrganizationsData` compares them as text with `H:i:s`. `09:00:00 <= 09:00` is false **(run)**. | Compare `TIME(column)` with the bound value itself: inside a prepared statement, `TIME(?)` is empty for `09:00:00` **(run)**. Admin forms accept `H:i` and `H:i:s` and save `H:i`. |
| ORG-104 Medium | A keyword id that does not exist answers 500. On update the other fields are already saved. | Check the ids in the three requests, whether sent as ids or as objects with an `id`. Save the update in one transaction, and delete replaced files after it. |
| ORG-203 Medium | `AppointmentController::blockTimes()` does not check its times: a bad one answers 500, and a past one is accepted. | Answer 422 when a complete item has a bad date or ends before it starts. Skip an item that has already ended in Oman. |
| MKT-102 High | A coupon with the end date `2027-02-28` is stored as midnight, so it ends as its last day begins. | In the check and in the active list, an end time of exactly 00:00:00 lasts to the end of that day in Oman. |
| MKT-103 Medium | An ISO date ending in `Z` passes the rules, and MySQL refuses it for a `datetime` column with error 1292 **(run)**. | Convert to UTC `Y-m-d H:i:s` before saving. |
| USER-104 Medium | `birth_date` accepts any format PHP can read. MySQL refuses `01/02/2000`, `1 January 2000` and ISO dates with `Z` **(run)**, so the answer is 500. | Convert to `Y-m-d` before saving. Answer 422 for a value with a time other than midnight. |
| ORG-108 Low | `offer.title` has no maximum on sign-up, and `offer.discount_value` none anywhere. | `max:255`, and the column's maximum. |
| ORG-205 Low | `UpdateOrganizationRequest` has a message for `rateing.max`, which matches no rule. | Remove it, and the same message in `StoreOrganizationRequest`: neither request takes a rating. |

**What could break, and what prevents it**

- `OrganizationFactory` sets no `status`, so the existing booking tests use unpublished organizations. They would fail with ORG-102. The factory gets `status => published`, and tests about unpublished organizations set theirs. The offers in `offerFor()` and `OfferRulesTest` used the UTC date for "today", which fails between 20:00 and 24:00 UTC with ORG-202, so they use Oman's date. No assertion changes.
- `whyNotOffered()` is also used by the checkout. It is not asked again when the payment arrives, so an organization unpublished in between still gets the paid booking.
- Without `status` in its data, a sign-up's offer gets the column's default, `active`, as today.
- Coupons already saved with a midnight end get one more day. No row changes. A coupon with any other end time keeps it. The check and the list use one shared method, so they cannot disagree.
- MySQL reads an offset such as `+02:00` and shifts it to the connection's time zone **(run)**. Converting to UTC in PHP gives the same result on the server, which runs in UTC.
- `TIME()` of text such as `9 AM` gives a wrong time, not an error **(run)**. A command lists such rows for an admin first.
- `blockTimes()` skips incomplete and duplicate items today, and answers 409 when nothing is left. Both stay. Past items are skipped the same way, because a page that blocks a whole day may send its past hours too.
- A browser east of UTC turns the birthday 2000-01-02 into `2000-01-01T22:00:00Z`. Converting that would save the wrong day without an error, so a date with a time answers 422 (500 today).
- No date cast is added to `birth_date`, coupons or offers, because a cast would change the format in every answer.

**Tests that fail today:** a sign-up with `offer[status]=expired` saves `active`; a booking and a paid booking at an unpublished organization answer 422; an offer that starts tomorrow is not public but its organization sees it; at 01:00 in Oman an offer may start today; `open_time=09:00:00` finds an organization that opens at `09:00`; an unknown keyword answers 422 and changes nothing; a coupon works at 23:00 in Oman on its last day and not a day later; `01/02/2000` and `1 January 2000` are saved, and `2000-01-01T22:00:00Z` answers 422.

**Pin first:** `BookingRulesTest`, `AppointmentRulesTest`, `OfferRulesTest` and the coupon date tests in `MarketingFixesTest`.

**Frontend:** future offers leave the public lists until they start. Bookings at unpublished organizations and bad keywords answer 422.

**Damaged data:** `php artisan organizations:report-suspect-data` lists offers whose use limit or count may have come from a sign-up, and opening hours that are not `H:i`. It changes nothing.

**Gate:** the date tests run with the clock set to 23:00, 01:00 and 05:00 in Oman.

### Group 6: Search and lists

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| CARD-101 High | `TextNormalizer::normalizeArabic()` changes `ئ` to `ي` and removes diacritics in the search term. `sqlNormalizeColumn()` does neither to the column, so a search for `عائلة` finds nothing **(run)**. Several files hold their own copy. | Do the same steps in both methods, from one shared list. Replace the copies in `User`, `Organization`, `ServicePage`, `KeywordController` and `OfferController` with the shared method. |
| CARD-102 Medium | `%` and `_` in a search act as wildcards. | One helper builds the `LIKE` value and escapes `\`, `%` and `_`. |
| USER-203, ORG-106, BILL-102, BILL-201, SVC-107 Medium | Page links leave out the filters, so page 2 shows other rows. An admin who follows a link in `GET /api/transactions` gets their own history. | Add the query once, in `ApiResponse::paginationResponse()`, and in the lists that return a paginator themselves (trackings, withdraw requests, reviews, articles). |
| SVC-106 Medium | An empty filter, such as `?min_price=`, answers 500 because the code asks `has()`, not `filled()`. | Use `filled()` in the four Services controllers and in `AppointmentController`. |
| MKT-107 Medium | Promoter search returns promoters whose account was deleted. | Add the list's condition (the account exists) to the search. |
| ADM-102 Low | `promotersCount` counts them too. | The same condition in the count. |
| MKT-108 Medium | The coupon date filter misses coupons that cover the whole range. `OfferController` has the same code. | A row matches when it starts by the range's end and ends after its start. A missing date has no limit. |
| ORG-107 Low | `GET /api/dashboard/offers` has no order, so pages can repeat rows. | Newest first, then by id. |
| MKT-110 Low | `GET /api/dashboard/promoters/top` leaves out `promoter_type`. | Add the field. |
| CONT-108 Low | An empty `limit_number` returns no columns. | Use the default of 30. |
| CONT-204 Low | The two `by-state` lists without `state` answer 404. | Validate `state`; answer 422. |

**What could break, and what prevents it**

- `User` already escapes its search. Escaping twice would break it, so its own escaping goes when it moves to the helper. `CodeReviewFindingsTest` and the user lookup tests cover this.
- Term and column must change together. A test runs every letter and mark in the shared list through both methods and compares.
- Some lists are cached. The query is added to the links when the answer is built, after the cache is read, so one visitor's parameters cannot reach another. `CachePublicResponse` keys on the whole query and skips parameters it doesn't know.
- More `REPLACE` calls make a search slower. These searches already read the whole table. Compare the time on 10,000 rows before and after; the fulltext searches are not touched. `REGEXP_REPLACE` would be shorter, but MySQL stops it with a timeout error on a long article **(run)**.
- An empty filter now means "no filter". That is a 500 today, so no client relies on it.

**Tests that fail today:** one search with `ئ`, one with stored diacritics and one with `%` per domain; `next_page_url` keeps every filter, in one data-driven test over the lists; each empty filter answers 200; a coupon that covers the range is found.

**Pin first:** the existing search tests in each domain, and the cache tests `ContentCacheTest` and `ServicePageCacheTest`.

**Frontend:** page links carry the filters. A frontend that adds them itself still works, because a repeated parameter keeps one value.

**Gate:** the query plan and time of the user, organization and article searches on seeded data are in the pull request.

### Group 7: Input limits

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| USER-102 Medium | `role` may be `null` in `StoreUserRequest`, and the column may not: 500, in the public sign-up too. | Drop `nullable`; answer 422. A sign-up without `role` stays a user. |
| USER-103 Medium | No maximum for name, country and email on sign-up, or country on update. | `max:255`. |
| USER-204 Low | `failed_attempts` and `last_login_at` have no type. | `integer`, `min:0`; `nullable`, `date`. |
| CARD-103 Medium | The same keyword twice answers 500 when a card is created. | Remove repeats before `attach()`. |
| CARD-104 Low | A price of 1,000,000 or an `order` over 2147483647 answers 500. | The columns' maximums: 999999.99 and 2147483647. |
| MKT-109 Medium | A percentage coupon can be over 100, and large values or ratios answer 500. | At most 100 for a percentage, else the column's maximum. |
| CONT-105 Low | `null` for an FAQ's `is_visible` or a social account's `*_state` answers 500. | Answer 422. |
| CONT-106 Low | About titles, footer titles, social fields and `aspect_ratio` over 255 characters answer 500. | `max:255`. |
| CONT-110 Low | About texts cannot be emptied. | Allow `null` where the column is nullable. |
| MSG-101 High | Reverb refuses requests over 10,000 bytes. About 1,300 Arabic letters pass that (9,192 bytes before the rest of the event) **(run)**, so a longer message is saved but never goes out live. Over 65,535 bytes the answer is 500. | `max:5000` for chat messages and bulk notifications. Raise `REVERB_MAX_REQUEST_SIZE`'s default to 100,000. |

**What could break, and what prevents it**

- 5,000 emoji take 70,092 bytes in the event **(run)**, so 100,000 leaves room for the sender's details.
- `UpdateCouponRequest` compares with the saved `benefit_type` when it isn't sent. A saved coupon over 100 can still change its other fields (rule 5).
- Saved messages over 5,000 characters stay readable. No column changes.
- The limits come from the migrations, not from guesses. Each is checked at its maximum and one above.

**Tests that fail today:** one data-driven test per request: the maximum is accepted, one more answers 422, and `null` answers 422. A 5,000 letter message is sent live with a payload under the limit.

**Pin first:** a create and an update with ordinary values in each request.

**Frontend:** 422 where the answer was 500. The chat box needs a 5,000 character limit.

**Undo:** the Reverb container has to be created again to read the old limit.

**Gate:** a 5,000 letter message arrives live in a running Reverb.

### Group 8: Service forms and trackings

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| SVC-103 High | Saving a page with its `form` runs `mapFieldData()`, which writes `validation_rules` and `options` again, so rules set through the field routes are lost. A `form` without `fields` deletes every field. | Keep both unless the body sends them or the field's type changes. Touch fields only when `fields` is sent. |
| SVC-105 Medium | Missing section texts answer 500, because the columns are `NOT NULL`. | On create, require the texts of each section that has any content. |
| SVC-104 Low | `solution_section.preview_image` has no column. | Remove the rule and the `$fillable` entry, so it is ignored. |
| SVC-108 High | A Word or Excel type in `mime_types` refuses every file, because the code uses the part after `/` as an extension. | Use the `mimetypes` rule, with `image/jpg` read as `image/jpeg`. |
| SVC-109 Medium | A `pattern` with `/` breaks the rule **(run)** and answers 500. A choice with a comma is always refused. | Escape the delimiter and pass rules as arrays; use `Rule::in()`. Refuse a pattern that does not compile when the field is saved. |
| SVC-110 Medium | `null` for `is_active`, `is_required`, `order`, `status` or `current_phase` answers 500. | Answer 422. |
| SVC-111 Medium | `metadata` sent as a JSON string is stored as text. | Decode it before validation, on create and update. |
| SVC-112 Low | A page's `whatsapp_number` cannot be cleared. | Clear it when `null` is sent; keep it when it is left out. |
| SVC-115 Medium | An admin's tracking accepts a `user_id` that does not exist. | Check the account of the given `user_type`, on create and update. |
| SVC-204 High | A tracking may name an order of another account or service, so one buyer's files can be published to another. | Require the order's account and service to match the tracking's. |
| SVC-205 Medium | Changing a tracking's order does not publish that order's files. | Call `PendingOrderFileStore::attachTo()` when the order changes. |
| SVC-206 Medium | Deleting a page, a form or a field leaves the submitted files on disk. | Collect the paths first and delete the files after the commit. |
| SVC-207 Low | The 409 "This order already has an invoice." is English only. | Move it to `lang/`. |

**What could break, and what prevents it**

- The `form` in a page body has a `required` and an `accept` setting per field. Those still win over the saved ones, because the page editor shows them.
- A dashboard that deletes all fields must send an empty `fields` list. Leaving `fields` out keeps them.
- An empty section, `{}`, creates no row today, and must not start to answer 422.
- `mimetypes` reads the file's content. Some `.docx` files are reported as `application/zip` or `application/octet-stream`. Test with files saved by Word and LibreOffice, and accept those two only together with the matching extension.
- Saved patterns that do not compile are skipped and logged when a buyer submits, so a form is never closed by an old mistake.
- Trackings already tied to another account's order can still change status. The check runs only when the order, account or service changes.
- `attachTo()` must not add a file twice. Test a save that sends the same order again.

**Tests that fail today:** rules set on a field survive a page save; a save without `fields` keeps the answers; a section without its texts answers 422; a real `.docx` is accepted; a pattern `^a/b$` and the choice `Red, blue` work; `null` answers 422; metadata comes back as an object; the wrong account or order answers 422; a new order's files are published once; no file is left after each of the three deletes.

**Pin first:** a submission with each field type, and `ServicePageRulesTest`, `ServicesFixesTest` and `ServicesUploadAccessTest`.

**Frontend:** 422 where the answer was 500, and `fields` left out no longer means "delete all".

**Damaged data:** a command decodes tracking `metadata` rows that hold a JSON string (`JSON_TYPE(metadata) = 'STRING'`), with a `--dry-run`. Lost field rules must be set again by hand.

**Gate:** save a seeded page unchanged from its own `GET` answer and compare the two answers: nothing may differ.

### Group 9: Small fixes

| Bug | How it goes wrong | Fix |
| --- | --- | --- |
| BLOG-101 | `ArticleViewCounter` uses the model's `increment()`, which changes `updated_at`. | `toBase()->increment()`. |
| BLOG-102 | A like changes the comment's `updated_at`. | The same. |
| CONT-107 | A second click on an unsubscribe link shows raw JSON. So does a confirm link of a removed member. | Look the member up in the controller. If there is none, redirect with `unsubscribed`, or `invalid` for a confirm link. |
| CONT-206 | An uploaded website video does not set `video_type` and `is_file`. | Set them from the upload when the client doesn't send them. |
| MSG-201 | `POST /api/messages` and `POST /api/notifications` leave out `is_read`. | Add it. |
| MSG-204 | Many Messaging answers are English only. | Move them to `lang/`. |
| MSG-207 | The sender in a tracking's live event has no `account_type`. | Fixed by `User::notificationSender()` (MSG-206, group 2). Here only a test pins it. |
| MKT-111 | A comment in `StoreServiceOrderService::store()` says the order's `ref_code` is used at checkout. Only the one in the checkout call is. | Correct the comment. |
| MKT-203 | Admin lists show old promoter totals until the promoter signs in. | Call `PromoterStatsService::refresh()` when a purchase is credited or a sign-up verified. |
| MKT-204 | The coupon requests' own messages are English only. | Move them to `lang/`. |
| ADM-201 | The default message reads "Data Founded Successfully". | "Data found successfully." |

**What could break, and what prevents it**

- Laravel runs route model binding before the signature check, so a `missing()` handler on the route would answer unsigned links too. The lookup is therefore in the controller, after the check.
- A refresh of the totals inside a payment must not stop the delivery. It runs after the commit.
- `UserPrivacyTest` compares the old default message. That line changes with ADM-201. The integration plans quote it about 200 times; replace them in the same pull request.
- A frontend that compares message texts would notice MSG-204 and ADM-201. `conventions.md` already says that the text varies; the pull request names both.
- `AccountAccess::PUBLIC_FIELDS` keeps `image`: senders load an organization's logo under that name. Only its comment is corrected.

**Tests that fail today:** a view and a like keep `updated_at`; an unsubscribe link works twice and an unsigned one is refused; the live event and the answer hold the new fields; totals are right in the admin list right after a payment; each moved message exists in both languages.

**Docs:** `conventions.md` shows "The password field must be at least 8 characters.", but `lang/en/validation.php` says "The password must be at least 8 characters." The phase table of the first plan still says "In review", though all its phases are merged. Correct both here.

**Frontend:** two added fields and new texts.

**Gate:** none beyond the common ones.

### Group 10: After the choices

One small pull request per choice, after group 9. The change for each is in the next section. Every rule above applies.

## Choices for the owner

Each keeps today's behaviour until it is decided.

| # | Question | Options | Recommended | What it changes |
| --- | --- | --- | --- | --- |
| 1 | What happens when an admin deletes a category in use? (CONT-101) | a) Refuse with 409. b) Delete its offers and coupons too, as today. | a | The admin moves or deletes the offers and coupons first. |
| 2 | What happens when an account with history is deleted? (USER-106, USER-205) Today a user's articles, comments, reviews and paid bookings go with them, and an admin can delete their own account. | a) Refuse while the user has articles, paid bookings or orders, and refuse deleting yourself; ban the account instead. b) Keep the content without its author. c) As today. | a | b needs nullable author columns and changes every answer that shows an author. |
| 3 | Must a user's name be unique? (USER-105) Google sign-up doesn't check it, so such a user can be refused their own name later. | a) No. b) Yes, and Google names get a number. | a | Nothing signs in by name. Two users may share one. |
| 4 | May a promoter's discount be 100%? (MKT-105) Checkout then refuses with "nothing to pay". | a) At most 99%. b) Allow free orders, delivered without Stripe. | a | b is a new way to buy, with its own abuse checks. Saved discounts of 100 are listed for an admin. |
| 5 | A coupon of type `organization` given to a user, or the reverse, can't be used. (MKT-106) | a) Refuse to give it. b) Let the holder use it. | a | Coupons already given wrongly are listed for an admin. |
| 6 | What does an after-deal order charge? (SVC-201) The admin enters a total, tax and discount; the buyer pays the total only. | a) The total is final, tax and discount are information. b) Add the tax and take off the discount. | a | b changes what buyers pay, and needs a rule for orders already priced. |
| 7 | Are an organization's email and phone public in `GET /api/organizations`? (ORG-204) `CODING_RULES.md` keeps emails and phones private in general, but `Organization::PRIVATE_PROFILE_FIELDS` leaves them out. | a) Hide them in the public lists. b) Keep them, and say so in the rule. | a | The public pages lose the contact details if they use them. Check with the frontend first. |
| 8 | Which missing features go in this round? | Remove a profile picture (USER-202). Correct a deal price before payment (SVC-113). Keep Arabic attachment names (MSG-107). A publication date for articles (BLOG-105). Check form answers when an order is placed (SVC-203). | The first four | The last needs every order to name its form. |
| 9 | What do percentage and fixed coupons do? (MKT-2) | a) The organization gives the discount in person. b) The checkout applies it. | Yours to say | b touches the price calculation, Stripe and the coupon's use count. It needs its own plan. |
| 10 | Do `visit_ratio` and `service_ratio` stay? (MKT-10) No code pays them. | a) Remove from the forms, keep the columns. b) Keep. | a | Two fields leave the admin answer. |
| 11 | Who removes comments and manages tags? (BLOG-8) | a) Admins hide or delete any comment, authors delete their own. b) No one, as today. | a | New routes. |
| 12 | Does an empty list answer 200 instead of 404? (CARD-9) | a) Yes, everywhere in one pull request, together with the frontend. b) No. | a, once the frontend is ready | Every list. The frontend has to accept both first. |
| 13 | What do the dashboard totals count? (ADM-3) | a) Active or published rows. b) Every row. | b, plus the count without deleted promoters from group 6 | a changes the numbers admins are used to. |

Correcting a deal price (choice 8) has a trap: a buyer may have a payment page open at the old price for up to an hour. The route must refuse while that page is open, and must take the invoice's lock before the order's, as the payment job does.

## Review of this plan

After the plan was written, it was read again only to find a fix that would cause a new bug. These were found, and the plan above already holds the correction.

| Problem in the first draft | Correction |
| --- | --- |
| A rule that service page row ids are integers would refuse a page with a new row (SVC-101). | The id is only `nullable`. |
| Deleting replaced images first would lose them if the save failed, or if the same link was sent again. | Rule 8, and re-sent files are kept. |
| `null` was ignored in some fixes and refused in others. | Rule 6, for all of them. |
| The double payment check read the order before locking it, so two payments at once could both pass. | Decide on the locked row, and test with two connections. |
| Correcting a deal price took the locks in the opposite order from the payment job: a deadlock. | One order for both: invoice, then order. |
| Cancelling every earlier invoice of a paid order could cancel one with a live payment page. | Only an invoice that never had a Stripe session. |
| Raising the upload limit makes the 40 MB image rule real, and the default of 20 files would still drop page images. | Both are in group 4. |
| Adding the query to cached pages could show one visitor's parameters to another. | The query is added after the cache is read. |
| Escaping `%` in the shared helper would escape the user search twice. | The search loses its own escaping in the same change. |
| New limits would block accounts and coupons already saved with other values. | Rule 5. |
| Hashing the new password for both account types would break users, whose model hashes it already. | `Hash::make()` for organizations only. |
| Refusing bookings at unpublished organizations breaks the existing booking tests. | Only the factory changes, no assertion. |
| Adding date casts would change the dates in every answer. | Values are converted on save, with no casts. |
| Cutting the time off an ISO birthday would save the day before. | A date with a time answers 422. |
| Refusing past hours when blocking times would refuse a whole day sent at once. | Past items are skipped. |
| Refusing to delete a category linked to an organization would block nearly every delete. | Only offers and coupons block it. |
| Treating all coupon dates as Oman time would move coupons saved with a time by four hours. | Only an end at exactly midnight changes. |
| `mimetypes` can refuse valid Word files. | Tested with real files, with a narrow exception. |
| Refusing text in image fields would break forms that send the saved link back. | Text is ignored on update, as About does. |
| `missing()` on the newsletter routes would run before the signature check. | The lookup is in the controller. |
| Allowing long messages without Reverb's limit would keep the bug, and raising the limit alone would leave the 500. | Both in one fix, with the size measured. |

**Riskiest fixes:** BILL-101 (locks in a paid transaction), SVC-101 and SVC-103 (saving whole pages), CARD-101 (search in every domain), USER-101 (server limits that tests cannot see). Each has its own gate.

## Merged and dropped entries

| Entry | Result |
| --- | --- |
| BLOG-103, MSG-102, CONT-103 | Same as USER-101, the PHP upload limit. |
| BLOG-104, CONT-109 | Same as CARD-101 and CARD-102, the search. |
| MSG-103 | Same fix as MSG-101. |
| USER-206 | Same as USER-105. |
| BILL-203 | Same as SVC-201. |
| BLOG-202 | Same as BLOG-8. |
| CONT-203 | One case of CARD-9: this list answers 200 when empty, the others 404. |
| MSG-205 | Already fixed. The family routes, old and new, refuse organization tokens. |
| MSG-105 | Not a bug. `image` carries the organization's logo; only the comment is wrong. |
| MSG-202 | Accepted. Conversations store class names, and the code reads both forms. |
| MSG-203 | Not a bug. Live events for deleting and reading a message would be a new feature. |
| BLOG-203 | Meant. Deleting an article deletes its comments and reactions. |
| CONT-205 | Meant. Featured sub-categories are for the public page. |
| CONT-207 | Meant. These updates replace the whole record. |
| CONT-208, CONT-210 | Accepted. Changing the answer's shape or status would break clients for no gain. |
| ADM-202 | Accepted. The charts are cached for 5 minutes on purpose. |

## Where each bug is in the code

File and line on `main` at `453b420`. Look the code up again before changing it, because earlier groups move the lines. Entries of group 10 that ask for something new are left out.

| Bug | File and lines |
| --- | --- |
| SVC-101 | `UpdateServicePageRequest.php` 72; `ServicePageService.php` 384, 618 |
| SVC-102 | `ServicePageService.php` 363, 416 |
| SVC-202 | `ServicePageService.php` 466, 495 |
| SVC-114 | `UpdateServicePageRequest.php` 79, 105 |
| CONT-102 | `WebsiteVideoController.php` 132 |
| CONT-209 | `AboutController.php` 75 |
| CONT-101 | `CategoryController.php` 217; `2025_08_26_115948_create_offers_table.php` 29; `2025_08_24_131519_create_coupons_table.php` 27 |
| BILL-101 | `CartBuilder.php` 111; `ProcessServiceDealPayment.php` 43 |
| SVC-201 | `StoreServiceOrderService.php` 129; `ProcessServiceDealPayment.php` 51 |
| BILL-104 | `Invoice.php` 16 |
| CARD-201 | `CartBuilder.php` 41; `CardController.php` 109 |
| MKT-202 | `PromotionService.php` 57; `ReferralSignupService.php` 32 |
| MSG-206 | `ProcessServiceDealPayment.php` 83; `ProcessServicePayment.php` 106; `StoreServiceOrderService.php` 98; `ServicePageContactMessageController.php` 39; `ServiceTrackingController.php` 104 |
| BILL-103 | `ProcessCardsPaymentService.php` 63 |
| BILL-105 | `WalletController.php` 36 |
| BILL-106 | `WithdrawRequestService.php` 52 |
| BILL-107 | `AdjustWalletRequest.php` 20 |
| BILL-108 | `CreateCheckoutRequest.php` 19 |
| BILL-202 | `CartBuilder.php` 68 |
| MKT-101 | `PromotionService.php` 35; `PromotionActivityController.php` 39; `PromoterController.php` 99 |
| AUTH-101 | `GoogleAccountResolver.php` 38; `AccountLoginService.php` 93 |
| AUTH-102 | `VerifyPasswordResetCodeRequest.php` 21 |
| AUTH-103 | `AccountLoginService.php` 17; `StoreOrganizationWithOfferRequest.php` 34; `StoreOrganizationRequest.php` 36; `UpdateOrganizationRequest.php` 52 |
| AUTH-104 | `PasswordResetCodeService.php` 37, 83 |
| USER-107 | `ReverifiesChangedEmail.php` 20, 30; `ConfirmsCurrentPassword.php` 51 |
| ADM-101 | `AppServiceProvider.php` 79, 91, 94 |
| MKT-104 | `CouponController.php` 96 |
| MKT-201 | `EmailVerificationController.php` 73 |
| USER-101 | `Dockerfile` 1; `aram.conf` 16 |
| BLOG-201 | `StoreArticleRequest.php` 29; `UpdateArticleRequest.php` 29 |
| CONT-104 | `UpdateVariableDataRequest.php` 48 |
| MSG-104 | `ChatService.php` 24 |
| MSG-106 | `aram.conf` 29 |
| USER-201 | `StoreUserRequest.php` 43; `UpdateUserRequest.php` 39 |
| ORG-201 | `StoreOfferRequest.php` 31; `UpdateOfferRequest.php` 40 |
| CONT-201 | `WebsiteVideoController.php` 76 |
| CONT-202 | `UpdateAboutContentRequest.php` 62 |
| ORG-101 | `CreateOrganizationService.php` 55, 113 |
| ORG-102 | `AppointmentService.php` 153 |
| ORG-105 | `Offer.php` 47 |
| ORG-202 | `StoreOfferRequest.php` 36; `Offer.php` 47 |
| ORG-103 | `FetchOrganizationsData.php` 345, 351 |
| ORG-104 | `StoreOrganizationWithOfferRequest.php` 48; `StoreOrganizationRequest.php` 54; `UpdateOrganizationRequest.php` 70; `UpdateOrganizationService.php` 87 |
| ORG-203 | `AppointmentController.php` 190 |
| MKT-102 | `CouponValidationService.php` 37; `CouponFetchService.php` 49 |
| MKT-103 | `StoreCouponRequest.php` 33, 34; `UpdateCouponRequest.php` 41, 42 |
| USER-104 | `StoreUserRequest.php` 47; `UpdateUserRequest.php` 43 |
| ORG-108 | `StoreOrganizationWithOfferRequest.php` 51, 54; `StoreOfferRequest.php` 33 |
| ORG-205 | `UpdateOrganizationRequest.php` 99 |
| CARD-101 | `TextNormalizer.php` 30; `Organization.php` 179; `User.php` 140; `ServicePage.php` 142; `KeywordController.php` 33; `OfferController.php` 43, 120 |
| CARD-102 | `Article.php` 64; `MemberController.php` 32; `CouponFetchService.php` 79, 80 |
| USER-203 | `UserController.php` 41, 64, 94, 101, 211 |
| ORG-106 | `FetchOrganizationsData.php` 26, 66, 148, 224, 366; `OfferController.php` 92, 170, 205, 255; `AppointmentController.php` 144 |
| BILL-102 | `TransactionController.php` 28 |
| BILL-201 | `WithdrawRequestController.php` 40 |
| SVC-107 | `ServicePageController.php` 220; `ServiceTrackingController.php` 90, 349; `ServiceOrderController.php` 55, 144; `ServiceFormController.php` 60; `ServiceFormSubmissionController.php` 148, 193 |
| SVC-106 | `ServicePageController.php` 69, 72, 188, 191, 201, 204; `ServiceTrackingController.php` 51, 56, 76, 79, 268, 271, 334, 339; `ServiceFormSubmissionController.php` 143, 175, 185, 188, 290, 293 |
| MKT-107 | `PromoterController.php` 50 |
| ADM-102 | `DashboardMainPageController.php` 65 |
| MKT-108 | `CouponFetchService.php` 92; `OfferController.php` 70 |
| ORG-107 | `OfferController.php` 92 |
| MKT-110 | `PromoterReportService.php` 98 |
| CONT-108 | `HomePageController.php` 51 |
| CONT-204 | `CategoryController.php` 53; `SubCategoryController.php` 94 |
| USER-102 | `StoreUserRequest.php` 62, 63 |
| USER-103 | `StoreUserRequest.php` 38, 41, 45; `UpdateUserRequest.php` 41 |
| USER-204 | `UpdateUserRequest.php` 46, 47 |
| CARD-103 | `CardController.php` 134 |
| CARD-104 | `StoreCardRequest.php` 31, 32, 36; `UpdateCardRequest.php` 31, 32, 36 |
| MKT-109 | `StoreCouponRequest.php` 32; `UpdateCouponRequest.php` 40; `UpdatePromoterRatiosRequest.php` 20, 21, 22, 23 |
| CONT-105 | `StoreQuestionAnswerRequest.php` 28; `UpdateSocialAccountsRequest.php` 34 |
| CONT-106 | `UpdateAboutContentRequest.php` 27; `WebsiteVideoController.php` 80; `UpdateSocialAccountsRequest.php` 33 |
| CONT-110 | `UpdateAboutContentRequest.php` 29 |
| MSG-101 | `StoreMessageRequest.php` 24; `SendBulkNotificationRequest.php` 26; `reverb.php` 39 |
| SVC-103 | `ServicePageService.php` 755, 772 |
| SVC-105 | `StoreServicePageRequest.php` 47, 85, 88 |
| SVC-104 | `UpdateServicePageRequest.php` 70; `StoreServicePageRequest.php` 57 |
| SVC-108 | `ServiceFormField.php` 206 |
| SVC-109 | `ServiceFormField.php` 172, 185, 192 |
| SVC-110 | `StoreServiceTrackingRequest.php` 30, 31 |
| SVC-111 | `StoreServiceTrackingRequest.php` 40 |
| SVC-112 | `ServicePageService.php` 116 |
| SVC-115 | `StoreServiceTrackingRequest.php` 26; `UpdateServiceTrackingRequest.php` 26 |
| SVC-204 | `StoreServiceTrackingRequest.php` 28; `ServiceTrackingController.php` 121 |
| SVC-205 | `ServiceTrackingController.php` 170 |
| SVC-206 | `ServicePageService.php` 182, 757 |
| SVC-207 | `StoreServiceOrderService.php` 126 |
| BLOG-101 | `ArticleViewCounter.php` 25 |
| BLOG-102 | `ArticleCommentController.php` 86, 110 |
| CONT-107 | `MemberController.php` 87, 103 |
| CONT-206 | `WebsiteVideoController.php` 82 |
| MSG-201 | `ChatService.php` 39 |
| MSG-204 | `MessageController.php` 63 |
| MSG-207 | `ServiceTrackingController.php` 104 |
| MKT-111 | `StoreServiceOrderService.php` 35 |
| MKT-203 | `PromoterStatsService.php` 18 |
| MKT-204 | `StoreCouponRequest.php` 58 |
| ADM-201 | `ApiResponse.php` 12 |
| USER-106 | `UserController.php` 199 |
| USER-105 | `UpdateUserRequest.php` 35; `GoogleAccountResolver.php` 54 |
| MKT-105 | `CheckoutService.php` 43 |
| MKT-106 | `CouponAuthorizationService.php` 93 |
| ORG-204 | `FetchOrganizationsData.php` 376 |
| SVC-113 | `StoreServiceOrderService.php` 125 |
