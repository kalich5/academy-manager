# Authentication

Status: implemented in Phase 2 (`src/Auth/`, `src/REST/AuthController.php`, `src/REST/TeacherAuth.php`), plus password change (`PATCH /me`, keeps the current session, ends the others) and admin reset (`POST /admin/teachers/{id}/password`, ends all sessions) from Phase 3. Not yet: cleanup of old sessions/login attempts comes with the cron jobs in Phase 4.

## Admin

Normal WordPress login. Admin capability: `manage_options` in V1; a dedicated `manage_academy` capability can be added later without changing callers (all checks go through `Authorization\Policy`).

## Teachers

Teachers are plugin accounts (`am_teachers`), **not** WordPress users.

### Passwords

- `password_hash( $pw, PASSWORD_DEFAULT )` / `password_verify()`; `password_needs_rehash()` on successful login.
- Admin sets the initial password; the teacher can change it in the profile (requires the current password). Minimum length 10, no other composition rules.
- Password reset in V1: admin sets a new one (no e-mail stored, see [02-database.md](02-database.md)). A reset revokes all sessions of that teacher.

### Login

`POST /wp-json/academy-manager/v1/auth/login` with `username`, `password`.

1. Rate-limit check (below). Locked → `429`, generic message.
2. Look up the teacher; if missing, still run `password_verify` against a dummy hash (similar timing, no username enumeration).
3. Wrong password or inactive account → the same generic `401` "Invalid login".
4. Success → create a session, set the cookie, return `{ teacher: {...}, csrf_token }`.

### Session

- Token: `bin2hex( random_bytes( 32 ) )`. The DB stores only `hash( 'sha256', $token )`.
- Cookie `am_session`: `Secure`, `HttpOnly`, `SameSite=Strict`, `Path=/` (REST and PWA live on different paths).
- Lifetime: 30 days sliding (`last_seen_at` updated at most every 15 min), absolute maximum 90 days. Configurable.
- Each request: hash cookie → `am_sessions` row → not expired, not revoked → teacher `is_active`. Any failure → `401`, and the PWA shows the login screen.
- Deactivating a teacher revokes all their sessions; the per-request active check covers any race.
- Logout: `POST /auth/logout` sets `revoked_at` and expires the cookie. Admin can revoke all sessions of a teacher.
- Cleanup: expired/revoked sessions older than 30 days are deleted by cron.

### CSRF

The teacher is not a WordPress user, so the WP REST nonce does not apply. Instead:

- `csrf_token = HMAC-SHA256( "csrf|" + session token, wp_salt('nonce') )`. It is bound to one session and recomputable from the cookie, so nothing extra is stored.
- Returned in the JSON body of `POST /auth/login` and `GET /me` (never in a cookie), so a reloaded PWA recovers it with the cookie alone.
- The PWA keeps it in memory/`sessionStorage` and sends `X-AM-CSRF: <token>` on every state-changing request (`POST`, `PUT`, `PATCH`, `DELETE`).
- The server compares with `hash_equals`. Missing, wrong, or another session's token → `403`.
- `SameSite=Strict` is defense in depth, not the only protection.

### Rate limiting

- Two keys per attempt: username and client IP (`REMOTE_ADDR`; proxy headers are not trusted unless configured).
- Defaults: 5 failures per username in 15 min → that username locked 15 min; 20 failures per IP in 15 min → IP locked 15 min. Configurable.
- Success resets the username key. Lockouts are written to the audit log (never the password).

## ICS feed

Authenticated by the private token in the URL, not the session. See [19-calendar-ics.md](19-calendar-ics.md) and open question Q1 in [00-open-questions.md](00-open-questions.md).
