<?php
declare(strict_types=1);

require_once __DIR__ . '/../../include/auth.php';

header('Cache-Control: no-store');

$userId = require_login();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    try {
        $stmt = db()->prepare(
            'SELECT username, email FROM Users WHERE user_id = ?'
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            json_error('user_not_found', '找不到會員資料', 404);
        }

        json_response(['ok' => true, 'data' => $user]);
    } catch (PDOException $e) {
        json_error('database_error', '讀取會員資料失敗', 500);
    }
}

if ($method !== 'PUT') {
    header('Allow: GET, PUT');
    json_error('method_not_allowed', 'Only GET and PUT are allowed.', 405);
}

if (!csrf_is_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_error('csrf_invalid', 'CSRF 驗證失敗', 403);
}

$body = json_decode(file_get_contents('php://input'), true);

if (!is_array($body)) {
    json_error('invalid_json', '請提供有效的 JSON', 400);
}

if (
    !is_string($body['username'] ?? null) ||
    !is_string($body['email'] ?? null)
) {
    json_error('invalid_input', 'username 與 email 必須是字串', 422);
}

$username = trim($body['username']);
$email = trim($body['email']);

$nameLength = preg_match_all('/./us', $username);

if ($username === '' || $nameLength === false || $nameLength > 50) {
    json_error('invalid_username', '會員名稱必須為 1 至 50 個字元', 422);
}

if (preg_match('/[\x00-\x1F\x7F]/u', $username)) {
    json_error('invalid_username', '會員名稱不可包含控制字元', 422);
}

if (
    strlen($email) > 100 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    json_error('invalid_email', 'Email 格式不正確或超過 100 字元', 422);
}

try {
    $stmt = db()->prepare(
        'UPDATE Users
         SET username = ?, email = ?
         WHERE user_id = ?'
    );
    $stmt->execute([$username, $email, $userId]);

    $_SESSION['username'] = $username;

    json_response([
        'ok' => true,
        'data' => [
            'username' => $username,
            'email' => $email
        ]
    ]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        json_error('duplicate_account', '會員名稱或 Email 已被使用', 409);
    }

    json_error('database_error', '更新會員資料失敗', 500);
}
