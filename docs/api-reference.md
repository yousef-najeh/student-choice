# Student Choice (NextStep) — API Reference

Every endpoint below is real. The examples were written from the code and live captures, some from before the catalog came from `database/majors.xlsx`, so treat ids, names and counts as illustrative. Large arrays are trimmed with a `// … N more` note for readability; the real response isn't truncated.

**Base URL:** `http://localhost:8000/api` (local dev via `php -S localhost:8000 -t public public/index.php`)
**Auth:** bearer tokens (`<id>|<plaintext>`, the same format Laravel Sanctum used, so older tokens still work). After `/login` or `/register`, send `Authorization: Bearer <token>` on every subsequent request.
**JSON everywhere:** every `/api/*` route, errors included, answers with JSON whatever the `Accept` header says (the frontend still sends `Accept: application/json`). Request bodies can be JSON (`Content-Type: application/json`) or form-encoded; string fields are trimmed and empty strings are treated as `null`. `PATCH` is accepted anywhere `PUT` is.

**Pagination:** every paginated endpoint honors `?page=` (default 1) and `?per_page=` (default 20, max 1000). Lists that use a resource class (`/scholarships`, `/admin/majors`, `/admin/scholarships`, `/admin/students`) return `{ "data": [...], "links": {...}, "meta": { "current_page", "last_page", "per_page", "total", ... } }`; the plain-row lists (`/support-tickets`, `/admin/institutions`, `/admin/faculties`, `/admin/campuses`, `/admin/support-tickets`) return the flat shape `{ "current_page": 1, "data": [...], "last_page": ..., "per_page": 20, "total": ..., ... }`. The public catalog (`/majors`, `/universities`), `/assessments` and the lookup lists are **not** paginated.

**Not under `/api`:** `GET /js/data.js` is the same catalog as `/majors` and `/universities`, generated as the JavaScript file NextStep's pages load (`const MAJORS = [...]`, `UNIVERSITIES`, `STREAMS`, `CITIES`, `DESIRES`, `SKILLS`, the transport data `VILLAGES`, `CITY_ROUTES`, `IN_CITY_FARE`, plus helper functions). Public, `Content-Type: application/javascript`, `Cache-Control: no-cache`. See `docs/technical-flows.md` §3.

## Error responses

These shapes apply across every endpoint below, so they're documented once instead of repeated.

**422 — validation failed** (missing/invalid fields)
```json
{
  "message": "The name field is required. (and 2 more errors)",
  "errors": {
    "name": ["The name field is required."],
    "email": ["The email field is required."],
    "password": ["The password field is required."]
  }
}
```

The same `422` shape (with a single `errors.email` entry) is used for wrong login credentials. A write that would break a unique key or foreign key in the database (e.g. a second campus for the same institution + city) is also a `422`, without `errors`:
```json
{ "message": "This conflicts with an existing record (it may be a duplicate)." }
```

**401 — no/invalid/expired token**
```json
{ "message": "Unauthenticated." }
```

**403 — authenticated, but not allowed** (e.g. a student hitting an `/admin/*` route)
```json
{ "message": "This action is restricted to administrators." }
```
A banned account gets `403` with the ban reason, both from `/login` and from any authenticated request:
```json
{ "message": "Your account has been banned.", "reason": "Spamming support tickets." }
```

**404 — record doesn't exist**
```json
{ "message": "Major not found." }
```
(Other tables say `"Not found."`, the admin student endpoints `"Student not found."`. An unknown `/api/...` path gives `{ "message": "The route /api/... could not be found." }`, and a known path with the wrong HTTP method gives `405`.)

**500 — unexpected server error**: `{ "message": "Server Error" }`. With `APP_DEBUG=true` in `.env` the body also carries the exception class, message, file and line — don't ship `APP_DEBUG=true` to production.

---

## Auth

### `POST /register`
Public. Creates a student account + an empty profile row, returns a token.

Request body:
```json
{ "name": "Docs Example", "email": "docs-example@student-choice.test", "password": "password123", "password_confirmation": "password123" }
```

