<div class="page-head"><div><h1>ตั้งค่าเครื่องมือสอง</h1><div class="sub">GM เท่านั้น</div></div></div>
<form method="post" action="<?= e(url('cost.settings')) ?>" class="card narrow-left">
  <?= csrf_field() ?>
  <h2>ผู้อนุมัติ Cost sheet</h2>
  <p class="muted">Manager ที่รับผิดชอบดูเรื่องต้นทุน: ตรวจรายละเอียด ใส่ราคาขาย และเซ็นอนุมัติ · ลงราคาจริงหลังซ่อม</p>
  <?= f_select('approver_id', 'ผู้อนุมัติ', $managers, $approver, ['required' => true, 'blank' => '— เลือก Manager —']) ?>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึก</button></div>
</form>
<form method="post" action="<?= e(url('cost.insp_defaults')) ?>" class="card narrow-left">
  <?= csrf_field() ?>
  <h2>ผู้รับผิดชอบเริ่มต้นของงาน Inspect ใหม่</h2>
  <p class="muted">งานที่รับแจ้งใหม่จะมอบหมายให้คนเหล่านี้อัตโนมัติ (ผู้รับเรื่อง = คนที่บันทึกรับแจ้ง) · GM เปลี่ยนรายงานได้ที่กล่อง "ผู้รับผิดชอบ" ในแต่ละงาน · เปลี่ยนคนที่นี่ไม่กระทบงานเดิม</p>
  <div class="form-grid">
    <?= f_select('salesco', 'Sales Co (ขั้น 2 ข้อมูลเครื่อง)', $people, $defaults['salesco_id'], ['blank' => '— ไม่กำหนด —']) ?>
    <?= f_select('engineer', 'Service Engineer (ขั้น 3–4)', $people, $defaults['engineer_id'], ['blank' => '— ไม่กำหนด —']) ?>
  </div>
  <p class="hint">รายชื่อ = Manager + ผู้ที่มีสิทธิ์ "งาน Inspect: เพิ่ม/แก้ไข"</p>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึก</button></div>
</form>
<div class="card narrow-left">
  <h2>สิทธิ์ของแต่ละขั้น</h2>
  <ul class="list-plain">
    <li><b>งาน Inspect</b> — ผู้ที่ได้สิทธิ์ "งาน Inspect" ในหน้าบัญชีผู้ใช้ (ดู / เพิ่ม-แก้) และ Manager ทุกคน</li>
    <li><b>Cost sheet</b> — Manager และ GM เท่านั้น (ดูและกรอกราคาประเมิน)</li>
    <li><b>อนุมัติราคา + ราคาจริง</b> — ผู้อนุมัติที่เลือกด้านบนเท่านั้น</li>
  </ul>
</div>
