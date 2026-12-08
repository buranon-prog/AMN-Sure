<?php
$me = $uid === current_user_id();
$gm = is_gm();
$extra = $me ? [] : ['user' => $uid];
$staffNames = option_values('staff');
$positions = option_values('staffrole');
?>
<div class="page-head">
  <div><h1><?= $me ? 'ข้อมูลของฉัน' : e($person['name']) ?></h1><div class="sub"><?= e($person['email']) ?> · <?= e(role_name($person['role'], (int) $person['is_gm'] === 1)) ?><?= $p['position'] ? ' · ' . e($p['position']) : '' ?></div></div>
  <div class="actions"><?php partial_hr('_person_picker', ['route' => 'hr.employee', 'uid' => $uid, 'people' => $people]); ?></div>
</div>

<section class="profile-card">
  <div class="profile-cover" aria-hidden="true"></div>
  <div class="profile-body">
    <?= avatar_html($uid, $person['name'], 'xxl') ?>
    <div class="profile-info">
      <h2><?= e($person['name']) ?><?= $p['nickname'] ? ' <span class="muted">(' . e($p['nickname']) . ')</span>' : '' ?></h2>
      <div class="profile-role"><?= e($p['position'] ?? role_name($person['role'], (int) $person['is_gm'] === 1)) ?><?= $p['department'] ? ' · ' . e($p['department']) : '' ?></div>
      <div class="profile-meta"><span><?= e($person['email']) ?></span><?php if ($p['phone']): ?><span><?= e($p['phone']) ?></span><?php endif; ?></div>
    </div>
    <?php if (avatar_can_edit($uid)): ?>
    <div class="profile-actions">
      <form method="post" action="<?= e(url('hr.avatar')) ?>" enctype="multipart/form-data" class="inline"><?= csrf_field() ?><input type="hidden" name="user" value="<?= e($uid) ?>">
        <label class="btn sm"><?= icon('camera') ?> <?= avatar_url($uid) ? 'เปลี่ยนรูป' : 'ใส่รูปโปรไฟล์' ?><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="visually-hidden" data-autosubmit></label>
        <noscript><button class="btn sm" type="submit">อัปโหลด</button></noscript>
      </form>
      <?php if (avatar_url($uid)): ?><?= post_button('hr.avatar_delete', ['user' => $uid], 'ลบรูป', ['class' => 'sm link', 'confirm' => 'ลบรูปโปรไฟล์?']) ?><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<div class="grid-2">
<section class="card">
  <h2><?= $isStaff ? 'ข้อมูลพนักงาน' : 'ข้อมูลติดต่อ' ?></h2>
  <form method="post" action="<?= e(url('hr.employee')) ?>"><?= csrf_field() ?><input type="hidden" name="user" value="<?= e($uid) ?>">
    <div class="form-grid">
      <?php if ($gm && $isStaff): ?>
        <?= f_select('position', 'ตำแหน่ง (Position)', array_combine($positions, $positions) + ($p['position'] && !in_array($p['position'], $positions, true) ? [$p['position'] => $p['position']] : []), $p['position'], ['blank' => '— ยังไม่ระบุ —', 'hint' => 'เปลี่ยนแล้วบันทึกลงประวัติให้เอง']) ?>
        <?= f_input('department', 'แผนก', $p['department']) ?>
        <?= f_input('emp_code', 'รหัสพนักงาน', $p['emp_code']) ?>
        <?= f_input('start_date', 'วันที่เริ่มงาน', $p['start_date'], ['type' => 'date']) ?>
        <?= f_select('staff_name', 'ชื่อในรายการพนักงานของ SURE', array_combine($staffNames, $staffNames), $p['staff_name'], ['blank' => '— ไม่ผูก —', 'hint' => 'ใช้ดึงยอดขาย / งานบริการเข้า KPI']) ?>
      <?php elseif ($isStaff): ?>
        <div class="field"><label>ตำแหน่ง</label><div class="ro-value"><?= e($p['position'] ?? '—') ?></div></div>
        <div class="field"><label>แผนก</label><div class="ro-value"><?= e($p['department'] ?? '—') ?></div></div>
        <div class="field"><label>รหัสพนักงาน</label><div class="ro-value"><?= e($p['emp_code'] ?? '—') ?></div></div>
        <div class="field"><label>วันที่เริ่มงาน</label><div class="ro-value"><?= e(d($p['start_date'])) ?></div></div>
      <?php endif; ?>
      <?= f_input('nickname', 'ชื่อเล่น', $p['nickname']) ?>
      <?= f_input('phone', 'เบอร์โทร', $p['phone']) ?>
      <?= f_input('emergency', 'ผู้ติดต่อฉุกเฉิน (ชื่อ / เบอร์)', $p['emergency'], ['class' => 'full']) ?>
      <?php if ($gm && $isStaff): ?><?= f_textarea('note', 'หมายเหตุ (เห็นเฉพาะ GM และเจ้าของ)', $p['note'], ['class' => 'full']) ?><?php endif; ?>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึก</button><?php if (!$gm && $isStaff): ?><span class="hint">ตำแหน่งและข้อมูลงาน GM เป็นผู้กำหนด</span><?php endif; ?></div>
  </form>
