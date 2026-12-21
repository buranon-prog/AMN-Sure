<div class="page-head"><div><h1>ตั้งค่าเครื่องมือสอง</h1><div class="sub">GM</div></div></div>
<form method="post" action="<?= e(url('cost.settings')) ?>" class="card" id="cost-members">
  <?= csrf_field() ?>
  <h2>ผู้รับผิดชอบ Cost sheet</h2>
  <p class="muted">เลือกได้หลายคน (Manager) — <b>เห็น Cost sheet · ใส่ราคาประเมิน / ราคาจริง · อนุมัติ</b> · Manager ที่ไม่ได้เลือก <b>ไม่เห็น Cost sheet</b> · GM ทำได้เสมอ (ไม่ต้องเลือก)</p>
  <div class="check-list">
  <?php foreach ($managers as $uid => $name): $cid = 'cm_' . substr(md5($uid), 0, 8); ?>
    <label for="<?= e($cid) ?>"><input type="checkbox" id="<?= e($cid) ?>" name="members[]" value="<?= e($uid) ?>"<?= isset($costMembers[$uid]) ? ' checked' : '' ?>> <?= e($name) ?></label>
  <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึกผู้รับผิดชอบ Cost sheet</button></div>
</form>
<form method="post" action="<?= e(url('cost.se_members')) ?>" class="card" id="se-members">
  <?= csrf_field() ?>
  <h2>ผู้กรอก Cost sheet (Service Engineer)</h2>
  <p class="muted">คนที่เลือกกรอกรายการอุปกรณ์ / Part No. / ข้อมูลเบื้องต้น (ไม่มีราคา) ก่อนทำ Cost sheet และได้แจ้งเตือนเมื่อมีงานส่งมา · <b>แยกจากผู้รับผิดชอบงาน Inspect ด้านล่าง</b> (ไม่ได้สิทธิ์งาน Inspect ไปด้วย)
    · ยังไม่ได้เลือกใคร → แจ้งผู้รับผิดชอบ Cost sheet + GM ให้กรอกแทน</p>
  <div class="check-list">
  <?php foreach ($people as $uid => $name): $cid = 'sm_' . substr(md5($uid), 0, 8); ?>
    <label for="<?= e($cid) ?>"><input type="checkbox" id="<?= e($cid) ?>" name="members[]" value="<?= e($uid) ?>"<?= isset($seMembers[$uid]) ? ' checked' : '' ?>> <?= e($name) ?></label>
  <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึกผู้กรอก</button></div>
</form>
<form method="post" action="<?= e(url('cost.insp_roles')) ?>" class="card" id="insp-roles">
  <?= csrf_field() ?>
  <h2>ผู้รับผิดชอบงาน Inspect (งานประจำ)</h2>
  <p class="muted">คนในตำแหน่งเห็นทุกงานและกรอกได้ทุกขั้น · คนอื่นเห็นแค่แคตตาล็อกเครื่อง (ชื่อเครื่อง ยี่ห้อ รุ่น ปี)</p>
  <?php $inAny = function ($uid) use ($roles) { foreach ($roles as $m) if (isset($m[$uid])) return true; return false; }; ?>
  <div class="role-grid">
  <?php foreach (insp_roles() as $role => [$label, $stepLabel]): ?>
    <fieldset class="role-box">
      <legend><?= e($label) ?></legend>
      <div class="muted small"><?= e($stepLabel) ?></div>
      <div class="check-list">
      <?php foreach ($people as $uid => $name): $cid = 'r_' . $role . '_' . substr(md5($uid), 0, 8); ?>
        <label for="<?= e($cid) ?>"><input type="checkbox" id="<?= e($cid) ?>" name="roles[<?= e($role) ?>][]" value="<?= e($uid) ?>"<?= isset($roles[$role][$uid]) ? ' checked' : '' ?>> <?= e($name) ?><?= isset($legacy[$uid]) && !$inAny($uid) ? ' <span class="badge amber" title="เคยได้สิทธิ์งาน Inspect ในหน้าบัญชีผู้ใช้ ซึ่งเลิกใช้แล้ว — ใส่ในตำแหน่งเพื่อให้ใช้งานต่อได้">เดิมมีสิทธิ์ Inspect</span>' : '' ?></label>
      <?php endforeach; ?>
      </div>
    </fieldset>
  <?php endforeach; ?>
  </div>
  <p class="hint">Manager ใช้งานได้อยู่แล้ว ไม่ต้องใส่</p>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึกผู้รับผิดชอบ</button></div>
</form>
<form method="post" action="<?= e(url('demand.admins')) ?>" class="card" id="demand-admins">
  <?= csrf_field() ?>
  <h2>ผู้บันทึกความต้องการลูกค้า</h2>
  <p class="muted">คนที่เลือกเพิ่ม / แก้ / ลบ <a href="<?= e(url('demand')) ?>">ความต้องการลูกค้า</a> ได้ (GM ทำได้เสมอ) · ทุกคนเห็นรายการ แต่ลบไม่ได้ · ไม่ได้สิทธิ์งาน Inspect ไปด้วย</p>
  <div class="check-list">
  <?php foreach ($people as $uid => $name): $cid = 'dm_' . substr(md5($uid), 0, 8); ?>
    <label for="<?= e($cid) ?>"><input type="checkbox" id="<?= e($cid) ?>" name="admins[]" value="<?= e($uid) ?>"<?= isset($demandAdmins[$uid]) ? ' checked' : '' ?>> <?= e($name) ?></label>
  <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึกผู้บันทึก</button></div>
</form>
<div class="card narrow-left">
  <h2>สิทธิ์ของแต่ละขั้น</h2>
  <ul class="list-plain">
    <li><b>งาน Inspect</b> — ผู้รับผิดชอบประจำตำแหน่งด้านบน (ทุกตำแหน่งกรอกได้ทุกขั้น) และ Manager ทุกคน · คนอื่นเห็นแค่แคตตาล็อกเครื่องที่ตรวจเสร็จแล้วและยังไม่ขาย</li>
    <li><b>ส่งไปทำ Cost sheet</b> — ผู้รับผิดชอบกรอกขั้น 4 ให้ครบทุกช่องแล้วกดส่ง (บันทึกบางส่วนไว้ให้อีกแผนกกรอกต่อได้)</li>
    <li><b>ลบงาน Inspect</b> — GM เท่านั้น · ลบแล้วรหัสงานที่ใหม่กว่าในปีเดียวกันเลื่อนขึ้นมาแทน</li>
    <li><b>Cost sheet (Service Engineer)</b> — ผู้กรอกที่เลือกด้านบน (ไม่มีราคา · ไม่เห็นราคา) · ผู้รับผิดชอบ Cost sheet / GM กรอกแทนได้</li>
    <li><b>Cost sheet</b> — ผู้รับผิดชอบ Cost sheet ที่เลือกด้านบน และ GM เท่านั้น: ดู · ใส่ราคาประเมิน / ราคาจริง · อนุมัติ · PDF · แนบเอกสารที่เซ็น</li>
    <li><b>ความต้องการลูกค้า</b> — ทุกคนเห็น · ผู้บันทึกที่เลือกด้านบน และ GM เพิ่ม / แก้ / ลบ</li>
  </ul>
</div>
