-- =============================================================================
-- CQ² Migration: Normalized Courses/Semesters/Academic Years/Examinations,
-- Mid-Sem vs Final-Sem Result Support, and Complete Attendance Management System
-- Safe for MariaDB 10.4+ / MySQL 8.0+ (Preserves all existing data)
-- =============================================================================

-- 1. Support faculty role on users without disturbing existing admin/student accounts
ALTER TABLE `users`
    MODIFY COLUMN `role` ENUM('student', 'admin', 'faculty') NOT NULL DEFAULT 'student';

-- 2. Normalized Courses table
CREATE TABLE IF NOT EXISTS `courses` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `course_name` VARCHAR(120) NOT NULL UNIQUE,
    `course_code` VARCHAR(40) NOT NULL UNIQUE,
    `duration_semesters` TINYINT UNSIGNED NOT NULL DEFAULT 6,
    `status` ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Normalized Semesters table
CREATE TABLE IF NOT EXISTS `semesters` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `course_id` BIGINT UNSIGNED NOT NULL,
    `semester_number` TINYINT UNSIGNED NOT NULL,
    `semester_name` VARCHAR(80) NOT NULL,
    `status` ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_course_semester` (`course_id`, `semester_number`),
    KEY `idx_semester_course` (`course_id`, `semester_number`),
    CONSTRAINT `fk_semester_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Academic Years table
CREATE TABLE IF NOT EXISTS `academic_years` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `academic_year` VARCHAR(20) NOT NULL UNIQUE,
    `start_date` DATE NULL,
    `end_date` DATE NULL,
    `is_current` BOOLEAN NOT NULL DEFAULT FALSE,
    `status` ENUM('ACTIVE', 'ARCHIVED') NOT NULL DEFAULT 'ACTIVE',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Link allowed_students to normalized courses while preserving legacy columns
ALTER TABLE `allowed_students`
    ADD COLUMN IF NOT EXISTS `course_id` BIGINT UNSIGNED NULL AFTER `course`,
    ADD COLUMN IF NOT EXISTS `academic_status` ENUM('ACTIVE', 'GRADUATED', 'SUSPENDED', 'DROPPED') NOT NULL DEFAULT 'ACTIVE' AFTER `semester`,
    ADD COLUMN IF NOT EXISTS `admission_year` SMALLINT UNSIGNED NULL AFTER `academic_status`,
    ADD INDEX IF NOT EXISTS `idx_student_course_sem` (`course_id`, `semester`, `academic_status`);

-- 6. Upgrade result_subjects_catalog to serve as shared Subjects table with FKs
ALTER TABLE `result_subjects_catalog`
    ADD COLUMN IF NOT EXISTS `course_id` BIGINT UNSIGNED NULL AFTER `course`,
    ADD COLUMN IF NOT EXISTS `semester_id` BIGINT UNSIGNED NULL AFTER `semester`,
    ADD COLUMN IF NOT EXISTS `maximum_marks` DECIMAL(8,2) UNSIGNED NOT NULL DEFAULT 100.00 AFTER `credits`,
    ADD INDEX IF NOT EXISTS `idx_subject_course_sem_id` (`course_id`, `semester_id`, `active`);

-- 7. Normalized Examinations table (Mid-Sem & Final-Sem)
CREATE TABLE IF NOT EXISTS `examinations` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `exam_name` VARCHAR(150) NOT NULL,
    `examination_type` ENUM('MID_SEM', 'FINAL_SEM') NOT NULL,
    `course_id` BIGINT UNSIGNED NULL,
    `semester_id` BIGINT UNSIGNED NULL,
    `academic_year_id` BIGINT UNSIGNED NULL,
    `exam_date` DATE NULL,
    `status` ENUM('SCHEDULED', 'ONGOING', 'COMPLETED', 'ARCHIVED') NOT NULL DEFAULT 'COMPLETED',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_exam_lookup` (`examination_type`, `course_id`, `semester_id`, `academic_year_id`),
    CONSTRAINT `fk_exam_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_exam_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_exam_academic_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Upgrade student_results with relational FKs and Mid-Sem / Final-Sem support
ALTER TABLE `student_results`
    ADD COLUMN IF NOT EXISTS `course_id` BIGINT UNSIGNED NULL AFTER `course`,
    ADD COLUMN IF NOT EXISTS `semester_id` BIGINT UNSIGNED NULL AFTER `semester`,
    ADD COLUMN IF NOT EXISTS `academic_year_id` BIGINT UNSIGNED NULL AFTER `academic_year`,
    ADD COLUMN IF NOT EXISTS `examination_id` BIGINT UNSIGNED NULL AFTER `examination_type`,
    ADD INDEX IF NOT EXISTS `idx_sr_exam_type` (`student_id`, `semester`, `examination_type`, `publication_status`),
    ADD INDEX IF NOT EXISTS `idx_sr_relations` (`course_id`, `semester_id`, `academic_year_id`, `examination_id`);

