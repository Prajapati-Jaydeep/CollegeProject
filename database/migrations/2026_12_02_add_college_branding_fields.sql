ALTER TABLE `colleges`
    ADD COLUMN IF NOT EXISTS `tagline` VARCHAR(180) NULL AFTER `institution_display_name`,
    ADD COLUMN IF NOT EXISTS `primary_color` CHAR(7) NOT NULL DEFAULT '#2E69FF' AFTER `logo_path`,
    ADD COLUMN IF NOT EXISTS `secondary_color` CHAR(7) NOT NULL DEFAULT '#1F2937' AFTER `primary_color`;

UPDATE `colleges`
SET `primary_color` = CASE
        WHEN JSON_UNQUOTE(JSON_EXTRACT(`brand_settings`, '$.primary')) REGEXP '^#[0-9A-Fa-f]{6}$'
        THEN JSON_UNQUOTE(JSON_EXTRACT(`brand_settings`, '$.primary'))
        ELSE `primary_color`
    END,
    `secondary_color` = CASE
        WHEN JSON_UNQUOTE(JSON_EXTRACT(`brand_settings`, '$.secondary')) REGEXP '^#[0-9A-Fa-f]{6}$'
        THEN JSON_UNQUOTE(JSON_EXTRACT(`brand_settings`, '$.secondary'))
        ELSE `secondary_color`
    END
WHERE `brand_settings` IS NOT NULL;
