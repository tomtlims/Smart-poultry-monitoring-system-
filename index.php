<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

ensureDefaultSettings();

$latest = getLatestReading();
$settings = getSettings();
$metrics = getDashboardMetrics();
$device = currentDeviceInfo();
$activeAlarms = getActiveAlarmEvents();
$alarmHistory = getAlarmHistory(8);
$alarmEnabled = !empty($settings['alarm_enabled']);
$environmentalAlarms = array_values(array_filter($activeAlarms, function ($alarm) {
    return in_array($alarm['category'], ['TEMPERATURE', 'HUMIDITY'], true);
}));
$unacknowledgedEnvAlarms = array_values(array_filter($environmentalAlarms, function ($alarm) {
    return $alarm['status'] === 'ACTIVE';
}));
$alarmReasons = array_map(function ($alarm) {
    return ucwords(strtolower(str_replace('_', ' ', $alarm['alarm_type'])));
}, $environmentalAlarms);
$temperatureAlarmActive = (bool) array_filter($environmentalAlarms, function ($a) { return $a['category'] === 'TEMPERATURE'; });
$humidityAlarmActive = (bool) array_filter($environmentalAlarms, function ($a) { return $a['category'] === 'HUMIDITY'; });
$fanMode = strtoupper((string) ($settings['fan_mode'] ?? 'AUTO'));
if (!in_array($fanMode, ['AUTO', 'MANUAL_ON', 'MANUAL_OFF'], true)) {
    $fanMode = 'AUTO';
}
$fanOverridden = $fanMode === 'MANUAL_OFF' && count($environmentalAlarms) > 0;
$adminLoggedIn = !empty($_SESSION['admin_logged_in']);

if ($latest) {
    $tempCategory = getTemperatureCategory((float) $latest['temperature'], $settings);
    $humidityCategory = getHumidityCategory((float) $latest['humidity'], $settings);
    $overallStatus = getOverallStatus((float) $latest['temperature'], (float) $latest['humidity'], $settings);
} else {
    $tempCategory = 'NORMAL';
    $humidityCategory = 'NORMAL';
    $overallStatus = ['status' => 'NO DATA', 'message' => 'No sensor reading has been received yet.'];
}