Response `201`:
```json
{
  "user": {
    "id": 3,
    "name": "Docs Example",
    "email": "docs-example@student-choice.test",
    "role": "student",
    "is_banned": false,
    "banned_reason": null,
    "created_at": "2026-10-13T14:38:31.000000Z",
    "profile": { "scholarships": [] }
  },
  "token": "3|i9mX...redacted"
}
```

### `POST /login`
Public. Wrong email/password → `422`; returns `403` instead of a token if the account is banned (see Error responses).

Request body: `{ "email": "...", "password": "..." }` → same response shape as `/register` (`200`).

### `POST /logout`
Auth required. Revokes the current token.
Response `200`: `{ "message": "Logged out." }`

### `GET /user`
Auth required. Returns the current user, same shape as `/register`'s `user` object — this is `UserResource` (`src/Resources/UserResource.php`), reused everywhere a user is serialized. The `profile` contains the student's saved test results and `scholarships`; admin accounts have no profile, so their `profile` key is left out entirely.

```json
{
  "data": {
    "id": 2, "name": "Demo Student", "email": "student@student-choice.test",
    "role": "student", "is_banned": false, "banned_reason": null,
    "created_at": "2026-09-29T22:28:23.000000Z",
    "profile": {
      "desires_result": { "care": 0, "teach": 8, "build": 25, "digital": 100, "discover": 67, "create": 50, "trade": 0, "justice": 0, "words": 17, "nature": 0 },
      "skills_result": ["analysis", "math", "creativity"],
      "skills_percents": { "analysis": 75, "math": 63, "comm": 13, "creativity": 50, "leadership": 25, "languages": 13, "hands": 38, "empathy": 0 },
      "scholarships": [{ "id": 1, "name": "أبناء العاملين بالتعليم العالي 100%", "discount_percentage": 100 }]
    }
  }
}
```
`desires_result`, `skills_result` (the top three skills) and `skills_percents` (every skill's percentage) are the student's latest optional test results, `null` until taken.

### `PUT /user/test-results`
Auth required, students only (an admin gets `403`). Saves the result of the desires and hobbies test and/or the skills test to the student's profile so the guidance test can reuse it. Only the keys sent are changed; `null` clears that result.
```json
{ "desires": { "digital": 100, "discover": 67, "create": 50 }, "skills": { "top": ["analysis", "math", "creativity"], "percents": { "analysis": 75, "math": 63, "creativity": 50 } } }
```
- `desires`: `{type: percent}`. Unknown types are dropped and percentages are rounded and clamped to 0–100 (types: `care`, `teach`, `build`, `digital`, `discover`, `create`, `trade`, `justice`, `words`, `nature`).
- `skills`: `{top, percents}`, the top skill codes and a percentage per skill code from `config/nextstep.php`; unknown codes are dropped and percentages clamped to 0–100. A plain list of codes is also accepted and stored as `top` with no percentages.

Response `200`: `{ "data": { ... } }`, the user in the same shape as `GET /user`.
`scholarships` is only ever set by an admin (see "Admin — students" below). There's no endpoint for a student to edit their own account.

---

## Saved results (guidance test)

The guidance test is scored in the browser (`scoreMajor` in `public/js/app.js`, see `docs/technical-flows.md` §4). These endpoints only store and return what the page computed. All three need auth and only ever see the caller's own rows.

### `GET /assessments`
The current user's saved results, newest first, unpaginated.
```json
{
  "data": [
    {
      "id": 7,
      "created_at": "2026-10-29T12:00:00.000000Z",
      "answers": {
        "name": "سارة", "city": "نابلس", "village": "حوارة", "stream": "scientific", "canMove": true, "gpa": 96.5,
        "desires": { "care": 92, "discover": 58, "teach": 25 }, "skills": ["analysis", "empathy"], "finance": "medium"
      },
      "results": [
        {
          "major_id": 1, "name": "الطب البشري", "icon": "🩺", "category": "صحة", "score": 96,
          "reasons": ["معدلك ضمن النطاق التقريبي المطلوب", "يتوافق مع فرع توجيهيك", "يقترب من اهتماماتك المحددة"]
        }
        // … 5 more (the page saves its top 6)
      ]
    }
  ]
}
```

### `POST /assessments`
Request body — the answers and the ranked majors, as `assess.js` sends them:
```json
{
  "answers": {
    "name": "سارة", "city": "نابلس", "village": "حوارة", "stream": "scientific", "canMove": true, "gpa": "96.5",
    "desires": { "care": 92, "discover": 58, "teach": 25 }, "skills": ["analysis", "empathy"], "finance": "medium"
  },
  "results": [
    { "major_id": 1, "score": 96, "reasons": ["معدلك ضمن النطاق التقريبي المطلوب", "..."] }
  ]
}
```
- `answers` and `results` are required arrays; `results` has at most 30 entries.
- `answers` is reduced to the keys above: text fields trimmed and capped at 500 characters, `canMove` a boolean, `gpa` a number clamped to 0–100 (or `null` if it isn't numeric), `desires` the desires test's `{type: percent}` (known types only, 0–100; `null` if the test was skipped), `skills` a list of strings, `finance` one of `low`/`medium`/`high` (anything else becomes `medium`). Unknown keys are dropped. `village` is the student's village around `city`, or `""` when they live in the city itself; it's stored as text and not checked against the villages table.
- each result's `major_id` must be an existing major, otherwise `422` with `errors["results.N"] = ["The selected major is invalid."]`. The server adds the major's current `name`, `icon` and `category` (so the saved result still reads right if the major is renamed or deleted later), clamps `score` to an integer 0–100, and keeps at most 10 `reasons` (each up to 500 characters).

Response `201`: `{ "data": { ... } }`, the stored row in the same shape as one entry of `GET /assessments`.

### `DELETE /assessments/{id}`
`204` no body. An id that doesn't exist or belongs to someone else → `404` (`"Not found."`).

---

## Catalog & scholarships (public browsing)

`/majors` and `/universities` return NextStep's `MAJORS` / `UNIVERSITIES` shapes (the same arrays as in `/js/data.js`), built by `src/Catalog/NextStepCatalog.php`. Missing values get neutral defaults, because NextStep's frontend expects every field: icon `🎓`, category `أخرى`, cost `medium`, `minGpa` `0`, `""` for text.

### `GET /majors`
Public. Every major, ordered by id, as a **plain array** (no `data` wrapper, no pagination).

```json
[
  {
    "id": 1,
    "name": "الطب البشري",
    "category": "صحة",
    "icon": "🩺",
    "duration": "6 سنوات + امتياز",
    "minGpa": 95,
    "cost": "high",
    "streams": ["scientific"],
    "desires": ["care", "discover"],
    "skills": ["analysis", "empathy", "math"],
    "universities": [2, 3, 5, 10, 11],
    "careers": ["طبيب عام", "تخصص طبي", "بحث طبي"],
    "summary": "مسار تنافسي يتطلب معدلاً مرتفعاً جداً وقدرة على الالتزام الطويل والعمل الإنساني."
  }
  // … 26 more
]
```
- `category` is the major's field of study; `duration` is `study_duration_text`; `minGpa` is `min_gpa_to_apply`; `cost` is `cost_level` (`low`/`medium`/`high`).
- `streams` are tawjihi branch ids as in `STREAMS`: the branch's `code` (`"scientific"`), or its row id as a string for a branch that has no code. A major with no recorded branches lists **every** stream (it's open to all).
- `desires` / `skills` are codes from `config/nextstep.php` (`DESIRES` / `SKILLS` in data.js). `desires` are the desire types the major is matched on against the student's desires test.
- `universities` are institution ids (the ids in `GET /universities`) of the major's offerings.
- `offerings` holds the per-university details where the catalog has them: `{university, price, currency, hours, admissionAverage, link}`, with `price` per credit hour in `currency` (`"JOD"` or `"ILS"`). Scholarships aren't here; they belong to *students*.

### `GET /stats`
Public. How many universities and colleges, and majors, the catalog has; the home page shows them.
```json
{ "universities": 33, "majors": 642 }
```

### `GET /majors/{id}`
Public. One major in the same shape, **not** wrapped in `data`. Unknown id → `404` (`"Major not found."`).

### `GET /universities`
Public. Every institution, ordered by id, as a plain array:
```json
[
  {
    "id": 2,
    "name": "جامعة النجاح الوطنية",
    "city": "نابلس",
    "region": "westbank",
    "founded": 1977,
    "type": "عامة",
    "website": "https://www.najah.edu",
    "summary": "أكبر جامعة في الضفة الغربية، وتضم كليات طبية وهندسية وإنسانية واسعة.",
    "strengths": ["طب", "صيدلة", "هندسة", "علوم"]
  }
  // … 11 more
]
```
`region` is the institution's `area` (`westbank`, `gaza`, or `null`); `city` is its `city_id`'s name (`""` if none); `founded` may be `null`; `type`, `website` and `summary` are `""` when empty.

### `GET /scholarships`
Public, paginated (resource shape). This is just the catalog of scholarship *types* (e.g. "children of a martyr — 100%") — who actually holds one is private, only visible via the admin endpoints below.
```json
{
  "data": [
    {
      "id": 1, "name": "أبناء العاملين بالتعليم العالي 100%",
      "description": "أبناء العاملين بالتعليم العالي 100%",
      "discount_percentage": 100, "eligibility_notes": null
    }
  ],
  "links": { ... },
  "meta": { "total": 12, ... }
}
```

### `GET /scholarships/{id}`
Public. One scholarship in the same shape as above, wrapped as `{ "data": { ... } }`.

---

## Lookup dropdowns (public)

All five return the **full unpaginated list**, ordered by name (small tables, meant for populating `<select>`s) — no `data`/`meta` wrapper, just a plain array of `{ id, name }`.

`GET /regions`
```json
[{ "id": 1, "name": "الضفة الغربية" }, { "id": 2, "name": "قطاع غزة" }]
```

`GET /cities` — includes the parent region:
```json
[
  { "id": 11, "region_id": 1, "name": "أريحا", "region": { "id": 1, "name": "الضفة الغربية" } },
  { "id": 2, "region_id": 1, "name": "القدس", "region": { "id": 1, "name": "الضفة الغربية" } }
  // … 10 more
]
```

`GET /degree-levels` — empty on a fresh database; the Excel import adds them:
```json
[{ "id": 1, "name": "بكالوريوس" }, { "id": 2, "name": "دبلوم متوسط" }]
```

`GET /fields-of-study` — NextStep's major categories (and the import's fields of study), e.g.:
```json
[{ "id": 4, "name": "أعمال" }, { "id": 2, "name": "تكنولوجيا" }, { "id": 1, "name": "صحة" }]
// … 9 more
```

