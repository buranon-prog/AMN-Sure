<?php
/** หน้านัด MA (2.12) — @var array $rows @var bool $all @var int $days @var bool $canAll @var int $noOwner */
$overdue = array_filter($rows, function ($r) { return $r['plan_date'] < today(); });
$week = array_filter($rows, function ($r) { return $r['plan_date'] >= today() && $r['plan_date'] <= add_days(today(), MA_REMIND_DAYS); });
$link = function (array $p) use ($all, $days) { return url('ma', $p + ($all ? ['who' => 'all'] : []) + ['days' => $days]); };
?>
<div class="page-head">
  <div><h1>นัด MA</h1><div class="sub">นัดเข้า MA ที่ยังไม่เข้า — แจ้งเตือนผู้รับผิดชอบล่วงหน้า <?= MA_REMIND_DAYS ?> วัน · เลื่อนวันได้เมื่อยืนยันกับลูกค้าแล้ว</div></div>
  <?php if ($canAll): ?>
  <div class="actions seg">
    <a class="btn<?= !$all ? ' primary' : '' ?>" href="<?= e(url('ma', ['days' => $days])) ?>">ของฉัน</a>
    <a class="btn<?= $all ? ' primary' : '' ?>" href="<?= e(url('ma', ['who' => 'all', 'days' => $days])) ?>">ทุกเครื่อง</a>
  </div>
  <?php endif; ?>
</div>

<div class="stat-strip">
  <div class="stat-pill red"><b><?= count($overdue) ?></b><span>เลยกำหนด</span></div>
  <div class="stat-pill amber"><b><?= count($week) ?></b><span>ภายใน <?= MA_REMIND_DAYS ?> วัน</span></div>
  <div class="stat-pill blue"><b><?= count($rows) ?></b><span>ทั้งหมดใน <?= $days ?> วัน</span></div>
  <?php if ($all && $noOwner > 0): ?><div class="stat-pill gray"><b><?= $noOwner ?></b><span>เครื่องที่ยังไม่มีผู้รับผิดชอบ</span></div><?php endif; ?>
</div>

<nav class="chip-row" aria-label="ช่วงเวลา">
  <?php foreach ([7 => '7 วัน', 30 => '30 วัน', 60 => '60 วัน', 180 => '6 เดือน', 365 => '1 ปี'] as $n => $lbl): ?>
    <a class="chip-link<?= $n === $days ? ' on' : '' ?>" href="<?= e(url('ma', ($all ? ['who' => 'all'] : []) + ['days' => $n])) ?>"><?= e($lbl) ?></a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?>
  <div class="card"><div class="empty-state"><?= icon('wrench') ?><br>ไม่มีนัด MA ใน <?= $days ?> วันข้างหน้า<?= $all ? '' : ' ที่คุณรับผิดชอบ' ?></div></div>
<?php else: ?>
  <div class="ma-list">
  <?php foreach ($rows as $r): [$st, $col] = ma_visit_state($r); $d = $r['devrow']; $left = days_between(today(), $r['plan_date']); ?>
    <a class="ma-item <?= e($col) ?>" href="<?= e(url('ma', ['dev' => $r['dev']])) ?>">
      <span class="ma-when"><b><?= e(date('j', strtotime($r['plan_date']))) ?></b><small><?= e(th_month_short((int) date('n', strtotime($r['plan_date'])))) ?></small></span>
      <span class="ma-what">
        <b><?= e($r['dev']) ?> <?= e(trim(($d['brand'] ?? '') . ' ' . ($d['model'] ?? ''))) ?></b>
        <span class="small"><?= e($d['buyername'] ?? '') ?><?= $all ? ' · ' . e(($r['owner_name'] ?: ((int) $r['member_n'] ? 'ผู้รับผิดชอบร่วม' : 'ยังไม่มีผู้รับผิดชอบ')) . ((int) $r['member_n'] ? ' +' . (int) $r['member_n'] . ' คน' : '')) : ((string) $r['owner_id'] !== (string) current_user_id() ? ' · <span class="badge purple">ร่วม</span>' : '') ?></span>
        <span class="small muted">ครั้งที่ <?= (int) $r['seq'] ?>/<?= (int) $r['visits'] ?> · <?= e(d($r['plan_date'])) ?></span>
      </span>
      <span class="ma-right"><span class="badge <?= e($col) ?>"><?= e($st) ?></span><small class="<?= $left < 0 ? 'text-red' : 'muted' ?>"><?= $left < 0 ? 'เลย ' . -$left . ' วัน' : ($left === 0 ? 'วันนี้' : 'อีก ' . $left . ' วัน') ?></small></span>
    </a>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
