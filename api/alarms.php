<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

function alarmPayload(array $alarm): array
{
    return [
        'id' => (int) $alarm['id'],
        'alarm_key' => $alarm['alarm_key'],
        'category' => $alarm['category'],
        'alarm_type' => $alarm['alarm_type'],
        'severity' => $alarm['severity'],
        'color' => $alarm['color'],
        'message' => $alarm['message'],
        'metric_value' => $alarm['metric_value'] !== null ? (float) $alarm['metric_value'] : null,
        'threshold' => $alarm['threshold'] !== null ? (float) $alarm['threshold'] : null,
        'temperature' => $alarm['temperature'] !== null ? (float) $alarm['temperature'] : null,
        'humidity' => $alarm['humidity'] !== null ? (float) $alarm['humidity'] : null,
        'device_id' => $alarm['device_id'],
        'status' => $alarm['status'],
        'status_label' => ucfirst(strtolower($alarm['status'])),
        'triggered_at' => $alarm['triggered_at'],
        'triggered_display' => formatDateTime($alarm['triggered_at']),
        'acknowledged_at' => $alarm['acknowledged_at'],
        'cleared_at' => $alarm['cleared_at'],
    ];
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_SESSION['admin_logged_in'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Authentication required.']);
            exit;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $action = $input['action'] ?? '';
        $alarmId = (int) ($input['alarm_id'] ?? 0);

        if ($action === 'set_alarm_enabled') {
            ensureDefaultSettings();
            setAlarmEnabled(!empty($input['enabled']));
            echo json_encode(['success' => true, 'alarm_enabled' => !empty($input['enabled'])]);
            exit;
        }

        if ($action === 'test_buzzer') {
            ensureDefaultSettings();
            setBuzzerTestPending(true);
            echo json_encode(['success' => true, 'message' => 'Buzzer test requested.']);
            exit;
        }

        if ($action === 'set_fan_mode') {
            ensureDefaultSettings();
            setFanMode((string) ($input['fan_mode'] ?? 'AUTO'));
            echo json_encode(['success' => true, 'fan_mode' => getSettings()['fan_mode'] ?? 'AUTO']);
            exit;
        }

        if ($action === 'test_fan') {
            ensureDefaultSettings();
            setFanTestPending(true);
            echo json_encode(['success' => true, 'message' => 'Fan test requested. The ESP32 will run a 5-second relay test on its next reading upload.']);
            exit;
        }

        if ($action === 'acknowledge_environmental') {
            ensureDefaultSettings();
            // Acknowledge every ACTIVE environmental alarm at once. The alarms
            // remain visible as warnings; only the buzzer is silenced.
            $stmt = dbConnect()->prepare("UPDATE alarm_events SET status = 'ACKNOWLEDGED', acknowledged_at = NOW() WHERE status = 'ACTIVE' AND category IN ('TEMPERATURE','HUMIDITY')");
            $stmt->execute();
            echo json_encode(['success' => true, 'acknowledged' => $stmt->rowCount(), 'message' => 'Environmental alarms acknowledged. Buzzer silenced; warnings remain active.']);
            exit;
        }

        if ($action === 'acknowledge' && $alarmId > 0 && acknowledgeAlarmEvent($alarmId)) {
            echo json_encode(['success' => true, 'message' => 'Alarm acknowledged.']);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid alarm action.']);
        exit;
    }

    $latest = getLatestReading();
    $settings = getSettings();
    if ($latest) {
        evaluateEnvironmentalAlarms((float) $latest['temperature'], (float) $latest['humidity'], $latest['device_id'] ?? ($settings['device_name'] ?? 'POULTRY-001'), $settings);
    }
    $connection = getConnectionStatus();
    evaluateConnectionAlarm($connection);

    $active = array_map('alarmPayload', getActiveAlarmEvents());
    $history = array_map('alarmPayload', getAlarmHistory(12));

    echo json_encode([
        'success' => true,
        'connection' => $connection,
        'active' => $active,
        'history' => $history,
        'active_count' => count($active),
        'alarm_enabled' => !empty($settings['alarm_enabled']),
        'fan_mode' => $settings['fan_mode'] ?? 'AUTO',
        'fan_test_status' => currentDeviceInfo()['fan_test_status'] ?? null,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
