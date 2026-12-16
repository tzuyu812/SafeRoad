<?php
/**
 * 首頁：事故地圖（負責：鄭羽珊）
 *
 * 這一頁只負責畫面，事故資料由 api/*.php 以 JSON 提供，規格見 docs/api/accidents.md。
 * 地圖、篩選、熱力圖的程式在 assets/js/map.js。
 */

declare(strict_types=1);

require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../include/db.php';

// 首頁和會員 API 共用登入判斷，會員名稱仍從 Session 讀取。
$loggedIn = is_logged_in();
$username = $_SESSION['username'] ?? null;

// 資料來源由 .env 的 DATA_SOURCE 明確指定：
//   mock = 示範資料（預設，後端 API 完成前使用）
//   api  = api/options.php、api/accidents.php、api/accident_detail.php
// 網址加上 ?mock=1 可暫時強制使用示範資料（例如 API 出問題時展示用）。
$dataSource = strtolower(saferoad_config('DATA_SOURCE', 'mock'));
if (!in_array($dataSource, ['mock', 'api'], true)) {
    $dataSource = 'mock';
}
$useMock = $dataSource === 'mock' || ($_GET['mock'] ?? null) === '1';

$config = [
    'apiBase' => 'api/',
    'mock' => $useMock,
    'mockData' => 'assets/mock/demo-data.json',
    'loggedIn' => $loggedIn,
    'savedFilterCsrfToken' => $loggedIn ? csrf_token() : null,
];

// 使用與會員 API 相同的 Session token，示範模式不需要送出。
if ($loggedIn && !$useMock) {
    $config['watchlistCsrfToken'] = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}

function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="zh-Hant">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>事故地圖｜SafeRoad</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.css">
  <link rel="stylesheet" href="assets/css/map.css">
</head>
<body class="map-page">

<nav class="navbar navbar-expand-md site-nav">
  <div class="container-fluid">
    <a class="navbar-brand" href="index.php">SafeRoad</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav"
            aria-controls="siteNav" aria-expanded="false" aria-label="切換選單">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="siteNav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link active" aria-current="page" href="index.php">事故地圖</a></li>
        <li class="nav-item"><a class="nav-link" href="stats.php">統計分析</a></li>
        <li class="nav-item"><a class="nav-link" href="compare.php">事故比較</a></li>
        <li class="nav-item"><a class="nav-link" href="member.php">會員中心</a></li>
      </ul>
      <?php if ($loggedIn): ?>
        <span class="navbar-text small"><?= e(is_string($username) ? $username : '會員') ?></span>
        <form class="ms-md-2" method="post" action="logout.php<?= ($_GET['mock'] ?? null) === '1' ? '?mock=1' : '' ?>">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <button class="btn btn-outline-secondary btn-sm" type="submit">登出</button>
        </form>
      <?php else: ?>
        <a class="btn btn-outline-secondary btn-sm" href="login.php<?= ($_GET['mock'] ?? null) === '1' ? '?mock=1' : '' ?>">登入／註冊</a>
      <?php endif; ?>
    </div>
  </div>
</nav>

<?php if ($useMock): ?>
  <div class="mock-banner" role="status">
    目前顯示<strong>示範資料</strong>（不是真實事故）。後端 API 完成後，將 .env 的 DATA_SOURCE 改成 api 即可改用資料庫資料。
  </div>
<?php endif; ?>

