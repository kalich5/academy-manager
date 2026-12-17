# Deployment

Target WordPress.com. Final installable ZIP is `academy-manager.zip` with exactly one `academy-manager/` root directory.

## Build the ZIP

```sh
git archive --format=zip --prefix=academy-manager/ -o academy-manager.zip HEAD
```

`.gitattributes` leaves out tests, docs, CI and dev tooling. The plugin needs no Composer packages at runtime (own autoloader), and the compiled translations (`languages/*.l10n.php`) are committed, so the archive is complete. Run `php bin/i18n.php pot` and `compile` before committing changed texts.

## Install on WordPress.com

1. The site needs a plan that allows plugin uploads (Business / Creator or higher) and HTTPS (default on WordPress.com).
2. Plugins → Add New → Upload Plugin → choose `academy-manager.zip` → Install → Activate. Activation creates the tables; updating by uploading a newer ZIP migrates on the next page load.
3. Settings → Permalinks: any "pretty" structure (not Plain), so the teacher app lives at `https://<site>/academy-manager/app/` with its service worker.
4. WP admin → Academy Manager → Settings: region (canton), currency, default language; add semesters. Then Holidays, Teachers (username + password, language), Teacher rates, Students (mode, teacher, prepaid lessons) and regular lessons in Schedule.
5. Lessons are generated nightly by WP-Cron (WordPress.com runs it); "Generate lessons now" runs it at once.
6. Give each teacher the app address, username and password. Teachers never get a WordPress account.

## Requirements

WordPress 7.0+, PHP 8.3+, HTTPS (the teacher session cookie is `Secure`). Excel export needs the PHP `zip` extension; without it only CSV is offered by the server.

## Uninstall

Deleting the plugin keeps all data (tables `{prefix}am_*` and options) on purpose; there is no data-removal policy yet. Remove them manually only after exporting what you need.
