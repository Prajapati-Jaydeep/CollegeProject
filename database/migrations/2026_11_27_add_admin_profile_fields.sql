-- Canonical administrator profile fields are stored on users.
-- These statements are safe to run repeatedly on the current CQ2 schema.
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `phone` VARCHAR(25) NULL AFTER `avatar`,
    ADD COLUMN IF NOT EXISTS `bio` TEXT NULL AFTER `phone`,
    ADD COLUMN IF NOT EXISTS `designation` VARCHAR(100) NULL AFTER `bio`,
    ADD COLUMN IF NOT EXISTS `department` VARCHAR(150) NULL AFTER `designation`,
    ADD COLUMN IF NOT EXISTS `expertise` VARCHAR(255) NULL AFTER `department`;
