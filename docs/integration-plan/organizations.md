# Organizations: frontend integration plan

Organizations (clinics and centres) and their sign-up, their public pages, the organization's own profile, appointments, offers, reviews, the terms and privacy points organizations agree to, and the admin screens for all of these.

- Routes: `routes/api/organizations.php`
- Controllers: `App\Http\Controllers\Organizations\` `OrganizationController`, `AppointmentController`, `OfferController`, `OrganizationReviewController`, `ReviewLikesCheckController`, `OrganizationTermsConditionController`, `OrganizationPrivacyPolicyController`
- Requests: `app/Http/Requests/Organizations/`
- Resources: `App\Http\Resources\Organizations\SelectedOrganizationDataResource` (used by one route)
- Services: `app/Services/Organizations/`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

Organizations sign in through `POST /api/auth/login` (see [auth.md](auth.md)). The email verification link that sign-up sends opens `GET /api/email-verification/{id}`, which is in the Users plan. Paid bookings go through the Billing checkout, not through the booking route here.

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| POST | `/api/organizations/email-check` | Public | none |
| POST | `/api/organizations/sign-up` | Public | `sign-ups` |
| GET | `/api/organizations` | Public | none |
| GET | `/api/organizations/top` | Public | none |
| GET | `/api/organizations/active` | Public | none |
| GET | `/api/organizations/options` | Public | none |
| GET | `/api/organizations/ids` | Public | none |
| GET | `/api/organizations/count` | Public | none |
| GET | `/api/organizations/without-working-hours` | Public | none |
| GET | `/api/organizations/locations` | Public | none |
| GET | `/api/organizations/{organization}` | Public (token optional) | none |
| GET | `/api/organizations/{organization}/categories` | Public | none |
| GET | `/api/organizations/{organization}/working-hours` | Public | none |
| PUT | `/api/organizations/{organization}` | Signed in: the organization itself or an admin | none |
| POST | `/api/organizations/{organization}/password-check` | Signed in: the organization itself | `password-checks` |
| DELETE | `/api/organizations/{organization}` | Signed in: the organization itself or an admin | none |
| GET | `/api/organizations/{organization}/available-times` | Public | none |
| GET | `/api/organizations/{organization}/all-times` | Public | none |
| GET | `/api/organizations/{organization}/booked-times` | Public | none |
| POST | `/api/organizations/{organization}/appointments` | Signed in: user accounts | none |
| POST | `/api/organizations/{organization}/blocked-times` | Signed in: the organization itself | none |
| POST | `/api/organizations/{organization}/appointments/{appointment}/response` | Signed in: the organization itself | none |
| GET | `/api/accounts/{type}/{id}/appointments` | Signed in: that account or an admin | none |
| POST | `/api/appointments/{appointment}/cancel` | Signed in: the user or organization in the appointment | none |
| DELETE | `/api/appointments/{appointment}` | Signed in: the user or organization in the appointment | none |
| GET | `/api/offers` | Public | none |
| GET | `/api/organizations/{organization}/offers` | Public | none |
| GET | `/api/organizations/{organization}/offers/all` | Signed in | none |
| POST | `/api/offers` | Signed in: the offer's organization or an admin | none |
| GET | `/api/offers/{offer}` | Signed in | none |
| GET | `/api/organizations/{organization}/reviews` | Public | none |
| GET | `/api/organizations/{organization}/reviews/summary` | Public | none |
| GET | `/api/organizations/{organization}/review-likes/{userId}` | Public (token optional) | none |
| POST | `/api/organization-reviews` | Signed in: user accounts | `reviews` |
| DELETE | `/api/organization-reviews/{review}` | Signed in: the review's author or an admin | none |
| POST | `/api/organization-reviews/{review}/likes` | Signed in: user accounts | none |
| DELETE | `/api/organization-reviews/{review}/likes` | User only | none |
| GET | `/api/organization-terms` | Public | none |
| GET | `/api/organization-policies` | Public | none |
| GET | `/api/dashboard/organizations` | Admin | `admin` |
| POST | `/api/dashboard/organizations` | Admin | `admin` |
| GET | `/api/dashboard/organizations/table` | Admin | `admin` |
| GET | `/api/dashboard/organizations/ids` | Admin | `admin` |
| GET | `/api/dashboard/organizations/options` | Admin | `admin` |
| GET | `/api/dashboard/offers` | Admin | `admin` |
| PUT | `/api/dashboard/offers/{offer}` | Admin | `admin` |
| PATCH | `/api/dashboard/offers/{offer}/status` | Admin | `admin` |
| DELETE | `/api/dashboard/offers/{offer}` | Admin | `admin` |
| POST | `/api/dashboard/organization-policies` | Admin | `admin` |
| PUT | `/api/dashboard/organization-policies/{policy}` | Admin | `admin` |
| DELETE | `/api/dashboard/organization-policies/{policy}` | Admin | `admin` |
| POST | `/api/dashboard/organization-terms` | Admin | `admin` |
| PUT | `/api/dashboard/organization-terms/{term}` | Admin | `admin` |
| DELETE | `/api/dashboard/organization-terms/{term}` | Admin | `admin` |

"Signed in: ..." routes use `auth:sanctum` only; the controller or Form Request checks who the caller is and answers `403` to anyone else. Each section names the exact check and message. Every `{organization}`, `{appointment}`, `{offer}`, `{review}`, `{policy}`, `{term}`, `{id}` and `{userId}` is a number; a missing record answers `404` with Laravel's "No query results for model ..." message ([conventions.md](conventions.md#404)).

The error tables below leave out what every protected route shares: `401 {"message": "Unauthenticated."}` without a valid token, and on admin routes `403 {"message": "Access denied. Admins only."}` and the `admin` limit's `429`.

Rate limits (`App\Providers\AppServiceProvider::configureRateLimiting`):

| Name | Limit |
| --- | --- |
| `sign-ups` | 5 a minute and 50 a day per IP address |
| `password-checks` | 5 a minute per account |
| `reviews` | 10 an hour per account id |
| `admin` | 300 a minute per admin |

Past a limit the answer is `429` ([conventions.md](conventions.md#429-too-many-requests)).

No route in this domain uses `cache.public`.

## Validation and error shapes for this domain

The domain mixes several 422 shapes. Each endpoint names its own.

| Shape | Body | Used by |
| --- | --- | --- |
| `BaseFormRequest` | `{"errors": {"field": "message"}}` | Sign-up, profile update, admin create organization, create offer, admin update offer, create review ([conventions.md](conventions.md#422-validation-from-a-baseformrequest)) |
| Laravel default | `{"message": "...", "errors": {"field": ["message"]}}` | Email check, the query fields of `GET /api/organizations`, `active`, `options`, `locations` and `GET /api/dashboard/organizations`, password check, slot and appointment-list queries, offer page sizes, offer status, admin table, terms and policies ([conventions.md](conventions.md#422-validation-laravels-default)) |
| Booking service | `{"message": {"field": ["message"]}}` | Book an appointment, respond to an appointment. A booking refused because the organization is closed or the time has passed is also 422, with `{"message": {"ar": "...", "en": "..."}}` |

Other patterns to handle once, in one place:

- **Bilingual messages.** Many appointment answers put both languages in `message` (or in `data`), whatever `Accept-Language` says: `{"message": {"ar": "...", "en": "..."}}`. Pick the key for the current language.
- **Arabic validation texts.** The Form Requests here set some custom messages in Arabic only (for example `email.unique` on sign-up). Rules without a custom message follow `Accept-Language`.
- **Empty lists answer 404.** Several lists answer `404` with an empty body (`{}`) when nothing matches, instead of an empty list. Each one is marked. `GET /api/organizations`, `GET /api/dashboard/organizations` and the reviews list also answer `404` for a page past the last one; the other lists answer that with `"data": []` and 200. Treat that `404` as "no results", not as an error page. This may change to an empty list with 200 after the owner decides.
- **Page links drop the filters.** `next_page_url` and `prev_page_url` carry only `page`, never `query`, `categories`, `status` or the other query fields. Build the next request from your own filters plus `page`, and stop at `last_page`.
- **Server errors.** Every `500` from `ApiResponse::errorResponse` reads `{"message": "Something went wrong. Please try again later."}`, even where the code passes a more specific text.
- **Numbers and flags.** Decimal columns come as strings (`"confirmation_price": "5.00"`, `"rating": "4.50"`, `"discount_value": "20.00"`). Boolean columns read from the database come as `0` or `1`; the appointment `is_paid` is the exception and is always `true` or `false`. Values the API has just saved from a multipart form come back as the strings you sent (`"1"`, `"5"`).
- **Times.** Appointment `start_time` and `end_time` are clock times in Oman (`Asia/Muscat`) without a zone, always `Y-m-d H:i:s`. Send them as Oman clock time too. Other timestamps (`created_at`, `confirmed_at` and the like) are ISO 8601 in UTC.
- **File URLs.** `image`, `logo` and offer `image` are full URLs, for example `https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg`. On an update, send `image` or `logo` only when there is a new file: the saved URL sent back as text is ignored.
- **Empty form values.** An empty value in a form or JSON body reaches the rules as `null`. In `multipart/form-data`, send an empty list as the JSON string `[]`.
- **Dates.** Send offer dates as `Y-m-d`. "Today" in the offer rules is the date in Oman. Another clear form, such as `1 January 2027`, is saved as its date; a time with a zone, such as a browser's `toISOString()`, answers 422, because it can fall on another day.

---

## The organization object

Most routes return organization rows. This is the full row; each route says which part it returns.

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | |
| `email` | string | |
| `title` | string | The organization's name. Unique |
| `description` | string | |
| `accaptable_message` | string or null | Sent to the user as the notification text when the organization confirms a booking (spelling as in the database) |
| `unaccaptable_message` | string or null | Sent when it rejects a booking |
| `location` | object, string or null | An object when it was sent as JSON, a string when it was sent as plain text. The seed data uses `{"address": "...", "coordinates": {"lat": 23.59, "lng": 58.43}}`, and `city` is worked out from `coordinates.lat` and `coordinates.lng` |
| `city` | string or null | The nearest Omani city, in Arabic (`App\Support\Locations\OmanCities`). Set by the API whenever `location` changes; never sent by the frontend |
| `phone_number` | string or null | Unique among organizations and users |
| `confirmation_price` | string or null | Decimal. The booking price; copied into each new appointment's `price` |
| `confirmation_status` | 0, 1 or null | |
| `open_at`, `close_at` | string or null | Working hours, such as `"09:00"`. Saved as `H:i`; the demo seed data holds `H:i:s` |
| `url` | string or null | Website |
| `image`, `logo` | string or null | Full URLs |
| `active` | 0 or 1 | Shown in the "active" list |
| `status` | string | `published`, `not_published` (default) or `under_review`. Only `published` organizations appear in public lists |
| `rating` | string | Average stars, two decimals, kept in step with the reviews |
| `reviews_count` | integer | Kept in step with the reviews |
| `order` | integer | Display order, unique |
| `number_of_reservations` | integer | |
| `booking_status` | 0 or 1 | |
| `created_at`, `updated_at` | string | ISO 8601 |
| `email_verified`, `email_verified_at`, `email_verification_expires_at`, `is_signed`, `failed_attempts`, `last_login_at`, `last_seen_at`, `account_type` | various | Private (`Organization::PRIVATE_PROFILE_FIELDS`): `GET /api/organizations/{organization}` hides them from everyone except the organization itself and admins, and `GET /api/organizations` never returns them |

`password`, `remember_token` and `email_verification_token` are never returned (`Organization::$hidden`).

Loaded relations use snake_case keys: `categories`, `sub_categories`, `keywords`, `benefits`. Many-to-many items carry a `pivot` object. `category` is set by the controller to the first item of `categories`.

### Rows inside an organization

The whole rows, as `GET /api/organizations/{organization}` returns them. Some lists return fewer category columns; their examples show which.

| Row | Fields |
| --- | --- |
| Category (`categories[]`, `category`) | `id`, `title_en`, `title_ar`, `bg_color`, `icon_name`, `image` (URL), `is_active` (0 or 1), `created_at`, `updated_at`, `pivot: {organization_id, category_id}` |
| Sub-category (`sub_categories[]`) | The category fields plus `parent_id` (its category), `pivot: {organization_id, subcategory_id}` |
| Keyword (`keywords[]`) | `id`, `title`, `created_at`, `updated_at`, `pivot: {organization_id, keyword_id, created_at, updated_at}` |
| Benefit (`benefits[]`) | `id`, `title`, `organization_id`, `created_at`, `updated_at` |

Category and sub-category ids for the forms come from the Content plan's lists, and so do keyword ids.

---

## Organization sign-up

1. Optional: check the email while the person types: `POST /api/organizations/email-check`.
2. Submit the whole form, with the organization's first offer: `POST /api/organizations/sign-up`.
3. The API emails a verification link. Sign-up returns no token: send the organization to `POST /api/auth/login`.

A new organization's `status` is `not_published`, so it does not show in public lists until an admin publishes it (admin update, `status`).

### POST /api/organizations/email-check

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `email` | string | required, email, unique in `organizations.email`, unique in `users.email` | |

```http
POST /api/organizations/email-check
Accept: application/json
Content-Type: application/json

