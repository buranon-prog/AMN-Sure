<?php
$gm = is_gm();
$me = $uid === current_user_id();
$extra = $all ? ['user' => 'all'] : ($me ? [] : ['user' => $uid]);
$first = strtotime($month . '-01');
$startDow = (int) date('N', $first); // 1 = จันทร์
$daysIn = (int) date('t', $first);
$prev = date('Y-m', strtotime('-1 month', $first));
$next = date('Y-m', strtotime('+1 month', $first));
$monthName = hr_period_label($month);
$assignOptions = $gm ? $people : [current_user_id() => current_user()['name']];
$canEdit = $edit ? hr_task_can_edit($edit) : true;
?>
<div class="page-head">
  <div><h1>งาน & ปฏิทิน<?= $all ? ' — ทุกคน' : ($me ? '' : ': ' . e(user_name($uid))) ?></h1><div class="sub"><?= $gm ? 'GM สั่งงานให้ทุกคนและเห็นงานของทุกคน' : 'เห็นเฉพาะงานของตัวเอง · ใส่งานเองได้' ?></div></div>
  <div class="actions">
    <?php partial_hr('_person_picker', ['route' => 'hr.tasks', 'uid' => $uid, 'people' => $people, 'extra' => ['month' => $month], 'allowAll' => true]); ?>
    <a class="btn primary" href="<?= e(url('hr.tasks', $extra + ['month' => $month, 'new' => 1])) ?>#taskform">+ <?= $gm ? 'สั่งงาน / เพิ่มงาน' : 'เพิ่มงาน' ?></a>
  </div>
</div>

<?php if ($showForm): ?>
<section class="card highlight" id="taskform">
  <h2><?= $edit ? 'งาน: ' . e($edit['title']) : ($gm ? 'สั่งงาน / เพิ่มงาน' : 'เพิ่มงานของฉัน') ?></h2>
  <?php if ($edit): ?><p class="muted small">ผู้รับผิดชอบ <?= e($edit['name']) ?> · สั่งโดย <?= e($edit['creator_name'] ?? '—') ?> <?= e(dt($edit['created_at'])) ?><?= $edit['done_at'] ? ' · เสร็จ ' . e(dt($edit['done_at'])) : '' ?></p><?php endif; ?>
  <?php if ($canEdit): ?>
  <form method="post" action="<?= e(url('hr.task')) ?>"><?= csrf_field() ?><?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <?= f_input('title', 'ชื่องาน', $edit['title'] ?? null, ['required' => true]) ?>
      <?= f_input('due_date', 'วันที่ต้องเสร็จ', $edit['due_date'] ?? null, ['type' => 'date', 'required' => true]) ?>
      <?= f_select('user_id', 'ผู้รับผิดชอบ', $assignOptions, $edit['user_id'] ?? ($all ? current_user_id() : $uid), ['required' => true, 'hint' => $gm ? 'งานจะเด้งลงปฏิทินและแจ้งเตือนผู้รับผิดชอบ' : null]) ?>
      <?= f_textarea('detail', 'รายละเอียดงาน', $edit['detail'] ?? null, ['class' => 'full']) ?>
      <fieldset class="full check-list"><legend>ผู้รับผิดชอบร่วม <span class="muted small">(ถ้ามี — งานจะขึ้นในตารางและปฏิทินของทุกคนที่เลือก และแจ้งเตือนให้ทราบ)</span></legend>
        <?php $chosen = $edit['members'] ?? []; foreach ($memberOptions as $mid => $mname): if (!$gm && $mid === current_user_id()) continue; ?>
          <label><input type="checkbox" name="members[]" value="<?= e($mid) ?>"<?= isset($chosen[$mid]) ? ' checked' : '' ?>> <?= e($mname) ?></label>
        <?php endforeach; ?>
      </fieldset>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit"><?= $edit ? 'บันทึกงาน' : ($gm ? 'สั่งงาน' : 'เพิ่มงาน') ?></button><a class="btn" href="<?= e(url('hr.tasks', $extra + ['month' => $month])) ?>">ปิด</a></div>
  </form>
  <?php else: ?>
    <dl class="kv"><dt>วันที่ต้องเสร็จ</dt><dd><?= e(d($edit['due_date'])) ?></dd><dt>รายละเอียด</dt><dd><?= nl2br(e($edit['detail'] ?? '—')) ?></dd>
      <dt>ผู้รับผิดชอบร่วม</dt><dd><?= $edit['members'] ? e(implode(', ', $edit['members'])) : '<span class="muted">—</span>' ?></dd></dl>
  <?php endif; ?>
  <?php if ($edit): ?>
  <div class="row-actions mt">
    <span class="muted">สถานะ:</span>
    <?php foreach (TASK_STATUS as $k => [$label]): ?><?= post_button('hr.task_status', ['id' => $edit['id'], 'status' => $k], $label, ['class' => 'sm' . ($edit['status'] === $k ? ' primary' : '')]) ?><?php endforeach; ?>
    <?php if ($canEdit): ?><?= post_button('hr.task_delete', ['id' => $edit['id']], 'ลบงาน', ['class' => 'sm danger', 'confirm' => 'ลบงานนี้?']) ?><?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
  <div class="cal-head">
    <a class="btn sm" href="<?= e(url('hr.tasks', $extra + ['month' => $prev])) ?>" aria-label="เดือนก่อน">‹</a>
    <h2><?= e($monthName) ?></h2>
    <a class="btn sm" href="<?= e(url('hr.tasks', $extra + ['month' => $next])) ?>" aria-label="เดือนถัดไป">›</a>
    <a class="btn sm" href="<?= e(url('hr.tasks', $extra)) ?>">เดือนนี้</a>
    <span class="cal-legend"><i class="ev task"></i>งาน <i class="ev late"></i>เลยกำหนด <i class="ev done"></i>เสร็จแล้ว <i class="ev leave"></i>ลา <i class="ev visit"></i>นัดตรวจเครื่อง</span>
  </div>
  <div class="cal-wrap"><table class="cal">
    <thead><tr><?php foreach (['จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.', 'อา.'] as $dn): ?><th><?= $dn ?></th><?php endforeach; ?></tr></thead>
    <tbody><tr>
      <?php for ($b = 1; $b < $startDow; $b++): ?><td class="pad-day"></td><?php endfor; ?>
      <?php for ($day = 1; $day <= $daysIn; $day++):
          $date = $month . '-' . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
          $dow = (int) date('N', strtotime($date)); ?>
        <td class="<?= $date === today() ? 'today' : '' ?><?= $dow >= 6 ? ' weekend' : '' ?>">
          <div class="dnum"><?= $day ?></div>
          <?php foreach ($events[$date] ?? [] as [$type, $label, $href, $cls]): ?><a class="ev <?= e($cls) ?>" href="<?= e($href) ?>" title="<?= e($label) ?>"><?= e($label) ?></a><?php endforeach; ?>
        </td>
        <?php if ($dow === 7 && $day < $daysIn): ?></tr><tr><?php endif; ?>
      <?php endfor; ?>
      <?php for ($b = (int) date('N', strtotime($month . '-' . $daysIn)); $b < 7; $b++): ?><td class="pad-day"></td><?php endfor; ?>
    </tr></tbody>
  </table></div>