-- 9. Upgrade result_announcements with examination_type and relational FKs
ALTER TABLE `result_announcements`
    ADD COLUMN IF NOT EXISTS `examination_type` ENUM('ALL', 'MID_SEM', 'FINAL_SEM') NOT NULL DEFAULT 'ALL' AFTER `examination_name`,
    ADD COLUMN IF NOT EXISTS `course_id` BIGINT UNSIGNED NULL AFTER `course`,
    ADD COLUMN IF NOT EXISTS `semester_id` BIGINT UNSIGNED NULL AFTER `semester`,
    ADD COLUMN IF NOT EXISTS `academic_year_id` BIGINT UNSIGNED NULL AFTER `academic_year`,
    ADD COLUMN IF NOT EXISTS `examination_id` BIGINT UNSIGNED NULL AFTER `examination_type`,
    ADD INDEX IF NOT EXISTS `idx_ra_exam_type_status` (`examination_type`, `status`, `visible`);

-- 10. Faculty profiles table
CREATE TABLE IF NOT EXISTS `faculty` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` BIGINT UNSIGNED NOT NULL UNIQUE,
    `employee_id` VARCHAR(40) NOT NULL UNIQUE,
    `department` VARCHAR(150) NOT NULL DEFAULT 'School of Computer Science',
    `designation` VARCHAR(100) NULL,
    `bio` TEXT NULL,
    `status` ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_faculty_status` (`status`),
    CONSTRAINT `fk_faculty_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Faculty subject assignments
CREATE TABLE IF NOT EXISTS `faculty_subject_assignments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` BIGINT UNSIGNED NOT NULL,
    `course_id` BIGINT UNSIGNED NOT NULL,
    `semester_id` BIGINT UNSIGNED NOT NULL,
    `subject_id` BIGINT UNSIGNED NOT NULL,
    `academic_year_id` BIGINT UNSIGNED NOT NULL,
    `assigned_by_admin_id` BIGINT UNSIGNED NULL,
    `status` ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_faculty_subject_assignment` (`faculty_id`, `course_id`, `semester_id`, `subject_id`, `academic_year_id`),
    KEY `idx_fsa_lookup` (`faculty_id`, `status`, `course_id`, `semester_id`),
    CONSTRAINT `fk_fsa_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fsa_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fsa_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fsa_subject` FOREIGN KEY (`subject_id`) REFERENCES `result_subjects_catalog` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fsa_academic_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fsa_admin` FOREIGN KEY (`assigned_by_admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Configurable Attendance Settings
