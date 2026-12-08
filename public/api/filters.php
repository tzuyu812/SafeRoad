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

// 地圖會送數字字串，API 也接受 JSON 整數。
function saved_filter_int(mixed $value, int $min, int $max): ?int
{
    if (is_string($value) && preg_match('/\A[0-9]+\z/', $value)) {
        $value = filter_var(ltrim($value, '0') ?: '0', FILTER_VALIDATE_INT);
    }

    return is_int($value) && $value >= $min && $value <= $max ? $value : null;
}

function saved_filter_text(mixed $value, int $max): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $value = trim($value);
    return preg_match('/\A[^\p{Cc}]{1,' . $max . '}\z/u', $value) ? $value : null;
}

function saved_filter_body(): stdClass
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

// 只存地圖支援的篩選欄位，保留空物件代表沒有指定條件。
function saved_filter_conditions(stdClass $input): stdClass
{
    $ranges = [
        'year' => [1000, 9999],
        'hour_from' => [0, 23],
        'hour_to' => [1, 24],
        'weather' => [1, 2147483647],
        'party_type' => [1, 2147483647],
    ];
    $filter = new stdClass();

    foreach (get_object_vars($input) as $key => $value) {
        $clean = match ($key) {
            'city' => saved_filter_text($value, 20),
            'district' => saved_filter_text($value, 30),
            'severity' => in_array($value, ['A1', 'A2', 'A1,A2', 'A2,A1'], true) ? $value : null,
            default => isset($ranges[$key])
                ? saved_filter_int($value, $ranges[$key][0], $ranges[$key][1])
                : null,
        };
        if ($clean === null) {
            json_error('bad_request', '篩選條件含有不支援的欄位或值。', 400);
        }
        $filter->$key = $clean;
    }

    if (isset($filter->district) && !isset($filter->city)) {
        json_error('bad_request', '指定鄉鎮市區時也要指定縣市。', 400);
    }
    if (isset($filter->hour_from) !== isset($filter->hour_to)
        || (isset($filter->hour_from) && $filter->hour_from >= $filter->hour_to)) {
        json_error('bad_request', '請指定有效的起訖時段。', 400);
    }

    return $filter;
}

// 先驗證輸入，再連資料庫，格式錯誤時直接回應。
if ($method === 'PUT' || $method === 'DELETE') {
    $id = saved_filter_int($_GET['id'] ?? null, 1, PHP_INT_MAX);
    if ($id === null) {
        json_error('bad_request', '請提供有效的收藏編號。', 400);
    }
}

if ($method === 'POST' || $method === 'PUT') {
    $body = saved_filter_body();
    $name = saved_filter_text($body->name ?? null, 50);
    if ($name === null) {
        json_error('bad_request', '收藏名稱需為 1–50 個字元。', 400);
    }
}

if ($method === 'POST') {
    if (!(($body->filter ?? null) instanceof stdClass)) {
        json_error('bad_request', 'filter 必須是 JSON 物件。', 400);
    }
    $filter = saved_filter_conditions($body->filter);
}

try {
    $pdo = db();
    switch ($method) {
        case 'GET':
            $stmt = $pdo->prepare(
                'SELECT filter_id, filter_name, filter_json FROM SavedFilters
                 WHERE user_id = ? ORDER BY filter_id DESC'
            );
            $stmt->execute([$userId]);
            $filters = [];
            foreach ($stmt as $row) {
                $filter = json_decode($row['filter_json'], false, 512, JSON_THROW_ON_ERROR);
                if (!$filter instanceof stdClass) {
                    json_error('server_error', '收藏資料格式錯誤。', 500);
                }
                $filters[] = ['id' => (int) $row['filter_id'], 'name' => $row['filter_name'], 'filter' => $filter];
            }
            json_response(['ok' => true, 'data' => $filters]);

        case 'POST':
            $stmt = $pdo->prepare('INSERT INTO SavedFilters (user_id, filter_name, filter_json) VALUES (?, ?, ?)');
            $stmt->execute([$userId, $name, json_encode($filter, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            json_response(['ok' => true, 'data' => ['id' => (int) $pdo->lastInsertId(), 'name' => $name, 'filter' => $filter]], 201);

        case 'PUT':
            $stmt = $pdo->prepare('UPDATE SavedFilters SET filter_name = ? WHERE filter_id = ? AND user_id = ?');
            $stmt->execute([$name, $id, $userId]);
            if ($stmt->rowCount() === 0) {
                // 設成同一個名稱時 MySQL 可能回傳零筆變更，另外確認是不是自己的收藏。
                $check = $pdo->prepare('SELECT 1 FROM SavedFilters WHERE filter_id = ? AND user_id = ?');
                $check->execute([$id, $userId]);
                if ($check->fetchColumn() === false) {
                    json_error('not_found', '找不到這筆收藏。', 404);
                }
            }
            json_response(['ok' => true, 'data' => ['id' => $id, 'name' => $name]]);

        case 'DELETE':
            $stmt = $pdo->prepare('DELETE FROM SavedFilters WHERE filter_id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            if ($stmt->rowCount() === 0) {
                json_error('not_found', '找不到這筆收藏。', 404);
            }
            json_response(['ok' => true, 'data' => null]);
    }
} catch (PDOException | JsonException) {
    json_error('server_error', '目前無法處理收藏條件，請稍後再試。', 500);
}
