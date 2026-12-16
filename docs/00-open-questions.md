# Open questions and proposed defaults

MASTER.md asks to name ambiguities instead of silently inventing rules. Each item has a proposed default that is safe and configurable; implementation uses the default unless the owner decides otherwise. "Blocks" = the phase that needs the answer.

| # | Question | Proposed default | Blocks |
|---|---|---|---|
| Q1 | ICS token: store only a hash (link shown once, after generating) or store it encrypted so "Copy link" works any time? | Hash for lookup **plus** the token encrypted with a key derived from WordPress salts, so the PWA can show/copy it again. Changing the salts invalidates all links (teachers regenerate). | 4 / 7 |
| Q2 | ICS URL: REST route or custom rewrite? MASTER.md shows `/academy-manager/calendar/ics/<token>.ics` as an example. | REST route `/wp-json/academy-manager/v1/calendar/<token>.ics` (no rewrite flushing, not page-cached on WordPress.com). | 4 |
| Q3 | Substituted lesson in the original teacher's calendar/PWA. | ICS: event stays with `STATUS:CANCELLED` and summary "Covered by substitute" (calendar clients then remove or strike it). PWA: shown greyed out. | 6 |
| Q4 | Cancelled lessons in ICS. | Keep the event with `STATUS:CANCELLED` and a higher `SEQUENCE`, so already-synced calendars update instead of keeping a stale event. Configurable: "remove from feed". | 4 |
| Q5 | Lesson lengths other than 45/60 min — how are they paid? | **Answered (UX handoff):** lengths are 30/45/60 min; each teacher has a price per length plus a trial price, valid from a date. Not pro-rata. See MASTER.md "Decisions from the UX handoff". | 8 |
| Q6 | Configurable cancellation reasons — who translates admin-added reasons? | Built-in reasons translated by gettext; a new reason needs a label per supported language in the admin form (Czech required, others fall back to Czech). | 5 |
| Q7 | Generation finds a collision — skip, or create and flag? | Skip that occurrence and record it in `generation_issues`; dashboard shows it until the admin resolves it. **Implemented in Phase 4** (an issue disappears once the lesson exists). | 4 |
| Q8 | Repeated-cancellation rule ("after N cancellations it becomes payable"): N within what window, counted per student, per teacher, or per student+teacher? | **Answered (UX handoff):** school/studio students get 1 makeup per semester per weekly lesson; absences beyond that are forfeited and paid to the teacher. Home students: by agreement, no automatic limit. Teacher cancellations do not count. | 5 / 8 |
| Q9 | Source of Zürich public holidays and school vacations. | Manual entry (implemented in Phase 4) + CSV import (not yet) in V1 (school vacations are published per municipality). An automatic provider can be added later behind the same import interface. | 4 |
| Q10 | Google Calendar refreshes subscribed ICS feeds only every ~12–24 h. | Not fixable on our side; the PWA instructions say so, and the PWA itself is always current. | 7 |
| Q11 | Teacher password reset without e-mail. | Admin sets a new password in V1. | 2 |
| Q12 | Session length on a phone. | 30 days sliding, 90 days maximum. | 2 |
| Q13 | Can the teacher mark attendance in advance, or edit it later? | Only after the lesson start time; editable until the payroll month is locked; each change is audited. **Implemented in Phase 5.** | 5 |
| Q14 | Who may see student surnames in the ICS feed? | ICS `SUMMARY` uses first name + surname initial (e.g. "Emma K."), no description with personal data. | 4 |
| Q15 | PWA screens and visual design. | **Answered:** screens, style and texts in `docs/ux/` (admin 1280 px, teacher PWA 390 px). | 7 |
| Q17 | Does WordPress.com put the real client IP in `REMOTE_ADDR`? If all requests appear to come from one proxy IP, the per-IP login limit (20 failures / 15 min) would lock out every teacher at once. | Check on the live site after the first deployment (log the value once, not stored). If it is a proxy IP, read the platform's client-IP header instead. | 2 (deployment) |
| Q16 | Hosting: the target WordPress.com plan must allow plugin upload; WP-Cron reliability there is unverified. | Every cron job also has a manual "Run now" action. If the plan does not allow plugins, the site moves to another WordPress host; the plugin has no WordPress.com-specific code. | 1 |
