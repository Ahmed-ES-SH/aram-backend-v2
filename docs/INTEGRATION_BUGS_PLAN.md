# Integration bug fix plan

Writing the frontend integration plans on 2026-12-23 turned up 116 code problems, and fixing them turned up two more (BILL-9 and MSG-10). This plan lists every one, in the order it gets fixed. IDs are the ones in the findings list, which was written from reading the code, so each entry is confirmed in the code before it is changed.

## Rules for every phase

1. One branch and one pull request per phase. Each phase builds on the one before it, so they merge in order.
2. Every fix that changes behaviour gets a test that fails without it.
3. New columns come in new migrations with a working `down()`.
4. clean-code-guard, test-guard and docs-guard run on each phase's whole diff.
5. Each pull request lists what changes for the frontend. No frontend code is touched from this repo.

## Phases

| Phase | Bugs | Branch | Status |
| --- | --- | --- | --- |
| 1 Serious bugs | 12 | `fix/serious-bugs` | In review |
| 2 Users | 15 | `fix/bugs-users` | In review |
| 3 Organizations | 12 | `fix/bugs-organizations` | In review |
| 4 Cards | 8 | `fix/bugs-cards` | In review |
| 5 Billing | 8 | `fix/bugs-billing` | In review |
| 6 Marketing | 13 | `fix/bugs-marketing` | In review |
| 7 Services | 12 | `fix/bugs-services` | In review |
| 8 Blog | 10 | `fix/bugs-blog` | In review |
| 9 Messaging | 8 | `fix/bugs-messaging` | In review |
| 10 Content and Admin | 20 | `fix/bugs-content-admin` | Not started |

### Phase 1: Serious bugs

| Bug | Severity | Fix |
| --- | --- | --- |
| ORG-1 | Critical | A direct booking is always saved unpaid; `is_paid` is no longer read. Refuse a time that has passed and an organization with `booking_status` off. |
| SVC-3 | Critical | Attach the admin's invoice to the order in `order_id`, bill that order's own account, save `tax_amount`, and stop asking for `invoice_number`. |
| ORG-2 | High | Hide the fields `show()` hides (`Organization::PRIVATE_PROFILE_FIELDS`) in the public list too. |
| CARD-1 | High | Return a masked `card_number` (last four digits) and never return `cvv`. Decision 1. |
| MKT-1 | High | Show a coupon only to accounts it was given to and to admins. |
| MSG-2 | High | Return only public participant fields when a chat starts. |
| SVC-2 | High | Fix the rule key with the trailing space, so a tracking is linked to its order. |
| CONT-1 | High | Validate the slide image as an upload and save the slide with it. |
| ORG-3 | Medium | Validate before the `try`, so bad filters answer 422. |
| SVC-1 | Medium | Same, for the four Services admin routes. |
| MSG-1 | Medium | Touch the conversation when a message is sent. |
| BILL-4 | Medium | Read booking times as clock times in Oman (`app.booking_timezone`), in the direct booking and in the checkout. |

### Phase 2: Users

| Bug | Severity | Fix |
| --- | --- | --- |
| USER-6 | High | Answer 422 for a wrong password on the password check, and limit tries. |
| USER-3 | Medium | Load the sender on pending family requests. |
| USER-4 | Medium | Group the two directions of `findOpenLink`, so the status filter covers both. |
| USER-5 | Medium | Ignore the user's own row in the `unique` rules. |
| USER-7 | Medium | Limit sign-ups, and give verification resends one answer for known and unknown emails. |
| USER-9 | Medium | Return `location` decoded everywhere. |
| USER-1 | Low | Pass the delete answer's arguments separately. |
| USER-2 | Low | Answer with the deleted id. |
| USER-8 | Low | Hide `id_number`: only a hash is stored, so its mask says nothing. |
| USER-10 | Low | Drop `is_signed` from the update rules. |
| USER-11 | Low | Take `image` out of the update data, so the old file is deleted and an empty field changes nothing. |
| USER-12 | Low | Accept the same roles on create and update (`super_admin` ranks with `admin`). |
| USER-13 | Low | Refuse a null to-do priority with 422. |
| USER-14 | Low | Move family and verification texts to `lang/`. |
| USER-15 | Low | Refuse a family request to yourself. |

### Phase 3: Organizations

