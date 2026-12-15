<?php
$base = APP_BASE_URL;
$current = basename($_SERVER['PHP_SELF']);
?>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-mark"><i class="fas fa-egg"></i></div>
        <div>
            <h2>Smart Poultry</h2>
            <small>Monitoring System</small>
        </div>
    </div>

    <nav class="nav">
        <a href="<?php echo $base; ?>/index.php" class="nav-item <?php echo $current === 'index.php' ? 'active' : ''; ?>"><i class="fas fa-house"></i> Dashboard</a>
        <a href="<?php echo $base; ?>/dashboard/live-monitoring.php" class="nav-item <?php echo $current === 'live-monitoring.php' ? 'active' : ''; ?>"><i class="fas fa-signal"></i> Live Monitoring</a>
        <a href="<?php echo $base; ?>/dashboard/history.php" class="nav-item <?php echo $current === 'history.php' ? 'active' : ''; ?>"><i class="fas fa-chart-column"></i> History</a>
        <a href="<?php echo $base; ?>/dashboard/alerts.php" class="nav-item <?php echo $current === 'alerts.php' ? 'active' : ''; ?>"><i class="fas fa-triangle-exclamation"></i> Alerts</a>
        <a href="<?php echo $base; ?>/dashboard/system-status.php" class="nav-item <?php echo $current === 'system-status.php' ? 'active' : ''; ?>"><i class="fas fa-gear"></i> System Status</a>
        <a href="<?php echo $base; ?>/dashboard/settings.php" class="nav-item <?php echo $current === 'settings.php' ? 'active' : ''; ?>"><i class="fas fa-wrench"></i> Settings</a>
    </nav>

    <div class="sidebar-footer">
        <div class="status-chip online">ESP32 ONLINE</div>
        <a href="<?php echo $base; ?>/logout.php" class="logout-btn">Logout</a>
    </div>
</aside>
