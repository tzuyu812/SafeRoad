<?php
require_once __DIR__ . '/../include/layout.php';
page_header('統計分析', 'stats.php');
?>
<form class="row g-2 mb-3" id="statsForm">
  <div class="col-6 col-md-3"><label class="form-label" for="s-year">年份</label>
    <select class="form-select form-select-sm" id="s-year"><option value="">全部年度</option></select></div>
  <div class="col-6 col-md-3"><label class="form-label" for="s-city">縣市</label>
    <select class="form-select form-select-sm" id="s-city"><option value="">全部縣市</option></select></div>
</form>
<p id="statsLoading" class="text-secondary" role="status">統計資料載入中…</p>
<section id="statsResults" aria-label="統計結果" hidden>
<div class="row g-2 mb-3 text-center">
  <div class="col-4"><div class="box">事故件數<b id="k-total">—</b></div></div>
  <div class="col-4"><div class="box">A1 件數<b id="k-a1">—</b></div></div>
  <div class="col-4"><div class="box">A2 件數<b id="k-a2">—</b></div></div>
</div>
<div class="row g-3">
  <?php foreach (['monthly' => '各月份事故件數', 'hour' => '時段分布', 'party' => '涉入車種／當事者（件）', 'weather' => '天氣分布', 'city' => '縣市排名'] as $id => $label): ?>
    <div class="<?= $id === 'monthly' ? 'col-12' : 'col-md-6' ?>"><div class="box">
      <h2 class="h6"><?= $label ?></h2><div class="chart-h"><canvas id="c-<?= $id ?>" aria-label="<?= $label ?>" role="img"></canvas></div>
    </div></div>
  <?php endforeach; ?>
</div>
</section>
<?php page_footer('stats.js', true); ?>
