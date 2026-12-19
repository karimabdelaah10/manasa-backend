# Ratel backend (رتّل)

Laravel API for the academy's frontend (`ratel-frontend`) plus the admin dashboard.

- **API:** JWT (`php-open-source-saver/jwt-auth`), under `/api/v1`
- **Dashboard:** Blade at `/dashboard`, for admins and super admins
- **Roles:** `spatie/laravel-permission` — super_admin, admin, teacher, student, guardian
- **Stack:** PHP 8.3 · MySQL 8.4 · Redis · Nginx, all in Docker

## Layout

```
core/                 the Laravel project (its settings: core/.env)
.docker/              Dockerfile (base: karimabdelaah/php8.3-fullstack:fpm), nginx/, php/php.ini, supervisor/app.conf
scripts/              create_env_file.sh, prepare_env.sh, entrypoint.sh, fix_permissions.sh
.docker-data/         MySQL data (not in git)
docker-compose.yml    app (php-fpm + queue + scheduler), nginx, mysql, redis on an external network
.env                  Docker settings only (container names, ports, DB passwords)
```

## Run it

```bash
./scripts/create_env_file.sh                 # root .env (Docker settings)
docker network create ratel-network         # once
docker compose up -d --build
docker exec -it ratel-app /bin/prepare_env.sh   # composer, core/.env, keys, storage:link, migrate, seed
```

`prepare_env.sh` creates `core/.env` from `core/.env.example` when it is missing: set `SUPER_ADMIN_PHONE` / `SUPER_ADMIN_PASSWORD`, and `DB_*` the same as the root `.env`.

The app container runs php-fpm, the queue worker and the scheduler (supervisor). Logs: `core/storage/logs/worker.log`, `scheduler.log`.

Dashboard: <http://localhost:8085/dashboard>.

Demo data (a teacher, a guardian with a boy and a girl, a council with reported and approved halaqas, a postponement request): `docker exec ratel-app php artisan db:seed --class=DemoSeeder`. Logins are printed at the end; the password is `Ratel@2026`.

Tests (SQLite in memory): `docker exec ratel-app php artisan test`.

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

## Councils, batches and halaqas (brief 097)

- A **council (مجلس)** = one teacher + students + fixed weekly slots (day, time, minutes) + a start date.
  `individual` has exactly one student; `group` has one or more. Students are never moved between councils.
- Who creates a council / adds students / makes and confirms batches: the admin currently responsible for the
  teacher (`admin_teacher_assignments`, `ends_at` null) and the super admin. Any other admin gets 404.
