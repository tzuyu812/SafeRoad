<?php
declare(strict_types=1);

/**
 * SafeRoad - Accident Map API
 *
 * GET api/accidents.php
 *
 * Required:
 *   south, west, north, east, mode(points|grid)
 *
 * Optional:
 *   year, city, district, severity, hour_from, hour_to,
 *   weather, party_type, page, per_page, precision
 */

require_once __DIR__ . '/../../include/db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    json_error('method_not_allowed', 'Only GET is allowed.', 405);
}

function accident_bad_request(string $message): never
{
    json_error('bad_request', $message, 400);
}

/**
 * Read and validate a numeric query parameter.
 */
function accident_number(
    string $name,
    float $min,
    float $max
): float {
    $value = $_GET[$name] ?? null;

    if (!is_string($value) || $value === '' || !is_numeric($value)) {
        accident_bad_request("Invalid parameter: {$name}");
    }

    $number = (float)$value;

    if (!is_finite($number) || $number < $min || $number > $max) {
        accident_bad_request("Out of range: {$name}");
    }

    return $number;
}

/**
 * Read a positive integer query parameter.
 */
function accident_positive_int(
    string $name,
    ?int $default = null
): ?int {
    if (!isset($_GET[$name])) {
        return $default;
    }

    // Reject array parameters before filter_var().
    if (!is_string($_GET[$name])) {
        accident_bad_request("Invalid parameter: {$name}");
    }

    $value = filter_var($_GET[$name], FILTER_VALIDATE_INT);

    if ($value === false || $value < 1) {
        accident_bad_request("Invalid parameter: {$name}");
    }

    return $value;
}

/**
 * Build the shared WHERE conditions.
 *
 * Positional placeholders are used because PDO native prepares
 * do not support reusing the same named placeholder reliably.
 */
function accident_build_conditions(array $params): array
{
    $conditions = [
        'l.latitude IS NOT NULL',
        'l.longitude IS NOT NULL',
        'l.latitude BETWEEN ? AND ?',
        'l.longitude BETWEEN ? AND ?',
    ];

    $values = [
        $params['south'],
        $params['north'],
        $params['west'],
        $params['east'],
    ];

    if ($params['year'] !== null) {
        $conditions[] = 'a.source_year = ?';
        $values[] = $params['year'];
    }

    if ($params['city'] !== null) {
        $conditions[] = 'l.city = ?';
        $values[] = $params['city'];
    }

    if ($params['district'] !== null) {
        $conditions[] = 'l.district = ?';
        $values[] = $params['district'];
    }

    if ($params['severity'] !== null) {
        $placeholders = implode(
            ', ',
            array_fill(0, count($params['severity']), '?')
        );

        $conditions[] = "a.accident_type IN ({$placeholders})";

        foreach ($params['severity'] as $severity) {
            $values[] = $severity;
        }
    }

    if ($params['hour_from'] !== null) {
        $conditions[] = 'a.accident_time >= ?';
        $values[] = sprintf('%02d:00:00', $params['hour_from']);
    }

    if ($params['hour_to'] !== null) {
        $conditions[] = 'a.accident_time < ?';
        $values[] = sprintf('%02d:00:00', $params['hour_to']);
    }

    if ($params['weather'] !== null) {
        $conditions[] = 'a.weather_id = ?';
        $values[] = $params['weather'];
    }

    if ($params['party_type'] !== null) {
        $conditions[] = '
            EXISTS (
                SELECT 1
                FROM AccidentVehicles av
                WHERE av.accident_id = a.accident_id
                  AND av.vehicle_type_id = ?
            )
        ';
        $values[] = $params['party_type'];
    }

    return [
        ' WHERE ' . implode(' AND ', $conditions),
        $values,
    ];
}

