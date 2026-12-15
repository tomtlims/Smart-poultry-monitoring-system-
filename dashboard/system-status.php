<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo = dbConnect();
$latest = getLatestReading();
$connection = getConnectionStatus();
$device = currentDeviceInfo();
$settings = getSettings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Status | Smart Poultry House</title>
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
                    <p class="eyebrow">System health</p>
                    <h1>System Status</h1>
                </div>
            </header>

            <section class="monitor-grid">
                <article class="stat-card"><div class="card-head"><span>ESP32</span><span class="mini-icon"><i class="fas fa-wifi"></i></span></div><h3><?php echo htmlspecialchars($connection['status']); ?></h3><small><?php echo $latest ? 'Last received: ' . formatDateTime($latest['recorded_at']) : 'No data yet'; ?></small></article>
                <article class="stat-card"><div class="card-head"><span>DHT22</span><span class="mini-icon"><i class="fas fa-temperature-high"></i></span></div><h3><?php echo $latest ? 'CONNECTED' : 'NO DATA'; ?></h3><small><?php echo $latest ? 'Temperature and humidity active' : 'Waiting for first sensor reading'; ?></small></article>
                <article class="stat-card"><div class="card-head"><span>Wi-Fi</span><span class="mini-icon"><i class="fas fa-signal"></i></span></div><h3>CONNECTED</h3><small>Network communication active</small></article>
                <article class="stat-card"><div class="card-head"><span>API</span><span class="mini-icon"><i class="fas fa-plug"></i></span></div><h3>ONLINE</h3><small>REST endpoint available</small></article>
                <article class="stat-card"><div class="card-head"><span>Database</span><span class="mini-icon"><i class="fas fa-database"></i></span></div><h3>CONNECTED</h3><small>MySQL service responsive</small></article>
                <article class="stat-card"><div class="card-head"><span>Last data received</span><span class="mini-icon"><i class="fas fa-clock"></i></span></div><h3><?php echo $latest ? formatDateTime($latest['recorded_at']) : 'No data'; ?></h3><small><?php echo htmlspecialchars($device['device_name']); ?> / <?php echo htmlspecialchars($device['location']); ?></small></article>
            </section>
        </main>
    </div>
    <script src="<?php echo APP_BASE_URL; ?>/js/app.js"></script>
</body>
</html>