</section>

<div>
<?php if (line_feature()): ?>
<section class="card" id="line">
  <h2>แจ้งเตือนทาง LINE</h2>
  <?php if (!line_configured()): ?>
    <p class="muted">GM ยังไม่ได้เชื่อม LINE OA ของบริษัทกับระบบ — แจ้งเตือนยังดูได้ที่หน้าแรกและกระดิ่งด้านบน</p>
  <?php elseif (!$me): ?>
    <p><?= $line && $line['line_user_id'] ? '<span class="badge green">เชื่อม LINE แล้ว</span> ' . e(dt($line['linked_at'])) : '<span class="badge gray">ยังไม่ได้เชื่อม LINE</span>' ?></p>
  <?php elseif ($line && $line['line_user_id']): ?>
    <p><span class="badge green">เชื่อม LINE แล้ว</span> ตั้งแต่ <?= e(dt($line['linked_at'])) ?> — งานใหม่ ผลการลา และงานใกล้ครบกำหนดจะส่งเข้า LINE ของคุณ</p>
    <?= post_button('hr.line_unlink', [], 'ยกเลิกการเชื่อม LINE', ['class' => 'sm', 'confirm' => 'ยกเลิกการเชื่อม LINE?']) ?>
  <?php else: ?>
    <ol class="steps-list">
      <li>เพิ่มเพื่อน LINE OA ของบริษัท<?php if ($u = line_add_friend_url()): ?>: <a href="<?= e($u) ?>" target="_blank" rel="noopener noreferrer"><?= e(line_oa_id()) ?></a><?php endif; ?></li>
      <li>กดปุ่มด้านล่างเพื่อรับรหัส แล้วพิมพ์รหัสนั้นส่งในแชท LINE OA ภายใน <?= LINE_CODE_MINUTES ?> นาที</li>
      <li>ระบบตอบกลับว่าเชื่อมสำเร็จ แล้วกลับมารีเฟรชหน้านี้</li>
    </ol>
    <?php if ($line && $line['code'] && $line['code_expires'] > now()): ?><p class="code-big"><?= e($line['code']) ?></p><p class="hint">ใช้ได้ถึง <?= e(date('H:i', strtotime($line['code_expires']))) ?> น.</p><?php endif; ?>
    <?= post_button('hr.line_code', [], $line && $line['code'] ? 'ขอรหัสใหม่' : 'รับรหัสเชื่อม LINE', ['class' => 'primary']) ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($isStaff): ?>
<section class="card" id="leave">
  <h2>สิทธิ์วันลา ปี <?= e(date('Y')) ?></h2>
  <?php partial_hr('_leave_balance', ['balance' => $balance, 'year' => (int) date('Y')]); ?>
  <?php if (is_gm()): ?>
  <details class="mt"<?= $quotaOwn ? ' open' : '' ?>><summary>ตั้งโควตาเฉพาะคนนี้ ปี <?= e(date('Y')) ?> (GM)</summary>
    <form method="post" action="<?= e(url('hr.leave_quota')) ?>" class="mt"><?= csrf_field() ?><input type="hidden" name="user" value="<?= e($uid) ?>"><input type="hidden" name="year" value="<?= e(date('Y')) ?>">
      <div class="form-grid">
        <?php foreach ($leaveTypes as $i => $t): ?>
          <input type="hidden" name="qt[<?= (int) $i ?>]" value="<?= e($t) ?>">
          <?= f_input('qd[' . (int) $i . ']', $t . ' (วัน)', isset($quotaOwn[$t]) ? rtrim(rtrim(number_format($quotaOwn[$t], 1), '0'), '.') : null,
              ['placeholder' => isset($quotaDefaults[$t]) ? 'ค่าเริ่มต้น ' . rtrim(rtrim(number_format($quotaDefaults[$t], 1), '0'), '.') : 'ไม่กำหนด']) ?>
        <?php endforeach; ?>
      </div>
      <p class="hint">ว่าง = ใช้โควตาเริ่มต้นของบริษัท (ตั้งที่หน้า การลา)</p>
      <div class="form-actions"><button class="btn primary sm" type="submit">บันทึกโควตา</button></div>
    </form>
  </details>
  <?php endif; ?>
  <p class="mb-0 mt"><a href="<?= e(url('hr.leave', $gm && !$me ? ['user' => $uid] : [])) ?>">ดูใบลาทั้งหมด</a></p>
