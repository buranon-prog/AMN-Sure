<div class="page-head"><div><h1>ตั้งค่าเครื่องมือสอง</h1><div class="sub">GM เท่านั้น</div></div></div>
<form method="post" action="<?= e(url('cost.settings')) ?>" class="card narrow-left">
  <?= csrf_field() ?>
  <h2>ผู้อนุมัติ Cost sheet</h2>
  <p class="muted">Manager ที่รับผิดชอบดูเรื่องต้นทุน: ตรวจรายละเอียด ใส่ราคาขาย และเซ็นอนุมัติ · ลงราคาจริงหลังซ่อม</p>
  <?= f_select('approver_id', 'ผู้อนุมัติ', $managers, $approver, ['required' => true, 'blank' => '— เลือก Manager —']) ?>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึก</button></div>
</form>
<form method="post" action="<?= e(url('cost.insp_roles')) ?>" class="card" id="insp-roles">
  <?= csrf_field() ?>
  <h2>ผู้รับผิดชอบงาน Inspect (งานประจำ)</h2>
  <p class="muted">ติ๊กชื่อคนให้อยู่ในตำแหน่ง ใส่ได้หลายคน · คนในตำแหน่งจะเห็นเมนูงาน Inspect ทำขั้นของตัวเองได้ทุกงาน และได้รับแจ้งเตือนเมื่องานมาถึงขั้นของตน
    จนกว่าจะเอาชื่อออก (เอาออกแล้วสิทธิ์ของตำแหน่งนั้นหายทันที)</p>
  <div class="role-grid">
  <?php foreach (insp_roles() as $role => [$label, $stepLabel]): ?>
    <fieldset class="role-box">
      <legend><?= e($label) ?></legend>
      <div class="muted small"><?= e($stepLabel) ?></div>
      <div class="check-list">
      <?php foreach ($people as $uid => $name): $cid = 'r_' . $role . '_' . substr(md5($uid), 0, 8); ?>
        <label for="<?= e($cid) ?>"><input type="checkbox" id="<?= e($cid) ?>" name="roles[<?= e($role) ?>][]" value="<?= e($uid) ?>"<?= isset($roles[$role][$uid]) ? ' checked' : '' ?>> <?= e($name) ?></label>
      <?php endforeach; ?>
      </div>
    </fieldset>
  <?php endforeach; ?>
  </div>
  <p class="hint">Manager และผู้ที่มีสิทธิ์ "งาน Inspect: เพิ่ม/แก้ไข" ทำได้ทุกขั้นอยู่แล้ว ไม่ต้องใส่ในตำแหน่ง (ใส่ได้ถ้าต้องการให้ได้รับแจ้งเตือน)</p>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึกผู้รับผิดชอบ</button></div>
</form>
<div class="card narrow-left">
  <h2>สิทธิ์ของแต่ละขั้น</h2>
  <ul class="list-plain">
    <li><b>งาน Inspect</b> — ผู้รับผิดชอบประจำตำแหน่งด้านบน (ทำขั้นของตัวเอง) · ผู้ที่ได้สิทธิ์ "งาน Inspect" ในหน้าบัญชีผู้ใช้ (ดู / เพิ่ม-แก้ทุกขั้น) · Manager ทุกคน</li>
    <li><b>ลบงาน Inspect</b> (ลงผิด / ทดสอบ) — Manager เท่านั้น · ลบงานล่าสุดของปีแล้วรหัสนั้นกลับมาใช้กับงานถัดไป</li>
    <li><b>Cost sheet</b> — Manager และ GM เท่านั้น (ดูและกรอกราคาประเมิน)</li>
    <li><b>อนุมัติราคา + ราคาจริง</b> — ผู้อนุมัติที่เลือกด้านบนเท่านั้น</li>
  </ul>
</div>
