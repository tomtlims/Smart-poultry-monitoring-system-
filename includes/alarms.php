<?php

function getConnectionStatus(): array
{
    $pdo = dbConnect();
    $settings = getSettings();
    $latest = getLatestReading();
    $deviceId = $latest['device_id'] ?? ($settings['device_name'] ?? 'POULTRY-001');

    $stmt = $pdo->prepare('SELECT last_seen, TIMESTAMPDIFF(SECOND, last_seen, NOW()) AS age_seconds FROM devices WHERE device_id = ? LIMIT 1');
    $stmt->execute([$deviceId]);
    $device = $stmt->fetch();

    $lastSeen = $device['last_seen'] ?? null;
    $age = isset($device['age_seconds']) ? (int) $device['age_seconds'] : null;

    if (($lastSeen === null || $age === null) && $latest) {
        $fallback = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, ?, NOW()) AS age_seconds');
        $fallback->execute([$latest['recorded_at']]);
        $age = $fallback->fetchColumn();
        $age = $age === false || $age === null ? null : (int) $age;
        $lastSeen = $lastSeen ?? $latest['recorded_at'];
    }

    if ($lastSeen === null || $age === null) {
        return ['status' => 'OFFLINE', 'age_seconds' => null, 'last_seen' => null, 'device_id' => $deviceId, 'message' => 'No ESP32 reading has been received yet.', 'badge_class' => getStatusBadge('OFFLINE'), 'color' => 'red', 'severity' => 'critical'];
    }
    if ($age <= 20) {
        return ['status' => 'ONLINE', 'age_seconds' => $age, 'last_seen' => $lastSeen, 'device_id' => $deviceId, 'message' => 'ESP32 reading received within the expected interval.', 'badge_class' => getStatusBadge('ONLINE'), 'color' => 'green', 'severity' => 'normal'];
    }
    if ($age < 30) {
        return ['status' => 'ONLINE', 'age_seconds' => $age, 'last_seen' => $lastSeen, 'device_id' => $deviceId, 'message' => 'Latest reading is still recent.', 'badge_class' => getStatusBadge('ONLINE'), 'color' => 'green', 'severity' => 'normal'];
    }
    if ($age < 60) {
        return ['status' => 'CONNECTION WARNING', 'age_seconds' => $age, 'last_seen' => $lastSeen, 'device_id' => $deviceId, 'message' => 'No new ESP32 reading for ' . $age . ' seconds.', 'badge_class' => getStatusBadge('CONNECTION WARNING'), 'color' => 'orange', 'severity' => 'warning'];
    }

    return ['status' => 'OFFLINE', 'age_seconds' => $age, 'last_seen' => $lastSeen, 'device_id' => $deviceId, 'message' => 'No new ESP32 reading for ' . $age . ' seconds.', 'badge_class' => getStatusBadge('OFFLINE'), 'color' => 'red', 'severity' => 'critical'];
}