`GET /tawjihi-branches` — the branch's `code` (NextStep's stream id) isn't included here; it's what `STREAMS` and a major's `streams` use:
```json
[{ "id": 2, "name": "أدبي" }, { "id": 5, "name": "تجاري" }, { "id": 1, "name": "علمي" }]
```

---

## Support tickets (student)

### `GET /support-tickets`
Auth required. Returns only the current user's tickets, newest first, paginated (flat paginator shape — see Pagination above).
```json
{
  "current_page": 1,
  "data": [
    {
      "id": 1, "user_id": 2, "subject": "Question about scholarships",
      "message": "Can I combine two scholarships for the same major?",
      "admin_reply": "No, only one scholarship can be applied per major. Pick whichever gives the larger discount.",
      "status": "answered",
      "created_at": "2026-10-13T14:38:32.000000Z", "updated_at": "2026-10-13T14:39:00.000000Z"
    }
  ],
  "last_page": 1, "per_page": 20, "total": 1, ...
}
```

### `POST /support-tickets`
Auth required. `{ "subject": "...", "message": "..." }` (subject max 255, message max 5000 characters) → `201`, returns the created ticket (same shape as above, `admin_reply: null`, `status: "open"`).

---

## Feedback

One feedback per student: 1–5 stars and a text of 3–500 characters. It's public right away: the home page shows the best-rated.

