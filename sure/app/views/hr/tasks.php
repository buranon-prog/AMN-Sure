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
$assignOptions = $gm ? ($assignPeople ?? $people) : [current_user_id() => current_user()['name']]; // สั่งงานได้ทุกคน (รวม Manager) — แต่ไม่นับใน KPI
$canEdit = $edit ? hr_task_can_edit($edit) : true;
?>
<div class="page-head">
  <div><h1>งาน & ปฏิทิน<?= $all ? ' — ทุกคน' : ($me ? '' : ': ' . e(user_name($uid))) ?></h1></div>
  <div class="actions">
    <?php partial_hr('_person_picker', ['route' => 'hr.tasks', 'uid' => $uid, 'people' => $people, 'extra' => ['month' => $month], 'allowAll' => true]); ?>
    <a class="btn" href="<?= e(url('hr.holidays', ['year' => substr($month, 0, 4)])) ?>"><?= icon('flag') ?> วันหยุดบริษัท<?= $canHolidays ? ' · ตั้งค่า' : '' ?></a>
    <a class="btn primary" href="<?= e(url('hr.tasks', $extra + ['month' => $month, 'new' => 1])) ?>#taskform">+ <?= $gm ? 'สั่งงาน / เพิ่มงาน' : 'เพิ่มงาน' ?></a>
  </div>
</div>

