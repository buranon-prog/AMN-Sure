<?php
$id = (int) $i['id'];
$lockMsg = insp_locked($i);
$open = $lockMsg === null;
$edit1 = $open && insp_can_step(1);
$edit2 = $open && insp_can_step(2);
$edit3 = $open && insp_can_step(3);
$edit4 = $open && insp_can_step(4);
$canDelete = is_manager() && !$i['device_id'] && (!$cost || $cost['status'] === 'draft');
$steps = insp_steps($i);
$val = function ($v) { return $v === null || $v === '' ? '<span class="muted">—</span>' : nl2br(e($v)); };
?>
<div class="crumbs"><a href="<?= e(url('inspect')) ?>">งาน Inspect</a> › <?= e($i['code']) ?></div>
<div class="page-head">
  <div><h1><?= e($i['code']) ?></h1><div class="sub"><?= insp_status_badge($i['status']) ?> <?= e($i['clinic']) ?> · รับแจ้ง <?= e(d($i['received_date'])) ?><?= $i['device_id'] ? ' · เครื่องใน SURE: <a href="' . e(url('devices.edit', ['id' => $i['device_id']])) . '">' . e($i['device_id']) . '</a>' : '' ?></div></div>
  <div class="actions">
    <?php if (is_manager() && in_array($i['status'], ['ready', 'costing', 'submitted', 'approved'], true)): ?><a class="btn primary" href="<?= e(url('cost.edit', ['id' => $id])) ?>"><?= $cost ? 'เปิด Cost sheet' : 'เริ่มทำ Cost sheet' ?></a><?php endif; ?>
  </div>
</div>

<ol class="steps">
  <?php foreach ($steps as $n => [$label, $done]): ?><li class="<?= $done ? 'done' : '' ?>"><a href="#step<?= $n ?>"><span><?= $n ?></span><?= e($label) ?></a></li><?php endforeach; ?>
  <li class="<?= in_array($i['status'], ['costing', 'submitted', 'approved'], true) ? 'done' : '' ?>"><span>5</span>Cost sheet</li>
  <li class="<?= $i['status'] === 'approved' ? 'done' : '' ?>"><span>6</span>อนุมัติราคา</li>
</ol>

<section class="card" id="people">
  <h2>ผู้รับผิดชอบ</h2>
  <ul class="list-plain role-people">
    <?php foreach (insp_roles() as $role => [$label, $stepLabel, $col]): $did = $i[str_replace('_id', '_name', $col)] ?? null; ?>
      <li><b><?= e($label) ?></b> <span class="muted small"><?= e($stepLabel) ?></span>
        <div><span class="muted">ประจำตำแหน่ง:</span> <?= $roles[$role] ? e(implode(', ', $roles[$role])) : '<span class="muted">ยังไม่มีคนในตำแหน่งนี้</span>' ?>
          <?php if ($did): ?><span class="muted"> · งานนี้ลงโดย:</span> <?= e($did) ?><?php endif; ?></div></li>
    <?php endforeach; ?>
  </ul>
  <p class="hint mb-0">งานประจำ: คนในตำแหน่งทำขั้นของตัวเองได้ทุกงานและได้รับแจ้งเตือนเมื่องานมาถึงขั้นของตน<?php if (is_gm()): ?> · <a href="<?= e(url('cost.settings')) ?>#insp-roles">ใส่ / เอาคนออกจากตำแหน่ง</a><?php else: ?> · GM เป็นผู้ใส่ / เอาคนออกจากตำแหน่ง<?php endif; ?></p>
</section>

<?php if ($lockMsg && $i['status'] !== 'cancelled'): ?><div class="flash info"><?= e($lockMsg) ?></div><?php endif; ?>
<?php if ($i['status'] === 'cancelled'): ?>
  <div class="card danger"><b>ยกเลิกแล้ว</b> <?= e(dt($i['cancelled_at'])) ?><?= $i['cancel_reason'] ? ' — ' . e($i['cancel_reason']) : '' ?>
    <?php if (insp_can_step(1)): ?><?= post_button('inspect.restore', ['id' => $id], 'นำงานกลับมา', ['class' => 'sm']) ?><?php endif; ?></div>
<?php endif; ?>