### `GET /feedback`
Public. What the home page shows: feedback with 4 or 5 stars that an admin hasn't hidden (and whose student isn't banned), highest rating first, then newest, at most 6. Only the student's **first name** is returned, never the full name or email.
```json
[ { "name": "ليان", "rating": 5, "message": "ساعدني الموقع أختار تخصصي", "date": "2026-12-09T17:13:33.000000Z" } ]
```

### `GET /feedback/mine`
Auth required. `{ "feedback": { "id", "rating", "message", "is_hidden", "created_at", "updated_at" } }`, or `{ "feedback": null }` if the student hasn't sent any.

### `PUT /feedback/mine`
Auth required, students only (`403` for admins). `{ "rating": 1-5, "message": "..." }` creates or replaces the student's feedback; returns the same shape as above. Editing doesn't undo an admin's "hidden".

### `DELETE /feedback/mine`
Auth required. Deletes the student's feedback → `{ "feedback": null }`.

### `GET /admin/feedback` · `PUT /admin/feedback/{id}` · `DELETE /admin/feedback/{id}`
Admin. The list is every feedback, newest first, paginated (flat shape), each with `user: { id, name, email }`. `PUT` takes `{ "is_hidden": 1 }` to hide it from the home page or `{ "is_hidden": 0 }` to show it again. `DELETE` → `204`.

