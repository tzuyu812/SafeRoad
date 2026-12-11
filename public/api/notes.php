<?php
declare(strict_types=1);

require_once __DIR__ . '/../../include/auth.php';

header('Cache-Control: no-store');

$userId = require_login();
$method = $_SERVER['REQUEST_METHOD'];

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

    // 確認項目屬於目前登入會員，並取得地點 ID。
    $stmt = $pdo->prepare(
        'SELECT wi.location_id
         FROM watchlistitems wi
         INNER JOIN watchlists w
            ON w.watchlist_id = wi.watchlist_id
         WHERE wi.item_id = ?
           AND w.user_id = ?'
    );
    $stmt->execute([$itemId, $userId]);
    $item = $stmt->fetch();

    if (!$item) {
        json_error('item_not_found', '找不到關注項目', 404);
    }

    $locationId = $item['location_id'];

    if ($locationId === null) {
        json_error('location_required', '此項目沒有關聯地點，無法新增地點備註', 422);
    }

    if ($method === 'PUT') {
        $body = json_decode(file_get_contents('php://input'), true);

        if (!is_array($body) || !isset($body['note']) || !is_string($body['note'])) {
            json_error('invalid_note', '請提供有效的備註內容', 400);
        }

        $note = trim($body['note']);

        if (mb_strlen($note, 'UTF-8') > 2000) {
            json_error('note_too_long', '備註最多 2000 個字', 422);
        }

        // 同一會員及地點若已有備註，就更新最新的一筆。
        $stmt = $pdo->prepare(
            'SELECT note_id
             FROM notes
             WHERE user_id = ? AND location_id = ?
             ORDER BY note_id DESC
             LIMIT 1'
        );
        $stmt->execute([$userId, $locationId]);
        $existing = $stmt->fetch();

        if ($existing) {
            $stmt = $pdo->prepare(
                'UPDATE notes
                 SET note_content = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE note_id = ? AND user_id = ?'
            );
            $stmt->execute([$note, $existing['note_id'], $userId]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO notes (user_id, location_id, note_content, created_at, updated_at)
                 VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
            );
            $stmt->execute([$userId, $locationId, $note]);
        }

        json_response([
            'ok' => true,
            'data' => [
                'item_id' => $itemId,
                'note' => $note
            ]
        ]);
    }

    // 刪除目前會員在此地點的備註。
    $stmt = $pdo->prepare(
        'DELETE FROM notes
         WHERE user_id = ? AND location_id = ?'
    );
    $stmt->execute([$userId, $locationId]);

    json_response([
        'ok' => true,
        'data' => ['deleted' => true]
    ]);

} catch (Throwable $e) {
    json_error('server_error', '備註操作失敗', 500);
}