{ "email": "alnoor.clinic@example.com" }
```

200 OK:

```json
{ "data": [], "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The email has already been taken.", "errors": {"email": ["The email has already been taken."]}}` | A user or an organization already uses it (Laravel default shape) |
| 422 | `{"message": "The email must be a valid email address.", "errors": {"email": ["The email must be a valid email address."]}}` | Malformed email. A missing one reads `The email field is required.` |

### POST /api/organizations/sign-up

Send `multipart/form-data`. Validation: `StoreOrganizationWithOfferRequest` (`BaseFormRequest` shape). Rate limit `sign-ups`: 5 a minute and 50 a day per IP address.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `email` | string | required, email, unique in `organizations.email` and `users.email` | |
| `password` | string | required, min 8 | |
| `title` | string | required, max 255, unique in `organizations.title` | |
| `description` | string | required | |
| `phone_number` | string | required, 8 to 15 digits with an optional leading `+`, unique in `organizations.phone_number` and `users.phone` | |
| `open_at` | string | required, format `H:i` | `09:00` |
| `close_at` | string | required, format `H:i` | `21:00` |
| `confirmation_price` | number | required, numeric, min 0 | |
| `confirmation_status` | boolean | required | `1`/`0` |
| `booking_status` | boolean | required | `1`/`0` |
| `image` | file | required, image, jpg/jpeg/png/webp, max 5120 KB | Cover image |
| `logo` | file | required, image, jpg/jpeg/png/webp, max 5120 KB | |
| `categories` | array of integers | required, each must exist in `categories.id` | `categories[]=2`, or one JSON string `"[2,5]"` |
| `subcategories` | array of integers | required, each must exist in `sub_categories.id` | Note the spelling: `subcategories` here, `sub_categories` in the update route. Array or JSON string |
| `keywords` | array | optional, array | Keyword ids or objects with `id`. An id that does not exist answers 422 on `keywords.0` (its position). Array or JSON string |
| `location` | JSON | not validated | A JSON string or an object. Plain text is saved as text |
| `device_type` | string | optional | Saved with the referral |
| `ref_code` | string | optional | A promoter's referral code: records a sign-up for that promoter (Marketing plan). An unknown or disabled code is ignored |
| `category_id` | any | optional | Accepted and not used |
| `offer[title]` | string | required, max 255 | |
| `offer[description]` | string | required | |
| `offer[discount_type]` | string | required, `percentage` or `fixed` | |
| `offer[discount_value]` | number | required, numeric, from 0 to 99999999.99 | |
| `offer[start_date]` | date | required, `Y-m-d` | The offer is public from this day |
| `offer[end_date]` | date | required, `Y-m-d`, after `offer[start_date]` | |
| `offer[code]` | string | required, max 255, unique in `offers.code` | |
| `offer[category_id]` | integer | required, exists in `categories.id` | The offer's main category |
| `offer[categories]` | array of integers | required, each exists in `categories.id` | `offer[categories][]=2`. A JSON string is refused here, unlike `categories` |
| `offer[image]` | file | required, image, jpg/jpeg/png/webp, max 5120 KB | |

Send no other `offer[...]` field. `offer[status]`, `offer[usage_limit]` and `offer[number_of_uses]` are saved without any check.

One form part per line:

```http
POST /api/organizations/sign-up
Accept: application/json
Accept-Language: en
Content-Type: multipart/form-data

email: alnoor.clinic@example.com
password: S3cure-pass!
title: Al Noor Dental Clinic
description: Family dental care in Al Khuwair.
phone_number: +96824123456
open_at: 09:00
close_at: 21:00
confirmation_price: 5
confirmation_status: 1
booking_status: 1
image: (file) clinic.jpg
logo: (file) logo.png
categories[]: 2
subcategories[]: 8
subcategories[]: 9
keywords[]: 4
location: {"address":"Al Khuwair, Muscat","coordinates":{"lat":23.5957,"lng":58.4305}}
offer[title]: 20% off your first cleaning
offer[description]: For new patients until the end of February.
offer[discount_type]: percentage
offer[discount_value]: 20
offer[start_date]: 2027-01-01
offer[end_date]: 2027-02-28
offer[code]: ALNOOR20
offer[category_id]: 2
offer[categories][]: 2
offer[image]: (file) offer.jpg
```

#### 201 Created

```json
{
  "data": {
    "organization": {
      "email": "alnoor.clinic@example.com",
      "title": "Al Noor Dental Clinic",
      "description": "Family dental care in Al Khuwair.",
      "phone_number": "+96824123456",
      "open_at": "09:00",
      "close_at": "21:00",
      "confirmation_price": "5",
      "confirmation_status": "1",
      "booking_status": "1",
      "location": { "address": "Al Khuwair, Muscat", "coordinates": { "lat": 23.5957, "lng": 58.4305 } },
      "order": 41,
      "account_type": "organization",
      "city": "مسقط",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "created_at": "2026-12-23T09:15:02.000000Z",
      "id": 41,
      "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
      "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
      "email_verification_expires_at": "2026-12-25T09:15:02.000000Z"
    },
    "offer": {
      "title": "20% off your first cleaning",
      "description": "For new patients until the end of February.",
      "discount_type": "percentage",
      "discount_value": "20",
      "start_date": "2027-01-01",
      "end_date": "2027-02-28",
      "code": "ALNOOR20",
      "category_id": "2",
      "organization_id": 41,
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "created_at": "2026-12-23T09:15:02.000000Z",
      "id": 88,
      "image": "https://api.example.com/images/offers/offer_6769a1f2c3d02.jpg"
    }
  },
  "message": "Data Founded Successfully"
}
```

- The objects hold only what was saved in this request, so form values come back as strings and columns with database defaults (`status`, `rating`, the offer's `status`) are missing. Read the organization with `GET /api/organizations/{organization}` after sign-in for the full row.
- `location` and `city` are present only when `location` was sent.
- Side effects: a verification email goes to `email` (link valid 48 hours, `EmailVerificationTokenService`). The offer is saved with the database default status `active`. `benefits` sent here are ignored.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"email": "هذا البريد الإلكتروني مستخدم بالفعل"}}` | A rule failed. Some rules have Arabic-only custom messages (`email.unique`, `password.min`, the `required` rule of most fields, several `offer.*` rules); the others follow `Accept-Language`, for example `{"errors": {"title": "The title has already been taken."}}`. Offer fields are keyed `offer.title`, `offer.code`, `offer.image` and so on |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 5 sign-ups a minute or 50 a day from one IP address |
| 500 | `{"message": "Something went wrong. Please try again later."}` | A save failed. The database changes are rolled back |

---

## Public organization lists

### GET /api/organizations

Published organizations, 12 a page, ordered by `order`, then `rating` (high first), then newest.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional | Searches `title`, `email` and `description`, ignoring Arabic letter variants (`ة/ه`, `ى/ي`, `أ/إ/آ/ا`, `ؤ/و`) |
| `rating` | number | optional, 0 to 5 | Minimum rating |
| `number_of_reservations` | number | optional, min 0 | Minimum |
| `categories` | string | optional | Comma-separated category ids, `2,5` |
| `sub_categories` | string | optional | Comma-separated sub-category ids. When both are sent, an organization matches either list |
| `time` | string | optional, format `H:i:s` | Open at this time |
| `open_time`, `close_time` | string | optional, format `H:i:s` | Used only when both are sent: opens at or after `open_time` and closes at or before `close_time` |
| `page` | integer | optional | |

The time filters compare text, and most working hours are saved as `09:00` without seconds, which counts as earlier than `09:00:00`. So `open_time=09:00:00` leaves out an organization that opens at 09:00, and `time=21:00:00` one that closes at 21:00. Send `open_time` one second early (`08:59:59`) to include that opening time.

```http
GET /api/organizations?categories=2&rating=4&page=1
Accept: application/json
```

200 OK (`paginationResponse`):

```json
{
  "data": [
    {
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
      "active": 1,
      "status": "published",
      "rating": "4.50",
      "reviews_count": 12,
      "order": 3,
      "number_of_reservations": 48,
      "booking_status": 1,
      "created_at": "2026-10-01T08:00:00.000000Z",
      "updated_at": "2026-12-22T18:40:00.000000Z",
      "sub_categories_count": 2,
      "benefits_count": 3,
      "categories": [
        {
          "id": 2,
          "title_en": "Dental",
          "title_ar": "أسنان",
          "bg_color": "#E6F4F1",
          "icon_name": "tooth",
          "pivot": { "organization_id": 7, "category_id": 2 }
        }
      ],
      "keywords": [
        {
          "id": 4,
          "title": "Teeth whitening",
          "created_at": "2026-09-01T08:00:00.000000Z",
          "updated_at": "2026-09-01T08:00:00.000000Z",
          "pivot": { "organization_id": 7, "keyword_id": 4, "created_at": "2026-10-01T08:00:00.000000Z", "updated_at": "2026-10-01T08:00:00.000000Z" }
        }
      ],
      "category": {
        "id": 2,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "tooth",
        "pivot": { "organization_id": 7, "category_id": 2 }
      }
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 12,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

Each item is the organization row without the private fields listed in [the organization object](#the-organization-object).

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | Nothing matches, or a page past the last. Show an empty state |
| 422 | `{"message": "The rating may not be greater than 5.", "errors": {"rating": ["The rating may not be greater than 5."]}}` | A query value broke a rule above (Laravel default shape) |

### GET /api/organizations/top

The ten published organizations with the highest `rating`. No query fields.

```http
GET /api/organizations/top
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 7,
      "title": "Al Noor Dental Clinic",
      "description": "Family dental care in Al Khuwair.",
      "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
      "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
      "number_of_reservations": 48,
      "rating": "4.50",
      "location": { "address": "Al Khuwair, Muscat", "coordinates": { "lat": 23.5957, "lng": 58.4305 } },
      "categories": [
        { "id": 2, "title_en": "Dental", "title_ar": "أسنان", "bg_color": "#E6F4F1", "icon_name": "tooth", "pivot": { "organization_id": 7, "category_id": 2 } }
      ],
      "keywords": [
        { "id": 4, "title": "Teeth whitening", "created_at": "2026-09-01T08:00:00.000000Z", "updated_at": "2026-09-01T08:00:00.000000Z", "pivot": { "organization_id": 7, "keyword_id": 4, "created_at": "2026-10-01T08:00:00.000000Z", "updated_at": "2026-10-01T08:00:00.000000Z" } }
      ],
      "category": { "id": 2, "title_en": "Dental", "title_ar": "أسنان", "bg_color": "#E6F4F1", "icon_name": "tooth", "pivot": { "organization_id": 7, "category_id": 2 } }
    }
  ],
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | No published organization |

### GET /api/organizations/active

Published organizations with `active` = 1, in `order`.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `limit` | integer | optional, 1 to 100 | Default 12 |

```http
GET /api/organizations/active?limit=8
Accept: application/json
```

200 OK. Not paginated:

```json
{
  "data": [
    {
      "id": 7,
      "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
      "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
      "order": 3,
      "number_of_reservations": 48,
      "rating": "4.50",
      "open_at": "09:00",
      "close_at": "21:00",
      "title": "Al Noor Dental Clinic",
      "description": "Family dental care in Al Khuwair.",
      "confirmation_price": "5.00",
      "confirmation_status": 1,
      "booking_status": 1,
      "sub_categories_count": 2,
      "benefits_count": 3,
      "categories": [
        {
          "id": 2,
          "title_en": "Dental",
          "title_ar": "أسنان",
          "bg_color": "#E6F4F1",
          "icon_name": "tooth",
          "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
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
          "pivot": { "organization_id": 7, "keyword_id": 4, "created_at": "2026-10-01T08:00:00.000000Z", "updated_at": "2026-10-01T08:00:00.000000Z" }
        }
      ],
      "category": {
        "id": 2,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "tooth",
        "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "organization_id": 7, "category_id": 2 }
      }
    }
  ],
  "message": "Data Founded Successfully"
}
```

