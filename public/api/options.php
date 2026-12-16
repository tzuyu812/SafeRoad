<?php
declare(strict_types=1);

/**
 * SafeRoad - Filter Options API
 *
 * GET api/options.php
 */

require_once __DIR__ . '/../../include/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    json_error('method_not_allowed', 'Only GET requests are allowed', 405);
}

try {
    $pdo = db();

    // 1. Available years, newest first.
    $yearStmt = $pdo->query("
        SELECT DISTINCT source_year
        FROM Accidents
        WHERE source_year IS NOT NULL
        ORDER BY source_year DESC
    ");

    $years = array_map(
        'intval',
        $yearStmt->fetchAll(PDO::FETCH_COLUMN)
    );

    // Collect districts and bounds from the same location scan.
    $districtStmt = $pdo->query("
        SELECT l.city, l.district,
               MIN(CASE WHEN l.longitude IS NOT NULL THEN l.latitude END) AS south,
               MIN(CASE WHEN l.latitude IS NOT NULL THEN l.longitude END) AS west,
               MAX(CASE WHEN l.longitude IS NOT NULL THEN l.latitude END) AS north,
               MAX(CASE WHEN l.latitude IS NOT NULL THEN l.longitude END) AS east
        FROM Locations l
        WHERE l.city IS NOT NULL AND l.city <> ''
          AND EXISTS (SELECT 1 FROM Accidents a WHERE a.location_id = l.location_id)
        GROUP BY l.city, l.district
        ORDER BY l.city, l.district
    ");

    $citiesMap = [];
    foreach ($districtStmt as $row) {
        $city = $row['city'];
        $citiesMap[$city] ??= ['name' => $city, 'districts' => [], 'bounds' => null];
        if ($row['district'] !== null && $row['district'] !== '') {
            $citiesMap[$city]['districts'][] = $row['district'];
        }
        if ($row['south'] !== null) {
            $bounds = array_map('floatval', [$row['south'], $row['west'], $row['north'], $row['east']]);
            $old = $citiesMap[$city]['bounds'];
            $citiesMap[$city]['bounds'] = $old === null ? $bounds : [
                min($old[0], $bounds[0]), min($old[1], $bounds[1]),
                max($old[2], $bounds[2]), max($old[3], $bounds[3]),
            ];
        }
    }

    $cities = array_values($citiesMap);

    // 3. Weather options.
    $weatherStmt = $pdo->query("
        SELECT
            weather_id AS id,
            weather_name AS name
        FROM WeatherConditions
        ORDER BY weather_id ASC
    ");

    $weather = array_map(
        static fn(array $row): array => [
            'id' => (int)$row['id'],
            'name' => $row['name'],
        ],
        $weatherStmt->fetchAll()
    );

    // 4. Vehicle / party type options.
    $partyStmt = $pdo->query("
        SELECT
            vehicle_type_id AS id,
            vehicle_category AS major,
            vehicle_name AS name
        FROM VehicleTypes
        ORDER BY vehicle_category ASC, vehicle_type_id ASC
    ");

    $partyTypes = array_map(
        static fn(array $row): array => [
            'id' => (int)$row['id'],
            'major' => $row['major'],
            'name' => $row['name'],
        ],
        $partyStmt->fetchAll()
    );

    header('Cache-Control: private, max-age=300');
    json_response([
        'ok' => true,
        'data' => [
            'years' => $years,
            'cities' => $cities,
            'weather' => $weather,
            'party_types' => $partyTypes,
        ],
    ]);

} catch (Throwable $e) {
    error_log('SafeRoad options API error: ' . $e->getMessage());

    json_error(
        'server_error',
        'Unable to retrieve filter options',
        500
    );
}