<section class="card" id="step1">
  <h2>1) รับแจ้ง <span class="muted small">(ผู้รับเรื่อง<?= $i['receiver_name'] ? ': ' . e($i['receiver_name']) : '' ?>)</span></h2>
  <?php if ($edit1): ?>
  <form method="post" action="<?= e(url('inspect.step')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="step" value="1">
    <div class="form-grid">
      <?= f_input('clinic', 'ชื่อคลินิก / ลูกค้า', $i['clinic'], ['required' => true]) ?>
      <?= f_input('phone', 'เบอร์ติดต่อ', $i['phone'], ['required' => true]) ?>
      <?= f_input('contact_name', 'ผู้ติดต่อ', $i['contact_name']) ?>
      <?= f_input('received_date', 'วันที่รับแจ้ง', $i['received_date'], ['type' => 'date', 'required' => true]) ?>
      <?= f_select('cust', 'ลูกค้าในระบบ SURE (ถ้ามี)', $customers, $i['cust'], ['blank' => '— ไม่ผูก —', 'search' => true]) ?>
      <?= f_textarea('note', 'รายละเอียดที่รับแจ้ง', $i['note'], ['class' => 'full']) ?>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกขั้นที่ 1</button></div>
  </form>
  <?php else: ?>
  <dl class="kv"><dt>คลินิก / ลูกค้า</dt><dd><?= $val($i['clinic']) ?></dd><dt>เบอร์ติดต่อ</dt><dd><?= $val($i['phone']) ?></dd><dt>ผู้ติดต่อ</dt><dd><?= $val($i['contact_name']) ?></dd>
    <dt>ลูกค้าในระบบ</dt><dd><?= $val($i['cust']) ?></dd><dt>รายละเอียด</dt><dd><?= $val($i['note']) ?></dd></dl>
  <?php endif; ?>
</section>

<section class="card" id="step2">
  <h2>2) ข้อมูลเครื่อง <span class="muted small">(Sales Co<?= $i['salesco_name'] ? ': ' . e($i['salesco_name']) : '' ?>)</span></h2>
  <?php if ($edit2): ?>
  <form method="post" action="<?= e(url('inspect.step')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="step" value="2">
    <div class="form-grid three">
      <?= f_input('site', 'เครื่องของคลินิก / โรงพยาบาล', $i['site'], ['hint' => 'ถ้ามี']) ?>
      <?= f_input('amn_no', 'AMN NO.', $i['amn_no'], ['hint' => 'ถ้ามี']) ?>
      <?= f_input('serial', 'Serial Number', $i['serial']) ?>
      <?= f_input('device_name', 'ชื่อเครื่อง / ประเภท', $i['device_name'], ['placeholder' => 'เช่น Long Pulse Nd Yag / 755']) ?>
      <?= f_input('brand', 'ยี่ห้อ (Brand)', $i['brand']) ?>
      <?= f_input('model', 'รุ่น (Model)', $i['model']) ?>
      <?= f_input('year_made', 'ปีผลิต / ปีนำเข้า', $i['year_made']) ?>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกขั้นที่ 2</button><span class="hint">เว้นว่างไว้กรอกทีหลังได้</span></div>
  </form>
  <?php else: ?>
  <dl class="kv"><dt>เครื่องของ</dt><dd><?= $val($i['site']) ?></dd><dt>AMN NO.</dt><dd><?= $val($i['amn_no']) ?></dd><dt>Serial Number</dt><dd><?= $val($i['serial']) ?></dd>
    <dt>ชื่อเครื่อง / ประเภท</dt><dd><?= $val($i['device_name']) ?></dd><dt>ยี่ห้อ / รุ่น</dt><dd><?= $val(trim(($i['brand'] ?? '') . ' ' . ($i['model'] ?? ''))) ?></dd><dt>ปีผลิต</dt><dd><?= $val($i['year_made']) ?></dd></dl>
  <?php endif; ?>
</section>

<section class="card" id="step3">
  <h2>3) ตรวจข้อมูลหลังบ้าน + นัดวันตรวจ <span class="muted small">(Service Engineer<?= $i['engineer_name'] ? ': ' . e($i['engineer_name']) : '' ?>)</span></h2>
  <?php if ($edit3): ?>
  <form method="post" action="<?= e(url('inspect.step')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="step" value="3">
    <div class="form-grid">
      <div class="field"><label>ช่างผู้ตรวจ (Service Engineer)</label><div class="static"><?= $i['engineer_name'] ? e($i['engineer_name']) : '<span class="muted">ยังไม่มีช่างรับงานนี้ — ช่างคนแรกที่บันทึกขั้น 3 หรือ 4 จะเป็นช่างของงานนี้</span>' ?></div></div>
      <?= f_input('visit_date', 'วันที่จะเข้าไปตรวจเช็คเครื่องหน้างาน', $i['visit_date'], ['type' => 'date']) ?>
      <?= f_textarea('backend_condition', 'สภาพ (จากข้อมูลหลังบ้าน)', $i['backend_condition']) ?>
      <?= f_textarea('backend_history', 'ประวัติการซ่อม (จากข้อมูลหลังบ้าน)', $i['backend_history']) ?>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกขั้นที่ 3</button><span class="hint">เว้นว่างไว้กรอกทีหลังได้</span></div>
  </form>
  <?php else: ?>
  <dl class="kv"><dt>ช่างผู้ตรวจ</dt><dd><?= $val($i['engineer_name']) ?></dd><dt>วันนัดตรวจหน้างาน</dt><dd><?= $val(d($i['visit_date']) === '—' ? null : d($i['visit_date'])) ?></dd>
    <dt>สภาพ</dt><dd><?= $val($i['backend_condition']) ?></dd><dt>ประวัติการซ่อม</dt><dd><?= $val($i['backend_history']) ?></dd></dl>
  <?php endif; ?>
