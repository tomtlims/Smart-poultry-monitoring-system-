SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'fan_status');
SET @s1 := IF(@c1 = 0, 'ALTER TABLE `devices` ADD COLUMN `fan_status` VARCHAR(10) NULL AFTER `last_seen`', 'SELECT 1');
PREPARE st1 FROM @s1; EXECUTE st1; DEALLOCATE PREPARE st1;

SET @c2 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'buzzer_status');
SET @s2 := IF(@c2 = 0, 'ALTER TABLE `devices` ADD COLUMN `buzzer_status` TINYINT(1) NULL AFTER `fan_status`', 'SELECT 1');
PREPARE st2 FROM @s2; EXECUTE st2; DEALLOCATE PREPARE st2;

SET @c3 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'fan_demand');
SET @s3 := IF(@c3 = 0, 'ALTER TABLE `devices` ADD COLUMN `fan_demand` VARCHAR(20) NULL AFTER `buzzer_status`', 'SELECT 1');
PREPARE st3 FROM @s3; EXECUTE st3; DEALLOCATE PREPARE st3;

SET @c4 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'buzzer_test_active');
SET @s4 := IF(@c4 = 0, 'ALTER TABLE `devices` ADD COLUMN `buzzer_test_active` TINYINT(1) NULL AFTER `fan_demand`', 'SELECT 1');
PREPARE st4 FROM @s4; EXECUTE st4; DEALLOCATE PREPARE st4;
