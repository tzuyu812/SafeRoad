<?php
declare(strict_types=1);

require_once __DIR__ . '/../../include/auth.php';

header('Cache-Control: no-store');
$userId = require_login();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (!in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, DELETE');
    json_error('method_not_allowed', '不支援此請求方法。', 405);
}
if ($method !== 'GET' && !csrf_is_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_error('forbidden', '表單驗證失敗，請重新操作。', 403);
}

function watchlist_id(mixed $value): int
{
    if (is_string($value) && preg_match('/\A[0-9]+\z/', $value)) {
        $value = filter_var(ltrim($value, '0') ?: '0', FILTER_VALIDATE_INT);
    }
    if (!is_int($value) || $value < 1) {
        json_error('bad_request', '請提供有效的清單、項目或地點編號。', 400);
    }
    return $value;
}

function watchlist_body(): stdClass
{
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if ($raw === false || strlen($raw) > 8192) {
        json_error('bad_request', '請求內容過長或無法讀取。', 400);
    }
    $body = json_decode($raw, false, 16);
    if (!$body instanceof stdClass) {
        json_error('bad_request', '請提供 JSON 物件。', 400);
    }
    return $body;
}

function watchlist_name(mixed $value): string
{
    $name = is_string($value) ? trim($value) : '';
    if (!preg_match('/\A[^\p{Cc}]{1,50}\z/u', $name)) {
        json_error('bad_request', '清單名稱需為 1–50 個字元。', 400);
    }
    return $name;
}

function watchlist_summaries(PDO $pdo, int $userId, int $locationId): array
{
    $stmt = $pdo->prepare(
        'SELECT w.watchlist_id, w.list_name, COUNT(wi.item_id) AS item_count,
                COALESCE(MAX(wi.location_id = ?), 0) AS contains_location
         FROM Watchlists AS w
         LEFT JOIN WatchlistItems AS wi ON wi.watchlist_id = w.watchlist_id
         WHERE w.user_id = ?
         GROUP BY w.watchlist_id, w.list_name, w.created_at
         ORDER BY w.created_at DESC, w.watchlist_id DESC'
    );
    $stmt->execute([$locationId, $userId]);

    $lists = [];
    foreach ($stmt as $row) {
        $lists[] = [
            'id' => (int) $row['watchlist_id'],
            'name' => $row['list_name'],
            'item_count' => (int) $row['item_count'],
            'contains' => (bool) $row['contains_location'],
        ];
    }
    return $lists;
}

function watchlist_details(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT w.watchlist_id, w.list_name, wi.item_id, wi.location_id,
                l.address, l.city, l.district, l.latitude, l.longitude, n.note_content
         FROM Watchlists AS w
         LEFT JOIN WatchlistItems AS wi ON wi.watchlist_id = w.watchlist_id
         LEFT JOIN Locations AS l ON l.location_id = wi.location_id
         LEFT JOIN Notes AS n ON n.item_id = wi.item_id
         WHERE w.user_id = ?
         ORDER BY w.created_at DESC, w.watchlist_id DESC, wi.item_id DESC'
    );
    $stmt->execute([$userId]);

    $lists = [];
    foreach ($stmt as $row) {
        $id = (int) $row['watchlist_id'];
        $lists[$id] ??= ['id' => $id, 'name' => $row['list_name'], 'items' => []];
        if ($row['item_id'] !== null) {
            $address = trim((string) $row['address']);
            $lists[$id]['items'][] = [
                'id' => (int) $row['item_id'],
                'location_id' => $row['location_id'] === null ? null : (int) $row['location_id'],
                'address' => $address !== '' ? $address : trim(($row['city'] ?? '') . ($row['district'] ?? '')),
                'lat' => $row['latitude'] === null ? null : (float) $row['latitude'],
                'lng' => $row['longitude'] === null ? null : (float) $row['longitude'],
                'note' => $row['note_content'] ?? null,
            ];
        }
    }
    return array_values($lists);
}

function watchlist_add_item(PDO $pdo, int $userId, int $listId, int $locationId): never
{
    try {
        // 用同一個 SQL 檢查清單歸屬和地點，再新增項目。
        $stmt = $pdo->prepare(
            'INSERT INTO WatchlistItems (watchlist_id, location_id)
             SELECT w.watchlist_id, l.location_id
             FROM Watchlists AS w INNER JOIN Locations AS l ON l.location_id = ?
             WHERE w.watchlist_id = ? AND w.user_id = ?'
        );
        $stmt->execute([$locationId, $listId, $userId]);
    } catch (PDOException $err) {
        $code = (int) ($err->errorInfo[1] ?? 0);
        if ($code === 1062) {
            json_error('already_exists', '這個地點已經在清單裡。', 409);
        }
        if ($code === 1452) {
            json_error('not_found', '找不到清單或地點。', 404);
        }
        throw $err;
    }
    if ($stmt->rowCount() === 0) {
        json_error('not_found', '找不到清單或地點。', 404);
    }
    json_response(['ok' => true, 'data' => [
        'item_id' => (int) $pdo->lastInsertId(),
        'watchlist_id' => $listId,
        'location_id' => $locationId,
    ]], 201);
}

