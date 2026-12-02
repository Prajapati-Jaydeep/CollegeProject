# CQ² Result Portal QA

Run against a test database copy and test roster records, never against live academic records.

## Student

- Log in with a roster-linked student and verify only that student's published semesters appear.
- Change a result URL ID to another student's ID and verify denial.
- Verify a draft, unpublished, withheld, and future-scheduled result is hidden.
- Verify published subject marks, totals, SGPA, CGPA, status, backlog, and print output.

## Public search

- Search a published result with valid enrollment, semester, and CAPTCHA.
- Test incorrect enrollment, incorrect semester, missing fields, incorrect CAPTCHA, and expired CAPTCHA.
- Refresh CAPTCHA and submit repeated searches over the rate limit.
- Verify unpublished results do not expose marks and show only the targeted announcement when applicable.

## Admin

- Add a draft, edit it, and publish it.
- Schedule publication and verify it remains hidden before the scheduled time.
- Correct a published result and verify an audit record captures old/new values and reason.
- Unpublish and delete only a draft result.
- Create, publish, edit, resolve, and delete announcements.
- Import the CSV template, preview valid/invalid/duplicate rows, and confirm that invalid-only or transaction-failed imports leave no partial data.

## Regression

Retest student/admin login, roster import, profile synchronization, questions, answers, comments, votes, bookmarks, notifications, search, and existing dashboard navigation.
