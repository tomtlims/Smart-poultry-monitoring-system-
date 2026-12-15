<?php
require_once __DIR__ . '/../config/db.php';

define('ALARM_HYSTERESIS_TEMPERATURE', 0.5);
define('ALARM_HYSTERESIS_HUMIDITY', 2.0);
define('HUMIDITY_ESCALATION_MARGIN', 10.0);

function dbConnect(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            throw new PDOException('Database connection failed: ' . $e->getMessage());
        }
    }

    return $pdo;
}

function getSettings(): array
{
    $pdo = dbConnect();
    $stmt = $pdo->query('SELECT * FROM settings ORDER BY id DESC LIMIT 1');
    $setting = $stmt->fetch();

    if (!$setting) {
        $default = [
            'low_temperature' => 18.00,
            'high_temperature' => 30.00,
            'low_humidity' => 40.00,
            'high_humidity' => 70.00,
            'data_refresh_interval' => 15000,
            'alarm_enabled' => 1,
            'fan_mode' => 'AUTO',
            'fan_test_pending' => 0,
            'fan_test_requested_at' => null,
            'device_name' => 'POULTRY-001',
            'location' => 'Poultry House 1',
            'api_token' => DEFAULT_API_TOKEN,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        return $default;
    }

    return [
        'id' => $setting['id'] ?? null,
        'low_temperature' => (float) ($setting['low_temperature'] ?? 18.00),
        'high_temperature' => (float) ($setting['high_temperature'] ?? 30.00),
        'low_humidity' => (float) ($setting['low_humidity'] ?? 40.00),
        'high_humidity' => (float) ($setting['high_humidity'] ?? 70.00),
        'data_refresh_interval' => (int) ($setting['data_refresh_interval'] ?? 15000),
        'alarm_enabled' => (int) ($setting['alarm_enabled'] ?? 1),
        'fan_mode' => $setting['fan_mode'] ?? 'AUTO',
        'fan_test_pending' => (int) ($setting['fan_test_pending'] ?? 0),
        'fan_test_requested_at' => $setting['fan_test_requested_at'] ?? null,
        'device_name' => $setting['device_name'] ?? 'POULTRY-001',
        'location' => $setting['location'] ?? 'Poultry House 1',
        'api_token' => $setting['api_token'] ?? DEFAULT_API_TOKEN,
        'updated_at' => $setting['updated_at'] ?? date('Y-m-d H:i:s'),
    ];
}

function ensureDefaultSettings(): void
{
    $pdo = dbConnect();
    $stmt = $pdo->query('SELECT COUNT(*) AS total FROM settings');
    $count = (int) $stmt->fetchColumn();

    if ($count === 0) {
        $pdo->prepare('INSERT INTO settings (low_temperature, high_temperature, low_humidity, high_humidity, device_name, location, api_token, data_refresh_interval, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())')->execute([
            18.00, 30.00, 40.00, 70.00, 'POULTRY-001', 'Poultry House 1', DEFAULT_API_TOKEN, 15000
        ]);
    }
}

function getLatestReading(): ?array
{
    $pdo = dbConnect();
    $stmt = $pdo->query('SELECT * FROM sensor_data ORDER BY recorded_at DESC LIMIT 1');
    return $stmt->fetch() ?: null;
}

function getOverallStatus(float $temperature, float $humidity, ?array $settings = null): array
{
    $settings = $settings ?? getSettings();
    $lowTemp = (float) ($settings['low_temperature'] ?? 18.00);
    $highTemp = (float) ($settings['high_temperature'] ?? 30.00);
    $lowHumidity = (float) ($settings['low_humidity'] ?? 40.00);
    $highHumidity = (float) ($settings['high_humidity'] ?? 70.00);

    if ($temperature < $lowTemp) {
        return [
            'status' => 'COLD',
            'message' => 'Temperature is below the configured monitoring range. Consider providing additional warmth.',
            'severity' => 'warning'
        ];
    }

    if ($temperature >= $highTemp) {
        if ($temperature >= $highTemp + 5) {
            return [
                'status' => 'CRITICAL',
                'message' => 'Temperature is significantly above the configured range. Immediate attention is recommended.',
                'severity' => 'critical'
            ];
        }

        return [
            'status' => 'WARNING',
            'message' => 'Temperature is above the configured normal range. Consider increasing ventilation or taking appropriate cooling measures.',
            'severity' => 'warning'
        ];
    }

    if ($humidity < $lowHumidity || $humidity > $highHumidity) {
        return [
            'status' => 'WARNING',
            'message' => 'Humidity is outside the configured monitoring range. Adjust ventilation and moisture control as required.',
            'severity' => 'warning'
        ];
    }

    return [
        'status' => 'NORMAL',
        'message' => 'Environmental conditions are currently within the configured monitoring range.',
        'severity' => 'normal'
    ];
}

function getTemperatureCategory(float $temperature, ?array $settings = null): string
{
    $settings = $settings ?? getSettings();
    $low = (float) ($settings['low_temperature'] ?? 18.00);
    $normalMax = (float) ($settings['high_temperature'] ?? 30.00);
    $high = (float) ($settings['high_temperature'] ?? 30.00);

    if ($temperature < $low) {
        return 'COLD';
    }
    if ($temperature >= $low && $temperature <= $normalMax - 0.1) {
        return 'NORMAL';
    }
    if ($temperature > $normalMax - 0.1 && $temperature < $high + 5) {
        return 'WARM';
    }
    if ($temperature >= $high) {
        return 'HIGH';
    }
    return 'NORMAL';
}

function getHumidityCategory(float $humidity, ?array $settings = null): string
{
    $settings = $settings ?? getSettings();
    $low = (float) ($settings['low_humidity'] ?? 40.00);
    $high = (float) ($settings['high_humidity'] ?? 70.00);

    if ($humidity < $low) {
        return 'LOW';
    }
    if ($humidity >= $low && $humidity <= $high) {
        return 'NORMAL';
    }
    return 'HIGH';
}

function addAlert(string $alertType, string $message, string $severity, ?float $temperature = null, ?float $humidity = null): void
{
    $pdo = dbConnect();

    $stmt = $pdo->prepare('INSERT INTO alerts (alert_type, severity, message, temperature, humidity, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())');
    $stmt->execute([
        $alertType,
        $severity,
        $message,
        $temperature,
        $humidity,
    ]);
}

function getStatusBadge(string $status): string
{
    $status = strtoupper(trim($status));
    $colors = [
        'NORMAL' => 'success',
        'WARNING' => 'warning',
        'CRITICAL' => 'danger',
        'COLD' => 'info',
        'HIGH' => 'warning',
        'LOW' => 'warning',
        'ONLINE' => 'success',
        'OFFLINE' => 'danger',
        'CONNECTION WARNING' => 'orange',
        'CONNECTION OFFLINE' => 'danger',
        'CONNECTED' => 'success',
        'DISCONNECTED' => 'danger',
        'ACTIVE' => 'danger',
        'ACKNOWLEDGED' => 'warning',
        'CLEARED' => 'success',
    ];

    return $colors[$status] ?? 'secondary';
}

function formatDateTime(?string $datetime): string
{
    if (!$datetime) {
        return 'No data';
    }

    return date('d F Y, H:i:s', strtotime($datetime));
}

function formatDisplayDate(?string $datetime): string
{
    if (!$datetime) {
        return 'No data';
    }

    return date('d/m/Y', strtotime($datetime));
}

function formatDisplayTime(?string $datetime): string
{
    if (!$datetime) {
        return 'No data';
    }

    return date('H:i:s', strtotime($datetime));
}

function isSensorOffline(): bool
{
    return getConnectionStatus()['status'] === 'OFFLINE';
}

function currentDeviceInfo(): array
{
    $settings = getSettings();
    $pdo = dbConnect();
    $device = $pdo->query('SELECT * FROM devices ORDER BY id DESC LIMIT 1')->fetch();

    return [
        'device_id' => $device['device_id'] ?? $settings['device_name'] ?? 'POULTRY-001',
        'device_name' => $device['device_name'] ?? $settings['device_name'] ?? 'POULTRY-001',
        'location' => $device['location'] ?? $settings['location'] ?? 'Poultry House 1',
        'status' => $device['status'] ?? 'ONLINE',
        'last_seen' => $device['last_seen'] ?? date('Y-m-d H:i:s'),
        'fan_status' => $device['fan_status'] ?? null,
        'buzzer_status' => $device['buzzer_status'] ?? null,
        'fan_demand' => $device['fan_demand'] ?? null,
        'buzzer_test_active' => $device['buzzer_test_active'] ?? null,
        'fan_test_status' => $device['fan_test_status'] ?? null,
    ];
}

function ensureAdminUser(): void
{
    $pdo = dbConnect();
    $stmt = $pdo->query('SELECT COUNT(*) FROM admin_users');
    if ((int) $stmt->fetchColumn() === 0) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->prepare('INSERT INTO admin_users (username, password_hash, created_at) VALUES (?, ?, NOW())')->execute(['admin', $hash]);
    }
}

