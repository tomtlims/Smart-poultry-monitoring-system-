CREATE DATABASE IF NOT EXISTS iot_monitor;
USE iot_monitor;

CREATE TABLE IF NOT EXISTS devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(100) NOT NULL UNIQUE,
    device_name VARCHAR(100) NOT NULL,
    location VARCHAR(200) NOT NULL,
    status ENUM('ONLINE', 'OFFLINE') NOT NULL DEFAULT 'ONLINE',
    last_seen DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_device_id (device_id),
    INDEX idx_status (status)
);

CREATE TABLE IF NOT EXISTS sensor_data (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    temperature DECIMAL(5,2) NOT NULL,
    humidity DECIMAL(5,2) NOT NULL,
    status VARCHAR(50) NOT NULL,
    device_id VARCHAR(100) NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_device_id (device_id),
    INDEX idx_recorded_at (recorded_at),
    INDEX idx_status (status)
);

CREATE TABLE IF NOT EXISTS alerts (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    alert_type VARCHAR(100) NOT NULL,
    severity VARCHAR(30) NOT NULL,
    message TEXT NOT NULL,
    temperature DECIMAL(5,2) NULL,
    humidity DECIMAL(5,2) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_alert_type (alert_type),
    INDEX idx_created_at (created_at),
    INDEX idx_is_read (is_read)
);

CREATE TABLE IF NOT EXISTS alarm_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    alarm_key VARCHAR(80) NOT NULL,
    category VARCHAR(30) NOT NULL,
    alarm_type VARCHAR(80) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'warning',
    color VARCHAR(20) NOT NULL DEFAULT 'amber',
    message TEXT NOT NULL,
    metric_value DECIMAL(10,2) NULL,
    threshold DECIMAL(10,2) NULL,
    temperature DECIMAL(5,2) NULL,
    humidity DECIMAL(5,2) NULL,
    device_id VARCHAR(100) NULL,
    status ENUM('ACTIVE', 'ACKNOWLEDGED', 'CLEARED') NOT NULL DEFAULT 'ACTIVE',
    triggered_at DATETIME NOT NULL,
    acknowledged_at DATETIME NULL,
    cleared_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_alarm_key (alarm_key),
    INDEX idx_status (status),
    INDEX idx_triggered_at (triggered_at),
    INDEX idx_device_id (device_id)
);

CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    low_temperature DECIMAL(5,2) NOT NULL DEFAULT 18.00,
    high_temperature DECIMAL(5,2) NOT NULL DEFAULT 30.00,
    low_humidity DECIMAL(5,2) NOT NULL DEFAULT 40.00,
    high_humidity DECIMAL(5,2) NOT NULL DEFAULT 70.00,
    device_name VARCHAR(100) NOT NULL DEFAULT 'POULTRY-001',
    location VARCHAR(200) NOT NULL DEFAULT 'Poultry House 1',
    api_token VARCHAR(255) NOT NULL DEFAULT 'YOUR_API_TOKEN',
    data_refresh_interval INT NOT NULL DEFAULT 15000,
    alarm_enabled TINYINT(1) NOT NULL DEFAULT 1,
    buzzer_test_pending TINYINT(1) NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_updated_at (updated_at)
);

CREATE TABLE IF NOT EXISTS admin_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO settings (low_temperature, high_temperature, low_humidity, high_humidity, device_name, location, api_token, data_refresh_interval, updated_at)
VALUES (18.00, 30.00, 40.00, 70.00, 'POULTRY-001', 'Poultry House 1', 'YOUR_API_TOKEN', 15000, NOW())
ON DUPLICATE KEY UPDATE id = id;

INSERT INTO devices (device_id, device_name, location, status, last_seen)
VALUES ('POULTRY-001', 'POULTRY-001', 'Poultry House 1', 'ONLINE', NOW())
ON DUPLICATE KEY UPDATE device_name = VALUES(device_name), location = VALUES(location), status = VALUES(status), last_seen = VALUES(last_seen);

INSERT INTO admin_users (username, password_hash, created_at)
VALUES ('admin', '$2y$10$D9K8ZgM9vA5wS1k1bTzA9e03r8jO9sE3TG96WQ4mQ0VjDaE7m.6GC', NOW())
ON DUPLICATE KEY UPDATE username = username;