// 驗證完請求才連資料庫。
if ($method === 'GET') {
    $locationId = isset($_GET['location_id']) ? watchlist_id($_GET['location_id']) : null;
} elseif ($method === 'POST') {
    $body = watchlist_body();
    // 會員中心省略 action，地圖會明確傳 create 或 add_item。
    $action = property_exists($body, 'action') ? $body->action : 'create';
    if ($action === 'create') {
        $name = watchlist_name($body->name ?? null);
        $description = $body->description ?? null;
        if ($description !== null && (!is_string($description) || !preg_match('/\A.{0,255}\z/us', $description))) {
            json_error('bad_request', '清單說明需為字串，最多 255 個字元。', 400);
        }
    } elseif ($action === 'add_item') {
        $listId = watchlist_id($body->watchlist_id ?? null);
        $locationId = watchlist_id($body->location_id ?? null);
    } else {
        json_error('bad_request', '不支援此清單操作。', 400);
    }
} elseif ($method === 'PUT') {
    $listId = watchlist_id($_GET['id'] ?? null);
    $name = watchlist_name(watchlist_body()->name ?? null);
} else {
    $removeItem = isset($_GET['item_id']);
    if ($removeItem === isset($_GET['id'])) {
        json_error('bad_request', '請只提供清單編號或項目編號其中一個。', 400);
    }
    $id = watchlist_id($removeItem ? $_GET['item_id'] : $_GET['id']);
}

try {
    $pdo = db();
    switch ($method) {
        case 'GET':
            // 帶 location_id 給地圖摘要，省略則給會員中心完整項目。
            $data = $locationId === null
                ? watchlist_details($pdo, $userId)
                : ['watchlists' => watchlist_summaries($pdo, $userId, $locationId)];
            json_response(['ok' => true, 'data' => $data]);

        case 'POST':
            if ($action === 'add_item') {
                watchlist_add_item($pdo, $userId, $listId, $locationId);
            }
            $stmt = $pdo->prepare('INSERT INTO Watchlists (user_id, list_name, description) VALUES (?, ?, ?)');
            $stmt->execute([$userId, $name, $description]);
            json_response(['ok' => true, 'data' => ['id' => (int) $pdo->lastInsertId(), 'name' => $name]], 201);

        case 'PUT':
            $stmt = $pdo->prepare('UPDATE Watchlists SET list_name = ? WHERE watchlist_id = ? AND user_id = ?');
            $stmt->execute([$name, $listId, $userId]);
            if ($stmt->rowCount() === 0) {
                // 原名稱相同也可能是零筆，確認這份清單仍屬於本人。
                $check = $pdo->prepare('SELECT 1 FROM Watchlists WHERE watchlist_id = ? AND user_id = ?');
                $check->execute([$listId, $userId]);
                if ($check->fetchColumn() === false) {
                    json_error('not_found', '找不到這份清單。', 404);
                }
            }
            json_response(['ok' => true, 'data' => ['id' => $listId, 'name' => $name]]);

        case 'DELETE':
            $sql = $removeItem
                ? 'DELETE wi FROM WatchlistItems AS wi
                   JOIN Watchlists AS w ON w.watchlist_id = wi.watchlist_id
                   WHERE wi.item_id = ? AND w.user_id = ?'
                : 'DELETE FROM Watchlists WHERE watchlist_id = ? AND user_id = ?';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$id, $userId]);
            if ($stmt->rowCount() === 0) {
                json_error('not_found', '找不到清單或項目。', 404);
            }
            json_response(['ok' => true, 'data' => null]);
    }
} catch (PDOException $err) {
    $code = (int) ($err->errorInfo[1] ?? 0);
    if ($code === 1452 && $method === 'POST' && $action === 'create') {
        json_error('unauthorized', '請重新登入。', 401);
    }
    if ($code === 1451 && $method === 'DELETE') {
        json_error('conflict', '這筆資料仍被使用，無法刪除。', 409);
    }
    json_error('server_error', '目前無法處理關注清單，請稍後再試。', 500);
}
