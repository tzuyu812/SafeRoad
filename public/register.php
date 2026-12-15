<?php
declare(strict_types=1);

require_once __DIR__ . '/../include/auth.php';

start_session();
header('Cache-Control: no-store');

$mockQuery = ($_GET['mock'] ?? null) === '1' ? '?mock=1' : '';
$token = csrf_token();
$username = '';
$email = '';
$error = '';
$registered = ($_SESSION['registration_complete'] ?? false) === true;
unset($_SESSION['registration_complete']);

if ($token === null) {
    http_response_code(503);
    $error = '目前無法完成註冊，請稍後再試。';
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $registered = false;
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = '表單驗證失敗，請重新送出。';
    } elseif (!preg_match('/\A[^\p{Cc}]{1,50}\z/u', $username)) {
        http_response_code(422);
        $error = '會員名稱請輸入 1–50 個字元，且不能包含控制字元。';
    } elseif (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        $error = '請輸入有效的 Email，最多 100 個字元。';
    } elseif (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        // PHP 8.1 的預設雜湊用 bcrypt，超過 72 位元組的密碼會被截掉。
        http_response_code(422);
        $error = '密碼須為 12–72 位元組，建議使用較長的密碼片語。';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            if ($hash === false) {
                throw new RuntimeException();
            }

            $stmt = db()->prepare(
                'INSERT INTO Users (username, email, password_hash) VALUES (:username, :email, :password_hash)'
            );
            $stmt->execute(['username' => $username, 'email' => $email, 'password_hash' => $hash]);

            // 成功後用 GET 顯示結果，重新整理頁面也不會再新增一次。
            $_SESSION['registration_complete'] = true;
            header('Location: register.php' . $mockQuery, true, 303);
            exit;
        } catch (PDOException $err) {
            if (($err->errorInfo[1] ?? null) === 1062) {
                http_response_code(409);
                $error = '此會員名稱或 Email 已被使用。';
            } else {
                http_response_code(503);
                $error = '目前無法完成註冊，請稍後再試。';
            }
        } catch (RuntimeException | ValueError) {
            http_response_code(503);
            $error = '目前無法完成註冊，請稍後再試。';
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
  <title>會員註冊｜SafeRoad</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<main class="container py-5">
  <div class="row justify-content-center">
    <section class="col-sm-10 col-md-7 col-lg-5">
      <a class="d-inline-block mb-3" href="index.php<?= e($mockQuery) ?>">返回事故地圖</a>
      <div class="card shadow-sm">
        <div class="card-body p-4">
          <h1 class="h4 mb-3">會員註冊</h1>
          <?php if ($registered): ?>
            <p class="alert alert-success" role="status">註冊完成。請用註冊時的 Email 與密碼登入。</p>
            <?php if (is_file(__DIR__ . '/login.php')): ?>
              <a class="btn btn-primary" href="login.php<?= e($mockQuery) ?>">前往登入</a>
            <?php else: ?>
              <p class="mb-0">登入頁面目前尚未開放。</p>
            <?php endif; ?>
          <?php else: ?>
            <?php if ($error !== ''): ?>
              <p class="alert alert-danger" role="alert"><?= e($error) ?></p>
            <?php endif; ?>
            <?php if ($token !== null): ?>
              <form method="post" action="register.php<?= e($mockQuery) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                <div class="mb-3">
                  <label class="form-label" for="username">會員名稱</label>
                  <input class="form-control" id="username" name="username" maxlength="50"
                         autocomplete="username" value="<?= e($username) ?>" required>
                </div>
                <div class="mb-3">
                  <label class="form-label" for="email">Email</label>
                  <input class="form-control" id="email" name="email" type="email" maxlength="100"
                         autocomplete="email" value="<?= e($email) ?>" required>
                </div>
                <div class="mb-3">
                  <label class="form-label" for="password">密碼</label>
                  <input class="form-control" id="password" name="password" type="password"
                         autocomplete="new-password" aria-describedby="passwordHelp" required>
                  <div class="form-text" id="passwordHelp">12–72 位元組，英數字每個字元為 1 位元組。</div>
                </div>
                <button class="btn btn-primary" type="submit">註冊</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    </section>
  </div>
</main>
</body>
</html>
