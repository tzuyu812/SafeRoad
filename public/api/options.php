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
        FROM accidents
        WHERE source_year IS NOT NULL
        ORDER BY source_year DESC
    ");

    $years = array_map(
        'intval',
        $yearStmt->fetchAll(PDO::FETCH_COLUMN)
    );

    // 2. Cities and districts that have accident records.
    $districtStmt = $pdo->query("
        SELECT DISTINCT
            l.city,
            l.district
        FROM locations AS l
        INNER JOIN accidents AS a
            ON a.location_id = l.location_id
        WHERE l.city IS NOT NULL
          AND l.city <> ''
        ORDER BY l.city ASC, l.district ASC
    ");

    $citiesMap = [];

    foreach ($districtStmt->fetchAll() as $row) {
        $city = $row['city'];

        if (!isset($citiesMap[$city])) {
            $citiesMap[$city] = [
                'name' => $city,
                'districts' => [],
                'bounds' => null,
            ];
        }

        if (
            $row['district'] !== null &&
            $row['district'] !== '' &&
            !in_array($row['district'], $citiesMap[$city]['districts'], true)
        ) {
            $citiesMap[$city]['districts'][] = $row['district'];
        }
    }

    // Calculate accident location bounds for each city.
    $boundsStmt = $pdo->query("
        SELECT
            l.city,
            MIN(l.latitude) AS south,
            MIN(l.longitude) AS west,
            MAX(l.latitude) AS north,
            MAX(l.longitude) AS east
        FROM locations AS l
        INNER JOIN accidents AS a
            ON a.location_id = l.location_id
        WHERE l.city IS NOT NULL
          AND l.city <> ''
          AND l.latitude IS NOT NULL
          AND l.longitude IS NOT NULL
        GROUP BY l.city
    ");

    foreach ($boundsStmt->fetchAll() as $row) {
        $city = $row['city'];

        if (isset($citiesMap[$city])) {
            $citiesMap[$city]['bounds'] = [
                (float)$row['south'],
                (float)$row['west'],
                (float)$row['north'],
                (float)$row['east'],
            ];
        }
    }

    $cities = array_values($citiesMap);

    // 3. Weather options.
    $weatherStmt = $pdo->query("
        SELECT
            weather_id AS id,
            weather_name AS name
        FROM weatherconditions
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
        FROM vehicletypes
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
