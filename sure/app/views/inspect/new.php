<div class="crumbs"><a href="<?= e(url('inspect')) ?>">งาน Inspect</a> › รับแจ้งใหม่</div>
<div class="page-head"><div><h1>รับแจ้ง Inspect</h1><div class="sub">รหัสที่จะได้: <span class="ref"><?= e($nextCode) ?></span> (ระบบออกให้ตอนบันทึก)</div></div></div>
<form method="post" action="<?= e(url('inspect.create')) ?>" class="card">
  <?= csrf_field() ?>
  <h2>1) รับแจ้ง</h2>
  <div class="form-grid">
    <?= f_input('clinic', 'ชื่อคลินิก / ลูกค้า', null, ['required' => true]) ?>
    <?= f_input('phone', 'เบอร์ติดต่อ', null, ['required' => true, 'placeholder' => '081-234-5678']) ?>
    <?= f_input('contact_name', 'ผู้ติดต่อ') ?>
    <?= f_input('received_date', 'วันที่รับแจ้ง', today(), ['type' => 'date', 'required' => true]) ?>
    <?= f_select('cust', 'ลูกค้าในระบบ SURE (ถ้ามี)', $customers, null, ['blank' => '— ไม่ผูก —', 'search' => true]) ?>
    <?= f_textarea('note', 'รายละเอียดที่รับแจ้ง', null, ['class' => 'full']) ?>
  </div>
  <p class="hint">ข้อมูลเครื่อง ผลตรวจหลังบ้าน และผลตรวจหน้างาน กรอกต่อได้ในหน้างานหลังบันทึก</p>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึกรับแจ้ง</button><a class="btn" href="<?= e(url('inspect')) ?>">กลับ</a></div>
</form>