try {
    // ---------------------------------------------------------
    // 1. Validate required map parameters
    // ---------------------------------------------------------

    foreach (['south', 'west', 'north', 'east', 'mode'] as $required) {
        if (!isset($_GET[$required])) {
            accident_bad_request("Missing parameter: {$required}");
        }
    }

    $south = accident_number('south', -90, 90);
    $west = accident_number('west', -180, 180);
    $north = accident_number('north', -90, 90);
    $east = accident_number('east', -180, 180);

    if ($south > $north || $west > $east) {
        accident_bad_request('Invalid map boundaries');
    }

    $mode = $_GET['mode'];

    if (!is_string($mode) || !in_array($mode, ['points', 'grid'], true)) {
        accident_bad_request('mode must be points or grid');
    }

    // ---------------------------------------------------------
    // 2. Validate optional filters
    // ---------------------------------------------------------

    $year = accident_positive_int('year');

    $city = $_GET['city'] ?? null;
    $district = $_GET['district'] ?? null;

    foreach (['city', 'district'] as $name) {
        if (isset($_GET[$name])) {
            if (
                !is_string($_GET[$name]) ||
                trim($_GET[$name]) === ''
            ) {
                accident_bad_request("Invalid parameter: {$name}");
            }
        }
    }

    if ($city !== null) {
        $city = trim($city);
    }

    if ($district !== null) {
        $district = trim($district);

        if ($city === null) {
            accident_bad_request('district requires city');
        }
    }

    $severity = ['A1', 'A2'];

    if (isset($_GET['severity'])) {
        if (!is_string($_GET['severity'])) {
            accident_bad_request('Invalid severity');
        }

        $severity = array_values(array_unique(
            explode(',', $_GET['severity'])
        ));

        if (
            count($severity) === 0 ||
            array_diff($severity, ['A1', 'A2'])
        ) {
            accident_bad_request('severity must contain A1 or A2');
        }
    }

    $hourFrom = null;
    $hourTo = null;

    if (isset($_GET['hour_from'])) {
        if (!is_string($_GET['hour_from'])) {
            accident_bad_request('Invalid hour_from');
        }

        $hourFrom = filter_var(
            $_GET['hour_from'],
            FILTER_VALIDATE_INT
        );

        if ($hourFrom === false || $hourFrom < 0 || $hourFrom > 23) {
            accident_bad_request('Invalid hour_from');
        }
    }

    if (isset($_GET['hour_to'])) {
        if (!is_string($_GET['hour_to'])) {
            accident_bad_request('Invalid hour_to');
        }

        $hourTo = filter_var(
            $_GET['hour_to'],
            FILTER_VALIDATE_INT
        );

        if ($hourTo === false || $hourTo < 1 || $hourTo > 24) {
            accident_bad_request('Invalid hour_to');
        }
    }

    if (
        ($hourFrom === null) !== ($hourTo === null) ||
        (
            $hourFrom !== null &&
            $hourTo !== null &&
            $hourFrom >= $hourTo
        )
    ) {
        accident_bad_request('hour_from and hour_to must be a valid pair');
    }

    $weather = accident_positive_int('weather');
    $partyType = accident_positive_int('party_type');

    // ---------------------------------------------------------
    // 3. Validate pagination and grid precision
    // ---------------------------------------------------------

    $page = 1;
    $perPage = 1000;
    $precision = 2;

    // Points mode: validate pagination parameters only.
    if ($mode === 'points') {
        $page = accident_positive_int('page', 1);
        $perPage = accident_positive_int('per_page', 1000);

        if ($perPage > 1000) {
            accident_bad_request('per_page cannot exceed 1000');
        }
    }

    // Grid mode: validate precision only.
    if ($mode === 'grid' && isset($_GET['precision'])) {
        if (!is_string($_GET['precision'])) {
            accident_bad_request('Invalid precision');
        }

        $precisionValue = filter_var(
            $_GET['precision'],
            FILTER_VALIDATE_INT
        );

        if (
            $precisionValue === false ||
            !in_array($precisionValue, [1, 2, 3], true)
        ) {
            accident_bad_request('precision must be 1, 2, or 3');
        }

        $precision = $precisionValue;
    }

    // ---------------------------------------------------------
    // 4. Build SQL conditions
    // ---------------------------------------------------------

    $filters = [
        'south' => $south,
        'west' => $west,
        'north' => $north,
        'east' => $east,
        'year' => $year,
        'city' => $city,
        'district' => $district,
        'severity' => $severity,
        'hour_from' => $hourFrom,
        'hour_to' => $hourTo,
        'weather' => $weather,
        'party_type' => $partyType,
    ];

    [$whereSQL, $whereValues] = accident_build_conditions($filters);

    $pdo = db();

    // ---------------------------------------------------------
    // 5. Count matching accidents
    // ---------------------------------------------------------

    // ---------------------------------------------------------
    // 6. Grid mode
    // ---------------------------------------------------------

    if ($mode === 'grid') {
        $gridSQL = "
            SELECT
                ROUND(l.latitude, {$precision}) AS lat,
                ROUND(l.longitude, {$precision}) AS lng,
                COUNT(*) AS count,
                SUM(a.accident_type = 'A1') AS a1,
                AVG(l.latitude) AS avg_lat,
                AVG(l.longitude) AS avg_lng,
                SUM(COUNT(*)) OVER () AS total
            FROM Accidents a
            INNER JOIN Locations l
                ON l.location_id = a.location_id
            {$whereSQL}
            GROUP BY
                ROUND(l.latitude, {$precision}),
                ROUND(l.longitude, {$precision})
            ORDER BY count DESC, lat, lng
            LIMIT 5000
        ";

        $stmt = $pdo->prepare($gridSQL);
        $stmt->execute($whereValues);

        $cells = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $total = (int)($cells[0]['total'] ?? 0);
        foreach ($cells as &$cell) {
            unset($cell['total']);
            $cell['lat'] = (float)$cell['lat'];
            $cell['lng'] = (float)$cell['lng'];
            $cell['avg_lat'] = (float)$cell['avg_lat'];
            $cell['avg_lng'] = (float)$cell['avg_lng'];
            $cell['count'] = (int)$cell['count'];
            $cell['a1'] = (int)$cell['a1'];
        }
        unset($cell);

        json_response([
            'ok' => true,
            'data' => [
                'mode' => 'grid',
                'precision' => $precision,
                'total' => $total,
                'cells' => $cells,
            ],
        ]);
    }

    // ---------------------------------------------------------
    // 7. Points mode
    // ---------------------------------------------------------

    $countSQL = "
        SELECT COUNT(*)
        FROM Accidents a
        INNER JOIN Locations l
            ON l.location_id = a.location_id
        {$whereSQL}
    ";

    $countStmt = $pdo->prepare($countSQL);
    $countStmt->execute($whereValues);

    $total = (int)$countStmt->fetchColumn();

    $maxResults = 5000;
    $perPage = min($perPage, 1000);

    // Check the page limit before calculating the offset.
    $maxPage = intdiv($maxResults - 1, $perPage) + 1;

    if ($page > $maxPage) {
        $offset = $maxResults;
    } else {
        $offset = ($page - 1) * $perPage;
    }

    if ($offset >= $maxResults) {
        json_response([
            'ok' => true,
            'data' => [
                'mode' => 'points',
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'has_more' => false,
                'items' => [],
            ],
        ]);
    }

    $remaining = $maxResults - $offset;
    $limit = min($perPage, $remaining);

    $pointsSQL = "
        SELECT
            a.accident_id AS id,
            l.latitude AS lat,
            l.longitude AS lng,
            a.accident_type AS severity
        FROM Accidents a
        INNER JOIN Locations l
            ON l.location_id = a.location_id
        {$whereSQL}
        ORDER BY a.accident_id ASC
        LIMIT ? OFFSET ?
    ";

    $stmt = $pdo->prepare($pointsSQL);

    $index = 1;

    foreach ($whereValues as $value) {
        $type = is_int($value)
            ? PDO::PARAM_INT
            : PDO::PARAM_STR;

        $stmt->bindValue($index++, $value, $type);
    }

    $stmt->bindValue($index++, $limit, PDO::PARAM_INT);
    $stmt->bindValue($index, $offset, PDO::PARAM_INT);

    $stmt->execute();

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($items as &$item) {
        $item['id'] = (int)$item['id'];
        $item['lat'] = (float)$item['lat'];
        $item['lng'] = (float)$item['lng'];
    }
    unset($item);

    $hasMore = (
        $offset + count($items) < min($total, $maxResults)
    );

    json_response([
        'ok' => true,
        'data' => [
            'mode' => 'points',
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'has_more' => $hasMore,
            'items' => $items,
        ],
    ]);

} catch (PDOException $e) {
    error_log('Accidents API database error: ' . $e->getMessage());

    json_error(
        'server_error',
        'Unable to query accident data',
        500
    );

} catch (Throwable $e) {
    error_log('Accidents API error: ' . $e->getMessage());

    json_error(
        'server_error',
        'Internal server error',
        500
    );
}
