<div class="page-head">
  <div><h1>ภาพรวมทุกคน</h1><div class="sub">GM เท่านั้น · ตัวเลขของพนักงานทุกคนในรอบที่เลือก</div></div>
  <div class="actions"><?php if ($pendingLeaves): ?><a class="btn primary" href="<?= e(url('hr.leave', ['status' => 'pending'])) ?>">ใบลารออนุมัติ <?= (int) $pendingLeaves ?></a><?php endif; ?><a class="btn" href="<?= e(url('hr.tasks', ['user' => 'all'])) ?>">ปฏิทินทุกคน</a></div>
</div>
<?php partial_hr('_period', ['route' => 'hr.team', 'period' => $period, 'extra' => []]); ?>
<?php
$sum = ['done' => 0, 'total' => 0, 'over' => 0, 'leave' => 0.0, 'sales' => 0.0, 'insp' => 0];
foreach ($rows as $r) { $sum['done'] += $r['m']['tasks_done']; $sum['total'] += $r['m']['tasks_total']; $sum['over'] += $r['m']['tasks_overdue']; $sum['leave'] += $r['m']['leave_total']; $sum['sales'] += (float) $r['m']['sales_amount']; $sum['insp'] += $r['m']['inspections_done']; }
?>
<div class="grid-4 kpis">
  <div class="stat"><div class="l">งานเสร็จ (ทุกคน)</div><div class="n"><?= (int) $sum['done'] ?> / <?= (int) $sum['total'] ?></div></div>
  <div class="stat<?= $sum['over'] ? ' alert' : '' ?>"><div class="l">งานเลยกำหนด</div><div class="n"><?= (int) $sum['over'] ?></div></div>
  <div class="stat"><div class="l">วันลารวม (อนุมัติแล้ว)</div><div class="n"><?= e(fmt_num($sum['leave'], 1)) ?></div></div>
  <div class="stat"><div class="l">ยอดขาย ก่อน VAT</div><div class="n"><?= e(money($sum['sales'])) ?></div><div class="s">เฉพาะคนที่ผูกชื่อใน SURE</div></div>
</div>
<div class="card flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>พนักงาน</th><th>ตำแหน่ง</th><th class="num">งานเสร็จ</th><th class="num">ตรงเวลา</th><th class="num">เลยกำหนด</th><th class="num">วันลา</th><th class="num">ปิดการขาย</th><th class="num">ยอดขาย</th><th class="num">งานบริการ</th><th class="num">ตรวจเครื่อง</th><th class="num">Goal ถึงเป้า</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $m = $r['m']; ?>
      <tr><td><a href="<?= e(url('hr', ['user' => $r['id'] === current_user_id() ? null : $r['id'], 'period' => $period])) ?>"><b><?= e($r['name']) ?></b></a></td><td><?= e($r['position'] ?? '—') ?></td>
        <td class="num"><?= (int) $m['tasks_done'] ?> / <?= (int) $m['tasks_total'] ?></td><td class="num"><?= $m['tasks_ontime_pct'] === null ? '—' : e(number_format($m['tasks_ontime_pct'], 0)) . '%' ?></td>
        <td class="num<?= $m['tasks_overdue'] ? ' neg' : '' ?>"><?= (int) $m['tasks_overdue'] ?></td><td class="num"><?= e(fmt_num($m['leave_total'], 1)) ?></td>
        <td class="num"><?= $m['sales_count'] === null ? '—' : (int) $m['sales_count'] ?></td><td class="num"><?= $m['sales_amount'] === null ? '—' : e(money($m['sales_amount'])) ?></td>
        <td class="num"><?= $m['services_done'] === null ? '—' : (int) $m['services_done'] ?></td><td class="num"><?= (int) $m['inspections_done'] ?></td>
        <td class="num"><?= $r['goals'] ? (int) $r['hit'] . ' / ' . (int) $r['goals'] : '—' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<p class="hint">"—" ในยอดขาย/งานบริการ = ยังไม่ได้ผูกชื่อในรายการพนักงานของ SURE (ตั้งได้ในหน้าข้อมูลพนักงาน)</p>
