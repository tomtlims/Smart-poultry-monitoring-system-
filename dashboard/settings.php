<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$settings = getSettings();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = dbConnect();
    $lowTemp = (float) ($_POST['low_temperature'] ?? 18);
    $highTemp = (float) ($_POST['high_temperature'] ?? 30);
    $lowHumidity = (float) ($_POST['low_humidity'] ?? 40);
    $highHumidity = (float) ($_POST['high_humidity'] ?? 70);
    $deviceName = trim($_POST['device_name'] ?? 'POULTRY-001');
    $location = trim($_POST['location'] ?? 'Poultry House 1');
    $refresh = (int) ($_POST['data_refresh_interval'] ?? 15000);
    $apiToken = trim($_POST['api_token'] ?? DEFAULT_API_TOKEN);
    $alarmEnabled = isset($_POST['alarm_enabled']) ? 1 : 0;

    $stmt = $pdo->prepare('UPDATE settings SET low_temperature = ?, high_temperature = ?, low_humidity = ?, high_humidity = ?, device_name = ?, location = ?, api_token = ?, data_refresh_interval = ?, alarm_enabled = ?, updated_at = NOW() WHERE id = ?');
    $stmt->execute([$lowTemp, $highTemp, $lowHumidity, $highHumidity, $deviceName, $location, $apiToken, $refresh, $alarmEnabled, $settings['id'] ?? 1]);

    $pdo->prepare('INSERT INTO devices (device_id, device_name, location, status, last_seen) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE device_name = VALUES(device_name), location = VALUES(location), last_seen = NOW()')->execute([$deviceName, $deviceName, $location, 'ONLINE']);

    $settings = getSettings();
    $message = 'Settings updated successfully.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | Smart Poultry House</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/css/style.css">
</head>
<body>
    <div class="app-shell">
        <?php include __DIR__ . '/../includes/sidebar.php'; ?>
        <main class="content">
            <header class="topbar">
                <div class="mobile-menu" id="mobileMenuBtn"><i class="fas fa-bars"></i></div>
                <div>
                    <p class="eyebrow">Configuration</p>
                    <h1>Monitoring Settings</h1>
                </div>
            </header>

            <section class="panel page-panel">
                <?php if ($message): ?><div class="form-message success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
                <form method="POST" class="settings-form">
                    <div class="two-col">
                        <div>
                            <h3>Temperature thresholds</h3>
                            <label>Minimum temperature (°C)</label>
                            <input type="number" step="0.1" name="low_temperature" value="<?php echo htmlspecialchars((string)$settings['low_temperature']); ?>">

                            <label>Maximum temperature (°C)</label>
                            <input type="number" step="0.1" name="high_temperature" value="<?php echo htmlspecialchars((string)$settings['high_temperature']); ?>">
                        </div>

                        <div>
                            <h3>Humidity thresholds</h3>
                            <label>Minimum humidity (%)</label>
                            <input type="number" step="0.1" name="low_humidity" value="<?php echo htmlspecialchars((string)$settings['low_humidity']); ?>">

                            <label>Maximum humidity (%)</label>
                            <input type="number" step="0.1" name="high_humidity" value="<?php echo htmlspecialchars((string)$settings['high_humidity']); ?>">
                        </div>
                    </div>

                    <div class="two-col">
                        <div>
                            <h3>Device details</h3>
                            <label>Device name / ID</label>
                            <input type="text" name="device_name" value="<?php echo htmlspecialchars($settings['device_name']); ?>">

                            <label>Poultry house location</label>
                            <input type="text" name="location" value="<?php echo htmlspecialchars($settings['location']); ?>">
                        </div>

                        <div>
                            <h3>Communication</h3>
                            <label>Data refresh interval (ms)</label>
                            <input type="number" name="data_refresh_interval" value="<?php echo htmlspecialchars((string)$settings['data_refresh_interval']); ?>">

                            <label>API token</label>
                            <input type="text" name="api_token" value="<?php echo htmlspecialchars($settings['api_token']); ?>">

                            <label class="checkbox-label">
                                <input type="checkbox" name="alarm_enabled" value="1" <?php echo !empty($settings['alarm_enabled']) ? 'checked' : ''; ?>>
                                Physical alarm enabled (ESP32 buzzer)
                            </label>
                            <small>Temperature and humidity alarms always sound the ESP32 buzzer automatically. This option is kept for compatibility and does not disable automatic environmental alarms.</small>
                        </div>
                    </div>

                    <button type="submit" class="primary-btn">Save settings</button>
                </form>
            </section>
        </main>
    </div>
    <script src="<?php echo APP_BASE_URL; ?>/js/app.js"></script>
</body>
</html>
