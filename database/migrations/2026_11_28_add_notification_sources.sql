ALTER TABLE `notifications`
    ADD COLUMN `source_type` VARCHAR(30) NULL AFTER `type`,
    ADD COLUMN `source_id` BIGINT UNSIGNED NULL AFTER `source_type`,
    ADD UNIQUE KEY `uq_notification_recipient_source` (`recipient_id`, `source_type`, `source_id`);
