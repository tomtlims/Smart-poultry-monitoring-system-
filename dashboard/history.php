<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo = dbConnect();
$filterStatus = $_GET['status'] ?? '';
$filterDate = $_GET['date'] ?? '';
$where = [];
$params = [];

if ($filterStatus !== '') {
    $where[] = 'status = ?';
    $params[] = $filterStatus;
}
if ($filterDate !== '') {
    $where[] = 'DATE(recorded_at) = ?';
    $params[] = $filterDate;
}

$sql = 'SELECT * FROM sensor_data';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY recorded_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$total = count($records);
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$items = array_slice($records, $offset, $perPage);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>History | Smart Poultry House</title>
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
                    <p class="eyebrow">Historical data</p>
                    <h1>Environmental History</h1>
                </div>
            </header>

            <section class="panel page-panel">
                <div class="panel-head">
                    <h3>Filter readings</h3>
                    <a href="<?php echo APP_BASE_URL; ?>/dashboard/history.php" class="secondary-btn" style="margin-left:auto;">Reset</a>
                </div>
                <form class="filter-grid" method="GET">
                    <div>
                        <label>Date</label>
                        <input type="date" name="date" value="<?php echo htmlspecialchars($filterDate); ?>">
                    </div>
                    <div>
                        <label>Environmental status</label>
                        <select name="status">
                            <option value="">All</option>
                            <?php foreach (['NORMAL','WARNING','CRITICAL','COLD'] as $status): ?>
                                <option value="<?php echo $status; ?>" <?php echo $filterStatus === $status ? 'selected' : ''; ?>><?php echo $status; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-actions">
                        <button class="primary-btn" type="submit">Apply</button>
                        <a class="secondary-btn" href="<?php echo APP_BASE_URL; ?>/dashboard/history.php?export=1" target="_blank">Export CSV</a>
                    </div>
                </form>
            </section>

            <section class="panel page-panel">
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Temperature</th>
                                <th>Humidity</th>
                                <th>Environmental Status</th>
                                <th>Date</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$items): ?>
                                <tr><td colspan="6" class="empty-state">No records found.</td></tr>
                            <?php else: foreach ($items as $row): ?>
                                <tr>
                                    <td><?php echo intval($row['id']); ?></td>
                                    <td><?php echo number_format((float)$row['temperature'], 1); ?>°C</td>
                                    <td><?php echo number_format((float)$row['humidity'], 0); ?>%</td>
                                    <td><span class="status-badge <?php echo getStatusBadge($row['status']); ?>"><?php echo htmlspecialchars($row['status']); ?></span></td>
                                    <td><?php echo date('d/m/Y', strtotime($row['recorded_at'])); ?></td>
                                    <td><?php echo date('H:i:s', strtotime($row['recorded_at'])); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>&status=<?php echo urlencode($filterStatus); ?>&date=<?php echo urlencode($filterDate); ?>">Previous</a>
                    <?php endif; ?>
                    <span>Page <?php echo $page; ?> of <?php echo $pages; ?></span>
                    <?php if ($page < $pages): ?>
                        <a href="?page=<?php echo $page + 1; ?>&status=<?php echo urlencode($filterStatus); ?>&date=<?php echo urlencode($filterDate); ?>">Next</a>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>
    <script src="<?php echo APP_BASE_URL; ?>/js/app.js"></script>
</body>
</html>
