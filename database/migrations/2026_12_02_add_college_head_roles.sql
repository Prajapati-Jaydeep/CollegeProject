ALTER TABLE `users`
    MODIFY COLUMN `role` ENUM('student','admin','faculty','college_head','COLLEGE_HEAD_ADMIN','COLLEGE_ADMIN','PLATFORM_SUPER_ADMIN') NOT NULL DEFAULT 'student';

ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `head_admin_id` BIGINT UNSIGNED NULL AFTER `department`,
    ADD INDEX IF NOT EXISTS `idx_user_head_scope` (`head_admin_id`,`role`,`is_active`);

UPDATE `users`
SET `role` = 'college_head'
WHERE `role` IN ('COLLEGE_HEAD_ADMIN','COLLEGE_HEAD');
