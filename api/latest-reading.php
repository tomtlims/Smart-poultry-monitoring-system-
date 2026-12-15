<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $latest = getLatestReading();
    $settings = getSettings();
    $device = currentDeviceInfo();

    if ($latest) {
        evaluateEnvironmentalAlarms((float) $latest['temperature'], (float) $latest['humidity'], $latest['device_id'] ?? $device['device_id'], $settings);
    }

    $connection = getConnectionStatus();
    evaluateConnectionAlarm($connection);
    $activeAlarms = getActiveAlarmEvents();

    if (!$latest) {
        echo json_encode([
            'success' => true,
            'has_data' => false,
            'temperature_display' => '—',
            'humidity_display' => '—',
            'temperature_category' => 'No data',
            'humidity_category' => 'No data',
            'temperature_badge_class' => 'secondary',
            'humidity_badge_class' => 'secondary',
            'last_update' => 'No data',
            'sensor_status' => $connection['status'],
            'sensor_status_message' => $connection['message'],
            'sensor_badge_class' => $connection['badge_class'],
            'connection_status' => $connection['status'],
            'connection_age_seconds' => $connection['age_seconds'],
            'connection_last_seen' => $connection['last_seen'],
            'active_alarm_count' => count($activeAlarms),
            'environmental_status' => 'NO DATA',
            'environmental_message' => 'No reading available yet.',
            'overview_class' => 'normal',
            'device_name' => $device['device_name'] ?? ($settings['device_name'] ?? 'POULTRY-001'),
            'location' => $device['location'] ?? ($settings['location'] ?? 'Poultry House 1'),
            'fan_status' => $device['fan_status'] ?? null,
            'buzzer_status' => $device['buzzer_status'] ?? null,
            'fan_demand' => $device['fan_demand'] ?? null,
            'buzzer_test_active' => $device['buzzer_test_active'] ?? null,
            'fan_test_status' => $device['fan_test_status'] ?? null,
        ]);
        exit;
    }

    $temperature = (float) $latest['temperature'];
    $humidity = (float) $latest['humidity'];
    $overall = getOverallStatus($temperature, $humidity, $settings);
    $temperatureCategory = getTemperatureCategory($temperature, $settings);
    $humidityCategory = getHumidityCategory($humidity, $settings);

    $overviewClass = 'normal';
    if ($overall['status'] === 'CRITICAL') {
        $overviewClass = 'critical';
    } elseif ($overall['status'] === 'WARNING' || $overall['status'] === 'COLD') {
        $overviewClass = 'warning';
    }

    echo json_encode([
        'success' => true,
        'has_data' => true,
        'temperature' => $temperature,
        'humidity' => $humidity,
        'temperature_display' => number_format($temperature, 1) . '°C',
        'humidity_display' => number_format($humidity, 0) . '%',
        'temperature_category' => $temperatureCategory,
        'humidity_category' => $humidityCategory,
        'temperature_badge_class' => getStatusBadge($temperatureCategory),
        'humidity_badge_class' => getStatusBadge($humidityCategory),
        'last_update' => formatDateTime($latest['recorded_at']),
        'recorded_at' => $latest['recorded_at'],
        'sensor_status' => $connection['status'],
        'sensor_status_message' => $connection['message'],
        'sensor_badge_class' => $connection['badge_class'],
        'connection_status' => $connection['status'],
        'connection_age_seconds' => $connection['age_seconds'],
        'connection_last_seen' => $connection['last_seen'],
        'active_alarm_count' => count($activeAlarms),
        'environmental_status' => $overall['status'],
        'environmental_message' => $overall['message'],
        'overview_class' => $overviewClass,
        'device_name' => $device['device_name'] ?? ($settings['device_name'] ?? 'POULTRY-001'),
        'location' => $device['location'] ?? ($settings['location'] ?? 'Poultry House 1'),
        'fan_status' => $device['fan_status'] ?? null,
        'buzzer_status' => $device['buzzer_status'] ?? null,
        'fan_demand' => $device['fan_demand'] ?? null,
        'buzzer_test_active' => $device['buzzer_test_active'] ?? null,
        'fan_test_status' => $device['fan_test_status'] ?? null,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
