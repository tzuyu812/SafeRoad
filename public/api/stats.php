<?php
declare(strict_types=1);

require_once __DIR__ . '/../../include/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    json_error('method_not_allowed', 'Only GET is allowed.', 405);
}

try {
    $yearParam = $_GET['year'] ?? '';
    $cityParam = $_GET['city'] ?? '';

    if (!is_string($yearParam) || !is_string($cityParam)) {
        json_error('bad_request', 'year and city must be strings.', 400);
    }

    $year = trim($yearParam);
    $city = trim($cityParam);

    if ($year !== '' && !preg_match('/^\d{4}$/', $year)) {
        json_error('bad_request', 'Invalid year.', 400);
    }

    $cityLength = preg_match_all('/./us', $city, $matches);

    if ($cityLength === false) {
        json_error('bad_request', 'City must be valid UTF-8.', 400);
    }

    if ($cityLength > 60) {
        json_error('bad_request', 'City is too long.', 400);
    }

    $whereSql = ' WHERE 1 = 1';
    $params = [];

    if ($year !== '') {
        $whereSql .= ' AND a.source_year = ?';
        $params[] = (int)$year;
    }

    if ($city !== '') {
        $whereSql .= ' AND l.city = ?';
        $params[] = $city;
    }

    $pdo = db();

    $runQuery = static function (
        string $sql,
        array $params
    ) use ($pdo): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    };

    // Summary
    $rows = $runQuery("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN a.accident_type = 'A1' THEN 1 ELSE 0 END) AS a1,
            SUM(CASE WHEN a.accident_type = 'A2' THEN 1 ELSE 0 END) AS a2,
            SUM(COALESCE(a.deaths, 0)) AS deaths,
            SUM(COALESCE(a.injuries, 0)) AS injuries
        FROM Accidents a
        LEFT JOIN Locations l ON a.location_id = l.location_id
        {$whereSql}
    ", $params);

    $summary = [];
    foreach (['total', 'a1', 'a2', 'deaths', 'injuries'] as $key) {
        $summary[$key] = (int)($rows[0][$key] ?? 0);
    }

    // Monthly statistics
    $rows = $runQuery("
        SELECT
            MONTH(a.accident_date) AS month,
            COUNT(*) AS total
        FROM Accidents a
        LEFT JOIN Locations l ON a.location_id = l.location_id
        {$whereSql}
          AND a.accident_date IS NOT NULL
        GROUP BY MONTH(a.accident_date)
        ORDER BY month
    ", $params);

    $monthlyCounts = array_fill(1, 12, 0);

    foreach ($rows as $row) {
        $monthlyCounts[(int)$row['month']] = (int)$row['total'];
    }

    $monthly = [
        'labels' => [],
        'values' => [],
    ];

    for ($i = 1; $i <= 12; $i++) {
        $monthly['labels'][] = $i . '月';
        $monthly['values'][] = $monthlyCounts[$i];
    }

    // Hour statistics
    $rows = $runQuery("
        SELECT
            CASE
                WHEN HOUR(a.accident_time) < 6 THEN 0
                WHEN HOUR(a.accident_time) < 12 THEN 1
                WHEN HOUR(a.accident_time) < 18 THEN 2
                ELSE 3
            END AS period,
            COUNT(*) AS total
        FROM Accidents a
        LEFT JOIN Locations l ON a.location_id = l.location_id
        {$whereSql}
          AND a.accident_time IS NOT NULL
        GROUP BY period
        ORDER BY period
    ", $params);

    $hourCounts = array_fill(0, 4, 0);

    foreach ($rows as $row) {
        $hourCounts[(int)$row['period']] = (int)$row['total'];
    }

    $hour = [
        'labels' => ['00–06', '06–12', '12–18', '18–24'],
        'values' => array_values($hourCounts),
    ];

    // Party statistics
    $rows = $runQuery("
        SELECT
            vt.vehicle_category AS category,
            COUNT(DISTINCT a.accident_id) AS total
        FROM Accidents a
        INNER JOIN AccidentVehicles av
            ON a.accident_id = av.accident_id
        INNER JOIN VehicleTypes vt
            ON av.vehicle_type_id = vt.vehicle_type_id
        LEFT JOIN Locations l
            ON a.location_id = l.location_id
        {$whereSql}
          AND vt.vehicle_category IS NOT NULL
          AND vt.vehicle_category <> ''
        GROUP BY vt.vehicle_category
        ORDER BY total DESC, category ASC
    ", $params);

    $party = [
        'labels' => array_column($rows, 'category'),
        'values' => array_map('intval', array_column($rows, 'total')),
    ];

    // Weather statistics
    $rows = $runQuery("
        SELECT
            w.weather_name AS weather,
            COUNT(*) AS total
        FROM Accidents a
        INNER JOIN WeatherConditions w
            ON a.weather_id = w.weather_id
        LEFT JOIN Locations l
            ON a.location_id = l.location_id
        {$whereSql}
        GROUP BY w.weather_id, w.weather_name
        ORDER BY total DESC, weather ASC
    ", $params);

    $weather = [
        'labels' => array_column($rows, 'weather'),
        'values' => array_map('intval', array_column($rows, 'total')),
    ];

    // City statistics
    $rows = $runQuery("
        SELECT
            l.city AS city,
            COUNT(DISTINCT a.accident_id) AS total
        FROM Accidents a
        INNER JOIN Locations l
            ON a.location_id = l.location_id
        {$whereSql}
          AND l.city IS NOT NULL
          AND l.city <> ''
        GROUP BY l.city
        ORDER BY total DESC, city ASC
    ", $params);

    $cityStats = [
        'labels' => array_column($rows, 'city'),
        'values' => array_map('intval', array_column($rows, 'total')),
    ];

    json_response([
        'ok' => true,
        'data' => [
            'summary' => $summary,
            'monthly' => $monthly,
            'hour' => $hour,
            'party' => $party,
            'weather' => $weather,
            'city' => $cityStats,
        ],
    ]);

} catch (Throwable $e) {
    error_log('Stats API error: ' . $e->getMessage());
    json_error('internal_error', 'An internal server error occurred.', 500);
}
