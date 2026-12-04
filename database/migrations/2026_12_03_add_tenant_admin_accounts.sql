CREATE TABLE IF NOT EXISTS `tenant_admin_accounts` (
  `email` VARCHAR(254) NOT NULL,
  `college_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`email`,`college_id`),
  KEY `idx_tenant_admin_college` (`college_id`),
  CONSTRAINT `fk_tenant_admin_college`
    FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