| Bug | Severity | Fix |
| --- | --- | --- |
| ORG-4 | High | Decode offer `categories` only when they are a string, and sync them only when they were sent. |
| ORG-5 | Medium | Require `end_date`; drop the rules for offer fields that have no column. |
| ORG-6 | Medium | Drop `features` and `cooperation_file`, which have no columns. |
| ORG-7 | Medium | Let a failed admin create answer with its error status. |
| ORG-8 | Medium | Show offers that are not active only to their organization and admins. |
| ORG-9 | Medium | Cancel only pending or confirmed bookings, handle blocked times, and stop returning exception texts. |
| ORG-14 | Medium | List only current offers of published organizations. |
| ORG-15 | Medium | List only upcoming times that are held. |
| ORG-10 | Low | Set `confirmed_at` and `rejected_at` on a response. |
| ORG-11 | Low | Make the review message match its rule. |
| ORG-12 | Low | Validate `categories`, the parameter the admin filter reads. |
| ORG-13 | Low | Return appointment times in one format. |

### Phase 4: Cards

| Bug | Severity | Fix |
| --- | --- | --- |
| CARD-3 | Medium | List only cards in active categories. |
| CARD-5 | Medium | Use the same rules and keyword field on create and update. |
| CARD-2 | Low | Sort cards without an `order` last. |
| CARD-4 | Low | Apply filters whose value is 0; validate `duration` one way. |
| CARD-6 | Low | Accept `is_active` when a category is created. |
| CARD-7 | Low | Delete replaced images, and the images of cards deleted with their category. |
| CARD-9 | Low | See Decision 5. |
| CARD-10 | Low | Stop passing fields that are not saved; correct the command's description. |

### Phase 5: Billing

| Bug | Severity | Fix |
| --- | --- | --- |
| BILL-1 | High | Record what was paid, after the referral discount. |
| BILL-9 | Critical | Found while fixing BILL-1: a purchase with a referral code was paid for but never delivered, because crediting the promoter failed after the payment. Credit the promoter in one place, `FulfillInvoiceJob`, for every kind of purchase, bookings included. |
| BILL-3 | Medium | Refuse a null `is_default`, and keep one default currency. |
| BILL-7 | Medium | Move an invoice whose payment does not match to `needs_review`. |
| BILL-2 | Low | Validate the rejection `note`. |
| BILL-5 | Low | Filter withdraw requests by account type as well as id, and validate `status`. |
| BILL-6 | Low | Add the `payment_date` column that the code already writes. |
| BILL-8 | Low | Move Billing messages to `lang/`. |

### Phase 6: Marketing

| Bug | Severity | Fix |
| --- | --- | --- |
| MKT-6 | High | Count only commissions that are active and purchases that were paid. |
| MKT-2 | High | See Decision 2. |
| MKT-3 | Medium | Refuse a duplicate `referral_code` with 422. |
| MKT-4 | Medium | Count guest visits in `total_visits`. |
| MKT-5 | Medium | Credit only active promoters. |
| MKT-8 | Medium | Issue a free card only when it is on sale. Coupons use the site's categories and cards have their own, so nothing links a coupon to certain cards: Decision 7. |
| CARD-8 | Medium | Same check as MKT-8. |
| MKT-9 | Medium | Return only the code and its discount from `check-code`. |
| MKT-7 | Low | Limit `discount_percentage` to 0-100 on create. |
| MKT-10 | Low | Correct the stale comments. The unused ratios are Decision 3. |
| MKT-11 | Low | List every promoter; name the commission total for what it is. |
| MKT-12 | Low | Move coupon refusals to `lang/`; delete a newsletter's image files with it. |
| MKT-13 | Low | Refuse a null `category_id`; let either date be changed alone. |

### Phase 7: Services

| Bug | Severity | Fix |
| --- | --- | --- |
| SVC-8 | High | Save the hero images, apply the gallery rules to the field that is sent, and drop `service_id`, which has no column. |
| SVC-15 | High | Refuse to delete a page that has orders; fix the smaller items in the finding. |
| SVC-4 | Medium | Allow a page without a gallery image on the order detail. |
| SVC-5 | Medium | Point `ServiceTracking::order()` at service orders. |
| SVC-11 | Medium | Refuse orders on pages that are not published or are paid at checkout; accept `metadata` as an object. The answers are not checked against the page's form, because an order does not say which form they answer. |
| SVC-14 | Medium | Publish an order's pending files when its deal is paid. |
| SVC-6 | Low | Load the form's service page in a user's submissions. |
| SVC-7 | Low | Answer 404 for a missing id. |
| SVC-9 | Low | Check `field_key` against the form's id. |
| SVC-10 | Low | Check `field_key` within its own form on update. |
| SVC-12 | Low | Show the first active form of a page. |
| SVC-13 | Low | Validate the order list's sort, and filter on `order_type=0`. |

