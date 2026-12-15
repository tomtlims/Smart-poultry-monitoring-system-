SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'fan_test_pending');
SET @s1 := IF(@c1 = 0, 'ALTER TABLE `settings` ADD COLUMN `fan_test_pending` TINYINT(1) NOT NULL DEFAULT 0 AFTER `fan_mode`', 'SELECT 1');
PREPARE st1 FROM @s1; EXECUTE st1; DEALLOCATE PREPARE st1;

SET @c2 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'fan_test_requested_at');
SET @s2 := IF(@c2 = 0, 'ALTER TABLE `settings` ADD COLUMN `fan_test_requested_at` DATETIME NULL AFTER `fan_test_pending`', 'SELECT 1');
PREPARE st2 FROM @s2; EXECUTE st2; DEALLOCATE PREPARE st2;

SET @c3 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'fan_test_status');
SET @s3 := IF(@c3 = 0, 'ALTER TABLE `devices` ADD COLUMN `fan_test_status` VARCHAR(20) NULL AFTER `buzzer_test_active`', 'SELECT 1');
PREPARE st3 FROM @s3; EXECUTE st3; DEALLOCATE PREPARE st3;
