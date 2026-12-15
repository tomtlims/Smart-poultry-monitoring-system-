SET @col := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'settings'
      AND COLUMN_NAME = 'alarm_enabled'
);

SET @sql := IF(
    @col = 0,
    'ALTER TABLE `settings` ADD COLUMN `alarm_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `data_refresh_interval`',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
