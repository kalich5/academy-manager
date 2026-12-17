# Teacher PWA

Mobile-first: Login, Today, Schedule, Lesson Detail, Attendance, Substitution, Notes, Profile. Online-first V1. Use teacher language.

Screen layout, visual style and texts: [docs/ux/](ux/README.md) (screens Prihlaseni, Dnes, Hotovo, Dochazka, Zastup, Kalendar, Tyden, Detail, Poznamky, Profil, MojiZaci, MojeHodiny; bottom navigation Dnes, Týden, Zástup, Kalendář, Profil). Technical hosting and data flow: [01-architecture.md](01-architecture.md#pwa-hosting).

## Implemented (V1)

- URL `/academy-manager/app/` (rewrite rule, `src/Pwa/App.php`); `manifest.webmanifest` and `sw.js` below it. With plain permalinks there is no service worker.
- `assets/teacher/app.js`: vanilla JS, no build step, hash routes `#/today`, `#/week`, `#/lesson/{id}`, `#/absence/{id}`, `#/done/{id}`, `#/notes/{id}`, `#/profile`, `#/students`; `#/substitute` (upcoming lessons + my requests, withdraw) and `#/ask/{id}` (find a substitute with a proposed colleague, or cancel and make up later); `#/hours` (my hours), `#/notifications`, `#/calendar` (ICS subscription).
- All texts come from PHP gettext (`src/Pwa/Strings.php`) via `GET /i18n/{locale}`. Before login the browser language picks the locale; after login the teacher's stored locale, changeable in Profile (`PATCH /me` `locale`). Dates use `Intl`.
- Teacher REST responses (incl. error messages) use the teacher's locale. The plugin loads its own translation file for that locale (`Locales::use_for_plugin`) because `switch_to_locale()` refuses languages whose WordPress core pack is not installed on the site.
- Translations: `languages/academy-manager-{cs_CZ,pl_PL,sk_SK,de_DE}.po`; `php bin/i18n.php pot` refreshes the template, `php bin/i18n.php compile` writes the `.l10n.php` files WordPress loads.
- Service worker: network first; caches only the shell and `assets/teacher/` for offline start; never caches `/wp-json/`.
