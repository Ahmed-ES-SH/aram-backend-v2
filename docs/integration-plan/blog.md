# Blog: frontend integration plan

Public article lists, search and filters, one article's page, article categories and tags, reactions to an article, comments and comment likes, and the admin screens for articles and categories.

- Routes: `routes/api/blog.php`
- Controllers: `App\Http\Controllers\Blog\ArticleController`, `ArticleCategoryController`, `TagController`, `ArticleInteractionsController`, `ArticleCommentController`
- Requests: `app/Http/Requests/Blog/`, plus `App\Http\Requests\Content\StoreCategoryRequest` and `UpdateCategoryRequest` for article categories
- Models: `Article`, `ArticleCategory`, `ArticleComment`, `ArticleInteractions`, `Tag`
- Shared rules (headers, token, error shapes): [conventions.md](conventions.md)

The blog has no API Resources: every answer serializes the Eloquent models as they are, so the fields are the table columns plus the loaded relations.

## Endpoints

| Method | Path | Access | Rate limit |
| --- | --- | --- | --- |
| GET | `/api/articles/top` | Public | none |
| GET | `/api/articles/latest` | Public | none |
| GET | `/api/articles/random` | Public | none |
| GET | `/api/articles/search` | Public | none |
| GET | `/api/articles/by-tag` | Public | none |
| GET | `/api/articles/status/{status}` | Public (drafts and archived: Admin) | none |
| GET | `/api/articles/{article}` | Public (drafts and archived: Admin) | none |
| GET | `/api/article-categories` | Public | none |
| GET | `/api/article-categories/public` | Public | none |
| GET | `/api/article-categories/all` | Public | none |
| GET | `/api/tags` | Public | none |
| GET | `/api/articles/{article}/reaction` | Signed in, user accounts only | none |
| PUT | `/api/articles/{article}/reaction` | Signed in, user accounts only | none |
| DELETE | `/api/articles/{article}/reaction` | Signed in, user accounts only | none |
| GET | `/api/articles/{article}/comments` | Signed in | none |
| POST | `/api/articles/{article}/comments` | Signed in, user accounts only | none |
| PUT | `/api/comments/{comment}` | Signed in, the comment's author | none |
| POST | `/api/comments/{comment}/like` | Signed in, user accounts only | none |
| DELETE | `/api/comments/{comment}/like` | Signed in, user accounts only | none |
| GET | `/api/dashboard/articles` | Admin | `admin` |
| GET | `/api/dashboard/articles/search` | Admin | `admin` |
| POST | `/api/dashboard/articles` | Admin | `admin` |
| PUT | `/api/dashboard/articles/{article}` | Admin | `admin` |
| DELETE | `/api/dashboard/articles/{article}` | Admin | `admin` |
| GET | `/api/dashboard/article-categories/search` | Admin | `admin` |
| POST | `/api/dashboard/article-categories` | Admin | `admin` |
| GET | `/api/dashboard/article-categories/{category}` | Admin | `admin` |
| PUT | `/api/dashboard/article-categories/{category}` | Admin | `admin` |
| DELETE | `/api/dashboard/article-categories/{category}` | Admin | `admin` |

- `admin` is 300 requests a minute per admin (`App\Providers\AppServiceProvider::configureRateLimiting`). No other blog route is rate limited.
- No blog route uses `cache.public`. Instead, the API keeps some public answers in its own server cache (`App\Support\Cache\VersionedCache`): `/api/articles/top`, `/latest` and `/random` for up to 5 minutes, `/api/article-categories/public` and `/all` for up to 10 minutes. Creating, updating or deleting an article or a category through the API drops that cache at once (`App\Models\Concerns\FlushesBlogCache`). View counts, and an author's new name or picture, can take up to 5 minutes to show in those lists.
- `{article}` on the public and member routes must be digits; any other value answers `404`. `{status}` must be `draft`, `published` or `archived`, or the route answers `404`.
- "User accounts only" is checked by each route's Form Request or controller, not by the `user.account` middleware, so the 403 text differs from the one in conventions.md. Each section gives the exact body.

### Headers

