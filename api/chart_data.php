<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

try {
    $range = $_GET['range'] ?? '1h';
    $limit = min(600, max(50, (int) ($_GET['limit'] ?? 400)));
    $pdo = dbConnect();

    $where = '';
    $bucketSeconds = 10;
    switch ($range) {
        case 'today':
            $where = "WHERE DATE(recorded_at) = CURDATE()";
            $bucketSeconds = 300;
            break;
        case '24h':
            $where = "WHERE recorded_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            $bucketSeconds = 600;
            break;
        case '7d':
            $where = "WHERE recorded_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            $bucketSeconds = 3600;
            break;
        case '1h':
        default:
            $range = '1h';
            $where = "WHERE recorded_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)";
            break;
    }

    if ($range === '1h') {
        $rows = $pdo->query("SELECT recorded_at, temperature, humidity FROM sensor_data {$where} ORDER BY recorded_at DESC, id DESC LIMIT {$limit}")->fetchAll();
        $rows = array_reverse($rows);
    } else {
        $rows = $pdo->query("SELECT FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(recorded_at) / {$bucketSeconds}) * {$bucketSeconds}) AS bucket_time, AVG(temperature) AS temperature, AVG(humidity) AS humidity, MIN(recorded_at) AS recorded_at, COUNT(*) AS samples FROM sensor_data {$where} GROUP BY FLOOR(UNIX_TIMESTAMP(recorded_at) / {$bucketSeconds}) ORDER BY bucket_time DESC LIMIT {$limit}")->fetchAll();
        $rows = array_reverse($rows);
    }

    $labels = [];
    $temps = [];
    $hums = [];
    $points = [];

    foreach ($rows as $row) {
        $ts = strtotime($row['recorded_at']);
        if ($range === '7d' || $range === '24h') {
            $label = date('d/m H:i', $ts);
        } elseif ($range === 'today') {
            $label = date('H:i', $ts);
        } else {
            $label = date('H:i:s', $ts);
        }
        $temperature = (float) $row['temperature'];
        $humidity = (float) $row['humidity'];
        $labels[] = $label;
        $temps[] = $temperature;
        $hums[] = $humidity;
        $points[] = ['time' => $row['recorded_at'], 'label' => $label, 'temperature' => $temperature, 'humidity' => $humidity];
    }

    echo json_encode([
        'success' => true,
        'range' => $range,
        'count' => count($points),
        'temperature' => ['labels' => $labels, 'values' => $temps],
        'humidity' => ['labels' => $labels, 'values' => $hums],
        'points' => $points,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
