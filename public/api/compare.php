<?php
declare(strict_types=1);

require_once __DIR__ . '/../../include/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    json_error('method_not_allowed', 'Only GET is allowed.', 405);
}

try {
    $mode = trim((string)($_GET['mode'] ?? ''));
    $itemsRaw = trim((string)($_GET['items'] ?? ''));

    if (!in_array($mode, ['year', 'city'], true)) {
        json_error('bad_request', 'mode must be year or city.', 400);
    }

    if ($itemsRaw === '') {
        json_error('bad_request', 'items is required.', 400);
    }

    $items = array_map('trim', explode(',', $itemsRaw));

    if (count($items) < 2 || count($items) > 10) {
        json_error('bad_request', 'items must contain 2 to 10 values.', 400);
    }

    if (in_array('', $items, true)) {
        json_error('bad_request', 'items cannot contain empty values.', 400);
    }

    if (count(array_unique($items)) !== count($items)) {
        json_error('bad_request', 'Duplicate items are not allowed.', 400);
    }

    if ($mode === 'year') {
        foreach ($items as $item) {
            if (!preg_match('/^\d{4}$/', $item)) {
                json_error('bad_request', 'Each year must be four digits.', 400);
            }
        }
    } else {
        foreach ($items as $item) {
            if (mb_strlen($item, 'UTF-8') > 20) {
                json_error('bad_request', 'City name is too long.', 400);
            }
        }
    }

    $pdo = db();

    $labels = [];
    $accidents = [];
    $deaths = [];
    $injuries = [];

    foreach ($items as $item) {
        if ($mode === 'year') {
            $sql = "
                SELECT
                    COUNT(*) AS accidents,
                    COALESCE(SUM(a.deaths), 0) AS deaths,
                    COALESCE(SUM(a.injuries), 0) AS injuries
                FROM accidents a
                WHERE a.source_year = ?
            ";
            $value = (int)$item;
        } else {
            $sql = "
                SELECT
                    COUNT(*) AS accidents,
                    COALESCE(SUM(a.deaths), 0) AS deaths,
                    COALESCE(SUM(a.injuries), 0) AS injuries
                FROM accidents a
                INNER JOIN locations l
                    ON a.location_id = l.location_id
                WHERE l.city = ?
            ";
            $value = $item;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$value]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $labels[] = $item;
        $accidents[] = (int)$row['accidents'];
        $deaths[] = (int)$row['deaths'];
        $injuries[] = (int)$row['injuries'];
    }

    json_response([
        'ok' => true,
        'data' => [
            'labels' => $labels,
            'series' => [
                'accidents' => $accidents,
                'deaths' => $deaths,
                'injuries' => $injuries,
            ],
        ],
    ]);

} catch (Throwable $e) {
    error_log('Compare API error: ' . $e->getMessage());
    json_error('internal_error', 'An internal server error occurred.', 500);
}