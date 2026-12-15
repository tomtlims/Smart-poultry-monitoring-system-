<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo = dbConnect();
$alerts = $pdo->query('SELECT * FROM alerts ORDER BY created_at DESC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alerts | Smart Poultry House</title>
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
                    <p class="eyebrow">Alert monitoring</p>
                    <h1>Alerts</h1>
                </div>
            </header>

            <section class="panel page-panel">
                <?php if (!$alerts): ?>
                    <div class="empty-state">No alerts have been generated yet.</div>
                <?php else: foreach ($alerts as $alert): ?>
                    <div class="alert-panel severity-<?php echo strtolower($alert['severity']); ?>">
                        <div class="alert-header">
                            <strong><?php echo htmlspecialchars($alert['alert_type']); ?></strong>
                            <span class="status-badge <?php echo getStatusBadge($alert['severity']); ?>"><?php echo htmlspecialchars(strtoupper($alert['severity'])); ?></span>
                        </div>
                        <p><?php echo htmlspecialchars($alert['message']); ?></p>
                        <small><?php echo htmlspecialchars(formatDateTime($alert['created_at'])); ?></small>
                    </div>
                <?php endforeach; endif; ?>
            </section>
        </main>
    </div>
    <script src="<?php echo APP_BASE_URL; ?>/js/app.js"></script>
</body>
</html>
