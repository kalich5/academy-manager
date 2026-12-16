# Architecture

Status: Phase 0 design. Nothing below is implemented yet.

## Context

- One WordPress plugin, no external backend. Target: an existing site on WordPress.com (paid plan with plugin upload). Moving to another WordPress host must stay possible, so nothing may depend on WordPress.com-only APIs.
- Scale: ~5 teachers, ~50 students, ~200 lessons per month. Simple queries over indexed tables are enough; no queues, no extra caching layer.
- Baseline: WordPress 7.0+, PHP 8.3+.

## Actors and entry points

| Actor | Authenticates with | UI | Data access |
|---|---|---|---|
| Admin | WordPress login (`manage_options`, later a custom capability `manage_academy`) | WP admin pages under the "Academy" menu | Admin REST routes and server-rendered admin pages |
| Teacher | Plugin account + plugin session cookie (not a WP user) | Teacher PWA at `/academy-manager/app/` | Teacher REST routes `/me/*` only |
| Calendar client | Private ICS token in URL | none | One read-only ICS route |
| System | WP-Cron / manual admin action | none | Lesson generation, holiday import, cleanup |

## Layers

```text
academy-manager.php      bootstrap: constants, autoloader, Plugin::boot()
src/Plugin.php           wires hooks; no business logic
src/Database/            schema definition, migrations, db version
src/Repositories/        the only place that runs SQL ($wpdb->prepare everywhere)
src/Services/ + domain   business rules (scheduling, generation, collisions,
  folders (Scheduling/,    attendance, substitutions, payroll, calendar);
  Lessons/, Payroll/ ...)  pure PHP where possible so they unit-test without WP
src/Auth/                teacher passwords, sessions, CSRF, rate limiting
src/Authorization/       "may actor X do Y on entity Z" checks
src/REST/                route registration, validation, permission callbacks
src/Calendar/            holidays + ICS feed rendering
src/Audit/               audit log writer
admin/                   admin pages (server-rendered PHP views + small JS)
teacher/                 PWA shell, JS, CSS, manifest, service worker
languages/               .po/.mo (+ .json for JS strings)
tests/Unit|Integration|Security
```

Rule: REST controllers and admin pages call services; services call repositories; nothing else touches `$wpdb`.

## Autoloading

PSR-4 for namespace `AcademyManager\` → `src/`, implemented by the plugin's own `src/autoload.php` (a few lines), so the site needs no Composer and the ZIP ships no `vendor/`. Composer is used only for development (PHPUnit, PHPCS).

## Request flows

- **Teacher PWA**: static shell (HTML/JS/CSS, same for everyone, safe to cache) → `fetch()` to `/wp-json/academy-manager/v1/me/...` with the session cookie + `X-AM-CSRF` header → permission callback resolves the teacher from the session → service → repository. Every teacher response sends `Cache-Control: no-store, private`.
- **Admin**: standard WP admin pages; form posts go through `admin-post.php` with WP nonces, or admin REST routes with the WP REST nonce.
- **ICS**: calendar client → `/wp-json/academy-manager/v1/calendar/{token}.ics` → token hash lookup → lessons of that teacher → `text/calendar` (see [19-calendar-ics.md](19-calendar-ics.md)). A REST route instead of a custom rewrite avoids rewrite flushing and is not page-cached; proposed in [00-open-questions.md](00-open-questions.md).

## PWA hosting

A rewrite rule serves the shell, `manifest.webmanifest` and `sw.js` under `/academy-manager/app/`. The service worker then controls exactly that path (scope = its own directory), so no root scope or special headers are needed. Rewrite rules are flushed on activation only. Screen layout and visual design: pending UX input (see [12-pwa.md](12-pwa.md)).

## WordPress.com constraints

- **Server page cache** that plugins cannot replace. It recognises only WordPress logins, not our teacher cookie. Therefore no teacher-specific data is ever rendered into an HTML page; it comes only from REST responses with `no-store`.
- **`ABSPATH` points to WordPress core**, not the site root. Use `plugin_dir_path( __FILE__ )`, `WP_CONTENT_DIR`, `plugins_url()`.
- **WP-Cron** runs on page traffic; reliability on a low-traffic site is unverified. Every scheduled job (lesson generation, holiday refresh, session cleanup) also has a manual "Run now" admin action, and generation is idempotent, so a late or doubled run is harmless.
- No caching, backup or "heavy SQL" plugins; no ionCube. Not relevant to us.

## Time model

- The site timezone (`wp_timezone()`, e.g. `Europe/Zurich`) is the only timezone.
- Schedules and lessons store **local date + local start/end time**. A Monday 16:00 lesson stays 16:00 across DST because it is never stored as UTC.
- Conversion to an absolute instant happens only at output (ICS with `TZID` + `VTIMEZONE`, ordering "upcoming" in the PWA).

## Localization

- Text domain `academy-manager`; all strings through `__()` / `_x()` / `_n()` in PHP and `wp.i18n` in JS (JSON translations).
- Teacher language is a teacher property, independent of the site/admin locale. For teacher REST requests we call `switch_to_locale( $teacher_locale )`. Fallback: `cs_CZ`.
- Locales: `cs_CZ`, `pl_PL`, `sk_SK`, `de_DE`, `en_US`. Adding a language = adding translation files and one entry in the supported-locales setting.
- Stored data uses codes (`child_absent`, `approved`), never translated text; labels are translated at output.

## REST API

Namespace `academy-manager/v1` (served under `/wp-json/academy-manager/v1/`; MASTER.md's `/api/v1/` maps to this). Endpoint list and permission matrix: [04-authorization.md](04-authorization.md).

## Phases

As in MASTER.md "Development phases" (0–10). Open questions and which phase they block: [00-open-questions.md](00-open-questions.md).