</section>

<section class="card flush">
  <div class="card-head"><h2>งานที่ครบกำหนดใน<?= e($monthName) ?></h2></div>
  <?php if (!$tasks): ?><p class="muted pad">ไม่มีงานในเดือนนี้</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>ต้องเสร็จ</th><?php if ($all): ?><th>ผู้รับผิดชอบ</th><?php endif; ?><th>งาน</th><th>สั่งโดย</th><th>สถานะ</th></tr></thead>
    <tbody>
    <?php foreach ($tasks as $t): [$sl, $sc] = TASK_STATUS[$t['status']]; $late = $t['status'] !== 'done' && $t['due_date'] < today(); ?>
      <tr><td class="nowrap<?= $late ? ' neg' : '' ?>"><?= e(d($t['due_date'])) ?></td><?php if ($all): ?><td><?= e($t['name']) ?></td><?php endif; ?>
        <td><a href="<?= e(url('hr.tasks', ['id' => $t['id'], 'user' => $all ? 'all' : ($me ? null : $uid)])) ?>#taskform"><b><?= e($t['title']) ?></b></a><?php if ($t['detail']): ?><div class="muted small clamp"><?= e($t['detail']) ?></div><?php endif; ?><?php if (!$all && $t['user_id'] !== $uid): ?><div class="small"><span class="badge purple">งานร่วม</span> เจ้าของงาน <?= e($t['name']) ?></div><?php endif; ?><?php if ($t['member_names']): ?><div class="muted small">👥 ร่วมกับ <?= e($t['member_names']) ?></div><?php endif; ?></td>
        <td><?= e($t['creator_name'] ?? '—') ?></td><td><span class="badge <?= e($late ? 'red' : $sc) ?>"><?= e($late ? 'เลยกำหนด' : $sl) ?></span></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
