<?php
declare(strict_types=1);

require_once __DIR__ . '/../../include/auth.php';

header('Cache-Control: no-store');

$userId = require_login();
$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['PUT', 'DELETE'], true)) {
    header('Allow: PUT, DELETE');
    json_error('method_not_allowed', 'Only PUT and DELETE are allowed.', 405);
}

if (!csrf_is_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_error('csrf_invalid', 'CSRF 驗證失敗', 403);
}

$itemId = filter_input(INPUT_GET, 'item_id', FILTER_VALIDATE_INT);

if ($itemId === false || $itemId === null || $itemId < 1) {
    json_error('invalid_item_id', '請提供有效的 item_id', 400);
}

try {
    $pdo = db();

    // 確認項目存在，且屬於目前登入會員。
    $stmt = $pdo->prepare(
        'SELECT wi.item_id
         FROM WatchlistItems AS wi
         INNER JOIN Watchlists AS w
             ON w.watchlist_id = wi.watchlist_id
         WHERE wi.item_id = ? AND w.user_id = ?'
    );
    $stmt->execute([$itemId, $userId]);

    if (!$stmt->fetch()) {
        json_error('item_not_found', '找不到此關注項目或沒有權限', 404);
    }

    if ($method === 'PUT') {
        $body = json_decode(file_get_contents('php://input'), true);

        if (!is_array($body) || !isset($body['note']) || !is_string($body['note'])) {
            json_error('invalid_note', '請提供有效的備註內容', 400);
        }

        $note = trim($body['note']);
        $noteLength = preg_match_all('/./us', $note);

        if ($noteLength === false || $noteLength > 2000) {
            json_error('invalid_note', '備註不可超過 2000 個字元', 422);
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $note)) {
            json_error('invalid_note', '備註不可包含控制字元', 422);
        }

        // Notes 透過 item_id 關聯，每個項目最多一則備註。
        $stmt = $pdo->prepare(
            'INSERT INTO Notes (item_id, note_content)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE
                 note_content = VALUES(note_content)'
        );
        $stmt->execute([$itemId, $note]);

        json_response([
            'ok' => true,
            'data' => [
                'item_id' => $itemId,
                'note' => $note
            ]
        ]);
    }

    // 僅刪除目前登入會員所擁有項目的備註。
    $stmt = $pdo->prepare(
        'DELETE n
         FROM Notes AS n
         INNER JOIN WatchlistItems AS wi
             ON wi.item_id = n.item_id
         INNER JOIN Watchlists AS w
             ON w.watchlist_id = wi.watchlist_id
         WHERE n.item_id = ? AND w.user_id = ?'
    );
    $stmt->execute([$itemId, $userId]);

    json_response([
        'ok' => true,
        'data' => [
            'item_id' => $itemId,
            'note' => null
        ]
    ]);

} catch (PDOException $e) {
    json_error('database_error', '備註操作失敗', 500);
}
