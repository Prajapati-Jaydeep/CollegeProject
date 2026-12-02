-- Removes only the isolated demo enrollment/account created by seed_result_portal_demo.sql.
START TRANSACTION;

DELETE n FROM notifications n
JOIN users u ON u.id = n.recipient_id
WHERE u.email = 'cq2-result-test@example.invalid';

DELETE FROM result_announcements WHERE title = 'Demo Semester 2 Result Update' AND course = 'BCA Demo';
DELETE FROM users WHERE email = 'cq2-result-test@example.invalid';
DELETE FROM allowed_students WHERE enrollment_no = 'CQ2-RESULT-TEST-001';

COMMIT;