<?php if ($showForm): ?>
<section class="card highlight" id="taskform">
  <h2><?= $edit ? 'งาน: ' . e($edit['title']) : ($gm ? 'สั่งงาน / เพิ่มงาน' : 'เพิ่มงานของฉัน') ?></h2>
  <?php if ($edit): ?><p class="muted small">ผู้รับผิดชอบ <?= e($edit['name']) ?> · สั่งโดย <?= e($edit['creator_name'] ?? '—') ?> <?= e(dt($edit['created_at'])) ?><?= $edit['status'] === 'done' && $edit['done_at'] ? ' · เสร็จครบ ' . e(dt($edit['done_at'])) : '' ?></p>
  <?php
    // 2.8: สถานะของฉันในงานนี้ — "บันทึกงาน" (รับทราบ) → กำลังทำ → "เสร็จแล้ว"
    $myP = $edit['people'][(string) current_user_id()] ?? null;
    $myState = hr_task_person_state($myP);
    $left = count(array_filter($edit['people'], function ($x) { return !$x['done_at']; }));
  ?>
  <?php if ($myState !== null): ?>
  <div class="task-me task-me-<?= e($myState) ?>">
    <?php if ($myState === 'todo'): ?>
      <div><b>งานนี้ยังรอคุณรับทราบ</b><span>กด "บันทึกงาน" เพื่อรับทราบว่าต้องทำ — สถานะจะเป็น กำลังทำ</span></div>
      <?= post_button('hr.task_status', ['id' => $edit['id'], 'status' => 'doing'], 'บันทึกงาน', ['class' => 'primary']) ?>
    <?php elseif ($myState === 'doing'): ?>
      <div><b>สถานะของคุณ: <span class="badge blue">กำลังทำ</span></b><span>รับทราบเมื่อ <?= e(dt($myP['ack_at'])) ?> · ทำเสร็จแล้วกด "เสร็จแล้ว"</span></div>
      <?= post_button('hr.task_status', ['id' => $edit['id'], 'status' => 'done'], 'เสร็จแล้ว', ['class' => 'primary']) ?>
    <?php else: ?>
      <div><b>สถานะของคุณ: <span class="badge green">เสร็จแล้ว</span></b><span>กดเสร็จเมื่อ <?= e(dt($myP['done_at'])) ?><?= $left > 0 ? ' · รอผู้ร่วมงานอีก ' . (int) $left . ' คนกดเสร็จ งานจึงจะเสร็จ' : ' · งานเสร็จครบแล้ว' ?></span></div>
      <?= post_button('hr.task_status', ['id' => $edit['id'], 'status' => 'undo'], 'ยังไม่เสร็จ (กดผิด)', ['class' => 'sm', 'confirm' => 'ยกเลิกสถานะเสร็จของคุณ?']) ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if (count($edit['people']) > 1 || $myState === null): ?>
  <div class="task-people">
    <span class="muted small">ความคืบหน้า <?= count($edit['people']) - $left ?>/<?= count($edit['people']) ?> คนเสร็จ</span>
    <?php foreach ($edit['people'] as $pid => $pp): $ps = hr_task_person_state($pp); ?>
      <span class="tp tp-<?= e($ps) ?>" title="<?= e($ps === 'done' ? 'เสร็จ ' . dt($pp['done_at']) : ($ps === 'doing' ? 'รับทราบ ' . dt($pp['ack_at']) : 'ยังไม่กดบันทึกงาน')) ?>"><?= e($pp['name']) ?><?= $pp['owner'] ? ' ★' : '' ?> · <?= e(['todo' => 'รอบันทึกงาน', 'doing' => 'กำลังทำ', 'done' => 'เสร็จแล้ว'][$ps]) ?></span>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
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
    <div class="form-actions"><button class="btn<?= $edit ? '' : ' primary' ?>" type="submit"><?= $edit ? 'บันทึกการแก้ไข' : ($gm ? 'สั่งงาน' : 'เพิ่มงาน') ?></button><a class="btn" href="<?= e(url('hr.tasks', $extra + ['month' => $month])) ?>">ปิด</a></div>
  </form>
  <?php else: ?>
    <dl class="kv"><dt>วันที่ต้องเสร็จ</dt><dd><?= e(d($edit['due_date'])) ?></dd><dt>รายละเอียด</dt><dd><?= nl2br(e($edit['detail'] ?? '—')) ?></dd>
      <dt>ผู้รับผิดชอบร่วม</dt><dd><?= $edit['members'] ? e(implode(', ', $edit['members'])) : '<span class="muted">—</span>' ?></dd></dl>
  <?php endif; ?>
  <?php if ($edit && $canEdit): ?>
  <div class="row-actions mt">
    <?= post_button('hr.task_delete', ['id' => $edit['id']], 'ลบงาน', ['class' => 'sm danger', 'confirm' => 'ลบงานนี้?']) ?>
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
    <span class="cal-legend"><?php if (!$all): ?><i class="ev ack"></i>รอบันทึกงาน <?php endif; ?><i class="ev task"></i>งาน <i class="ev late"></i>เลยกำหนด <i class="ev done"></i>เสร็จแล้ว <i class="ev leave"></i>ลา <i class="ev visit"></i>นัดตรวจเครื่อง <i class="ev ma"></i>นัด MA <i class="ev holiday"></i>วันหยุดบริษัท</span>
  </div>
  <div class="cal-wrap"><table class="cal">
    <thead><tr><?php foreach (['จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.', 'อา.'] as $dn): ?><th><?= $dn ?></th><?php endforeach; ?></tr></thead>
    <tbody><tr>
      <?php for ($b = 1; $b < $startDow; $b++): ?><td class="pad-day"></td><?php endfor; ?>
      <?php for ($day = 1; $day <= $daysIn; $day++):
          $date = $month . '-' . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
          $dow = (int) date('N', strtotime($date)); ?>
        <td class="<?= $date === today() ? 'today' : '' ?><?= $dow >= 6 ? ' weekend' : '' ?><?= isset($holidays[$date]) ? ' holiday' : '' ?>">
          <div class="dnum"><?php if (!empty($events[$date])): ?><a href="#ag-<?= e($date) ?>"><?= $day ?></a><?php else: ?><?= $day ?><?php endif; ?></div>
          <?php $dayEv = $events[$date] ?? []; foreach (array_slice($dayEv, 0, 4) as [$type, $label, $href, $cls]): ?><a class="ev <?= e($cls) ?>" href="<?= e($href) ?>" title="<?= e($label) ?>"><?= e($label) ?></a><?php endforeach; ?>
          <?php if (count($dayEv) > 4): ?><details class="ev-more"><summary>+<?= count($dayEv) - 4 ?> รายการ</summary><?php foreach (array_slice($dayEv, 4) as [$type, $label, $href, $cls]): ?><a class="ev <?= e($cls) ?>" href="<?= e($href) ?>" title="<?= e($label) ?>"><?= e($label) ?></a><?php endforeach; ?></details><?php endif; ?>
        </td>
        <?php if ($dow === 7 && $day < $daysIn): ?></tr><tr><?php endif; ?>
      <?php endfor; ?>
      <?php for ($b = (int) date('N', strtotime($month . '-' . $daysIn)); $b < 7; $b++): ?><td class="pad-day"></td><?php endfor; ?>
    </tr></tbody>
  </table></div>
  <?php /* 2.13: มือถือ — ปฏิทินเป็นจุดสี + รายการตามวันด้านล่าง (แตะวันที่เพื่อเลื่อนลงมา) */ ?>
  <div class="cal-agenda">
    <?php $agN = 0; foreach ($events as $date => $evs): if (substr($date, 0, 7) !== $month || !$evs) continue; $agN++; $ts = strtotime($date); ?>
      <div class="ag-day<?= $date === today() ? ' today' : '' ?>" id="ag-<?= e($date) ?>">
        <div class="ag-date"><small><?= e(['', 'จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.', 'อา.'][(int) date('N', $ts)]) ?></small><b><?= (int) date('j', $ts) ?></b><small><?= e(th_month_short((int) date('n', $ts))) ?></small></div>
        <div class="ag-list"><?php foreach ($evs as [$type, $label, $href, $cls]): ?><a class="ev <?= e($cls) ?>" href="<?= e($href) ?>"><?= e($label) ?></a><?php endforeach; ?></div>
      </div>
    <?php endforeach; ?>
    <?php if (!$agN): ?><p class="muted small mb-0">ไม่มีรายการในเดือนนี้</p><?php endif; ?>
  </div>
