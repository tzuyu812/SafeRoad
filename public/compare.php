<?php
require_once __DIR__ . '/../include/layout.php';
page_header('年份比較', 'compare.php');
?>
<form class="box mb-3" id="compareForm">
  <div class="mb-2">
    <label class="me-3"><input type="radio" name="mode" value="year" checked> 比較年份</label>
    <label><input type="radio" name="mode" value="city"> 比較縣市</label>
  </div>
  <div id="items" class="mb-2"></div>
  <button class="btn btn-primary btn-sm" type="submit">比較</button>
  <span class="text-danger small ms-2" id="compareHint"></span>
</form>
<div class="row g-3">
  <div class="col-md-6"><div class="box"><h2 class="h6">事故件數</h2><div class="chart-h"><canvas id="c-count"></canvas></div></div></div>
  <div class="col-md-6"><div class="box"><h2 class="h6">死亡與受傷人數</h2><div class="chart-h"><canvas id="c-casualty"></canvas></div></div></div>
</div>
<?php page_footer('compare.js', true); ?>
