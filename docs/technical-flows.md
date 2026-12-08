# Student Choice (NextStep) — Technical Flows

This document explains how the major pieces of the app actually work end to end:
request → middleware → controller → repository → response, plus what runs in the browser.
Pair it with `database/schema.sql` (the commented source of truth for the data model) and
`docs/database-erd.drawio` (open at [diagrams.net](https://app.diagrams.net) / draw.io).

## Stack recap

- **Plain PHP** (8.1+, via XAMPP) — no framework, no Composer, no dependencies to install. **MySQL** (via XAMPP), accessed through PDO (`src/Core/DB.php`).
- **Built-in bearer-token auth** (`src/Core/Auth.php`) — stateless, no cookies/sessions for the API. Tokens use the same format Laravel Sanctum did (`<id>|<plaintext>`, only the sha256 stored in `personal_access_tokens`), so tokens issued by the old Laravel app stay valid.
- **`src/Import/XlsxReader.php`** — a small built-in `.xlsx` reader (only needs zlib + SimpleXML, not even PHP's zip extension) that reads the source spreadsheet for `bin/import-majors.php`.
- The **frontend is NextStep's own static pages** (Arabic, right-to-left) in `public/*.html`, with plain JS in `public/js/` and no build step. The only things PHP renders for the browser are `/js/data.js` (the catalog, §3) and the error pages in `views/errors/`.

Every request that isn't a real file under `public/` goes to the front controller `public/index.php` (via `public/.htaccess` on Apache, or as the router script of `php -S localhost:8000 -t public public/index.php`), which loads `src/bootstrap.php` (autoloader, `.env`, helpers) and hands off to `App\Core\App::handle()`. That builds the `Router` (`src/Core/Router.php`) from `src/routes.php` — every route PHP answers is listed there with its full path (`/api/...` is written out, not added automatically). The `.html` pages, CSS and other JS files are served directly by the web server and aren't routed; the exceptions are `/` (redirects to `/index.html`) and `/js/data.js` (generated, there's no such file on disk). `App` also turns any exception into the right response: JSON `{"message": ...}` for `/api/*`, an HTML error page otherwise.

---

## 0. Setup (`php bin/setup.php`)

There are no migration files. `bin/setup.php` does everything, and is safe to run again:

1. Creates the database named in `.env` if it doesn't exist.
2. Runs `database/schema.sql`. Every statement is `CREATE TABLE IF NOT EXISTS`, so on an existing database it only adds missing tables (e.g. `major_offerings`, `assessments`).
3. Runs `App\Setup\Migrator` (`src/Setup/Migrator.php`), which upgrades a database from an earlier version in place. Every step checks `information_schema` first, so on a fresh database it does nothing:
   - adds the new columns: `tawjihi_branches.code`; `institutions.slug/area/city_id/founded/summary/strengths` (plus the `city_id` foreign key); `majors.slug/icon/summary/cost_level/careers/interests/skills`, and their unique keys;
   - if `majors` still has the old per-university columns (`institution_id`, `faculty_id`, `credit_hour_price`, `credit_hours`, `admission_average`, `admission_link`), copies every major's values into `major_offerings` (`INSERT IGNORE`, so a half-finished earlier run can be repeated), **merges majors that share a name** (the old model had one row per major *per university*: the lowest id is kept and the others' offerings and branch links are moved onto it, then the duplicates are deleted), and finally drops those columns and their foreign keys.
   - It doesn't touch the old `student_profiles` columns (GPA, branch, budget, photo, ...) or the old `major_campus` / `student_preferred_fields` tables. Nothing reads them any more; they just stay behind in upgraded databases.
4. Runs `App\Setup\NextStepSeeder` (`src/Setup/NextStepSeeder.php`), which loads NextStep's catalog from `database/nextstep-seed.json` (8 streams, 12 universities, 27 majors). It's **insert-only**:
   - each stream becomes a `tawjihi_branches` row with its `code` ("scientific"). A branch the Excel import created under the same label, with or without the article ("علمي" / "العلمي"), is merged into the coded one (its major links are moved over);
   - the cities in `config/nextstep.php` are created (West Bank region) if missing;
   - a university or major is recognised by its `slug`, or the first time by an identical name (e.g. one the Excel import already created). An existing university only gets its empty columns filled in. A major that already has a slug is left completely alone (the admin owns it now); one matched by name gets its empty columns filled in and NextStep's offerings and branches added.
5. Runs `App\Setup\TransportSeeder`, which loads the **mock** villages and city-to-city fares from `database/transport-seed.json` (§9). Each of the two tables is only filled while it's empty, so a later run never brings back a row the admin deleted.
6. Creates the admin account (`admin@student-choice.test` / `password`) if there's no user with that email yet. There's no public admin sign-up; this is the only way to get the first admin.

---

## 1. Authentication

### Register (`POST /api/register`)
1. `AuthController::register` validates name/email/password with `Validator::validate()` (`src/Core/Validator.php`, Laravel-style rule strings declared inline in the controller: password `confirmed` and `min:8`, email `unique:users,email`). A failure throws a `ValidationException` → `422` with the usual `{message, errors}` shape.
2. In one DB transaction it inserts a `users` row with `role = student`, and an **empty** `student_profiles` row linked to it — every student has exactly one profile row from the moment they exist. The profile now only exists to hold scholarships (§2).
3. A token is minted (`Auth::createToken($userId)`: a random plaintext, its sha256 stored in `personal_access_tokens`, and `"<row id>|<plaintext>"` handed to the client) and returned alongside the user as JSON. The frontend stores this token in `localStorage` (`Api.setSession` in `public/js/api.js`) and sends it as `Authorization: Bearer <token>` on every subsequent request.

### Login (`POST /api/login`)
1. `AuthController::login` validates that email/password are present (inline `Validator` rules).
2. Look up the user by email, verify the bcrypt hash (`Auth::verifyPassword`). Wrong credentials → `422` via `ValidationException`.
3. **Ban check happens here too**: if `is_banned`, respond `403` with the ban reason *before* issuing a token — a banned user can never mint a new token by logging in again.
4. Otherwise, mint and return a token exactly like register.

On the frontend, `login.html` and `register.html` submit through `public/js/auth.js`, whose `finishAuth()` stores the session and then decides where to go (admins → `admin.html`; students → a pending result is saved first, see §4).

### Every other authenticated request
- In `src/routes.php`, protected routes get a middleware list as their third argument: `$auth` (`Middleware::authenticate`, then `Middleware::notBanned`) or `$admin` (the same two, then `Middleware::admin`). The router runs them in order before the controller; each one throws an `HttpException` to stop the request (`src/Core/Middleware.php`).
- `authenticate` reads `Authorization: Bearer <token>`, looks the token up (`Auth::findToken`: row by id, then a constant-time compare of the sha256; expired tokens are rejected, though tokens are currently issued without an expiry), stamps `last_used_at`, and sets `$request->user` / `$request->token`. No valid/unexpired token → `401 Unauthenticated.`
- `notBanned` runs **after** `authenticate` (order matters — it needs `$request->user` already resolved) and re-checks `is_banned` on *every* request, not just login. If a user was banned mid-session, it deletes their current token on the spot and returns `403`. In practice this rarely fires because `StudentController::ban()` already deletes all of a student's tokens the moment they're banned (see §5) — it's a defensive backstop, not the primary mechanism.
- Admin-only routes additionally get `admin`, which checks `$request->user['role'] === 'admin'` and returns `403` otherwise.

```
Request → authenticate (resolve user, 401 if none) → notBanned (403 if banned) → [admin] (403 if not admin) → Controller
```

---

## 2. Data model shape (see `database/schema.sql`)

- **Lookup tables** (`regions`, `cities`, `degree_levels`, `fields_of_study`, `tawjihi_branches`) hold every repeating string exactly once, referenced by foreign key. `fields_of_study` doubles as NextStep's major *category* ("صحة", "هندسة"). `tawjihi_branches.code` is NextStep's stream id ("scientific"); branches added later by an admin or the import have no code.
- **`majors`** is a major *as a subject* (e.g. "الطب البشري"), which is what a NextStep major card shows: `icon`, `summary`, `study_duration_text`, `min_gpa_to_apply`, `cost_level` (`low`/`medium`/`high`), `careers`/`interests`/`skills` (JSON arrays; interests and skills hold the codes from `config/nextstep.php`), a `field_of_study_id` (category) and a `degree_level_id`. `slug` is NextStep's id for seeded majors, used only so setup doesn't add them twice.
- **`major_offerings`** is a major *as taught at one university* (`major_id` + `institution_id`, unique pair), with that university's own details, all optional: `faculty_id`, `credit_hour_price`, `credit_hours`, `admission_average`, `admission_link`. The Excel import fills them; NextStep's seeded offerings are empty. The list of offerings is what NextStep calls a major's `universities`.
- **`institutions`** are universities and colleges: name, type, website, plus the fields NextStep's universities page shows — `area` (`westbank`/`gaza`, the page's filter), `city_id`, `founded`, `summary`, `strengths` (JSON array) — and a `slug` for seeded ones. `campuses` (institution + city) and `faculties` still exist and are managed in the admin panel, but nothing in the catalog or the matching reads campuses; a university's location is its own `city_id`.
- **`major_tawjihi_branch`**: if a major has **zero** rows here, it's open to every branch. The generated catalog turns "no rows" into the full list of streams (§3), which is how the import's "جميع فروع الثانوية العامة" ends up meaning "everyone" (§6).
- **`users` vs `student_profiles`**: `users` is auth-only (name/email/password/role/ban state). `student_profiles` is one-to-one with a student user (admins have none) and now only links to scholarships. The student's answers to the guidance test aren't stored on the profile; each saved attempt is a row in `assessments`.
- **`student_scholarships`**: a scholarship belongs to a *student*, not to a major. It's an award an admin grants a specific student (e.g. "50% off"). `scholarships` itself stays a catalog table (name, description, discount %, eligibility notes) so the admin reuses named scholarship types; `student_scholarships` says who actually holds one. Scholarships are shown on the student's "نتائجي" page; they don't affect matching.
- **`assessments`**: one saved run of the guidance test — `answers` and `results` as JSON (§4).

---

## 3. The generated catalog (`GET /js/data.js`)

NextStep's pages were written against a hand-written `js/data.js` that defined global constants. That file is now generated from the database by `CatalogController::dataJs`, in the same format, so NextStep's scripts (`catalog.js`, `assess.js`, `app.js`, ...) work on live data unchanged and every admin edit shows up on the next page load.

```
GET /js/data.js → CatalogController::dataJs
  → views/data.js.php, filled with:
      CITIES        config('nextstep.cities')          where a student can live (fixed list)
      STREAMS       NextStepCatalog::streams()         [{id, label}] per tawjihi branch; id = code, or the row id as a string for branches without one
      DESIRES       config('nextstep.desires')         [{id, label}] the 10 desire types (fixed list, §10)
      SKILLS        config('nextstep.skills')          [{id, label}] (fixed list)
      UNIVERSITIES  NextStepCatalog::universities()    [{id, name, city, region, founded, type, website, summary, strengths}]
      MAJORS        NextStepCatalog::majors()          [{id, name, category, icon, duration, minGpa, cost, streams, desires, skills, universities, careers, summary}]
      VILLAGES      NextStepCatalog::villages()        [{name, city, price}] price = one-way fare to the village's city
      CITY_ROUTES   NextStepCatalog::cityRoutes()      {"cityA|cityB": price} one entry per pair
      IN_CITY_FARE  config('nextstep.transport.in_city_fare')
  + NextStep's own constants and helpers, unchanged: COST_LABELS, getUniversity(), getStreamLabel()
  + getVillages(city) and getTransportCost(homeCity, villageName, universityCity), see §9
  headers: Content-Type: application/javascript; Cache-Control: no-cache
```

`src/Catalog/NextStepCatalog.php` builds the arrays. Majors come from `MajorRepository::all()` (fields of study, degree levels, branches and offerings each loaded with one batched `IN (...)` query). Because NextStep's code prints and scores every field, missing values get neutral defaults: icon `🎓`, category `أخرى`, cost `medium`, `minGpa` 0, empty strings for text. `streams` is the major's branch codes, or every stream if it has none. `universities` is the institution ids of its offerings (UNIVERSITIES ids are institution ids, so `getUniversity(id)` works). A university's `region` is its `area`, and `city` is its `city_id`'s name.

Values are written with `json_encode` (`JSON_HEX_TAG`, so a `</script>` in an admin-entered string can't break out, and `JSON_INVALID_UTF8_SUBSTITUTE`). The same arrays are available as JSON at `GET /api/majors`, `/api/majors/{id}` and `/api/universities`.

---

## 4. Guidance test → save result

Matching runs **in the browser**. There's no matching endpoint; the server only stores what the browser computed.

### The test (`assess.html`, `public/js/assess.js`)
A 5-step wizard: name, city (from `CITIES`), an optional village of that city (from `VILLAGES`; empty = lives in the city itself), tawjihi stream (from `STREAMS`) and "can move" → GPA slider → the optional desires and hobbies test (§10) → skills → finance level (`low`/`medium`/`high`). Answers are kept in `sessionStorage` (`nextStepAssessment`) so the student can jump to the optional skills test (`skills-test.html`) and come back (`assess.html?from=skills-test`) with their skills pre-selected. On the last step, `finish()` builds the profile and calls `matchMajors(profile)`.

### Scoring (`scoreMajor` / `matchMajors` in `public/js/app.js`)
NextStep's own weighted score, run against every entry of `MAJORS`:

```
gpaFit       = 1     if gpa ≥ minGpa
               0.45  if gpa ≥ minGpa − 8
               0.15  if gpa ≥ minGpa − 15
               0     otherwise
streamFit    = 1 if major.streams includes the student's stream, else 0.2
desiresFit   = average of the student's percentages for the major's desire types,
               divided by the student's own highest percentage (so their top type = 1);
               0 for a major with no desire types;
               left out entirely if the student skipped the desires test (§10)
skillFit     = share of the major's skills the student picked
financeFit   = finance "low":    cost low 1, medium 0.55, high 0.15
               finance "medium": cost high 0.55, otherwise 1
               finance "high":   1
locationFit  = 1 if any of the major's universities is in the student's city
               0.7 if not, but the student can move
               0.25 otherwise

weights (SCORE_WEIGHTS): gpa 0.35, desires 0.27, skills 0.18, finance 0.10, location 0.10

score = round(weighted average of the parts × streamFit × 100)
```

Desires and skills together are 45% of the score, split 60/40 in favour of desires. When the desires test was skipped its part is dropped and the other weights are divided by 0.73, which makes them GPA 48%, skills 25%, finance 14%, location 14%.

`buildReasons()` adds short Arabic explanations (GPA, stream, desires, skills, location). `matchMajors` sorts by score and keeps the **top 6**, which `assess.js` renders as result cards with their universities. Each university also shows the daily round-trip transport cost from the student's village or city (§9), when there's a fare for it.

This is a weighted score, not a filter: a major that doesn't fit the stream is multiplied by 0.2 rather than hidden, so there's always a ranked list. Majors the Excel import adds get their desire types and skills from their field of study (`config/nextstep.php`, `import_fields`); a field that isn't listed there leaves them empty until an admin fills them in.

### Saving (`POST /api/assessments`)
After the results are shown, `setupSaveResult()` reveals the "احفظ النتيجة" button with this payload:

```json
{
  "answers": { "name": "...", "city": "نابلس", "village": "حوارة", "stream": "scientific", "canMove": true, "gpa": "92",
               "desires": { "care": 83, "discover": 50 }, "skills": ["analysis"], "finance": "medium" },
  "results": [ { "major_id": 1, "score": 88, "reasons": ["..."] } ]
}
```

- **Logged in** (`Api.getToken()`): posts it; on success shows a link to `my-results.html`. If the token turns out to be expired (`401`), the payload is stashed as pending and the login links are shown.
- **Not logged in**: the payload is stored in `sessionStorage` as `nextStepPendingResult`, and the login / register links are shown.

**Save-after-login handoff** (`finishAuth()` in `public/js/auth.js`, used by both login and register): after storing the session, a student with a pending result gets it posted to `/api/assessments` and is sent to `my-results.html`. If the server rejects it with a 4xx (e.g. one of its majors was deleted meanwhile), the pending result is discarded, since retrying wouldn't help; on other errors it's kept. Without a pending result the student goes to the page stored in `nextStepAfterLogin` (set by `requireLogin()` in `api.js`), or to `assess.html`. Admins always go to `admin.html`.

`AssessmentController::store` (`src/Controllers/AssessmentController.php`) doesn't recompute anything — the score is guidance only — but it does clean the input:
- `answers` and `results` are required arrays; at most 30 results.
- `answers` keeps only the known keys (`village` included): text trimmed and capped at 500 characters, `canMove` as a boolean, `gpa` a number clamped to 0–100 (or `null`), `desires` the test's `{type: percent}` (known types only, 0–100) or `null` when skipped, `skills` a list of strings, `finance` one of `low`/`medium`/`high` (default `medium`).
- every result must name an existing major (`422` on `results.N` otherwise). The major's current `name`, `icon` and `category` are copied into the result, `score` is clamped to an integer 0–100, and at most 10 `reasons` are kept. So a saved result still reads right if the major is renamed or deleted later.

### Reading and deleting (`my-results.html`, `public/js/my-results.js`)
The page requires a login (`requireLogin()`), then loads `GET /api/user` (for the name and the student's scholarships, shown as chips) and `GET /api/assessments` (the user's own results, newest first). Each result is shown with the major's current details from `MAJORS` when it still exists, or with the stored name/icon/category otherwise. "حذف" calls `DELETE /api/assessments/{id}`, which only deletes the caller's own rows (someone else's id is a `404`).

---

## 5. Admin: student management & bans

`Admin\StudentController` (`src/Controllers/Admin/StudentController.php`, under `/api/admin/students/*`) manages student accounts: `name`, `email`, `password`, and `scholarship_ids`, which syncs the student's `student_scholarships` pivot. `POST /admin/students` creates both the `users` and the (empty) `student_profiles` row; `PUT` updates the account fields and scholarships (a student without a profile row gets one created). This is the only place scholarships get assigned — students can't edit their own account or scholarships.

Every method that takes an `{id}` starts by loading the target with `UserRepository::findStudentOrFail($id)`, which returns `404` ("Student not found.") if there's no such user or its `role !== 'student'`. This matters because `{id}` is just a `users.id` — without this guard, an admin route could accidentally target *another admin account* by guessing an id.

**Delete** removes the `users` row (the profile, its scholarship links, the student's saved assessments and support tickets go with it via `ON DELETE CASCADE`) and, in the same transaction, deletes all of the student's API tokens.

**Ban** (`POST /admin/students/{id}/ban`):
1. Sets `is_banned = true`, stores the optional `reason` (max 255 characters, the size of the `banned_reason` column), stamps `banned_at`.
2. **Deletes every API token that student has** (`Auth::deleteTokensFor($id)`) — this immediately invalidates any session they're currently using, on any device. They can't make another authenticated request without a new token, and `login()` (§1) refuses to issue one while banned.

**Unban** just flips `is_banned` back and clears the reason/timestamp; the student must log in again to get a fresh token.

---

## 6. Importing the Kadoorie catalog (`php bin/import-majors.php [path]`)

`bin/import-majors.php` (no path = the bundled `جامعه خضوري.xlsx` in the project root) hands the file to `App\Import\MajorImporter` (`src/Import/MajorImporter.php`), which reads the active sheet (18 fixed columns, A–R, one row per major-at-an-institution) via the built-in `XlsxReader` and checks the header once:

1. Header sanity check — if columns A–H don't match the expected Arabic headers, the whole import aborts rather than silently importing garbage into the wrong fields.

Then, **for every row** (each row in its own DB transaction):

2. Finds-or-creates the row's region, institution (with its type and website, and `area` = `gaza` if the region cell mentions غزة, else `westbank` — set only when the institution is created), faculty, degree level and field of study by name (`DB::firstOrCreate()`).
3. **Campuses**: the "city/branch" column sometimes lists more than one city separated by `/` (e.g. `"طولكرم / رام الله"`). Each city becomes a `campuses` row (`institution_id` + `city_id`, unique pair); a city name NextStep already knows is reused, whatever its region. If the institution has no `city_id` yet, it gets the first campus's city (that's the city its NextStep card shows).
4. **Tawjihi branches**: the column is free text like `"العلمي، الصناعي، الزراعي"` or `"جميع فروع الثانوية العامة"` (= "all branches"). If the cell contains the word "جميع" ("all"), no branches are returned. Otherwise the cell is split on commas and on `" و" + "ال"` (the Arabic "and the—" conjunction glued onto the next word, e.g. `"العلمي والصناعي"`), trailing notes after `+` or `(` are dropped — a best-effort parse of messy natural-language text. Each name is matched with or without the article, preferring NextStep's coded branch ("العلمي" → "علمي"), and created if it doesn't exist.
5. **Scholarships**: the column is one free-text blob per row like `"2026-2027: أبناء الشهيد 100%؛ الأوائل 100%؛ ..."`. It's split on `؛` (Arabic semicolon) into individual clauses; each clause becomes (or reuses, by exact-text match on the name) one `scholarships` *catalog* row, with any `NN%` in the clause captured as `discount_percentage`. These aren't linked to the major — scholarships belong to students (§2) — the import just seeds the catalog an admin can later assign via `/admin/students/{id}`.
6. **The major** is found by name (so a major NextStep seeded, or an earlier row of the same major at another university, is reused) or inserted. An existing major only gets the row's degree level, field of study, duration text and minimum GPA where those are still empty — a row never overwrites a value another row, the seed, or an admin set.
7. **Branches add up**: the row's branches are added to the major (`INSERT IGNORE`), never replaced, so a major listed at several universities accepts the union of their branches. NextStep's own (seeded, `slug` set) majors keep their branches untouched.
8. **The offering**: the `(major, institution)` row in `major_offerings` is updated or inserted with this row's faculty, `credit_hour_price`, `credit_hours`, `admission_average` and `admission_link`.

Re-running the import is safe: it refreshes offerings instead of duplicating anything. Majors it adds get an icon, desire types, skills, cost level and a one-line summary derived from the row (study field, price, degree, faculty, credit hours); an admin can change any of them.

---

## 7. Lookup CRUD (regions, cities, degree levels, fields of study, tawjihi branches)

All five share one abstract `App\Controllers\Lookup\LookupController` (`src/Controllers/Lookup/LookupController.php`): `index()` is public (dropdown data, the full list of `{id, name}` ordered by name), `store`/`update`/`destroy` are routed only behind the `admin` middleware. Each concrete controller (`RegionController`, `DegreeLevelController`, ...) is just `protected string $table = 'regions';` — one line. `CityController` is the one override, since a city additionally needs `region_id` (and its name only has to be unique within its region). Only `name` is writable here: a tawjihi branch's `code` comes from the seed, and a branch added through the API has none (the catalog then uses its row id as the stream id, §3).

`src/routes.php` registers the five in one loop, with an explicit `{id}` segment. The router's `{...}` placeholders match digits only and are passed to the handler positionally as ints, so the shared `update(Request $request, int $id)` / `destroy(Request $request, int $id)` methods work the same for all five tables.

**Note on `classifications`**: an earlier version of the schema had a `classifications` lookup table (a finer sub-category *inside* a field of study). It was removed — it duplicated `fields_of_study` without actually being linked to it (no `field_of_study_id` FK). If finer-grained categorization is needed later, the right fix is a proper parent-child relationship (`classifications.field_of_study_id` FK, the way `cities.region_id` works), not a second unlinked flat list.

---

## 8. Frontend

NextStep's static pages in `public/`: `index.html`, `assess.html` (guidance test), `skills-test.html`, `majors.html` and `universities.html` (browsing, `catalog.js`), `about.html`, `login.html` / `register.html` / `forgot-pas.html` (`auth.js`; the forgot-password form only shows a message, nothing is sent), plus the two added pages `my-results.html` (§4) and `admin.html` (below). The catalog pages read the global constants from `/js/data.js` (§3); nothing is fetched per page for browsing.

Auth is enforced client-side, because the API token lives in `localStorage`, not a cookie — the server has no way to know who's logged in on a plain page load, only the API requests that follow carry the bearer token.

- **`public/js/api.js`**, loaded first on every page:
  - `Api` wraps `fetch` for `/api/...`: sends `Accept: application/json`, JSON-encodes bodies, attaches `Authorization: Bearer <token>` from `localStorage` (`sc_token`; the user object is in `sc_user`), clears the session on a `401`, and throws on non-2xx with `error.status` / `error.data` so pages can react.
  - `requireLogin()` sends logged-out visitors to `login.html` and remembers the page in `sessionStorage.nextStepAfterLogin`; `requireAdmin()` additionally sends non-admins to `index.html`. `esc()` escapes text for `innerHTML`.
  - adds "ملفي" and "نتائجي" (students) or "لوحة الإدارة" (admins) and login/logout links to the header nav, and fills in the home page's user badge.
- `catalog.js` was only changed so universities without a founding year or website don't show "null" or a broken link.

### Admin panel (`admin.html`, `public/js/admin.js`)
Gated by `requireAdmin()` (the API checks the role again on every call). Five tabs: majors (التخصصات), universities and colleges (الجامعات والكليات: universities, faculties and campuses), transport (المواصلات: villages and city-to-city fares), scholarships (المنح) and students (الطلاب). Each table is one `section({...})` config — the endpoint, the form fields (with a type: text, number, select, ids/codes multi-choice, comma-separated list, password) and the table columns — and `section()` does list (paginated, with Prev/Next from the response's `meta` or flat paginator fields), edit, save (`POST` for new, `PUT` for existing) and delete for all of them.

- **Majors** (`/api/admin/majors`): name, category, degree level, icon, duration, minimum GPA, cost level, summary, careers, accepted branches, desire types, skills, and the universities that teach it (`institution_ids`). Desire types/skills come from `DESIRES`/`SKILLS` in data.js. Per-university details (price, credit hours, admission average) aren't editable here; they come from the import.
- **Universities** (`/api/admin/institutions`): name, type, website, area, city, founded, summary, strengths.
- **Faculties / campuses**: institution + name, institution + city + name.
- **Villages** (`/api/admin/villages`): city, name, distance level, optional custom price; the table shows the fare actually used.
- **City fares** (`/api/admin/city-routes`): two cities and the one-way fare between them.
- **Scholarships**: the catalog (name, discount, description, eligibility notes).
- **Students**: name, email, password (only sent if typed), scholarships held; ban (with an optional reason via `prompt`) and unban buttons.

The dropdowns and choice lists (fields of study, degree levels, branches, cities, institutions, scholarships) are loaded once from the public lookup endpoints and `/api/admin/institutions|scholarships?per_page=1000`, and reloaded after saving or deleting a university or scholarship. Region, city, degree-level, field-of-study and branch CRUD exist in the API (§7) but have no tab in the panel.

`views/errors/404.php` / `500.php` are branded error pages (`App` renders these for unknown non-API paths / server errors; anything under `/api/*` always gets a JSON error instead, whatever the `Accept` header says).

---

## 9. Transport estimate

How much it costs a student to get from home to a college. It's an estimate shown to the student; it doesn't affect the matching score.

### Data
- **`villages`**: a village belongs to one city and has a `distance` level (`close` / `medium` / `far`) and an optional `custom_price`. Its fare to its city is the custom price if set, otherwise the level's price from `config/nextstep.php` (`transport.village_prices`: 5 / 7 / 10). `NextStepCatalog::villagePrice()` is the one place that decides it.
- **`city_routes`**: the fare between two cities, the same in both directions. A pair is stored once, smaller city id first (`Admin\CityRouteController` normalises the order and rejects a pair that already exists either way round).
- **`transport.in_city_fare`** (config, 5): the ride inside a city to a college in that same city.

All fares are one way, in shekels. The seeded villages and fares are **mock data** (`database/transport-seed.json`); replace them through the admin panel or the villages import below.

### The rule (`getTransportCost` in `views/data.js.php`)

| Student lives | College is in | One-way cost |
|---|---|---|
| inside the city | the same city | in-city fare |
| inside the city | another city | city-to-city fare |
| a village | the village's own city | village fare + in-city fare |
| a village | another city | village fare + city-to-city fare |

`getTransportCost(homeCity, villageName, universityCity)` returns `{village, inCity, cityRoute, total}`, or `null` when there's no estimate: no fare recorded between the two cities, a college with no city, or a village that no longer exists. Cities and villages are matched by name, because that's what the assessment answers store.

### Where it shows
- **Guidance test, step 1**: the village dropdown under the city (`assess.js`), saved with the result as `answers.village`.
- **Result cards**: each university pill shows the daily round trip (`total × 2`).
- **Calculator** (`assess.html`, `public/js/transport.js`): home city, village, college (its city is taken from `UNIVERSITIES`) and days per week → one way, daily round trip, weekly, monthly (4 weeks), plus a line breaking the one-way fare into its legs. `assess.js` opens it pre-filled through `openTransportCalculator(profile)`.

### Importing villages (`php bin/import-villages.php file.xlsx`)
`App\Import\VillageImporter` reads a sheet with a header row and four columns: القرية, المدينة, المسافة (قريبة / متوسطة / بعيدة), السعر (optional custom price). A village is recognised by city + name, so re-running updates it. A row whose city doesn't exist, whose distance isn't one of the three words, or whose price isn't a number is skipped and listed at the end; cities are never created by the import.

---

## 10. Desires and hobbies test, saved test results, profile

Two optional tests feed the guidance test. The **skills test** (`skills-test.html`) is about what the student is good at and pre-ticks step 4. The **desires and hobbies test** (`desires-test.html`, `public/js/desires-test.js`) is about what the student likes and wants to do; it replaced ticking "interests" by hand and weighs more than skills in the score (§4).

### Desire types
`config/nextstep.php` → `desires`: 10 types (`care`, `teach`, `build`, `digital`, `discover`, `create`, `trade`, `justice`, `words`, `nature`), emitted as `DESIRES` in data.js. Every major has a `desires` JSON list:
- NextStep's 27 majors: from `database/nextstep-seed.json`;
- imported majors: from their field of study (`import_fields[...]['desires']`), set by `MajorImporter`;
- existing databases: `NextStepSeeder::backfillDesires()` fills majors whose `desires` is still `NULL` (seeded ones by slug, the rest by field of study) on `php bin/setup.php`. A list an admin saved, even an empty one, is not `NULL` and is never replaced.

The older `majors.interests` column and `config('nextstep.interests')` are still there but nothing in the pages or the scoring reads them.

### The test
Two parts, all content in `desires-test.js`:
1. **20 statements**, two per type, each rated لا أبدًا / قليلًا / نعم / جدًا (0–3). Shown five per screen, ordered so a type's two statements never share a screen; every statement on a screen must be rated to continue.
2. **A hobbies checklist** of 26 hobbies, each linked to one or two types so that every type has exactly three. A ticked hobby is worth 2 points to each of its types. It may be left empty.

Each type's maximum is therefore 2×3 + 3×2 = 12 points, and its result is `round(points / 12 × 100)`. The result is `{type: percent}` for all 10 types.

### Where the result lives
- `sessionStorage.nextStepDesireResults` for the browser session (`getDesireResults` / `setDesireResults` in `app.js`); cleared on logout.
- `student_profiles.desires_result` for a logged-in student, saved through `PUT /api/user/test-results`. The skills test saves its full result there too, as `skills_result`: `{top: [the three strongest skill codes], percents: {skill code: percent}}`, and keeps it in `sessionStorage.nextStepSkillTestResult`.
- `syncTestResultsWithAccount()` (`app.js`), called by the guidance test and the profile page: for each of the two tests, a session result that differs from the account's (the test was taken before logging in) is saved to the account; otherwise the account's result is loaded into the session.
- every saved guidance result keeps the desires it was scored with, in `answers.desires` (`null` if skipped).

### In the guidance test (`assess.js`)
Step 3 is an invitation to the test. With a result (from this session or the account) it shows "completed", the top three types and a retake link; Next skips it either way. Opening the test saves the wizard's answers first and the test returns to `assess.html?from=desires-test`, which reopens step 3. A logged-in student's saved skills are pre-ticked in step 4 when none are ticked yet.

### Profile (`profile.html`, `public/js/profile.js`)
Students only (admins are sent to the admin panel): name, email, scholarships, the desires result and the skills result as bars (top three highlighted), each with a take / retake link (`?from=profile`, so the test returns here). "نتائجي" shows the top three desire types in a card above the saved results.

---

## Known limitations / next steps

- **The desires test is a first draft**: the statements, the hobbies and each major's desire types were written for this project, not taken from a validated instrument, and they live in code (`desires-test.js`, the seed file, `config/nextstep.php`) rather than in the admin panel. Only a major's desire types are editable by the admin.
- **Transport data is mock**: the seeded village levels and city-to-city fares are placeholders, and there are no fares to or from Gaza, so Gaza universities show no estimate.
- **Matching runs in the browser on the whole catalog**: `/js/data.js` contains every major and university and is regenerated on every page load (`Cache-Control: no-cache`). Fine at NextStep's size (dozens to low hundreds of majors); a much larger catalog would want caching or server-side filtering.
- **Saved scores aren't verified**: the server checks that each saved result names a real major and clamps the score, but stores whatever score and reasons the browser sent. They're only shown back to the same student, so this is acceptable for guidance, not for anything official.
- **Scholarship/branch text parsing is best-effort**: the importer's regex-based splitting of free-text Arabic cells (§6) won't perfectly parse every phrasing. A handful of tawjihi-branch and scholarship rows may need manual cleanup through the admin endpoints after import.
- **Majors are matched by name** in the importer and the migrator, so two different programs with the same name (e.g. a diploma and a bachelor's) become one major.
- **No rate limiting / throttling** at all — worth adding to `/login` and `/register` specifically before any real deployment.
