# Substitutions

Teacher requests substitute; admin approves/rejects or selects another. Only approval changes actual_teacher_id. Check collisions.

## Implemented (phase 6)

- Teacher: `POST /me/requests` with `type=substitution`, `lesson_id`, optional `proposed_teacher_id` (an active colleague from `GET /me/colleagues`) and `message`. Only for the teacher's own lesson that is still scheduled and has not started; one open request per lesson.
- Admin: `POST /admin/requests/{id}/approve` with optional `teacher_id` (default: the proposed colleague; required when none was proposed) and `note`. Before the lesson changes: the substitute must be another active teacher, the lesson still scheduled, the month open, and the substitute free at that time (`am_lesson_collision`, the request stays open). Approval sets `actual_teacher_id`, keeps `scheduled_teacher_id`, increments `ics_sequence` and is audited (`lesson_substituted`).
- `POST /admin/requests/{id}/reject` with `note`: the lesson is untouched.
- After approval the lesson disappears from the original teacher's list and appears in the substitute's, marked as substitution (`is_substitution`).
- "Cancel, make up another time" (`type=cancel_reschedule`): approval cancels the lesson with reason `cancelled_by_teacher`, source `teacher`. The admin then creates the makeup with `POST /admin/lessons/{id}/makeup` (`lesson_date`, `start_time`, `end_time`, optional `teacher_id`): a new lesson with `is_makeup=1` and `replacement_for_lesson_id`; the original stays. Only for a lesson that did not take place, at most one live makeup.

Not yet: the semester makeup limit (needs semesters, MASTER.md UX decision 4–6) and notifications (phase 9).