---

## Chat assistant (student)

### `POST /chat`
Auth required. The browser keeps the conversation and sends it all each time; the server forwards it to Google Gemini or Anthropic Claude, whichever has a key (`config/chat.php`; Gemini if both), and stores nothing but a per-day message count. With every message it also sends the public catalog, read fresh from the database (`src/Catalog/ChatCatalog.php`): universities, majors and where they're offered, scholarships, and the transport fares already worked out per village/city. Nothing about users (accounts, profiles, test results) is ever sent.
```json
{ "messages": [
  { "role": "user", "content": "ما الفرق بين هندسة الحاسوب وعلم الحاسوب؟" },
  { "role": "assistant", "content": "..." },
  { "role": "user", "content": "وأيهما أسهل في إيجاد عمل؟" }
] }
```
Turns alternate, starting and ending with `user`. Only the last 20 are used (a leading `assistant` turn left by the cut is dropped). A question can be up to 2000 characters, an earlier reply up to 8000. → `200 { "reply": "..." }`.

Errors (all `{ "message": "..." }`, in Arabic for the chat panel): `422` the conversation isn't in that shape or a message is too long; `429` the student reached `CHAT_DAILY_LIMIT` for today (UTC); `503` neither `GEMINI_API_KEY` nor `ANTHROPIC_API_KEY` is set, or the AI is busy (an overloaded model is retried once first); `502` the AI couldn't be reached or returned an error. With `APP_DEBUG=true`, `502`/`503` messages end with the AI service's own error, e.g. `(HTTP 503 UNAVAILABLE: This model is currently experiencing high demand. ...)`.

---

## Admin — institutions / faculties / campuses

All behind the `authenticate` + `notBanned` + `admin` middleware (`403` otherwise). `GET` (list), `POST`, `PUT /{id}` and `DELETE /{id}` on each, plus `GET /admin/institutions/{id}` — there's no single-record `GET` for faculties or campuses (`405`). These three have no resource class, so `store`/`update` return the table row (`PUT` accepts partial bodies), and the paginated `index` (flat paginator shape) / `show` return it with related rows attached: institutions with `campuses` (each with `city` and its `region`) and `faculties`; faculties with `institution`; campuses with `institution` and `city` (with `region`).

