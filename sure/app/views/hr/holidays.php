<?php
$thaiDow = ['', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์', 'อาทิตย์'];
$weekdayCount = 0;
foreach ($rows as $r) if ((int) date('N', strtotime($r['holiday_date'])) <= 5) $weekdayCount++;
?>
<div class="page-head">
  <div><h1>วันหยุดบริษัท <?= (int) $year + 543 ?></h1><p class="muted">ขึ้นในปฏิทินของทุกคน · แจ้งเตือนทุกคน 1 วันก่อนหยุด · ไม่นับเป็นวันลา</p></div>
  <div class="actions">
    <a class="btn sm" href="<?= e(url('hr.holidays', ['year' => $year - 1])) ?>" aria-label="ปีก่อน">‹ <?= (int) $year + 542 ?></a>
    <a class="btn sm" href="<?= e(url('hr.holidays', ['year' => $year + 1])) ?>" aria-label="ปีถัดไป"><?= (int) $year + 544 ?> ›</a>
    <a class="btn" href="<?= e(url('hr.tasks')) ?>"><?= icon('calendar') ?> ปฏิทิน</a>
  </div>
</div>

<?php if ($canManage): ?>
<section class="card highlight" id="holidayform">
  <h2><?= $edit ? 'แก้วันหยุด' : 'เพิ่มวันหยุด' ?></h2>
  <form method="post" action="<?= e(url('hr.holiday')) ?>"><?= csrf_field() ?><?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <?= f_input('name', 'ชื่อวันหยุด', $edit['name'] ?? null, ['required' => true, 'attrs' => ['maxlength' => '190', 'placeholder' => 'เช่น วันสงกรานต์']]) ?>
      <?= f_input('holiday_date', $edit ? 'วันที่' : 'วันที่ (วันแรก)', $edit['holiday_date'] ?? null, ['type' => 'date', 'required' => true]) ?>
      <?php if (!$edit): ?><?= f_input('end_date', 'ถึงวันที่ (ถ้าหยุดหลายวัน)', null, ['type' => 'date', 'hint' => 'เว้นว่าง = หยุดวันเดียว']) ?><?php endif; ?>
    </div>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? 'บันทึกการแก้ไข' : 'เพิ่มวันหยุด' ?></button>
      <?php if ($edit): ?><a class="btn" href="<?= e(url('hr.holidays', ['year' => $year])) ?>">ยกเลิก</a><?php endif; ?>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="card flush">
  <div class="card-head"><h2>วันหยุดปี <?= (int) $year + 543 ?></h2><span class="muted small"><?= count($rows) ?> วัน · ตรงวันทำงาน (จ.–ศ.) <?= (int) $weekdayCount ?> วัน</span></div>
  <?php if (!$rows): ?>
    <div class="empty-state small-empty"><?= icon('flag') ?><div>ยังไม่มีวันหยุดในปีนี้<?= $canManage ? ' — เพิ่มได้จากฟอร์มด้านบน' : '' ?></div></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table holiday-table">
    <thead><tr><th>วันที่</th><th>วัน</th><th>วันหยุด</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $dow = (int) date('N', strtotime($r['holiday_date'])); $past = $r['holiday_date'] < today(); ?>
      <tr class="<?= $past ? 'muted-row' : '' ?>">
        <td class="nowrap" data-label="วันที่"><?= e(d($r['holiday_date'])) ?></td>
        <td data-label="วัน"><?= e($thaiDow[$dow]) ?><?= $dow >= 6 ? ' <span class="badge gray">เสาร์-อาทิตย์</span>' : '' ?></td>
        <td data-label="วันหยุด"><b><?= e($r['name']) ?></b></td>
        <?php if ($canManage): ?><td class="nowrap">
          <a class="btn sm" href="<?= e(url('hr.holidays', ['id' => $r['id']])) ?>#holidayform">แก้</a>
          <?= post_button('hr.holiday_delete', ['id' => $r['id']], 'ลบ', ['class' => 'sm danger', 'confirm' => 'ลบวันหยุด ' . $r['name'] . ' (' . d($r['holiday_date']) . ')?']) ?>
        </td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>ผู้ดูแลวันหยุด</h2>
  <p class="muted">GM แต่งตั้งพนักงานคนไหนก็ได้ให้เพิ่ม/แก้วันหยุดในปฏิทินได้ (GM ทำได้เสมอ)</p>
  <?php if (is_gm()): ?>
  <form method="post" action="<?= e(url('hr.holiday_admins')) ?>"><?= csrf_field() ?>
    <fieldset class="check-list"><legend>เลือกผู้ดูแล</legend>
      <?php foreach ($people as $pid => $pname): ?>
        <label><input type="checkbox" name="admins[]" value="<?= e($pid) ?>"<?= isset($admins[$pid]) ? ' checked' : '' ?>> <?= e($pname) ?></label>
      <?php endforeach; ?>
    </fieldset>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกผู้ดูแล</button></div>
  </form>
  <?php else: ?>
    <p><?= $admins ? e(implode(', ', $admins)) : '<span class="muted">ยังไม่ได้แต่งตั้ง — GM ดูแลวันหยุดเอง</span>' ?></p>
  <?php endif; ?>
</section>
