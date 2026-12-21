<?php
// พนักงานประจำ = นับ Goal / KPI และวันลา · Manager / GM (outsource) = แสดงผลงานแยก ไม่รวมในยอด KPI / วันลา
$staff = array_values(array_filter($rows, function ($r) { return $r['role'] === ROLE_EMPLOYEE; }));
$mgrs = array_values(array_filter($rows, function ($r) { return $r['role'] !== ROLE_EMPLOYEE; }));
$sum = ['done' => 0, 'total' => 0, 'over' => 0, 'leave' => 0.0, 'sales' => 0.0];
foreach ($rows as $r) { $sum['done'] += $r['m']['tasks_done']; $sum['total'] += $r['m']['tasks_total']; $sum['over'] += $r['m']['tasks_overdue']; }
foreach ($staff as $r) { $sum['leave'] += $r['m']['leave_total']; $sum['sales'] += (float) $r['m']['sales_amount']; }
$cells = function (array $r, bool $isStaff) use ($period) {
    $m = $r['m'];
    ob_start(); ?>
      <tr><td class="nowrap" data-label="ชื่อ"><?= avatar_html($r['id'], $r['name'], 'sm') ?><a href="<?= e(url('hr', ['user' => $r['id'] === current_user_id() ? null : $r['id'], 'period' => $period])) ?>"><b><?= e($r['name']) ?></b></a></td><td data-label="ตำแหน่ง"><?= e($r['position'] ?? ($isStaff ? '—' : role_name($r['role'], (int) $r['is_gm'] === 1))) ?></td>
        <td class="num" data-label="งานเสร็จ"><?= (int) $m['tasks_done'] ?> / <?= (int) $m['tasks_total'] ?></td><td class="num" data-label="ตรงเวลา"><?= $m['tasks_ontime_pct'] === null ? '—' : e(number_format($m['tasks_ontime_pct'], 0)) . '%' ?></td>
        <td class="num<?= $m['tasks_overdue'] ? ' neg' : '' ?>" data-label="เลยกำหนด"><?= (int) $m['tasks_overdue'] ?></td>
        <?php if ($isStaff): ?><td class="num" data-label="วันลา"><?= e(fmt_num($m['leave_total'], 1)) ?></td><?php endif; ?>
        <td class="num" data-label="ปิดการขาย"><?= $m['sales_count'] === null ? '—' : (int) $m['sales_count'] ?></td><td class="num" data-label="ยอดขาย"><?= $m['sales_amount'] === null ? '—' : e(money($m['sales_amount'])) ?></td>
        <td class="num" data-label="งานบริการ"><?= $m['services_done'] === null ? '—' : (int) $m['services_done'] ?></td><td class="num" data-label="ตรวจเครื่อง"><?= (int) $m['inspections_done'] ?></td>
        <?php if ($isStaff): ?><td class="num" data-label="Goal ถึงเป้า"><?= $r['goals'] ? (int) $r['hit'] . ' / ' . (int) $r['goals'] : '—' ?></td><?php endif; ?></tr>
    <?php return ob_get_clean();
};
?>
<div class="page-head">
  <div><h1>ภาพรวมทุกคน</h1><div class="sub">KPI และวันลา นับเฉพาะพนักงานประจำ</div></div>
  <div class="actions"><?php if ($pendingLeaves): ?><a class="btn primary" href="<?= e(url('hr.leave', ['status' => 'pending'])) ?>">ใบลารออนุมัติ <?= (int) $pendingLeaves ?></a><?php endif; ?><a class="btn" href="<?= e(url('hr.tasks', ['user' => 'all'])) ?>">ปฏิทินทุกคน</a></div>
</div>
<?php partial_hr('_period', ['route' => 'hr.team', 'period' => $period, 'extra' => []]); ?>
<div class="grid-4 kpis">
  <div class="stat"><div class="l">งานเสร็จ (ทุกคน)</div><div class="n"><?= (int) $sum['done'] ?> / <?= (int) $sum['total'] ?></div></div>
  <div class="stat<?= $sum['over'] ? ' alert' : '' ?>"><div class="l">งานเลยกำหนด</div><div class="n"><?= (int) $sum['over'] ?></div></div>
  <div class="stat"><div class="l">วันลารวม (พนักงานประจำ)</div><div class="n"><?= e(fmt_num($sum['leave'], 1)) ?></div></div>
  <div class="stat"><div class="l">ยอดขายพนักงานประจำ</div><div class="n"><?= e(money($sum['sales'])) ?></div><div class="s">ก่อน VAT · เฉพาะคนที่ผูกชื่อใน SURE</div></div>
</div>
<section class="card flush" id="staff">
  <div class="card-head"><h2>พนักงานประจำ</h2><span class="muted small"><?= count($staff) ?> คน</span></div>
  <?php if (!$staff): ?><p class="muted pad">ยังไม่มีบัญชีพนักงาน</p><?php else: ?>
  <div class="table-wrap"><table class="table cards">
    <thead><tr><th>พนักงาน</th><th>ตำแหน่ง</th><th class="num">งานเสร็จ</th><th class="num">ตรงเวลา</th><th class="num">เลยกำหนด</th><th class="num">วันลา</th><th class="num">ปิดการขาย</th><th class="num">ยอดขาย</th><th class="num">งานบริการ</th><th class="num">ตรวจเครื่อง</th><th class="num">Goal ถึงเป้า</th></tr></thead>
    <tbody><?php foreach ($staff as $r) echo $cells($r, true); ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php if ($mgrs): ?>
<section class="card flush" id="managers">
  <div class="card-head"><h2>Manager / GM</h2><span class="muted small">outsource — ไม่นับ KPI และวันลา</span></div>
  <div class="table-wrap"><table class="table cards">
    <thead><tr><th>ชื่อ</th><th>ตำแหน่ง</th><th class="num">งานเสร็จ</th><th class="num">ตรงเวลา</th><th class="num">เลยกำหนด</th><th class="num">ปิดการขาย</th><th class="num">ยอดขาย</th><th class="num">งานบริการ</th><th class="num">ตรวจเครื่อง</th></tr></thead>
    <tbody><?php foreach ($mgrs as $r) echo $cells($r, false); ?></tbody>
  </table></div>
</section>
<?php endif; ?>
<p class="hint">"—" = ยังไม่ได้ผูกชื่อพนักงานใน SURE</p>
