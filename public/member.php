<?php
require_once __DIR__ . '/../include/layout.php';
if (!use_mock() && !isset($_SESSION['user_id'])) {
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
  <div class="tab-pane fade" id="tab-filters">
    <p class="small text-muted">新增方式：在<a href="index.php">事故地圖</a>設定條件後按「收藏目前條件」。</p>
    <div id="filterList"></div>
  </div>
  <div class="tab-pane fade" id="tab-lists">
    <form class="input-group mb-3" id="listForm">
      <input class="form-control" id="listName" maxlength="50" required placeholder="新清單名稱">
      <button class="btn btn-primary">新增清單</button>
    </form>
    <div id="watchLists"></div>
  </div>
</div>
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="editForm">
    <div class="modal-header"><h2 class="modal-title h6" id="editTitle"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button></div>
    <div class="modal-body"><input class="form-control" id="editValue" maxlength="200" aria-labelledby="editTitle" required></div>
    <div class="modal-footer"><button class="btn btn-primary btn-sm">儲存</button></div>
  </form></div>
</div>
<?php page_footer('member.js'); ?>
