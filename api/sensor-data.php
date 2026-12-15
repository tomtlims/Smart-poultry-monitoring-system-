<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        echo json_encode(['success' => false, 'message' => 'Only POST requests are accepted.']);
        exit;
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    if (!is_array($input) || $input === []) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Request body must be a JSON object or form data.']);
        exit;
    }

    $deviceIdRaw = $input['device_id'] ?? null;
    $temperatureRaw = $input['temperature'] ?? null;
    $humidityRaw = $input['humidity'] ?? null;

    if (!is_scalar($deviceIdRaw)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing or invalid device_id.']);
        exit;
    }

    $deviceId = trim((string) $deviceIdRaw);

    if ($deviceId === '' || strlen($deviceId) > 100 || !is_numeric($temperatureRaw) || !is_numeric($humidityRaw)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing or invalid temperature, humidity, or device_id.']);
        exit;
    }

    $temperature = (float) $temperatureRaw;
    $humidity = (float) $humidityRaw;

    if (is_nan($temperature) || is_infinite($temperature) || is_nan($humidity) || is_infinite($humidity)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Temperature and humidity must be finite numbers.']);
        exit;
    }

    if ($temperature < -40.0 || $temperature > 80.0 || $humidity < 0.0 || $humidity > 100.0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Temperature or humidity is outside the supported sensor range.']);
        exit;
    }

    $token = $_SERVER['HTTP_X_API_KEY'] ?? null;
    if (!is_string($token) || $token === '') {
        $token = $_SERVER['HTTP_X_API_TOKEN'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? null);
    }

    if (is_string($token) && preg_match('/Bearer\s+(.+)/i', $token, $matches)) {
        $token = trim($matches[1]);
    }

    $settings = getSettings();
    $expectedToken = trim((string) ($settings['api_token'] ?? DEFAULT_API_TOKEN));
    if ($expectedToken === '') {
        $expectedToken = DEFAULT_API_TOKEN;
    }

    if (!is_string($token) || $token === '' || !hash_equals($expectedToken, $token)) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized API access.']);
        exit;
    }

    $pdo = dbConnect();
    $stmt = $pdo->prepare('SELECT * FROM devices WHERE device_id = ? LIMIT 1');
    $stmt->execute([$deviceId]);
    $device = $stmt->fetch();

    if (!$device) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Device is not registered in the system.']);
        exit;
    }

    $status = getOverallStatus($temperature, $humidity, $settings);
    $stmt = $pdo->prepare('INSERT INTO sensor_data (temperature, humidity, status, device_id, recorded_at) VALUES (?, ?, ?, ?, NOW())');
    $stmt->execute([$temperature, $humidity, $status['status'], $deviceId]);

    $recordedAtStmt = $pdo->prepare('SELECT recorded_at FROM sensor_data WHERE id = ? LIMIT 1');
    $recordedAtStmt->execute([$pdo->lastInsertId()]);
    $recordedAt = $recordedAtStmt->fetchColumn() ?: date('Y-m-d H:i:s');

    // Optional device diagnostics reported by the ESP32 (actual GPIO states).
    $fanStatus = strtoupper(trim((string) ($input['fan_status'] ?? '')));
    $fanStatus = in_array($fanStatus, ['ON', 'OFF'], true) ? $fanStatus : null;
    $buzzerStatus = array_key_exists('buzzer_output', $input) ? (!empty($input['buzzer_output']) ? 1 : 0) : null;
    $fanDemand = strtoupper(trim((string) ($input['fan_demand'] ?? '')));
    $fanDemand = in_array($fanDemand, ['NONE', 'TEMP', 'HUMIDITY', 'BOTH'], true) ? $fanDemand : null;
    $buzzerTestActive = array_key_exists('buzzer_test_active', $input) ? (!empty($input['buzzer_test_active']) ? 1 : 0) : null;
    $fanTestStatusRaw = strtoupper(trim((string) ($input['fan_test_status'] ?? '')));
    $fanTestStatus = in_array($fanTestStatusRaw, ['IDLE', 'RUNNING', 'COMPLETED'], true) ? $fanTestStatusRaw : null;

    $pdo->prepare('UPDATE devices SET status = ?, last_seen = NOW(), fan_status = COALESCE(?, fan_status), buzzer_status = COALESCE(?, buzzer_status), fan_demand = COALESCE(?, fan_demand), buzzer_test_active = COALESCE(?, buzzer_test_active), fan_test_status = COALESCE(?, fan_test_status) WHERE device_id = ?')
        ->execute(['ONLINE', $fanStatus, $buzzerStatus, $fanDemand, $buzzerTestActive, $fanTestStatus, $deviceId]);

    evaluateEnvironmentalAlarms($temperature, $humidity, $deviceId, $settings);
    evaluateConnectionAlarm();

    $alarmEnabled = !empty($settings['alarm_enabled']);
    $temperatureAlarm = hasActiveAlarmCategory('TEMPERATURE', $deviceId);
    $humidityAlarm = hasActiveAlarmCategory('HUMIDITY', $deviceId);
    $environmentalAlarm = $temperatureAlarm || $humidityAlarm;
    // The buzzer sounds only for UNACKNOWLEDGED environmental alarms.
    // Acknowledged alarms remain visible warnings but stay silent until the
    // condition clears; a new ACTIVE alarm re-triggers the buzzer.
    $buzzer = hasUnacknowledgedEnvironmentalAlarm($deviceId);
    $buzzerSilenced = $environmentalAlarm && !$buzzer;
    $buzzerTest = getBuzzerTestPending();
    if ($buzzerTest) {
        setBuzzerTestPending(false);
    }

    // Fan test command: delivered once, only while fresh (<= 60 s old) so a
    // stale request is rejected instead of firing a surprise relay test.
    $fanTest = false;
    if (getFanTestPending()) {
        $fanTestAge = getFanTestRequestAge();
        if ($fanTestAge !== null && $fanTestAge <= 60) {
            $fanTest = true;
        }
        setFanTestPending(false);
    }

    // Fan command channel: the ESP32 applies fan_mode and these hysteresis
    // thresholds locally, so ventilation keeps working without Wi-Fi.
    // Temp demand: ON at/above high_temperature, OFF at/below high-2C.
    // Humidity demand: ON at/above high_humidity (70%), OFF at/below
    // high_humidity - 5% (65%) - dedicated fan recovery margin.
    $fanThresholds = [
        'temp_on'  => (float) $settings['high_temperature'],
        'temp_off' => (float) $settings['high_temperature'] - 2.0,
        'hum_on'   => (float) $settings['high_humidity'],
        'hum_off'  => (float) $settings['high_humidity'] - 5.0,
    ];

    echo json_encode([
        'success' => true,
        'message' => 'Sensor data recorded successfully',
        'status' => $status['status'],
        'temperature' => $temperature,
        'humidity' => $humidity,
        'device_id' => $deviceId,
        'recorded_at' => $recordedAt,
        'alarm_enabled' => $alarmEnabled,
        'temperature_alarm' => $temperatureAlarm,
        'humidity_alarm' => $humidityAlarm,
        'environmental_alarm' => $environmentalAlarm,
        'buzzer' => $buzzer,
        'buzzer_silenced' => $buzzerSilenced,
        'buzzer_test' => $buzzerTest,
        'fan_test' => $fanTest,
        'fan_mode' => $settings['fan_mode'] ?? 'AUTO',
        'fan_thresholds' => $fanThresholds,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