</section>

<section class="card flush">
  <div class="card-head"><h2>งานที่ครบกำหนดใน<?= e($monthName) ?></h2></div>
  <?php if (!$tasks): ?><p class="muted pad">ไม่มีงานในเดือนนี้</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>ต้องเสร็จ</th><?php if ($all): ?><th>ผู้รับผิดชอบ</th><?php endif; ?><th>งาน</th><th>สั่งโดย</th><th>สถานะ</th></tr></thead>
    <tbody>
    <?php foreach ($tasks as $t): [$sl, $sc] = hr_task_badge($t, !$all); $late = $sc === 'red'; ?>
      <tr><td class="nowrap<?= $late ? ' neg' : '' ?>"><?= e(d($t['due_date'])) ?></td><?php if ($all): ?><td><?= e($t['name']) ?></td><?php endif; ?>
        <td><a href="<?= e(url('hr.tasks', ['id' => $t['id'], 'user' => $all ? 'all' : ($me ? null : $uid)])) ?>#taskform"><b><?= e($t['title']) ?></b></a><?php if ($t['detail']): ?><div class="muted small clamp"><?= e($t['detail']) ?></div><?php endif; ?><?php if (!$all && $t['user_id'] !== $uid): ?><div class="small"><span class="badge purple">งานร่วม</span> เจ้าของงาน <?= e($t['name']) ?></div><?php endif; ?><?php if ($t['member_names']): ?><div class="muted small">👥 ร่วมกับ <?= e($t['member_names']) ?></div><?php endif; ?></td>
        <td><?= e($t['creator_name'] ?? '—') ?></td><td><span class="badge <?= e($sc) ?>"><?= e($sl) ?></span><?php if ((int) $t['people_n'] > 1): ?><div class="muted small">เสร็จ <?= (int) $t['done_n'] ?>/<?= (int) $t['people_n'] ?> คน</div><?php endif; ?>
          <?php if ($me && !$t['my_done_at']): ?><div class="mt-xs"><?= $t['my_ack_at'] ? post_button('hr.task_status', ['id' => $t['id'], 'status' => 'done'], 'เสร็จแล้ว', ['class' => 'sm']) : post_button('hr.task_status', ['id' => $t['id'], 'status' => 'doing'], 'บันทึกงาน', ['class' => 'sm primary']) ?></div><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
