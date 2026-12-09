<?php
$me = $uid === current_user_id();
$extra = $me ? [] : ['user' => $uid];
$defs = hr_metric_defs();
$goalRows = function (array $goals, array $m) use ($defs) {
    $out = [];
    foreach ($goals as $g) {
        $a = hr_goal_actual($g, $m);
        $pct = ($a !== null && (float) $g['target'] > 0) ? min(999, $a * 100 / (float) $g['target']) : null;
        $out[] = [$g, $a, $pct];
    }
    return $out;
};
?>
<div class="page-head">
  <div><h1><?= $me ? 'ภาพรวมของฉัน' : 'ภาพรวม: ' . e($person['name']) ?></h1><div class="sub"><?= e($profile['position'] ?? 'ยังไม่ได้ระบุตำแหน่ง') ?><?= $metrics['staff_name'] ? ' · ชื่อใน SURE: ' . e($metrics['staff_name']) : '' ?></div></div>
  <div class="actions"><?php partial_hr('_person_picker', ['route' => 'hr', 'uid' => $uid, 'people' => $people, 'extra' => ['period' => $period]]); ?></div>
</div>
<?php partial_hr('_period', ['route' => 'hr', 'period' => $period, 'extra' => $extra]); ?>

<div class="grid-4 kpis">
  <div class="stat"><div class="l">งานที่ทำเสร็จ</div><div class="n"><?= (int) $metrics['tasks_done'] ?> / <?= (int) $metrics['tasks_total'] ?></div><div class="s">งานที่ครบกำหนดในรอบนี้</div></div>
  <div class="stat"><div class="l">เสร็จตรงเวลา</div><div class="n"><?= $metrics['tasks_ontime_pct'] === null ? '—' : e(number_format($metrics['tasks_ontime_pct'], 1)) . '%' ?></div><div class="s"><?= (int) $metrics['tasks_ontime'] ?> งาน</div></div>
  <div class="stat<?= $metrics['tasks_overdue'] ? ' alert' : '' ?>"><div class="l">งานเลยกำหนด</div><div class="n"><?= (int) $metrics['tasks_overdue'] ?></div><div class="s">ยังไม่เสร็จ</div></div>
  <?php if ($isStaff): ?><div class="stat"><div class="l">วันลา (อนุมัติแล้ว)</div><div class="n"><?= e(fmt_num($metrics['leave_total'], 1)) ?></div><div class="s"><?= $metrics['leave'] ? e(implode(' · ', array_map(function ($k, $v) { return $k . ' ' . rtrim(rtrim(number_format($v, 1), '0'), '.'); }, array_keys($metrics['leave']), $metrics['leave']))) : 'ไม่มี' ?></div></div><?php endif; ?>
  <?php if ($metrics['staff_name']): ?>
  <div class="stat"><div class="l">ปิดการขาย</div><div class="n"><?= (int) $metrics['sales_count'] ?></div><div class="s">รายการ (ไม่รวมยกเลิก)</div></div>
  <div class="stat"><div class="l">ยอดขาย ก่อน VAT</div><div class="n"><?= e(money($metrics['sales_amount'])) ?></div><div class="s">บาท</div></div>
  <div class="stat"><div class="l">งานบริการที่ปิดงาน</div><div class="n"><?= (int) $metrics['services_done'] ?></div><div class="s">งาน</div></div>
  <?php endif; ?>
  <div class="stat"><div class="l">ตรวจเครื่องหน้างานเสร็จ</div><div class="n"><?= (int) $metrics['inspections_done'] ?></div><div class="s">งาน Inspect</div></div>
</div>


