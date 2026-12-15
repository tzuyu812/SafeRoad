<?php
/** 統計、比較、會員中心共用版面（負責：E）。導覽列與 public/index.php 一致。 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
start_session();

function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

/** 與首頁相同的規則：.env 的 DATA_SOURCE，或網址 ?mock=1 */
function use_mock(): bool
{
    return strtolower(saferoad_config('DATA_SOURCE', 'mock')) !== 'api' || isset($_GET['mock']);
}

function page_header(string $title, string $active): void
{
    $loggedIn = isset($_SESSION['user_id']);
    $links = ['index.php' => '事故地圖', 'stats.php' => '統計分析', 'compare.php' => '年份比較', 'member.php' => '會員中心'];
    $q = isset($_GET['mock']) ? '?mock=1' : '';
    ?>
<!doctype html>
<html lang="zh-Hant">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?>｜SafeRoad</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="assets/css/map.css">
  <link rel="stylesheet" href="assets/css/stats-member.css">
</head>
<body>
<nav class="navbar navbar-expand-md site-nav">
  <div class="container-fluid">
    <a class="navbar-brand" href="index.php<?= $q ?>">SafeRoad</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav"
            aria-controls="siteNav" aria-expanded="false" aria-label="切換選單">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="siteNav">
      <ul class="navbar-nav me-auto">
        <?php foreach ($links as $href => $label): ?>
          <li class="nav-item"><a class="nav-link<?= $href === $active ? ' active' : '' ?>" href="<?= $href . $q ?>"><?= $label ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($loggedIn): ?>
        <span class="navbar-text small"><?= e($_SESSION['username'] ?? '會員') ?></span>
      <?php else: ?>
        <a class="btn btn-outline-secondary btn-sm" href="login.php?back=<?= e($active) ?>">登入／註冊</a>
      <?php endif; ?>
    </div>
  </div>
</nav>
<?php if (use_mock()): ?>
  <div class="mock-banner" role="status">目前顯示<strong>示範資料</strong>（不是真實事故）。</div>
<?php endif; ?>
<main class="container py-3">
  <div class="alert alert-danger" id="pageError" role="alert" hidden></div>
<?php
}

function page_footer(string $script, bool $charts = false): void
{
    $config = ['apiBase' => 'api/', 'mock' => use_mock(), 'mockData' => 'assets/mock/demo-data.json', 'csrfToken' => csrf_token()];
    ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($charts): ?><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script><?php endif; ?>
<script>window.SAFEROAD_CONFIG = <?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="assets/js/stats-member-common.js"></script>
<script src="assets/js/<?= $script ?>"></script>
</body>
</html>
<?php
}
