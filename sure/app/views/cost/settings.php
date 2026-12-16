<div class="page-head"><div><h1>ตั้งค่าเครื่องมือสอง</h1><div class="sub">GM</div></div></div>
<form method="post" action="<?= e(url('cost.settings')) ?>" class="card narrow-left">
  <?= csrf_field() ?>
  <h2>ผู้อนุมัติ Cost sheet</h2>
  <p class="muted">อนุมัติราคา และลงราคาจริงหลังซ่อม · <b>GM เป็นผู้อนุมัติด้วยโดยอัตโนมัติ</b> (ไม่ต้องตั้ง)</p>
  <?= f_select('approver_id', 'ผู้อนุมัติ', $managers, $approver, ['required' => true, 'blank' => '— เลือก Manager —']) ?>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึก</button></div>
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
    <li><b>Cost sheet</b> — Manager และ GM เท่านั้น (ดูและกรอกราคาประเมิน)</li>
    <li><b>อนุมัติราคา + ราคาจริง</b> — ผู้อนุมัติที่เลือกด้านบน และ GM</li>
    <li><b>ความต้องการลูกค้า</b> — ทุกคนเห็น · ผู้บันทึกที่เลือกด้านบน และ GM เพิ่ม / แก้ / ลบ</li>
  </ul>
</div>
