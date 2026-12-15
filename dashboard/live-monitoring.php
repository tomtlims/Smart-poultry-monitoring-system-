<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$latest = getLatestReading();
$settings = getSettings();
$device = currentDeviceInfo();
$overallStatus = $latest ? getOverallStatus((float) $latest['temperature'], (float) $latest['humidity'], $settings) : ['status' => 'NO DATA', 'message' => 'No reading available yet.'];
if ($latest) {
    evaluateEnvironmentalAlarms((float) $latest['temperature'], (float) $latest['humidity'], $latest['device_id'] ?? $device['device_id'], $settings);
}
$connection = getConnectionStatus();
evaluateConnectionAlarm($connection);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Monitoring | Smart Poultry House</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/css/style.css">
</head>
<body data-api-url="<?php echo APP_BASE_URL; ?>/api/latest-reading.php" data-refresh-interval="<?php echo (int) $settings['data_refresh_interval']; ?>">
    <div class="app-shell">
        <?php include __DIR__ . '/../includes/sidebar.php'; ?>
        <main class="content">
            <header class="topbar">
                <div class="mobile-menu" id="mobileMenuBtn"><i class="fas fa-bars"></i></div>
                <div>
                    <p class="eyebrow">Live monitoring</p>
                    <h1>Sensor Overview</h1>
                </div>
            </header>

            <section class="monitor-grid">
                <article class="stat-card highlight">
                    <div class="card-head"><span>Current Temperature</span><span class="mini-icon"><i class="fas fa-temperature-high"></i></span></div>
                    <h3 id="liveTemperature"><?php echo $latest ? number_format((float)$latest['temperature'],1).'°C' : '—'; ?></h3>
                    <small id="liveTemperatureCategory"><?php echo $latest ? getTemperatureCategory((float)$latest['temperature'],$settings) : 'No data'; ?></small>
                </article>
                <article class="stat-card highlight">
                    <div class="card-head"><span>Current Humidity</span><span class="mini-icon"><i class="fas fa-droplet"></i></span></div>
                    <h3 id="liveHumidity"><?php echo $latest ? number_format((float)$latest['humidity'],0).'%' : '—'; ?></h3>
                    <small id="liveHumidityCategory"><?php echo $latest ? getHumidityCategory((float)$latest['humidity'],$settings) : 'No data'; ?></small>
                </article>
                <article class="stat-card">
                    <div class="card-head"><span>Last Update</span><span class="mini-icon"><i class="fas fa-clock"></i></span></div>
                    <h3 id="liveLastUpdate"><?php echo $latest ? formatDateTime($latest['recorded_at']) : 'No data'; ?></h3>
                    <small>ESP32 data timestamp</small>
                </article>
                <article class="stat-card">
                    <div class="card-head"><span>Sensor Status</span><span class="mini-icon"><i class="fas fa-wifi"></i></span></div>
                    <h3 id="liveSensorStatus"><?php echo htmlspecialchars($connection['status']); ?></h3>
                    <small id="liveSensorStatusMessage"><?php echo htmlspecialchars($connection['message']); ?></small>
                </article>
                <article class="stat-card">
                    <div class="card-head"><span>Connection</span><span class="mini-icon"><i class="fas fa-link"></i></span></div>
                    <h3 id="liveConnectionStatus"><?php echo htmlspecialchars($connection['status']); ?></h3>
                    <small>Device: <?php echo htmlspecialchars($device['device_name']); ?> • Last seen: <?php echo $connection['last_seen'] ? htmlspecialchars(formatDateTime($connection['last_seen'])) : 'No data'; ?></small>
                </article>
                <article class="stat-card">
                    <div class="card-head"><span>Environmental Status</span><span class="mini-icon"><i class="fas fa-check"></i></span></div>
                    <h3 id="liveEnvironmentalStatus"><?php echo htmlspecialchars($overallStatus['status']); ?></h3>
                    <small id="liveEnvironmentalMessage"><?php echo htmlspecialchars($overallStatus['message']); ?></small>
                </article>
            </section>
        </main>
    </div>
    <script src="<?php echo APP_BASE_URL; ?>/js/app.js"></script>
</body>
</html>