</section>

<section class="card" id="step4">
  <h2>4) ตรวจหน้างาน <span class="muted small">(Service Engineer<?= $i['engineer_name'] ? ': ' . e($i['engineer_name']) : '' ?>)</span></h2>
  <?php if ($edit4): ?>
  <form method="post" action="<?= e(url('inspect.step')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="step" value="4">
    <div class="form-grid">
      <?= f_input('onsite_date', 'วันที่ตรวจหน้างาน', $i['onsite_date'], ['type' => 'date']) ?>
      <?= f_input('drive_link', 'ลิงก์ Inspect หน้างาน (Google Drive)', $i['drive_link'], ['type' => 'url', 'placeholder' => 'https://drive.google.com/…', 'hint' => 'แชร์โฟลเดอร์ให้ Manager เปิดได้ · ใส่ลิงก์แล้วงานจะส่งต่อให้ทำ Cost sheet']) ?>
      <?= f_textarea('onsite_condition', 'สภาพ (ที่พบหน้างาน)', $i['onsite_condition']) ?>
      <?= f_textarea('onsite_history', 'ประวัติการซ่อม (ที่พบหน้างาน)', $i['onsite_history']) ?>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกขั้นที่ 4</button><span class="hint">เว้นว่างไว้กรอกทีหลังได้</span></div>
  </form>
  <?php else: ?>
  <dl class="kv"><dt>วันที่ตรวจหน้างาน</dt><dd><?= $val(d($i['onsite_date']) === '—' ? null : d($i['onsite_date'])) ?></dd>
    <dt>ลิงก์ Inspect</dt><dd><?= $i['drive_link'] ? '<a href="' . e($i['drive_link']) . '" target="_blank" rel="noopener noreferrer">เปิดลิงก์ Google Drive</a>' : '<span class="muted">—</span>' ?></dd>
    <dt>สภาพ</dt><dd><?= $val($i['onsite_condition']) ?></dd><dt>ประวัติการซ่อม</dt><dd><?= $val($i['onsite_history']) ?></dd></dl>
  <?php endif; ?>
  <?php if ($edit4 && $i['drive_link']): ?><p class="mb-0"><a href="<?= e($i['drive_link']) ?>" target="_blank" rel="noopener noreferrer">เปิดลิงก์ Google Drive ↗</a></p><?php endif; ?>
</section>

<?php if ($edit1): ?>
<details class="card">
  <summary>ยกเลิกงานนี้</summary>
  <p class="muted">สำหรับงานจริงที่ไม่ไปต่อ (เช่น ลูกค้าขายที่อื่น) — เก็บประวัติไว้ นำกลับมาได้ · รหัสงานไม่ถูกนำกลับมาใช้</p>
  <form method="post" action="<?= e(url('inspect.cancel')) ?>" class="mt" data-confirm="ยกเลิกงาน <?= e($i['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <?= f_input('reason', 'เหตุผล', null, ['placeholder' => 'เช่น ลูกค้าขายให้ที่อื่นแล้ว']) ?>
    <button class="btn danger" type="submit">ยกเลิกงาน</button>
  </form>
</details>
<?php endif; ?>
<?php if ($canDelete): ?>
<details class="card">
  <summary>ลบงานนี้ (ลงผิด / ลงทดสอบ)</summary>
  <p class="muted">ลบถาวรพร้อม Cost sheet ร่าง ไฟล์แนบ และแจ้งเตือนของงานนี้ — กู้คืนไม่ได้ · Manager เท่านั้น<br>
    <?= insp_next_seq((int) $i['year']) === (int) $i['seq'] + 1 ? 'งานนี้เป็นงานล่าสุดของปี ลบแล้วงานที่รับแจ้งถัดไปจะใช้รหัส <b>' . e($i['code']) . '</b>' : 'มีงานที่ใหม่กว่าแล้ว ลบแล้วรหัส ' . e($i['code']) . ' จะว่างไว้ (ไม่นำกลับมาใช้)' ?></p>
  <form method="post" action="<?= e(url('inspect.delete')) ?>" data-confirm="ลบงาน <?= e($i['code']) ?> ถาวร? กู้คืนไม่ได้"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <button class="btn danger" type="submit">ลบงานถาวร</button>
  </form>
</details>
<?php endif; ?>
<p class="muted small">บันทึกโดย <?= e(user_name($i['created_by'])) ?> <?= e(dt($i['created_at'])) ?> · แก้ไขล่าสุดโดย <?= e(user_name($i['updated_by'])) ?> <?= e(dt($i['updated_at'])) ?></p>
