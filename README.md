# Manasa backend (رتّل)

Laravel API for the academy's frontend (`manasa-frontend`) plus the admin dashboard.

- **API:** JWT (`php-open-source-saver/jwt-auth`), under `/api/v1`
- **Dashboard:** Blade at `/dashboard`, for admins and super admins
- **Roles:** `spatie/laravel-permission` — super_admin, admin, teacher, student, guardian
- **Stack:** PHP 8.3 · MySQL 8.4 · Redis · Nginx, all in Docker

## Run it

```bash
cp .env.example .env          # set SUPER_ADMIN_PHONE / SUPER_ADMIN_PASSWORD
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan jwt:secret
docker compose exec app php artisan migrate --seed
```

Dashboard: <http://localhost:8085/dashboard>, sign in with the super admin phone and password from `.env`.

Tests (SQLite in memory, no Docker needed): `php artisan test`

## API

| Method | Path | |
|---|---|---|
| POST | `/api/v1/applications/student` | student / guardian application (JSON) |
| POST | `/api/v1/applications/teacher` | teacher application (multipart: `recitation`, `ijazah_file`) |
| GET | `/api/v1/countries` | public; active countries: `id`, `name_ar`, `phone_code`, `currency_code` (fills the country dropdown) |
| POST | `/api/v1/auth/login` | `role` (student/teacher), `phone`, `student_number?`, `password` |
| GET | `/api/v1/auth/me` | bearer token |
| POST | `/api/v1/auth/refresh` · `/api/v1/auth/logout` | bearer token |

Every authenticated call except `logout` needs an **active** account. A suspended (or pending /
rejected) account gets **403** `{"message": "…", "code": "suspended"}` (or `"pending_review"`) even with
a token it got earlier; that token is invalidated, so after reactivation the user signs in again.
`logout` still works for a suspended user while the token is valid.

**Family accounts:** children share the owner's phone and password. Each child gets a
`student_number`; signing in with the phone and no number opens the owner (guardian),
with a number it opens that child. Accounts stay `pending` until an admin approves the
application, and approving a family activates every child on it.

### Student application body

```json
{
  "for": "both",
  "owner": { "name": "…", "phone": "01234567890", "country_code": "+20", "whatsapp": null,
             "country_id": 1, "email": null, "password": "…", "password_confirmation": "…" },
  "self": { "age_range": "30-50", "gender": "male", "memorized_juz": 3, "goals": ["حفظ جديد"],
            "preferences": { "type": "group", "teacher_gender": "any", "days": [6, 1], "times": ["evening"] } },
  "children": [ { "name": "يوسف", "age": 8, "gender": "male", "memorized_juz": 1, "preferences": { … } } ],
  "agree": true
}
```

`country_id` is **required** in both applications (a teacher's rate is in his country's currency).
It must be an active country from `GET /api/v1/countries`, and `country_code` must equal that
country's `phone_code`. The student application takes them as `owner.country_id` /
`owner.country_code`; the children are not asked, they take the owner's country. The teacher
application takes both at the top level (`country_id`, `country_code`). Without `country_id` → 422.
(Only validation: the column stays nullable, so students created before this may have none.)

`days` are 0 = Sunday … 6 = Saturday. `type`: individual | group | any.
`times`: morning | noon | afternoon | evening | night.

## Data model

Follows the business spec's ERD. The spec's `sessions` table is called **`halaqas`**
here, because Laravel uses `sessions` for login sessions.