$cardClass = $overallStatus['status'] === 'CRITICAL' ? 'critical' : ($overallStatus['status'] === 'WARNING' ? 'warning' : 'normal');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Poultry House Monitoring System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body data-api-url="<?php echo APP_BASE_URL; ?>/api/latest-reading.php" data-chart-api-url="<?php echo APP_BASE_URL; ?>/api/chart_data.php" data-alarms-api-url="<?php echo APP_BASE_URL; ?>/api/alarms.php" data-refresh-interval="<?php echo (int) $settings['data_refresh_interval']; ?>">
    <div class="app-shell">
        <aside class="sidebar" id="sidebar">
            <div class="brand">
                <div class="brand-mark"><i class="fas fa-egg"></i></div>
                <div>
                    <h2>Smart Poultry</h2>
                    <small>Monitoring System</small>
                </div>
            </div>

            <nav class="nav">
                <a href="<?php echo APP_BASE_URL; ?>/' class="nav-item active"><i class="fas fa-house"></i> Dashboard</a>
                <a href="<?php echo APP_BASE_URL; ?>/dashboard/live-monitoring.php" class="nav-item"><i class="fas fa-signal"></i> Live Monitoring</a>
                <a href="<?php echo APP_BASE_URL; ?>/dashboard/history.php" class="nav-item"><i class="fas fa-chart-column"></i> History</a>
                <a href="<?php echo APP_BASE_URL; ?>/dashboard/alerts.php" class="nav-item"><i class="fas fa-triangle-exclamation"></i> Alerts</a>
                <a href="<?php echo APP_BASE_URL; ?>/dashboard/system-status.php" class="nav-item"><i class="fas fa-gear"></i> System Status</a>
                <a href="<?php echo APP_BASE_URL; ?>/dashboard/settings.php" class="nav-item"><i class="fas fa-wrench"></i> Settings</a>
            </nav>

            <div class="sidebar-footer">
                <div class="status-chip online">ESP32 ONLINE</div>
                <a href="<?php echo APP_BASE_URL; ?>/logout.php" class="logout-btn">Logout</a>
            </div>
        </aside>

        <main class="content">
            <header class="topbar">
                <div class="mobile-menu" id="mobileMenuBtn"><i class="fas fa-bars"></i></div>
                <div>
                    <p class="eyebrow">Poultry environment overview</p>
                    <h1>Dashboard</h1>
                </div>
                <div class="topbar-actions">
                    <span class="pill" id="activeAlarmPill">Active alarms: <?php echo count($activeAlarms); ?></span>
                    <span class="pill">Device: <?php echo htmlspecialchars($device['device_id']); ?></span>
                    <span class="pill">Location: <?php echo htmlspecialchars($device['location']); ?></span>
                </div>
            </header>

            <section class="stats-grid">
                <article class="stat-card highlight">
                    <div class="card-head">
                        <span>Current Temperature</span>
                        <span class="mini-icon"><i class="fas fa-temperature-high"></i></span>
                    </div>
                    <h3 id="dashboardTemperature"><?php echo $latest ? number_format((float) $latest['temperature'], 1) . '°C' : '—'; ?></h3>
                    <div class="meta-row">
                        <span class="status-badge <?php echo getStatusBadge($tempCategory); ?>" id="dashboardTemperatureCategory"><?php echo $tempCategory; ?></span>
                        <small>Project threshold</small>
                    </div>
                </article>

                <article class="stat-card highlight">
                    <div class="card-head">
                        <span>Current Humidity</span>
                        <span class="mini-icon"><i class="fas fa-droplet"></i></span>
                    </div>
                    <h3 id="dashboardHumidity"><?php echo $latest ? number_format((float) $latest['humidity'], 0) . '%' : '—'; ?></h3>
                    <div class="meta-row">
                        <span class="status-badge <?php echo getStatusBadge($humidityCategory); ?>" id="dashboardHumidityCategory"><?php echo $humidityCategory; ?></span>
                        <small>Project threshold</small>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="card-head">
                        <span>Average Today</span>
                        <span class="mini-icon"><i class="fas fa-chart-line"></i></span>
                    </div>
                    <h3><?php echo $metrics['average_temperature'] !== null ? number_format((float) $metrics['average_temperature'], 1) . '°C' : '—'; ?></h3>
                    <small>Temperature</small>
                </article>

                <article class="stat-card">
                    <div class="card-head">
                        <span>Average Today</span>
                        <span class="mini-icon"><i class="fas fa-water"></i></span>
                    </div>
                    <h3><?php echo $metrics['average_humidity'] !== null ? number_format((float) $metrics['average_humidity'], 0) . '%' : '—'; ?></h3>
                    <small>Humidity</small>
                </article>

                <article class="stat-card">
                    <div class="card-head">
                        <span>Alerts Today</span>
                        <span class="mini-icon"><i class="fas fa-bell"></i></span>
                    </div>
                    <h3><?php echo $metrics['alerts_today']; ?></h3>
                    <small>Active alerts</small>
                </article>

                <article class="stat-card">
                    <div class="card-head">
                        <span>Sensor Status</span>
                        <span class="mini-icon"><i class="fas fa-wifi"></i></span>
                    </div>
                    <h3 id="dashboardSensorStatus"><?php echo $metrics['sensor_status']; ?></h3>
                    <div class="meta-row">
                        <span class="status-badge <?php echo getStatusBadge($metrics['sensor_status']); ?>" id="dashboardSensorStatusBadge"><?php echo $metrics['sensor_status']; ?></span>
                        <small id="dashboardSensorLastData"><?php echo $latest ? 'Last data: ' . formatDateTime($latest['recorded_at']) : 'No readings yet'; ?></small>
                    </div>
                </article>
            </section>

            <section class="overview-panel <?php echo $cardClass; ?>" id="overviewPanel">
                <div>
                    <p class="eyebrow">Environmental status</p>
                    <h2 id="dashboardOverallStatus"><?php echo $overallStatus['status']; ?></h2>
                </div>
                <p id="dashboardOverallMessage"><?php echo htmlspecialchars($overallStatus['message']); ?></p>
                <small>These monitoring thresholds are project-defined and are not universal poultry-health standards.</small>
            </section>

            <section class="panel page-panel alarm-panel" id="alarmPanel">
                <div class="panel-head">
                    <h3>Alarm notifications</h3>
                    <div class="alarm-head-actions">
                        <span class="status-badge <?php echo $activeAlarms ? 'danger' : 'success'; ?>" id="alarmStatusBadge"><?php echo $activeAlarms ? count($activeAlarms) . ' active' : 'Normal'; ?></span>
                        <?php if ($adminLoggedIn): ?>
                            <button type="button" class="secondary-btn" id="alarmPowerButton" data-enabled="<?php echo $alarmEnabled ? '1' : '0'; ?>"><?php echo $alarmEnabled ? 'Alarm ON' : 'Alarm OFF'; ?></button>
                            <button type="button" class="secondary-btn" id="ackSilenceButton">ACKNOWLEDGE &amp; SILENCE</button>
                            <button type="button" class="secondary-btn" id="testBuzzerButton">Test buzzer</button>
                            <span class="fan-mode-group" id="fanModeGroup">
                                <span class="pill">Fan:</span>
                                <button type="button" class="secondary-btn fan-mode-btn<?php echo $fanMode === 'AUTO' ? ' active' : ''; ?>" data-fan-mode="AUTO">AUTO</button>
                                <button type="button" class="secondary-btn fan-mode-btn<?php echo $fanMode === 'MANUAL_ON' ? ' active' : ''; ?>" data-fan-mode="MANUAL_ON">MANUAL ON</button>
                                <button type="button" class="secondary-btn fan-mode-btn<?php echo $fanMode === 'MANUAL_OFF' ? ' active' : ''; ?>" data-fan-mode="MANUAL_OFF">MANUAL OFF</button>
                            </span>
                            <button type="button" class="secondary-btn" id="testFanButton">TEST FAN</button>
                            <span class="pill" id="fanTestStatus">Fan test: READY</span>
                        <?php else: ?>
                            <span class="pill" id="alarmPowerState">Alarm: <?php echo $alarmEnabled ? 'ON' : 'OFF'; ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div id="automaticAlarmBanner" class="form-message <?php echo $unacknowledgedEnvAlarms ? 'error' : ($environmentalAlarms ? 'warning' : 'success'); ?>">
                    <?php echo $unacknowledgedEnvAlarms
                        ? 'AUTOMATIC ALARM ACTIVE — ' . htmlspecialchars(implode(', ', $alarmReasons))
                        : ($environmentalAlarms
                            ? 'ALARM ACKNOWLEDGED — ' . htmlspecialchars(implode(', ', $alarmReasons)) . ' (buzzer silenced, warning remains)'
                            : 'Automatic alarms: normal — ESP32 buzzer off'); ?>
                </div>
                <div id="fanOverrideWarning" class="form-message warning" <?php echo $fanOverridden ? '' : 'style="display:none"'; ?>>
                    VENTILATION MANUALLY OVERRIDDEN — fan is forced OFF while an environmental alarm is active. Buzzer and warning remain active.
                </div>
                <div id="activeAlarmsList" class="alarm-list">
                    <?php if (!$activeAlarms): ?>
                        <div class="empty-state">No active alarms.</div>
                    <?php else: foreach ($activeAlarms as $alarm): ?>
                        <div class="alarm-item severity-<?php echo strtolower($alarm['severity']); ?> color-<?php echo htmlspecialchars($alarm['color']); ?>" data-alarm-id="<?php echo (int) $alarm['id']; ?>">
                            <div class="alarm-item-head">
                                <strong><?php echo htmlspecialchars(ucwords(strtolower(str_replace('_', ' ', $alarm['alarm_type'])))); ?></strong>
                                <span class="status-badge <?php echo getStatusBadge($alarm['status']); ?>"><?php echo htmlspecialchars(ucfirst(strtolower($alarm['status']))); ?></span>
                            </div>
                            <p><?php echo htmlspecialchars($alarm['message']); ?></p>
                            <div class="alarm-meta">
                                <span>Value: <?php echo $alarm['metric_value'] !== null ? number_format((float) $alarm['metric_value'], 1) : '—'; ?><?php echo $alarm['category'] === 'CONNECTION' ? 's' : ''; ?></span>
                                <span>Threshold: <?php echo $alarm['threshold'] !== null ? number_format((float) $alarm['threshold'], 1) : '—'; ?></span>
                                <span>Device: <?php echo htmlspecialchars($alarm['device_id'] ?? '—'); ?></span>
                                <span><?php echo htmlspecialchars(formatDateTime($alarm['triggered_at'])); ?></span>
                            </div>
                            <?php if ($alarm['status'] === 'ACTIVE'): ?>
                                <button type="button" class="secondary-btn ack-alarm-btn" data-alarm-id="<?php echo (int) $alarm['id']; ?>">Acknowledge</button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
                <h4 class="alarm-history-title">Recent alarm history</h4>
                <div id="alarmHistoryList" class="alarm-history">
                    <?php if (!$alarmHistory): ?>
                        <div class="empty-state">No alarm history yet.</div>
                    <?php else: foreach (array_slice($alarmHistory, 0, 6) as $alarm): ?>
                        <div class="alarm-history-item">
                            <span class="status-badge <?php echo getStatusBadge($alarm['status']); ?>"><?php echo htmlspecialchars(ucfirst(strtolower($alarm['status']))); ?></span>
                            <strong><?php echo htmlspecialchars(ucwords(strtolower(str_replace('_', ' ', $alarm['alarm_type'])))); ?></strong>
                            <small><?php echo htmlspecialchars(formatDateTime($alarm['triggered_at'])); ?></small>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </section>

            <section class="panel page-panel">
                <div class="panel-head"><h3>Device diagnostics</h3></div>
                <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));">
                    <div class="stat-card"><div class="card-head"><span>Temperature alarm</span></div><h3 id="diagTempAlarm"><?php echo $temperatureAlarmActive ? 'YES' : 'NO'; ?></h3></div>
                    <div class="stat-card"><div class="card-head"><span>Humidity alarm</span></div><h3 id="diagHumidityAlarm"><?php echo $humidityAlarmActive ? 'YES' : 'NO'; ?></h3></div>
                    <div class="stat-card"><div class="card-head"><span>Environmental alarm</span></div><h3 id="diagEnvAlarm"><?php echo $environmentalAlarms ? 'YES' : 'NO'; ?></h3></div>
                    <div class="stat-card"><div class="card-head"><span>Alarm acknowledgement</span></div><h3 id="diagAckState"><?php echo $unacknowledgedEnvAlarms ? 'ACTIVE' : ($environmentalAlarms ? 'ACKNOWLEDGED' : 'NONE'); ?></h3></div>
                    <div class="stat-card"><div class="card-head"><span>Fan demand</span></div><h3 id="diagFanDemand"><?php echo htmlspecialchars((string) ($device['fan_demand'] ?? '—')); ?></h3></div>
                    <div class="stat-card"><div class="card-head"><span>Fan mode</span></div><h3 id="diagFanMode"><?php echo htmlspecialchars($fanMode); ?></h3></div>
                    <div class="stat-card"><div class="card-head"><span>Actual fan state</span></div><h3 id="diagFanState"><?php echo htmlspecialchars((string) ($device['fan_status'] ?? '—')); ?></h3></div>
                    <div class="stat-card"><div class="card-head"><span>Actual buzzer state</span></div><h3 id="diagBuzzerState"><?php echo ($device['buzzer_status'] ?? null) === null ? '—' : ((int) $device['buzzer_status'] ? 'ON' : 'OFF'); ?></h3></div>
                    <div class="stat-card"><div class="card-head"><span>Manual buzzer test</span></div><h3 id="diagTestState"><?php echo !empty($device['buzzer_test_active']) ? 'RUNNING' : 'IDLE'; ?></h3></div>
                </div>
            </section>

            <section class="content-grid">
                <article class="panel">
                    <div class="panel-head">
                        <h3>Temperature trend</h3>
                        <span class="chart-status" id="temperatureChartStatus">Live</span>
                        <div class="range-toggle">
                            <button class="range-btn active" data-range="1h">1h</button>
                            <button class="range-btn" data-range="today">Today</button>
                            <button class="range-btn" data-range="24h">24h</button>
                            <button class="range-btn" data-range="7d">7d</button>
                        </div>
                    </div>
                    <canvas id="temperatureChart" height="140"></canvas>
                </article>

                <article class="panel">
                    <div class="panel-head">
                        <h3>Humidity trend</h3>
                        <span class="chart-status" id="humidityChartStatus">Live</span>
                        <div class="range-toggle">
                            <button class="range-btn active" data-range="1h">1h</button>
                            <button class="range-btn" data-range="today">Today</button>
                            <button class="range-btn" data-range="24h">24h</button>
                            <button class="range-btn" data-range="7d">7d</button>
                        </div>
                    </div>
                    <canvas id="humidityChart" height="140"></canvas>
                </article>
            </section>

            <section class="bottom-grid">
                <article class="panel">
                    <div class="panel-head">
                        <h3>Recent readings</h3>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Temperature</th>
                                    <th>Humidity</th>
                                    <th>Status</th>
                                    <th>Recorded</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $recent = getRecentHistory(5);
                                foreach ($recent as $row):
                                ?>
                                    <tr>
                                        <td><?php echo number_format((float) $row['temperature'], 1); ?>°C</td>
                                        <td><?php echo number_format((float) $row['humidity'], 0); ?>%</td>
                                        <td><span class="status-badge <?php echo getStatusBadge($row['status']); ?>"><?php echo htmlspecialchars($row['status']); ?></span></td>
                                        <td><?php echo htmlspecialchars(formatDateTime($row['recorded_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="panel">
                    <div class="panel-head">
                        <h3>Latest alerts</h3>
                    </div>
                    <?php
                    $pdo = dbConnect();
                    $alerts = $pdo->query('SELECT * FROM alerts ORDER BY created_at DESC LIMIT 4')->fetchAll();
                    if (!$alerts):
                    ?>
                        <div class="empty-state">No alerts recorded yet.</div>
                    <?php else: foreach ($alerts as $alert): ?>
                        <div class="alert-list-item severity-<?php echo strtolower($alert['severity']); ?>">
                            <strong><?php echo htmlspecialchars($alert['alert_type']); ?></strong>
                            <p><?php echo htmlspecialchars($alert['message']); ?></p>
                            <small><?php echo htmlspecialchars(formatDateTime($alert['created_at'])); ?></small>
                        </div>
                    <?php endforeach; endif; ?>
                </article>
            </section>
        </main>
    </div>

    <script src="<?php echo APP_BASE_URL; ?>/js/app.js"></script>
</body>
</html>
