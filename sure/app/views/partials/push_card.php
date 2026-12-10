<?php
// แจ้งเตือนบนมือถือ / คอม — app.js อ่านสถานะของเครื่องนี้แล้วแสดงปุ่มที่ใช้ได้ (ไม่มี JS = ซ่อนทั้งการ์ด)
$compact = !empty($compact);
?>
<section class="card push-card" data-push-card hidden<?= $compact ? ' data-push-compact' : '' ?>>
  <div class="push-head">
    <span class="push-ic" aria-hidden="true"><?= icon('bell') ?></span>
    <div>
      <h2>แจ้งเตือนบนมือถือ</h2>
      <p class="muted small mb-0" data-push-status>กำลังตรวจสอบเครื่องนี้…</p>
    </div>
  </div>
  <div class="push-actions">
    <button type="button" class="btn primary" data-push-on hidden>เปิดการแจ้งเตือน</button>
    <button type="button" class="btn" data-push-test-btn hidden>ทดสอบ</button>
    <button type="button" class="btn link" data-push-off hidden>ปิดบนเครื่องนี้</button>
    <?php if ($compact): ?><button type="button" class="btn link" data-push-dismiss>ไว้ทีหลัง</button><?php endif; ?>
  </div>
  <div class="push-ios" data-push-ios hidden>
    <b>iPhone / iPad</b>: กด <span class="kbd">แชร์</span> (สี่เหลี่ยมมีลูกศรขึ้น) → <b>เพิ่มไปยังหน้าจอโฮม</b> → เปิดแอป AMN SURE จากไอคอน แล้วกด <b>เปิดการแจ้งเตือน</b> (iOS 16.4 ขึ้นไป)
  </div>
  <p class="hint mb-0">หลุดจากระบบเพราะไม่ได้ใช้งาน ยังได้รับแจ้งเตือนตามปกติ · กดแจ้งเตือนแล้วเข้าสู่ระบบ ระบบพาไปหน้านั้นให้</p>
</section>