Send `Accept: application/json` and `Accept-Language: ar` or `en` on every call, and `Content-Type: application/json` with every JSON body ([conventions](conventions.md#base-url-and-headers)). `<token>` in the examples stands for the token from sign-in.

On a public route the token is optional. A token that is wrong, expired or revoked is not refused there: the caller is treated as a guest, with no `401`.

### Errors every route shares

The error tables below list only what is particular to an endpoint. An endpoint without a table has no error of its own beyond the empty-list `404`, where its section says "Empty: 404". These answers apply on top:

| Status | Body | When |
| --- | --- | --- |
| 401 | `{"message": "Unauthenticated."}` | A reaction, comment or `/api/dashboard/...` route with a missing, expired or revoked token |
| 403 | `{"message": "Access denied. Admins only."}` | A token that is not an admin's on a `/api/dashboard/...` route. Fixed English |
| 404 | `{"message": "The route api/articles/abc could not be found."}` | A path that matches no route, for example an article id that is not digits |
| 429 | `{"message": "Too Many Attempts."}` + `Retry-After` | More than 300 requests a minute from one admin on the `/api/dashboard/...` routes |

## Validation shape for this domain

Every Form Request in this domain extends `App\Http\Requests\BaseFormRequest`, so a failed rule answers `422` with one message per field: `{"errors": {"field": "message"}}`. See [conventions.md](conventions.md#422-validation-from-a-baseformrequest).

Messages follow `Accept-Language` (`lang/{ar,en}/validation.php`). The English file names `title_en`, `title_ar`, `content_en` and `content_ar` as `english title`, `arabic title`, `english content` and `arabic content`; other fields read as their name with spaces, for example `search content`.

A Form Request whose `authorize()` returns false answers `403` with Laravel's default `{"message": "This action is unauthorized."}`, before any field is checked.

An empty string counts as `null` (Laravel's `ConvertEmptyStringsToNull`). On the two update routes, a `null` or empty field answers `422`, for example `{"errors": {"title_en": "The english title must be a string."}}`: leave a field out to keep its value. In a list's optional filters, an empty value is the same as no filter.

These messages are fixed English in every language: `This action is unauthorized.`, `Access denied. Admins only.`, `Article not found.`, `User already reacted with the same type.`, `User has not reacted to this article.`, `Interaction removed successfully.`, `Only user accounts can like comments.` and `Articles retrieved successfully`. Show your own text for them on the Arabic site.

### Image size: the server's own limit

The Form Requests allow 40 MB for an article image and 5 MB for a category image, but PHP refuses a larger upload first. The `Dockerfile` sets no `upload_max_filesize` or `post_max_size`, so PHP's defaults of 2 MB a file and 8 MB a request apply in that setup:

- a file over 2 MB answers `422 {"errors": {"image": "The image failed to upload."}}`
- a request over 8 MB answers `413`, with no `errors` object

Until the server limit is raised, shrink images below 2 MB in the browser before sending them.

## Shared shapes

### The "nothing to show" 404

Most lists answer `404` with an empty JSON body (`{}`) when there is nothing to show, instead of `200` with an empty list (`ApiResponse::noContentResponse`). Treat a `404` from a list route as an empty state, not as an error. The routes that do this are marked "Empty: 404" below. On a paged list the `404` means that nothing matches at all: a `page` past the last one answers `200` with `"data": []` (`data.articles` on `/api/articles/by-tag`). The `404` may change to `200` with an empty list after the owner decides.

### Pagination links drop your filters

Paged answers use the `pagination` object from [conventions.md](conventions.md#success-shapes). Its `next_page_url` and `prev_page_url` carry only `?page=N`: the paginators do not keep the other query parameters. Build the next request yourself from your current filters plus `page`, and use `current_page` and `last_page` to know when to stop.

### How search matches

`search_content` on the two article searches, `query` on `/api/articles/status/{status}` and `search` on `/api/dashboard/articles` find the term anywhere in `title_en`, `title_ar`, `content_en` or `content_ar`. Letter case does not matter. The API evens out Arabic letters before comparing (`App\Support\Helpers\TextNormalizer`): أ, إ and آ count as ا, ى as ي, ؤ as و, and ة as ه.

Three limits to know about:

- A term with ئ, such as `عائلة`, finds nothing through that letter: the API turns ئ into ي in the term but not in the stored text.
- Diacritics are removed from the term only, so stored text written with them (`صِحَّة`) is not found.
- `%` and `_` in the term are wildcards: `%` stands for any text and `_` for any one character.

`GET /api/dashboard/article-categories/search` works the same way on `title_ar`, and looks for the evened-out term in `title_en`.

### The article object

Every article answer carries the `articles` columns:

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | |
| `title_en`, `title_ar` | string | |
| `content_en`, `content_ar` | string | Stored as sent; no format is enforced |
| `image` | string or null | Full URL, for example `https://api.example.com/images/articles/eid-tips_6769a1f2c3b4d.jpg` |
| `status` | string | `draft`, `published` or `archived` |
| `views` | integer | Counted once per visitor per hour on the article page |
| `category_id`, `author_id` | integer | |
| `created_at`, `updated_at` | string | ISO 8601, in UTC. `updated_at` also changes when a view is counted, so do not show it as "last edited". There is no publication date: "newest" always means `created_at`, so an old draft published today does not become the newest article |

Each route adds some of these relations and counts (the section of each route says which):

| Field | Shape |
| --- | --- |
| `author` | `{"id", "name", "image"}` of the user who wrote it. `image` is a full URL or `null` |
| `category` | The whole category, or only `{"id", "title_en", "title_ar"}` (and `image` on `/top`) |
| `tags` | A list of `{"id", "tag", "pivot": {"article_id", "tag_id"}}`, or the whole tag with `created_at` and `updated_at` too |
| `interactions` | A list with zero or one reaction-counts row (see [the reaction counts object](#the-reaction-counts-object)) |
| `tags_count`, `comments_count` | integer |

### The reaction counts object

One row per article, made with its first reaction (`article_interactions`):

```json
{
  "id": 14,
  "loves": 9,
  "likes": 21,
  "dislikes": 1,
  "laughters": 3,
  "total_reactions": 34,
  "article_id": 57,
  "created_at": "2026-11-04T08:12:40.000000Z",
  "updated_at": "2026-12-22T19:03:11.000000Z",
  "totalReactions": 34
}
```

`totalReactions` repeats `total_reactions` under its old name (`ArticleInteractions::toArray`). Read `total_reactions`. Where a list loads only `interactions:id,article_id,total_reactions`, the row holds just those fields plus `totalReactions`. An article nobody has ever reacted to has `"interactions": []`. Once every reaction has been taken back, the row stays, with every counter at 0.

### The category object

```json
{
  "id": 3,
  "title_en": "Family health",
  "title_ar": "صحة الأسرة",
  "bg_color": "#E8F5E9",
  "icon_name": "heart-pulse",
  "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
  "created_at": "2026-10-01T10:00:00.000000Z",
  "updated_at": "2026-10-01T10:00:00.000000Z"
}
```

---

## Public article lists

### GET /api/articles/top

The 10 most viewed published articles. No parameters.

Each article has `author`, `category` as `{"id", "title_en", "title_ar", "image"}`, and `tags` as `{"id", "tag", "pivot"}`. Empty: 404.

```http
GET /api/articles/top
Accept: application/json
Accept-Language: ar
```

200 OK:

```json
{
  "data": [
    {
      "id": 57,
      "title_en": "Five tips for a healthy Ramadan",
      "title_ar": "خمس نصائح لرمضان صحي",
      "content_en": "Start your suhoor with slow-release foods...",
      "content_ar": "ابدأ سحورك بأطعمة بطيئة الهضم...",
      "image": "https://api.example.com/images/articles/ramadan-tips_6769a1f2c3b4d.jpg",
      "status": "published",
      "views": 1284,
      "category_id": 3,
      "author_id": 42,
      "created_at": "2026-11-04T08:10:00.000000Z",
      "updated_at": "2026-12-23T09:58:12.000000Z",
      "author": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
      },
      "category": {
        "id": 3,
        "title_en": "Family health",
        "title_ar": "صحة الأسرة",
        "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png"
      },
      "tags": [
        { "id": 8, "tag": "رمضان", "pivot": { "article_id": 57, "tag_id": 8 } }
      ]
    }
  ],
  "message": "Data Founded Successfully"
}
```

### GET /api/articles/latest

The 3 newest published articles. No parameters.

Each article has `author`, the whole `category`, `tags` as `{"id", "tag", "pivot"}`, and `tags_count`. Empty: 404.

```http
GET /api/articles/latest
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 57,
      "title_en": "Five tips for a healthy Ramadan",
      "title_ar": "خمس نصائح لرمضان صحي",
      "content_en": "Start your suhoor with slow-release foods...",
      "content_ar": "ابدأ سحورك بأطعمة بطيئة الهضم...",
      "image": "https://api.example.com/images/articles/ramadan-tips_6769a1f2c3b4d.jpg",
      "status": "published",
      "views": 1284,
      "category_id": 3,
      "author_id": 42,
      "created_at": "2026-11-04T08:10:00.000000Z",
      "updated_at": "2026-12-23T09:58:12.000000Z",
      "tags_count": 1,
      "author": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
      },
      "category": {
        "id": 3,
        "title_en": "Family health",
        "title_ar": "صحة الأسرة",
        "bg_color": "#E8F5E9",
        "icon_name": "heart-pulse",
        "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
        "created_at": "2026-10-01T10:00:00.000000Z",
        "updated_at": "2026-10-01T10:00:00.000000Z"
      },
      "tags": [
        { "id": 8, "tag": "رمضان", "pivot": { "article_id": 57, "tag_id": 8 } }
      ]
    }
  ],
  "message": "Data Founded Successfully"
}
```

### GET /api/articles/random

Up to 8 published articles picked at random, for a "more to read" block. No parameters.

The pick is kept in the server cache, so every caller gets the same 8 articles, in the same order, for up to 5 minutes. A new pick is made when that cache runs out or an article or category is written.

Each article has the whole `category`, whole `tags` (with `created_at`, `updated_at` and `pivot`), `author`, and `tags_count`. An empty list answers `200` with `"data": []`, not 404.

```http
GET /api/articles/random
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 57,
      "title_en": "Five tips for a healthy Ramadan",
      "title_ar": "خمس نصائح لرمضان صحي",
      "content_en": "Start your suhoor with slow-release foods...",
      "content_ar": "ابدأ سحورك بأطعمة بطيئة الهضم...",
      "image": "https://api.example.com/images/articles/ramadan-tips_6769a1f2c3b4d.jpg",
      "status": "published",
      "views": 1284,
      "category_id": 3,
      "author_id": 42,
      "created_at": "2026-11-04T08:10:00.000000Z",
      "updated_at": "2026-12-23T09:58:12.000000Z",
      "tags_count": 1,
      "category": {
        "id": 3,
        "title_en": "Family health",
        "title_ar": "صحة الأسرة",
        "bg_color": "#E8F5E9",
        "icon_name": "heart-pulse",
        "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
        "created_at": "2026-10-01T10:00:00.000000Z",
        "updated_at": "2026-10-01T10:00:00.000000Z"
      },
      "tags": [
        {
          "id": 8,
          "tag": "رمضان",
          "created_at": "2026-10-20T09:00:00.000000Z",
          "updated_at": "2026-10-20T09:00:00.000000Z",
          "pivot": { "article_id": 57, "tag_id": 8 }
        }
      ],
      "author": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
      }
    }
  ],
  "message": "Data Founded Successfully"
}
```

### GET /api/articles/search

Search published articles by text, most viewed first, 20 per page. The term matches either title or either body, and most Arabic letter variants are treated as equal (for example `مقاله` finds `مقالة`), see [How search matches](#how-search-matches).

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `search_content` | string | required, min 2, max 255 | |
| `page` | integer | optional | |

```http
GET /api/articles/search?search_content=رمضان&page=1
Accept: application/json
```

Each article has `author`, `category` as `{"id", "title_en", "title_ar"}`, `interactions` with `id`, `article_id`, `total_reactions` (and `totalReactions`), and `comments_count`. Empty: 404.

200 OK:

```json
{
  "data": [
    {
      "id": 57,
      "title_en": "Five tips for a healthy Ramadan",
      "title_ar": "خمس نصائح لرمضان صحي",
      "content_en": "Start your suhoor with slow-release foods...",
      "content_ar": "ابدأ سحورك بأطعمة بطيئة الهضم...",
      "image": "https://api.example.com/images/articles/ramadan-tips_6769a1f2c3b4d.jpg",
      "status": "published",
      "views": 1284,
      "category_id": 3,
      "author_id": 42,
      "created_at": "2026-11-04T08:10:00.000000Z",
      "updated_at": "2026-12-23T09:58:12.000000Z",
      "comments_count": 6,
      "author": { "id": 42, "name": "Mariam Al Hinai", "image": null },
      "category": { "id": 3, "title_en": "Family health", "title_ar": "صحة الأسرة" },
      "interactions": [
        { "id": 14, "article_id": 57, "total_reactions": 34, "totalReactions": 34 }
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

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"search_content": "The search content field is required."}}` | Missing term |
| 422 | `{"errors": {"search_content": "The search content must be at least 2 characters."}}` | One-character term |
| 422 | `{"errors": {"search_content": "The search content may not be greater than 255 characters."}}` | Term too long |
| 404 | `{}` | No match |

### GET /api/articles/by-tag

Published articles that carry one tag, 12 per page. No fixed order. This route keeps its own envelope: `data.articles` and `data.pagination`.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `tag_id` | integer | required, must exist in `tags.id` | |
| `category` | integer | optional, must exist in `article_categories.id` | Keeps one category |
| `page` | integer | optional | |

```http
GET /api/articles/by-tag?tag_id=8&category=3
Accept: application/json
```

Each article has the whole `category`, whole `tags`, `author` and `tags_count`. Empty: 404.

200 OK:

```json
{
  "data": {
    "articles": [
      {
        "id": 57,
        "title_en": "Five tips for a healthy Ramadan",
        "title_ar": "خمس نصائح لرمضان صحي",
        "content_en": "Start your suhoor with slow-release foods...",
        "content_ar": "ابدأ سحورك بأطعمة بطيئة الهضم...",
        "image": "https://api.example.com/images/articles/ramadan-tips_6769a1f2c3b4d.jpg",
        "status": "published",
        "views": 1284,
        "category_id": 3,
        "author_id": 42,
        "created_at": "2026-11-04T08:10:00.000000Z",
        "updated_at": "2026-12-23T09:58:12.000000Z",
        "tags_count": 1,
        "category": {
          "id": 3,
          "title_en": "Family health",
          "title_ar": "صحة الأسرة",
          "bg_color": "#E8F5E9",
          "icon_name": "heart-pulse",
          "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
          "created_at": "2026-10-01T10:00:00.000000Z",
          "updated_at": "2026-10-01T10:00:00.000000Z"
        },
        "tags": [
          {
            "id": 8,
            "tag": "رمضان",
            "created_at": "2026-10-20T09:00:00.000000Z",
            "updated_at": "2026-10-20T09:00:00.000000Z",
            "pivot": { "article_id": 57, "tag_id": 8 }
          }
        ],
        "author": { "id": 42, "name": "Mariam Al Hinai", "image": null }
      }
    ],
    "pagination": {
      "current_page": 1,
      "last_page": 1,
      "total": 1
    }
  },
  "message": "Articles retrieved successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"tag_id": "The tag id field is required."}}` | Missing `tag_id` |
| 422 | `{"errors": {"tag_id": "The selected tag id is invalid."}}` | Unknown tag |
| 422 | `{"errors": {"tag_id": "The tag id must be an integer."}}` | `tag_id` is not a whole number |
| 422 | `{"errors": {"category": "The selected category is invalid."}}` | Unknown category |
| 404 | `{}` | No published article has this tag |

### GET /api/articles/status/{status}

Articles with one status, newest first, 12 per page. This is the main list for the blog page, with a text filter and a category filter.

| Param | In | Type | Rules | Notes |
| --- | --- | --- | --- | --- |
| `status` | path | string | `draft`, `published` or `archived` | Anything else answers 404 |
| `query` | query | string | optional, max 255 | Matches either title or either body, see [How search matches](#how-search-matches) |
| `category` | query | integer | optional, integer | Keeps one category. Not checked for existence: an unknown id gives the empty 404 |
| `page` | query | integer | optional | |

```http
GET /api/articles/status/published?query=نوم&category=3&page=2
Accept: application/json
```

Only an admin can list `draft` or `archived`. To do that from the dashboard, send the admin's Bearer token: the route is public but reads the token if one is sent. Anyone else gets the empty 404.

Each article has `author`, the whole `category`, `tags` as `{"id", "tag", "pivot"}`, and `tags_count`. Empty: 404.

200 OK. `prev_page_url` shows how the links lose `query` and `category`:

```json
{
  "data": [
    {
      "id": 21,
      "title_en": "Better sleep for school children",
      "title_ar": "نوم أفضل لأطفال المدارس",
      "content_en": "Keep the same bedtime on weekends...",
      "content_ar": "حافظوا على موعد النوم نفسه في العطلة...",
      "image": "https://api.example.com/images/articles/school-sleep_6760b3d4e5f61.jpg",
      "status": "published",
      "views": 310,
      "category_id": 3,
      "author_id": 42,
      "created_at": "2026-10-19T07:45:00.000000Z",
      "updated_at": "2026-12-22T16:20:41.000000Z",
      "tags_count": 1,
      "author": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
      },
      "category": {
        "id": 3,
        "title_en": "Family health",
        "title_ar": "صحة الأسرة",
        "bg_color": "#E8F5E9",
        "icon_name": "heart-pulse",
        "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
        "created_at": "2026-10-01T10:00:00.000000Z",
        "updated_at": "2026-10-01T10:00:00.000000Z"
      },
      "tags": [
        { "id": 7, "tag": "sleep", "pivot": { "article_id": 21, "tag_id": 7 } }
      ]
    }
  ],
  "pagination": {
    "total": 13,
    "per_page": 12,
    "current_page": 2,
    "last_page": 2,
    "next_page_url": null,
    "prev_page_url": "https://api.example.com/api/articles/status/published?page=1"
  },
  "message": ""
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"category": "The category must be an integer."}}` | `category` is not a number |
| 422 | `{"errors": {"query": "The query may not be greater than 255 characters."}}` | Term too long |
| 404 | `{}` | Nothing matches, or a non-admin asked for `draft` or `archived` |

---

## GET /api/articles/{article}

One article, for the article page. It loads the whole `category`, whole `tags`, `author`, and `interactions` (the whole counts row).

```http
GET /api/articles/57
Accept: application/json
Authorization: Bearer <token>
```

The token is optional. Send it when the reader is signed in, so their view is counted per account rather than per IP, and so an admin can open a draft.

### 200 OK

```json
{
  "data": {
    "id": 57,
    "title_en": "Five tips for a healthy Ramadan",
    "title_ar": "خمس نصائح لرمضان صحي",
    "content_en": "Start your suhoor with slow-release foods...",
    "content_ar": "ابدأ سحورك بأطعمة بطيئة الهضم...",
    "image": "https://api.example.com/images/articles/ramadan-tips_6769a1f2c3b4d.jpg",
    "status": "published",
    "views": 1284,
    "category_id": 3,
    "author_id": 42,
    "created_at": "2026-11-04T08:10:00.000000Z",
    "updated_at": "2026-12-23T09:58:12.000000Z",
    "category": {
      "id": 3,
      "title_en": "Family health",
      "title_ar": "صحة الأسرة",
      "bg_color": "#E8F5E9",
      "icon_name": "heart-pulse",
      "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
      "created_at": "2026-10-01T10:00:00.000000Z",
      "updated_at": "2026-10-01T10:00:00.000000Z"
    },
    "tags": [
      {
        "id": 8,
        "tag": "رمضان",
        "created_at": "2026-10-20T09:00:00.000000Z",
        "updated_at": "2026-10-20T09:00:00.000000Z",
        "pivot": { "article_id": 57, "tag_id": 8 }
      }
    ],
    "author": {
      "id": 42,
      "name": "Mariam Al Hinai",
      "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
    },
    "interactions": [
      {
        "id": 14,
        "loves": 9,
        "likes": 21,
        "dislikes": 1,
        "laughters": 3,
        "total_reactions": 34,
        "article_id": 57,
        "created_at": "2026-11-04T08:12:40.000000Z",
        "updated_at": "2026-12-22T19:03:11.000000Z",
        "totalReactions": 34
      }
    ]
  },
  "message": "Data Founded Successfully"
}
```

Side effect: opening a published article adds one to `views`, once per visitor per hour (`App\Services\Blog\ArticleViewCounter`; the visitor is the signed-in account, or the IP for a guest). The `views` in this answer is the value read before that count. An admin opening a draft or archived article adds no view.

### Errors

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "Article not found."}` | The article is a draft or archived and the caller is not an admin |
| 404 | `{"message": "No query results for model [App\\Models\\Article] 999"}` | No article with this id |

---

## Categories and tags

### GET /api/article-categories

Categories, newest first, 30 per page, in the `pagination` envelope. Each item is the whole [category object](#the-category-object). Optional `page`. Empty: 404.

```http
GET /api/article-categories?page=1
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 9,
      "title_en": "Nutrition",
      "title_ar": "التغذية",
      "bg_color": "#FFF3E0",
      "icon_name": "apple",
      "image": "https://api.example.com/images/articleCategories/nutrition_676a0d5f1a3c8.png",
      "created_at": "2026-12-23T11:30:00.000000Z",
      "updated_at": "2026-12-23T11:30:00.000000Z"
    },
    {
      "id": 3,
      "title_en": "Family health",
      "title_ar": "صحة الأسرة",
      "bg_color": "#E8F5E9",
      "icon_name": "heart-pulse",
      "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
      "created_at": "2026-10-01T10:00:00.000000Z",
      "updated_at": "2026-10-01T10:00:00.000000Z"
    }
  ],
  "pagination": {
    "total": 2,
    "per_page": 30,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

### GET /api/article-categories/public

The 10 newest categories, for the site's category strip. No parameters. Empty: 404.

```http
GET /api/article-categories/public
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 3,
      "title_en": "Family health",
      "title_ar": "صحة الأسرة",
      "bg_color": "#E8F5E9",
      "icon_name": "heart-pulse",
      "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
      "created_at": "2026-10-01T10:00:00.000000Z",
      "updated_at": "2026-10-01T10:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

### GET /api/article-categories/all

Every category, newest first, unpaged, for filter dropdowns. No parameters. Empty: 404.

```http
GET /api/article-categories/all
Accept: application/json
```

200 OK:

```json
{
  "data": [
    {
      "id": 9,
      "title_en": "Nutrition",
      "title_ar": "التغذية",
      "bg_color": "#FFF3E0",
      "icon_name": "apple",
      "image": "https://api.example.com/images/articleCategories/nutrition_676a0d5f1a3c8.png",
      "created_at": "2026-12-23T11:30:00.000000Z",
      "updated_at": "2026-12-23T11:30:00.000000Z"
    },
    {
      "id": 3,
      "title_en": "Family health",
      "title_ar": "صحة الأسرة",
      "bg_color": "#E8F5E9",
      "icon_name": "heart-pulse",
      "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
      "created_at": "2026-10-01T10:00:00.000000Z",
      "updated_at": "2026-10-01T10:00:00.000000Z"
    }
  ],
  "message": "Data Founded Successfully"
}
```

### GET /api/tags

Tags, newest first.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `limit` | integer | optional, min 0, max 100 | 1 to 100: that many tags in one unpaged list. Missing or 0: pages of 40 |
| `page` | integer | optional | Only used without `limit` |

```http
GET /api/tags?limit=12
Accept: application/json
```

200 OK with `limit`:

```json
{
  "data": [
    { "id": 8, "tag": "رمضان", "created_at": "2026-10-20T09:00:00.000000Z", "updated_at": "2026-10-20T09:00:00.000000Z" },
    { "id": 7, "tag": "sleep", "created_at": "2026-10-18T12:30:00.000000Z", "updated_at": "2026-10-18T12:30:00.000000Z" }
  ],
  "message": "Data Founded Successfully"
}
```

Without `limit` the tags come in pages of 40, in the `pagination` envelope:

```http
GET /api/tags?page=1
Accept: application/json
```

200 OK without `limit`:

```json
{
  "data": [
    { "id": 8, "tag": "رمضان", "created_at": "2026-10-20T09:00:00.000000Z", "updated_at": "2026-10-20T09:00:00.000000Z" },
    { "id": 7, "tag": "sleep", "created_at": "2026-10-18T12:30:00.000000Z", "updated_at": "2026-10-18T12:30:00.000000Z" }
  ],
  "pagination": {
    "total": 2,
    "per_page": 40,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

An empty tag list answers `200` with `"data": []` either way.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"limit": "The limit must be an integer."}}` | `limit` is not a whole number |
| 422 | `{"errors": {"limit": "The limit must be at least 0."}}` | `limit` below 0 |
| 422 | `{"errors": {"limit": "The limit may not be greater than 100."}}` | `limit` over 100 |

---

## Reactions to an article

Each user has at most one reaction per article: `love`, `like`, `dislike` or `laughter`. Organization accounts cannot react: every reaction route answers them `403 {"message": "This action is unauthorized."}`.

The article must exist. Setting a reaction (`PUT`) also needs the article to be published, unless the caller is an admin. Reading and taking back a reaction work on any article, so a reader can still remove a reaction after the article is unpublished.

### GET /api/articles/{article}/reaction

The caller's reaction, to highlight the right button.

```http
GET /api/articles/57/reaction
Accept: application/json
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": { "interaction_type": "love" },
  "message": "Data Founded Successfully"
}
```

`interaction_type` is `null` when the caller has not reacted:

```json
{
  "data": { "interaction_type": null },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | Organization token |
| 422 | `{"errors": {"article_id": "The selected article id is invalid."}}` | No article with this id |

### PUT /api/articles/{article}/reaction

Set the caller's reaction, replacing any earlier one.

| Field | Type | Rules |
| --- | --- | --- |
| `interaction_type` | string | required, one of `love`, `like`, `dislike`, `laughter` |

```http
PUT /api/articles/57/reaction
Accept: application/json
Content-Type: application/json
Authorization: Bearer <token>

{ "interaction_type": "like" }
```

`201 Created` when this is the caller's first reaction to the article, `200 OK` when it replaced another type. The data is the article's [reaction counts](#the-reaction-counts-object) after the change; use it to update the counters without another request.

```json
{
  "data": {
    "id": 14,
    "loves": 8,
    "likes": 22,
    "dislikes": 1,
    "laughters": 3,
    "total_reactions": 34,
    "article_id": 57,
    "created_at": "2026-11-04T08:12:40.000000Z",
    "updated_at": "2026-12-23T10:41:05.000000Z",
    "totalReactions": 34
  },
  "message": "Data Founded Successfully"
}
```

The answer always holds every counter, 0 included, also when this is the very first reaction anyone gives the article.

| Status | Body | When |
| --- | --- | --- |
| 400 | `{"message": "User already reacted with the same type."}` | The caller already has this reaction. Nothing changes |
| 403 | `{"message": "This action is unauthorized."}` | Organization token |
| 422 | `{"errors": {"interaction_type": "The interaction type field is required."}}` | Missing type |
| 422 | `{"errors": {"interaction_type": "The selected interaction type is invalid."}}` | Unknown type |
| 422 | `{"errors": {"article_id": "The selected article id is invalid."}}` | No article with this id, or the article is a draft or archived and the caller is not an admin |

### DELETE /api/articles/{article}/reaction

Take the caller's reaction back. No body.

```http
DELETE /api/articles/57/reaction
Accept: application/json
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": "Interaction removed successfully.",
  "message": "Data Founded Successfully"
}
```

This answer does not carry the new counts. Lower the caller's counter and `total_reactions` by one in the frontend, or reload the article.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "User has not reacted to this article."}` | The caller has no reaction here |
| 403 | `{"message": "This action is unauthorized."}` | Organization token |
| 422 | `{"errors": {"article_id": "The selected article id is invalid."}}` | No article with this id |

---

## Comments

Comments need a signed-in account even to read. The article must be published, unless the caller is an admin. A failed article check answers `422 {"errors": {"article_id": "The selected article id is invalid."}}`.

### GET /api/articles/{article}/comments

The article's comments, 8 per page, in the `pagination` envelope. Any signed-in account can read them. Optional `page`. Empty: 404.

The list is flat: replies are in the same list as top-level comments, each with its `parent` comment. There is no fixed order (database order). Every comment is listed whatever its `status`.

```http
GET /api/articles/57/comments?page=1
Accept: application/json
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": [
    {
      "id": 301,
      "content": "مقال مفيد جدا، شكرا لكم",
      "likes_count": 4,
      "status": "approved",
      "user_id": 42,
      "parent_id": null,
      "article_id": 57,
      "created_at": "2026-12-20T17:05:00.000000Z",
      "updated_at": "2026-12-21T07:30:00.000000Z",
      "parent": null,
      "user": { "id": 42, "name": "Mariam Al Hinai", "image": null }
    },
    {
      "id": 305,
      "content": "I agree, the suhoor tips helped.",
      "likes_count": 0,
      "status": "approved",
      "user_id": 51,
      "parent_id": 301,
      "article_id": 57,
      "created_at": "2026-12-21T08:40:00.000000Z",
      "updated_at": "2026-12-21T08:40:00.000000Z",
      "parent": {
        "id": 301,
        "content": "مقال مفيد جدا، شكرا لكم",
        "likes_count": 4,
        "status": "approved",
        "user_id": 42,
        "parent_id": null,
        "article_id": 57,
        "created_at": "2026-12-20T17:05:00.000000Z",
        "updated_at": "2026-12-21T07:30:00.000000Z"
      },
      "user": { "id": 51, "name": "Salim Al Rawahi", "image": null }
    }
  ],
  "pagination": {
    "total": 2,
    "per_page": 8,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

The answer does not say whether the caller liked a comment. `status` is `approved`, `pending` or `rejected`; new comments are `approved`, and no route changes it. A comment's `updated_at` also changes when someone likes it or takes a like back, so it cannot tell you that a comment was edited.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"article_id": "The selected article id is invalid."}}` | No article with this id, or it is a draft or archived and the caller is not an admin |
| 404 | `{}` | The article has no comments |

### POST /api/articles/{article}/comments

Comment on an article, or reply to a comment. User accounts only.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `content` | string | required, max 500 | |
| `parent_id` | integer | optional, must be a comment of the same article | Send it to reply. The parent can itself be a reply |

```http
POST /api/articles/57/comments
Accept: application/json
Content-Type: application/json
Authorization: Bearer <token>

{ "content": "شكرا على النصائح", "parent_id": 301 }
```

201 Created: the new comment in the same shape as an item of the list, with `parent` and `user`:

```json
{
  "data": {
    "id": 312,
    "content": "شكرا على النصائح",
    "likes_count": 0,
    "status": "approved",
    "user_id": 42,
    "parent_id": 301,
    "article_id": 57,
    "created_at": "2026-12-23T10:52:11.000000Z",
    "updated_at": "2026-12-23T10:52:11.000000Z",
    "parent": {
      "id": 301,
      "content": "مقال مفيد جدا، شكرا لكم",
      "likes_count": 4,
      "status": "approved",
      "user_id": 42,
      "parent_id": null,
      "article_id": 57,
      "created_at": "2026-12-20T17:05:00.000000Z",
      "updated_at": "2026-12-21T07:30:00.000000Z"
    },
    "user": { "id": 42, "name": "Mariam Al Hinai", "image": null }
  },
  "message": "Data Founded Successfully"
}
```

Add the answer to the shown list as it is. `parent` is `null` for a top-level comment.

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | Organization token |
| 422 | `{"errors": {"content": "The content field is required."}}` | Empty comment |
| 422 | `{"errors": {"content": "The content may not be greater than 500 characters."}}` | Too long |
| 422 | `{"errors": {"parent_id": "The selected parent id is invalid."}}` | The parent is missing or belongs to another article |
| 422 | `{"errors": {"article_id": "The selected article id is invalid."}}` | Missing article, or not published and the caller is not an admin |

### PUT /api/comments/{comment}

Edit your own comment. Only the user who wrote it can edit it; an admin cannot edit someone else's. It works whatever the article's status.

| Field | Type | Rules |
| --- | --- | --- |
| `content` | string | required, max 500 |

```http
PUT /api/comments/312
Accept: application/json
Content-Type: application/json
Authorization: Bearer <token>

{ "content": "شكرا على النصائح، جربتها هذا الأسبوع" }
```

200 OK: the updated comment in the same shape as an item of the list, with `parent` and `user`:

```json
{
  "data": {
    "id": 312,
    "content": "شكرا على النصائح، جربتها هذا الأسبوع",
    "likes_count": 0,
    "status": "approved",
    "user_id": 42,
    "parent_id": 301,
    "article_id": 57,
    "created_at": "2026-12-23T10:52:11.000000Z",
    "updated_at": "2026-12-23T11:05:40.000000Z",
    "parent": {
      "id": 301,
      "content": "مقال مفيد جدا، شكرا لكم",
      "likes_count": 4,
      "status": "approved",
      "user_id": 42,
      "parent_id": null,
      "article_id": 57,
      "created_at": "2026-12-20T17:05:00.000000Z",
      "updated_at": "2026-12-21T07:30:00.000000Z"
    },
    "user": { "id": 42, "name": "Mariam Al Hinai", "image": null }
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 403 | `{"message": "This action is unauthorized."}` | Not the author, or an organization token |
| 404 | `{"message": "No query results for model [App\\Models\\ArticleComment] 999"}` | No comment with this id |
| 422 | `{"errors": {"content": "The content field is required."}}` | Empty comment |
| 422 | `{"errors": {"content": "The content may not be greater than 500 characters."}}` | Too long |

There is no route to delete a comment. This may change after the owner decides who may remove comments.

### POST /api/comments/{comment}/like and DELETE /api/comments/{comment}/like

Like a comment, or take the like back. No body. User accounts only. Each user can like a comment once; `likes_count` on the comment follows. A like needs the comment's article to be published, unless the caller is an admin. Taking a like back works on any article.

```http
POST /api/comments/301/like
Accept: application/json
Authorization: Bearer <token>
```

```http
DELETE /api/comments/301/like
Accept: application/json
Authorization: Bearer <token>
```

The `200` answers carry the message in both languages in `data`, whatever `Accept-Language` says. Pick `ar` or `en` yourself. The `400` and `404` answers carry `message` as one string in the language of `Accept-Language`.

200 OK, like:

```json
{
  "data": { "ar": "تم تسجيل إعجابك بالتعليق.", "en": "You have liked the comment." },
  "message": "Data Founded Successfully"
}
```

200 OK, unlike:

```json
{
  "data": { "ar": "تم إلغاء إعجابك بالتعليق.", "en": "You have unliked the comment." },
  "message": "Data Founded Successfully"
}
```

The answers do not carry the new `likes_count`: change it by one in the frontend.

| Status | Body | When |
| --- | --- | --- |
| 400 | `{"message": "You have already liked this comment."}` (`ar`: `لقد سجلت إعجابك بهذا التعليق من قبل.`) | Like twice |
| 400 | `{"message": "You have not liked this comment before."}` (`ar`: `لم تسجل إعجابك بهذا التعليق من قبل.`) | Unlike without a like |
| 403 | `{"message": "Only user accounts can like comments."}` | Organization token |
| 404 | `{"message": "This comment does not exist."}` (`ar`: `هذا التعليق غير موجود.`) | Like only: the comment's article is a draft or archived and the caller is not an admin |
| 404 | `{"message": "No query results for model [App\\Models\\ArticleComment] 999"}` | No comment with this id |

---

## Admin: articles

All admin routes are under `/api/dashboard/...`, need an admin token, and share the `admin` limit. A non-admin gets `403 {"message": "Access denied. Admins only."}` for every id, before the id is looked up.

To open one article (any status) in the dashboard, call the public [`GET /api/articles/{article}`](#get-apiarticlesarticle) with the admin's token. There is no dashboard route for one article.

### GET /api/dashboard/articles

Every article, whatever its status, newest first, 20 per page, in the `pagination` envelope.

| Query | Type | Rules | Notes |
| --- | --- | --- | --- |
| `category_id` | integer | optional, integer | |
| `author_id` | integer | optional, integer | |
| `status` | string | optional, `draft`, `published` or `archived` | |
| `from_date` | date | optional, date | On the creation date, inclusive, for example `2026-12-01`. Days are UTC days, so an article created in Oman between 00:00 and 04:00 counts under the day before |
| `to_date` | date | optional, date | Inclusive |
| `search` | string | optional, max 255 | Either title or either body, see [How search matches](#how-search-matches) |
| `page` | integer | optional | |

```http
GET /api/dashboard/articles?status=draft&from_date=2026-12-01&to_date=2026-12-31
Accept: application/json
Authorization: Bearer <token>
```

Each article has `author`, the whole `category`, `interactions` with `id`, `article_id`, `total_reactions` (and `totalReactions`), `comments_count` and `tags_count`. Empty: 404.

200 OK:

```json
{
  "data": [
    {
      "id": 61,
      "title_en": "Vaccines before winter",
      "title_ar": "التطعيمات قبل الشتاء",
      "content_en": "Ask your clinic which vaccines are due...",
      "content_ar": "اسأل عيادتك عن التطعيمات المستحقة...",
      "image": "https://api.example.com/images/articles/vaccines_67654a7b8c9d0.jpg",
      "status": "draft",
      "views": 0,
      "category_id": 3,
      "author_id": 42,
      "created_at": "2026-12-20T06:30:00.000000Z",
      "updated_at": "2026-12-20T06:30:00.000000Z",
      "comments_count": 0,
      "tags_count": 0,
      "author": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
      },
      "category": {
        "id": 3,
        "title_en": "Family health",
        "title_ar": "صحة الأسرة",
        "bg_color": "#E8F5E9",
        "icon_name": "heart-pulse",
        "image": "https://api.example.com/images/articleCategories/family_6769a20b4e1c2.png",
        "created_at": "2026-10-01T10:00:00.000000Z",
        "updated_at": "2026-10-01T10:00:00.000000Z"
      },
      "interactions": []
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

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"category_id": "The category id must be an integer."}}` | `category_id` or `author_id` is not a whole number. An id that does not exist gives the empty 404 |
| 422 | `{"errors": {"status": "The selected status is invalid."}}` | Unknown status |
| 422 | `{"errors": {"from_date": "The from date is not a valid date."}}` | Bad date |
| 404 | `{}` | Nothing matches |

### GET /api/dashboard/articles/search

Search every article, whatever its status, most viewed first, 20 per page.

| Query | Type | Rules |
| --- | --- | --- |
| `search_content` | string | required, min 2, max 255 |
| `page` | integer | optional |

Each article has `author`, `category` as `{"id", "title_en", "title_ar"}`, `interactions` with `id`, `article_id`, `total_reactions` (and `totalReactions`), `comments_count` and `tags_count`. The term matches as described in [How search matches](#how-search-matches). Empty: 404.

```http
GET /api/dashboard/articles/search?search_content=sleep&page=1
Accept: application/json
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": [
    {
      "id": 63,
      "title_en": "Sleep and screen time",
      "title_ar": "النوم ووقت الشاشات",
      "content_en": "Children who stop screens an hour before bed...",
      "content_ar": "الأطفال الذين يتوقفون عن الشاشات قبل النوم بساعة...",
      "image": "https://api.example.com/images/articles/sleep_676a0c1e9b2f7.jpg",
      "status": "published",
      "views": 12,
      "category_id": 3,
      "author_id": 42,
      "created_at": "2026-12-23T11:20:00.000000Z",
      "updated_at": "2026-12-23T15:02:33.000000Z",
      "comments_count": 2,
      "tags_count": 0,
      "author": {
        "id": 42,
        "name": "Mariam Al Hinai",
        "image": "https://api.example.com/images/users/mariam_6769a1f2c3b4d.jpg"
      },
      "category": { "id": 3, "title_en": "Family health", "title_ar": "صحة الأسرة" },
      "interactions": [
        { "id": 19, "article_id": 63, "total_reactions": 5, "totalReactions": 5 }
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

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"search_content": "The search content field is required."}}` | Missing term |
| 422 | `{"errors": {"search_content": "The search content must be at least 2 characters."}}` | One-character term |
| 404 | `{}` | No match |

### POST /api/dashboard/articles

Create an article. Send `multipart/form-data`, because the image is required.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title_en` | string | required, max 255 | |
| `title_ar` | string | required, max 255 | |
| `content_en` | string | required | |
| `content_ar` | string | required | |
| `image` | file | required, image, max 40960 KB (40 MB) | jpg, jpeg, png, gif, bmp or webp (Laravel's `image` rule; SVG is refused). The server may stop it far below 40 MB, see [Image size](#image-size-the-servers-own-limit) |
| `status` | string | optional, `draft`, `published` or `archived` | Defaults to `draft` |
| `category_id` | integer | required, must exist in `article_categories.id` | |
| `author_id` | integer | required, must exist in `users.id` | Usually the signed-in admin's id. Any user's id is accepted |

```http
POST /api/dashboard/articles
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Authorization: Bearer <token>

title_en=Sleep and screen time
title_ar=النوم ووقت الشاشات
content_en=Children who stop screens an hour before bed...
content_ar=الأطفال الذين يتوقفون عن الشاشات قبل النوم بساعة...
status=published
category_id=3
author_id=42
image=<file sleep.jpg>
```

201 Created: the whole article row, without relations:

```json
{
  "data": {
    "id": 63,
    "title_en": "Sleep and screen time",
    "title_ar": "النوم ووقت الشاشات",
    "content_en": "Children who stop screens an hour before bed...",
    "content_ar": "الأطفال الذين يتوقفون عن الشاشات قبل النوم بساعة...",
    "image": "https://api.example.com/images/articles/sleep_676a0c1e9b2f7.jpg",
    "status": "published",
    "views": 0,
    "category_id": 3,
    "author_id": 42,
    "created_at": "2026-12-23T11:20:00.000000Z",
    "updated_at": "2026-12-23T11:20:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

There is no field for tags: the API has no route that adds tags to an article.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"title_en": "The english title field is required."}}` | A required field is missing |
| 422 | `{"errors": {"image": "The image must be an image."}}` | The file is not one of the image types |
| 422 | `{"errors": {"image": "The image failed to upload."}}` | Over the server's own limit, see [Image size](#image-size-the-servers-own-limit) |
| 422 | `{"errors": {"status": "The selected status is invalid."}}` | Unknown or empty status |
| 422 | `{"errors": {"image": "The image may not be greater than 40960 kilobytes."}}` | Over 40 MB |
| 422 | `{"errors": {"category_id": "The selected category id is invalid."}}` | Unknown category |
| 422 | `{"errors": {"author_id": "The selected author id is invalid."}}` | Unknown user |

### PUT /api/dashboard/articles/{article}

Update an article. Every field is optional, with the same rules as create (`image` optional, image, max 40960 KB). Send only what changed. Do not send the `image` URL back: only a file is accepted. An article's image can be replaced but not removed.

- Without a new image, send JSON with `PUT`.
- With a new image, send `multipart/form-data` with `POST` and a `_method=PUT` field ([conventions.md](conventions.md#files)). The old image file is deleted.

```http
PUT /api/dashboard/articles/63
Accept: application/json
Content-Type: application/json
Authorization: Bearer <token>

{ "status": "archived" }
```

With a new image:

```http
POST /api/dashboard/articles/63
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Authorization: Bearer <token>

_method=PUT
title_en=Sleep and screen time
image=<file sleep-2.jpg>
```

200 OK: the whole updated article row, without relations. For the first request:

```json
{
  "data": {
    "id": 63,
    "title_en": "Sleep and screen time",
    "title_ar": "النوم ووقت الشاشات",
    "content_en": "Children who stop screens an hour before bed...",
    "content_ar": "الأطفال الذين يتوقفون عن الشاشات قبل النوم بساعة...",
    "image": "https://api.example.com/images/articles/sleep_676a0c1e9b2f7.jpg",
    "status": "archived",
    "views": 12,
    "category_id": 3,
    "author_id": 42,
    "created_at": "2026-12-23T11:20:00.000000Z",
    "updated_at": "2026-12-23T15:40:09.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

An `archived` or `draft` article leaves every public list at once and answers `404` on its public page. Its comments and reactions are kept.

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"status": "The selected status is invalid."}}` | Unknown or empty status |
| 422 | `{"errors": {"title_en": "The english title must be a string."}}` | A text field sent empty or as `null` |
| 422 | `{"errors": {"image": "The image must be a file."}}` | `image` sent as text, such as the old URL |
| 422 | `{"errors": {"category_id": "The selected category id is invalid."}}` | Unknown category. `author_id` answers the same way |
| 404 | `{"message": "No query results for model [App\\Models\\Article] 999"}` | No article with this id |

### DELETE /api/dashboard/articles/{article}

Delete an article. No body.

```http
DELETE /api/dashboard/articles/63
Accept: application/json
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": { "message": "Article deleted.", "title": "Sleep and screen time" },
  "message": "Data Founded Successfully"
}
```

Side effects: the database also deletes the article's comments, comment likes, reactions, reaction counts and tag links (foreign keys with cascade), and the image file is removed. Confirm with the admin first.

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\Article] 999"}` | No article with this id |

---

## Admin: article categories

The public lists are under [Categories and tags](#categories-and-tags). The admin routes below share the access rules of the admin article routes.

### GET /api/dashboard/article-categories/search

Search categories by Arabic or English title, 30 per page, in the `pagination` envelope and in no fixed order. See [How search matches](#how-search-matches).

| Query | Type | Rules |
| --- | --- | --- |
| `query` | string | required, max 255 |
| `page` | integer | optional |

```http
GET /api/dashboard/article-categories/search?query=nutrition
Accept: application/json
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": [
    {
      "id": 9,
      "title_en": "Nutrition",
      "title_ar": "التغذية",
      "bg_color": "#FFF3E0",
      "icon_name": "apple",
      "image": "https://api.example.com/images/articleCategories/nutrition_676a0d5f1a3c8.png",
      "created_at": "2026-12-23T11:30:00.000000Z",
      "updated_at": "2026-12-23T11:30:00.000000Z"
    }
  ],
  "pagination": {
    "total": 1,
    "per_page": 30,
    "current_page": 1,
    "last_page": 1,
    "next_page_url": null,
    "prev_page_url": null
  },
  "message": ""
}
```

No match answers `200` with `"data": []` (this list does not use the empty 404).

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"query": "The query field is required."}}` | Missing term |
| 422 | `{"errors": {"query": "The query may not be greater than 255 characters."}}` | Term too long |

### POST /api/dashboard/article-categories

Create a category. Send `multipart/form-data`.

| Field | Type | Rules | Notes |
| --- | --- | --- | --- |
| `title_en` | string | required, max 255 | |
| `title_ar` | string | required, max 255 | |
| `bg_color` | string | required, a hex colour of 3 or 6 digits with a leading `#` (`/^#(?:[0-9a-fA-F]{3}){1,2}$/`) | For example `#FFF3E0` or `#fff` |
| `icon_name` | string | required, max 255 | An icon name the frontend knows how to draw |
| `image` | file | required, image, jpg, jpeg, png or webp, max 5120 KB (5 MB) | The server may stop it below 5 MB, see [Image size](#image-size-the-servers-own-limit) |
| `is_active` | boolean | optional, boolean | Article categories have no such field: it is checked, then ignored, and not returned. Leave it out |

```http
POST /api/dashboard/article-categories
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Authorization: Bearer <token>

title_en=Nutrition
title_ar=التغذية
bg_color=#FFF3E0
icon_name=apple
image=<file nutrition.png>
```

201 Created:

```json
{
  "data": {
    "title_en": "Nutrition",
    "title_ar": "التغذية",
    "bg_color": "#FFF3E0",
    "icon_name": "apple",
    "image": "https://api.example.com/images/articleCategories/nutrition_676a0d5f1a3c8.png",
    "updated_at": "2026-12-23T11:30:00.000000Z",
    "created_at": "2026-12-23T11:30:00.000000Z",
    "id": 9
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"bg_color": "The bg color field is required."}}` | A required field is missing |
| 422 | `{"errors": {"bg_color": "The bg color format is invalid."}}` | Not a hex colour |
| 422 | `{"errors": {"image": "The image must be an image."}}` | Not an image, or an SVG |
| 422 | `{"errors": {"image": "The image must be a file of type: jpg, jpeg, png, webp."}}` | Another image type, such as gif |
| 422 | `{"errors": {"image": "The image may not be greater than 5120 kilobytes."}}` | Image over 5 MB |
| 422 | `{"errors": {"image": "The image failed to upload."}}` | Over the server's own limit, see [Image size](#image-size-the-servers-own-limit) |

### GET /api/dashboard/article-categories/{category}

One category, for the edit form.

```http
GET /api/dashboard/article-categories/9
Accept: application/json
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": {
    "id": 9,
    "title_en": "Nutrition",
    "title_ar": "التغذية",
    "bg_color": "#FFF3E0",
    "icon_name": "apple",
    "image": "https://api.example.com/images/articleCategories/nutrition_676a0d5f1a3c8.png",
    "created_at": "2026-12-23T11:30:00.000000Z",
    "updated_at": "2026-12-23T11:30:00.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 404 | `{"message": "No query results for model [App\\Models\\ArticleCategory] 999"}` | No category with this id |

### PUT /api/dashboard/article-categories/{category}

Update a category. Every field is optional. Send JSON with `PUT`, or with a new image `multipart/form-data` with `POST` and `_method=PUT`. The old image file is deleted when a new one is sent. Leave `image` out to keep it: the old URL is refused.

| Field | Type | Rules |
| --- | --- | --- |
| `title_en` | string | optional, max 255 |
| `title_ar` | string | optional, max 255 |
| `bg_color` | string | optional, a hex colour of 3 or 6 digits with a leading `#` (`/^#(?:[0-9a-fA-F]{3}){1,2}$/`) |
| `icon_name` | string | optional, max 255 |
| `image` | file | optional, image, jpg, jpeg, png or webp, max 5120 KB (5 MB) |

```http
PUT /api/dashboard/article-categories/9
Accept: application/json
Content-Type: application/json
Authorization: Bearer <token>

{ "title_en": "Nutrition and diet", "bg_color": "#FFE0B2" }
```

With a new image:

```http
POST /api/dashboard/article-categories/9
Accept: application/json
Content-Type: multipart/form-data; boundary=----form
Authorization: Bearer <token>

_method=PUT
image=<file nutrition-2.png>
```

200 OK: the whole updated [category object](#the-category-object). For the first request:

```json
{
  "data": {
    "id": 9,
    "title_en": "Nutrition and diet",
    "title_ar": "التغذية",
    "bg_color": "#FFE0B2",
    "icon_name": "apple",
    "image": "https://api.example.com/images/articleCategories/nutrition_676a0d5f1a3c8.png",
    "created_at": "2026-12-23T11:30:00.000000Z",
    "updated_at": "2026-12-23T12:05:18.000000Z"
  },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 422 | `{"errors": {"bg_color": "The bg color format is invalid."}}` | Not a hex colour, or empty |
| 422 | `{"errors": {"title_en": "The english title must be a string."}}` | A text field sent empty or as `null` |
| 422 | `{"errors": {"image": "The image must be an image."}}` | `image` is not an image file, or is the old URL. The other image errors are those of create |
| 404 | `{"message": "No query results for model [App\\Models\\ArticleCategory] 999"}` | No category with this id |

### DELETE /api/dashboard/article-categories/{category}

Delete a category. No body. Only an empty category can be deleted: move its articles to another category, or delete them, first. The image file is removed with it.

```http
DELETE /api/dashboard/article-categories/9
Accept: application/json
Authorization: Bearer <token>
```

200 OK:

```json
{
  "data": { "name": "Nutrition and diet" },
  "message": "Data Founded Successfully"
}
```

| Status | Body | When |
| --- | --- | --- |
| 409 | `{"message": "This category has articles. Move or delete them first."}` (`ar`: `يحتوي هذا القسم على مقالات. انقلها أو احذفها أولا.`) | The category still has articles, in any status. Nothing is deleted |
| 404 | `{"message": "No query results for model [App\\Models\\ArticleCategory] 999"}` | No category with this id |

The `409` message follows `Accept-Language`. Show it to the admin as it is, or disable the delete button while the category has articles.

---

## Frontend notes

- Treat a `404` with an empty body from a list route as "nothing here yet". `/api/articles/random`, `/api/tags` and `/api/dashboard/article-categories/search` answer `200` with an empty list instead. The empty `404` may change after the owner decides.
- Do not follow `next_page_url` from a filtered or searched list: it drops the filters. Send your own query plus `page`.
- Do not build an "edited" label or a "last updated" date from `updated_at`: a counted view changes an article's, and a like changes a comment's.
- Shrink images below 2 MB before an upload, until the server's PHP limit is raised.
- Content is bilingual. Pick `title_ar`/`content_ar` or `title_en`/`content_en` by the site language; `Accept-Language` does not change these fields. A comment like or unlike that went through answers in both languages in one answer; its `400` and `404` errors, and the category delete `409`, answer one string in the request's language.
- `content_en` and `content_ar` are stored as the admin typed them. If the editor saves HTML, sanitize it before rendering.
- Send the Bearer token on the public article routes when the person is signed in. It counts their view per account, and it lets an admin see drafts and archived articles on `/api/articles/status/{status}` and `/api/articles/{article}`.
- Read reaction totals from `total_reactions`, not `totalReactions`. After `PUT .../reaction`, replace the counters with the answer (every counter is present); after `DELETE .../reaction`, lower them yourself.
- Comments need a signed-in account even to read. For a guest, show a sign-in prompt in place of the comment list.
- Organization accounts can read comments but cannot comment, like comments or react. Hide those buttons when the sign-in `type` is `organization`.
- The comment list is flat. Build the reply tree in the frontend from `parent_id`, and note that a reply and its parent can land on different pages.
- New comments and edits both allow 500 characters. Cap the comment box at 500.
- A new or edited comment comes back in the list's shape, with `user` and `parent`: put it in the list as it is.
- Reactions and comment likes are refused on drafts and archived articles for non-admins. Taking one back always works.
- The API has no routes to delete or moderate comments, to manage tags, or to attach tags to an article. This may change after the owner decides who may remove comments and manage tags.
- The old URLs `/api/top-ten-articles`, `/api/last-three-articles`, `/api/random-articles`, `/api/articles-by-tag`, `/api/articles-by-status/{status}`, `/api/all-article-categories`, `/api/all-public-article-categories`, `/api/check-user-interaction`, `/api/add-article-interaction`, `/api/article-comments`, `/api/add-comment`, `/api/add-article-category`, `/api/article-category/{category}`, `/api/update-article-category/{category}`, `/api/delete-article-category/{category}`, `/api/article-categories/search` (POST), `/api/articles` (GET), `/api/add-article`, `/api/update-article/{article}` and `/api/delete-article/{article}` are deprecated aliases. Do not call them.

## Checklist for the frontend agent

- [ ] Blog home: `/api/articles/top`, `/api/articles/latest`, `/api/article-categories/public`, `/api/tags?limit=N`, each with an empty state for `404`
- [ ] Blog list page: `/api/articles/status/published` with `query`, `category` and `page`, keeping filters in the URL
- [ ] Search page: `/api/articles/search` with a minimum of 2 characters, showing the 422 message
- [ ] Tag page: `/api/articles/by-tag` reading `data.articles` and `data.pagination`
- [ ] Article page: `/api/articles/{article}` with the token when signed in, a not-found state, and "more to read" from `/api/articles/random`
- [ ] Reaction bar: reads `/reaction`, sets with `PUT` (handles 200, 201 and 400), removes with `DELETE`, updates counts; hidden or disabled for guests and organizations
- [ ] Comments: list with paging and replies built from `parent_id`, add and reply (500 characters) and put the answer in the list, edit own comment (500 characters), like and unlike with local `likes_count` changes, showing the `400` and `404` `message` string
- [ ] Dashboard articles table: `/api/dashboard/articles` with every filter, plus `/api/dashboard/articles/search`
- [ ] Article form: create as multipart with a required image; edit as JSON, or multipart with `_method=PUT` when the image changes; show `errors[field]` strings
- [ ] Article delete with a confirmation that names what is removed with it
- [ ] Dashboard categories: list, search, create (multipart, hex colour, jpg/jpeg/png/webp image up to 5 MB), edit, delete with the `409` message when the category still has articles
