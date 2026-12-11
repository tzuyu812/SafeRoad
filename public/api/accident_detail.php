<?php
declare(strict_types=1);

/**
 * SafeRoad - Accident Detail API
 *
 * GET api/accident_detail.php?id=2
 */

require_once __DIR__ . '/../../include/db.php';

header('Content-Type: application/json; charset=utf-8');

// ---------------------------------------------------------
// 1. Validate HTTP method
// ---------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    json_error(
        'method_not_allowed',
        'Only GET requests are allowed',
        405
    );
}

// ---------------------------------------------------------
// 2. Validate accident ID
// ---------------------------------------------------------

$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($id === false || $id === null || $id < 1) {
    json_error(
        'bad_request',
        'A valid positive accident id is required',
        400
    );
}

try {
    $pdo = db();

    // -----------------------------------------------------
    // 3. Query accident details
    // -----------------------------------------------------

    $sql = "
        SELECT
            a.accident_id AS id,
            CONCAT(
                a.accident_date,
                ' ',
                a.accident_time
            ) AS occurred_at,
            a.accident_type AS severity,
            a.deaths,
            a.injuries,
            a.location_id,
            l.city,
            l.district,
            l.address,
            w.weather_name AS weather
        FROM accidents a
        LEFT JOIN locations l
            ON l.location_id = a.location_id
        LEFT JOIN weatherconditions w
            ON w.weather_id = a.weather_id
        WHERE a.accident_id = ?
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);

    $accident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$accident) {
        json_error(
            'not_found',
            'Accident not found',
            404
        );
    }

    // -----------------------------------------------------
    // 4. Query accident parties
    // -----------------------------------------------------

    $partySQL = "
        SELECT
            av.party_sequence AS party_no,
            vt.vehicle_category AS major,
            vt.vehicle_name AS name,
            av.age,
            av.gender,
            av.protective_equipment,
            av.cause
        FROM accidentvehicles av
        LEFT JOIN vehicletypes vt
            ON vt.vehicle_type_id = av.vehicle_type_id
        WHERE av.accident_id = ?
        ORDER BY av.party_sequence ASC
    ";

    $partyStmt = $pdo->prepare($partySQL);
    $partyStmt->execute([$id]);

    $parties = $partyStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($parties as &$party) {
        $party['party_no'] = (int)$party['party_no'];

        if ($party['age'] !== null) {
            $party['age'] = (int)$party['age'];
        }
    }
    unset($party);

    // -----------------------------------------------------
    // 5. Format response
    // -----------------------------------------------------

    $data = [
        'id' => (int)$accident['id'],
        'occurred_at' => $accident['occurred_at'],
        'severity' => $accident['severity'],
        'deaths' => (int)$accident['deaths'],
        'injuries' => (int)$accident['injuries'],
        'city' => $accident['city'],
        'district' => $accident['district'],
        'address' => $accident['address'],
        'location_id' => $accident['location_id'] !== null
            ? (int)$accident['location_id']
            : null,
        'weather' => $accident['weather'],

        // These fields are not currently available in the database.
        'light' => null,
        'road_type' => null,

        'parties' => $parties,
    ];

    json_response([
        'ok' => true,
        'data' => $data,
    ]);

} catch (PDOException $e) {
    error_log(
        'Accident Detail API database error: ' . $e->getMessage()
    );

    json_error(
        'server_error',
        'Unable to query accident details',
        500
    );

} catch (Throwable $e) {
    error_log(
        'Accident Detail API error: ' . $e->getMessage()
    );

    json_error(
        'server_error',
        'Internal server error',
        500
    );
}
