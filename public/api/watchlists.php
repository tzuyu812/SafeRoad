<?php
declare(strict_types=1);

require_once __DIR__ . '/../../include/auth.php';

header('Cache-Control: no-store');

$userId = require_login();
$method = $_SERVER['REQUEST_METHOD'];

function watchlist_body(): array
{
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) {
        json_error('invalid_json', '請提供有效的 JSON', 400);
    }
    return $body;
}

function watchlist_csrf(): void
{
    if (!csrf_is_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_error('csrf_invalid', 'CSRF 驗證失敗', 403);
    }
}

function watchlist_id(string $key): ?int
{
    $value = filter_input(INPUT_GET, $key, FILTER_VALIDATE_INT);
    return $value !== false && $value !== null && $value > 0
        ? $value
        : null;
}

try {
    $pdo = db();

    if ($method === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT watchlist_id AS id, list_name AS name
             FROM watchlists
             WHERE user_id = ?
             ORDER BY watchlist_id DESC'
        );
        $stmt->execute([$userId]);
        $lists = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            "SELECT
                wi.item_id AS id,
                wi.watchlist_id,
                COALESCE(
                    l.address,
                    CASE
                        WHEN wi.accident_id IS NOT NULL
                        THEN CONCAT('事故 #', wi.accident_id)
                        ELSE '未指定地點'
                    END
                ) AS address,
                (
                    SELECT n.note_content
                    FROM notes n
                    WHERE n.user_id = ?
                      AND n.location_id = wi.location_id
                    ORDER BY n.note_id DESC
                    LIMIT 1
                ) AS note
             FROM watchlistitems wi
             INNER JOIN watchlists w
                ON w.watchlist_id = wi.watchlist_id
             LEFT JOIN locations l
                ON l.location_id = wi.location_id
             WHERE w.user_id = ?
             ORDER BY wi.item_id DESC"
        );
        $stmt->execute([$userId, $userId]);
        $items = $stmt->fetchAll();

        foreach ($lists as &$list) {
            $list['items'] = [];
            foreach ($items as $item) {
                if ((int)$item['watchlist_id'] === (int)$list['id']) {
                    unset($item['watchlist_id']);
                    $list['items'][] = $item;
                }
            }
        }
        unset($list);

        json_response(['ok' => true, 'data' => $lists]);
    }

    if ($method === 'POST') {
        watchlist_csrf();
        $body = watchlist_body();

        // 新增清單
        if (!isset($body['watchlist_id'])) {
            $name = trim((string)($body['name'] ?? ''));

            if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
                json_error('invalid_name', '清單名稱不可空白且最多 100 字', 422);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO watchlists (user_id, list_name)
                 VALUES (?, ?)'
            );
            $stmt->execute([$userId, $name]);

            json_response([
                'ok' => true,
                'data' => [
                    'id' => (int)$pdo->lastInsertId(),
                    'name' => $name,
                    'items' => []
                ]
            ], 201);
        }

        // 新增清單項目
        $listId = filter_var($body['watchlist_id'], FILTER_VALIDATE_INT);
        $locationId = isset($body['location_id'])
            ? filter_var($body['location_id'], FILTER_VALIDATE_INT)
            : null;
        $accidentId = isset($body['accident_id'])
            ? filter_var($body['accident_id'], FILTER_VALIDATE_INT)
            : null;

        if (!$listId || $listId < 1 ||
            (($locationId === null || $locationId === false) &&
             ($accidentId === null || $accidentId === false))) {
            json_error('invalid_item', '請提供清單 ID 及地點或事故 ID', 422);
        }

        $stmt = $pdo->prepare(
            'SELECT watchlist_id FROM watchlists
             WHERE watchlist_id = ? AND user_id = ?'
        );
        $stmt->execute([$listId, $userId]);

        if (!$stmt->fetch()) {
            json_error('watchlist_not_found', '找不到關注清單', 404);
        }

        if ($locationId !== null && $locationId !== false) {
            $stmt = $pdo->prepare(
                'SELECT location_id FROM locations WHERE location_id = ?'
            );
            $stmt->execute([$locationId]);
            if (!$stmt->fetch()) {
                json_error('location_not_found', '找不到地點', 404);
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO watchlistitems
                (watchlist_id, location_id, accident_id, added_at)
             VALUES (?, ?, ?, CURRENT_TIMESTAMP)'
        );
        $stmt->execute([
            $listId,
            $locationId ?: null,
            $accidentId ?: null
        ]);

        json_response([
            'ok' => true,
            'data' => ['id' => (int)$pdo->lastInsertId()]
        ], 201);
    }

    if ($method === 'PUT') {
        watchlist_csrf();

        $id = watchlist_id('id');
        if ($id === null) {
            json_error('invalid_id', '請提供有效的清單 ID', 400);
        }

        $body = watchlist_body();
        $name = trim((string)($body['name'] ?? ''));

        if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
            json_error('invalid_name', '清單名稱不可空白且最多 100 字', 422);
        }

        $stmt = $pdo->prepare(
            'UPDATE watchlists
             SET list_name = ?
             WHERE watchlist_id = ? AND user_id = ?'
        );
        $stmt->execute([$name, $id, $userId]);

        $stmt = $pdo->prepare(
            'SELECT watchlist_id FROM watchlists
             WHERE watchlist_id = ? AND user_id = ?'
        );
        $stmt->execute([$id, $userId]);

        if (!$stmt->fetch()) {
            json_error('watchlist_not_found', '找不到關注清單', 404);
        }

        json_response([
            'ok' => true,
            'data' => ['id' => $id, 'name' => $name]
        ]);
    }

    if ($method === 'DELETE') {
        watchlist_csrf();

        $itemId = watchlist_id('item_id');
        $listId = watchlist_id('id');

        if ($itemId !== null) {
            $stmt = $pdo->prepare(
                'DELETE wi FROM watchlistitems wi
                 INNER JOIN watchlists w
                    ON w.watchlist_id = wi.watchlist_id
                 WHERE wi.item_id = ? AND w.user_id = ?'
            );
            $stmt->execute([$itemId, $userId]);

            if ($stmt->rowCount() === 0) {
                json_error('item_not_found', '找不到關注項目', 404);
            }

            json_response(['ok' => true, 'data' => ['deleted' => true]]);
        }

        if ($listId === null) {
            json_error('invalid_id', '請提供清單 ID 或項目 ID', 400);
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT watchlist_id FROM watchlists
             WHERE watchlist_id = ? AND user_id = ?'
        );
        $stmt->execute([$listId, $userId]);

        if (!$stmt->fetch()) {
            $pdo->rollBack();
            json_error('watchlist_not_found', '找不到關注清單', 404);
        }

        $stmt = $pdo->prepare(
            'DELETE FROM watchlistitems WHERE watchlist_id = ?'
        );
        $stmt->execute([$listId]);

        $stmt = $pdo->prepare(
            'DELETE FROM watchlists
             WHERE watchlist_id = ? AND user_id = ?'
        );
        $stmt->execute([$listId, $userId]);

        $pdo->commit();

        json_response(['ok' => true, 'data' => ['deleted' => true]]);
    }

    header('Allow: GET, POST, PUT, DELETE');
    json_error('method_not_allowed', 'Method not allowed.', 405);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_error('server_error', '關注清單操作失敗', 500);
}