### Phase 8: Blog

| Bug | Severity | Fix |
| --- | --- | --- |
| BLOG-9 | High | Refuse to delete a category that still has articles. |
| BLOG-2 | Medium | Take reactions and comment likes only on published articles. |
| BLOG-8 | Medium | See Decision 4. |
| BLOG-1 | Low | Return every reaction counter on the first reaction. |
| BLOG-3 | Low | Return a new comment in the list's shape. |
| BLOG-4 | Low | Use one comment length limit. |
| BLOG-5 | Low | Require a hex colour on create too. |
| BLOG-6 | Low | Return a string message for a repeated like. |
| BLOG-7 | Low | Make the random list random. |
| BLOG-10 | Low | Accepted: these lists are cached for 5 to 10 minutes on purpose. |

### Phase 9: Messaging

| Bug | Severity | Fix |
| --- | --- | --- |
| MSG-10 | High | Found while reviewing the fixes: a notification gave its recipient the sender's email, phone, birth date and location. Show only the sender's public fields. |
| MSG-4 | Medium | Answer 502 when the SMS gateway fails. |
| MSG-3 | Low | Move the notification texts to `lang/`. |
| MSG-5 | Low | Refuse a recipient that does not exist. |
| MSG-6 | Low | Ask for the sender's type and id together; send once per recipient. |
| MSG-7 | Low | Answer 404 to anyone outside the conversation, on every conversation route. |
| MSG-8 | Low | Accept only the caller's own conversations as active. |
| MSG-9 | Low | Use the same types in live events and answers. |

### Phase 10: Content and Admin

| Bug | Severity | Fix |
| --- | --- | --- |
| CONT-2 | Medium | Answer 404 for a missing home section. |
| CONT-5 | Medium | Validate every variable-data file before saving any. |
| CONT-6 | Medium | Cap `limit`. |
| CONT-7 | Medium | Give every upload its `UploadRules` rule. |
| CONT-3 | Low | Accept only `swiper` or `video` for the hero mode. |
| CONT-4 | Low | Answer an empty search with a normal 422. |
| CONT-8 | Low | Delete the replaced image. |
| CONT-9 | Low | Validate the website video input. |
| CONT-10 | Low | Use the same rules and error shape for categories and sub-categories. |
| CONT-11 | Low | Keep the filters in pagination links. |
| CONT-12 | Low | Accepted: the count is cached for 10 minutes on purpose. |
| CONT-13 | Low | Accept `is_active` on create and return it. |
| CONT-14 | Low | Name terms in the terms delete message. |
| CONT-15 | Low | Decode JSON columns in admin answers too. |
| CONT-16 | Low | Delete the images of sub-categories deleted with their category. |
| ADM-1 | Low | Add the id and full slug to the services chart. |
| ADM-2 | Low | Follow `Accept-Language` for month and city names. |
| ADM-3 | Low | See Decision 6. |
| ADM-4 | Low | Add an unknown-city bucket, and give each city a fixed colour. |
| ADM-5 | Low | Count months in Oman time. The 5-minute cache stays on purpose. |

## Decisions for the owner

The code, the docs and earlier decisions do not settle these. Until the owner decides, each keeps the behaviour below.

1. **Who may see a full card number (CARD-1)?** Nothing in the API checks a card's number or security code. Until decided: nobody sees them through the API; the owner and admins see the last four digits.
2. **What should percentage and fixed coupons do (MKT-2)?** `POST /api/coupons/check` uses up one use, and the checkout knows nothing about coupons. That is right if an organization gives the discount in person, and wrong if the discount belongs in the online checkout. Until decided: no change.
3. **Should `visit_ratio` and `service_ratio` stay (MKT-10)?** Neither pays anything: a visit earns no commission by an earlier decision, and no code reads `service_ratio`. The promoter total `total_purchases_services` is never filled either. Until decided: all three stay and stay unused.
4. **Who may remove comments and manage tags (BLOG-8)?** No route does either, so this is a new feature. Until decided: no change.
5. **Should an empty list answer 200 instead of 404 (CARD-9)?** Lists across the whole API answer 404 when empty (`ApiResponse::noContentResponse()`), and clients rely on it. Changing four routes alone would make the API less consistent. Until decided: no change.
6. **Which accounts and statuses do the dashboard totals count (ADM-3)?** They count every row today. Until decided: no change.
7. **Which card may a free-card coupon give (MKT-8)?** The buyer picks the card, and nothing ties a coupon to certain cards. Until decided: any card on sale.