### `GET/POST/PUT/DELETE /admin/institutions`
`POST` body (only `name` is required on `POST`; everything is optional on `PUT`):
```json
{
  "name": "ZZ Docs Test University", "institution_type": "خاصة", "official_website": "https://example.edu",
  "area": "westbank", "city_id": 3, "founded": 1990,
  "summary": "Example university for the docs.", "strengths": ["هندسة", "تكنولوجيا"]
}
```
`official_website` max 255 characters; `area` is `westbank` or `gaza` (the universities page filter); `city_id` must exist in `cities`; `founded` is an integer 1800–2100; `summary` max 2000 characters; `strengths` is a list of strings (each max 255), stored as JSON — send it to replace the list, omit it to leave it unchanged.

`POST` response `201` (the row; `strengths` decoded to a list, `slug` is only set for NextStep's seeded universities):
```json
{
  "id": 13, "slug": null, "name": "ZZ Docs Test University", "institution_type": "خاصة",
  "official_website": "https://example.edu", "area": "westbank", "city_id": 3, "founded": 1990,
  "summary": "Example university for the docs.", "strengths": ["هندسة", "تكنولوجيا"],
  "created_at": "...", "updated_at": "..."
}
```
`DELETE` → `204` no body. Deleting an institution cascades to its campuses, faculties and offerings (the foreign keys in `database/schema.sql` are `ON DELETE CASCADE`); the majors themselves stay, just no longer taught there.

### `GET/POST/PUT/DELETE /admin/faculties`
`POST` body: `{ "institution_id": 2, "name": "..." }` → plain-row shape. A second faculty with the same name at the same institution → `422` (conflict). Deleting a faculty clears it from any offering that referenced it.

### `GET/POST/PUT/DELETE /admin/campuses`
`POST` body: `{ "institution_id": 2, "city_id": 1, "name": null }` (name optional — a branch label). An institution can have only one campus per city; a duplicate → `422` (conflict).
```json
{ "id": 6, "institution_id": 2, "city_id": 1, "name": null, "created_at": "...", "updated_at": "..." }
```
Campuses are informational: the catalog and the matching use the institution's own `city_id`, not its campuses.

---

## Admin — transport (villages & city fares)

The data behind the transport estimate (`docs/technical-flows.md` §9). Both are plain paginated lists (`GET`, `POST`, `PUT /{id}`, `DELETE /{id}`); all fares are one way, in shekels.

### `GET/POST/PUT/DELETE /admin/villages`
`POST` body: `{ "city_id": 7, "name": "حوارة", "distance": "medium", "custom_price": null }`.
- `distance` is `close`, `medium` or `far` (5 / 7 / 10, from `config/nextstep.php`).
- `custom_price` is optional: a number overrides the distance level's price, `null` goes back to it.
- a village name is unique within its city; a duplicate → `422` on `name`.
```json
{
  "id": 12, "city_id": 7, "name": "حوارة", "distance": "medium", "custom_price": null,
  "price": 7,
  "city": { "id": 7, "region_id": 1, "name": "نابلس", "region": { "id": 1, "name": "الضفة الغربية" } },
  "created_at": "...", "updated_at": "..."
}
```
`price` is read-only: the fare actually used (the custom price, or the distance level's).

### `GET/POST/PUT/DELETE /admin/city-routes`
`POST` body: `{ "city_a_id": 7, "city_b_id": 1, "price": 8 }`. A fare applies in both directions, so each pair of cities exists once: it's saved with the smaller city id as `city_a_id`, whichever order it was sent in.
- the same city twice → `422` on `city_b_id` (`"Choose two different cities."`);
- a pair that already has a fare, in either order → `422` on `city_b_id`.
```json
{
  "id": 1, "city_a_id": 1, "city_b_id": 7, "price": 8,
  "city_a": { "id": 1, "name": "طولكرم" }, "city_b": { "id": 7, "name": "نابلس" },
  "created_at": "...", "updated_at": "..."
}
```
Deleting a city (lookup CRUD) deletes its villages and fares.

---

## Admin — majors & scholarships

These two use `MajorResource`/`ScholarshipResource` (wrapped in `{"data": ...}`; lists in the paginated resource shape). `GET` (list), `POST`, `PUT /{id}` and `DELETE /{id}` only — read a single major through the public `GET /majors/{id}` (NextStep shape) and a single scholarship through `GET /scholarships/{id}`.

### `GET/POST/PUT/DELETE /admin/majors`
`POST` body — a major is the subject itself; the universities that teach it are a list of institution ids:
```json
{
  "name": "ZZ Docs Test Major", "field_of_study_id": 1, "degree_level_id": null,
  "icon": "🧪", "summary": "Example major for the docs.", "study_duration_text": "4 سنوات",
  "min_gpa_to_apply": 70, "cost_level": "medium",
  "careers": ["مختبرات", "بحث علمي"], "desires": ["discover", "care"], "skills": ["analysis"],
  "tawjihi_branch_ids": [1], "institution_ids": [2, 3]
}
```
- `name` is required on `POST` (max 255); everything is optional on `PUT`, which accepts partial bodies.
- `field_of_study_id` (the NextStep category) and `degree_level_id` must exist or be `null`; `icon` max 16 characters; `summary` max 2000; `study_duration_text` max 255; `min_gpa_to_apply` 0–100; `cost_level` one of `low`, `medium`, `high`.
- `careers` is a list of strings (max 255 each). `desires` and `skills` are lists of codes, and each must be one of the ids in `config/nextstep.php` (`care`, `build`, `digital`, ... / `analysis`, `math`, `comm`, ...). The older `interests` list is still accepted and returned, but nothing uses it. Each list replaces the stored one; omit it to leave it unchanged.
- `tawjihi_branch_ids` / `institution_ids` each replace that whole set — omit a key entirely to leave it untouched; send `[]` to clear it. An empty `tawjihi_branch_ids` means "open to all branches". For `institution_ids`, offerings that stay keep their details (price, credit hours, ...), new ones start empty, and removed ones are deleted with their details.

Response `201` (`200` for `PUT`) is the full `MajorResource` shape — every editable field plus the offerings:
```json
{
  "data": {
    "id": 1,
    "name": "الطب البشري",
    "field_of_study_id": 1, "field_of_study": "صحة",
    "degree_level_id": null, "degree_level": null,
    "icon": "🩺",
    "summary": "مسار تنافسي يتطلب معدلاً مرتفعاً جداً وقدرة على الالتزام الطويل والعمل الإنساني.",
    "study_duration_text": "6 سنوات + امتياز",
    "min_gpa_to_apply": 95,
    "cost_level": "high",
    "careers": ["طبيب عام", "تخصص طبي", "بحث طبي"],
    "interests": ["medicine", "science"],
    "desires": ["care", "discover"],
    "skills": ["analysis", "empathy", "math"],
    "tawjihi_branch_ids": [1], "tawjihi_branches": ["علمي"],
    "offerings": [
      {
        "institution_id": 2, "institution": "جامعة النجاح الوطنية", "faculty": null,
        "credit_hour_price": 160, "price_currency": "JOD", "credit_hours": 211, "admission_average": 95.3, "admission_link": "https://…"
      }
      // … 4 more
    ]
  }
}
```
The offering details (`faculty`, `credit_hour_price`, `price_currency` (`JOD` or `ILS`), `credit_hours`, `admission_average`, `admission_link`) are read-only here; they're filled by `php bin/import-catalog.php`. `DELETE` → `204`, and removes the major's offerings and branch links; saved assessments that mention it keep their stored name.

### `GET/POST/PUT/DELETE /admin/scholarships`
This manages the scholarship *catalog* only (name/description/discount/eligibility notes) — assigning one to a student happens on the student endpoints below, not here.

`POST` body: `{ "name": "...", "discount_percentage": 50, "description": "...", "eligibility_notes": null }` (`name` required on `POST`, max 255; `discount_percentage` 0–100)
Response `201`:
```json
{ "data": { "id": 13, "name": "ZZ Docs Test Scholarship", "description": "Example scholarship for docs.", "discount_percentage": 50, "eligibility_notes": null } }
```

`GET /admin/scholarships` additionally includes who holds each one (`students[].id` is the user id) (the public `GET /scholarships` deliberately does not, since that's private):
```json
{ "id": 1, "name": "أبناء العاملين بالتعليم العالي 100%", "description": "أبناء العاملين بالتعليم العالي 100%", "discount_percentage": 100, "eligibility_notes": null, "students": [{ "id": 2, "name": "Demo Student" }] }
```

---

## Admin — lookup CRUD

Same five tables as the public dropdowns, write-only here (`index` isn't duplicated under `/admin` — use the public `GET` endpoints above to read). All five are registered in one loop with an explicit `{id}`, so one shared controller method works for all of them — see `docs/technical-flows.md` §7.

`POST /admin/regions`, `/admin/cities`, `/admin/degree-levels`, `/admin/fields-of-study`, `/admin/tawjihi-branches`
Body: `{ "name": "..." }` (`cities` additionally requires `region_id`). Names must be unique (for cities, unique within the region) → `422` "The name has already been taken." otherwise. Only `name` can be set: a tawjihi branch created here has no `code`, so the catalog uses its row id (as a string) as its stream id.

Response `201` (region example):
```json
{ "id": 3, "name": "ZZ Docs Test Region", "created_at": "...", "updated_at": "..." }
```

`PUT /admin/{table}/{id}` → `200`, same shape:
```json
{ "id": 3, "name": "ZZ Docs Test Region (renamed)", "created_at": "...", "updated_at": "..." }
```

`DELETE /admin/{table}/{id}` → `204` no body.

---

## Admin — students

`{id}` is a `users.id`, so every method here guards that the target's `role === 'student'` (returns `404` "Student not found." on an admin id) — see `docs/technical-flows.md` §5.

### `GET /admin/students`
Paginated (resource shape), `UserResource` shape (same as `GET /user`), one entry per student, in id order.

### `GET /admin/students/{id}`
Single student, same shape, wrapped as `{ "data": { ... } }`.

### `POST /admin/students`
Creates both the `users` row and its (empty) `student_profiles` row in one call. Only these fields are accepted:
```json
{ "name": "...", "email": "...", "password": "...", "scholarship_ids": [1] }
```
`name`, `email` (unique) and `password` (min 8, no confirmation needed) are required on create. `scholarship_ids` replaces the student's whole set (omit to leave it untouched, `[]` to clear); it's synced against `student_scholarships` — **this is the only place a scholarship gets assigned to a student** (the ids come from `GET /admin/scholarships`). Response `201`: `{ "data": <UserResource> }`.

### `PUT /admin/students/{id}`
Same fields, all optional. Omit `password` to leave the current password unchanged (an empty or `null` password is a `422`, not "unchanged"). Response: `{ "data": <UserResource> }`.

### `DELETE /admin/students/{id}`
`204`. Also deletes all of the student's API tokens, and cascades to their `student_profiles` row (with its scholarship links), their saved assessments and their support tickets.

### `POST /admin/students/{id}/ban`
Body: `{ "reason": "optional string, max 255 characters" }`. Sets `is_banned = true`, **and deletes every API token that student currently holds** — they're logged out everywhere immediately, and `POST /login` will refuse them (`403`) until unbanned. Response: `UserResource` with `is_banned: true`.

### `POST /admin/students/{id}/unban`
No body. Clears the ban. Response: `UserResource` with `is_banned: false`. (The student still needs to log in again to get a fresh token.)

---

## Admin — support tickets

### `GET /admin/support-tickets`
Paginated (flat paginator shape), every student's tickets, newest first, each with the ticket owner attached as `user: { "id", "name", "email" }`.

### `PUT /admin/support-tickets/{id}`
Body: `{ "admin_reply": "...", "status": "answered" }` (`admin_reply` required, max 5000 characters; `status` optional, defaults to `"answered"` when omitted — valid values: `open`, `answered`, `closed`).
```json
{
  "id": 1, "user_id": 2, "subject": "Question about scholarships",
  "message": "Can I combine two scholarships for the same major?",
  "admin_reply": "No, only one scholarship can be applied per major. Pick whichever gives the larger discount.",
  "status": "answered", "created_at": "...", "updated_at": "..."
}
```