- A **batch (دفعة)** = N halaqas for the whole council. It is `pending` until an admin **confirms** it;
  confirming generates its N halaqas on the weekly slots, continuing the day after the council's last scheduled
  halaqa (the council's start date for the first batch). A pending batch generates nothing. Payment is outside the platform.
- **Time zones:** weekly slots are typed in the **teacher's** zone (`countries.timezone`, fallback `Africa/Cairo`).
  `halaqas.scheduled_at` (and the other halaqa / batch / request moments) are stored as **UTC** (`App\Casts\UtcDateTime`;
  the app's own `APP_TIMEZONE` stays `Africa/Cairo` for everything else). Everyone sees times in his own country's zone.
- **Counting** (what is deducted from the batch, what pays the teacher): a halaqa that was *held* is deducted and paid
  (duration × the teacher's hourly rate, in the teacher's own currency, even if the students were absent without an
  accepted excuse). Teacher absent → no pay, no deduction, a make-up halaqa. Individual council + accepted excuse →
  postponed to a new date the decider sets, nothing deducted. Group council + accepted excuse → the halaqa counts for the others,
  the student is "excused" (no make-up).
- **Approval:** the teacher's report is visible to the guardian at once; the admin approves it, or it is approved
  automatically 48 hours after the report. Approving a held halaqa adds a `teacher_ledger` row (`type=halaqa`,
  `state=current`). A halaqa nobody reported is never auto-approved: the admin gets an alert at midnight (the teacher's
  zone) at the end of the halaqa's day. An admin who writes or edits a report is audited (`audit_logs`: who, when, before / after).
- **Postponement:** the student or guardian asks, with a reason, before the halaqa starts. The teacher answers.
  Unanswered 2 hours before the start → also shown to the admin and the super admin. If the halaqa starts with the request
  unanswered, only an admin can decide, and the halaqa is not auto-approved until then.

### Scheduled jobs (`routes/console.php`, run by the `scheduler` container)

| Command | Schedule | What it does |
|---|---|---|
| `halaqas:escalate-postponements` | every minute | requests still pending when the halaqa is ≤ 2 hours away → alert admin + super admins (once) |
| `halaqas:alert-unreported` | every 5 minutes | halaqa unreported after midnight of its day (teacher's zone) → alert admin + super admins (once) |
| `halaqas:auto-approve` | every 5 minutes | reported ≥ 48 hours ago, no pending request, teacher has a rate → approve (+ ledger row) |
| `halaqas:renewal-alerts` | every 10 minutes | batch with ≤ 2 halaqas left and no newer batch → alert admin, super admins, teacher (once: `batches.renewal_alerted_at`) |

All four are idempotent (each marks what it did; alerts have a unique `(user_id, dedupe_key)`).

### Dashboard

`/dashboard/councils` (list with teacher / type filters, create, council page with students, slots, batches, halaqas),
`/dashboard/halaqas` (tabs: reports waiting for approval — approve one or many; halaqas nobody reported — record or mark the
teacher absent; postponement requests — decide), record / edit a report at `/dashboard/halaqas/{id}/record`.
The home page shows «محتاج انتباهك» (open alerts) and the sidebar / «المزيد» carry a count badge.

### API for the frontend (JWT, active account)

Teacher routes need the `teacher` role; student routes need `student` or `guardian`. A wrong role → **403**
`{"code": "forbidden_role"}`. Somebody else's record → **404**. A guardian sees only his own children (a group council
never shows other families' students or reports). Validation / business errors → **422** `{"message", "errors": {…}}`.

**Times.** Every moment is returned in UTC ISO-8601 (`2026-12-19T16:00:00Z`); halaqas and requests also carry
`scheduled_at_local` / `halaqa_at_local` (the same instant with the viewer's offset, `2026-12-19T18:00:00+02:00`) and
`timezone` (the viewer's zone, e.g. `Africa/Cairo`). Times you send (`new_scheduled_at`) are ISO-8601; with an offset or `Z`
they are exact, without one they are read in the sender's zone.

**Halaqa** `{id, council_id, council_name, scheduled_at, scheduled_at_local, timezone, duration_minutes, status
(scheduled|held|not_held|postponed|cancelled), is_makeup, rescheduled_from_id, batch_id, reported,
reported_at, approved, approved_at, attendances[]}` · **attendance** `{student_id, student_name, status
(present|absent|excused), new: {from:{surah,ayah}, to:{…}}|null, review: …|null, rating (excellent|very_good|good|repeat)|null, note}`.

| Method | Path | Notes |
|---|---|---|
| GET | `/api/v1/teacher/councils` | my councils: type, slots (teacher's zone), `students`, `current_batch {sessions_count, done, remaining}` |
| GET | `/api/v1/teacher/councils/{councilId}/halaqas` | `?status=` `?upcoming=1` `?from=` `?to=` (ISO), paginated, with attendances |
| GET | `/api/v1/teacher/halaqas/{halaqaId}` | the halaqa + `students[]` each with `last_stop {new, review}` (`{surah, ayah}` or null — pre-fills the report's "from") + `can_report` |
| POST | `/api/v1/teacher/halaqas/{halaqaId}/report` | `held` (bool); when held, `students[]` — one per council student: `student_id`, `status`, and for `present`: `new_from_surah/ayah`, `new_to_surah/ayah`, `review_from_surah/ayah`, `review_to_surah/ayah` (each group all-or-nothing; surah 1–114, ayah 1–286), `rating?`, `note?`. Only after the start, until it is approved; the guardian sees it at once. In an individual council `excused` comes from an accepted request, not from the report |
| GET | `/api/v1/teacher/postponement-requests` | `?status=pending` (default) `accepted` `rejected` `all` |
| POST | `/api/v1/teacher/postponement-requests/{requestId}/accept` | `new_scheduled_at` required in an **individual** council (creates the new halaqa, `rescheduled_from_id`); group: none. Only before the halaqa starts |
| POST | `/api/v1/teacher/postponement-requests/{requestId}/reject` | |
| GET | `/api/v1/student/councils` | my / my children's councils: `my_students`, `students_count`, `current_batch` |
| GET | `/api/v1/student/halaqas` | `?upcoming=1` `?student_id=` (one of my children) |
| GET | `/api/v1/student/halaqas/{halaqaId}` | + my `postponement_requests[]`, `can_request_postponement` |
| GET | `/api/v1/student/reports` | reported halaqas with my children's attendance + report (`approved` says if the admin approved yet) · `?student_id=` |
| POST | `/api/v1/student/halaqas/{halaqaId}/postponement-requests` | `reason` (required), `student_id` (needed when more than one of my children is in the council). Before the start only → 201 |
| GET | `/api/v1/student/postponement-requests` | mine / my children's |
| GET | `/api/v1/alerts` | my open alerts (`unread` count in the body) — any role |
| POST | `/api/v1/alerts/{alertId}/read` | |

**Alerts** (`alerts` table: recipient, `type`, `subject`, `read_at`, `resolved_at`): `unreported_halaqa`,
`postponement_requested` (to the teacher), `postponement_escalated`, `renewal_needed`. An alert closes itself when its cause
is dealt with (the halaqa is reported, the request decided, a new batch created).
