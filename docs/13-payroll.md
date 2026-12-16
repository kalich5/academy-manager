# Payroll

Admin-only. Calculate from concrete lesson records, including payable cancellations, substitutions and makeup lessons. Support monthly close/lock.

## Implemented (phase 8)

- **Rates** (`RateService`, `teacher_rates`): prices for 30/45/60 min and a trial price, valid from a date. A change is a new row (audited); the rate for a lesson is the newest row valid on its date.
- **Lines** (`PayrollService::lines`): processed lessons of the month by actual teacher. Types: taught, substitution (scheduled ≠ actual teacher), makeup, trial (own price), paid cancellation. Amount = rate for the lesson length.
- **Makeup limit** (`Payroll\MakeupPolicy`, `Payroll\Calculator`): for reasons with the `threshold` rule. School/studio: the first N student-caused absences in a semester are made up (not paid), N = weekly lessons (most rules active on one day); later ones are paid to the teacher and use a prepaid lesson. Home: the admin decides each absence (`POST /admin/lessons/{id}/payroll`). No semester for the date: the admin decides. Teacher cancellations do not count toward the limit.
- **Close** (`POST /admin/payroll/{YYYY-MM}/close`): only after the month ended and when it has no unrecorded lessons, undecided absences or lessons without a rate (409 `am_payroll_incomplete` with the lesson ids). Writes the `payroll_items` snapshot, fixes the lessons' payroll status, locks the month (lessons read-only), audits.
- **Unlock**: explicit, audited; drops the snapshot, the month is computed live again.
- **Export**: CSV of a closed month (one row per lesson, amounts in major units, spreadsheet-formula guard).
- **Teacher**: `GET /me/hours` shows only the teacher's own decided lines, totals and own rate (UX decision 1). `GET /me/students` adds makeups used / total and prepaid remaining, no amounts.

Shortcut: closing runs in one request without a DB transaction; two admins closing the same month at once could write the snapshot twice (the unique `lesson_id` key makes the second insert fail). Add a lock if several admins work in parallel.
