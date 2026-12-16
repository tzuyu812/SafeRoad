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

    $locationJoin = $city === '' ? '' : 'INNER JOIN Locations l ON a.location_id = l.location_id';
    $partyAccidentJoin = $year === '' && $city === '' ? '' : 'INNER JOIN Accidents a ON a.accident_id = av.accident_id';
    $pdo = db();

    $runQuery = static function (
        string $sql,
        array $params
    ) use ($pdo): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    };

    // Share a single accident scan across the summary and four charts.
    $rows = $runQuery("
        SELECT MONTH(a.accident_date) AS month,
               LEAST(FLOOR(HOUR(a.accident_time) / 6), 3) AS period,
               l.city, w.weather_name,
               COUNT(*) AS total, SUM(a.accident_type = 'A1') AS a1,
               SUM(a.accident_type = 'A2') AS a2, SUM(a.deaths) AS deaths,
               SUM(a.injuries) AS injuries
        FROM Accidents a
        INNER JOIN Locations l ON a.location_id = l.location_id
        LEFT JOIN WeatherConditions w ON w.weather_id = a.weather_id
        {$whereSql}
        GROUP BY month, period, l.city, w.weather_name
    ", $params);

    $summary = array_fill_keys(['total', 'a1', 'a2', 'deaths', 'injuries'], 0);
    $months = array_fill(1, 12, 0);
    $hours = array_fill(0, 4, 0);
    $cities = $weatherCounts = [];
    foreach ($rows as $row) {
        $total = (int)$row['total'];
        foreach ($summary as $key => $value) {
            $summary[$key] = $value + (int)$row[$key];
        }
        if ($row['month'] !== null) {
            $months[(int)$row['month']] += $total;
        }
        if ($row['period'] !== null) {
            $hours[(int)$row['period']] += $total;
        }
        foreach (['city' => &$cities, 'weather_name' => &$weatherCounts] as $key => &$counts) {
            $label = $row[$key];
            if ($label !== null && ($key !== 'city' || $label !== '')) {
                $counts[$label] = ($counts[$label] ?? 0) + $total;
            }
        }
        unset($counts);
    }
    $monthly = ['labels' => array_map(static fn(int $m): string => $m . '月', range(1, 12)), 'values' => array_values($months)];
    $hour = ['labels' => ['00–06', '06–12', '12–18', '18–24'], 'values' => $hours];
    $chart = static function (array $counts): array {
        ksort($counts, SORT_STRING);
        arsort($counts, SORT_NUMERIC);
        return ['labels' => array_map('strval', array_keys($counts)), 'values' => array_values($counts)];
    };
    $weather = $chart($weatherCounts);
    $cityStats = $chart($cities);

    // Party statistics
    $rows = $runQuery("
        SELECT
            vt.vehicle_category AS category,
            COUNT(DISTINCT av.accident_id) AS total
        FROM AccidentVehicles av
        {$partyAccidentJoin}
        INNER JOIN VehicleTypes vt
            ON av.vehicle_type_id = vt.vehicle_type_id
        {$locationJoin}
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
