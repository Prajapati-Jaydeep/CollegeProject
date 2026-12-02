# CQ² Result Portal Guide

## Database setup

1. Back up `cq2_portal` before applying the migration.
2. Run `database/migrations/2026_11_28_add_result_portal.sql` as a MySQL user with CREATE, ALTER, and foreign-key permission.
3. A pre-change backup is available at `database/backups/cq2_portal_before_results_20261128.sql`.
4. Run `database/migrations/2026_11_28_add_notification_sources.sql` to enable idempotent, source-linked academic notifications.
5. Run `database/migrations/2026_11_29_add_result_targeting.sql` to enable announcement targeting and notification metadata.
6. For safe local UI testing, run `database/tests/seed_result_portal_demo.sql`; log in as `cq2-result-test@example.invalid` with password `CQ2-Demo-Only!2026`; remove only its demo records with `database/tests/cleanup_result_portal_demo.sql`. Do not deploy the demo account or seed data to production.

The migration creates `student_results`, `result_subject_marks`, `result_subjects_catalog`, `result_announcements`, and `result_audit_logs`. It reuses `allowed_students` and `users` for ownership and authorization.
The app and MySQL session use `CQ2_APP_TIMEZONE` (defaults to `Asia/Kolkata`) so publication timestamps are compared consistently.

## Student access

- Logged-in students open **Results** in the student sidebar or navigation.
- Complete result history is restricted by `users.allowed_student_id` and is never selected by a URL enrollment number.
- The enrollment field on the signed-in results page is a confirmation of the authenticated student's enrollment; it cannot be used to view another student's records.
- Select **All available semesters** to see published marks, credits, grades, SGPA/status, pending announcements, and semesters with no result information.
- Public lookup is available at `result/public.php`. It requires enrollment number, semester, and a server-session CAPTCHA.
- Public lookup only returns records whose publication status is `PUBLISHED` and whose publish date/time has arrived.

## Admin workflow

1. Create subjects under **Results -> Subjects**.
2. Create or edit an individual result under **Results -> Add Result**.
3. Enter subject assessment values and result summary fields. Save as a draft or publish immediately.
4. Use **Manage Results** to edit, schedule, publish, unpublish, or remove draft records.
5. Use **Announcements** for targeted pending-result messages.
6. Use **Bulk CSV Import** for a previewed CSV import. Imported records are saved as drafts; review and publish each record in **Manage Results** before it appears in the student portal. Invalid imports are not committed.

**Manage Results** lists each result record (including every imported semester and attempt), so drafts can be published individually rather than only exposing the student's latest record.

Publishing an individual result notifies only its active student account, and only while that account's roster course and current semester match the result. A published, visible announcement sends one deduplicated notification to active students with an exact course and semester match; broad announcements remain available in the dashboard feed without sending mass notifications. Unpublishing, resolving, retargeting, or deleting an announcement synchronizes its notification recipients.

## Calculation rules

The system sums entered subject assessment components, sums their maximum components, and calculates percentage only when a maximum total is available:

- `percentage = total_marks / maximum_marks * 100`
- SGPA, CGPA, grades, and grade points are entered according to the university's configured academic rules.
- If official grading rules are not supplied, administrators must enter SGPA/CGPA and grades explicitly rather than relying on an assumed formula.

## Scheduled publication

Set **Scheduled Publication** on an individual result. The result uses `PUBLISHED` publication status plus `scheduled_publish_at` and is hidden until that time. On XAMPP, open the result management page or page the result endpoints to trigger the next manual backend check; configure server cron to call the application only if a scheduled-job endpoint is added. The visibility function is backend-enforced regardless of browser timers.

## CSV format

Download `RESULT_IMPORT_TEMPLATE.csv` or use the admin template download. Required columns are:

`enrollment_no,course,semester,academic_year,examination_name,result_status,subject_code,subject_name,credits`

Optional mark columns:

`internal_marks,internal_max_marks,external_marks,external_max_marks,practical_marks,practical_max_marks,grade,grade_points,sgpa,cgpa,total_marks,maximum_marks`
