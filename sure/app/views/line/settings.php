<div class="page-head"><div><h1>ตั้งค่า LINE</h1><div class="sub">แจ้งเตือนพนักงานผ่าน LINE Official Account ของบริษัท · GM เท่านั้น</div></div></div>
<div class="grid-4 kpis">
  <div class="stat"><div class="l">สถานะ</div><div class="n"><?= line_configured() ? 'เปิดใช้งาน' : 'ปิดอยู่' ?></div></div>
  <div class="stat"><div class="l">พนักงานที่เชื่อม LINE แล้ว</div><div class="n"><?= (int) $linked ?> / <?= (int) $users ?></div></div>
  <div class="stat"><div class="l">ข้อความที่ส่งเดือนนี้</div><div class="n"><?= (int) $sent ?></div><div class="s">นับรวมกับโควตาข้อความของ OA</div></div>
  <div class="stat<?= $failed ? ' alert' : '' ?>"><div class="l">ส่งไม่สำเร็จเดือนนี้</div><div class="n"><?= (int) $failed ?></div><div class="s">ดูสาเหตุใน storage/logs</div></div>
</div>
<div class="grid-2">
<form method="post" action="<?= e(url('line.save')) ?>" class="card"><?= csrf_field() ?>
  <h2>Messaging API</h2>
  <?= f_input('channel_secret', 'Channel secret', null, ['placeholder' => setting('line_channel_secret') ? '•••••••• (ตั้งไว้แล้ว — ว่าง = ใช้ค่าเดิม)' : 'จาก LINE Developers › Basic settings', 'autocomplete' => 'off']) ?>
  <?= f_input('channel_token', 'Channel access token (long-lived)', null, ['placeholder' => setting('line_channel_token') ? '•••••••• (ตั้งไว้แล้ว — ว่าง = ใช้ค่าเดิม)' : 'จาก LINE Developers › Messaging API', 'autocomplete' => 'off']) ?>
  <?= f_input('oa_id', 'Basic ID ของ OA', setting('line_oa_id'), ['placeholder' => '@amnsure', 'hint' => 'ใช้ทำลิงก์เพิ่มเพื่อนให้พนักงาน']) ?>
  <?= f_checkbox('enabled', 'เปิดส่งแจ้งเตือนทาง LINE', setting('line_enabled') === '1') ?>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึก</button></div>
</form>
<div class="card">
  <h2>วิธีตั้งค่า</h2>
  <ol class="steps-list">
    <li>เปิด <b>LINE Official Account Manager</b> › ตั้งค่า › Messaging API › กด "ใช้ Messaging API" (เลือก Provider ของบริษัท)</li>
    <li>เปิด <b>LINE Developers Console</b> › Channel ของ OA › คัดลอก <b>Channel secret</b> (แท็บ Basic settings) และกด Issue <b>Channel access token (long-lived)</b> (แท็บ Messaging API) มาใส่ด้านซ้าย</li>
    <li>แท็บ Messaging API › <b>Webhook URL</b> ใส่ <code class="copy"><?= e($webhook) ?></code> แล้วกด Verify และเปิด <b>Use webhook</b></li>
    <li>LINE OA Manager › ตั้งค่าการตอบกลับ: เปิด <b>Webhook</b> และเปิด <b>แชท</b> ไว้ตามเดิมได้ — ระบบตอบเฉพาะข้อความรหัส SURE-xxxxxx เท่านั้น ข้อความลูกค้าไม่ถูกแตะ</li>
    <li>ติ๊ก "เปิดส่งแจ้งเตือนทาง LINE" → บันทึก → ให้พนักงานแต่ละคนเชื่อม LINE ที่หน้า "ข้อมูลของฉัน & LINE"</li>
  </ol>
  <p class="hint">ข้อความแจ้งเตือนถึงพนักงานนับรวมในโควตาข้อความรายเดือนของ OA (ใช้ร่วมกับการบรอดแคสต์ถึงลูกค้า) — ตรวจแพ็กเกจที่ใช้อยู่ใน LINE OA Manager</p>
  <?= post_button('line.test', [], 'ส่งข้อความทดสอบเข้า LINE ของฉัน', ['class' => 'sm']) ?>
</div>
</div>
