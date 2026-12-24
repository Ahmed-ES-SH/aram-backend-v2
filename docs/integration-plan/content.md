# Content: frontend integration plan

The website's editable content: home page sections and page blocks, site videos, the About page, hero slides, categories and sub-categories, FAQs, footer links, the user privacy and terms points, social and contact accounts, keywords, and newsletter members. Each resource has public reads for the website and admin screens under `/api/dashboard/...`.

- Routes: `routes/api/content.php`
- Controllers: `app/Http/Controllers/Content/` (`AboutController`, `CategoryController`, `FooterLinkController`, `HomePageController`, `KeywordController`, `MemberController`, `PrivacyPolicyController`, `QuestionAnswerController`, `SlideController`, `SocialAccountController`, `SubCategoryController`, `TermsConditionController`, `VariableDataController`, `WebsiteVideoController`)
- Requests: `app/Http/Requests/Content/`, plus inline `$request->validate()` calls in several controllers
- Resources: `App\Http\Resources\Content\MainSectionResource` (the only one; every other answer serializes the model as is)
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

Sending newsletters to members is in the Marketing plan, not here.

## Endpoints

Every admin route is under `/api/dashboard/...` and needs an admin token ([Admin](conventions.md#access-levels-used-in-the-plans)), with the `admin` rate limit.

| Method | Path | Access | Rate limit | Guest cache |
| --- | --- | --- | --- | --- |
| GET | `/api/home-sections/hero-status` | Public | none | `content`, 600 s |
| GET | `/api/home-sections/{id}` | Public | none | `content`, 600 s |
| PUT | `/api/dashboard/home-sections/{id}` | Admin | `admin` | — |
| GET | `/api/variable-data` | Public | none | `content`, 600 s |
| GET | `/api/main-sections` | Public | none | `content`, 600 s |
| PUT | `/api/dashboard/variable-data` | Admin | `admin` | — |
| GET | `/api/website-videos` | Public | none | `content`, 600 s |
| GET | `/api/website-videos/main-page` | Public | none | `content`, 600 s |
| PUT | `/api/dashboard/website-videos` | Admin | `admin` | — |
| GET | `/api/about` | Public | none | `content`, 600 s |
| GET | `/api/about/logo` | Public | none | `content`, 600 s |
| GET | `/api/about/cooperation-file` | Public | none | `content`, 600 s |
| PUT | `/api/dashboard/about` | Admin | `admin` | — |
| PUT | `/api/dashboard/about/cooperation-file` | Admin | `admin` | — |
| GET | `/api/slides/active` | Public | none | `content`, 600 s |
| GET | `/api/dashboard/slides` | Admin | `admin` | — |
| POST | `/api/dashboard/slides` | Admin | `admin` | — |
| GET | `/api/dashboard/slides/{id}` | Admin | `admin` | — |
| PUT | `/api/dashboard/slides/{id}` | Admin | `admin` | — |
| DELETE | `/api/dashboard/slides/{id}` | Admin | `admin` | — |
| GET | `/api/categories` | Public | none | `content`, 600 s |
| GET | `/api/categories/featured` | Public | none | `content`, 600 s |
| GET | `/api/categories/all` | Public | none | `content`, 600 s |
| GET | `/api/categories/by-state` | Public | none | `content`, 600 s |
| GET | `/api/categories/with-sub-categories` | Public | none | `content`, 600 s |
| POST | `/api/dashboard/categories` | Admin | `admin` | — |
| GET | `/api/dashboard/categories/search` | Admin | `admin` | — |
| GET | `/api/dashboard/categories/{id}` | Admin | `admin` | — |
| PUT | `/api/dashboard/categories/{id}` | Admin | `admin` | — |
| PUT | `/api/dashboard/categories/{id}/state` | Admin | `admin` | — |
| DELETE | `/api/dashboard/categories/{id}` | Admin | `admin` | — |
| GET | `/api/sub-categories` | Public | none | `content`, 600 s |
| GET | `/api/sub-categories/by-parent` | Public | none | `content`, 600 s |
| GET | `/api/sub-categories/featured` | Public | none | `content`, 600 s |
| GET | `/api/sub-categories/all` | Public | none | `content`, 600 s |
| POST | `/api/dashboard/sub-categories` | Admin | `admin` | — |
| GET | `/api/dashboard/sub-categories/search` | Admin | `admin` | — |
| GET | `/api/dashboard/sub-categories/by-state` | Admin | `admin` | — |
| GET | `/api/dashboard/sub-categories/{id}` | Admin | `admin` | — |
| PUT | `/api/dashboard/sub-categories/{id}` | Admin | `admin` | — |
| PUT | `/api/dashboard/sub-categories/{id}/state` | Admin | `admin` | — |
| DELETE | `/api/dashboard/sub-categories/{id}` | Admin | `admin` | — |
| GET | `/api/faqs` | Public | none | `content`, 600 s |
| GET | `/api/dashboard/faqs` | Admin | `admin` | — |
| POST | `/api/dashboard/faqs` | Admin | `admin` | — |
| GET | `/api/dashboard/faqs/{id}` | Admin | `admin` | — |
| PUT | `/api/dashboard/faqs/{id}` | Admin | `admin` | — |
| DELETE | `/api/dashboard/faqs/{id}` | Admin | `admin` | — |
| GET | `/api/footer-lists` | Public | none | `content`, 600 s |
| POST | `/api/dashboard/footer-links` | Admin | `admin` | — |
| GET | `/api/dashboard/footer-links/{id}` | Admin | `admin` | — |
| PUT | `/api/dashboard/footer-links/{id}` | Admin | `admin` | — |
| DELETE | `/api/dashboard/footer-links/{id}` | Admin | `admin` | — |
| GET | `/api/user-policies` | Public | none | `content`, 600 s |
| POST | `/api/dashboard/user-policies` | Admin | `admin` | — |
| PUT | `/api/dashboard/user-policies/{id}` | Admin | `admin` | — |
| DELETE | `/api/dashboard/user-policies/{id}` | Admin | `admin` | — |
| GET | `/api/user-terms` | Public | none | `content`, 600 s |
| POST | `/api/dashboard/user-terms` | Admin | `admin` | — |
| PUT | `/api/dashboard/user-terms/{id}` | Admin | `admin` | — |
| DELETE | `/api/dashboard/user-terms/{id}` | Admin | `admin` | — |
| GET | `/api/social-accounts` | Public | none | `content`, 600 s |
| GET | `/api/social-accounts/whatsapp` | Public | none | `content`, 600 s |
| PUT | `/api/dashboard/social-accounts` | Admin | `admin` | — |
| GET | `/api/keywords` | Public | none | `content`, 600 s |
| POST | `/api/dashboard/keywords` | Admin | `admin` | — |
| DELETE | `/api/dashboard/keywords/{keyword}` | Admin | `admin` | — |
| POST | `/api/members` | Public | `newsletter` | — |
| GET | `/api/members/{member}/confirm` | Signed link (from the email) | none | — |
| GET, POST | `/api/members/{member}/unsubscribe` | Signed link (from the newsletter) | none | — |
| GET | `/api/dashboard/members` | Admin | `admin` | — |
| GET | `/api/dashboard/members/emails` | Admin | `admin` | — |
| DELETE | `/api/dashboard/members/{id}` | Admin | `admin` | — |

Every `{id}`, `{keyword}` and `{member}` segment takes digits only (`whereNumber`); anything else answers 404 because no route matches.

Rate limits (`App\Providers\AppServiceProvider::configureRateLimiting`):

| Name | Limit |
| --- | --- |
| `newsletter` | 5 a minute per IP, and 3 a day per `email` value |
| `admin` | 300 a minute per admin |

## Guest cache for this domain

All 26 public `GET` routes above are in one `cache.public:content` group with the default lifetime of 600 seconds (`routes/api/content.php`, `CachePublicResponse`). A guest can get an answer up to 10 minutes old, except that every create, update or delete of a model these routes show drops the whole group at once (`App\Models\Concerns\FlushesContentCache` on `About`, `Category`, `FooterLink`, `FooterList`, `HomePage`, `Keyword`, `PrivacyPolicy`, `QuestionAnswer`, `Slide`, `SocialAccount`, `SubCategory`, `TermsCondition`, `VariableData` and `WebsiteVideo`). So after an admin edit, the public site shows the change on the next guest request.

- A signed-in request always skips the cache. That matters here: several category lists show inactive rows to admins.
- The query parameters these routes read and the cache keeps are `page`, `id`, `limit`, `limit_number`, `main_page`, `video_id`, `parent_id`, `state`. Any other parameter, such as `query` on `/api/keywords` and `/api/sub-categories/by-parent`, skips the cache for that request.
- The cache is kept per language, but no Content answer changes with `Accept-Language` (see below), only error messages do.
- Organization counts in category lists (`organizations_count`) are not refreshed when an organization joins or leaves a category, because organizations are not in the group. They can be up to 10 minutes old for guests.

## Validation shape for this domain

The domain mixes both 422 shapes. Each endpoint section names its shape; in short:

| Shape | Endpoints |
| --- | --- |
| [`BaseFormRequest`](conventions.md#422-validation-from-a-baseformrequest): `{"errors": {"field": "message"}}` | Category and sub-category create, update and state; FAQ create and update; social accounts update |
| [Laravel default](conventions.md#422-validation-laravels-default): `{"message": "...", "errors": {"field": ["message"]}}` | Everything else that validates: home sections, variable data, website videos, About and cooperation file updates, slides, category and sub-category search, sub-categories by parent, footer links, privacy and terms points, keywords, newsletter sign-up, members list |

Laravel shows a field name with spaces for underscores, so `title_en` reads `The title en field is required.`. Validation messages follow `Accept-Language` (`en` or `ar`).

## Translated fields

The API never picks a language for Content. Every answer carries both languages, and the frontend shows the one it needs. Translated text comes in three forms:

- Paired columns: `title_en` and `title_ar` (categories, sub-categories), `link_title_en` and `link_title_ar` (footer links), `content_en` and `content_ar` (privacy and terms points), `first_section_title_en` and `first_section_title_ar` and so on (About).
- A JSON object with `en` and `ar` keys: slide `title` and `description`.
- Free JSON inside `column_N` fields (home sections and variable data). The admin sends an object, an array or a JSON string, which is stored as JSON; every answer, public or admin, decodes it into objects and arrays, commonly `{"en": "...", "ar": "..."}`. The shape inside each column is set by whoever writes it, not by the API.

FAQs (`question`, `answer`), keywords (`title`) and footer list titles (`title`) are single-language text.

## Files and image URLs

Uploads in this domain are saved under the API's `public/` folder, and the stored value is a full URL built from the API host, such as `https://api.example.com/images/categories/health_6769a1f2c3b4d.png` (`App\Services\Media\ImageService::ImageUploaderwithvariable`). Every file field has a type and size rule, given in its section; a file that breaks it answers 422 and nothing is saved. Most image fields share one rule: `jpg`, `jpeg`, `png` or `webp`, at most 5120 KB (5 MB) (`App\Support\Helpers\UploadRules::image`). The saved extension comes from the file's content, not its name (`App\Support\Helpers\UploadExtension`). Seeded rows can hold other values, such as a relative path (`/about.png`) or an external image URL, so treat every image field as a string to put in `src` as is.

Every update route here is `PUT`. To send a file, send `POST` with `_method=PUT` in the multipart body ([conventions.md](conventions.md#files)).

---

## Home page sections

Rows of `home_pages`, each a page section with up to 30 free `column_N` text fields, plus `image` and `video`. `column_30` of section 1 is the hero mode and only takes `swiper` or `video` (a database enum, default `swiper`). Which section id holds which part of the site is set by the data; the seeders fill sections 1 and 2.

### GET /api/home-sections/hero-status

Returns `column_30` of section 1: which hero the home page shows.

200 OK:

```json
{ "data": "swiper", "message": "Data Founded Successfully" }
```

`data` is `swiper` (show the slides from `/api/slides/active`) or `video` (show the main video from `/api/website-videos/main-page`). `404` with Laravel's model message when section 1 does not exist.

### GET /api/home-sections/{id}

| Field | In | Type | Rules | Notes |
| --- | --- | --- | --- | --- |
| `id` | path | integer | digits | The section id |
| `limit_number` | query | integer | optional, 1 to 30 | How many columns to return, from `column_1`. Default 30 |
| `main_page` | query | boolean | optional | `1` or `true` swaps `image` and `video` for the `main_video` and `demo_video` records |

Validation errors use Laravel's default shape.

```http
GET /api/home-sections/1?limit_number=3
Accept: application/json
```

200 OK:

```json
{
  "data": {
    "id": 1,
    "video": null,
    "image": "https://api.example.com/images/homepage/hero_6769a1f2c3b4d.jpg",
    "column_1": {
      "en": "Aram Gulf Ltd. - Premium Cards & Booking Platform",
      "ar": "آرام الخليج المحدودة - بطاقات متميزة ومنصة حجز"
    },
    "column_2": {
      "en": "Experience exclusive privileges with our premium cards...",
      "ar": "جرب امتيازات حصرية مع بطاقاتنا المتميزة..."
    },
    "column_3": [
      { "number": "50K+", "en": "Happy Customers", "ar": "عملاء سعداء" },
      { "number": "1M+", "en": "Bookings Made", "ar": "عدد الحجوزات" }
    ]
  },
  "message": "Data Founded Successfully"
}
```

- Every column up to `limit_number` is present, `null` when empty.
- A column that holds valid JSON comes back decoded. That includes plain numbers and words like `true`: a column holding `"2500"` comes back as the number `2500`. Other text comes back as a string.

With `?main_page=1`, `video` and `image` are left out and two keys are added, each a [website video](#website-videos) record or `null`:

```json
{
  "data": {
    "id": 1,
    "main_video": {
      "id": 1,
      "video_id": "main_page",
      "video_image": "https://api.example.com/images/website_videos/cover_6769a1f2c3b4d.jpg",
      "video_url": "https://www.youtube.com/watch?v=dQw4w9WgXcQ",
      "aspect_ratio": "16:9",
      "video_type": "youtube",
      "is_file": 0,
      "created_at": "2026-12-10T08:00:00.000000Z",
      "updated_at": "2026-12-20T08:00:00.000000Z"
    },
    "demo_video": null,
    "column_1": { "en": "...", "ar": "..." }
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape | `limit_number` outside 1 to 30, or `main_page` not a boolean |
| 404 | `{"message": "No query results for model [App\\Models\\HomePage] 9"}` | No section with that id |

### PUT /api/dashboard/home-sections/{id}

Admin. Updates an existing section. Only the fields sent change.

| Field | In | Type | Rules | Notes |
| --- | --- | --- | --- | --- |
| `limit_number` | query | integer | optional, 0 to 30 | When set, `column_1` up to `column_{limit_number}` are all required. It only adds rules; it is not saved |
| `column_1` … `column_30` | body | string, object or array | required only up to `limit_number` | Text is stored as sent. An object or array (in a JSON body) is stored as JSON. In multipart, send a JSON string such as `"{\"en\":\"Hello\",\"ar\":\"مرحبا\"}"`. `column_30` takes only `swiper` or `video`, and cannot be empty when sent |
| `image` | body | file | optional, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB | Replaces the old file. Send it only as a file; a text value answers 422 |
| `video` | body | file or string | optional | A file (`mp4`, `webm` or `mov`, max 30720 KB) is saved under `videos/homepage`. A string (a link, max 2048 characters) is stored as is |

Validation errors use Laravel's default shape. Other body fields are ignored.

```http
POST /api/dashboard/home-sections/1?limit_number=2
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

_method=PUT
column_1={"en":"Premium Cards & Booking","ar":"بطاقات متميزة وحجز"}
column_2={"en":"Book in a few taps.","ar":"احجز بلمسات قليلة."}
column_30=video
image=<hero.jpg>
```

200 OK. `data` is the whole saved row, with every `column_N` from 1 to 30 decoded the same way as the public read (`null` when empty):

```json
{
  "data": {
    "id": 1,
    "column_1": { "en": "Premium Cards & Booking", "ar": "بطاقات متميزة وحجز" },
    "column_2": { "en": "Book in a few taps.", "ar": "احجز بلمسات قليلة." },
    "column_3": [ { "number": "50K+", "en": "Happy Customers", "ar": "عملاء سعداء" } ],
    "column_4": null,
    "...": "column_5 to column_29",
    "column_30": "video",
    "image": "https://api.example.com/images/homepage/hero_6769a1f2c3b4d.jpg",
    "video": null,
    "created_at": "2026-12-10T08:00:00.000000Z",
    "updated_at": "2026-12-23T09:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape, for example `{"message": "...", "errors": {"column_30": ["The selected column 30 is invalid."]}}` | A column under `limit_number` is missing, `column_30` is not `swiper` or `video`, `limit_number` is outside 0 to 30, or `image` or `video` breaks its rule |
| 404 | `{"message": "No query results for model [App\\Models\\HomePage] 9"}` | No section with that id. Nothing is created |

---

## Variable data (page blocks)

Rows of `variable_data`, each a block of up to 30 free `column_N` text fields. Blocks 1 to 4 are the home page blocks that `/api/main-sections` returns together. Other block ids are set by the data.

### GET /api/variable-data

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `id` | integer | required, must exist in `variable_data.id` | The block |
| `limit` | integer | optional, 1 to 100 | How many columns to read, from `column_1`. Default 30. There are 30 columns, so a higher value reads them all |

Validation errors use Laravel's default shape.

```http
GET /api/variable-data?id=1&limit=4
Accept: application/json
```

200 OK:

```json
{
  "data": {
    "column_1": { "en": "Premium Collection", "ar": "مجموعة مميزة" },
    "column_2": { "en": "Our Premium Cards", "ar": "بطاقاتنا المميزة" },
    "column_3": { "en": "Discover our exclusive collection of premium membership cards", "ar": "اكتشف مجموعتنا الحصرية من بطاقات العضوية المميزة" },
    "column_4": [
      { "icon_name": "FaCrown", "text": { "en": "Premium Quality", "ar": "جودة عالية" }, "color": "#F59E0B" },
      { "icon_name": "FaShieldAlt", "text": { "en": "Secure", "ar": "آمن" }, "color": "#10B981" }
    ]
  },
  "message": "Data Founded Successfully"
}
```

- Empty columns are left out (unlike home sections, where they come as `null`). There is no `id` in `data`.
- JSON values come back decoded, the same way as home sections. An uploaded file's column holds its full URL.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"id": ["The selected id is invalid."]}}` | `id` missing or unknown, or `limit` not an integer from 1 to 100 |

### GET /api/main-sections

Blocks 1 to 4 in one answer, each under a fixed key and cut to a fixed number of columns (`MainSectionResource`). No parameters.

| Block id | Key | Columns |
| --- | --- | --- |
| 1 | `cards_section` | `column_1` to `column_4` |
| 2 | `centers_section` | `column_1` to `column_4` |
| 3 | `services_section` | `column_1` to `column_5` |
| 4 | `stats_section` | `column_1` to `column_4` |

200 OK:

```json
{
  "data": {
    "cards_section": {
      "data": {
        "column_1": { "en": "Premium Collection", "ar": "مجموعة مميزة" },
        "column_2": { "en": "Our Premium Cards", "ar": "بطاقاتنا المميزة" },
        "column_3": { "en": "Discover our exclusive collection...", "ar": "اكتشف مجموعتنا الحصرية..." },
        "column_4": [ { "icon_name": "FaCrown", "text": { "en": "Premium Quality", "ar": "جودة عالية" }, "color": "#F59E0B" } ]
      }
    },
    "centers_section": { "data": { "column_1": { "en": "...", "ar": "..." } } },
    "services_section": { "data": { "column_1": { "en": "...", "ar": "..." } } },
    "stats_section": {
      "data": {
        "column_1": { "en": "Our Statistics", "ar": "إحصائياتنا" },
        "column_4": [ { "value": 2500, "suffix": "+", "label": { "en": "Clients", "ar": "عميل" }, "key": "clients", "icon_name": "FaUsers" } ]
      }
    }
  },
  "message": "Data Founded Successfully"
}
```

A block that does not exist is left out, so `data` can be `[]` when none of blocks 1 to 4 exist. Empty columns are left out.

### PUT /api/dashboard/variable-data

Admin. Updates the columns sent in one block. Columns not sent stay as they are.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `id` | integer | required, must exist in `variable_data.id` | The block |
| `limit` | integer | optional, 1 to 30 | Only `column_1` to `column_{limit}` are read. Default 30 |
| `column_1` … `column_30` | string, object, array or file | a file must pass the file rules below | Text is stored as sent. An object or array (in a JSON body) is stored as JSON; a JSON string works too, and is the way to send one in multipart. `null` empties the column. A file is saved and its URL stored, replacing the old file |

Files: an image must be `jpg`, `jpeg`, `png` or `webp`, at most 5120 KB, and is saved under `images/variablesData`. A video must be `mp4`, `webm` or `mov`, at most 40960 KB, and is saved under `videos/variablesData`. The API tells a video from an image by the file's content. Every file is checked before any is saved: when one file breaks its rule, the call answers 422 on that `column_N` and nothing in the block changes.

Validation errors use Laravel's default shape.

```http
PUT /api/dashboard/variable-data
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: application/json

{
  "id": 1,
  "limit": 4,
  "column_2": { "en": "Our Premium Cards", "ar": "بطاقاتنا المميزة" }
}
```

200 OK. `data` holds only the columns sent (within `limit`), decoded the same way as the public read. A file column holds the new file's URL:

```json
{
  "data": {
    "column_2": { "en": "Our Premium Cards", "ar": "بطاقاتنا المميزة" }
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape, for example `{"message": "...", "errors": {"column_2": ["The column 2 must be an image."]}}` | `id` missing or unknown, `limit` outside 1 to 30, or a file of another type or too large |

---

## Website videos

Rows of `website_videos`, each found by its text key `video_id`. The home page uses `main_page` and `demo_video`; service pages read their own videos by a key made from the service page slug (`ServicePageController`).

Fields: `id`, `video_id`, `video_image` (cover image URL or `null`), `video_url` (a YouTube link or the uploaded file's URL), `aspect_ratio` (default `16:9`), `video_type` (`youtube` or `file`, default `youtube`), `is_file` (`0` or `1`), `created_at`, `updated_at`.

### GET /api/website-videos

| Query | Type | Rules |
| --- | --- | --- |
| `video_id` | string | required |

```http
GET /api/website-videos?video_id=main_page
Accept: application/json
```

200 OK:

```json
{
  "data": {
    "id": 1,
    "video_id": "main_page",
    "video_image": "https://api.example.com/images/website_videos/cover_6769a1f2c3b4d.jpg",
    "video_url": "https://api.example.com/videos/website_videos/intro_6769a1f2c3b4d.mp4",
    "aspect_ratio": "16:9",
    "video_type": "file",
    "is_file": 1,
    "created_at": "2026-12-10T08:00:00.000000Z",
    "updated_at": "2026-12-20T08:00:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"video_id": ["The video id field is required."]}}` | No `video_id` |
| 404 | An empty object, from `ApiResponse::noContentResponse` (`response()->json(null, 404)`) | No video with that key |

### GET /api/website-videos/main-page

No parameters. Both keys are always present, each a video record or `null`.

```json
{
  "data": {
    "main_video": { "id": 1, "video_id": "main_page", "...": "the fields above" },
    "demo_video": null
  },
  "message": "Data Founded Successfully"
}
```

### PUT /api/dashboard/website-videos

Admin. Creates the video for `video_id`, or updates it when it exists.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `video_id` | string | required, max 255 | The key of the video to create or update |
| `video` | file | optional, `mp4`, `webm` or `mov`, max 40960 KB | Saved, and its URL becomes `video_url` |
| `video_url` | string | a URL; required for a new record sent without a `video` file | A YouTube link. An existing record keeps its link when this is left out |
| `video_image` | file | optional, an image (`image` rule), max 5120 KB | Cover image; replaces the old one |
| `aspect_ratio` | string | optional | For example `16:9` or `9:16` |
| `video_type` | string | optional, `file` or `youtube` | The API does not set it from the upload; send it |
| `is_file` | boolean | optional | The API does not set it from the upload; send it |

Validation errors use Laravel's default shape. A field left out, empty or `null` keeps its saved value. Whenever `video_url` changes, by upload or by link, the previously uploaded video file is deleted from the server.

```http
POST /api/dashboard/website-videos
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

_method=PUT
video_id=main_page
video=<intro.mp4>
video_type=file
is_file=1
aspect_ratio=16:9
```

200 OK, the saved record:

```json
{
  "data": {
    "id": 1,
    "video_id": "main_page",
    "video_image": "https://api.example.com/images/website_videos/cover_6769a1f2c3b4d.jpg",
    "video_url": "https://api.example.com/videos/website_videos/intro_6769a2b8e1f0a.mp4",
    "aspect_ratio": "16:9",
    "video_type": "file",
    "is_file": "1",
    "created_at": "2026-12-10T08:00:00.000000Z",
    "updated_at": "2026-12-23T09:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

Fields just written come back as sent (here `is_file` is the string `"1"` from the form); a later read returns the stored value. A newly created record holds only `video_id`, the fields sent with a value, `id` and `id` and the timestamps.

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape, for example `{"message": "...", "errors": {"video": ["The video must be a file of type: mp4, webm, mov."]}}` | A rule failed |
| 422 | `{"message": "...", "errors": {"video_id": ["The video id field is required."]}}` | No `video_id` |
| 422 | `{"message": "...", "errors": {"video_url": ["The video url field is required."]}}` | A new record with neither a `video` file nor a `video_url` |

---

## About

One row, id 1, of `abouts`: four titled sections with images, address, map switch, videos, logo and the cooperation file.

Fields: `id`, `first_section_title_ar`, `first_section_title_en`, `second_section_title_ar`, `second_section_title_en`, `thired_section_title_ar`, `thired_section_title_en`, `fourth_section_title_ar`, `fourth_section_title_en`, `first_section_content_ar`, `first_section_content_en`, `second_section_content_ar`, `second_section_content_en`, `thired_section_content_ar`, `thired_section_content_en`, `fourth_section_content_en`, `fourth_section_content_ar`, `show_map`, `address`, `first_section_image`, `second_section_image`, `thired_section_image`, `fourth_section_image`, `main_video`, `link_video`, `cooperation_pdf`, `logo`, `created_at`, `updated_at`. Every field except `id` and the timestamps can be `null`. The third section is spelled `thired` in every field name.

### GET /api/about

200 OK:

```json
{
  "data": {
    "id": 1,
    "first_section_title_ar": "من نحن",
    "first_section_title_en": "About us",
    "second_section_title_ar": "رؤيتنا",
    "second_section_title_en": "Our vision",
    "thired_section_title_ar": "أهدافنا",
    "thired_section_title_en": "Our goals",
    "fourth_section_title_ar": "قيمنا",
    "fourth_section_title_en": "Our values",
    "first_section_content_ar": "نص عن الشركة",
    "first_section_content_en": "Text about the company",
    "second_section_content_ar": "...",
    "second_section_content_en": "...",
    "thired_section_content_ar": "...",
    "thired_section_content_en": "...",
    "fourth_section_content_en": "...",
    "fourth_section_content_ar": "...",
    "show_map": 1,
    "address": "Al Khuwair, Muscat",
    "first_section_image": "https://api.example.com/images/companydetailes/about_6769a1f2c3b4d.jpg",
    "second_section_image": "https://api.example.com/images/companydetailes/vision_6769a1f2c3b4e.jpg",
    "thired_section_image": null,
    "fourth_section_image": null,
    "main_video": "https://www.youtube.com/watch?v=dQw4w9WgXcQ",
    "link_video": null,
    "cooperation_pdf": "https://api.example.com/images/companydetailes/cooperation_6769a1f2c3b4f.pdf",
    "logo": "https://api.example.com/images/companydetailes/logo_6769a1f2c3b50.png",
    "created_at": "2026-11-01T08:00:00.000000Z",
    "updated_at": "2026-12-20T08:00:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

`404` with Laravel's model message when row 1 does not exist.

### GET /api/about/logo

```json
{ "data": { "id": 1, "logo": "https://api.example.com/images/companydetailes/logo_6769a1f2c3b50.png" }, "message": "Data Founded Successfully" }
```

`data` is `null` when row 1 does not exist (no 404 here).

### GET /api/about/cooperation-file

```json
{ "data": "https://api.example.com/images/companydetailes/cooperation_6769a1f2c3b4f.pdf", "message": "Data Founded Successfully" }
```

`data` is the stored string, or `null`. `404` with Laravel's model message when row 1 does not exist.

### PUT /api/dashboard/about

Admin. Updates row 1. Only the fields sent change. Send multipart (`POST` with `_method=PUT`) when any file is included.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `first_section_title_en`, `first_section_title_ar`, and the same for `second_`, `thired_`, `fourth_` | string | optional (`sometimes`), string | |
| `first_section_content_en`, `first_section_content_ar`, and the same for `second_`, `thired_`, `fourth_` | string | optional (`sometimes`), string | |
| `first_section_image`, `second_section_image`, `thired_section_image`, `fourth_section_image`, `logo` | file or `null` | nullable, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB | A file replaces the image. `null` (or an empty multipart value) clears it. A string, such as the current URL sent back, is ignored |
| `cooperation_pdf` | file or string | a file: `pdf`, `doc`, `docx`, `xls`, `xlsx`, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB; a string: nullable, max 2048 | A file replaces the cooperation file. A string (a link) is stored as is, and `null` clears it |
| `main_video`, `link_video` | string | nullable, no rule | Send a link as text; these fields do not take file uploads |
| `show_map` | boolean | optional | |
| `address` | string | nullable, max 255 | |

Validation errors use Laravel's default shape. Files are saved under `images/companydetailes`.

```http
POST /api/dashboard/about
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

_method=PUT
first_section_title_en=About us
first_section_title_ar=من نحن
show_map=1
address=Al Khuwair, Muscat
logo=<logo.png>
```

200 OK: the whole row, as in `GET /api/about`, with the new values (fields just written come back as sent, for example `"show_map": "1"`).

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"logo": ["The logo must be a file of type: jpg, jpeg, png, webp."]}}` | A rule failed |
| 404 | Laravel's model message | Row 1 does not exist |

### PUT /api/dashboard/about/cooperation-file

Admin. Sets `cooperation_pdf` to the link sent. Takes a link only.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `cooperation_pdf` | string | nullable, string, max 2048 | A link to the file. Sending nothing sets it to `null`. A file answers 422; to upload the file itself, use `PUT /api/dashboard/about` with a `cooperation_pdf` file |

Validation errors use Laravel's default shape.

```json
{ "cooperation_pdf": "https://files.example.com/aram-cooperation.pdf" }
```

200 OK:

```json
{ "data": "https://files.example.com/aram-cooperation.pdf", "message": "Data Founded Successfully" }
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"cooperation_pdf": ["The cooperation pdf must be a string."]}}` | A file, or a link longer than 2048 characters |
| 404 | Laravel's model message | Row 1 does not exist |

---

## Slides

The home page hero slides. Fields: `id`, `image`, `title` and `description` (objects with `en` and `ar`), `circle_1_color`, `circle_2_color` (strings or `null`), `status` (`active` or `inactive`), `created_at`, `updated_at`.

### GET /api/slides/active

Slides whose `status` is `active`, in table order. Not paginated.

```json
{
  "data": [
    {
      "id": 1,
      "image": "https://api.example.com/images/slides/cards_6769a1f2c3b4d.jpg",
      "title": {
        "en": "Exclusive Premium Cards by Aram Gulf Ltd.",
        "ar": "بطاقات متميزة حصرية من آرام الخليج المحدودة"
      },
      "description": {
        "en": "Discover our exclusive premium cards offering special privileges and benefits...",
        "ar": "اكتشف بطاقاتنا المتميزة الحصرية التي تقدم امتيازات و فوائد خاصة..."
      },
      "circle_1_color": "#FF5733",
      "circle_2_color": "#33C1FF",
      "status": "active",
      "created_at": "2026-11-01T08:00:00.000000Z",
      "updated_at": "2026-11-01T08:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

### GET /api/dashboard/slides

Admin. Every slide, active and inactive, same shape as above. Not paginated.

### GET /api/dashboard/slides/{id}

Admin. One slide: `{"data": { ...slide }, "message": "Data Founded Successfully"}`. `404` with Laravel's model message for an unknown id.

### POST /api/dashboard/slides

Admin. Multipart.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `image` | file | required, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB | Saved under `images/slides` |
| `title` | object | required | `{"en": "...", "ar": "..."}`. In multipart, send `title[en]` and `title[ar]`, or the object as one JSON string |
| `description` | object | required | Same as `title` |
| `circle_1_color` | string | nullable, max 20 | For example `#FF5733` |
| `circle_2_color` | string | nullable, max 20 | |
| `status` | string | required, `active` or `inactive` | |

Validation errors use Laravel's default shape.

```http
POST /api/dashboard/slides
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

image=<slide.jpg>
title={"en":"Exclusive Premium Cards","ar":"بطاقات متميزة حصرية"}
description[en]=Discover our premium cards.
description[ar]=اكتشف بطاقاتنا المتميزة.
circle_1_color=#FF5733
circle_2_color=#33C1FF
status=active
```

201 Created. `data` holds the fields sent, the image URL, `id` and the timestamps:

```json
{
  "data": {
    "title": { "en": "Exclusive Premium Cards", "ar": "بطاقات متميزة حصرية" },
    "description": { "en": "Discover our premium cards.", "ar": "اكتشف بطاقاتنا المتميزة." },
    "circle_1_color": "#FF5733",
    "circle_2_color": "#33C1FF",
    "status": "active",
    "image": "https://api.example.com/images/slides/slide_6769a1f2c3b4d.jpg",
    "updated_at": "2026-12-23T09:30:00.000000Z",
    "created_at": "2026-12-23T09:30:00.000000Z",
    "id": 4
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape, for example `{"message": "...", "errors": {"image": ["The image field is required."]}}` | A rule failed, including an image of another type, such as SVG |

### PUT /api/dashboard/slides/{id}

Admin. Only the fields sent change. Send multipart (`POST` with `_method=PUT`) to replace the image.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `image` | file | optional, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB | Only a file is used, saved under `images/slides`, replacing the old one. A string, such as the current URL sent back, is ignored |
| `title` | object | optional | `{"en": "...", "ar": "..."}`. In multipart, send `title[en]` and `title[ar]`, or the object as one JSON string |
| `description` | object | optional | Same as `title` |
| `circle_1_color`, `circle_2_color` | string | nullable, max 20 | |
| `status` | string | optional, `active` or `inactive` | |

Validation errors use Laravel's default shape.

```http
POST /api/dashboard/slides/1
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

_method=PUT
title[en]=Exclusive Premium Cards
title[ar]=بطاقات متميزة حصرية
status=inactive
image=<slide.jpg>
```

200 OK: `{"data": { ...slide }, "message": "Data Founded Successfully"}` with the new values.

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape, for example `{"message": "...", "errors": {"status": ["The selected status is invalid."]}}` | A rule failed |
| 404 | Laravel's model message | Unknown id |

### DELETE /api/dashboard/slides/{id}

Admin. Deletes the slide and its image file.

```json
{ "data": [], "message": "slide deleted successfully ." }
```

`404` with Laravel's model message for an unknown id.

---

## Categories

The organization categories. Fields: `id`, `title_en`, `title_ar`, `bg_color`, `icon_name`, `image` (URL), `is_active` (`0` or `1`), `created_at`, `updated_at`. List routes add `sub_categories_count` and `organizations_count`, and some add `sub_categories` (an array of [sub-categories](#sub-categories)).

Public list routes show only active categories to guests and non-admins, and every category to an admin token (`HasActiveFlag::visibleTo`). The admin screens use these same public routes with their token for listing; there is no separate dashboard list.

### Public list routes

| Path | Shape | Per page | Includes | Empty answer |
| --- | --- | --- | --- | --- |
| `/api/categories` | pagination | 30 | counts | 404 |
| `/api/categories/featured` | pagination | 12 | counts, `sub_categories` | 404 |
| `/api/categories/all` | `{"data": [...]}` | all | counts | 404 |
| `/api/categories/by-state?state=1` | pagination | 30 | counts | 404 |
| `/api/categories/with-sub-categories` | `{"data": [...]}` | all | counts, `sub_categories`; only `id`, `title_ar`, `title_en`, `image`, `icon_name` of the category | `200` with `[]` |

All are newest first. `sub_categories` inside these lists follows the same active rule as the categories. The 404 body is an empty object (`ApiResponse::noContentResponse`).

`/api/categories/by-state` takes `state`: `1` for active, `0` for inactive. Without `state`, nothing matches and it answers 404. For guests `state=0` always answers 404. Its page links keep `state`.

```http
GET /api/categories/featured?page=1
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 3,
      "title_en": "Health",
      "title_ar": "صحة",
      "bg_color": "#E0F2FE",
      "icon_name": "FaHeartbeat",
      "image": "https://api.example.com/images/categories/health_6769a1f2c3b4d.png",
      "is_active": 1,
      "created_at": "2026-11-01T08:00:00.000000Z",
      "updated_at": "2026-12-20T08:00:00.000000Z",
      "sub_categories_count": 2,
      "organizations_count": 14,
      "sub_categories": [
        {
          "id": 11,
          "title_en": "Dentists",
          "title_ar": "أطباء أسنان",
          "bg_color": "#FFFFFF",
          "icon_name": "FaTooth",
          "image": "https://api.example.com/images/subcategories/dentists_6769a1f2c3b4e.png",
          "is_active": 1,
          "parent_id": 3,
          "created_at": "2026-11-02T08:00:00.000000Z",
          "updated_at": "2026-11-02T08:00:00.000000Z"
        }
      ]
    }
  ],
  "pagination": {
    "total": 7,
    "per_page": 12,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

### POST /api/dashboard/categories

Admin. Multipart.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title_en` | string | required, max 255 | |
| `title_ar` | string | required, max 255 | |
| `bg_color` | string | required, a hex color: `#` and 3 or 6 hex digits | For example `#E0F2FE` |
| `icon_name` | string | required, max 255 | An icon name the frontend knows, such as `FaHeartbeat` |
| `image` | file | required, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB | Saved under `images/categories` |
| `is_active` | boolean | optional, boolean | Left out, the category starts inactive |

Validation errors use the `BaseFormRequest` shape.

```http
POST /api/dashboard/categories
Accept: application/json
Authorization: Bearer 12|kX9pQ2vT8sLmN4rB7wYcZ1aH6jD3fG5eU0iO
Content-Type: multipart/form-data; boundary=----form

title_en=Health
title_ar=صحة
bg_color=#E0F2FE
icon_name=FaHeartbeat
image=<health.png>
is_active=1
```

201 Created. `data` is the saved row, read again, with every column:

```json
{
  "data": {
    "id": 8,
    "title_en": "Health",
    "title_ar": "صحة",
    "bg_color": "#E0F2FE",
    "icon_name": "FaHeartbeat",
    "image": "https://api.example.com/images/categories/health_6769a1f2c3b4d.png",
    "is_active": 1,
    "created_at": "2026-12-23T09:30:00.000000Z",
    "updated_at": "2026-12-23T09:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

Without `is_active`, the new category is inactive (`"is_active": 0`) and does not show on the public site until it is turned on with the state route.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"image": "The image field is required."}}` | A rule failed |
| 422 | `{"errors": {"bg_color": "The bg color format is invalid."}}` | `bg_color` is not a hex color |

### GET /api/dashboard/categories/search

Admin. Title search in Arabic and English; Arabic letter variants such as ة and ه match each other (`SearchesTitle`). Every state.

| Query | Type | Rules |
| --- | --- | --- |
| `query` | string | required, max 255 |
| `page` | integer | optional |

200 OK: pagination, 30 per page, each category with `sub_categories_count`, `organizations_count` and `sub_categories` (all states), same item shape as `/api/categories/featured`. The page links keep `query`.

| Status | Body | When |
| --- | --- | --- |
| 422 | Laravel default shape, `{"message": "The query field is required.", "errors": {"query": ["The query field is required."]}}`, in the language of the request | `query` missing, empty or longer than 255 characters |

### GET /api/dashboard/categories/{id}

Admin. One category with its sub-category count and its organizations (`id`, `title`, and the organization's `logo` as `image`).

```json
{
  "data": {
    "id": 3,
    "title_en": "Health",
    "title_ar": "صحة",
    "bg_color": "#E0F2FE",
    "icon_name": "FaHeartbeat",
    "image": "https://api.example.com/images/categories/health_6769a1f2c3b4d.png",
    "is_active": 1,
    "created_at": "2026-11-01T08:00:00.000000Z",
    "updated_at": "2026-12-20T08:00:00.000000Z",
    "sub_categories_count": 2,
    "organizations": [
      {
        "id": 7,
        "title": "Al Noor Clinic",
        "image": "https://api.example.com/images/organizations/alnoor_6769a1f2c3b4f.png",
        "pivot": { "category_id": 3, "organization_id": 7 }
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

`404` with Laravel's model message for an unknown id.

### PUT /api/dashboard/categories/{id}

Admin. Only the fields sent change. Send multipart (`POST` with `_method=PUT`) to replace the image.

| Field | Type | Rules |
| --- | --- | --- |
| `title_en` | string | optional, max 255 |
| `title_ar` | string | optional, max 255 |
| `bg_color` | string | optional, a hex color: `#` and 3 or 6 hex digits |
| `icon_name` | string | optional, max 255 |
| `image` | file | optional, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB. Send it only as a file; a text value answers 422 |

Validation errors use the `BaseFormRequest` shape, for example `{"errors": {"bg_color": "The bg color format is invalid."}}`.

```json
{ "title_en": "Health & Care", "bg_color": "#0EA5E9" }
```

200 OK: the category with every column and its `sub_categories` (all states), without the counts:

```json
{
  "data": {
    "id": 3,
    "title_en": "Health & Care",
    "title_ar": "صحة",
    "bg_color": "#0EA5E9",
    "icon_name": "FaHeartbeat",
    "image": "https://api.example.com/images/categories/health_6769a1f2c3b4d.png",
    "is_active": 1,
    "created_at": "2026-11-01T08:00:00.000000Z",
    "updated_at": "2026-12-23T09:30:00.000000Z",
    "sub_categories": [ { "id": 11, "title_en": "Dentists", "...": "sub-category fields" } ]
  },
  "message": "Data Founded Successfully"
}
```

`404` with Laravel's model message for an unknown id.

### PUT /api/dashboard/categories/{id}/state

Admin. Turns a category on or off.

| Field | Type | Rules |
| --- | --- | --- |
| `is_active` | boolean | required, boolean |

```json
{ "is_active": true }
```

200 OK: the category, read again, with its `sub_categories`, same shape as the update answer. `is_active` reads `1` or `0`.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"is_active": "The is active field is required."}}` | Missing or not a boolean (`BaseFormRequest` shape) |
| 404 | Laravel's model message | Unknown id |

Turning a category off does not turn off its sub-categories.

### DELETE /api/dashboard/categories/{id}

Admin. Deletes the category and its image file. The database also deletes its sub-categories and its links to organizations (foreign keys with `cascade`), and the API deletes the sub-categories' image files.

```json
{ "data": { "name": "Health" }, "message": "Data Founded Successfully" }
```

`name` is the deleted category's `title_en`. `404` with Laravel's model message for an unknown id.

---

## Sub-categories

Each belongs to one category through `parent_id`. Fields: `id`, `title_en`, `title_ar`, `bg_color`, `icon_name`, `image` (URL), `is_active` (`0` or `1`), `parent_id`, `created_at`, `updated_at`.

### Public list routes

| Path | Shape | Per page | Includes | Who sees inactive rows | Empty answer |
| --- | --- | --- | --- | --- | --- |
| `/api/sub-categories` | pagination | 30 | `parent` (the whole category) | admins | 404 |
| `/api/sub-categories/by-parent` | pagination | 12 | `parent` (`id`, `image`, `title_en`), `organizations_count` | admins | 404 |
| `/api/sub-categories/featured` | pagination | 15 | nothing | nobody, admins included | 404 |
| `/api/sub-categories/all` | `{"data": [...]}` | all | nothing | admins | 404 |

All are newest first. The 404 body is an empty object.

`/api/sub-categories/by-parent` takes:

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `parent_id` | integer | required, must exist in `categories.id` | |
| `query` | string | optional, max 255 | Filters by Arabic or English title. A request with `query` skips the guest cache |
| `page` | integer | optional | |

Validation errors use Laravel's default shape, for example `{"errors": {"parent_id": ["The parent id field is required."]}}`.

```http
GET /api/sub-categories/by-parent?parent_id=3&query=Dent
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 11,
      "title_en": "Dentists",
      "title_ar": "أطباء أسنان",
      "bg_color": "#FFFFFF",
      "icon_name": "FaTooth",
      "image": "https://api.example.com/images/subcategories/dentists_6769a1f2c3b4e.png",
      "is_active": 1,
      "parent_id": 3,
      "created_at": "2026-11-02T08:00:00.000000Z",
      "updated_at": "2026-11-02T08:00:00.000000Z",
      "organizations_count": 5,
      "parent": {
        "id": 3,
        "image": "https://api.example.com/images/categories/health_6769a1f2c3b4d.png",
        "title_en": "Health"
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

`next_page_url` and `prev_page_url` keep `parent_id` and `query`, so they can be called as they are.

### POST /api/dashboard/sub-categories

Admin. Multipart.

| Field | Type | Rules |
| --- | --- | --- |
| `title_en` | string | required, max 255 |
| `title_ar` | string | required, max 255 |
| `bg_color` | string | required, a hex color: `#` and 3 or 6 hex digits |
| `icon_name` | string | required, max 255 |
| `image` | file | required, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB |
| `parent_id` | integer | required, must exist in `categories.id` |
| `is_active` | boolean | optional, boolean. Left out, the sub-category starts inactive |

Validation errors use the `BaseFormRequest` shape, for example `{"errors": {"parent_id": "The selected parent id is invalid."}}`.

201 Created: `{"data": {...}, "message": "Data Founded Successfully"}` with the saved row, read again, with every column (`id`, `title_en`, `title_ar`, `bg_color`, `icon_name`, `image`, `is_active`, `parent_id`, `created_at`, `updated_at`), as in the category create answer. Without `is_active`, the new sub-category is inactive (`"is_active": 0`).

### GET /api/dashboard/sub-categories/search

Admin. Same as the category search: `query` required (max 255), 30 per page, every state, each item with its whole `parent`. The page links keep `query`. The 422 answer is Laravel's default shape on `query`, in the language of the request.

### GET /api/dashboard/sub-categories/by-state

Admin. `state` (`1` or `0`) in the query, 30 per page, newest first, no relations. The page links keep `state`. Without `state`, or with no match, it answers 404 with an empty object.

### GET /api/dashboard/sub-categories/{id}

Admin. `{"data": { ...sub-category }, "message": "Data Founded Successfully"}`, no relations. `404` with Laravel's model message for an unknown id.

### PUT /api/dashboard/sub-categories/{id}

Admin. Only the fields sent change. Send multipart (`POST` with `_method=PUT`) to replace the image.

| Field | Type | Rules |
| --- | --- | --- |
| `title_en` | string | optional, max 255 |
| `title_ar` | string | optional, max 255 |
| `bg_color` | string | optional, a hex color: `#` and 3 or 6 hex digits |
| `icon_name` | string | optional, max 255 |
| `image` | file | optional, `jpg`, `jpeg`, `png` or `webp`, max 5120 KB. Send it only as a file; a text value answers 422 |
| `parent_id` | integer | optional, must exist in `categories.id` |

Validation errors use the `BaseFormRequest` shape, for example `{"errors": {"bg_color": "The bg color format is invalid."}}`.

200 OK: the sub-category read again, no relations. `404` with Laravel's model message for an unknown id.

### PUT /api/dashboard/sub-categories/{id}/state

Admin. Same body, rules and `BaseFormRequest` error shape as the [category state route](#put-apidashboardcategoriesidstate). 200 OK: the sub-category read again, no relations.

### DELETE /api/dashboard/sub-categories/{id}

Admin. Deletes the sub-category and its image file; the database removes its links to organizations.

200 OK: `{"data": { ...the deleted sub-category }, "message": "Data Founded Successfully"}`. `404` with Laravel's model message for an unknown id.

---

## FAQs

Fields: `id`, `question`, `answer`, `user_id` (or `null`), `is_visible` (`0` or `1`, default `1`), `created_at`, `updated_at`.

### GET /api/faqs

Visible FAQs, newest first, 12 per page. An empty list answers `200` with `"data": []`.

```json
{
  "data": [
    {
      "id": 4,
      "question": "How do I book an appointment?",
      "answer": "Open the center's page and pick a free time.",
      "user_id": null,
      "is_visible": 1,
      "created_at": "2026-12-01T08:00:00.000000Z",
      "updated_at": "2026-12-01T08:00:00.000000Z"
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

### GET /api/dashboard/faqs

Admin. Every FAQ, visible or not, same shape, 12 per page.

### GET /api/dashboard/faqs/{id}

Admin. `{"data": { ...faq }, "message": "Data Founded Successfully"}`. `404` with Laravel's model message for an unknown id.

### POST /api/dashboard/faqs and PUT /api/dashboard/faqs/{id}

Admin. Both use the same rules, so the update must send `question` and `answer` again.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `question` | string | required | |
| `answer` | string | required | |
| `user_id` | integer | nullable, must exist in `users.id` | |
| `is_visible` | boolean | nullable, boolean | Defaults to visible on create |

Validation errors use the `BaseFormRequest` shape.

```json
{ "question": "How do I book an appointment?", "answer": "Open the center's page and pick a free time.", "is_visible": true }
```

Create answers `201`, update `200`:

```json
{
  "data": {
    "question": "How do I book an appointment?",
    "answer": "Open the center's page and pick a free time.",
    "is_visible": true,
    "updated_at": "2026-12-23T09:30:00.000000Z",
    "created_at": "2026-12-23T09:30:00.000000Z",
    "id": 5
  },
  "message": "Data Founded Successfully"
}
```

The create answer holds only the fields sent plus `id` and the timestamps. The update answer holds every column.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"question": "The question field is required."}}` | A rule failed |
| 404 | Laravel's model message | Update with an unknown id |

### DELETE /api/dashboard/faqs/{id}

Admin.

```json
{ "data": [], "message": "Question and answer deleted successfully" }
```

---

## Footer links

The footer has lists (`footer_lists`: `id`, `title`, timestamps), and each list has links. The lists are seeded (`list_1` to `list_5`); there is no route to add, rename or remove a list. Admins manage the links only.

Link fields: `id`, `link_title_en`, `link_title_ar`, `link_url`, `list_id`, `created_at`, `updated_at`.

### GET /api/footer-lists

Every list with its links. Not paginated.

```json
{
  "data": [
    {
      "id": 1,
      "title": "list_1",
      "created_at": "2026-11-01T08:00:00.000000Z",
      "updated_at": "2026-11-01T08:00:00.000000Z",
      "links": [
        {
          "id": 1,
          "link_title_en": "Home",
          "link_title_ar": "الرئيسية",
          "link_url": "/home",
          "list_id": 1,
          "created_at": "2026-11-01T08:00:00.000000Z",
          "updated_at": "2026-11-01T08:00:00.000000Z"
        }
      ]
    }
  ],
  "message": "Data Founded Successfully"
}
```

`link_url` is free text: a path on the site or a full URL.

### POST /api/dashboard/footer-links and PUT /api/dashboard/footer-links/{id}

Admin. Both use the same rules, so the update sends every field again.

| Field | Type | Rules |
| --- | --- | --- |
| `list_id` | integer | required, integer, must exist in `footer_lists.id` |
| `link_title_en` | string | required |
| `link_title_ar` | string | required |
| `link_url` | string | required |

Validation errors use Laravel's default shape.

```json
{ "list_id": 1, "link_title_en": "Contact", "link_title_ar": "اتصل بنا", "link_url": "/contact" }
```

Create answers `201`, update `200`, each with `{"data": { ...link }, "message": "Data Founded Successfully"}`.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"list_id": ["The selected list id is invalid."]}}` | A rule failed |
| 404 | Laravel's model message | Update with an unknown id |

### GET /api/dashboard/footer-links/{id}

Admin. `{"data": { ...link }, "message": "Data Founded Successfully"}`. `404` for an unknown id.

### DELETE /api/dashboard/footer-links/{id}

Admin. 200 OK: `{"data": { ...the deleted link }, "message": "Data Founded Successfully"}`. `404` for an unknown id.

---

## Privacy policy and terms points

Two lists of the same shape: the user privacy policy points (`/user-policies`) and the user terms points (`/user-terms`). Fields: `id`, `content_en`, `content_ar`, `created_at`, `updated_at`.

The admin routes answer the model itself, without the `data` envelope.

### GET /api/user-policies and GET /api/user-terms

Every point, in table order. Not paginated.

```json
{
  "data": [
    {
      "id": 1,
      "content_en": "We keep your personal data only as long as your account is open.",
      "content_ar": "نحتفظ ببياناتك الشخصية طالما حسابك مفتوح فقط.",
      "created_at": "2026-11-01T08:00:00.000000Z",
      "updated_at": "2026-11-01T08:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

### POST /api/dashboard/user-policies and POST /api/dashboard/user-terms

Admin.

| Field | Type | Rules |
| --- | --- | --- |
| `content_en` | string | required |
| `content_ar` | string | required |

Validation errors use Laravel's default shape.

```json
{ "content_en": "You must be 18 or older to buy a card.", "content_ar": "يجب أن يكون عمرك 18 عامًا أو أكثر لشراء بطاقة." }
```

201 Created, no envelope:

```json
{
  "content_en": "You must be 18 or older to buy a card.",
  "content_ar": "يجب أن يكون عمرك 18 عامًا أو أكثر لشراء بطاقة.",
  "updated_at": "2026-12-23T09:30:00.000000Z",
  "created_at": "2026-12-23T09:30:00.000000Z",
  "id": 6
}
```

### PUT /api/dashboard/user-policies/{id} and PUT /api/dashboard/user-terms/{id}

Admin. Only the languages sent change.

| Field | Type | Rules |
| --- | --- | --- |
| `content_en` | string | optional (`sometimes`), string |
| `content_ar` | string | optional (`sometimes`), string |

200 OK, no envelope: the whole point (`id`, `content_en`, `content_ar`, `created_at`, `updated_at`). Errors: 422 in Laravel's default shape, 404 with Laravel's model message for an unknown id.

### DELETE /api/dashboard/user-policies/{id} and DELETE /api/dashboard/user-terms/{id}

Admin. A privacy point delete answers:

```json
{ "message": "Policy deleted successfully" }
```

A terms point delete answers:

```json
{ "message": "Terms point deleted successfully" }
```

`404` with Laravel's model message for an unknown id.

---

## Social accounts

One row, id 1, of `social_accounts`: the site's WhatsApp number and its accounts, each with an on/off flag saying whether to show it.

Fields: `id`, `whatsapp_number`, `official_account`, `official_state`, `gmail_account`, `gmail_state`, `facebook_account`, `facebook_state`, `x_account`, `x_state`, `youtube_account`, `youtube_state`, `instgram_account`, `instgram_state`, `snapchat_account`, `snapchat_state`, `tiktok_account`, `tiktok_state`, `created_at`, `updated_at`. Account fields are strings or `null`; `_state` fields are `0` or `1` (default `0`). Instagram is spelled `instgram` in the field names.

### GET /api/social-accounts

```json
{
  "data": {
    "id": 1,
    "whatsapp_number": "+96891234567",
    "official_account": "https://aram.example.com",
    "official_state": 1,
    "gmail_account": "aram.support@gmail.com",
    "gmail_state": 1,
    "facebook_account": "https://facebook.com/aram",
    "facebook_state": 1,
    "x_account": "https://x.com/aram",
    "x_state": 0,
    "youtube_account": null,
    "youtube_state": 0,
    "instgram_account": "https://instagram.com/aram",
    "instgram_state": 1,
    "snapchat_account": null,
    "snapchat_state": 0,
    "tiktok_account": null,
    "tiktok_state": 0,
    "created_at": "2026-11-01T08:00:00.000000Z",
    "updated_at": "2026-12-20T08:00:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

Show an account only when its `_state` is `1`. `404` with Laravel's model message when row 1 does not exist.

### GET /api/social-accounts/whatsapp

```json
{ "data": { "whatsapp_number": "+96891234567" }, "message": "Data Founded Successfully" }
```

### PUT /api/dashboard/social-accounts

Admin. Only the fields sent change.

| Field | Type | Rules |
| --- | --- | --- |
| `whatsapp_number` | string | nullable, 7 to 16 digits with an optional leading `+` |
| `gmail_account` | string | nullable, an email ending in `@gmail.com` |
| `official_account`, `facebook_account`, `x_account`, `youtube_account`, `instgram_account`, `snapchat_account`, `tiktok_account` | string | nullable, string (no URL check) |
| `official_state`, `gmail_state`, `facebook_state`, `x_state`, `youtube_state`, `instgram_state`, `snapchat_state`, `tiktok_state` | boolean | nullable, boolean |

Validation errors use the `BaseFormRequest` shape.

```json
{ "whatsapp_number": "+96891234567", "x_account": "https://x.com/aram", "x_state": true }
```

200 OK: the whole row, as in `GET /api/social-accounts`, with the new values (fields just written come back as sent, for example `"x_state": true`).

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"whatsapp_number": "The whatsapp number format is invalid."}}` | Bad phone number |
| 422 | `{"errors": {"gmail_account": "The gmail account must end with one of the following: @gmail.com."}}` | Not a Gmail address |

---

## Keywords

Search tags that cards and organizations are linked to. Fields: `id`, `title` (one language), `created_at`, `updated_at`.

### GET /api/keywords

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | none | Optional. Filters by title; Arabic letter variants such as ة and ه, ى and ي, أ إ آ and ا match each other. A request with `query` skips the guest cache |

Not paginated. An empty result is `200` with `"data": []`.

```http
GET /api/keywords?query=dent
Accept: application/json
```

```json
{
  "data": [
    { "id": 2, "title": "dental", "created_at": "2026-11-01T08:00:00.000000Z", "updated_at": "2026-11-01T08:00:00.000000Z" }
  ],
  "message": "Data Founded Successfully"
}
```

### POST /api/dashboard/keywords

Admin.

| Field | Type | Rules |
| --- | --- | --- |
| `title` | string | required, max 255, unique in `keywords.title` |

Validation errors use Laravel's default shape.

```json
{ "title": "dental" }
```

201 Created:

```json
{
  "data": { "title": "dental", "updated_at": "2026-12-23T09:30:00.000000Z", "created_at": "2026-12-23T09:30:00.000000Z", "id": 2 },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"title": ["The title has already been taken."]}}` | The keyword exists |

### DELETE /api/dashboard/keywords/{keyword}

Admin. `{keyword}` is the keyword's `id`. The database also removes its links to cards and organizations.

```json
{ "data": null, "message": "The keyword deleted successfully" }
```

`404` with `{"message": "No query results for model [App\\Models\\Keyword] 99"}` for an unknown id.

---

## Newsletter members

A double opt-in list: a sign-up gets a confirmation email, and only confirmed members receive newsletters. Fields: `id`, `email`, `confirmed_at` (or `null`), `created_at`, `updated_at`.

```text
Visitor → POST /api/members {email}
        ← 202, and a confirmation email with a signed link (works 7 days)
Email link → GET /api/members/{member}/confirm?expires=...&signature=...
        → 302 to {FRONTEND_URL}/?newsletter=confirmed
Newsletter link → GET or POST /api/members/{member}/unsubscribe?signature=...
        → 302 to {FRONTEND_URL}/?newsletter=unsubscribed
```

### POST /api/members

Public. Rate limit `newsletter`: 5 a minute per IP and 3 a day per email.

| Field | Type | Rules |
| --- | --- | --- |
| `email` | string | required, email, max 255 |

Validation errors use Laravel's default shape.

```json
{ "email": "reader@example.com" }
```

202 Accepted, the same answer for a new address, an unconfirmed one (which gets a new confirmation email) and a confirmed one (which gets no email):

```json
{ "message": "Check your email to confirm your subscription." }
```

The text is English whatever `Accept-Language` says.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"message": "...", "errors": {"email": ["The email must be a valid email address."]}}` | Missing or malformed email |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | Over the `newsletter` limit |

### GET /api/members/{member}/confirm

Opened from the confirmation email, never called by the frontend. A valid link sets `confirmed_at` (once) and redirects (`302`) to `{FRONTEND_URL}/?newsletter=confirmed`. An altered or expired link answers `403`.

### GET or POST /api/members/{member}/unsubscribe

Opened from the link in each newsletter, or posted by a mail app's one-click unsubscribe. The link does not expire. A valid link deletes the member and redirects (`302`) to `{FRONTEND_URL}/?newsletter=unsubscribed`. A link without a valid signature answers `403`.

### GET /api/dashboard/members

Admin. 20 per page, in table order.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `query` | string | nullable, string | Part of an email |
| `page` | integer | optional | |

```json
{
  "data": [
    {
      "id": 31,
      "email": "reader@example.com",
      "confirmed_at": "2026-12-22T18:20:00.000000Z",
      "created_at": "2026-12-22T18:15:00.000000Z",
      "updated_at": "2026-12-22T18:20:00.000000Z"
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

No members, or no match for `query`, answers `404` with an empty object. The page links keep `query`.

### GET /api/dashboard/members/emails

Admin. Every confirmed member's email, as a list of strings. Not paginated.

```json
{ "data": ["reader@example.com", "news.fan@example.com"], "message": "Data Founded Successfully" }
```

### DELETE /api/dashboard/members/{id}

Admin.

```json
{ "data": [], "message": "Member Deleted Successfully" }
```

`404` with Laravel's model message for an unknown id.

---

## Frontend notes

- Most success messages here are the fixed text `Data Founded Successfully`. Do not show them to people; use your own texts.
- Several lists answer `404` with an empty object instead of an empty list (category and sub-category lists except `with-sub-categories`, `/api/website-videos`, `/api/dashboard/members`). Treat that 404 as "no items" and show an empty state, not an error page. This may change to `200` with an empty list after the owner decides.
- The admin screens for categories and sub-categories list rows through the public routes (`/api/categories`, `/api/sub-categories`, `/api/categories/by-state`) with the admin token; the token makes them show inactive rows and skip the guest cache.
- New categories and sub-categories start inactive unless the create form sends `is_active`. Offer the on/off switch in the create form, or call the state route afterwards.
- Category and sub-category `bg_color` must be a hex color on create and on update. Use a color picker that sends `#RRGGBB`.
- For `column_N` fields (home sections and variable data), keep one agreed JSON shape per column. Send it as an object in a JSON body, or as a JSON string in multipart. Every answer, admin writes included, returns the columns decoded.
- Image fields that already hold a URL (About images, slide `image`) ignore the URL when it is sent back, so an edit form can post every field. Category and sub-category `image`, home section `image` and website video `video_image` refuse a text value with 422: send them only when a new file is picked.
- Pagination links keep their filters (`parent_id`, `query`, `state`), so `next_page_url` and `prev_page_url` can be called as they are.
- The newsletter confirm and unsubscribe links land on the home page with `?newsletter=confirmed` or `?newsletter=unsubscribed`. Show a short notice for each and remove the parameter from the address bar.
- Every public read in this domain can be served from the guest cache for up to 10 minutes, but any admin edit to Content clears it, so an admin's change shows on the public site at once.
- These old URLs are deprecated aliases. Do not call them: `/api/all-lists`, `/api/get-variable-data`, `/api/get-main-sections`, `/api/social-contact-info`, `/api/get-whatsapp-number`, `/api/get-video`, `/api/get-main-page-videos`, `/api/get-section/{id}`, `/api/active-hero-section`, `/api/active-slides`, `/api/public-categories`, `/api/all-public-categories`, `/api/categories-by-state`, `/api/categories-with-subcategories`, `/api/sub-categories-by-parent`, `/api/public-sub-categories`, `/api/all-public-sub-categories`, `/api/users-points`, `/api/users-terms`, `/api/details`, `/api/get-logo`, `/api/get-cooperation-file`, `/api/approvedQuestions`, `/api/subscribe`, and the admin ones `/api/update-variable-data`, `/api/update-video`, `/api/update-section/{id}`, `/api/update-social-contact-info`, `/api/update-details`, `/api/update-uploadcooperation-file`, `/api/add-keyword`, `/api/delete-keyword`, `GET /api/slides`, `/api/add-slide`, `/api/get-slide/{id}`, `/api/update-slide/{id}`, `/api/delete-slide/{id}`, `/api/add-category`, `POST /api/categories/search`, `/api/category/{id}`, `/api/update-category/{id}`, `/api/update-category-state/{id}`, `/api/delete-category/{id}`, `/api/add-sub-category`, `POST /api/sub-categories/search`, `/api/sub-categories-by-state`, `/api/sub-category/{id}`, `/api/update-sub-category/{id}`, `/api/update-sub-category-state/{id}`, `/api/delete-sub-category/{id}`, `/api/all-faqs`, `/api/add-faq`, `/api/get-faq/{id}`, `/api/update-faq/{id}`, `/api/delete-faq/{id}`, `/api/add-link`, `/api/get-link/{id}`, `/api/update-link/{id}`, `/api/delete-link/{id}`, `/api/add-user-point`, `/api/update-user-point/{id}`, `/api/user-point/{id}`, `/api/add-user-term`, `/api/update-user-term/{id}`, `/api/user-term/{id}`, `GET /api/members`, `/api/get-members-emails`, `/api/unsubscribe/{id}`.

## Checklist for the frontend agent

- [ ] Home page: hero mode from `/api/home-sections/hero-status`, then slides (`/api/slides/active`) or the main video (`/api/website-videos/main-page`)
- [ ] Home page sections from `/api/home-sections/{id}` and the four blocks from `/api/main-sections`, picking `en` or `ar` from each decoded column
- [ ] Footer from `/api/footer-lists`, social icons from `/api/social-accounts` (only `_state` = 1), WhatsApp button from `/api/social-accounts/whatsapp`
- [ ] About page from `/api/about`; logo from `/api/about/logo`; cooperation file link from `/api/about/cooperation-file`
- [ ] FAQ page with pagination from `/api/faqs`
- [ ] Privacy and terms pages from `/api/user-policies` and `/api/user-terms`
- [ ] Category and sub-category browsing (`featured`, `with-sub-categories`, `by-parent` with search), treating 404 as an empty list
- [ ] Keyword picker with search from `/api/keywords?query=`
- [ ] Newsletter sign-up form (202 message, 422 errors, 429 wait) and the `?newsletter=` notice on the home page
- [ ] Dashboard: home section and page block editors (an object or a JSON string per column, file uploads with `_method=PUT`, 404 for an unknown section, 422 per `column_N` for a bad file)
- [ ] Dashboard: website video editor (`video_id` required; a file or a YouTube link for a new video)
- [ ] Dashboard: About editor (image files or `null` to clear; cooperation file as a file or a link)
- [ ] Dashboard: slides list, create (multipart with an image file), edit and delete
- [ ] Dashboard: categories and sub-categories: list, search, create (with an optional `is_active`), edit, on/off switch, delete with a warning that sub-categories go too
- [ ] Dashboard: FAQs, footer links, privacy points, terms points, keywords CRUD
- [ ] Dashboard: social accounts form with the phone and Gmail rules
- [ ] Dashboard: newsletter members list with search, delete, and the confirmed-emails list
- [ ] Both 422 shapes handled, as listed in [Validation shape](#validation-shape-for-this-domain)
