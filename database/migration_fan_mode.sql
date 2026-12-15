SET @col := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'settings'
      AND COLUMN_NAME = 'fan_mode'
);

SET @sql := IF(
    @col = 0,
    'ALTER TABLE `settings` ADD COLUMN `fan_mode` VARCHAR(20) NOT NULL DEFAULT ''AUTO'' AFTER `buzzer_test_pending`',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
