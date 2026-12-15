SET @col := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'settings'
      AND COLUMN_NAME = 'buzzer_test_pending'
);

SET @sql := IF(
    @col = 0,
    'ALTER TABLE `settings` ADD COLUMN `buzzer_test_pending` TINYINT(1) NOT NULL DEFAULT 0 AFTER `alarm_enabled`',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
