<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

// 在輸出頁面前啟動 Session，已經啟動就沿用。
function start_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // 只透過 Cookie 傳 Session ID，也不接受伺服器沒發過的 ID。
        session_start([
            'use_only_cookies' => 1,
            'use_strict_mode' => 1,
            'cookie_httponly' => 1,
            'cookie_samesite' => 'Lax',
        ]);
    }
}

// 每個 Session 保留一個表單用的隨機 token，開多個分頁也能送出。
function csrf_token(): ?string
{
    start_session();
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }

    return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}

// 用固定時間的比較來驗證 token，也擋掉空值和表單陣列。
function csrf_is_valid(mixed $token): bool
{
    start_session();
    $expected = $_SESSION['csrf_token'] ?? null;

    return session_status() === PHP_SESSION_ACTIVE
        && is_string($expected)
        && $expected !== ''
        && is_string($token)
        && hash_equals($expected, $token);
}

// 檢查使用者是否已登入
function is_logged_in(): bool
{
    return current_user_id() !== null;
}

// 取得目前登入的使用者 ID
function current_user_id(): ?int
{
    start_session();
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }

    // 有些資料庫查出來的 ID 是字串，驗證通過後統一回傳整數。
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !is_string($userId)) {
        return null;
    }

    $id = filter_var($userId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

// API 還沒登入就回傳 401，已登入就把使用者 ID 交給呼叫端。
function require_login(): int
{
    $userId = current_user_id();

    if ($userId === null) {
        json_error('unauthorized', '請先登入', 401);
    }

    return $userId;
}