</section>
<?php endif; ?>
</div>
</div>

<?php if ($isStaff): ?>
<section class="card flush" id="history">
  <div class="card-head"><h2>ประวัติการทำงาน</h2></div>
  <?php if (!$history): ?><p class="muted pad">ยังไม่มีประวัติ</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>วันที่</th><th>หัวข้อ</th><th>รายละเอียด</th><th>บันทึกโดย</th><?php if ($gm): ?><th></th><?php endif; ?></tr></thead>
    <tbody><?php foreach ($history as $h): ?><tr><td class="nowrap"><?= e(d($h['event_date'])) ?></td><td><b><?= e($h['title']) ?></b></td><td><?= nl2br(e($h['detail'])) ?></td><td><?= e($h['by_name'] ?? '—') ?></td>
      <?php if ($gm): ?><td><?= post_button('hr.history_delete', ['id' => $h['id'], 'user' => $uid], 'ลบ', ['class' => 'sm', 'confirm' => 'ลบประวัตินี้?']) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
  <?php if ($gm): ?>
  <form method="post" action="<?= e(url('hr.history')) ?>" class="pad inline-form"><?= csrf_field() ?><input type="hidden" name="user" value="<?= e($uid) ?>">
    <?= f_input('event_date', 'วันที่', today(), ['type' => 'date', 'required' => true]) ?>
    <?= f_input('title', 'หัวข้อ', null, ['required' => true, 'placeholder' => 'เช่น ผ่านทดลองงาน / ย้ายแผนก / ปรับเงินเดือน']) ?>
    <?= f_input('detail', 'รายละเอียด') ?>
    <button class="btn" type="submit">+ เพิ่มประวัติ</button>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($isStaff): ?>
<section class="card flush" id="docs">
  <div class="card-head"><h2>เอกสารของพนักงาน</h2><span class="muted small">เห็นเฉพาะเจ้าของและ GM</span></div>
  <?php if (!$docs): ?><p class="muted pad">ยังไม่มีเอกสาร</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>เอกสาร</th><th>หมวด</th><th>ขนาด</th><th>อัปโหลดโดย</th><th>เมื่อ</th><th></th></tr></thead>
    <tbody><?php foreach ($docs as $f): ?><tr><td><a href="<?= e(url('hr.doc', ['f' => $f['id']])) ?>" target="_blank" rel="noopener"><b><?= e($f['title'] ?: $f['orig_name']) ?></b></a><div class="muted small"><?= e($f['orig_name']) ?></div></td>
      <td><?= e($f['category'] ?? '—') ?></td><td class="nowrap"><?= e(human_size((int) $f['size'])) ?></td><td><?= e($f['by_name'] ?? '—') ?></td><td class="nowrap"><?= e(dt($f['created_at'])) ?></td>
      <td class="nowrap"><a class="btn sm" href="<?= e(url('hr.doc', ['f' => $f['id'], 'dl' => 1])) ?>">ดาวน์โหลด</a>
        <?php if ($gm || $f['created_by'] === current_user_id()): ?><?= post_button('hr.doc_delete', ['f' => $f['id']], 'ลบ', ['class' => 'sm', 'confirm' => 'ลบเอกสารนี้?']) ?><?php endif; ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('hr.doc')) ?>" enctype="multipart/form-data" class="pad inline-form"><?= csrf_field() ?><input type="hidden" name="user" value="<?= e($uid) ?>">
    <?= f_input('title', 'ชื่อเอกสาร', null, ['placeholder' => 'เช่น สัญญาจ้าง 2026']) ?>
    <?= f_select('category', 'หมวด', array_combine(option_values('doccat'), option_values('doccat')), null, ['blank' => '—']) ?>
    <div class="field"><label for="f_file">ไฟล์ (PDF รูป Word Excel ไม่เกิน 10 MB)</label><input type="file" id="f_file" name="file" required></div>
    <button class="btn" type="submit">อัปโหลด</button>
  </form>
</section>
<?php endif; ?>
