<?php /** เลือกรอบ: เดือน / ทั้งปี · $route, $period, $extra */
$y = (int) substr($period, 0, 4);
$isYear = strlen($period) === 4;
$prev = $isYear ? (string) ($y - 1) : date('Y-m', strtotime($period . '-01 -1 month'));
$next = $isYear ? (string) ($y + 1) : date('Y-m', strtotime($period . '-01 +1 month'));
$q = function ($p) use ($route, $extra) { return url($route, ($extra ?? []) + ['period' => $p]); };
?>
<div class="period-nav">
  <a class="btn sm" href="<?= e($q($prev)) ?>" aria-label="รอบก่อนหน้า">‹</a>
  <b><?= e(hr_period_label($period)) ?></b>
  <a class="btn sm" href="<?= e($q($next)) ?>" aria-label="รอบถัดไป">›</a>
  <span class="seg"><a class="<?= $isYear ? '' : 'on' ?>" href="<?= e($q($isYear ? $y . '-' . date('m') : $period)) ?>">รายเดือน</a><a class="<?= $isYear ? 'on' : '' ?>" href="<?= e($q((string) $y)) ?>">ทั้งปี</a></span>
</div>
