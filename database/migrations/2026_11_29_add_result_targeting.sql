-- CQ² result announcement targeting and notification metadata

ALTER TABLE `result_announcements`
    ADD COLUMN IF NOT EXISTS `title` VARCHAR(150) NULL AFTER `id`,
    ADD COLUMN IF NOT EXISTS `announcement_type` VARCHAR(40) NOT NULL DEFAULT 'IMPORTANT_NOTICE' AFTER `title`,
    ADD COLUMN IF NOT EXISTS `target_type` VARCHAR(30) NOT NULL DEFAULT 'COURSE_SEMESTER' AFTER `announcement_type`,
    ADD INDEX IF NOT EXISTS `idx_result_announcement_status` (`status`, `visible`, `course`, `semester`);

CREATE TABLE IF NOT EXISTS `result_announcement_targets` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `announcement_id` BIGINT UNSIGNED NOT NULL,
    `student_id` BIGINT UNSIGNED NULL,
    `course` VARCHAR(120) NULL,
    `semester` TINYINT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_announcement_target_student` (`announcement_id`, `student_id`, `course`, `semester`),
    KEY `idx_announcement_target_course_semester` (`announcement_id`, `course`, `semester`),
    CONSTRAINT `fk_announcement_target_announcement`
        FOREIGN KEY (`announcement_id`) REFERENCES `result_announcements` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_announcement_target_student`
        FOREIGN KEY (`student_id`) REFERENCES `allowed_students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `notifications`
    ADD COLUMN IF NOT EXISTS `title` VARCHAR(150) NULL AFTER `type`,
    ADD COLUMN IF NOT EXISTS `related_url` VARCHAR(255) NULL AFTER `title`,
    ADD INDEX IF NOT EXISTS `idx_notification_recipient_created` (`recipient_id`, `created_at`);
