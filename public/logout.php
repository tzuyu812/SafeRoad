<?php
declare(strict_types=1);

require_once __DIR__ . '/../include/auth.php';

header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    json_error('method_not_allowed', '請使用登出按鈕。', 405);
}

start_session();
if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
    json_error('forbidden', '表單驗證失敗，請重新操作。', 403);
}

// 先記下 Cookie 設定，等伺服器端的 Session 確認刪除後再清 Cookie。
$cookieName = session_name();
$cookie = (bool) ini_get('session.use_cookies') ? session_get_cookie_params() : null;
$_SESSION = [];
if (!@session_destroy()) {
    json_error('server_error', '目前無法完成登出，請稍後再試。', 503);
}

if ($cookie !== null) {
    // setcookie() 用 expires，其他屬性沿用原本的 Session Cookie。
    unset($cookie['lifetime']);
    if (!setcookie($cookieName, '', ['expires' => time() - 3600] + $cookie)) {
        json_error('server_error', '目前無法清除登入 Cookie，請稍後再試。', 503);
    }
}

$mockQuery = ($_GET['mock'] ?? null) === '1' ? '?mock=1' : '';
header('Location: index.php' . $mockQuery, true, 303);
exit;
