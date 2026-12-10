<div class="card narrow">
  <h1>เปลี่ยนรหัสผ่าน</h1>
  <?php if ($forced): ?>
    <div class="flash warning">ผู้ดูแลระบบตั้งรหัสผ่านชั่วคราวให้คุณ กรุณาตั้งรหัสผ่านใหม่ของคุณเองก่อนใช้งาน</div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('auth.password')) ?>">
    <?= csrf_field() ?>
    <?= f_input('current_password', 'รหัสผ่านปัจจุบัน', null, ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
    <?= f_input('new_password', 'รหัสผ่านใหม่', null, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'hint' => 'อย่างน้อย 10 ตัวอักษร มีทั้งตัวอักษรและตัวเลข']) ?>
    <?= f_input('password_confirm', 'ยืนยันรหัสผ่านใหม่', null, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกรหัสผ่านใหม่</button></div>
  </form>
</div>
<?php if (!$forced): ?>
<div class="card narrow">
  <h2>เครื่องที่จดจำไว้</h2>
  <p class="muted">เครื่องที่ติ๊ก "จดจำเครื่องนี้" ตอนใส่รหัสทางอีเมล เข้าสู่ระบบด้วยอีเมล + รหัสผ่านได้เลย <?= (int) TRUSTED_DEVICE_DAYS ?> วัน
    · เปลี่ยนรหัสผ่านแล้ว เครื่องอื่นต้องยืนยันทางอีเมลใหม่</p>
  <p><b><?= (int) $devices ?></b> เครื่อง<?= $thisTrusted ? ' (รวมเครื่องนี้)' : '' ?></p>
  <?php if ($devices > 0): ?>
    <form method="post" action="<?= e(url('auth.forget_devices')) ?>" class="inline" data-confirm="ยกเลิกการจดจำทุกเครื่อง? ครั้งหน้าทุกเครื่องต้องใส่รหัสทางอีเมล">
      <?= csrf_field() ?><button type="submit" class="btn">ลืมทุกเครื่อง</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>