<?php if (!$isStaff): ?>
<p class="hint">Manager (outsource) — ไม่มี Goal / KPI และวันลา</p>
<?php else: ?>
<section class="card flush" id="goals">
  <div class="card-head"><h2>Goal / KPI — <?= e(hr_period_label($period)) ?></h2></div>
  <?php $rows = array_merge($goalRows($goals, $metrics), $yearGoals ? $goalRows($yearGoals, $yearMetrics) : []); ?>
  <?php if (!$rows): ?><p class="muted pad">ยังไม่มีเป้าหมายในรอบนี้<?= is_gm() ? ' — เพิ่มด้านล่าง' : ' — GM เป็นผู้ตั้งเป้าหมาย' ?></p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>เป้าหมาย</th><th>รอบ</th><th>ตัวชี้วัด</th><th class="num">เป้า</th><th class="num">ผลจริง</th><th>ความคืบหน้า</th><?php if (is_gm()): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as [$g, $a, $pct]): ?>
      <tr><td><b><?= e($g['title']) ?></b></td><td class="nowrap"><?= e(hr_period_label($g['period'])) ?></td><td><?= e($defs[$g['metric']][0] ?? $g['metric']) ?></td>
        <td class="num"><?= e(fmt_num($g['target'], 2)) ?> <?= e($g['unit']) ?></td><td class="num"><?= $a === null ? '—' : e(fmt_num($a, 2)) ?> <?= e($g['unit']) ?></td>
        <td><div class="meter" role="img" aria-label="<?= $pct === null ? 'ยังไม่มีผล' : e(number_format($pct, 0)) . '%' ?>"><span style="width:<?= $pct === null ? 0 : e(min(100, round($pct))) ?>%" class="<?= $pct !== null && $pct >= 100 ? 'hit' : '' ?>"></span></div><small><?= $pct === null ? 'ยังไม่มีผล' : e(number_format($pct, 0)) . '%' ?></small></td>
        <?php if (is_gm()): ?><td class="nowrap"><?= post_button('hr.goal_delete', ['id' => $g['id']], 'ลบ', ['class' => 'sm', 'confirm' => 'ลบเป้าหมายนี้?']) ?></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php if (is_gm()): ?>
<details class="card"<?= $goals || $yearGoals ? '' : ' open' ?>>
  <summary>+ ตั้งเป้าหมายให้ <?= e($person['name']) ?></summary>
  <form method="post" action="<?= e(url('hr.goal')) ?>" class="mt"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= e($uid) ?>">
    <div class="form-grid three">
      <?= f_input('title', 'ชื่อเป้าหมาย', null, ['required' => true, 'placeholder' => 'เช่น ยอดขายเดือนนี้']) ?>
      <?= f_input('period', 'รอบ (ปปปป-ดด หรือ ปปปป)', $period, ['required' => true]) ?>
      <?= f_select('metric', 'ตัวชี้วัด', array_map(function ($d) { return $d[0]; }, $defs), 'tasks_done', ['required' => true, 'hint' => 'ดึงจากระบบอัตโนมัติ หรือเลือก "กรอกผลเอง"']) ?>
      <?= f_input('target', 'เป้า', null, ['type' => 'money', 'required' => true]) ?>
      <?= f_input('unit', 'หน่วย', null, ['placeholder' => 'ว่าง = ตามตัวชี้วัด']) ?>
      <?= f_input('actual_manual', 'ผลที่กรอกเอง (ถ้าเลือกกรอกเอง)', null, ['type' => 'money']) ?>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกเป้าหมาย</button></div>
  </form>
</details>
<?php endif; ?>
<?php endif; /* isStaff */ ?>

<?php if ($monthly): ?>
<section class="card flush">
  <div class="card-head"><h2>รายเดือน ปี <?= e($period) ?></h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>เดือน</th><th class="num">งานเสร็จ</th><th class="num">ตรงเวลา</th><th class="num">เลยกำหนด</th><?php if ($isStaff): ?><th class="num">วันลา</th><?php endif; ?><?php if ($metrics['staff_name']): ?><th class="num">ปิดการขาย</th><th class="num">ยอดขาย</th><th class="num">งานบริการ</th><?php endif; ?><th class="num">ตรวจเครื่อง</th></tr></thead>
    <tbody>
    <?php foreach ($monthly as $p => $mm): ?>
      <tr><td><a href="<?= e(url('hr', $extra + ['period' => $p])) ?>"><?= e(hr_period_label($p)) ?></a></td><td class="num"><?= (int) $mm['tasks_done'] ?> / <?= (int) $mm['tasks_total'] ?></td>
        <td class="num"><?= $mm['tasks_ontime_pct'] === null ? '—' : e(number_format($mm['tasks_ontime_pct'], 0)) . '%' ?></td><td class="num<?= $mm['tasks_overdue'] ? ' neg' : '' ?>"><?= (int) $mm['tasks_overdue'] ?></td>
        <?php if ($isStaff): ?><td class="num"><?= e(fmt_num($mm['leave_total'], 1)) ?></td><?php endif; ?>
        <?php if ($metrics['staff_name']): ?><td class="num"><?= (int) $mm['sales_count'] ?></td><td class="num"><?= e(money($mm['sales_amount'])) ?></td><td class="num"><?= (int) $mm['services_done'] ?></td><?php endif; ?>
        <td class="num"><?= (int) $mm['inspections_done'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
