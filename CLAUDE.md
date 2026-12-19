# Manasa backend (رتّل / أُنس)

## What this is
- Backend of the رتّل / أُنس Quran academy: a JWT API for `manasa-frontend` + a Blade admin dashboard at `/dashboard`.
- Laravel 13, MySQL, Redis, Docker (`docker compose`, app on port 8085).
- Layout: the Laravel project is in `core/`. Docker files are outside it: `.docker/` (Dockerfile, nginx, php, supervisor), `scripts/`, `docker-compose.yml`. Paths below are inside `core/`.
- Tests: `docker exec manasa-app php artisan test`. One container (`manasa-app`) runs php-fpm, the queue and the scheduler.
- Business spec: roles, councils (مجالس), halaqas (table `halaqas`, not `sessions`), batches.

## Ask Karim before any decision
If something is unclear or does not fit the brief, stop and ask in the report. Do not decide on your own.

## Mobile rule (every page)
On phones (below 1080px) every page follows the frontend's app shell, never a shrunk web page:
sticky deep top bar + floating bottom tab bar + the "المزيد" full menu + bottom sheets instead of dialogs.
Desktop (above 1080px): the sidebar.
Reference: `manasa-frontend/css/app.css` ("Phones"), `css/header.css` (`.tabbar`, `.mobile-menu`), `js/app.js`, `js/header.js`. Read it, do not edit it.

## Motion
Use the platform's motion from `core/public/js/fx/`. These are copies of the frontend files: never edit them
(`symbols.js`, `sparkle.js`, `pageturn.js`, `logo-waves.js`, `transitions.js`, `gsap.min.js`).
Our additions go in `core/public/js/fx/dashboard.js` and `core/public/css/dashboard.css`.

## Design
- Tokens: navy `#0F2A44`, gold `#C9A24A`, cream `#F7F3EA`.
- Fonts: Reem Kufi (headings), IBM Plex Sans Arabic (text).
- Arabic, RTL.
- Plain CSS/JS, no build step, no new packages.

## How work arrives
Work comes through Karim's bridge (`~/karim-ai-context/bridge`). Never commit, push, rm or chmod.
Report in Egyptian Arabic, with `git status`.
