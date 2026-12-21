<?php
// งานประจำวัน (ตั้งใน cPanel › Cron Jobs วันละครั้ง เช่น 07:30) — รันจาก command line เท่านั้น
//   /usr/local/bin/php /home/<บัญชี>/public_html/crmsure.amnsure.co.th/cron.php
// - เตือนงานที่ครบกำหนดพรุ่งนี้ / วันนี้ (วันที่ต้องทำ) และงานที่เลยกำหนด (ครั้งเดียวต่องานต่อคน · คนที่กดเสร็จแล้วไม่เตือน)
// - เตือนทุกคน 1 วันก่อนวันหยุดบริษัท
// (2.8: ไม่ได้ตั้ง Cron Job ระบบก็ทำงานนี้เองเมื่อมีคนเปิดระบบครั้งแรกของวันหลัง 07:00 — ตั้ง Cron Job ไว้จะแจ้งตรงเวลากว่า)
// - เตือนช่างที่มีนัดตรวจเครื่องพรุ่งนี้
// - ล้างแจ้งเตือนที่อ่านแล้วเก่ากว่า 180 วัน

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/app/bootstrap.php';
if (!app_installed()) {
    fwrite(STDERR, "ยังไม่ได้ติดตั้งระบบ\n");
    exit(1);
}
schema_upgrade();
$summary = cron_daily();
echo date('Y-m-d H:i') . ' ' . json_encode($summary, JSON_UNESCAPED_UNICODE) . "\n";
