<div class="page-head"><div><h1>ตั้งค่าเครื่องมือสอง</h1><div class="sub">GM เท่านั้น</div></div></div>
<form method="post" action="<?= e(url('cost.settings')) ?>" class="card narrow-left">
  <?= csrf_field() ?>
  <h2>ผู้อนุมัติ Cost sheet</h2>
  <p class="muted">Manager ที่รับผิดชอบดูเรื่องต้นทุน: ตรวจรายละเอียด ใส่ราคาขาย และเซ็นอนุมัติ · ลงราคาจริงหลังซ่อม</p>
  <?= f_select('approver_id', 'ผู้อนุมัติ', $managers, $approver, ['required' => true, 'blank' => '— เลือก Manager —']) ?>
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
