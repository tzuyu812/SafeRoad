<?php
require_once __DIR__ . '/../include/layout.php';
$loggedIn = is_logged_in();
if (!use_mock() && !$loggedIn) {
    header('Location: login.php?back=member.php');
    exit;
}
page_header('會員中心', 'member.php');
?>
<ul class="nav nav-tabs mb-3" role="tablist">
  <?php foreach (['profile' => '個人資料', 'filters' => '我的篩選條件', 'lists' => '關注清單'] as $id => $label): ?>
    <li class="nav-item" role="presentation"><button class="nav-link<?= $id === 'profile' ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-<?= $id ?>" type="button" role="tab"><?= $label ?></button></li>
  <?php endforeach; ?>
</ul>
<div class="tab-content">
  <div class="tab-pane fade show active" id="tab-profile">
    <form class="box" id="profileForm">
      <label class="form-label" for="p-name">暱稱</label><input class="form-control mb-2" id="p-name" maxlength="50" required>
      <label class="form-label" for="p-email">Email</label><input class="form-control mb-3" id="p-email" type="email" required>
      <button class="btn btn-primary btn-sm">儲存</button> <span class="small text-success" id="profileMsg"></span>
    </form>
  </div>
  <div class="tab-pane fade" id="tab-filters" data-account="<?= $loggedIn ? '1' : '0' ?>"
       data-csrf-token="<?= e($loggedIn ? csrf_token() : null) ?>">
    <?php if ($loggedIn): ?>
      <p class="small text-muted">在<a href="index.php<?= mock_requested() ? '?mock=1' : '' ?>">事故地圖</a>設定條件後按「收藏目前條件」。收藏會存到你的會員帳號。</p>
    <?php else: ?>
      <p class="small text-muted">目前是瀏覽器中的示範收藏。登入後可查看會員帳號的收藏。</p>
    <?php endif; ?>
    <div id="filterList"></div>
  </div>
  <div class="tab-pane fade" id="tab-lists">
    <?php if (!$loggedIn): ?>
      <p class="small text-muted">目前是瀏覽器中的示範清單。登入後可查看會員帳號的關注清單。</p>
    <?php endif; ?>
    <form class="input-group mb-3" id="listForm">
      <input class="form-control" id="listName" maxlength="50" required placeholder="新清單名稱">
      <button class="btn btn-primary">新增清單</button>
    </form>
    <p class="small" id="watchListStatus" role="status" hidden></p>
    <div id="watchLists"></div>
  </div>
</div>
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="editForm">
    <div class="modal-header"><h2 class="modal-title h6" id="editTitle"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button></div>
    <div class="modal-body">
      <input class="form-control" id="editValue" maxlength="200" aria-labelledby="editTitle" required>
      <p class="small text-danger mb-0 mt-2" id="watchListEditError" role="alert" hidden></p>
    </div>
    <div class="modal-footer"><button class="btn btn-primary btn-sm">儲存</button></div>
  </form></div>
</div>
<?php page_footer('member.js'); ?>
