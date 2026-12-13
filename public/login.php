<?php
declare(strict_types=1);

require_once __DIR__ . '/../include/auth.php';

start_session();
header('Cache-Control: no-store');

// 只允許回到這幾個頁面，避免把登入後的使用者導到站外。
$back = $_GET['back'] ?? null;
if (!in_array($back, ['index.php', 'stats.php', 'compare.php', 'member.php'], true)) {
    $back = 'index.php';
}
$mockQuery = ($_GET['mock'] ?? null) === '1' ? '?mock=1' : '';
$returnTo = $back . $mockQuery;
$loginUrl = 'login.php?back=' . $back . ($mockQuery === '' ? '' : '&mock=1');

if (is_logged_in()) {
    header('Location: ' . $returnTo, true, 303);
    exit;
}

$token = csrf_token();
$email = '';
$error = '';

if ($token === null) {
    http_response_code(503);
    $error = '登入服務暫時無法使用，請稍後再試。';
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = '表單驗證失敗，請重新送出。';
    } elseif (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || $password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
        http_response_code(422);
        $error = '請檢查 Email 和密碼格式。';
    } else {
        try {
            $stmt = db()->prepare('SELECT user_id, username, password_hash FROM Users WHERE email = :email');
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            // 查無帳號也跑一次雜湊驗證，避免明顯的回應時間差。
            $hash = $user['password_hash'] ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            $verified = password_verify($password, $hash);
            if (!$user || !$verified) {
                http_response_code(401);
                $error = 'Email 或密碼錯誤。';
            } else {
                $userId = filter_var($user['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                // 先換 Session ID，成功後才寫入登入身分。
                if ($userId === false || !@session_regenerate_id(true)) {
                    http_response_code(503);
                    $error = '登入服務暫時無法使用，請稍後再試。';
                } else {
                    unset($_SESSION['csrf_token']);
                    $_SESSION['user_id'] = $userId;
                    $_SESSION['username'] = $user['username'];
                    header('Location: ' . $returnTo, true, 303);
                    exit;
                }
            }
        } catch (PDOException) {
            http_response_code(503);
            $error = '登入服務暫時無法使用，請稍後再試。';
        }
    }
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="zh-Hant">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>會員登入｜SafeRoad</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<main class="container py-5">
  <div class="row justify-content-center">
    <section class="col-sm-10 col-md-7 col-lg-5">
      <a class="d-inline-block mb-3" href="index.php<?= e($mockQuery) ?>">返回事故地圖</a>
      <div class="card shadow-sm">
        <div class="card-body p-4">
          <h1 class="h4 mb-3">會員登入</h1>
          <?php if ($error !== ''): ?>
            <p class="alert alert-danger" role="alert"><?= e($error) ?></p>
          <?php endif; ?>
          <?php if ($token !== null): ?>
            <form method="post" action="<?= e($loginUrl) ?>">
              <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
              <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="100"
                       autocomplete="username" value="<?= e($email) ?>" required>
              </div>
              <div class="mb-3">
                <label class="form-label" for="password">密碼</label>
                <input class="form-control" id="password" name="password" type="password"
                       autocomplete="current-password" required>
              </div>
              <button class="btn btn-primary" type="submit">登入</button>
              <a class="btn btn-link" href="register.php<?= e($mockQuery) ?>">註冊會員</a>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </section>
  </div>
</main>
</body>
</html>