function requireLogin(): void
{
    if (empty($_SESSION['admin_logged_in'])) {
        header('Location: ' . APP_BASE_URL . '/login.php');
        exit;
    }
}

function getDashboardMetrics(): array
{
    $pdo = dbConnect();
    $latest = getLatestReading();
    $settings = getSettings();
    $today = $pdo->query('SELECT AVG(temperature) AS avg_temp, AVG(humidity) AS avg_humidity FROM sensor_data WHERE DATE(recorded_at) = CURDATE()')->fetch();
    $alertsToday = $pdo->query('SELECT COUNT(*) AS total FROM alerts WHERE DATE(created_at) = CURDATE()')->fetch();
    $connection = getConnectionStatus();

    return [
        'temperature' => $latest['temperature'] ?? null,
        'humidity' => $latest['humidity'] ?? null,
        'average_temperature' => $today['avg_temp'] ?? null,
        'average_humidity' => $today['avg_humidity'] ?? null,
        'alerts_today' => (int) ($alertsToday['total'] ?? 0),
        'sensor_status' => $connection['status'],
        'status' => $latest ? getOverallStatus((float) $latest['temperature'], (float) $latest['humidity'], $settings) : ['status' => 'NO DATA', 'message' => 'No reading available yet.']
    ];
}

function getRecentHistory(int $limit = 10, ?string $range = null): array
{
    $pdo = dbConnect();
    $sql = 'SELECT * FROM sensor_data WHERE 1=1';
    $params = [];

    if ($range === '1h') {
        $sql .= ' AND recorded_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)';
    } elseif ($range === 'today') {
        $sql .= ' AND DATE(recorded_at) = CURDATE()';
    } elseif ($range === '24h') {
        $sql .= ' AND recorded_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)';
    } elseif ($range === '7d') {
        $sql .= ' AND recorded_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
    }

    $sql .= ' ORDER BY recorded_at DESC LIMIT :limit';
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

require_once __DIR__ . '/alarms.php';

define('ELECTRICITY_OK', true);
