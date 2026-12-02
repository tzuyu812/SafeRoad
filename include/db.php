<?php
/**
 * 共用資料庫連線。
 *
 * 用法（在 public/api/*.php 裡）：
 *
 *     require_once __DIR__ . '/../../include/db.php';
 *     $stmt = db()->prepare('SELECT * FROM Accidents WHERE accident_id = ?');
 *     $stmt->execute([$id]);
 *
 * 連線設定從專案根目錄的 .env 讀取（參考 .env.example），
 * 也可以直接用系統環境變數覆蓋。.env 不可提交到 Git。
 */

declare(strict_types=1);

/**
 * 讀取 .env，回傳 [名稱 => 值]。只支援簡單的 KEY=VALUE 格式。
 */
function saferoad_load_env(string $path): array
{
    if (!is_readable($path)) {
        return [];
    }
    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        // 去掉值兩側成對的引號："abc" 或 'abc'
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $values[$key] = $value;
    }
    return $values;
}

/**
 * 取得設定值：系統環境變數優先，其次 .env，最後用預設值。
 */
function saferoad_config(string $key, string $default = ''): string
{
    static $env = null;
    if ($env === null) {
        $env = saferoad_load_env(dirname(__DIR__) . '/.env');
    }
    $fromSystem = getenv($key);
    if ($fromSystem !== false && $fromSystem !== '') {
        return $fromSystem;
    }
    return $env[$key] ?? $default;
}

/**
 * 回傳共用的 PDO 連線（同一個請求內只建立一次）。
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        saferoad_config('DB_HOST', '127.0.0.1'),
        saferoad_config('DB_PORT', '3306'),
        saferoad_config('DB_NAME', 'saferoad')
    );

    $pdo = new PDO($dsn, saferoad_config('DB_USER', 'root'), saferoad_config('DB_PASS'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,      // 出錯時丟例外，不要默默失敗
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, // fetch() 回傳欄位名稱陣列
        PDO::ATTR_EMULATE_PREPARES => false,              // 使用真正的 Prepared Statement
    ]);

    return $pdo;
}

/**
 * 輸出 JSON 回應並結束程式。API 檔案共用，格式見 docs/api/accidents.md。
 */
function json_response(array $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * 輸出錯誤 JSON 並結束程式。
 */
function json_error(string $code, string $message, int $status): never
{
    json_response(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
}
