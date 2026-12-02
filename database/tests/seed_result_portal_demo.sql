-- Optional local-only result demo. Apply result and notification migrations first.
-- Creates one isolated mock student; it does not change existing roster/result rows.
-- Demo login: cq2-result-test@example.invalid / CQ2-Demo-Only!2026

START TRANSACTION;

INSERT INTO allowed_students (enrollment_no, full_name, email, course, semester, is_registered)
SELECT 'CQ2-RESULT-TEST-001', 'CQ2 Result Demo Student', 'cq2-result-test@example.invalid', 'BCA Demo', 5, 1
WHERE NOT EXISTS (
    SELECT 1 FROM allowed_students
    WHERE enrollment_no = 'CQ2-RESULT-TEST-001' OR email = 'cq2-result-test@example.invalid'
);

SET @demo_student_id = (
    SELECT id FROM allowed_students WHERE enrollment_no = 'CQ2-RESULT-TEST-001' LIMIT 1
);

INSERT INTO users (allowed_student_id, full_name, email, password_hash, role, is_active)
SELECT @demo_student_id, 'CQ2 Result Demo Student', 'cq2-result-test@example.invalid',
       '$2y$10$GY6lEfDCsOa.G9f28Zx0.uTvtuzxxGxPHiInkov9ZyqPEOcjYQesW', 'student', 1
WHERE @demo_student_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'cq2-result-test@example.invalid');

INSERT INTO student_results (
    student_id, course, semester, academic_year, examination_name, examination_type,
    attempt_number, total_marks, maximum_marks, percentage, sgpa, cgpa,
    total_credits, credits_earned, result_status, publication_status,
    declaration_date, published_at
)
SELECT @demo_student_id, 'BCA Demo', 1, '2025-26', 'Semester 1 Examination',
       'Semester Examination', 1, 255, 300, 85.00, 8.50, 8.20,
       15, 15, 'PASS', 'PUBLISHED', '2026-03-15', NOW()
WHERE @demo_student_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM student_results
      WHERE student_id = @demo_student_id AND course = 'BCA Demo'
        AND semester = 1 AND academic_year = '2025-26'
        AND examination_name = 'Semester 1 Examination' AND attempt_number = 1
  );

SET @demo_result_id = (
    SELECT id FROM student_results
    WHERE student_id = @demo_student_id AND course = 'BCA Demo'
      AND semester = 1 AND academic_year = '2025-26'
      AND examination_name = 'Semester 1 Examination' AND attempt_number = 1
    LIMIT 1
);

INSERT INTO result_subject_marks (
    student_result_id, subject_code, subject_name,
    internal_marks, internal_max_marks, external_marks, external_max_marks,
    total_marks, maximum_marks, credits, grade, grade_points, subject_status
)
SELECT @demo_result_id, sample.subject_code, sample.subject_name,
       sample.internal_marks, sample.internal_max_marks,
       sample.external_marks, sample.external_max_marks,
       sample.total_marks, sample.maximum_marks, sample.credits,
       sample.grade, sample.grade_points, 'PASS'
FROM (
    SELECT 'BCA101' AS subject_code, 'Programming Fundamentals' AS subject_name,
           28.00 AS internal_marks, 30.00 AS internal_max_marks,
           63.00 AS external_marks, 70.00 AS external_max_marks,
           91.00 AS total_marks, 100.00 AS maximum_marks,
           5.00 AS credits, 'A+' AS grade, 9.20 AS grade_points
    UNION ALL
    SELECT 'BCA102', 'Discrete Mathematics', 26, 30, 58, 70, 84, 100, 5, 'A', 8.40
    UNION ALL
    SELECT 'BCA103', 'Communication Skills', 27, 30, 53, 70, 80, 100, 5, 'A', 8.00
) AS sample
WHERE @demo_result_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM result_subject_marks existing
      WHERE existing.student_result_id = @demo_result_id
        AND existing.subject_code = sample.subject_code
  );

INSERT INTO result_announcements (
    title, announcement_type, target_type, course, semester,
    academic_year, examination_name, expected_date, announcement_message,
    status, visible
)
SELECT 'Demo Semester 2 Result Update', 'RESULT_DATE', 'COURSE_SEMESTER',
       'BCA Demo', 2, '2025-26', 'Semester 2 Examination',
       '2026-12-15', 'Demo pending result: expected on 15 December 2026.',
       'PUBLISHED', 1
WHERE NOT EXISTS (
    SELECT 1 FROM result_announcements
    WHERE title = 'Demo Semester 2 Result Update'
      AND course = 'BCA Demo' AND semester = 2
);

COMMIT;

SELECT s.id AS student_id, s.enrollment_no, sr.id AS result_id,
       sr.semester, sr.publication_status, sr.total_marks, sr.maximum_marks, sr.sgpa
FROM allowed_students s
JOIN student_results sr ON sr.student_id = s.id
WHERE s.enrollment_no = 'CQ2-RESULT-TEST-001';

SELECT m.subject_code, m.subject_name, m.total_marks, m.maximum_marks,
       m.credits, m.grade, m.grade_points
FROM result_subject_marks m
JOIN student_results sr ON sr.id = m.student_result_id
JOIN allowed_students s ON s.id = sr.student_id
WHERE s.enrollment_no = 'CQ2-RESULT-TEST-001'
ORDER BY m.subject_code;