`categories` and `category` here hold whole [category rows](#rows-inside-an-organization). An empty result is `"data": []` with 200.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The limit may not be greater than 100.", "errors": {"limit": ["The limit may not be greater than 100."]}}` | `limit` outside 1 to 100 (Laravel default shape) |

### GET /api/organizations/options

Published organizations with a few fields each, 20 a page, in `order`. Built for pickers and search boxes.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional, max 255 | Searches as in `GET /api/organizations` |
| `page` | integer | optional | |

```http
GET /api/organizations/options?query=noor
Accept: application/json
```

200 OK (`SelectedOrganizationDataResource`). The pagination block has no page URLs:

```json
{
  "data": [
    {
      "id": 7,
      "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
      "description": "Family dental care in Al Khuwair.",
      "title": "Al Noor Dental Clinic",
      "email": "alnoor.clinic@example.com",
      "categories": [2]
    }
  ],
  "pagination": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 20,
    "total": 1
  }
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | Nothing matches |
| 422 | `{"message": "The query may not be greater than 255 characters.", "errors": {"query": ["The query may not be greater than 255 characters."]}}` | `query` is not a string or is longer than 255 characters (Laravel default shape) |

### GET /api/organizations/ids

The ids of all published organizations, for example to build static pages. No query fields.

```http
GET /api/organizations/ids
Accept: application/json
```

200 OK. Each id is wrapped in an object:

```json
{ "data": [ { "id": 3 }, { "id": 7 }, { "id": 12 } ], "message": "Data Founded Successfully" }
```

Errors: none besides `500`.

### GET /api/organizations/count

The number of all organizations, published or not. No query fields.

```http
GET /api/organizations/count
Accept: application/json
```

200 OK:

```json
{ "data": 41, "message": "Data Founded Successfully" }
```

Errors: none besides `500`.

### GET /api/organizations/without-working-hours

The ids of all organizations, published or not, with neither `open_at` nor `close_at` set. No query fields.

```http
GET /api/organizations/without-working-hours
Accept: application/json
```

200 OK. Plain ids:

```json
{ "data": [15, 22], "message": "Data Founded Successfully" }
```

Errors: none besides `500`.

### GET /api/organizations/locations

The map location of every published organization.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `category_id` | integer | optional, exists in `categories.id` | Keeps the organizations in that category |

```http
GET /api/organizations/locations?category_id=2
Accept: application/json
```

200 OK. Not paginated:

```json
{
  "data": [
    { "id": 7, "location": { "address": "Al Khuwair, Muscat", "coordinates": { "lat": 23.5957, "lng": 58.4305 } } },
    { "id": 12, "location": null }
  ],
  "message": "Data Founded Successfully"
}
```

Skip items whose `location` is `null`, a string, or has no `coordinates` when drawing pins.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The selected category id is invalid.", "errors": {"category_id": ["The selected category id is invalid."]}}` | `category_id` does not exist (Laravel default shape) |

---

## One organization's public page

### GET /api/organizations/{organization}

One organization with its categories, sub-categories, keywords and benefits. Public, but send the Bearer token when you have one: the organization itself and admins also get the private fields, and they can see the organization while it is not published.

No query or body fields.

```http
GET /api/organizations/7
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK, as seen by a guest or another account:

```json
{
  "data": {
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
    "active": 1,
    "status": "published",
    "rating": "4.50",
    "reviews_count": 12,
    "order": 3,
    "number_of_reservations": 48,
    "booking_status": 1,
    "created_at": "2026-10-01T08:00:00.000000Z",
    "updated_at": "2026-12-22T18:40:00.000000Z",
    "sub_categories": [
      {
        "id": 8,
        "title_en": "Cleaning",
        "title_ar": "تنظيف",
        "bg_color": "#FFFFFF",
        "icon_name": "brush",
        "image": "https://api.example.com/images/subcategories/cleaning_6769a1f2c3a35.png",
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
        "bg_color": "#E6F4F1",
        "icon_name": "tooth",
        "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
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
        "pivot": { "organization_id": 7, "keyword_id": 4, "created_at": "2026-10-01T08:00:00.000000Z", "updated_at": "2026-10-01T08:00:00.000000Z" }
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
    "category": {
      "id": 2,
      "title_en": "Dental",
      "title_ar": "أسنان",
      "bg_color": "#E6F4F1",
      "icon_name": "tooth",
      "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
      "is_active": 1,
      "created_at": "2026-09-01T08:00:00.000000Z",
      "updated_at": "2026-09-01T08:00:00.000000Z",
      "pivot": { "organization_id": 7, "category_id": 2 }
    }
  },
  "message": "Data Founded Successfully"
}
```

For the organization itself or an admin, `data` also holds these fields:

```json
{
  "email_verified": 1,
  "email_verified_at": "2026-10-01T09:12:00.000000Z",
  "email_verification_expires_at": null,
  "is_signed": 0,
  "failed_attempts": 0,
  "last_login_at": "2026-12-23T09:58:20.000000Z",
  "last_seen_at": "2026-12-23T10:01:05.000000Z",
  "account_type": "organization"
}
```

`category` is `null` when the organization has no category, and each of the four lists is `[]` when it is empty.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "Organization not found."}` | The organization is not `published` and the caller is not that organization or an admin |
| 404 | Laravel's model message | No organization with this id |

### GET /api/organizations/{organization}/categories

An organization's categories, with four columns each. No query fields.

```http
GET /api/organizations/7/categories
Accept: application/json
```

200 OK:

```json
{
  "data": [
    { "id": 2, "title_en": "Dental", "title_ar": "أسنان", "icon_name": "tooth", "pivot": { "organization_id": 7, "category_id": 2 } }
  ],
  "message": "Data Founded Successfully"
}
```

Unlike the profile route, this one does not check `status`. Errors: `404` for an unknown id.

### GET /api/organizations/{organization}/working-hours

Working hours and booking price. No query fields. Does not check `status`.

```http
GET /api/organizations/7/working-hours
Accept: application/json
```

200 OK:

```json
{
  "data": { "open_at": "09:00", "close_at": "21:00", "confirmation_price": "5.00", "confirmation_status": 1 },
  "message": "Data Founded Successfully"
}
```

Errors: `404` for an unknown id.

---

## The organization's own account

These three routes need a Bearer token.

### PUT /api/organizations/{organization}

Updates an organization. Allowed for the organization itself or an admin (`UpdateOrganizationRequest::authorize`). Send JSON, or `multipart/form-data` as `POST` with `_method=PUT` when it carries `image` or `logo` ([conventions.md](conventions.md#files)). Validation: `BaseFormRequest` shape.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `email` | string | sometimes, required, email, max 255, unique in `organizations.email` (except this one), unique in `users.email` | A change needs `current_password` from the organization itself |
| `password` | string | optional, nullable, min 8 | A change needs `current_password`. Empty or missing keeps the old one |
| `current_password` | string | required when the organization itself changes `email` or `password`; must match | Not asked of an admin editing another account |
| `title` | string | sometimes, required, max 255, unique in `organizations.title` (except this one) | |
| `description` | string | sometimes, required | |
| `accaptable_message` | string | nullable | |
| `unaccaptable_message` | string | nullable | |
| `location` | string | nullable, valid JSON string | Send the object encoded as a string, for example `"{\"address\":\"Al Khuwair, Muscat\",\"coordinates\":{\"lat\":23.5957,\"lng\":58.4305}}"`. An object fails the `json` rule |
| `phone_number` | string | sometimes, required, max 20, 8 to 15 digits with an optional leading `+`, unique in `organizations.phone_number` (except this one) and `users.phone` | A number saved in another form is accepted unchanged |
| `confirmation_price` | number | nullable, numeric | |
| `confirmation_status` | boolean | nullable | |
| `open_at`, `close_at` | string | nullable, format `H:i` or `H:i:s` | Saved as `H:i`. A value saved in another form is accepted unchanged. `null` clears the value, and with either one empty the slot routes answer 400 |
| `url` | string | nullable, url | |
| `image`, `logo` | file | nullable, image, jpg/jpeg/png/webp, max 5120 KB | Replaces the old file. Empty or missing keeps the old one |
| `booking_status` | boolean | optional, boolean | Not `null`. Off means no new bookings |
| `categories` | array of integers | nullable, array; each an integer that exists in `categories.id` | Replaces the categories; `[]` or `null` removes them. Array or JSON string |
| `sub_categories` | array of integers | nullable, array; each an integer that exists in `sub_categories.id` | Replaces the sub-categories; `[]` or `null` removes them. Array or JSON string |
| `keywords` | array | nullable, array | Ids or objects with `id`. An id that does not exist answers 422 on `keywords.0` (its position). Replaces the keywords; `[]` or `null` removes them. Array or JSON string |
| `benefits` | array of `{"title": "..."}` | nullable, array; each `title` required, string, max 255 | Replaces all benefits; `[]` or `null` removes them. Array or JSON string |
| `email_verified`, `email_verification_token` | boolean, string | admin only | |
| `active` | boolean | admin only | |
| `status` | string | admin only, `published`, `not_published` or `under_review` | Publishing makes the organization public |
| `number_of_reservations` | integer | admin only, min 0 | |
| `order` | integer | admin only, min 1, unique | |
| `account_type` | string | admin only, `organization` | |

Fields marked admin only are dropped without an error when the organization itself sends them. `rating`, `is_signed`, `features` and `cooperation_file` are ignored. A field that is not sent keeps its value, and unchanged values may be sent back.

```http
PUT /api/organizations/7
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "description": "Family and children's dental care in Al Khuwair.",
  "open_at": "08:30",
  "benefits": [ { "title": "Free first check-up" }, { "title": "Parking on site" } ],
  "sub_categories": [8, 9]
}
```

200 OK. `data` is the saved organization row, read again from the database, without relations (the private fields are included, since only the organization and admins can call this):

```json
{
  "data": {
    "id": 7,
    "email": "alnoor.clinic@example.com",
    "title": "Al Noor Dental Clinic",
    "description": "Family and children's dental care in Al Khuwair.",
    "accaptable_message": "Your booking is confirmed. See you soon.",
    "unaccaptable_message": "Sorry, this time is not available.",
    "location": { "address": "Al Khuwair, Muscat", "coordinates": { "lat": 23.5957, "lng": 58.4305 } },
    "city": "مسقط",
    "phone_number": "+96824123456",
    "confirmation_price": "5.00",
    "confirmation_status": 1,
    "open_at": "08:30",
    "close_at": "21:00",
    "url": "https://alnoor.example.com",
    "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
    "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
    "email_verified": 1,
    "email_verified_at": "2026-10-01T09:12:00.000000Z",
    "email_verification_expires_at": null,
    "active": 1,
    "status": "published",
    "rating": "4.50",
    "reviews_count": 12,
    "order": 3,
    "number_of_reservations": 48,
    "is_signed": 0,
    "failed_attempts": 0,
    "last_login_at": "2026-12-23T09:58:20.000000Z",
    "last_seen_at": "2026-12-23T10:01:05.000000Z",
    "booking_status": 1,
    "account_type": "organization",
    "created_at": "2026-10-01T08:00:00.000000Z",
    "updated_at": "2026-12-23T10:02:44.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

Read the profile again with `GET /api/organizations/{organization}` to show the new categories and benefits.

Side effects:

- A new `email` sets `email_verified` to false and `email_verified_at` to `null`, sends a verification link to the new address and a notice to the old one (`ReverifiesChangedEmail`).
- A new `password` signs out the organization's other devices. The organization's own token stays; an admin's change keeps none (`HasDeviceSessions`).

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"current_password": "The current password is incorrect."}}` | Wrong current password |
| 422 | `{"errors": {"current_password": "The current password field is required."}}` | Email or password change without it |
| 422 | `{"errors": {"email": "البريد الإلكتروني مستخدم من قبل."}}` | Another rule failed. Several fields have Arabic-only custom messages |
| 403 | `{"message": "This action is unauthorized."}` | The caller is neither this organization nor an admin |
| 401 | `{"message": "Unauthenticated."}` | No valid token |
| 404 | Laravel's model message | Unknown id |

### POST /api/organizations/{organization}/password-check

Checks the signed-in organization's password, for example before a sensitive form. Only the organization itself; admins get 403. Rate limit `password-checks`: 5 a minute per account.

| Field | Type | Rules |
| --- | --- | --- |
| `password` | string | required |

```http
POST /api/organizations/7/password-check
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "password": "S3cure-pass!" }
```

200 OK:

```json
{ "data": { "Message": "Password is Correct" }, "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The password is incorrect.", "errors": {"password": ["The password is incorrect."]}}` | Wrong password. The message follows `Accept-Language` (Laravel default shape) |
| 422 | `{"message": "The password field is required.", "errors": {"password": ["The password field is required."]}}` | Missing password (Laravel default shape) |
| 403 | `{"message": "You are not allowed to do this."}` | The caller is not this organization |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 5 checks a minute |

### DELETE /api/organizations/{organization}

Deletes the organization with its offers, benefits and images. Allowed for the organization itself or an admin. Its appointments, reviews and other rows linked by foreign key go with it. No body.

```http
DELETE /api/organizations/7
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "data": { "message": "Organization deleted successfully" }, "message": "Data Founded Successfully" }
```

When the organization deletes itself, clear the stored token and leave the organization area.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "You are not allowed to do this."}` | The caller is neither this organization nor an admin |
| 404 | Laravel's model message | Unknown id |

---

## Appointments

Statuses (`appointments.status`): `pending`, `confirmed`, `rejected`, `cancelled_by_user`, `cancelled_by_org`, `done`. A time the organization blocks is stored as a `cancelled_by_org` row with `user_id` `null`.

A slot is taken by `pending` and `confirmed` bookings and by blocked times. Cancelled and rejected bookings free their slot (`Appointment::scopeHoldingTheirTime`). A row without `end_time` holds 30 minutes from `start_time`.

All appointment times are clock times in Oman (`Asia/Muscat`), without a zone. "Today" and "now" below mean today and now in Oman.

Flow for a user:

1. Pick a date and show the free slots: `GET /api/organizations/{organization}/available-times` (or `all-times` to grey out taken ones).
2. Book: `POST /api/organizations/{organization}/appointments`. The booking starts `pending` and unpaid.
3. The organization confirms or rejects it: `POST /api/organizations/{organization}/appointments/{appointment}/response`.
4. Either side may cancel; past bookings can be deleted from the list.

### Appointment row

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | |
| `user_id` | integer or null | `null` for a blocked time |
| `organization_id` | integer | |
| `start_time`, `end_time` | string | Always `Y-m-d H:i:s`, clock time in Oman, for example `"2026-12-24 10:00:00"`. `end_time` can be `null` on older rows |
| `price` | string or null | The organization's `confirmation_price` at booking time |
| `is_paid` | boolean | `true` only for a booking paid through the Billing checkout |
| `status` | string | See above |
| `user_notes`, `organization_notes` | string or null | |
| `confirmed_at`, `rejected_at` | string or null | ISO 8601. The time the organization confirmed or rejected the booking |
| `cancelled_at` | string or null | ISO 8601. Set on cancel |
| `created_at`, `updated_at` | string | ISO 8601 |

### GET /api/organizations/{organization}/available-times

The free slots of one day, from `open_at` to the last slot that ends by `close_at`.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `date` | string | optional, format `Y-m-d` | Default today in Oman |
| `interval` | integer | optional, 5 to 240 | Slot length in minutes, default 30 |

```http
GET /api/organizations/7/available-times?date=2026-12-24&interval=30
Accept: application/json
```

200 OK:

```json
{
  "data": { "date": "2026-12-24", "available_times": ["09:00", "09:30", "11:00", "11:30"] },
  "message": "Data Founded Successfully"
}
```

Slots that start before now are left out, and so are slots that would end after `close_at`.

| Status | Body | When |
| --- | --- | --- |
| 400 | `{"message": {"ar": "لم يتم تحديد ساعات العمل لهذا المركز.", "en": "Working hours are not set for this organization."}}` | `open_at` or `close_at` is empty |
| 422 | `{"message": "The interval must be at least 5.", "errors": {"interval": ["The interval must be at least 5."]}}` | `date` or `interval` broke a rule (Laravel default shape) |
| 404 | Laravel's model message | Unknown organization |

### GET /api/organizations/{organization}/all-times

Every slot of one day, each marked `booked` or `available`. Same query fields, slots and errors as `available-times`. A slot that starts before now is marked `booked`, because it can no longer be booked.

```http
GET /api/organizations/7/all-times?date=2026-12-24
Accept: application/json
```

200 OK:

```json
{
  "data": {
    "date": "2026-12-24",
    "all_times": [
      { "time": "09:00", "status": "available" },
      { "time": "09:30", "status": "available" },
      { "time": "10:00", "status": "booked" },
      { "time": "10:30", "status": "booked" }
    ]
  },
  "message": "Data Founded Successfully"
}
```

### GET /api/organizations/{organization}/booked-times

The organization's times that are held and have not ended yet, grouped by day, soonest first. Public. No query fields.

```http
GET /api/organizations/7/booked-times
Accept: application/json
```

200 OK. The list sits in `data.data`:

```json
{
  "data": {
    "data": [
      {
        "book_day": "2026-12-24",
        "times": [
          { "time": "10:00", "status": "confirmed" },
          { "time": "12:00", "status": "cancelled_by_org" }
        ]
      },
      {
        "book_day": "2026-12-26",
        "times": [ { "time": "17:30", "status": "pending" } ]
      }
    ],
    "count": 3
  },
  "message": "Data Founded Successfully"
}
```

`status` is `pending` or `confirmed` for a booking and `cancelled_by_org` for a time the organization blocked. Cancelled, rejected and done bookings and times that have ended are left out. `time` is the start time, listed under the day it starts. Use `available-times` or `all-times` to decide what can be booked.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | The organization has no upcoming held times |
| 404 | Laravel's model message | Unknown organization |

### POST /api/organizations/{organization}/appointments

Books an appointment for the signed-in user, without payment; a paid booking goes through the Billing checkout. The booking is always saved unpaid (`"is_paid": false`). Organization tokens get 403. The route does not check the organization's `status`, so show the booking button only on a published organization.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `start_time` | string | required, format `Y-m-d H:i` or `Y-m-d H:i:s` | Clock time in Oman, `"2026-12-24 10:00"`. Must not have passed |
| `end_time` | string | optional, format `Y-m-d H:i` or `Y-m-d H:i:s`, after `start_time` | Default: `start_time` plus 30 minutes |
| `user_notes` | string | optional, string | |

Do not send `is_paid`; it is ignored.

```http
POST /api/organizations/7/appointments
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{ "start_time": "2026-12-24 10:00", "user_notes": "First visit." }
```

#### 201 Created

```json
{
  "data": {
    "ar": "تم إرسال طلب الحجز بنجاح.",
    "en": "Booking request sent successfully.",
    "appointment": {
      "user_id": 42,
      "organization_id": 7,
      "start_time": "2026-12-24 10:00:00",
      "end_time": "2026-12-24 10:30:00",
      "price": "5.00",
      "status": "pending",
      "is_paid": false,
      "user_notes": "First visit.",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "created_at": "2026-12-23T09:15:02.000000Z",
      "id": 55
    }
  },
  "message": "Data Founded Successfully"
}
```

Side effects: the organization gets a notification (saved, and sent live as `NotificationSent` on the private channel `notifications.organization.{id}`; see the Messaging plan) and a "New Appointment Request" email.

#### Errors

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": {"start_time": ["The start time does not match the format Y-m-d H:i."]}}` | A rule failed. Note the field errors sit in `message` |
| 422 | `{"message": {"ar": "هذا المركز لا يستقبل الحجوزات حاليا.", "en": "This organization is not taking bookings."}}` | The organization's `booking_status` is off, or it is not `published` |
| 422 | `{"message": {"ar": "لا يمكن الحجز في وقت مضى.", "en": "Selected time has already passed."}}` | `start_time` is before now in Oman |
| 400 | `{"message": {"ar": "الوقت المحدد خارج ساعات العمل.", "en": "Selected time is outside working hours."}}` | The booking starts before `open_at` or ends after `close_at`, or the organization has no working hours |
| 409 | `{"message": {"ar": "هذا الموعد محجوز بالفعل.", "en": "This time slot is already booked."}}` | Overlaps a pending or confirmed booking or a blocked time |
| 403 | `{"message": {"ar": "غير مصرح لك بتنفيذ هذا الإجراء.", "en": "You are not allowed to do this."}}` | An organization token |
| 404 | Laravel's model message | Unknown organization |

### POST /api/organizations/{organization}/blocked-times

Blocks times in the organization's own calendar so users cannot book them. Only the organization itself.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `appointments` | array | required, not empty | A list, or the same list as a JSON string |
| `appointments[].start_time` | string | needed; `Y-m-d H:i:s` or `Y-m-d H:i` | Clock time in Oman, `"2026-12-24 12:00:00"` |
| `appointments[].end_time` | string | needed; the same formats, after `start_time` | `"2026-12-24 13:00:00"` |

Items without both times are skipped. An item with the same `start_time` and `end_time` as an existing row of this organization is skipped. An item whose `end_time` has already passed in Oman is skipped too, so a page may send a whole day.

```http
POST /api/organizations/7/blocked-times
Accept: application/json
Content-Type: application/json
Authorization: Bearer 7|Lm2Qa9Vt4Rk8Wn1Pz6Xc3Hb5Jd0Fs7Gu2Ye

{
  "appointments": [
    { "start_time": "2026-12-24 12:00:00", "end_time": "2026-12-24 13:00:00" },
    { "start_time": "2026-12-25 09:00:00", "end_time": "2026-12-25 11:00:00" }
  ]
}
```

200 OK:

```json
{
  "data": { "message": "Appointments added successfully", "inserted_count": 2 },
  "message": "Data Founded Successfully"
}
```

To unblock a time, delete its row with `DELETE /api/appointments/{appointment}` (find the id in the organization's appointment list, where blocked rows have `user` `null`).

| Status | Body | When |
| --- | --- | --- |
| 400 | `{"message": "No appointments provided"}` | No `appointments` field |
| 400 | `{"message": "Appointments list is empty"}` | Empty list or a string that is not JSON |
| 409 | `{"message": "No new appointments to insert"}` | Every item was skipped |
| 422 | Laravel default shape, with the item's position: `{"message": "...", "errors": {"appointments.0.end_time": ["..."]}}` | An item has a time in another format, or ends before it starts. Nothing is saved |
| 403 | `{"message": {"ar": "غير مصرح لك بتنفيذ هذا الإجراء.", "en": "You are not allowed to do this."}}` | The caller is not this organization |
| 500 | `{"message": "Something went wrong. Please try again later."}` | A time the database cannot read |

### POST /api/organizations/{organization}/appointments/{appointment}/response

Confirms or rejects a pending booking. Only the organization itself.

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, `confirmed` or `rejected` |
| `organization_notes` | string | optional, max 500 |

```http
POST /api/organizations/7/appointments/55/response
Accept: application/json
Content-Type: application/json
Authorization: Bearer 7|Lm2Qa9Vt4Rk8Wn1Pz6Xc3Hb5Jd0Fs7Gu2Ye

{ "status": "confirmed", "organization_notes": "Please arrive 10 minutes early." }
```

200 OK. `data` is the updated appointment row:

```json
{
  "data": {
    "id": 55,
    "user_id": 42,
    "organization_id": 7,
    "start_time": "2026-12-24 10:00:00",
    "end_time": "2026-12-24 10:30:00",
    "price": "5.00",
    "is_paid": false,
    "status": "confirmed",
    "user_notes": "First visit.",
    "organization_notes": "Please arrive 10 minutes early.",
    "confirmed_at": "2026-12-23T11:40:10.000000Z",
    "rejected_at": null,
    "cancelled_at": null,
    "created_at": "2026-12-23T09:15:02.000000Z",
    "updated_at": "2026-12-23T11:40:10.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

`confirmed_at` (on `confirmed`) or `rejected_at` (on `rejected`) is set to the time of the answer.

Side effects: the user gets a notification whose text is the organization's `accaptable_message` or `unaccaptable_message` (or a default Arabic text), live on `notifications.user.{id}`, and an email titled "Your Appointment Has Been Confirmed" or "Your Appointment Has Been Rejected".

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": {"status": ["The selected status is invalid."]}}` | A rule failed (field errors inside `message`) |
| 403 | `{"message": {"ar": "غير مصرح لك بتنفيذ هذا الإجراء.", "en": "You are not allowed to do this."}}` | The caller is not this organization |
| 403 | `{"message": {"ar": "هذا الموعد لا يخص هذا المركز.", "en": "This appointment does not belong to this organization."}}` | The appointment is another organization's |
| 409 | `{"message": {"ar": "تم الرد على هذا الموعد مسبقًا.", "en": "This appointment has already been responded to."}}` | The appointment is not `pending` |
| 404 | Laravel's model message | Unknown organization or appointment |

### GET /api/accounts/{type}/{id}/appointments

An account's appointments, newest `start_time` first, 10 a page. `{type}` is `user` or `organization` (any other value is a route 404). Only that account or an admin.

| Path or query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `{type}` | path | `user` or `organization` | |
| `{id}` | path | number | The account id |
| `status` | query | optional, any value | Exact status, such as `pending`. Leave it out for all: an empty `status=` finds nothing |
| `date` | query | optional, format `Y-m-d` | Appointments starting that day |
| `page` | query | optional | |

```http
GET /api/accounts/organization/7/appointments?status=pending&page=1
Accept: application/json
Authorization: Bearer 7|Lm2Qa9Vt4Rk8Wn1Pz6Xc3Hb5Jd0Fs7Gu2Ye
```

200 OK (`paginationResponse`):

```json
{
  "data": [
    {
      "id": 55,
      "user_id": 42,
      "organization_id": 7,
      "start_time": "2026-12-24 10:00:00",
      "end_time": "2026-12-24 10:30:00",
      "price": "5.00",
      "is_paid": false,
      "status": "pending",
      "user_notes": "First visit.",
      "organization_notes": null,
      "confirmed_at": null,
      "rejected_at": null,
      "cancelled_at": null,
      "created_at": "2026-12-23T09:15:02.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "user": { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg", "email": "mariam.alhinai@example.com" },
      "organization": { "id": 7, "title": "Al Noor Dental Clinic", "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png", "email": "alnoor.clinic@example.com" }
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 10,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

`user` is `null` on blocked times. An empty page is `"data": []` with 200, and so is an account id that does not exist, when an admin asks.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": {"ar": "غير مصرح لك بتنفيذ هذا الإجراء.", "en": "You are not allowed to do this."}}` | The caller is not that account and not an admin |
| 422 | `{"message": "The date does not match the format Y-m-d.", "errors": {"date": ["The date does not match the format Y-m-d."]}}` | Bad `date` (Laravel default shape) |

### POST /api/appointments/{appointment}/cancel

Cancels a `pending` or `confirmed` booking as the user or the organization in it. The status becomes `cancelled_by_user` or `cancelled_by_org` and `cancelled_at` is set. Admins who are not a party get 403. No body.

```http
POST /api/appointments/55/cancel
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "data": "The appointment was cancelled successfully.", "message": "Data Founded Successfully" }
```

Side effects: the other party gets a notification (live on its `notifications.{type}.{id}` channel) and an email. Show the cancel button only on `pending` and `confirmed` bookings. To free a blocked time (`user_id` `null`), delete it instead.

| Status | Body | When |
| --- | --- | --- |
| 409 | `{"message": {"ar": "لا يمكن إلغاء هذا الموعد لأنه لم يعد نشطا.", "en": "This appointment can no longer be cancelled."}}` | The booking is not `pending` or `confirmed` (already cancelled, rejected or done), or it is a blocked time |
| 403 | `{"message": {"ar": "غير مصرح لك بتنفيذ هذا الإجراء.", "en": "You are not allowed to do this."}}` | The caller is not the appointment's user or organization |
| 404 | Laravel's model message | Unknown appointment |

### DELETE /api/appointments/{appointment}

Deletes an appointment that is no longer active, as the user or the organization in it. Both sides share one row, so it disappears from the other side's list too. No body.

```http
DELETE /api/appointments/55
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{
  "data": { "ar": "تم حذف الموعد بنجاح.", "en": "The appointment was deleted successfully.", "appointment_id": 55 },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 400 | `{"message": {"ar": "لا يمكن حذف المواعيد النشطة، قم بإلغائها أولاً.", "en": "You cannot delete active appointments. Please cancel them first."}}` | Status is `pending` or `confirmed` |
| 403 | `{"message": {"ar": "غير مصرح لك بتنفيذ هذا الإجراء.", "en": "You are not allowed to do this."}}` | The caller is not a party |
| 404 | Laravel's model message | Unknown appointment |

---

## Offers

Offer statuses: `waiting`, `active` (database default), `expired`. The public sees an offer only while it is `active`, today in Oman is from its `start_date` to its `end_date`, and its organization is `published` (`Offer::scopePubliclyVisible`). An `active` offer that starts later appears on that day by itself. Nothing changes an offer's `status` by itself when its dates pass.

### Offer row

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | |
| `title`, `description` | string | `description` may be `null` |
| `image` | string or null | Full URL |
| `number_of_uses` | integer | |
| `usage_limit` | integer or null | |
| `discount_type` | string | `percentage` or `fixed` |
| `discount_value` | string | Decimal |
| `code` | string or null | Unique |
| `start_date`, `end_date` | string | `"2027-01-01"` |
| `status` | string | |
| `organization_id` | integer or null | `null` only after an admin cleared it |
| `category_id` | integer | The main category |
| `created_at`, `updated_at` | string | ISO 8601 |

Lists load `organization` (`id`, `title`, `description`, `image`, `rating`), `category` and `categories` (the extra categories, each with `pivot: {"offer_id", "category_id"}`).

### GET /api/offers

Offers the public may see (see above), 10 a page.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional | Searches `title` and `description`, ignoring Arabic letter variants |
| `category` | integer | optional | One category id, matched against the extra `categories` |
| `sort_by` | string | optional | `newest` (default), `popular` (most used), `expiring` (soonest `end_date`), `discount` (biggest first; a fixed amount counts as a tenth of a percentage). Any other value sorts by newest |
| `per_page` | integer | optional, 1 to 100 | Default 10 |
| `page` | integer | optional | |

```http
GET /api/offers?sort_by=expiring&per_page=12
Accept: application/json
```

200 OK (`paginationResponse`):

```json
{
  "data": [
    {
      "id": 88,
      "title": "20% off your first cleaning",
      "description": "For new patients until the end of February.",
      "image": "https://api.example.com/images/offers/offer_6769a1f2c3d02.jpg",
      "number_of_uses": 3,
      "usage_limit": 100,
      "discount_type": "percentage",
      "discount_value": "20.00",
      "code": "ALNOOR20",
      "start_date": "2027-01-01",
      "end_date": "2027-02-28",
      "status": "active",
      "organization_id": 7,
      "category_id": 2,
      "created_at": "2026-12-23T09:15:02.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "organization": {
        "id": 7,
        "title": "Al Noor Dental Clinic",
        "description": "Family dental care in Al Khuwair.",
        "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
        "rating": "4.50"
      },
      "category": { "id": 2, "title_en": "Dental", "title_ar": "أسنان", "bg_color": "#E6F4F1", "icon_name": "tooth" },
      "categories": [
        {
          "id": 2,
          "title_en": "Dental",
          "title_ar": "أسنان",
          "bg_color": "#E6F4F1",
          "icon_name": "tooth",
          "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
          "is_active": 1,
          "created_at": "2026-09-01T08:00:00.000000Z",
          "updated_at": "2026-09-01T08:00:00.000000Z",
          "pivot": { "offer_id": 88, "category_id": 2 }
        }
      ]
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 12,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

An empty page is `"data": []` with 200.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The per page may not be greater than 100.", "errors": {"per_page": ["The per page may not be greater than 100."]}}` | `per_page` outside 1 to 100 (Laravel default shape) |

### GET /api/organizations/{organization}/offers

One organization's offers that the public may see (active, started and not ended, organization `published`), biggest discount first.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `limit` | integer | optional, 1 to 100 | Page size, default 10 |
| `page` | integer | optional | |

The answer shape depends on the query:

- `limit` without `page`: a plain list, `{"data": [ ... ], "message": "Data Founded Successfully"}`, for a "top offers" strip.
- Otherwise: `paginationResponse` as in `GET /api/offers`.

```http
GET /api/organizations/7/offers?limit=3
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 88,
      "title": "20% off your first cleaning",
      "description": "For new patients until the end of February.",
      "image": "https://api.example.com/images/offers/offer_6769a1f2c3d02.jpg",
      "number_of_uses": 3,
      "usage_limit": 100,
      "discount_type": "percentage",
      "discount_value": "20.00",
      "code": "ALNOOR20",
      "start_date": "2027-01-01",
      "end_date": "2027-02-28",
      "status": "active",
      "organization_id": 7,
      "category_id": 2,
      "created_at": "2026-12-23T09:15:02.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "organization": {
        "id": 7,
        "title": "Al Noor Dental Clinic",
        "description": "Family dental care in Al Khuwair.",
        "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
        "rating": "4.50"
      },
      "category": { "id": 2, "title_en": "Dental", "title_ar": "أسنان", "bg_color": "#E6F4F1", "icon_name": "tooth" },
      "categories": [
        {
          "id": 2,
          "title_en": "Dental",
          "title_ar": "أسنان",
          "bg_color": "#E6F4F1",
          "icon_name": "tooth",
          "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
          "is_active": 1,
          "created_at": "2026-09-01T08:00:00.000000Z",
          "updated_at": "2026-09-01T08:00:00.000000Z",
          "pivot": { "offer_id": 88, "category_id": 2 }
        }
      ]
    }
  ],
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | No offer the public may see, also when the organization is not published |
| 422 | `{"message": "The limit may not be greater than 100.", "errors": {"limit": ["The limit may not be greater than 100."]}}` | `limit` outside 1 to 100 (Laravel default shape) |
| 404 | Laravel's model message | Unknown organization |

### GET /api/organizations/{organization}/offers/all

All of an organization's offers, every status, newest first, 12 a page. For the organization's "my offers" screen. Only the organization itself or an admin.

| Query | Type | Rules |
| --- | --- | --- |
| `page` | integer | optional |

```http
GET /api/organizations/7/offers/all?page=1
Accept: application/json
Authorization: Bearer 7|Lm2Qa9Vt4Rk8Wn1Pz6Xc3Hb5Jd0Fs7Gu2Ye
```

200 OK (`paginationResponse`). `category` is the whole category row here:

```json
{
  "data": [
    {
      "id": 91,
      "title": "Free X-ray with a check-up",
      "description": null,
      "image": null,
      "number_of_uses": 0,
      "usage_limit": null,
      "discount_type": "fixed",
      "discount_value": "15.00",
      "code": null,
      "start_date": "2027-03-01",
      "end_date": "2027-04-30",
      "status": "waiting",
      "organization_id": 7,
      "category_id": 2,
      "created_at": "2026-12-23T09:15:02.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "category": {
        "id": 2,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "tooth",
        "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z"
      },
      "categories": [
        {
          "id": 2,
          "title_en": "Dental",
          "title_ar": "أسنان",
          "bg_color": "#E6F4F1",
          "icon_name": "tooth",
          "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
          "is_active": 1,
          "created_at": "2026-09-01T08:00:00.000000Z",
          "updated_at": "2026-09-01T08:00:00.000000Z",
          "pivot": { "offer_id": 91, "category_id": 2 }
        }
      ],
      "organization": {
        "id": 7,
        "title": "Al Noor Dental Clinic",
        "description": "Family dental care in Al Khuwair.",
        "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
        "rating": "4.50"
      }
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 12,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "You can only list your own offers."}` | The caller is neither this organization nor an admin |
| 404 | `{}` | The organization has no offers |
| 404 | Laravel's model message | Unknown organization |

### POST /api/offers

Creates an offer. Allowed for the organization named in `organization_id` or an admin (`StoreOfferRequest::authorize`). Send `multipart/form-data` when it has an image. Validation: `BaseFormRequest` shape.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `organization_id` | integer | required, exists in `organizations.id` | The signed-in organization's own id, unless an admin |
| `title` | string | required, max 255 | |
| `description` | string | nullable | |
| `image` | file | nullable, image, jpg/jpeg/png/webp, max 5120 KB | |
| `discount_type` | string | required, `percentage` or `fixed` | |
| `discount_value` | number | required, numeric, from 0 to 99999999.99 | |
| `usage_limit` | integer | nullable, min 1 | |
| `number_of_uses` | integer | optional, integer, min 0 | Not `null` |
| `start_date` | date | required, `Y-m-d`, today in Oman or later | |
| `end_date` | date | required, `Y-m-d`, on or after `start_date` | |
| `status` | string | optional, `waiting`, `active` or `expired` | Not `null`. Default `active` |
| `category_id` | integer | required, exists in `categories.id` | Main category |
| `categories` | array of integers | required, array; each an integer that exists in `categories.id` | The extra categories. A list (JSON array or `categories[]=2`) or the same list as a JSON string such as `"[2,5]"` |
| `code` | string | nullable, max 50, unique in `offers.code` | |

`per_user_limit`, `title_en` and `description_en` are ignored.

```http
POST /api/offers
Accept: application/json
Content-Type: multipart/form-data
Authorization: Bearer 7|Lm2Qa9Vt4Rk8Wn1Pz6Xc3Hb5Jd0Fs7Gu2Ye

organization_id: 7
title: Free check-up with any cleaning
description: Valid on weekdays.
discount_type: fixed
discount_value: 10
start_date: 2027-01-05
end_date: 2027-03-31
status: active
category_id: 2
categories[]: 2
categories[]: 5
code: CHECKUP10
image: (file) checkup.jpg
```

201 Created:

```json
{
  "data": {
    "title": "Free check-up with any cleaning",
    "description": "Valid on weekdays.",
    "discount_type": "fixed",
    "discount_value": "10",
    "start_date": "2027-01-05",
    "end_date": "2027-03-31",
    "status": "active",
    "organization_id": "7",
    "category_id": "2",
    "code": "CHECKUP10",
    "updated_at": "2026-12-23T12:01:00.000000Z",
    "created_at": "2026-12-23T12:01:00.000000Z",
    "id": 89,
    "image": "https://api.example.com/images/offers/checkup_676a0b11c2e45.jpg",
    "categories": [
      {
        "id": 2,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "tooth",
        "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "offer_id": 89, "category_id": 2 }
      },
      {
        "id": 5,
        "title_en": "Cosmetic",
        "title_ar": "تجميل",
        "bg_color": "#FCE7F3",
        "icon_name": "sparkles",
        "image": "https://api.example.com/images/categories/cosmetic_6769a1f2c3a22.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "offer_id": 89, "category_id": 5 }
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

The object holds the values as sent plus `categories`; fields not sent, such as `number_of_uses`, are missing.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | The caller is not the organization in `organization_id` and not an admin. Checked before validation, so a missing `organization_id` also answers 403 |
| 422 | `{"errors": {"end_date": "تاريخ نهاية العرض مطلوب"}}` | A rule failed. `title`, `discount_type`, `discount_value`, `start_date`, `end_date` and `category_id` have Arabic-only custom messages for some rules; the others follow `Accept-Language`, for example `{"errors": {"start_date": "The start date must be a date after or equal to today."}}`. A bad category id is keyed `categories.0` and so on |

### GET /api/offers/{offer}

One offer for an edit form. Any signed-in account can read an offer the public may see; an offer that is waiting, expired, not started, past its `end_date` or of an unpublished organization is shown only to that organization and to admins. No query fields.

```http
GET /api/offers/88
Accept: application/json
Authorization: Bearer 7|Lm2Qa9Vt4Rk8Wn1Pz6Xc3Hb5Jd0Fs7Gu2Ye
```

200 OK. `categories` is a list of ids here:

```json
{
  "data": {
    "id": 88,
    "title": "20% off your first cleaning",
    "description": "For new patients until the end of February.",
    "image": "https://api.example.com/images/offers/offer_6769a1f2c3d02.jpg",
    "number_of_uses": 3,
    "usage_limit": 100,
    "discount_type": "percentage",
    "discount_value": "20.00",
    "code": "ALNOOR20",
    "start_date": "2027-01-01",
    "end_date": "2027-02-28",
    "status": "active",
    "organization_id": 7,
    "category_id": 2,
    "created_at": "2026-12-23T09:15:02.000000Z",
    "updated_at": "2026-12-23T09:15:02.000000Z",
    "category": {
      "id": 2,
      "title_en": "Dental",
      "title_ar": "أسنان",
      "bg_color": "#E6F4F1",
      "icon_name": "tooth",
      "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
      "is_active": 1,
      "created_at": "2026-09-01T08:00:00.000000Z",
      "updated_at": "2026-09-01T08:00:00.000000Z"
    },
    "categories": [2],
    "organization": {
      "id": 7,
      "title": "Al Noor Dental Clinic",
      "description": "Family dental care in Al Khuwair.",
      "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
      "rating": "4.50"
    }
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "Offer not found."}` | The public may not see the offer, and the caller is neither its organization nor an admin |
| 404 | Laravel's model message | Unknown offer |
| 401 | `{"message": "Unauthenticated."}` | No valid token |

---

## Reviews

A user leaves one review per organization; posting again updates it. Every new, changed or deleted review recounts the organization's `rating` and `reviews_count`.

### GET /api/organizations/{organization}/reviews

Reviews with their authors, newest first, 10 a page.

| Query | Type | Rules |
| --- | --- | --- |
| `page` | integer | optional |

```http
GET /api/organizations/7/reviews?page=1
Accept: application/json
```

200 OK. The pagination block has no page URLs and no `message`:

```json
{
  "data": [
    {
      "id": 31,
      "stars": 5,
      "head_line": "Gentle and quick",
      "content": "The dentist explained every step. No waiting at all.",
      "like_counts": 2,
      "user_id": 42,
      "organization_id": 7,
      "created_at": "2026-12-20T15:30:00.000000Z",
      "updated_at": "2026-12-20T15:30:00.000000Z",
      "user": { "id": 42, "name": "Mariam Al Hinai", "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg" }
    }
  ],
  "pagination": { "current_page": 1, "last_page": 2, "total": 12, "per_page": 10 }
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No reviews Founded For THis Organization"}` | No reviews, or a page past the last. Show an empty state |
| 404 | Laravel's model message | Unknown organization |

### GET /api/organizations/{organization}/reviews/summary

The total, the average and each star's count and share. No query fields.

```http
GET /api/organizations/7/reviews/summary
Accept: application/json
```

200 OK. No `data` wrapper:

```json
{
  "organization_id": 7,
  "total_reviews": 12,
  "average_rating": 4.5,
  "reviews_count_by_stars": {
    "1": { "count": 0, "percentage": 0 },
    "2": { "count": 0, "percentage": 0 },
    "3": { "count": 1, "percentage": 8.33 },
    "4": { "count": 4, "percentage": 33.33 },
    "5": { "count": 7, "percentage": 58.33 }
  }
}
```

`reviews_count_by_stars` is an object keyed `"1"` to `"5"`. With no reviews every count, percentage and `average_rating` is `0`. Errors: `404` for an unknown organization.

### GET /api/organizations/{organization}/review-likes/{userId}

The ids of this organization's reviews that the signed-in user liked, to fill the like buttons. Public, but it answers only for the caller's own likes: send the user's Bearer token and the user's own id.

No query or body fields.

```http
GET /api/organizations/7/review-likes/42
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "data": [31, 36] }
```

Without a token, with an organization token, or with another user's id, the answer is `{"data": []}` with 200. Errors: `404` for an unknown organization.

### POST /api/organization-reviews

Adds or updates the signed-in user's review of an organization. Organization tokens get 403. Rate limit `reviews`: 10 an hour per account. Validation: `BaseFormRequest` shape.

| Field | Type | Rules |
| --- | --- | --- |
| `organization_id` | integer | required, exists in `organizations.id` |
| `stars` | integer | required, 1 to 5 |
| `head_line` | string | required, max 255 |
| `content` | string | required, 4 to 5000 characters |

```http
POST /api/organization-reviews
Accept: application/json
Content-Type: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO

{
  "organization_id": 7,
  "stars": 5,
  "head_line": "Gentle and quick",
  "content": "The dentist explained every step. No waiting at all."
}
```

201 Created for a new review, 200 OK when it updated the user's earlier review. `user` is the author's own whole account row ([the user object](users.md#the-user-object)):

```json
{
  "data": {
    "user_id": 42,
    "organization_id": 7,
    "stars": 5,
    "head_line": "Gentle and quick",
    "content": "The dentist explained every step. No waiting at all.",
    "updated_at": "2026-12-23T12:10:00.000000Z",
    "created_at": "2026-12-23T12:10:00.000000Z",
    "id": 31,
    "user": {
      "id": 42,
      "name": "Mariam Al Hinai",
      "email": "mariam.alhinai@example.com",
      "role": "user",
      "status": "active",
      "failed_attempts": 0,
      "last_login_at": "2026-12-23T09:15:02.000000Z",
      "last_seen_at": "2026-12-23T12:09:40.000000Z",
      "account_type": "user",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg",
      "location": { "lat": 23.588, "lng": 58.3829 },
      "phone": "+96891234567",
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
  },
  "message": "Data Founded Successfully"
}
```

A new review's object has no `like_counts` (it starts at 0). An updated review's object has the same fields plus `like_counts`, and keeps its `id` and `created_at`.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"stars": "يجب تحديد التقييم بالنجوم."}}` | A rule failed. Most rules have Arabic-only custom messages |
| 403 | `{"message": "This action is unauthorized."}` | An organization token |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 10 in an hour |

### DELETE /api/organization-reviews/{review}

Deletes a review. Allowed for its author or an admin. No body.

```http
DELETE /api/organization-reviews/31
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "data": "Review deleted successfully.", "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "You are not allowed to do this."}` | Not the author and not an admin |
| 404 | Laravel's model message | Unknown review |

### POST /api/organization-reviews/{review}/likes

Likes a review as the signed-in user. Once per user and review. No body.

```http
POST /api/organization-reviews/31/likes
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

201 Created:

```json
{
  "data": {
    "user_id": 42,
    "review_id": 31,
    "organization_id": 7,
    "updated_at": "2026-12-23T12:20:00.000000Z",
    "created_at": "2026-12-23T12:20:00.000000Z",
    "id": 140
  },
  "message": "User reacted successfully."
}
```

The review's `like_counts` goes up by one.

| Status | Body | When |
| --- | --- | --- |
| 200 | `{"message": "User has already reacted to this review."}` | Already liked. Nothing changes; treat it as liked |
| 403 | `{"message": "Only user accounts can react to reviews."}` | An organization token |
| 404 | Laravel's model message | Unknown review |

### DELETE /api/organization-reviews/{review}/likes

Removes the signed-in user's like. User only. No body.

```http
DELETE /api/organization-reviews/31/likes
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
```

200 OK:

```json
{ "message": "User successfully removed their reaction." }
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No reaction found to remove."}` | The user had not liked it |
| 403 | `{"message": "Only user accounts can use this."}` | An organization token |
| 404 | Laravel's model message | Unknown review |

---

## Terms and privacy points for organizations

Two public lists, each point in English and Arabic, for the sign-up page. Admins edit them under [admin screens](#admin-terms-and-privacy-points).

### Point object

| Field | Type |
| --- | --- |
| `id` | integer |
| `content_en` | string |
| `content_ar` | string |
| `created_at`, `updated_at` | string, ISO 8601 |

### GET /api/organization-terms

All terms points. No query fields. Not paginated.

```http
GET /api/organization-terms
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 1,
      "content_en": "Answer booking requests within 24 hours.",
      "content_ar": "الرد على طلبات الحجز خلال 24 ساعة.",
      "created_at": "2026-09-01T08:00:00.000000Z",
      "updated_at": "2026-09-01T08:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

Errors: none.

### GET /api/organization-policies

All privacy points. Same shape as the terms list.

```http
GET /api/organization-policies
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 1,
      "content_en": "We keep patient data inside Oman.",
      "content_ar": "نحتفظ ببيانات المرضى داخل سلطنة عُمان.",
      "created_at": "2026-09-01T08:00:00.000000Z",
      "updated_at": "2026-09-01T08:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

Errors: none.

---

## Admin screens

All routes below are under `/api/dashboard/...`, need an admin token and share the `admin` limit ([conventions.md](conventions.md#access-levels-used-in-the-plans)). A non-admin gets `403 {"message": "Access denied. Admins only."}` for every id, existing or not. The organization edit and delete screens use the shared routes `PUT` and `DELETE /api/organizations/{organization}` above, where an admin may also set `status`, `active`, `order` and the other admin-only fields.

### Admin organizations

#### GET /api/dashboard/organizations

All organizations, any status, newest first, 12 a page, with relations.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional | Searches as in the public list |
| `status` | string | optional, `published`, `not_published` or `under_review` | |
| `rating` | number | optional, 0 to 5 | Minimum |
| `number_of_reservations` | number | optional, min 0 | Minimum |
| `active` | boolean | optional | `true`/`false`/`1`/`0` |
| `categories` | string | optional, string | Comma-separated category ids, `2,5` |
| `page` | integer | optional | |

```http
GET /api/dashboard/organizations?status=under_review&page=1
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

200 OK (`paginationResponse`). Each item is the whole organization row (private fields included) with `sub_categories_count`, `benefits_count`, `keywords`, `categories`, `sub_categories`, `benefits` and `category`, shaped as in the public profile:

```json
{
  "data": [
    {
      "id": 41,
      "email": "alnoor.clinic@example.com",
      "title": "Al Noor Dental Clinic",
      "description": "Family dental care in Al Khuwair.",
      "accaptable_message": null,
      "unaccaptable_message": null,
      "location": { "address": "Al Khuwair, Muscat", "coordinates": { "lat": 23.5957, "lng": 58.4305 } },
      "city": "مسقط",
      "phone_number": "+96824123456",
      "confirmation_price": "5.00",
      "confirmation_status": 1,
      "open_at": "09:00",
      "close_at": "21:00",
      "url": null,
      "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
      "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
      "email_verified": 0,
      "email_verified_at": null,
      "email_verification_expires_at": "2026-12-25T09:15:02.000000Z",
      "active": 0,
      "status": "under_review",
      "rating": "0.00",
      "reviews_count": 0,
      "order": 41,
      "number_of_reservations": 0,
      "is_signed": 0,
      "failed_attempts": 0,
      "last_login_at": null,
      "last_seen_at": null,
      "booking_status": 1,
      "account_type": "organization",
      "created_at": "2026-12-23T09:15:02.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "sub_categories_count": 1,
      "benefits_count": 0,
      "keywords": [
        {
          "id": 4,
          "title": "Teeth whitening",
          "created_at": "2026-09-01T08:00:00.000000Z",
          "updated_at": "2026-09-01T08:00:00.000000Z",
          "pivot": { "organization_id": 41, "keyword_id": 4, "created_at": "2026-10-01T08:00:00.000000Z", "updated_at": "2026-10-01T08:00:00.000000Z" }
        }
      ],
      "categories": [
        {
          "id": 2,
          "title_en": "Dental",
          "title_ar": "أسنان",
          "bg_color": "#E6F4F1",
          "icon_name": "tooth",
          "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
          "is_active": 1,
          "created_at": "2026-09-01T08:00:00.000000Z",
          "updated_at": "2026-09-01T08:00:00.000000Z",
          "pivot": { "organization_id": 41, "category_id": 2 }
        }
      ],
      "sub_categories": [
        {
          "id": 8,
          "title_en": "Cleaning",
          "title_ar": "تنظيف",
          "bg_color": "#FFFFFF",
          "icon_name": "brush",
          "image": "https://api.example.com/images/subcategories/cleaning_6769a1f2c3a35.png",
          "is_active": 1,
          "parent_id": 2,
          "created_at": "2026-09-01T08:00:00.000000Z",
          "updated_at": "2026-09-01T08:00:00.000000Z",
          "pivot": { "organization_id": 41, "subcategory_id": 8 }
        }
      ],
      "benefits": [],
      "category": {
        "id": 2,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "tooth",
        "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "organization_id": 41, "category_id": 2 }
      }
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 12,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{}` | Nothing matches, or a page past the last |
| 422 | `{"message": "The selected status is invalid.", "errors": {"status": ["The selected status is invalid."]}}` | A filter value broke a rule above (Laravel default shape) |

#### POST /api/dashboard/organizations

Creates an organization from the dashboard, without an offer and without a verification email. Send `multipart/form-data`. Validation: `StoreOrganizationRequest` (`BaseFormRequest` shape).

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `email` | string | required, email, max 255, unique in `organizations.email` and `users.email` | |
| `password` | string | required, min 8 | |
| `title` | string | required, max 255, unique in `organizations.title` | |
| `description` | string | required | |
| `accaptable_message`, `unaccaptable_message` | string | nullable | |
| `location` | string | nullable, valid JSON string | |
| `phone_number` | string | nullable, 8 to 15 digits with an optional leading `+`, unique in `organizations.phone_number` and `users.phone` | |
| `confirmation_price` | number | nullable, numeric | |
| `confirmation_status` | boolean | required | |
| `open_at`, `close_at` | string | required, format `H:i` or `H:i:s` | Saved as `H:i` |
| `url` | string | nullable, url | |
| `image`, `logo` | file | required, image, jpg/jpeg/png/webp, max 5120 KB | |
| `booking_status` | boolean | required | |
| `active` | boolean | nullable | |
| `status` | string | optional, `published`, `not_published` or `under_review` | Default `not_published` |
| `number_of_reservations` | integer | optional, min 0 | |
| `email_verified` | boolean | optional, boolean | |
| `account_type` | string | optional, `organization` | |
| `categories` | array of integers | nullable, array; each an integer that exists in `categories.id` | Array or JSON string |
| `sub_categories` | array of integers | nullable, array; each an integer that exists in `sub_categories.id` | Array or JSON string |
| `keywords` | array | nullable, array | Ids or objects with `id`. An id that does not exist answers 422 on `keywords.0` (its position). Array or JSON string |
| `benefits` | array of `{"title": "..."}` | nullable, array; each `title` required, string, max 255 | Array or JSON string |

`order` is accepted by the rules but replaced by the next free number. `is_signed`, `features` and `cooperation_file` are ignored. Do not send `email_verification_token`.

```http
POST /api/dashboard/organizations
Accept: application/json
Content-Type: multipart/form-data
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue

email: seeb.physio@example.com
password: S3cure-pass!
title: Seeb Physiotherapy Centre
description: Sports injuries and rehabilitation.
phone_number: +96824556677
confirmation_price: 10
confirmation_status: 1
open_at: 08:00
close_at: 20:00
booking_status: 1
status: published
active: 1
image: (file) centre.jpg
logo: (file) logo.png
categories: [3]
sub_categories: [14,15]
benefits: [{"title":"Free assessment"}]
location: {"address":"Al Seeb","coordinates":{"lat":23.6703,"lng":58.1891}}
```

201 Created. `data` is the saved organization as sent, without relations:

```json
{
  "data": {
    "email": "seeb.physio@example.com",
    "title": "Seeb Physiotherapy Centre",
    "description": "Sports injuries and rehabilitation.",
    "location": { "address": "Al Seeb", "coordinates": { "lat": 23.6703, "lng": 58.1891 } },
    "phone_number": "+96824556677",
    "confirmation_price": "10",
    "confirmation_status": "1",
    "open_at": "08:00",
    "close_at": "20:00",
    "active": "1",
    "status": "published",
    "booking_status": "1",
    "order": 42,
    "city": "مسقط",
    "updated_at": "2026-12-23T12:30:00.000000Z",
    "created_at": "2026-12-23T12:30:00.000000Z",
    "id": 42,
    "image": "https://api.example.com/images/organizations/centre_676a0d2ab1c33.jpg",
    "logo": "https://api.example.com/images/logo-organizations/logo_676a0d2ab1d07.png"
  },
  "message": "Data Founded Successfully"
}
```

`city` is the nearest of the cities in `OmanCities` to the coordinates, so it can differ from the address text.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"email": "البريد الإلكتروني مستخدم من قبل."}}` | A rule failed. Several fields have Arabic-only custom messages; the others follow `Accept-Language`, for example `{"errors": {"title": "The title has already been taken."}}` |
| 500 | `{"message": "Server Error"}` | A save failed after validation. The database changes are rolled back |

#### GET /api/dashboard/organizations/table

A light table of all organizations, newest first, 25 a page.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional, max 255 | Searches as in the public list |
| `page` | integer | optional | |

```http
GET /api/dashboard/organizations/table?query=noor
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

200 OK (`paginationResponse`):

```json
{
  "data": [
    {
      "id": 7,
      "title": "Al Noor Dental Clinic",
      "email": "alnoor.clinic@example.com",
      "phone_number": "+96824123456",
      "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png",
      "status": "published",
      "number_of_reservations": 48,
      "created_at": "2026-10-01T08:00:00.000000Z"
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 25,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

No match answers 200 with `{"data": [], "message": "No organizations found."}` and no `pagination` block.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The query may not be greater than 255 characters.", "errors": {"query": ["The query may not be greater than 255 characters."]}}` | `query` longer than 255 characters (Laravel default shape) |

#### GET /api/dashboard/organizations/ids

The ids of all organizations, any status. No query fields.

```http
GET /api/dashboard/organizations/ids
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

200 OK. Plain ids (the public `ids` route wraps each in an object; this one does not):

```json
{ "data": [3, 7, 12, 41, 42], "message": "Data Founded Successfully" }
```

Errors: none besides `500`.

#### GET /api/dashboard/organizations/options

Published organizations with `id`, `title` and `logo`, newest first, for admin pickers.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional | Searches as in the public list |
| `page` | integer | optional | Only with `query` |

Without `query`, 200 OK with every published organization in one list, cached for 3 seconds:

```http
GET /api/dashboard/organizations/options
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

```json
{
  "data": [
    { "id": 42, "title": "Seeb Physiotherapy Centre", "logo": "https://api.example.com/images/logo-organizations/logo_676a0d2ab1d07.png" },
    { "id": 7, "title": "Al Noor Dental Clinic", "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png" }
  ],
  "message": "Data Founded Successfully"
}
```

With `query`, 200 OK as a `paginationResponse`, 20 a page, with the same three fields per item. No match answers 200 with `"data": []`:

```http
GET /api/dashboard/organizations/options?query=noor&page=1
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

```json
{
  "data": [
    {
      "id": 7,
      "title": "Al Noor Dental Clinic",
      "logo": "https://api.example.com/images/logo-organizations/logo_6769a1f2c3c11.png"
    }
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

Errors: none besides `500`.

### Admin offers

#### GET /api/dashboard/offers

All offers, any status, 12 a page. The API sets no order, so do not rely on the newest offer coming first.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | optional | Searches `title` and `description` |
| `status` | string | optional | `waiting`, `active` or `expired` |
| `category_id` | integer | optional | Matched against the extra `categories` |
| `discount_type` | string | optional | `percentage` or `fixed` |
| `start_date`, `end_date` | date | optional | With both: offers that start or end inside the range. With one: offers that start or end on the matching side of it |
| `per_page` | integer | optional, 1 to 100 | Default 12 |
| `page` | integer | optional | |

```http
GET /api/dashboard/offers?status=waiting&per_page=20
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

200 OK (`paginationResponse`). `category` is the whole category row here:

```json
{
  "data": [
    {
      "id": 91,
      "title": "Free X-ray with a check-up",
      "description": null,
      "image": null,
      "number_of_uses": 0,
      "usage_limit": null,
      "discount_type": "fixed",
      "discount_value": "15.00",
      "code": null,
      "start_date": "2027-03-01",
      "end_date": "2027-04-30",
      "status": "waiting",
      "organization_id": 7,
      "category_id": 2,
      "created_at": "2026-12-23T09:15:02.000000Z",
      "updated_at": "2026-12-23T09:15:02.000000Z",
      "organization": {
        "id": 7,
        "title": "Al Noor Dental Clinic",
        "description": "Family dental care in Al Khuwair.",
        "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
        "rating": "4.50"
      },
      "category": {
        "id": 2,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "tooth",
        "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z"
      },
      "categories": [
        {
          "id": 2,
          "title_en": "Dental",
          "title_ar": "أسنان",
          "bg_color": "#E6F4F1",
          "icon_name": "tooth",
          "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
          "is_active": 1,
          "created_at": "2026-09-01T08:00:00.000000Z",
          "updated_at": "2026-09-01T08:00:00.000000Z",
          "pivot": { "offer_id": 91, "category_id": 2 }
        }
      ]
    }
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

An empty page is `"data": []` with 200.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The per page may not be greater than 100.", "errors": {"per_page": ["The per page may not be greater than 100."]}}` | `per_page` outside 1 to 100 (Laravel default shape) |

#### PUT /api/dashboard/offers/{offer}

Updates an offer. Send JSON, or `multipart/form-data` as `POST` with `_method=PUT` when it carries an image. Validation: `UpdateOfferRequest` (`BaseFormRequest` shape).

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title` | string | sometimes, required, max 255 | |
| `description` | string | sometimes, nullable | |
| `image` | file | sometimes, nullable, image, jpg/jpeg/png/webp, max 5120 KB | Replaces the old file |
| `discount_type` | string | sometimes, required, `percentage` or `fixed` | |
| `discount_value` | number | sometimes, required, numeric, from 0 to 99999999.99 | |
| `usage_limit` | integer | sometimes, nullable, min 1 | |
| `number_of_uses` | integer | sometimes, integer, min 0 | Not `null` |
| `start_date` | date | sometimes, required, `Y-m-d`; today in Oman or later, or on or after the saved `start_date` if that is earlier; on or before `end_date` | The saved start of a running offer can be sent back unchanged |
| `end_date` | date | sometimes, required, `Y-m-d`, on or after `start_date` | Not `null` |
| `status` | string | sometimes, `waiting`, `active` or `expired` | Not `null` |
| `organization_id` | integer | sometimes, nullable, exists in `organizations.id` | Moves the offer. `null` leaves it without an organization, and the public no longer sees it |
| `category_id` | integer | sometimes, required, exists in `categories.id` | |
| `categories` | array of integers | sometimes, array; each an integer that exists in `categories.id` | Replaces the extra categories. A list or a JSON string such as `"[2,5]"`. Left out, the offer keeps its categories; `[]` removes them |
| `code` | string | sometimes, nullable, max 50, unique in `offers.code` (except this offer) | |

Either date can be sent alone: it is then checked against the saved value of the other one. `title_en`, `description_en` and `per_user_limit` are ignored.

```http
PUT /api/dashboard/offers/88
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue

{ "title": "25% off your first cleaning", "discount_value": 25, "categories": [2] }
```

200 OK. The updated offer (sent values come back as sent) with `category`, `organization` and the reloaded `categories`:

```json
{
  "data": {
    "id": 88,
    "title": "25% off your first cleaning",
    "description": "For new patients until the end of February.",
    "image": "https://api.example.com/images/offers/offer_6769a1f2c3d02.jpg",
    "number_of_uses": 3,
    "usage_limit": 100,
    "discount_type": "percentage",
    "discount_value": 25,
    "code": "ALNOOR20",
    "start_date": "2027-01-01",
    "end_date": "2027-02-28",
    "status": "active",
    "organization_id": 7,
    "category_id": 2,
    "created_at": "2026-12-23T09:15:02.000000Z",
    "updated_at": "2026-12-23T12:35:00.000000Z",
    "category": {
      "id": 2,
      "title_en": "Dental",
      "title_ar": "أسنان",
      "bg_color": "#E6F4F1",
      "icon_name": "tooth",
      "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
      "is_active": 1,
      "created_at": "2026-09-01T08:00:00.000000Z",
      "updated_at": "2026-09-01T08:00:00.000000Z"
    },
    "categories": [
      {
        "id": 2,
        "title_en": "Dental",
        "title_ar": "أسنان",
        "bg_color": "#E6F4F1",
        "icon_name": "tooth",
        "image": "https://api.example.com/images/categories/dental_6769a1f2c3a10.png",
        "is_active": 1,
        "created_at": "2026-09-01T08:00:00.000000Z",
        "updated_at": "2026-09-01T08:00:00.000000Z",
        "pivot": { "offer_id": 88, "category_id": 2 }
      }
    ],
    "organization": {
      "id": 7,
      "title": "Al Noor Dental Clinic",
      "description": "Family dental care in Al Khuwair.",
      "image": "https://api.example.com/images/organizations/clinic_6769a1f2c3b4d.jpg",
      "rating": "4.50"
    }
  },
  "message": "Data Founded Successfully"
}
```

`category` and `organization` were loaded before the update, so after a change of `category_id` or `organization_id` they still show the old ones. Read the offer again if the screen shows them.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"discount_type": "The selected discount type is invalid."}}` | A rule failed |
| 422 | `{"errors": {"end_date": "تاريخ النهاية يجب أن يكون بعد أو يساوي تاريخ البداية"}}` | `end_date` is before the sent or saved `start_date` (Arabic-only custom message) |
| 404 | Laravel's model message | Unknown offer |

#### PATCH /api/dashboard/offers/{offer}/status

| Field | Type | Rules |
| --- | --- | --- |
| `status` | string | required, `waiting`, `active` or `expired` |

```http
PATCH /api/dashboard/offers/88/status
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue

{ "status": "expired" }
```

200 OK. The offer row without relations:

```json
{
  "data": {
    "id": 88,
    "title": "25% off your first cleaning",
    "description": "For new patients until the end of February.",
    "image": "https://api.example.com/images/offers/offer_6769a1f2c3d02.jpg",
    "number_of_uses": 3,
    "usage_limit": 100,
    "discount_type": "percentage",
    "discount_value": "25.00",
    "code": "ALNOOR20",
    "start_date": "2027-01-01",
    "end_date": "2027-02-28",
    "status": "expired",
    "organization_id": 7,
    "category_id": 2,
    "created_at": "2026-12-23T09:15:02.000000Z",
    "updated_at": "2026-12-23T12:38:00.000000Z"
  },
  "message": "Offer status updated successfully."
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The selected status is invalid.", "errors": {"status": ["The selected status is invalid."]}}` | Laravel default shape |
| 404 | Laravel's model message | Unknown offer |

#### DELETE /api/dashboard/offers/{offer}

Deletes the offer and its image. No body.

```http
DELETE /api/dashboard/offers/88
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

200 OK:

```json
{ "data": [], "message": "Data Founded Successfully" }
```

Errors: `404` for an unknown offer.

### Admin terms and privacy points

The two groups have the same fields but different answer shapes: the policy routes answer without the `data` envelope. All use inline validation (Laravel default 422 shape).

| Field | Type | Rules on create | Rules on update |
| --- | --- | --- | --- |
| `content_en` | string | required | sometimes, string |
| `content_ar` | string | required | sometimes, string |

On update, a language that is not sent keeps its text.

#### POST /api/dashboard/organization-policies

```http
POST /api/dashboard/organization-policies
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue

{ "content_en": "We keep patient data inside Oman.", "content_ar": "نحتفظ ببيانات المرضى داخل سلطنة عُمان." }
```

201 Created. The point itself, with no envelope:

```json
{
  "content_en": "We keep patient data inside Oman.",
  "content_ar": "نحتفظ ببيانات المرضى داخل سلطنة عُمان.",
  "updated_at": "2026-12-23T12:40:00.000000Z",
  "created_at": "2026-12-23T12:40:00.000000Z",
  "id": 4
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The arabic content field is required.", "errors": {"content_ar": ["The arabic content field is required."]}}` | A field is missing |

#### PUT /api/dashboard/organization-policies/{policy}

```http
PUT /api/dashboard/organization-policies/4
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue

{ "content_en": "Patient data stays inside Oman." }
```

200 OK. The point, with no envelope:

```json
{
  "id": 4,
  "content_en": "Patient data stays inside Oman.",
  "content_ar": "نحتفظ ببيانات المرضى داخل سلطنة عُمان.",
  "created_at": "2026-12-23T12:40:00.000000Z",
  "updated_at": "2026-12-23T12:45:00.000000Z"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The english content must be a string.", "errors": {"content_en": ["The english content must be a string."]}}` | A sent field is `null`, empty or not text |
| 404 | Laravel's model message | Unknown id |

#### DELETE /api/dashboard/organization-policies/{policy}

```http
DELETE /api/dashboard/organization-policies/4
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

200 OK:

```json
{ "message": "Policy deleted successfully" }
```

Errors: `404` for an unknown id.

#### POST /api/dashboard/organization-terms

```http
POST /api/dashboard/organization-terms
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue

{ "content_en": "Answer booking requests within 24 hours.", "content_ar": "الرد على طلبات الحجز خلال 24 ساعة." }
```

201 Created:

```json
{
  "data": {
    "content_en": "Answer booking requests within 24 hours.",
    "content_ar": "الرد على طلبات الحجز خلال 24 ساعة.",
    "updated_at": "2026-12-23T12:50:00.000000Z",
    "created_at": "2026-12-23T12:50:00.000000Z",
    "id": 6
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The english content field is required.", "errors": {"content_en": ["The english content field is required."]}}` | A field is missing |

#### PUT /api/dashboard/organization-terms/{term}

```http
PUT /api/dashboard/organization-terms/6
Accept: application/json
Content-Type: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue

{ "content_ar": "الرد على طلبات الحجز خلال يوم واحد." }
```

200 OK:

```json
{
  "data": {
    "id": 6,
    "content_en": "Answer booking requests within 24 hours.",
    "content_ar": "الرد على طلبات الحجز خلال يوم واحد.",
    "created_at": "2026-12-23T12:50:00.000000Z",
    "updated_at": "2026-12-23T12:55:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "The english content must be a string.", "errors": {"content_en": ["The english content must be a string."]}}` | A sent field is `null`, empty or not text |
| 404 | Laravel's model message | Unknown id |

#### DELETE /api/dashboard/organization-terms/{term}

```http
DELETE /api/dashboard/organization-terms/6
Accept: application/json
Authorization: Bearer 3|Ad9Kq2Lm7Rt4Wx1Vb8Nc5Hp0Jz6Fs3Gy2Ue
```

200 OK:

```json
{ "data": "Terms point deleted successfully.", "message": "Data Founded Successfully" }
```

Errors: `404` for an unknown id.

---

## Frontend notes

- Read the organization id for "my" screens from `/api/auth/me` (`data.id` when `type` is `organization`) and put it in the path. The API checks that the path matches the token.
- One client-side error reader handles this domain if it accepts `errors[field]` as a string or an array, and `message` as a string, an `{"ar", "en"}` object, or (booking and respond) an object of field arrays.
- Treat `404` with `{}` on lists as an empty list. Treat the reviews `404` "No reviews Founded For THis Organization" the same way.
- Do not follow `next_page_url` from a filtered or searched list: it drops the filters. Send your own query fields plus `page`.
- On edit forms, leave `image` and `logo` out unless the person picked a new file.
- `POST /api/organizations/{organization}/password-check` answers `422` on `errors.password` for a wrong password, and `429` after 5 checks a minute.
- Use `available-times` or `all-times` for booking pickers. They already leave out (or mark `booked`) times that have passed and slots that would end after closing.
- Send and show appointment times as clock times in Oman (`Y-m-d H:i:s`, no zone), whatever the device's time zone is.
- Do not send `is_paid` when booking: a direct booking is always unpaid. Paid bookings go through the Billing checkout. Handle the new 422 bilingual messages for a closed organization and a time that has passed.
- After booking, responding or cancelling, the other party gets a live `NotificationSent` event on `notifications.{type}.{id}`; subscribe as the Messaging plan describes and refresh the appointment list when it arrives.
- Offer `categories` may be a list or a JSON string (`"[2,5]"`) on `POST /api/offers` and `PUT /api/dashboard/offers/{offer}`. On the update, leave it out to keep the categories; `[]` removes them.
- `end_date` is required on a new offer and cannot be `null` on an update.
- Organization `location` must be a JSON string on the update and admin create routes; sign-up also takes an object. Read it back as an object, or as a string when it was saved as plain text.
- Sign-up uses `subcategories`; the update and admin create routes use `sub_categories`.
- A taken organization `title` answers 422 on sign-up, update and admin create, and a taken offer `code` answers 422 on sign-up and on offer create and update.
- `GET /api/organizations/{organization}/offers/all` is for the organization itself and admins (403 for others); `GET /api/offers/{offer}` answers 404 to others for an offer that is not public.
- Deprecated aliases; do not call them: `/api/public-organizations`, `/api/categories-for-org/{organization}`, `/api/top-public-organizations`, `/api/public-organizations-with-selected-data`, `/api/get-public-organizations-ids`, `/api/active-organizations`, `/api/organization-time-work/{organization}`, `/api/register-org`, `/api/validate-org-email`, `/api/organizations-points`, `/api/organiztions-terms`, `/api/org-reviews/{organization}`, `/api/org-reviews-numbers/{organization}`, `/api/active-offers`, `/api/active-offers/{organization}`, `/api/all-times/{organization}` (its successor is `booked-times`, not `all-times`), `/api/review-like-user/{organization}/{userId}`, `/api/pending-appointments/{organization}`, `GET /api/appointments/{type}/{id}`, `/api/cancel-appointment`, `/api/delete-appointment`, `/api/react-review`, `/api/review-like/{reviewId}/{userId}`, `/api/update-organization/{organization}`, `/api/delete-organization/{organization}`, `/api/add-review`, `/api/account-offers`, `/api/add-offer`, `/api/get-offer/{offer}`, `/api/add-organization`, `/api/dashboard/organizations-table`, `/api/organizations-for-selection-table`, `/api/dashboard/update-offer/{offer}`, `/api/dashboard/delete-offer/{offer}`, `/api/add-oranization-term`, `/api/update-oranization-term/{term}`, `/api/oranization-term/{term}`, `/api/add-organization-point`, `/api/update-organization-point/{policy}`, `/api/organization-point/{policy}`.

## Checklist for the frontend agent

- [ ] Organization sign-up form: live email check, all organization fields, first offer, multipart upload, Arabic and English 422 messages (taken title and offer code included), 429 handling; after 201, send to sign-in with a "check your email" note
- [ ] Organization terms and privacy points shown on the sign-up form
- [ ] Public directory with search and filters (`GET /api/organizations`), paging that keeps the filters, empty state on 404
- [ ] Home strips: top (`/top`), active (`/active`), map pins (`/locations`)
- [ ] Organization picker or autocomplete from `/api/organizations/options`
- [ ] Public organization page: profile, categories, working hours, offers, reviews with summary and like buttons
- [ ] Booking flow: date picker (no past dates), slots from `available-times` or `all-times`, book without `is_paid`, Oman clock times, show 422/400/409 bilingual messages
- [ ] "My appointments" for users and organizations: filters by status and date, cancel (pending/confirmed only, 409 otherwise), delete (others)
- [ ] Organization requests screen: confirm or reject pending bookings with a note
- [ ] Organization calendar: block times, unblock by deleting the row
- [ ] Organization profile settings: edit fields and images, benefits, categories; email and password change with `current_password`; password check (422 for a wrong password, 429); delete account
- [ ] Organization offers screen: list all (`/offers/all`), create with `categories` as a list or JSON string and a required `end_date`, view one
- [ ] Review form for users: create or update, 429 handling; delete own review
- [ ] Admin organizations: list with filters (`categories`, 422 for bad values), light table, create (422 for a taken title), edit (publish, activate, order), delete
- [ ] Admin offers: list with filters, edit (`categories` left out keeps them, `end_date` never `null`), change status, delete
- [ ] Admin terms and privacy points: list, add, edit one language, delete
- [ ] No deprecated URL from the list above is called