function findActiveAlarmEvent(string $alarmKey): ?array
{
    $stmt = dbConnect()->prepare("SELECT * FROM alarm_events WHERE alarm_key = ? AND status IN ('ACTIVE','ACKNOWLEDGED') ORDER BY id DESC LIMIT 1");
    $stmt->execute([$alarmKey]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function triggerAlarmEvent(string $alarmKey, string $category, string $alarmType, string $severity, string $color, string $message, ?float $metricValue, ?float $threshold, ?float $temperature, ?float $humidity, ?string $deviceId): void
{
    dbConnect()->prepare('INSERT INTO alarm_events (alarm_key, category, alarm_type, severity, color, message, metric_value, threshold, temperature, humidity, device_id, status, triggered_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "ACTIVE", NOW())')
        ->execute([$alarmKey, $category, $alarmType, $severity, $color, $message, $metricValue, $threshold, $temperature, $humidity, $deviceId]);
    addAlert($alarmType, $message, $severity, $temperature, $humidity);
}

function clearAlarmEvent(array $alarm): void
{
    dbConnect()->prepare("UPDATE alarm_events SET status = 'CLEARED', cleared_at = NOW() WHERE id = ?")->execute([(int) $alarm['id']]);
    addAlert($alarm['alarm_type'] . '_CLEARED', $alarm['alarm_type'] . ' alarm cleared.', 'info', $alarm['temperature'] !== null ? (float) $alarm['temperature'] : null, $alarm['humidity'] !== null ? (float) $alarm['humidity'] : null);
}

function evaluateEnvironmentalAlarms(float $temperature, float $humidity, ?string $deviceId, ?array $settings = null): void
{
    $settings = $settings ?? getSettings();
    $lowTemp = (float) ($settings['low_temperature'] ?? 18.00);
    $highTemp = (float) ($settings['high_temperature'] ?? 30.00);
    $lowHumidity = (float) ($settings['low_humidity'] ?? 40.00);
    $highHumidity = (float) ($settings['high_humidity'] ?? 70.00);

    $checks = [
        'HIGH_TEMPERATURE' => ['category' => 'TEMPERATURE', 'value' => $temperature, 'threshold' => $highTemp, 'hysteresis' => ALARM_HYSTERESIS_TEMPERATURE, 'direction' => 'high', 'severity' => 'critical', 'color' => 'red', 'message' => 'High temperature alarm: ' . number_format($temperature, 1) . '°C exceeded ' . number_format($highTemp, 1) . '°C.'],
        'LOW_TEMPERATURE' => ['category' => 'TEMPERATURE', 'value' => $temperature, 'threshold' => $lowTemp, 'hysteresis' => ALARM_HYSTERESIS_TEMPERATURE, 'direction' => 'low', 'severity' => 'info', 'color' => 'blue', 'message' => 'Low temperature alarm: ' . number_format($temperature, 1) . '°C is below ' . number_format($lowTemp, 1) . '°C.'],
        'HIGH_HUMIDITY' => ['category' => 'HUMIDITY', 'value' => $humidity, 'threshold' => $highHumidity, 'hysteresis' => ALARM_HYSTERESIS_HUMIDITY, 'direction' => 'high', 'severity' => 'critical', 'color' => 'red', 'message' => 'High humidity alarm: ' . number_format($humidity, 1) . '% exceeded ' . number_format($highHumidity, 1) . '%.'],
        'LOW_HUMIDITY' => ['category' => 'HUMIDITY', 'value' => $humidity, 'threshold' => $lowHumidity, 'hysteresis' => ALARM_HYSTERESIS_HUMIDITY, 'direction' => 'low', 'severity' => 'info', 'color' => 'blue', 'message' => 'Low humidity alarm: ' . number_format($humidity, 1) . '% is below ' . number_format($lowHumidity, 1) . '%.'],
        // Escalation: a distinct alarm event that re-activates the buzzer when
        // humidity rises HUMIDITY_ESCALATION_MARGIN above the high threshold,
        // even if the base HIGH_HUMIDITY alarm was acknowledged. It clears at
        // its own hysteresis band and never duplicates rows per sensor POST.
        'HUMIDITY_ESCALATION' => ['category' => 'HUMIDITY', 'value' => $humidity, 'threshold' => $highHumidity + HUMIDITY_ESCALATION_MARGIN, 'hysteresis' => ALARM_HYSTERESIS_HUMIDITY, 'direction' => 'high', 'severity' => 'critical', 'color' => 'red', 'message' => 'Humidity escalation: ' . number_format($humidity, 1) . '% exceeded escalation level ' . number_format($highHumidity + HUMIDITY_ESCALATION_MARGIN, 1) . '%.'],
    ];

    $pdo = dbConnect();
    foreach ($checks as $alarmKey => $check) {
        $isHigh = $check['direction'] === 'high';
        $breach = $isHigh ? $check['value'] > $check['threshold'] : $check['value'] < $check['threshold'];
        $clearLevel = $isHigh ? $check['threshold'] - $check['hysteresis'] : $check['threshold'] + $check['hysteresis'];
        $shouldClear = $isHigh ? $check['value'] <= $clearLevel : $check['value'] >= $clearLevel;
        $active = findActiveAlarmEvent($alarmKey);

        if ($breach && !$active) {
            triggerAlarmEvent($alarmKey, $check['category'], $alarmKey, $check['severity'], $check['color'], $check['message'], $check['value'], $check['threshold'], $temperature, $humidity, $deviceId);
        } elseif ($active && $shouldClear) {
            clearAlarmEvent($active);
        } elseif ($breach && $active) {
            $pdo->prepare('UPDATE alarm_events SET metric_value = ?, threshold = ?, message = ?, temperature = ?, humidity = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$check['value'], $check['threshold'], $check['message'], $temperature, $humidity, (int) $active['id']]);
        }
    }
}

function evaluateConnectionAlarm(?array $connection = null): void
{
    $connection = $connection ?? getConnectionStatus();
    $latest = getLatestReading();
    $temperature = $latest ? (float) $latest['temperature'] : null;
    $humidity = $latest ? (float) $latest['humidity'] : null;
    $deviceId = $connection['device_id'] ?? null;
    $age = $connection['age_seconds'] ?? null;
    $warning = findActiveAlarmEvent('CONNECTION_WARNING');
    $offline = findActiveAlarmEvent('CONNECTION_OFFLINE');

    if ($connection['status'] === 'ONLINE') {
        if ($warning) clearAlarmEvent($warning);
        if ($offline) clearAlarmEvent($offline);
        return;
    }

    if ($connection['status'] === 'CONNECTION WARNING') {
        $message = 'ESP32 connection warning: no new reading for ' . ($age ?? 0) . ' seconds.';
        if (!$warning) {
            triggerAlarmEvent('CONNECTION_WARNING', 'CONNECTION', 'CONNECTION_WARNING', 'warning', 'orange', $message, $age, 30.0, $temperature, $humidity, $deviceId);
        } else {
            dbConnect()->prepare('UPDATE alarm_events SET metric_value = ?, message = ?, temperature = ?, humidity = ?, updated_at = NOW() WHERE id = ?')->execute([$age, $message, $temperature, $humidity, (int) $warning['id']]);
        }
        if ($offline) clearAlarmEvent($offline);
        return;
    }

    $message = 'ESP32 offline: no new reading for ' . ($age ?? 0) . ' seconds.';
    if (!$offline) {
        triggerAlarmEvent('CONNECTION_OFFLINE', 'CONNECTION', 'CONNECTION_OFFLINE', 'critical', 'red', $message, $age, 60.0, $temperature, $humidity, $deviceId);
    } else {
        dbConnect()->prepare('UPDATE alarm_events SET metric_value = ?, message = ?, temperature = ?, humidity = ?, updated_at = NOW() WHERE id = ?')->execute([$age, $message, $temperature, $humidity, (int) $offline['id']]);
    }
    if ($warning) clearAlarmEvent($warning);
}

function hasActiveAlarmCategory(string $category, ?string $deviceId = null): bool
{
    $sql = "SELECT COUNT(*) FROM alarm_events WHERE category = ? AND status IN ('ACTIVE','ACKNOWLEDGED')";
    $params = [$category];
    if ($deviceId !== null) {
        $sql .= ' AND device_id = ?';
        $params[] = $deviceId;
    }
    $stmt = dbConnect()->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn() > 0;
}

function hasActiveEnvironmentalAlarm(?string $deviceId = null): bool
{
    return hasActiveAlarmCategory('TEMPERATURE', $deviceId) || hasActiveAlarmCategory('HUMIDITY', $deviceId);
}

// True only while an environmental alarm is ACTIVE (not yet acknowledged).
// ACKNOWLEDGED alarms still count as active warnings but must not drive the buzzer.
function hasUnacknowledgedEnvironmentalAlarm(?string $deviceId = null): bool
{
    $sql = "SELECT COUNT(*) FROM alarm_events WHERE status = 'ACTIVE' AND category IN ('TEMPERATURE','HUMIDITY')";
    $params = [];
    if ($deviceId !== null) {
        $sql .= ' AND device_id = ?';
        $params[] = $deviceId;
    }
    $stmt = dbConnect()->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn() > 0;
}

function setAlarmEnabled(int $enabled): void
{
    $settings = getSettings();
    dbConnect()->prepare('UPDATE settings SET alarm_enabled = ?, updated_at = NOW() WHERE id = ?')->execute([$enabled ? 1 : 0, (int) ($settings['id'] ?? 1)]);
}

function setFanMode(string $mode): void
{
    $mode = strtoupper(trim($mode));
    if (!in_array($mode, ['AUTO', 'MANUAL_ON', 'MANUAL_OFF'], true)) {
        return;
    }
    $settings = getSettings();
    dbConnect()->prepare('UPDATE settings SET fan_mode = ?, updated_at = NOW() WHERE id = ?')->execute([$mode, (int) ($settings['id'] ?? 1)]);
}

function setFanTestPending(bool $pending): void
{
    $settings = getSettings();
    dbConnect()->prepare('UPDATE settings SET fan_test_pending = ?, fan_test_requested_at = IF(?, NOW(), fan_test_requested_at), updated_at = NOW() WHERE id = ?')
        ->execute([$pending ? 1 : 0, $pending ? 1 : 0, (int) ($settings['id'] ?? 1)]);
}

function getFanTestPending(): bool
{
    $stmt = dbConnect()->query('SELECT fan_test_pending FROM settings ORDER BY id DESC LIMIT 1');
    return (bool) $stmt->fetchColumn();
}

function getFanTestRequestAge(): ?int
{
    $stmt = dbConnect()->query('SELECT TIMESTAMPDIFF(SECOND, fan_test_requested_at, NOW()) FROM settings ORDER BY id DESC LIMIT 1');
    $age = $stmt->fetchColumn();
    return $age === false || $age === null ? null : (int) $age;
}

function getBuzzerTestPending(): bool
{
    $stmt = dbConnect()->query('SELECT buzzer_test_pending FROM settings ORDER BY id DESC LIMIT 1');
    return (bool) $stmt->fetchColumn();
}

function setBuzzerTestPending(bool $pending): void
{
    $settings = getSettings();
    dbConnect()->prepare('UPDATE settings SET buzzer_test_pending = ?, updated_at = NOW() WHERE id = ?')->execute([$pending ? 1 : 0, (int) ($settings['id'] ?? 1)]);
}

function getActiveAlarmEvents(): array
{
    return dbConnect()->query("SELECT * FROM alarm_events WHERE status IN ('ACTIVE','ACKNOWLEDGED') ORDER BY triggered_at DESC, id DESC")->fetchAll();
}

function getAlarmHistory(int $limit = 20): array
{
    return dbConnect()->query('SELECT * FROM alarm_events ORDER BY id DESC LIMIT ' . (int) $limit)->fetchAll();
}

function acknowledgeAlarmEvent(int $id): bool
{
    $stmt = dbConnect()->prepare("UPDATE alarm_events SET status = 'ACKNOWLEDGED', acknowledged_at = NOW() WHERE id = ? AND status = 'ACTIVE'");
    $stmt->execute([$id]);
    return $stmt->rowCount() > 0;
}