<main class="map-layout">

  <aside class="offcanvas-lg offcanvas-start filter-panel" tabindex="-1" id="filterPanel" aria-labelledby="filterTitle">
    <div class="offcanvas-header d-lg-none">
      <h2 class="offcanvas-title h6" id="filterTitle">篩選條件</h2>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#filterPanel" aria-label="關閉"></button>
    </div>
    <div class="offcanvas-body">
      <form id="filterForm" class="w-100" novalidate>
        <h2 class="panel-title d-none d-lg-block">篩選條件</h2>

        <div class="mb-3">
          <label class="form-label" for="f-year">年份</label>
          <select class="form-select form-select-sm" id="f-year" name="year">
            <option value="">全部年度</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label" for="f-city">縣市</label>
          <select class="form-select form-select-sm" id="f-city" name="city">
            <option value="">全部縣市</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label" for="f-district">鄉鎮市區</label>
          <select class="form-select form-select-sm" id="f-district" name="district" disabled>
            <option value="">全部鄉鎮市區</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label" for="f-party">車種／當事者</label>
          <select class="form-select form-select-sm" id="f-party" name="party_type">
            <option value="">全部車種</option>
          </select>
        </div>

        <fieldset class="mb-3">
          <legend class="form-label">事故類別</legend>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="checkbox" id="f-a1" value="A1" checked>
            <label class="form-check-label" for="f-a1"><span class="dot dot-a1"></span>A1</label>
          </div>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="checkbox" id="f-a2" value="A2" checked>
            <label class="form-check-label" for="f-a2"><span class="dot dot-a2"></span>A2</label>
          </div>
          <div class="form-text">A1：24 小時內死亡；A2：受傷或 24 小時後死亡</div>
          <div class="invalid-feedback" id="severityError">請至少勾選一種事故類別</div>
        </fieldset>

        <div class="mb-3">
          <label class="form-label" for="f-time">時段</label>
          <select class="form-select form-select-sm" id="f-time" name="time">
            <option value="">全部時段</option>
            <option value="0-6">00:00–06:00</option>
            <option value="6-12">06:00–12:00</option>
            <option value="12-18">12:00–18:00</option>
            <option value="18-24">18:00–24:00</option>
          </select>
        </div>

        <div class="mb-4">
          <label class="form-label" for="f-weather">天氣</label>
          <select class="form-select form-select-sm" id="f-weather" name="weather">
            <option value="">全部天氣</option>
          </select>
        </div>

        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-primary btn-sm flex-fill">套用篩選</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" id="resetBtn">重設</button>
        </div>
        <?php if ($loggedIn): ?>
          <button type="button" class="btn btn-link btn-sm px-0 mt-2" id="saveFilterBtn">收藏目前條件</button>
        <?php endif; ?>
      </form>
    </div>
  </aside>

  <section class="map-area">
    <div id="map" aria-label="交通事故地圖"></div>

    <button class="btn btn-light btn-sm shadow-sm filter-toggle d-lg-none" type="button"
            data-bs-toggle="offcanvas" data-bs-target="#filterPanel" aria-controls="filterPanel">
      篩選條件
    </button>

    <div class="map-loading" id="mapLoading" role="status" aria-live="polite" hidden>
      <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
      <span>正在載入篩選選項或事故資料…</span>
    </div>

    <div class="status-bar">
      <div class="status-text">
        <span id="resultCount">—</span>
        <span class="status-hint" id="resultHint"></span>
      </div>
      <div class="btn-group btn-group-sm" role="group" aria-label="顯示方式">
        <input type="radio" class="btn-check" name="viewMode" id="view-markers" value="markers" checked>
        <label class="btn btn-outline-primary" for="view-markers">標記</label>
        <input type="radio" class="btn-check" name="viewMode" id="view-heat" value="heat">
        <label class="btn btn-outline-primary" for="view-heat">熱力圖</label>
      </div>
    </div>
  </section>
</main>

<?php if ($loggedIn): ?>
<div class="modal fade" id="saveFilterModal" tabindex="-1" aria-labelledby="saveFilterTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <form class="modal-content" id="saveFilterForm">
      <div class="modal-header">
        <h2 class="modal-title h6" id="saveFilterTitle">收藏目前條件</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
      </div>
      <div class="modal-body">
        <label class="form-label" for="filterName">名稱</label>
        <input class="form-control" id="filterName" maxlength="50" required placeholder="例如：晚間雨天機車">
        <div class="form-text" id="filterSummary"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">取消</button>
        <button type="submit" class="btn btn-primary btn-sm">儲存</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="watchlistModal" tabindex="-1" aria-labelledby="watchlistTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="watchlistForm" novalidate>
      <div class="modal-header">
        <h2 class="modal-title h6" id="watchlistTitle">加入關注清單</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
      </div>
      <div class="modal-body">
        <p class="watchlist-target" id="watchlistTarget"></p>
        <div class="alert alert-danger py-2 small" id="watchlistError" role="alert" hidden></div>
        <div class="small text-secondary mb-2" id="watchlistStatus">載入清單中…</div>
        <fieldset id="watchlistChoices" hidden>
          <legend class="visually-hidden">選擇關注清單</legend>
          <div class="list-group mb-2" id="watchlistOptions"></div>
          <div class="list-group">
            <label class="list-group-item watchlist-new">
              <input class="form-check-input me-2" type="radio" name="watchlistChoice" value="new" id="watchlistNewChoice">
              建立新清單
              <input class="form-control form-control-sm mt-2" id="watchlistNewName" maxlength="50"
                     placeholder="清單名稱，例如：通勤路線" aria-label="新清單名稱">
            </label>
          </div>
        </fieldset>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">取消</button>
        <button type="submit" class="btn btn-primary btn-sm" id="watchlistSubmit" disabled>加入</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="toast-container position-fixed bottom-0 end-0 p-3">
  <div class="toast align-items-center" id="toast" role="alert" aria-live="assertive" aria-atomic="true">
    <div class="d-flex">
      <div class="toast-body" id="toastBody"></div>
      <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="關閉"></button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet.heat@0.2.0/dist/leaflet-heat.js"></script>
<?php if ($useMock): ?>
<script src="assets/js/mock-api.js"></script>
<?php endif; ?>
<script>
  window.SAFEROAD_CONFIG = <?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="assets/js/map.js"></script>
</body>
</html>