CREATE TABLE IF NOT EXISTS `attendance_settings` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `course_id` BIGINT UNSIGNED NULL,
    `semester_id` BIGINT UNSIGNED NULL,
    `academic_year_id` BIGINT UNSIGNED NULL,
    `minimum_attendance_percentage` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
    `warning_threshold` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
    `critical_threshold` DECIMAL(5,2) NOT NULL DEFAULT 65.00,
    `late_counts_as` ENUM('PRESENT', 'ABSENT', 'HALF') NOT NULL DEFAULT 'PRESENT',
    `leave_counts_as` ENUM('PRESENT', 'ABSENT', 'EXCUSED') NOT NULL DEFAULT 'ABSENT',
    `notification_enabled` BOOLEAN NOT NULL DEFAULT TRUE,
    `send_recovery_notification` BOOLEAN NOT NULL DEFAULT FALSE,
    `effective_from` DATE NULL,
    `effective_to` DATE NULL,
    `updated_by_admin_id` BIGINT UNSIGNED NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_att_settings_scope` (`course_id`, `semester_id`, `academic_year_id`),
    CONSTRAINT `fk_att_set_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_set_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_set_ay` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_set_admin` FOREIGN KEY (`updated_by_admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Attendance Sessions
CREATE TABLE IF NOT EXISTS `attendance_sessions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `course_id` BIGINT UNSIGNED NOT NULL,
    `semester_id` BIGINT UNSIGNED NOT NULL,
    `subject_id` BIGINT UNSIGNED NOT NULL,
    `faculty_id` BIGINT UNSIGNED NOT NULL,
    `academic_year_id` BIGINT UNSIGNED NOT NULL,
    `class_date` DATE NOT NULL,
    `lecture_number` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `start_time` TIME NULL,
    `end_time` TIME NULL,
    `topic` VARCHAR(255) NULL,
    `attendance_status` ENUM('DRAFT', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'COMPLETED',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_attendance_session_slot` (`subject_id`, `course_id`, `semester_id`, `academic_year_id`, `class_date`, `lecture_number`),
    KEY `idx_att_session_faculty_date` (`faculty_id`, `class_date`, `attendance_status`),
    KEY `idx_att_session_course_sem` (`course_id`, `semester_id`, `subject_id`, `class_date`),
    CONSTRAINT `fk_att_sess_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_sess_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_sess_subject` FOREIGN KEY (`subject_id`) REFERENCES `result_subjects_catalog` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_sess_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_sess_ay` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Attendance Records
CREATE TABLE IF NOT EXISTS `attendance_records` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `attendance_session_id` BIGINT UNSIGNED NOT NULL,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `attendance_status` ENUM('PRESENT', 'ABSENT', 'LATE', 'LEAVE') NOT NULL DEFAULT 'PRESENT',
    `marked_by_user_id` BIGINT UNSIGNED NULL,
    `remarks` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_attendance_record_session_student` (`attendance_session_id`, `student_id`),
    KEY `idx_att_rec_student_status` (`student_id`, `attendance_status`),
    CONSTRAINT `fk_att_rec_session` FOREIGN KEY (`attendance_session_id`) REFERENCES `attendance_sessions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_rec_student` FOREIGN KEY (`student_id`) REFERENCES `allowed_students` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_rec_user` FOREIGN KEY (`marked_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Attendance Alerts (Deduplication & Threshold Warning History)
CREATE TABLE IF NOT EXISTS `attendance_alerts` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `subject_id` BIGINT UNSIGNED NOT NULL,
    `course_id` BIGINT UNSIGNED NOT NULL,
    `semester_id` BIGINT UNSIGNED NOT NULL,
    `academic_year_id` BIGINT UNSIGNED NOT NULL,
    `alert_type` ENUM('GOOD', 'WARNING', 'CRITICAL') NOT NULL,
    `attendance_percentage_at_alert` DECIMAL(5,2) NOT NULL,
    `required_percentage` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
    `classes_held` INT UNSIGNED NOT NULL DEFAULT 0,
    `classes_attended` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `notification_id` BIGINT UNSIGNED NULL,
    `is_active` BOOLEAN NOT NULL DEFAULT TRUE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_att_alert_student_sub` (`student_id`, `subject_id`, `academic_year_id`, `is_active`),
    KEY `idx_att_alert_type` (`alert_type`, `created_at`),
    CONSTRAINT `fk_att_alert_student` FOREIGN KEY (`student_id`) REFERENCES `allowed_students` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_alert_subject` FOREIGN KEY (`subject_id`) REFERENCES `result_subjects_catalog` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_alert_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_alert_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_alert_ay` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_alert_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Attendance Audit Logs
CREATE TABLE IF NOT EXISTS `attendance_audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `attendance_record_id` BIGINT UNSIGNED NULL,
    `attendance_session_id` BIGINT UNSIGNED NULL,
    `previous_status` VARCHAR(20) NULL,
    `new_status` VARCHAR(20) NOT NULL,
    `changed_by_user_id` BIGINT UNSIGNED NULL,
    `reason` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_att_audit_record` (`attendance_record_id`, `created_at`),
    KEY `idx_att_audit_session` (`attendance_session_id`, `created_at`),
    CONSTRAINT `fk_att_audit_record` FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_att_audit_session` FOREIGN KEY (`attendance_session_id`) REFERENCES `attendance_sessions` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_att_audit_user` FOREIGN KEY (`changed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Attendance Correction Requests
CREATE TABLE IF NOT EXISTS `attendance_correction_requests` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `attendance_record_id` BIGINT UNSIGNED NOT NULL,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `subject_id` BIGINT UNSIGNED NOT NULL,
    `current_status` ENUM('PRESENT', 'ABSENT', 'LATE', 'LEAVE') NOT NULL,
    `requested_status` ENUM('PRESENT', 'ABSENT', 'LATE', 'LEAVE') NOT NULL,
    `reason` TEXT NOT NULL,
    `review_status` ENUM('PENDING', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'PENDING',
    `reviewer_user_id` BIGINT UNSIGNED NULL,
    `review_remarks` VARCHAR(255) NULL,
    `reviewed_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_att_corr_student` (`student_id`, `review_status`),
    KEY `idx_att_corr_subject` (`subject_id`, `review_status`),
    CONSTRAINT `fk_att_corr_record` FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_corr_student` FOREIGN KEY (`student_id`) REFERENCES `allowed_students` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_corr_subject` FOREIGN KEY (`subject_id`) REFERENCES `result_subjects_catalog` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_corr_reviewer` FOREIGN KEY (`reviewer_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
