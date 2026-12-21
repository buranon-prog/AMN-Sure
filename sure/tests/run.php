<?php
// Automated tests ระดับ service: เกณฑ์ตรวจรับสเปกหัวข้อ 12 ข้อ 1–8 + สิทธิ์ (ข้อ 9 ส่วนที่ทดสอบได้โดยไม่ผ่านเว็บ)
// วิธีรัน:  php tests/run.php   (ต้องมีฐานข้อมูลทดสอบว่าง ๆ — ดู tests/config.test.sample.php)
// ตารางทั้งหมดในฐานข้อมูลทดสอบจะถูกลบและสร้างใหม่ทุกครั้ง · ใช้ข้อมูลตัวอย่างหัวข้อ 11 · "วันนี้" = 21/10/2026

define('TESTING', true);
define('STORAGE_DIR', sys_get_temp_dir() . '/sure-test-storage');
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../tools/demo_data.php';
require __DIR__ . '/../app/controllers/dashboard.php';
require __DIR__ . '/../app/controllers/profit.php';
require __DIR__ . '/mailbox.php';
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    if ($severity & (E_DEPRECATED | E_USER_DEPRECATED)) return true;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$cfgFile = __DIR__ . '/config.test.php';
if (!is_file($cfgFile)) {
    fwrite(STDERR, "สร้างไฟล์ tests/config.test.php ก่อน (คัดลอกจาก tests/config.test.sample.php)\n");
    exit(2);
}
$GLOBALS['APP_CONFIG'] = require $cfgFile;
// อีเมลในการทดสอบเขียนเป็นไฟล์ (ไม่ส่งออกจริง)
$MAILDIR = sys_get_temp_dir() . '/sure-test-mail-' . getmypid();
@mkdir($MAILDIR, 0777, true);
$GLOBALS['APP_CONFIG']['mail'] = ['transport' => 'file', 'dir' => $MAILDIR, 'from' => 'noreply@example.test', 'from_name' => 'AMN SURE'];
$GLOBALS['APP_CONFIG']['base_url'] = 'https://sure.example.test/';
$GLOBALS['APP_CONFIG']['app_key'] = 'test-app-key';
$_SESSION = [];
$pdo = db_connect(config('db'));
db_set($pdo);
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) $pdo->exec('DROP TABLE `' . $tbl . '`');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
install_schema($pdo);
seed_base_data();
$GLOBALS['SURE_TODAY'] = '2026-10-21';

// ---------------------------------------------------------------- mini test framework
$GLOBALS['__TESTS'] = ['pass' => 0, 'fail' => 0];

function ok($cond, string $msg): void
{
    if ($cond) { $GLOBALS['__TESTS']['pass']++; return; }
    $GLOBALS['__TESTS']['fail']++;
    echo "  ✗ $msg\n";
}

function eq($actual, $expected, string $msg): void
{
    if (is_float($actual) || is_float($expected)) $same = $actual !== null && $expected !== null && abs((float) $actual - (float) $expected) < 0.005;
    else $same = $actual === $expected;
    ok($same, $msg . ' (ได้ ' . var_export($actual, true) . ' ต้องการ ' . var_export($expected, true) . ')');
}

/** ต้องโยน exception ชนิดนี้ (และข้อความมีคำนี้ ถ้าระบุ) */
function throws(callable $fn, string $class, string $msg, ?string $contains = null): void
{
    try {
        $fn();
        ok(false, $msg . ' — ควรถูกปฏิเสธแต่ผ่าน');
    } catch (Throwable $e) {
        $good = $e instanceof $class && ($contains === null || mb_strpos($e->getMessage(), $contains) !== false);
        ok($good, $msg . ($good ? '' : ' — ได้ ' . get_class($e) . ': ' . $e->getMessage()));
        if (db()->inTransaction()) db()->rollBack();
        $GLOBALS['__TX_DEPTH'] = 0;
    }
}

function section(string $name): void
{
    echo "\n▶ $name\n";
}

function as_user(?string $id): void
{
    act_as($id);
    ds_reset();
}

// ---------------------------------------------------------------- users + demo data
$manager = create_user_raw('manager', 'manager@example.test', 'Manager', 'Passw0rd123', ROLE_MANAGER, true, true, false);
$staff = create_user_raw('staff', null, 'พนักงาน แก้ไขได้', 'Passw0rd123', ROLE_EMPLOYEE, true, true, false);
$viewer = create_user_raw('viewer', null, 'พนักงาน ดูอย่างเดียว', 'Passw0rd123', ROLE_EMPLOYEE, true, false, false);
$noperm = create_user_raw('noperm', null, 'พนักงาน ไม่มีสิทธิ์', 'Passw0rd123', ROLE_EMPLOYEE, false, false, false);
demo_seed($manager);
as_user($manager);

$base = [
    'C' => ['since' => '2026-10-21', 'name' => 'ลูกค้าทดสอบ', 'ctype' => 'คลินิกความงาม', 'contact' => 'คุณทดสอบ', 'prov' => 'ขอนแก่น', 'phone' => '080-000-0000'],
    'B' => ['cust' => 'SURE001', 'bname' => 'สาขาทดสอบ', 'since' => '2026-10-21', 'addr' => '1 ถ.ทดสอบ', 'prov' => 'กรุงเทพมหานคร'],
    'A' => ['date' => '2026-10-21', 'cust' => 'SURE001', 'topic' => 'สนใจซื้อเครื่อง', 'result' => SURE_FU_OPEN, 'by' => 'Sales Executive 1'],
    'D' => ['regdate' => '2026-10-21', 'cat' => 'Laser', 'brand' => 'Brand T', 'model' => 'T-1', 'serial' => 'TEST-SERIAL-1', 'acq' => 'ซื้อขาด'],
    'S' => ['date' => '2026-10-21', 'status' => 'ทำสัญญาแล้ว', 'dev' => 'SURE26007', 'cust' => 'SURE001', 'branch' => 'SURE001-01', 'channel' => 'SURE ขายตรง', 'sales' => 'Sales Executive 1', 'price' => '1,000,000'],
    'P' => ['date' => '2026-10-21', 'so' => 'SO26005', 'type' => 'ชำระงวด', 'method' => 'โอนเงิน', 'amount' => '1000', 'by' => 'Finance & Accounting 1'],
    'V' => ['date' => '2026-10-21', 'dev' => 'SURE26001', 'type' => 'ซ่อม', 'eng' => 'Service Engineer 1', 'jstatus' => 'รับเรื่อง'],
];

// ---------------------------------------------------------------- ข้อ 1 หน้าสรุป
section('ข้อ 1 — หน้าสรุป (ปีที่สรุป 2026)');
$dash = dashboard_data(ds(true), 2026, sure_today());
$k = $dash['k'];
eq($k['sold'], 5, 'ขายได้ 5 เครื่อง');
eq($k['sales'], 2790000.0, 'ยอดขาย ก่อน VAT 2,790,000');
eq($k['gp'], 870000.0, 'กำไรขั้นต้น 870,000');
eq(pct($k['gpp']), '31.2%', 'GP 31.2%');
eq($k['outstanding'], 1062200.0, 'ยอดค้างชำระรวม 1,062,200');
eq($k['stock_value'], 1445000.0, 'มูลค่าสต็อกตามต้นทุน 1,445,000');
eq($k['customers'], 8, 'ลูกค้าทั้งหมด 8');
eq($k['devices'], 8, 'เครื่องในระบบ 8');
eq($k['ready'], 1, 'เครื่องพร้อมขาย 1');
eq($k['waiting'], 1, 'ขายแล้ว – รอส่งมอบ 1');
eq($k['new_customers'], 8, 'ลูกค้าใหม่ปี 2026 = 8');
eq($k['received_month'], 500000.0, 'รับเงินเดือนนี้ (ต.ค. 2026) 500,000');
eq($k['svc_open'], 3, 'งานบริการค้าง 3 (SV26005, SV26006, SV26008)');
eq($k['fu_due'], 3, 'นัดติดตาม เลยกำหนด / วันนี้ = 3');
eq($k['expiring'], 1, 'ประกัน / MA ใกล้หมด ≤30 วัน = 1 (SURE26004)');
eq($k['leads'], 3, 'ลูกค้ามุ่งหวัง (Lead) 3 (SURE004, SURE006, SURE007)');
eq(array_sum($dash['byStatus']), 8, 'เครื่องตามสถานะ รวม 8');
eq($dash['byStatus']['ส่งมอบแล้ว'], 4, 'ส่งมอบแล้ว 4');
eq(array_sum($dash['byRegion']), 8, 'ลูกค้าตามภาค รวม 8');
eq($dash['byRegion']['กรุงเทพฯ และปริมณฑล'], 3, 'กรุงเทพฯ และปริมณฑล 3');
eq($dash['monthly'][9]['count'], 3, 'ก.ย. ขาย 3 เครื่อง');
eq($dash['monthly'][10]['received'], 500000.0, 'ต.ค. รับเงิน 500,000');
eq($dash['bySales']['Sales Executive 1']['sales'], 1690000.0, 'Sales Executive 1 ยอดขาย 1,690,000');
$dash2025 = dashboard_data(ds(true), 2025, sure_today());
eq($dash2025['k']['sold'], 0, 'ปี 2025 ขายได้ 0');

// ---------------------------------------------------------------- ข้อ 2 กำไรรายการขาย
section('ข้อ 2 — กำไรรายการขาย');
$pt = profit_totals(array_values(ds(true)['S']));
eq($pt['sales'], 2790000.0, 'ยอดขายรวม 2,790,000');
eq($pt['cost'], 1920000.0, 'ต้นทุนรวม 1,920,000');
eq($pt['gp'], 870000.0, 'กำไรรวม 870,000');
eq($pt['count'], 5, 'ไม่นับ SO26004 (ยกเลิก)');
eq(ds(true)['S']['SO26004']['gp'], null, 'SO26004 ไม่คิดกำไร');

// ---------------------------------------------------------------- ข้อ 3 การขาย
section('ข้อ 3 — การขาย');
$S = ds(true)['S'];
eq($S['SO26001']['paid'], 770400.0, 'SO26001 รับชำระแล้ว 770,400');
eq($S['SO26001']['paystatus'], 'ชำระครบ', 'SO26001 ชำระครบ');
eq($S['SO26001']['vat'], 50400.0, 'SO26001 VAT 50,400');
eq($S['SO26001']['total'], 770400.0, 'SO26001 ยอดรวม VAT 770,400');
eq($S['SO26001']['deposit'], 100000.0, 'SO26001 เงินมัดจำ 100,000');
eq($S['SO26001']['lastpay'], '2026-09-15', 'SO26001 รับเงินล่าสุด 15/09/2026');
eq($S['SO26005']['outstanding'], 816500.0, 'SO26005 ยอดคงค้าง 816,500');
eq($S['SO26005']['paystatus'], 'ชำระบางส่วน', 'SO26005 ชำระบางส่วน');
eq($S['SO26006']['outstanding'], 245700.0, 'SO26006 ยอดคงค้าง 245,700');
eq($S['SO26004']['outstanding'], 0.0, 'SO26004 ยอดคงค้าง 0');
eq($S['SO26004']['paystatus'], '–', 'SO26004 สถานะชำระ "–"');
eq($S['SO26004']['wstatus'], '–', 'SO26004 สถานะประกัน "–"');
eq($S['SO26005']['wstatus'], 'รอส่งมอบ', 'SO26005 รอส่งมอบ');
eq($S['SO26003']['wstatus'], 'ใกล้หมด (≤30 วัน)', 'SO26003 ประกันใกล้หมด (หมด 04/11/2026)');
eq($S['SO26002']['wstatus'], 'หมดประกัน', 'SO26002 หมดประกัน');
eq($S['SO26001']['wstatus'], 'ในประกัน', 'SO26001 ในประกัน');
eq($S['SO26005']['prov'], 'เชียงใหม่', 'จังหวัดที่ส่ง = จังหวัดสาขา');
eq($S['SO26005']['site'], '123 ถ.ห้วยแก้ว อาคาร B ชั้น 3 สุเทพ เมืองเชียงใหม่ เชียงใหม่ 50200', 'สถานที่ส่ง = ที่อยู่เต็มของสาขา');
eq($S['SO26001']['devname'], 'Brand A HF-300', 'ยี่ห้อ / รุ่น');
eq(ds(true)['P']['RC26-0008']['balance'], 816500.0, 'รับชำระเงิน: ยอดคงค้างของการขาย SO26005');
eq(ds(true)['P']['RC26-0007']['cust'], 'SURE004', 'รับชำระเงิน: รหัสลูกค้าจากการขาย');

// ---------------------------------------------------------------- ข้อ 4 เครื่อง
section('ข้อ 4 — เครื่อง');
$D = ds(true)['D'];
eq($D['SURE26001']['status'], 'ส่งมอบแล้ว', 'SURE26001 ส่งมอบแล้ว');
eq($D['SURE26001']['buyername'], 'คลินิกผิวสวย สุขุมวิท', 'SURE26001 ผู้ซื้อ คลินิกผิวสวย สุขุมวิท');
eq($D['SURE26001']['branch'], 'SURE001-01', 'SURE26001 สาขาที่ติดตั้ง SURE001-01');
eq(d($D['SURE26001']['wend']), '14/03/2027', 'SURE26001 วันหมดประกัน 14/03/2027');
eq($D['SURE26002']['status'], 'ขายแล้ว – รอส่งมอบ', 'SURE26002 ขายแล้ว – รอส่งมอบ');
eq($D['SURE26006']['soid'], 'SO26006', 'SURE26006 การขายล่าสุด = SO26006 (ไม่ใช่ SO26004)');
eq($D['SURE26005']['cover'], 'อยู่ใน MA', 'SURE26005 อยู่ใน MA');
eq(d($D['SURE26005']['maend']), '30/09/2027', 'SURE26005 MA ถึง 30/09/2027');
eq($D['SURE26003']['status'], 'กำลังซ่อม / Refurbish', 'เครื่องไม่มีการขาย → ใช้สถานะสต็อก');
eq($D['SURE26003']['cover'], '–', 'ยังไม่ส่งมอบ → ความคุ้มครอง "–"');
eq($D['SURE26004']['cover'], 'ประกันใกล้หมด', 'SURE26004 ประกันใกล้หมด');
eq($D['SURE26001']['nsvc'], 2, 'SURE26001 งานบริการ 2 ครั้ง');
eq($D['SURE26001']['lastsvc'], '2026-10-10', 'SURE26001 บริการล่าสุด 10/10/2026');
eq($D['SURE26001']['sellername'], 'ลลิน เลเซอร์คลินิก ชลบุรี', 'ชื่อผู้ขาย / เจ้าของเดิม');
eq($D['SURE26001']['gp'], 240000.0, 'SURE26001 กำไรขั้นต้น (Manager)');

// ---------------------------------------------------------------- ข้อ 5 ค้นหาลูกค้า
section('ข้อ 5 — ค้นหาลูกค้า SURE001');
$g = customer_summary('SURE001');
eq($g['rel'], 'ซื้อและขายเครื่อง', 'ซื้อและขายเครื่อง');
eq($g['nbranch'], 2, '2 สาขา');
eq(next_code('B', 'SURE001'), 'SURE001-03', 'รหัสสาขาถัดไป SURE001-03');
eq($g['nbuy'], 2, 'เครื่องที่ซื้อ 2');
eq($g['amt'], 1180000.0, 'ยอดซื้อรวม 1,180,000');
eq($g['due'], 0.0, 'ยอดค้างชำระ 0');
eq($g['nsell'], 1, 'เครื่องที่ขายให้ SURE 1');
eq($g['lastct'], '2026-10-12', 'ติดต่อล่าสุด 12/10/2026');
eq($g['nextfu'], '2026-10-20', 'นัดติดตามถัดไป 20/10/2026');
eq(customer_summary('SURE004')['rel'], 'ผู้สนใจ / Lead', 'SURE004 (ยกเลิกการซื้อ) = ผู้สนใจ / Lead');
eq(customer_summary('SURE003')['rel'], 'ผู้ขายเครื่องให้ SURE', 'SURE003 = ผู้ขายเครื่องให้ SURE');
eq(customer_summary('SURE002')['rel'], 'ผู้ซื้อ', 'SURE002 = ผู้ซื้อ');

// ---------------------------------------------------------------- ข้อ 6 บริการ
section('ข้อ 6 — บริการ');
$V = ds(true)['V'];
eq($V['SV26005']['cover'], 'เครื่องในสต็อก SURE', 'SV26005 เครื่องในสต็อก SURE');
eq($V['SV26004']['cover'], 'อยู่ใน MA', 'SV26004 อยู่ใน MA');
eq($V['SV26001']['cover'], 'ในประกัน', 'SV26001 ในประกัน (แจ้งก่อนหมดประกัน)');
eq($V['SV26006']['owner'], 'SURE001', 'SV26006 เจ้าของเครื่อง = ผู้ซื้อการขายล่าสุด');
eq($V['SV26006']['branchname'], 'สาขาสุขุมวิท 39 (สำนักงานใหญ่)', 'SV26006 สาขาที่ตั้งเครื่อง');
eq($V['SV26004']['days'], 0, 'SV26004 ใช้เวลาปิดงาน 0 วัน');
eq($V['SV26005']['days'], null, 'งานที่ยังไม่ปิด → ไม่มีจำนวนวัน');

// ---------------------------------------------------------------- ข้อ 7 ต้นทุนเครื่อง
section('ข้อ 7 — ต้นทุนเครื่อง');
$T = ds(true)['T'];
eq($T['SURE26001']['totalcost'], 480000.0, 'SURE26001 ต้นทุนรวม 480,000');
eq(pct($T['SURE26001']['listgp']), '36.0%', 'SURE26001 GP % ตามราคาตั้งขาย 36.0%');
eq($T['SURE26001']['gp'], 240000.0, 'SURE26001 กำไร 240,000');
eq(pct($T['SURE26001']['gpp']), '33.3%', 'SURE26001 GP % 33.3%');
eq($T['SURE26001']['seller'], 'ลลิน เลเซอร์คลินิก ชลบุรี', 'รับเครื่องจาก (ชื่อ)');
eq(count(array_diff_key(ds(true)['D'], ds(true)['T'])), 0, 'ยังไม่ใส่ต้นทุน 0 เครื่อง');
rec_delete('T', 'SURE26008');
eq(count(array_diff_key(ds(true)['D'], ds(true)['T'])), 1, 'ลบแถว SURE26008 → ยังไม่ใส่ต้นทุน 1');
eq(dashboard_data(ds(true), 2026, sure_today())['k']['stock_value'], 1025000.0, 'มูลค่าสต็อกเหลือ 1,025,000');
rec_save('T', null, ['dev' => 'SURE26008', 'cost' => '420000', 'refurb' => '0', 'other' => '0', 'note' => 'ราคารับซื้อเบื้องต้น รอผลตรวจ']);
eq(dashboard_data(ds(true), 2026, sure_today())['k']['stock_value'], 1445000.0, 'ใส่ต้นทุนกลับ → 1,445,000');

// ---------------------------------------------------------------- ข้อ 8 การปฏิเสธ
section('ข้อ 8 — การปฏิเสธ');
throws(function () use ($base) { rec_save('S', null, ['id' => next_code('S'), 'cust' => 'SURE001', 'branch' => 'SURE002-01'] + $base['S']); },
    AppError::class, 'การขายใช้สาขา SURE002-01 กับลูกค้า SURE001 → ถูกปฏิเสธ', '⚠ สาขานี้ไม่ใช่ของลูกค้านี้');
throws(function () use ($base) { rec_save('C', null, ['id' => 'SURE01'] + $base['C']); }, AppError::class, 'รหัสลูกค้า "SURE01" → ถูกปฏิเสธ', 'SURE + เลข 3 หลัก');
foreach (['SURE0001', 'SUR001', 'SURE00A', 'XURE001'] as $bad) {
    throws(function () use ($base, $bad) { rec_save('C', null, ['id' => $bad] + $base['C']); }, AppError::class, "รหัสลูกค้า \"$bad\" → ถูกปฏิเสธ");
}
throws(function () use ($base) { rec_save('C', null, ['id' => 'SURE001'] + $base['C']); }, AppError::class, 'รหัสลูกค้าซ้ำ → ถูกปฏิเสธ', 'ห้ามซ้ำ');
throws(function () use ($base) { rec_save('B', null, ['id' => 'SURE001-01'] + $base['B']); }, AppError::class, 'รหัสสาขาซ้ำ → ถูกปฏิเสธ', 'ห้ามซ้ำ');
throws(function () use ($base) { rec_save('D', null, ['id' => 'SURE26001', 'serial' => 'NEW-SN'] + $base['D']); }, AppError::class, 'รหัสเครื่องซ้ำ → ถูกปฏิเสธ', 'ห้ามซ้ำ');
throws(function () use ($base) { rec_save('S', null, ['id' => 'SO26001', 'dev' => 'SURE26007'] + $base['S']); }, AppError::class, 'เลขที่การขายซ้ำ → ถูกปฏิเสธ', 'ห้ามซ้ำ');
throws(function () use ($base) { rec_save('V', null, ['id' => 'SV26001'] + $base['V']); }, AppError::class, 'เลขที่งานบริการซ้ำ → ถูกปฏิเสธ', 'ห้ามซ้ำ');
throws(function () use ($base) { rec_save('P', null, ['receipt' => 'RC26-0001'] + $base['P']); }, AppError::class, 'เลขที่ใบเสร็จซ้ำ → ถูกปฏิเสธ', 'ห้ามซ้ำ');
throws(function () { rec_save('T', null, ['dev' => 'SURE26001', 'cost' => '1']); }, AppError::class, 'ต้นทุนเครื่องซ้ำ → ถูกปฏิเสธ', '1 เครื่อง = 1 แถว');
throws(function () use ($base) { rec_save('D', null, ['id' => next_code('D'), 'serial' => 'HF300-21A045'] + $base['D']); }, AppError::class, 'Serial ซ้ำ → ถูกปฏิเสธ', 'Serial Number นี้มีอยู่แล้ว');
throws(function () use ($base) { rec_save('D', null, ['id' => next_code('D'), 'serial' => 'hf300-21a045'] + $base['D']); }, AppError::class, 'Serial ซ้ำ (ตัวพิมพ์เล็ก) → ถูกปฏิเสธ', 'Serial Number นี้มีอยู่แล้ว');
throws(function () use ($base) { rec_save('S', null, ['id' => next_code('S'), 'dev' => 'SURE26001'] + $base['S']); }, AppError::class,
    'ขายเครื่องที่มีการขายไม่ยกเลิกอยู่แล้ว → ถูกปฏิเสธ', 'เครื่องนี้มีการขายที่ยังไม่ยกเลิกอยู่แล้ว');
throws(function () use ($base) { rec_save('S', null, ['id' => next_code('S'), 'dev' => 'SURE26006'] + $base['S']); }, AppError::class,
    'SURE26006 (SO26004 ยกเลิก แต่ SO26006 ยังอยู่) → ถูกปฏิเสธ', 'เครื่องนี้มีการขายที่ยังไม่ยกเลิกอยู่แล้ว');
throws(function () { rec_save('S', 'SO26004', ['status' => 'ทำสัญญาแล้ว'] + rec_find('S', 'SO26004')); }, AppError::class,
    'เปลี่ยน SO26004 กลับเป็นไม่ยกเลิก ขณะที่ SO26006 ยังอยู่ → ถูกปฏิเสธ', 'เครื่องนี้มีการขายที่ยังไม่ยกเลิกอยู่แล้ว');
foreach (['1999-12-31', '2100-01-01', '2026-02-30', '21/10/2026', 'abc'] as $bad) {
    throws(function () use ($base, $bad) { rec_save('C', null, ['id' => next_code('C'), 'since' => $bad] + $base['C']); }, AppError::class, "วันที่ \"$bad\" → ถูกปฏิเสธ");
}
throws(function () use ($base) { rec_save('S', 'SO26005', ['deliv' => '2100-01-01'] + rec_find('S', 'SO26005')); }, AppError::class, 'วันส่งมอบ 2100 → ถูกปฏิเสธ', '01/01/2000 ถึง 31/12/2099');
throws(function () use ($base) { rec_save('B', null, ['id' => 'SURE002-05'] + $base['B']); }, AppError::class, 'รหัสสาขา 7 ตัวแรกไม่ตรงลูกค้า → ถูกปฏิเสธ', '⚠ รหัสสาขาไม่ตรงกับรหัสลูกค้า');
throws(function () use ($base) { rec_save('A', null, ['branch' => 'SURE002-01'] + $base['A']); }, AppError::class, 'ติดตามลูกค้า: สาขาไม่ใช่ของลูกค้า → ถูกปฏิเสธ', '⚠ สาขานี้ไม่ใช่ของลูกค้านี้');
throws(function () use ($base) { rec_save('S', null, ['id' => next_code('S'), 'price' => '-1'] + $base['S']); }, AppError::class, 'ราคาติดลบ → ถูกปฏิเสธ', '≥ 0');
throws(function () use ($base) { rec_save('A', null, ['budget' => '-5'] + $base['A']); }, AppError::class, 'งบประมาณติดลบ → ถูกปฏิเสธ', '≥ 0');
throws(function () use ($base) { rec_save('S', null, ['id' => next_code('S'), 'wmonths' => '-1'] + $base['S']); }, AppError::class, 'ระยะประกันติดลบ → ถูกปฏิเสธ');
throws(function () use ($base) { rec_save('C', null, ['id' => next_code('C'), 'taxid' => '010556600010'] + $base['C']); }, AppError::class, 'เลขผู้เสียภาษี 12 หลัก → ถูกปฏิเสธ', '13 ตัว');
throws(function () use ($base) { rec_save('C', null, ['id' => next_code('C'), 'ctype' => 'ประเภทมั่ว'] + $base['C']); }, AppError::class, 'ค่าไม่อยู่ในรายการตัวเลือก → ถูกปฏิเสธ', 'ไม่อยู่ในรายการตัวเลือก');
throws(function () use ($base) { rec_save('C', null, ['id' => next_code('C'), 'prov' => 'ไม่มีจังหวัดนี้'] + $base['C']); }, AppError::class, 'จังหวัดนอก 77 จังหวัด → ถูกปฏิเสธ', 'ไม่อยู่ในรายการตัวเลือก');
throws(function () use ($base) { rec_save('S', null, ['id' => next_code('S'), 'dev' => 'SURE99999'] + $base['S']); }, AppError::class, 'FK รหัสเครื่องที่ไม่มีอยู่ → ถูกปฏิเสธ', 'ไม่พบ');
throws(function () use ($base) { $in = $base['C']; unset($in['name'], $in['phone']); rec_save('C', null, ['id' => next_code('C')] + $in); }, AppError::class, 'ไม่กรอกช่องบังคับ → ถูกปฏิเสธ', 'กรุณากรอก');
throws(function () { rec_save('T', null, ['dev' => 'SURE99999', 'cost' => '1']); }, AppError::class, 'ต้นทุน: รหัสเครื่องที่ไม่มี → ถูกปฏิเสธ', 'ไม่พบรหัสเครื่อง');

section('รับได้ (ค่าขอบ)');
$c = rec_save('C', null, ['id' => next_code('C'), 'since' => '2000-01-01', 'taxid' => '0105566000999'] + $base['C']);
eq($c, 'SURE009', 'บันทึกลูกค้าใหม่ได้ (รหัสถัดไป SURE009, วันที่ 01/01/2000)');
eq(rec_save('C', null, ['id' => 'sure010', 'since' => '2099-12-31'] + $base['C']), 'SURE010', 'พิมพ์รหัสตัวเล็ก → เก็บเป็นตัวใหญ่, วันที่ 31/12/2099 ได้');
eq(next_code('B', 'SURE009'), 'SURE009-01', 'สาขาแรกของลูกค้าใหม่ = -01');
eq(rec_save('B', null, ['id' => 'SURE009-01', 'cust' => 'SURE009'] + $base['B']), 'SURE009-01', 'เพิ่มสาขาแรก');
$pid = rec_save('P', null, ['receipt' => 'RF26-0001', 'type' => 'คืนเงิน (ใส่ยอดติดลบ)', 'amount' => '-1,000.50'] + $base['P']);
eq(ds(true)['P'][$pid]['amount'], -1000.5, 'รับชำระเงินยอดติดลบได้ (คืนเงิน)');
rec_delete('P', $pid);
$aid = rec_save('A', null, $base['A']);
ok(ctype_digit($aid), 'ติดตามลูกค้า: id อัตโนมัติ');
$ns = rec_save('S', null, ['id' => next_code('S')] + $base['S']);
eq($ns, 'SO26007', 'ขาย SURE26007 ได้ (เลขที่ SO26007)');
eq(ds(true)['D']['SURE26007']['status'], 'ขายแล้ว – รอส่งมอบ', 'บันทึกการขายแล้ว เครื่องเปลี่ยนสถานะเอง');
rec_save('S', $ns, ['status' => SURE_CANCELLED] + rec_find('S', $ns));
eq(ds(true)['D']['SURE26007']['status'], 'พร้อมขาย', 'ยกเลิกการขาย → เครื่องกลับไปใช้สถานะสต็อก');
$ns2 = rec_save('S', null, ['id' => next_code('S')] + $base['S']);
eq($ns2, 'SO26008', 'ขายใหม่ได้หลังยกเลิก');
eq(ds(true)['D']['SURE26007']['soid'], 'SO26008', 'การขายล่าสุด = รายการที่บันทึกล่าสุดที่ไม่ยกเลิก');
rec_save('S', $ns2, ['id' => 'SO99999', 'price' => '900000'] + rec_find('S', $ns2));
ok(rec_find('S', $ns2) !== null && rec_find('S', 'SO99999') === null, 'แก้ไขแล้วรหัสหลักไม่เปลี่ยน (ห้ามแก้หลังบันทึก)');
eq(rec_find('S', $ns2)['price'], 900000.0, 'แก้ราคาได้');
$keep = rec_find('C', 'SURE001');
rec_save('C', 'SURE001', ['region' => 'ภาคใต้', 'rel' => 'แก้เอง'] + $keep);
eq(ds(true)['C']['SURE001']['region'], 'กรุงเทพฯ และปริมณฑล', 'ฟิลด์อัตโนมัติไม่รับค่าจากผู้ใช้');

section('รหัสถัดไป');
eq(next_code('C'), 'SURE011', 'ลูกค้า = max+1');
eq(next_code('D'), 'SURE26009', 'เครื่อง = max+1 ของปีปัจจุบัน');
eq(next_code('V'), 'SV26009', 'บริการ = max+1 ของปีปัจจุบัน');
$GLOBALS['SURE_TODAY'] = '2027-01-05';
eq(next_code('D'), 'SURE27001', 'ขึ้นปีใหม่ → เครื่องเริ่ม 001');
eq(next_code('S'), 'SO27001', 'ขึ้นปีใหม่ → SO เริ่ม 001');
eq(next_code('C'), 'SURE011', 'ลูกค้าไม่เริ่มใหม่ทุกปี');
$GLOBALS['SURE_TODAY'] = '2026-10-21';

section('EDATE / ประกัน');
eq(edate('2026-01-31', 1), '2026-02-28', 'EDATE 31/01 + 1 เดือน = 28/02');
eq(edate('2024-02-29', 12), '2025-02-28', 'EDATE 29/02/2024 + 12 เดือน = 28/02/2025');
eq(edate('2026-09-15', 6), '2027-03-15', 'EDATE 15/09/2026 + 6');
eq(edate('2026-11-30', 3), '2027-02-28', 'EDATE ข้ามปี');
eq(followup_due(['result' => SURE_FU_OPEN, 'nextdate' => '2026-10-21'], '2026-10-21'), 'วันนี้', 'ครบกำหนดติดตาม: วันนี้');
eq(followup_due(['result' => SURE_FU_OPEN, 'nextdate' => '2026-10-20'], '2026-10-21'), 'เลยกำหนด', 'ครบกำหนดติดตาม: เลยกำหนด');
eq(followup_due(['result' => SURE_FU_OPEN, 'nextdate' => '2026-10-28'], '2026-10-21'), 'ภายใน 7 วัน', 'ครบกำหนดติดตาม: ภายใน 7 วัน');
eq(followup_due(['result' => SURE_FU_OPEN, 'nextdate' => '2026-10-29'], '2026-10-21'), null, 'ครบกำหนดติดตาม: เกิน 7 วัน → ว่าง');
eq(followup_due(['result' => 'ปิด – สำเร็จ', 'nextdate' => '2026-10-20'], '2026-10-21'), null, 'ปิดแล้ว → ว่าง');
eq(coverage_status('2026-10-21', '2026-11-20', null), 'ประกันใกล้หมด', 'ประกันเหลือ 30 วัน = ใกล้หมด');
eq(coverage_status('2026-10-21', '2026-11-21', null), 'ในประกัน', 'ประกันเหลือ 31 วัน = ในประกัน');
eq(coverage_status('2026-10-21', '2026-10-01', '2026-11-01'), 'MA ใกล้หมด', 'MA ใกล้หมด');
eq(coverage_status('2026-10-21', null, null), 'หมดประกัน / ไม่มี MA', 'หมดประกัน / ไม่มี MA');

section('VAT จากค่าตั้งต้น');
vat_set('10');
eq(ds(true)['S']['SO26001']['vat'], 72000.0, 'เปลี่ยน VAT เป็น 10% → คำนวณใหม่');
vat_set('7');
eq(ds(true)['S']['SO26001']['vat'], 50400.0, 'กลับเป็น 7%');
throws(function () { vat_set('abc'); }, AppError::class, 'VAT ไม่ใช่ตัวเลข → ถูกปฏิเสธ');
throws(function () { vat_set('101'); }, AppError::class, 'VAT เกิน 100 → ถูกปฏิเสธ');

section('รายการตัวเลือก — ค่าระบบลบ/เปลี่ยนชื่อไม่ได้');
$locked = 0;
foreach (option_locked() as $list => $vals) {
    foreach ($vals as $v) {
        $id = (int) val('SELECT id FROM sure_options WHERE list_key = ? AND value = ?', [$list, $v]);
        ok($id > 0 && (int) val('SELECT is_system FROM sure_options WHERE id = ?', [$id]) === 1, "ค่าระบบ $list: $v");
        throws(function () use ($id) { option_delete($id); }, AppError::class, "ลบ \"$v\" ไม่ได้", 'ลบไม่ได้');
        throws(function () use ($id) { option_update($id, 'ชื่อใหม่', 10); }, AppError::class, "เปลี่ยนชื่อ \"$v\" ไม่ได้", 'เปลี่ยนชื่อไม่ได้');
        $locked++;
    }
}
eq($locked, 10, 'ค่าระบบครบ 9 คำ (ยกเลิก อยู่ 2 รายการตัวเลือก รวม 10 แถว)');
eq((int) val('SELECT COUNT(*) FROM sure_options WHERE is_system = 1'), 10, 'ไม่มีค่าระบบอื่นนอกจากที่สเปกกำหนด');
$sid = (int) val("SELECT id FROM sure_options WHERE list_key = 'staff' AND value = 'Sales Executive 1'");
option_update($sid, 'สมชาย ขายเก่ง', 20);
ok(in_array('สมชาย ขายเก่ง', option_values('staff'), true), 'แก้ชื่อพนักงานเป็นชื่อจริงได้');
ok(rec_save('C', 'SURE001', rec_find('C', 'SURE001')) === 'SURE001', 'แถวเดิมที่ใช้ค่าเก่า ("Sales Executive 1") ยังบันทึกต่อได้');
throws(function () use ($base) { rec_save('C', null, ['id' => next_code('C'), 'sales' => 'Sales Executive 1'] + $base['C']); }, AppError::class, 'แถวใหม่ใช้ค่าที่ไม่อยู่ในรายการแล้วไม่ได้');
option_update($sid, 'Sales Executive 1', 20);
option_add('ctype', 'คลินิกทันตกรรม', null);
ok(in_array('คลินิกทันตกรรม', option_values('ctype'), true), 'เพิ่มตัวเลือกใหม่ได้');
throws(function () { option_add('ctype', 'คลินิกทันตกรรม', null); }, AppError::class, 'เพิ่มค่าซ้ำไม่ได้', 'มีอยู่ในรายการแล้ว');
option_delete((int) val("SELECT id FROM sure_options WHERE value = 'คลินิกทันตกรรม'"));
eq(count(provinces()), 77, 'จังหวัด 77 จังหวัด');
eq(count(array_unique(array_values(provinces()))), 7, '7 ภาค');

section('ลบแถว (Manager เท่านั้น)');
throws(function () { rec_delete('C', 'SURE001'); }, AppError::class, 'ลบลูกค้าที่มีข้อมูลอ้างถึง → ข้อความที่อ่านเข้าใจ', 'ลบไม่ได้ เพราะมีข้อมูลในตารางอื่นอ้างถึง');
ok(rec_find('C', 'SURE001') !== null, 'ลูกค้ายังอยู่');
rec_delete('C', 'SURE010');
ok(rec_find('C', 'SURE010') === null, 'Manager ลบลูกค้าที่ไม่มีข้อมูลอ้างถึงได้');

// ---------------------------------------------------------------- ข้อ 9 สิทธิ์ (ระดับ service)
section('ข้อ 9 — สิทธิ์ EMPLOYEE (ระดับ service)');
as_user($staff);
ok(!is_manager() && can_view_sure() && can_edit_sure(), 'staff = EMPLOYEE ดู+แก้');
$E = ds();
eq(count($E['T']), 0, 'EMPLOYEE: ไม่ได้แถวต้นทุนเครื่องเลย');
$mgrKeys = ['C' => ['rel', 'nbranch', 'nbuy', 'amt', 'last', 'due', 'nsell', 'lastct', 'nextfu'], 'D' => ['totalcost', 'gp', 'gpp'], 'S' => ['cost', 'gp', 'gpp']];
foreach ($mgrKeys as $t => $keys) {
    $leak = [];
    foreach ($E[$t] as $row) {
        foreach ($keys as $k2) if (array_key_exists($k2, $row)) $leak[$k2] = true;
    }
    ok(!$leak, "EMPLOYEE: ตาราง $t ไม่มีฟิลด์ Manager (" . implode(',', array_keys($leak)) . ')');
}
foreach (['C', 'D', 'S'] as $t) {
    $vis = array_keys(visible_fields($t));
    ok(!array_intersect($vis, $mgrKeys[$t]), "EMPLOYEE: visible_fields($t) ไม่มีฟิลด์ Manager");
}
// พิสูจน์ว่าไม่ query ตารางต้นทุนเลย: ซ่อนตารางไว้ชั่วคราว แล้วคำนวณชุดข้อมูลของพนักงาน
db()->exec('RENAME TABLE sure_costs TO sure_costs_hidden');
try {
    ds_reset();
    $E2 = ds();
    ok(count($E2['D']) === 8, 'EMPLOYEE: คำนวณข้อมูลได้ครบโดยไม่แตะตาราง sure_costs');
} catch (Throwable $e) {
    ok(false, 'EMPLOYEE: ds() แตะตาราง sure_costs — ' . $e->getMessage());
}
db()->exec('RENAME TABLE sure_costs_hidden TO sure_costs');
ds_reset();
throws(function () { require_table_view('T'); }, ForbiddenError::class, 'EMPLOYEE เปิดต้นทุนเครื่องไม่ได้');
throws(function () { rec_save('T', 'SURE26001', ['cost' => '1']); }, ForbiddenError::class, 'EMPLOYEE แก้ต้นทุนไม่ได้');
throws(function () { require_manager(); }, ForbiddenError::class, 'EMPLOYEE เปิดหน้า Manager (สรุป/กำไร) ไม่ได้');
foreach (['C' => 'SURE001', 'S' => 'SO26001', 'P' => 'RC26-0001', 'D' => 'SURE26008'] as $t => $pk) {
    throws(function () use ($t, $pk) { rec_delete($t, $pk); }, ForbiddenError::class, "EMPLOYEE ลบแถว $t ไม่ได้");
}
throws(function () { option_add('ctype', 'x', null); }, ForbiddenError::class, 'EMPLOYEE แก้รายการตัวเลือกไม่ได้');
throws(function () { vat_set('8'); }, ForbiddenError::class, 'EMPLOYEE แก้ VAT ไม่ได้');
throws(function () { user_save(null, ['email' => 'x1@example.test', 'name' => 'x', 'role' => ROLE_MANAGER]); }, ForbiddenError::class, 'EMPLOYEE สร้างบัญชีไม่ได้');
throws(function () { user_send_password_link('x'); }, ForbiddenError::class, 'EMPLOYEE ส่งลิงก์ตั้งรหัสผ่านไม่ได้');
$eid = rec_save('C', null, ['id' => next_code('C')] + $base['C']);
ok(rec_find('C', $eid) !== null, 'EMPLOYEE เพิ่มลูกค้าได้');
eq(ds()['C'][$eid]['_created_by'], $staff, 'audit: บันทึกโดย = พนักงานคนนี้');

as_user($viewer);
ok(can_view_sure() && !can_edit_sure(), 'viewer = ดูอย่างเดียว');
throws(function () use ($base) { rec_save('C', null, ['id' => next_code('C')] + $base['C']); }, ForbiddenError::class, 'ดูอย่างเดียว → เพิ่มข้อมูลไม่ได้');
throws(function () { rec_save('S', 'SO26005', rec_find('S', 'SO26005')); }, ForbiddenError::class, 'ดูอย่างเดียว → แก้ไขไม่ได้');

as_user($noperm);
ok(!can_view_sure(), 'noperm ไม่มีสิทธิ์ SURE');
throws(function () { require_sure_view(); }, ForbiddenError::class, 'ไม่มีสิทธิ์ SURE → เปิดหน้า SURE ไม่ได้');
throws(function () { require_table_view('C'); }, ForbiddenError::class, 'ไม่มีสิทธิ์ SURE → ดูตารางลูกค้าไม่ได้');

as_user($manager);
section('บัญชีผู้ใช้ + เปิดใช้งานทางอีเมล (สมัครเองไม่ได้)');
$t0 = microtime(true);
$r = user_save(null, ['email' => 'New.Staff@Example.test', 'name' => 'พนักงานใหม่', 'role' => ROLE_EMPLOYEE, 'active' => 1, 'can_view' => 1, 'can_edit' => 0]);
$nu = $r['id'];
ok($r['invite'], 'บัญชีใหม่ → ต้องส่งลิงก์เปิดใช้งาน');
$row = one('SELECT * FROM users WHERE id = ?', [$nu]);
eq($row['email'], 'new.staff@example.test', 'อีเมลเก็บเป็นตัวเล็ก');
eq($row['username'], 'new.staff', 'ชื่อผู้ใช้ภายในสร้างจากอีเมล');
ok($row['activated_at'] === null, 'บัญชีใหม่ยังไม่เปิดใช้งาน');
eq((int) val('SELECT can_edit FROM user_permissions WHERE user_id = ?', [$nu]), 0, 'สิทธิ์ SURE ตามที่กำหนด');
throws(function () { user_save(null, ['email' => 'new.staff@example.test', 'name' => 'ซ้ำ', 'role' => ROLE_EMPLOYEE]); }, AppError::class, 'อีเมลซ้ำไม่ได้', 'อีเมลนี้มีบัญชีอยู่แล้ว');
throws(function () { user_save(null, ['name' => 'ไม่มีอีเมล', 'role' => ROLE_EMPLOYEE]); }, AppError::class, 'อีเมลบังคับ', 'อีเมล');
throws(function () { user_save(null, ['email' => 'not-an-email', 'name' => 'x', 'role' => ROLE_EMPLOYEE]); }, AppError::class, 'อีเมลผิดรูปแบบ');
throws(function () use ($manager) { user_save($manager, ['email' => 'manager@example.test', 'name' => 'Manager', 'role' => ROLE_EMPLOYEE, 'active' => 1]); }, AppError::class, 'ลดสิทธิ์ตัวเองไม่ได้');
eq(password_step('new.staff@example.test', 'anything123')['error'] ?? null, 'อีเมลหรือรหัสผ่านไม่ถูกต้อง', 'ยังไม่เปิดใช้งาน → เข้าสู่ระบบไม่ได้');

issue_activation($row);
$mail = mailbox_latest($MAILDIR, 'new.staff@example.test', $t0);
eq($mail['subject'] ?? null, 'เปิดใช้งานบัญชี AMN SURE', 'ส่งอีเมลเปิดใช้งาน (หัวเรื่องภาษาไทยอ่านได้)');
$tok = mailbox_token($mail);
ok($tok && strpos($mail['text'], 'https://sure.example.test/index.php?r=auth.activate&t=' . $tok) !== false, 'ลิงก์ใช้ที่อยู่เว็บจากการตั้งค่า');
eq((int) val("SELECT COUNT(*) FROM auth_tokens WHERE secret_hash = ? OR secret_hash = ?", [$tok, hash('sha256', $tok)]), 0, 'ฐานข้อมูลไม่เก็บลิงก์ตัวจริง');
ok(find_activation($tok) !== null, 'ลิงก์ใช้ได้');
throws(function () use ($tok) { complete_activation($tok, 'short1', 'short1'); }, AppError::class, 'รหัสผ่านสั้น → ปฏิเสธ', 'อย่างน้อย 10');
throws(function () use ($tok) { complete_activation($tok, 'GoodPass123', 'Other1234567'); }, AppError::class, 'ยืนยันรหัสไม่ตรง → ปฏิเสธ', 'ไม่ตรงกัน');
$u = complete_activation($tok, 'GoodPass123', 'GoodPass123');
ok($u['activated_at'] !== null, 'ตั้งรหัสผ่านจากลิงก์ → เปิดใช้งานแล้ว');
throws(function () use ($tok) { complete_activation($tok, 'GoodPass123', 'GoodPass123'); }, AppError::class, 'ลิงก์ใช้ได้ครั้งเดียว', 'ใช้ไม่ได้แล้ว');
$ex = create_user_invited('expire@example.test', 'ทดสอบหมดอายุ', ROLE_EMPLOYEE, true, false);
$exRow = one('SELECT * FROM users WHERE id = ?', [$ex]);
issue_activation($exRow);
$tokA = mailbox_token(mailbox_latest($MAILDIR, 'expire@example.test'));
array_map('unlink', glob($MAILDIR . '/*.eml'));
issue_activation($exRow);
$tokB = mailbox_token(mailbox_latest($MAILDIR, 'expire@example.test'));
ok($tokA !== $tokB && find_activation($tokA) === null && find_activation($tokB) !== null, 'ออกลิงก์ใหม่ → ลิงก์เก่าใช้ไม่ได้');
q("UPDATE auth_tokens SET expires_at = ? WHERE user_id = ? AND purpose = 'activate'", ['2000-01-01 00:00:00', $ex]);
ok(find_activation($tokB) === null, 'ลิงก์เกิน ' . ACTIVATION_HOURS . ' ชั่วโมง → ใช้ไม่ได้');
ok(find_activation('abc') === null && find_activation(str_repeat('a', 43)) === null, 'ลิงก์มั่ว → ใช้ไม่ได้');

section('ยืนยันทางอีเมลทุกครั้งที่เข้าสู่ระบบ');
$_SESSION = [];
eq(password_step('new.staff@example.test', 'WrongPass123')['error'] ?? null, 'อีเมลหรือรหัสผ่านไม่ถูกต้อง', 'รหัสผ่านผิด → ปฏิเสธ');
$ps = password_step('NEW.STAFF@example.test', 'GoodPass123');
ok(isset($ps['user']), 'รหัสผ่านถูก (อีเมลตัวพิมพ์ใหญ่ก็ได้)');
array_map('unlink', glob($MAILDIR . '/*.eml'));
start_login_challenge($ps['user']);
ok(empty($_SESSION['uid']) && !empty($_SESSION['mfa']), 'รหัสผ่านถูกแล้วยังไม่เข้าสู่ระบบ — รอรหัสจากอีเมล');
$cmail = mailbox_latest($MAILDIR, 'new.staff@example.test');
$code = mailbox_code($cmail);
ok((bool) preg_match('/^\d{6}$/', (string) $code), 'ส่งรหัส 6 หลักทางอีเมล');
eq($cmail['subject'] ?? null, 'รหัสยืนยันเข้าสู่ระบบ AMN SURE', 'หัวเรื่องอีเมลรหัสยืนยัน');
$bad = $code === '000000' ? '111111' : '000000';
eq(verify_login_code($bad), 'รหัสไม่ถูกต้อง (ลองได้อีก 4 ครั้ง)', 'รหัสผิด → ปฏิเสธ');
ok(empty($_SESSION['uid']), 'รหัสผิดยังไม่เข้าสู่ระบบ');
throws(function () { resend_login_code(); }, AppError::class, 'ส่งรหัสใหม่ต้องรอ ' . LOGIN_CODE_RESEND_SECONDS . ' วินาที', 'ส่งรหัสใหม่ได้อีกครั้งใน');
eq(verify_login_code(substr($code, 0, 3) . ' ' . substr($code, 3)), null, 'รหัสถูก (มีช่องว่างก็ได้) → เข้าสู่ระบบ');
eq($_SESSION['uid'] ?? null, $nu, 'session เป็นของผู้ใช้คนนี้');
ok(empty($_SESSION['mfa']), 'ล้างสถานะรอยืนยัน');
eq(verify_login_code($code), 'หมดเวลายืนยัน กรุณาเข้าสู่ระบบใหม่', 'ใช้รหัสซ้ำไม่ได้');

$_SESSION = [];
start_login_challenge($u);
for ($i = 0; $i < LOGIN_CODE_MAX_TRIES - 1; $i++) verify_login_code($bad);
eq(verify_login_code($bad), 'ใส่รหัสผิดเกินกำหนด กรุณาเข้าสู่ระบบใหม่', 'รหัสผิดครบ ' . LOGIN_CODE_MAX_TRIES . ' ครั้ง → ต้องเริ่มใหม่');
ok(empty($_SESSION['mfa']) && empty($_SESSION['uid']), 'ล้างสถานะรอยืนยัน ไม่เข้าสู่ระบบ');
ok(strpos(password_step('new.staff@example.test', 'GoodPass123')['error'] ?? '', 'หลายครั้งเกินไป') !== false, 'รหัสยืนยันผิดนับรวมในการล็อกบัญชี 15 นาที');
q('DELETE FROM login_attempts');

$_SESSION = [];
array_map('unlink', glob($MAILDIR . '/*.eml'));
start_login_challenge($u);
$old = mailbox_code(mailbox_latest($MAILDIR, 'new.staff@example.test'));
array_map('unlink', glob($MAILDIR . '/*.eml'));
$_SESSION['mfa']['sent'] -= LOGIN_CODE_RESEND_SECONDS + 1;
resend_login_code();
$new = mailbox_code(mailbox_latest($MAILDIR, 'new.staff@example.test'));
ok($new !== null, 'ส่งรหัสใหม่ได้หลังรอครบ');
if ($old !== $new) ok(strpos((string) verify_login_code($old), 'รหัสไม่ถูกต้อง') === 0, 'รหัสเก่าใช้ไม่ได้หลังส่งรหัสใหม่');
eq(verify_login_code($new), null, 'รหัสใหม่ใช้ได้');

$_SESSION = [];
start_login_challenge($u);
$c3 = mailbox_code(mailbox_latest($MAILDIR, 'new.staff@example.test'));
q('UPDATE auth_tokens SET expires_at = ? WHERE id = ?', ['2000-01-01 00:00:00', $_SESSION['mfa']['tid']]);
eq(verify_login_code($c3), 'รหัสหมดอายุแล้ว — กด "ส่งรหัสใหม่"', 'รหัสเกิน ' . LOGIN_CODE_MINUTES . ' นาที → ใช้ไม่ได้');
$_SESSION['mfa']['started'] -= 31 * 60;
ok(pending_login() === null, 'รอใส่รหัสเกิน 30 นาที → ต้องเข้าสู่ระบบใหม่');
$_SESSION = [];
$GLOBALS['APP_CONFIG']['email_2fa'] = false;
ok(!email_2fa_enabled(), "ปิดชั่วคราวได้ด้วย 'email_2fa' => false ใน config");
$GLOBALS['APP_CONFIG']['email_2fa'] = true;
ok(email_2fa_enabled(), 'ค่าเริ่มต้น = เปิด');
throws(function () use ($staff) { start_login_challenge(one('SELECT * FROM users WHERE id = ?', [$staff])); }, AppError::class, 'บัญชีไม่มีอีเมล → แจ้งให้ติดต่อ Manager', 'ยังไม่มีอีเมล');
eq(mask_email('buranon@amn.co.th'), 'b•••••n@amn.co.th', 'ซ่อนอีเมลบางส่วนบนหน้าจอ');

section('หน้า "เข้าใช้ครั้งแรก"');
$_SESSION = [];
create_user_invited('invitee@example.test', 'ผู้ได้รับเชิญ', ROLE_EMPLOYEE, true, true);
array_map('unlink', glob($MAILDIR . '/*.eml'));
request_activation('nobody@example.test');
ok(mailbox_latest($MAILDIR, 'nobody@example.test') === null, 'อีเมลที่ไม่มีบัญชี → ไม่ส่ง (หน้าเว็บตอบเหมือนกันทุกกรณี)');
request_activation('new.staff@example.test');
ok(mailbox_latest($MAILDIR, 'new.staff@example.test') === null, 'บัญชีที่เปิดใช้งานแล้ว → ไม่ส่งลิงก์ (ลืมรหัสต้องให้ Manager ส่ง)');
request_activation('Invitee@Example.test');
ok(mailbox_token(mailbox_latest($MAILDIR, 'invitee@example.test')) !== null, 'อีเมลที่ Manager สร้างไว้และยังไม่เปิดใช้ → ส่งลิงก์');
request_activation('invitee@example.test');
request_activation('invitee@example.test');
throws(function () { request_activation('invitee@example.test'); }, AppError::class, 'ขอลิงก์เกิน 3 ครั้ง / 15 นาที → ปฏิเสธ', 'บ่อยเกินไป');
throws(function () { request_activation('not-email'); }, AppError::class, 'อีเมลผิดรูปแบบ → ปฏิเสธ');
q('DELETE FROM login_attempts');

section('Manager ส่งลิงก์ตั้งรหัสผ่านใหม่ / เปลี่ยนอีเมล / ปิดบัญชี');
as_user($manager);
$sv = (int) val('SELECT session_version FROM users WHERE id = ?', [$nu]);
array_map('unlink', glob($MAILDIR . '/*.eml'));
user_send_password_link($nu);
ok(isset(password_step('new.staff@example.test', 'GoodPass123')['error']), 'ส่งลิงก์ตั้งรหัสใหม่ → รหัสเดิมใช้ไม่ได้ทันที');
ok((int) val('SELECT session_version FROM users WHERE id = ?', [$nu]) > $sv, 'และหลุดออกจากระบบทุกเครื่อง');
$rmail = mailbox_latest($MAILDIR, 'new.staff@example.test');
eq($rmail['subject'] ?? null, 'ตั้งรหัสผ่านใหม่ AMN SURE', 'อีเมลตั้งรหัสผ่านใหม่');
complete_activation((string) mailbox_token($rmail), 'NewPass12345', 'NewPass12345');
ok(isset(password_step('new.staff@example.test', 'NewPass12345')['user']), 'ตั้งรหัสใหม่จากลิงก์แล้วเข้าสู่ระบบได้');
throws(function () use ($manager) { user_send_password_link($manager); }, AppError::class, 'ส่งลิงก์ให้ตัวเองไม่ได้ (ใช้หน้าเปลี่ยนรหัสผ่าน)', 'เปลี่ยนรหัสผ่าน');
$r2 = user_save($nu, ['email' => 'moved@example.test', 'name' => 'พนักงานใหม่', 'role' => ROLE_EMPLOYEE, 'active' => 1, 'can_view' => 1]);
ok($r2['invite'] && val('SELECT activated_at FROM users WHERE id = ?', [$nu]) === null, 'เปลี่ยนอีเมล → ต้องยืนยันอีเมลใหม่ก่อนใช้งาน');
ok(isset(password_step('moved@example.test', 'NewPass12345')['error']), 'เปลี่ยนอีเมลแล้วรหัสเดิมใช้ไม่ได้');
throws(function () use ($manager) { user_save($manager, ['email' => 'other@example.test', 'name' => 'Manager', 'role' => ROLE_MANAGER, 'active' => 1]); }, AppError::class, 'เปลี่ยนอีเมลของตัวเองไม่ได้', 'ของตัวเอง');
$sv = (int) val('SELECT session_version FROM users WHERE id = ?', [$nu]);
$r3 = user_save($nu, ['email' => 'moved@example.test', 'name' => 'พนักงานใหม่', 'role' => ROLE_EMPLOYEE, 'active' => 0, 'can_view' => 1]);
ok(!$r3['invite'] && (int) val('SELECT session_version FROM users WHERE id = ?', [$nu]) > $sv, 'ปิดบัญชี → session เดิมหลุดทันที ไม่ส่งอีเมล');
throws(function () use ($nu) { user_send_password_link($nu); }, AppError::class, 'บัญชีที่ปิดแล้วส่งลิงก์ไม่ได้', 'ถูกปิด');
q('DELETE FROM login_attempts');

section('GM — คุมสถานะบัญชีของทุกคน + ดูผู้ใช้ออนไลน์');
$gm = create_user_raw('buranon', GM_EMAIL, 'Buranon (GM)', 'Passw0rd123', ROLE_MANAGER, true, true, false);
q('UPDATE users SET is_gm = 1 WHERE id = ?', [$gm]);
$_SESSION = [];
as_user($manager);
ok(!is_gm(), 'Manager ทั่วไปไม่ใช่ GM');
throws(function () { gm_users(); }, ForbiddenError::class, 'Manager ทั่วไปเปิดหน้า GM ไม่ได้', 'GM เท่านั้น');
throws(function () use ($gm) { user_save($gm, ['email' => GM_EMAIL, 'name' => 'Buranon (GM)', 'role' => ROLE_MANAGER, 'active' => 0]); }, ForbiddenError::class, 'Manager ทั่วไปปิด/แก้บัญชี GM ไม่ได้', 'GM');
throws(function () use ($gm) { user_send_password_link($gm); }, ForbiddenError::class, 'Manager ทั่วไปรีเซ็ตรหัสผ่านของ GM ไม่ได้', 'GM');
eq((int) val('SELECT active FROM users WHERE id = ?', [$gm]), 1, 'บัญชี GM ยังใช้งานได้');
as_user($staff);
throws(function () use ($manager) { gm_logout_everywhere($manager); }, ForbiddenError::class, 'พนักงานใช้คำสั่ง GM ไม่ได้');

$sidStaff = session_record_start($staff);
$sidStaff2 = session_record_start($staff);
$sidViewer = session_record_start($viewer);
$ago = function ($min) { return date('Y-m-d H:i:s', time() - $min * 60); };
q('UPDATE user_sessions SET last_seen_at = ? WHERE id = ?', [$ago(20), $sidStaff2]);
q('UPDATE user_sessions SET last_seen_at = ? WHERE id = ?', [$ago(9 * 60), $sidViewer]);
as_user($gm);
ok(is_gm(), 'บัญชี ' . GM_EMAIL . ' เป็น GM');
$_SESSION['sid'] = session_record_start($gm);
$byId = array_column(gm_users(), null, 'id');
eq($byId[$staff]['presence'], 'online', 'ใช้งานภายใน 5 นาที → ออนไลน์');
eq($byId[$staff]['devices'], 2, 'นับเครื่องที่เปิดอยู่ 2 เครื่อง');
eq($byId[$viewer]['presence'], 'offline', 'ไม่ได้ใช้งานเกิน 8 ชั่วโมง (ระบบให้ออกแล้ว) → ออฟไลน์');
eq($byId[$noperm]['presence'], 'offline', 'ไม่เคยเข้าสู่ระบบ → ออฟไลน์');
eq($byId[$gm]['presence'], 'online', 'GM เห็นตัวเองออนไลน์');
q('UPDATE user_sessions SET last_seen_at = ? WHERE id = ?', [$ago(20), $sidStaff]);
eq(array_column(gm_users(), null, 'id')[$staff]['presence'], 'idle', 'ทุกเครื่องไม่ได้ใช้งานเกิน 5 นาที → เปิดค้างไว้');
ok(session_record_touch($sidStaff, $staff), 'เครื่องที่ยังไม่ถูกสั่งออก ใช้งานต่อได้');
eq(array_column(gm_users(), null, 'id')[$staff]['presence'], 'online', 'กลับมาใช้งาน → ออนไลน์อีกครั้ง');
$live = array_column(gm_sessions(), 'id');
ok(in_array($sidStaff, $live, true) && in_array($sidStaff2, $live, true) && !in_array($sidViewer, $live, true), 'รายการเครื่องที่เข้าสู่ระบบอยู่ (ไม่รวมเครื่องที่หมดเวลา)');

gm_kick_session($sidStaff2);
ok(!session_record_touch($sidStaff2, $staff), 'GM ให้ออกจากระบบรายเครื่อง → เครื่องนั้นหลุดทันที');
ok(session_record_touch($sidStaff, $staff), 'เครื่องอื่นของคนเดียวกันยังใช้ได้');
throws(function () { gm_kick_session($_SESSION['sid']); }, AppError::class, 'ให้เครื่องที่ตัวเองใช้อยู่ออกไม่ได้', 'เครื่องที่คุณใช้อยู่');
throws(function () use ($sidStaff2) { gm_kick_session($sidStaff2); }, AppError::class, 'เครื่องที่ออกไปแล้ว → แจ้ง', 'ออกจากระบบไปแล้ว');
$sv = (int) val('SELECT session_version FROM users WHERE id = ?', [$staff]);
gm_logout_everywhere($staff);
ok(!session_record_touch($sidStaff, $staff) && (int) val('SELECT session_version FROM users WHERE id = ?', [$staff]) === $sv + 1, 'GM ให้ออกจากระบบทุกเครื่อง');
eq(array_column(gm_users(), null, 'id')[$staff]['devices'], 0, 'ไม่เหลือเครื่องที่เปิดอยู่');
throws(function () use ($gm) { gm_logout_everywhere($gm); }, AppError::class, 'คำสั่ง GM ใช้กับบัญชีตัวเองไม่ได้', 'ตัวเอง');
throws(function () use ($gm) { gm_set_active($gm, false); }, AppError::class, 'GM ปิดบัญชีตัวเองไม่ได้', 'ตัวเอง');

$sidMgr = session_record_start($manager);
gm_set_active($manager, false);
ok((int) val('SELECT active FROM users WHERE id = ?', [$manager]) === 0 && !session_record_touch($sidMgr, $manager), 'GM ปิดบัญชี Manager คนอื่นได้ → ออกจากระบบทันที');
eq(val('SELECT end_reason FROM user_sessions WHERE id = ?', [$sidMgr]), 'revoked', 'บันทึกเหตุผล: บัญชีถูกปิด');
gm_set_active($manager, true);
eq((int) val('SELECT active FROM users WHERE id = ?', [$manager]), 1, 'GM เปิดบัญชีคืนได้');

q('DELETE FROM login_attempts');
for ($i = 0; $i < 5; $i++) db_insert('login_attempts', ['login' => 'manager@example.test', 'ip' => '10.0.0.9', 'success' => 0, 'created_at' => now()]);
ok(array_column(gm_users(), null, 'id')[$manager]['locked'], 'GM เห็นบัญชีที่ถูกล็อกจากใส่รหัสผิด');
ok(strpos((string) (password_step('manager@example.test', 'Passw0rd123')['error'] ?? ''), 'หลายครั้ง') !== false, 'บัญชีล็อกอยู่ → เข้าสู่ระบบไม่ได้');
gm_unlock($manager);
ok(!array_column(gm_users(), null, 'id')[$manager]['locked'] && isset(password_step('manager@example.test', 'Passw0rd123')['user']), 'GM ปลดล็อก → เข้าสู่ระบบได้ทันที');

password_step('manager@example.test', 'wrong-password1');
$kinds = array_unique(array_column(gm_activity(), 'kind'));
ok(in_array('login', $kinds, true) && in_array('end', $kinds, true) && in_array('fail', $kinds, true), 'ประวัติ: เข้าสู่ระบบ / ออกจากระบบ / เข้าไม่สำเร็จ');
$r = user_save($gm, ['email' => GM_EMAIL, 'name' => 'Buranon', 'role' => ROLE_MANAGER, 'active' => 1]);
eq(val('SELECT name FROM users WHERE id = ?', [$gm]), 'Buranon', 'GM แก้บัญชีตัวเองได้');
eq(ua_label('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.0.0 Safari/537.36'), 'Chrome · Windows', 'อ่านชื่ออุปกรณ์: Chrome · Windows');
eq(ua_label('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1'), 'Safari · iPhone', 'อ่านชื่ออุปกรณ์: Safari · iPhone');
$_SESSION = [];
q('DELETE FROM login_attempts');
as_user($manager);

section('อัปเกรดฐานข้อมูลจากเวอร์ชัน 1.0.0 อัตโนมัติ');
db()->exec('DROP TABLE auth_tokens');
db()->exec('DROP TABLE user_sessions');
db()->exec('ALTER TABLE users DROP COLUMN activated_at');
db()->exec('ALTER TABLE users DROP COLUMN is_gm');
setting_set('schema_version', '1');
schema_upgrade();
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'user_sessions'") === 1, 'สร้างตาราง user_sessions');
eq((int) val('SELECT is_gm FROM users WHERE email = ?', [GM_EMAIL]), 1, GM_EMAIL . ' เป็น GM หลังอัปเกรด');
eq((int) val('SELECT COUNT(*) FROM users WHERE is_gm = 1'), 1, 'มี GM คนเดียว');
ok((int) val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'activated_at'") === 1, 'เพิ่มคอลัมน์ activated_at');
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'auth_tokens'") === 1, 'สร้างตาราง auth_tokens');
eq((int) val('SELECT COUNT(*) FROM users WHERE activated_at IS NULL'), 0, 'บัญชีเดิมถือว่าเปิดใช้งานแล้ว');
eq(setting('schema_version'), (string) SCHEMA_VERSION, 'schema_version = ' . SCHEMA_VERSION);
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('sure_demands', 'sure_demand_admins')") === 2, 'รุ่น 11: ตารางความต้องการลูกค้า + ผู้บันทึก');
ok((int) val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sure_inspections' AND column_name IN ('se_submitted_at', 'se_submitted_by', 'se_note')") === 3, 'รุ่น 12: ขั้น Service Engineer ก่อน Cost sheet');
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('sure_cost_members', 'sure_se_members')") === 2, 'รุ่น 13: ผู้รับผิดชอบ Cost sheet + ผู้กรอก Cost sheet (SE)');
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('hr_holidays', 'hr_holiday_admins')") === 2, 'รุ่น 10: ตารางวันหยุดบริษัท + ผู้ดูแลวันหยุด');
ok((int) val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND ((table_name = 'hr_tasks' AND column_name IN ('owner_ack_at', 'owner_done_at')) OR (table_name = 'hr_task_members' AND column_name IN ('ack_at', 'done_at')))") === 4, 'รุ่น 10: คอลัมน์สถานะงานรายคน');
ok((int) val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sure_inspections' AND column_name = 'sent_at'") === 1, 'รุ่น 8: งาน Inspect มีเวลาที่ส่งไปทำ Cost sheet');
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'insp_role_members'") === 1, 'รุ่น 6: ตารางผู้รับผิดชอบงาน Inspect ประจำตำแหน่ง');
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'push_subscriptions'") === 1, 'รุ่น 7: ตารางเครื่องที่รับแจ้งเตือน (Web Push)');
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('hr_leave_quotas', 'hr_task_members')") === 2, 'รุ่น 5: ตารางโควตาวันลา + ผู้รับผิดชอบร่วม');
ok((int) val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sure_inspections' AND column_name IN ('receiver_id', 'salesco_id')") === 2, 'รุ่น 5: งาน Inspect มีผู้รับเรื่อง + Sales Co');
ok(leave_quota_defaults() === array_map('floatval', leave_quota_seed()), 'รุ่น 5: โควตาวันลาเริ่มต้น');
ok((int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('sure_inspections', 'sure_cost_sheets', 'hr_tasks', 'hr_leaves', 'notifications', 'line_links')") === 6, 'ตารางเวอร์ชัน 2.0 ครบหลังอัปเกรด');
schema_upgrade();
ok(true, 'รันซ้ำได้ไม่ error');
// 2.7 → 2.8 (รุ่น 9 → 10): สถานะงานเดิมกลายเป็นสถานะของทุกคนในงาน · งานที่สร้างเองถือว่ารับทราบแล้ว
db()->exec('ALTER TABLE hr_tasks DROP COLUMN owner_ack_at, DROP COLUMN owner_done_at');
db()->exec('ALTER TABLE hr_task_members DROP COLUMN ack_at, DROP COLUMN done_at');
db()->exec('DROP TABLE hr_holiday_admins');
db()->exec('DROP TABLE hr_holidays');
$legacy = function (string $status, string $owner, string $by, array $members = []): int {
    $id = (int) db_insert('hr_tasks', ['user_id' => $owner, 'title' => 'งานเดิม ' . $status, 'due_date' => '2026-01-10', 'status' => $status,
        'done_at' => $status === 'done' ? '2026-01-09 10:00:00' : null, 'created_by' => $by]);
    foreach ($members as $m) q('INSERT INTO hr_task_members (task_id, user_id, created_at) VALUES (?, ?, ?)', [$id, $m, now6()]);
    return $id;
};
$lgDone = $legacy('done', $staff, $gm, [$viewer]);
$lgDoing = $legacy('doing', $staff, $gm, [$viewer]);
$lgTodo = $legacy('todo', $staff, $gm, [$viewer]);
$lgOwn = $legacy('todo', $staff, $staff);
setting_set('schema_version', '9');
schema_upgrade();
$lp = function (int $id) { return hr_task_people($id); };
ok($lp($lgDone)[$staff]['done_at'] === '2026-01-09 10:00:00' && $lp($lgDone)[$viewer]['done_at'] === '2026-01-09 10:00:00'
    && val('SELECT status FROM hr_tasks WHERE id = ?', [$lgDone]) === 'done', 'อัปเกรด: งานที่เสร็จแล้ว → ทุกคนในงานเสร็จแล้ว');
ok($lp($lgDoing)[$staff]['ack_at'] !== null && $lp($lgDoing)[$viewer]['ack_at'] !== null && $lp($lgDoing)[$viewer]['done_at'] === null, 'อัปเกรด: งานที่กำลังทำ → ทุกคนรับทราบแล้ว');
ok($lp($lgTodo)[$staff]['ack_at'] === null && val('SELECT status FROM hr_tasks WHERE id = ?', [$lgTodo]) === 'todo', 'อัปเกรด: งานที่ GM สั่งแต่ยังไม่เริ่ม → รอบันทึกงาน');
ok($lp($lgOwn)[$staff]['ack_at'] !== null && val('SELECT status FROM hr_tasks WHERE id = ?', [$lgOwn]) === 'doing', 'อัปเกรด: งานที่สร้างเอง → รับทราบแล้ว (กำลังทำ)');
q('DELETE FROM hr_tasks WHERE id IN (?, ?, ?, ?)', [$lgDone, $lgDoing, $lgTodo, $lgOwn]);
eq(setting('schema_version'), (string) SCHEMA_VERSION, 'อัปเกรดจากรุ่น 9 → ล่าสุด');
// 2.10 → 2.11 (รุ่น 12 → 13): ผู้อนุมัติ Cost sheet เดิม (คนเดียว) → ผู้รับผิดชอบ Cost sheet คนแรก · ผู้กรอก SE เริ่มว่าง (แยกจากตำแหน่ง Inspect)
$origApprSetting = setting('cost_approver_id');
db()->exec('DROP TABLE sure_cost_members');
db()->exec('DROP TABLE sure_se_members');
setting_set('cost_approver_id', $manager);
setting_set('schema_version', '12');
unset($GLOBALS['__COST_MEMBERS']);
schema_upgrade();
unset($GLOBALS['__COST_MEMBERS']);
ok(array_keys(cost_members()) === [$manager] && se_members() === [], 'อัปเกรด: ผู้อนุมัติ Cost sheet เดิมเป็นผู้รับผิดชอบ Cost sheet · ผู้กรอก SE เริ่มว่าง');
q('DELETE FROM sure_cost_members');
setting_set('cost_approver_id', $origApprSetting);
unset($GLOBALS['__COST_MEMBERS']);
// 2.1 → 2.2: ผู้รับผิดชอบเริ่มต้น (setting) ย้ายเป็นคนในตำแหน่ง
setting_set('insp_default_engineer', $staff);
setting_set('insp_default_salesco', $noperm);
q('UPDATE users SET active = 0 WHERE id = ?', [$noperm]);
setting_set('schema_version', '5');
schema_upgrade();
$rm = insp_role_members();
ok(isset($rm['engineer'][$staff]) && !$rm['salesco'] && setting('insp_default_engineer') === null && setting('insp_default_salesco') === null, 'อัปเกรด 2.1 → 2.2: ช่างเริ่มต้นย้ายเป็น Service Engineer ประจำตำแหน่ง (บัญชีที่ปิดแล้วไม่ย้าย) และลบค่าเดิม');
q('UPDATE users SET active = 1 WHERE id = ?', [$noperm]);
q('DELETE FROM insp_role_members');

section('ฐานข้อมูลแยก — ไม่ปนกับเว็บหลัก / ระบบอื่น');
eq(setting('app_id'), APP_DB_ID, 'ติดตั้งแล้วมีเครื่องหมาย app_id ของ AMN SURE');
$iso = db_isolation_problems($pdo);
ok((bool) array_filter($iso, function ($m) { return strpos($m, 'มีตารางอยู่แล้ว') !== false; }), 'ตัวติดตั้งปฏิเสธฐานข้อมูลที่มีตารางอยู่แล้ว');
$visible = array_diff($pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN), ['information_schema', 'performance_schema', config('db')['name']]);
if ($visible) ok((bool) array_filter($iso, function ($m) { return strpos($m, 'เข้าถึงฐานข้อมูลอื่นได้') !== false; }), 'ตัวติดตั้งปฏิเสธผู้ใช้ฐานข้อมูลที่เข้าถึงฐานข้อมูลอื่นได้');
if (config('isolated_db')) {
    // ฐานข้อมูลว่าง + ผู้ใช้ที่มีสิทธิ์เฉพาะฐานข้อมูลนั้น (แบบที่คู่มือให้สร้างใน cPanel) → ผ่าน
    $isoPdo = db_connect(config('isolated_db'));
    foreach ($isoPdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) $isoPdo->exec('DROP TABLE `' . $tbl . '`');
    eq(db_isolation_problems($isoPdo), [], 'ฐานข้อมูลว่าง + ผู้ใช้เฉพาะฐานข้อมูลนี้ → ติดตั้งได้');
}
db_assert_ours();
ok(true, 'ฐานข้อมูลของ SURE ผ่านการตรวจทุก request');
q("DELETE FROM sure_settings WHERE setting_key = 'app_id'");
unset($GLOBALS['__SETTINGS']);
db_assert_ours();
unset($GLOBALS['__SETTINGS']);
eq(setting('app_id'), APP_DB_ID, 'ฐานข้อมูลจากเวอร์ชัน 1.0.0 (ไม่มีเครื่องหมาย) → ตรวจตารางแล้วใส่เครื่องหมายให้');
setting_set('app_id', 'wordpress');
unset($GLOBALS['__SETTINGS']);
throws(function () { schema_upgrade(); }, ForeignDatabaseError::class, 'เครื่องหมายไม่ใช่ของ SURE → หยุด ไม่อัปเกรด/แก้ตาราง');
setting_set('app_id', APP_DB_ID);
db()->exec('RENAME TABLE sure_settings TO sure_settings_hidden');
unset($GLOBALS['__SETTINGS']);
throws(function () { schema_upgrade(); }, ForeignDatabaseError::class, 'ฐานข้อมูลของเว็บอื่น (ไม่มี sure_settings) → หยุดก่อน ALTER ตาราง users ของเว็บนั้น');
db()->exec('RENAME TABLE sure_settings_hidden TO sure_settings');
unset($GLOBALS['__SETTINGS']);
db_assert_ours();
ok(true, 'คืนค่าแล้วกลับมาใช้งานได้');

// ================================================================ เวอร์ชัน 2.0: ระบบภายในองค์กร
section('ล็อกอินค้างได้ 2 ชั่วโมง');
eq(session_idle_minutes(), 120, 'ไม่ได้ใช้งานเกิน 120 นาที ระบบให้ออก');

section('แจ้งเตือน');
$nid = notify($staff, 'test', 'ทดสอบแจ้งเตือน', 'รายละเอียด', ['hr.tasks', ['id' => 1]], 'test-dedupe-1');
ok($nid > 0, 'สร้างแจ้งเตือน');
ok(notify($staff, 'test', 'ซ้ำ', null, null, 'test-dedupe-1') === null, 'แจ้งเรื่องเดิมซ้ำ (dedupe) ไม่สร้างใหม่');
eq(val('SELECT link FROM notifications WHERE id = ?', [$nid]), '?r=hr.tasks&id=1', 'ลิงก์ภายในระบบ');
as_user($staff);
eq(unread_count(), 1, 'นับแจ้งเตือนที่ยังไม่อ่าน');
notifications_mark_read(null);
eq(unread_count(), 0, 'อ่านทั้งหมดแล้ว');
ok(notify($noperm, 'test', 'x') !== null, 'แจ้งผู้ใช้ที่ใช้งานอยู่ได้');
q('UPDATE users SET active = 0 WHERE id = ?', [$noperm]);
ok(notify($noperm, 'test', 'x') === null, 'บัญชีที่ปิดแล้วไม่ได้รับแจ้งเตือน');
q('UPDATE users SET active = 1 WHERE id = ?', [$noperm]);

section('LINE OA: ผูกบัญชี + ส่งแจ้งเตือน');
$linePort = 21000 + getmypid() % 2000;
$lineLog = sys_get_temp_dir() . '/sure-line-' . getmypid() . '.log';
@unlink($lineLog);
$lineProc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $linePort, __DIR__ . '/fake_line.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $lp, null, ['FAKE_LINE_LOG' => $lineLog]);
for ($w = 0; $w < 50 && !@fsockopen('127.0.0.1', $linePort); $w++) usleep(100000);
$GLOBALS['APP_CONFIG']['line_api_base'] = 'http://127.0.0.1:' . $linePort;
$GLOBALS['APP_CONFIG']['line_oa'] = true; // เปิดสวิตช์ LINE (ค่าเริ่มต้นปิด) เพื่อทดสอบฟังก์ชัน
ok(!line_configured(), 'ยังไม่ตั้งค่า = ไม่ส่ง LINE');
setting_set('line_channel_secret', 'secret0123456789secret0123456789');
setting_set('line_channel_token', 'good-token-0123456789abcdefghijklmnopqrstuvwxyz');
setting_set('line_enabled', '1');
ok(line_configured(), 'ตั้งค่าครบ + เปิดใช้งาน');
as_user($staff);
$code = line_new_code();
ok((bool) preg_match('/^SURE-\d{6}$/', $code), 'ออกรหัสผูก LINE รูปแบบ SURE-123456');
ok(line_try_link('Uabc', 'สวัสดีครับ สนใจเครื่องเลเซอร์') === null, 'ข้อความทั่วไปของลูกค้า → ไม่ตอบ ไม่ผูก');
eq(line_try_link('Uabc', 'SURE-000000' === $code ? 'SURE-000001' : 'SURE-000000'), '', 'รหัสผิด → แจ้งว่าใช้ไม่ได้');
eq(line_try_link('Ustaff1', ' ' . strtolower($code) . ' '), 'พนักงาน แก้ไขได้', 'รหัสถูก (พิมพ์เล็ก/เว้นวรรค) → ผูกกับพนักงานคนนั้น');
eq(val('SELECT line_user_id FROM line_links WHERE user_id = ?', [$staff]), 'Ustaff1', 'บันทึก LINE userId');
eq(line_try_link('Ustaff1', $code), '', 'รหัสใช้ซ้ำไม่ได้');
$body = '{"events":[]}';
ok(line_signature_ok($body, base64_encode(hash_hmac('sha256', $body, 'secret0123456789secret0123456789', true))), 'ลายเซ็น webhook ถูก → ผ่าน');
ok(!line_signature_ok($body, base64_encode(hash_hmac('sha256', $body, 'other', true))), 'ลายเซ็น webhook ปลอม → ไม่ผ่าน');
$nid = notify($staff, 'task', 'งานใหม่ทดสอบ LINE', 'ต้องเสร็จพรุ่งนี้', ['hr.tasks']);
eq(val('SELECT line_status FROM notifications WHERE id = ?', [$nid]), 'sent', 'แจ้งเตือนส่งเข้า LINE แล้ว');
$sent = array_map(function ($l) { return json_decode($l, true); }, array_filter(explode("\n", (string) @file_get_contents($lineLog))));
$last = end($sent);
ok($last && $last['path'] === '/v2/bot/message/push' && $last['body']['to'] === 'Ustaff1' && strpos($last['body']['messages'][0]['text'], 'งานใหม่ทดสอบ LINE') !== false
    && strpos($last['body']['messages'][0]['text'], 'https://sure.example.test/?r=hr.tasks') !== false, 'ข้อความ LINE มีหัวข้อและลิงก์เข้าระบบ');
ok(notify($viewer, 'task', 'คนที่ไม่ได้ผูก LINE') !== null && count(array_filter(explode("\n", (string) file_get_contents($lineLog)))) === count($sent), 'คนที่ไม่ได้ผูก LINE → ไม่ส่ง LINE');
setting_set('line_channel_token', 'expired-token-0123456789abcdefghijklmnopqrstuvwxyz');
$nid = notify($staff, 'task', 'token หมดอายุ');
eq(val('SELECT line_status FROM notifications WHERE id = ?', [$nid]), 'failed', 'LINE ตอบ 401 → บันทึกว่าส่งไม่สำเร็จ (แจ้งเตือนในระบบยังอยู่)');
ok(strpos((string) val('SELECT line_error FROM notifications WHERE id = ?', [$nid]), '401') !== false, 'เก็บสาเหตุที่ส่งไม่สำเร็จ');
setting_set('line_channel_token', 'good-token-0123456789abcdefghijklmnopqrstuvwxyz');
line_unlink($staff);
ok(!val('SELECT line_user_id FROM line_links WHERE user_id = ?', [$staff]), 'ยกเลิกการเชื่อม LINE');

section('LINE OA พักไว้ (ค่าเริ่มต้น): ไม่ส่ง LINE แม้ตั้งค่าและผูกบัญชีไว้');
unset($GLOBALS['APP_CONFIG']['line_oa']);
q('UPDATE line_links SET line_user_id = ?, linked_at = ? WHERE user_id = ?', ['Ustaff1', now(), $staff]);
ok(!line_feature() && !line_configured(), 'ไม่มี line_oa ใน config = ปิด (แม้ตั้งค่า LINE ครบและเปิดใช้งาน)');
$logLines = function () use ($lineLog) { return count(array_filter(explode("\n", (string) @file_get_contents($lineLog)))); };
$beforeLog = $logLines();
$nid = notify($staff, 'task', 'แจ้งเตือนตอนพัก LINE');
ok($nid !== null && val('SELECT line_status FROM notifications WHERE id = ?', [$nid]) === null && $logLines() === $beforeLog, 'แจ้งเตือนในระบบยังมาตามปกติ แต่ไม่ส่งออกไป LINE');
throws(function () { line_require_feature(); }, NotFoundError::class, 'หน้า ตั้งค่า LINE / ผูก LINE → ไม่พบหน้า');
$GLOBALS['APP_CONFIG']['line_oa'] = 'true';
ok(!line_feature(), "เปิดได้ด้วยค่า true เท่านั้น ('true' แบบข้อความไม่นับ)");
unset($GLOBALS['APP_CONFIG']['line_oa']);
line_unlink($staff);

section('งาน Inspect: สิทธิ์ + ขั้นตอน + รหัส');
// เห็นงาน Inspect ได้เฉพาะ Manager + คนที่ GM ใส่ในตำแหน่ง · ทุกตำแหน่งกรอกได้ทุกขั้น (ไม่แบ่งขั้น) · สิทธิ์ "งาน Inspect" ในหน้าบัญชีผู้ใช้เลิกใช้ (2.2.1)
$insNote = function ($uid, $like) { return (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE ?', [$uid, $like]); };
as_user($manager);
ok(can_view_inspect() && can_edit_inspect(), 'Manager ใช้งาน Inspect ได้เสมอ');
set_user_permission($viewer, true, true, INSPECT_MODULE); // ค่าที่ตั้งไว้ในเวอร์ชันก่อน 2.2.1
as_user($viewer);
ok(can_view_inspect() && !can_edit_inspect(), 'ไม่อยู่ในตำแหน่ง → ดูงาน Inspect ได้อย่างเดียว (สิทธิ์ Inspect เดิมในหน้าบัญชีผู้ใช้ไม่มีผล)');
throws(function () { insp_create(['clinic' => 'x', 'phone' => '1']); }, ForbiddenError::class, 'ไม่อยู่ในตำแหน่ง → รับแจ้งไม่ได้', 'ดูได้อย่างเดียว');
as_user($manager);
throws(function () use ($staff) { insp_set_roles(['receiver' => [$staff]]); }, ForbiddenError::class, 'ใส่คนในตำแหน่งได้เฉพาะ GM');
as_user($gm);
throws(function () { insp_set_roles(['engineer' => ['not-a-user']]); }, AppError::class, 'ต้องเลือกจากรายชื่อพนักงาน', 'รายชื่อ');
insp_set_roles(['receiver' => [$staff], 'salesco' => [$staff]]);
as_user($staff);
ok(can_view_inspect() && can_edit_inspect(), 'อยู่ในตำแหน่ง → เห็นและกรอกงาน Inspect ได้');
throws(function () { insp_create(['clinic' => '', 'phone' => '081']); }, AppError::class, 'ต้องมีชื่อคลินิก', 'ชื่อคลินิก');
$ins1 = insp_create(['clinic' => 'Supranee Clinic', 'phone' => '081-111-2222', 'contact_name' => 'คุณสุ', 'received_date' => '2026-09-25']);
$ins2 = insp_create(['clinic' => 'คลินิกทดสอบ 2', 'phone' => '02-000-0000', 'received_date' => '2026-09-26']);
eq(val('SELECT code FROM sure_inspections WHERE id = ?', [$ins1]), 'SURE-INS001/2026', 'รหัสแรกของปี SURE-INS001/2026');
eq(val('SELECT code FROM sure_inspections WHERE id = ?', [$ins2]), 'SURE-INS002/2026', 'รหัสถัดไป SURE-INS002/2026');
$ins3 = insp_create(['clinic' => 'ปีหน้า', 'phone' => '1', 'received_date' => '2027-01-02']);
eq(val('SELECT code FROM sure_inspections WHERE id = ?', [$ins3]), 'SURE-INS001/2027', 'ปีใหม่เริ่มนับ 001');
eq(insp_find($ins1)['status'], 'received', 'สถานะ: รอข้อมูลเครื่อง');
insp_save_step($ins1, 2, ['site' => 'Supranee Clinic สาขา 1', 'amn_no' => '4892B', 'serial' => '9914-9035-0979', 'device_name' => 'Long Pulse Nd Yag / 755', 'brand' => 'Candela', 'model' => 'GentleMax Pro', 'year_made' => '2013']);
eq(insp_find($ins1)['status'], 'device', 'กรอกข้อมูลเครื่อง → รอช่างตรวจหลังบ้าน');
eq(insp_find($ins1)['receiver_id'], $staff, 'ผู้รับเรื่อง = คนที่บันทึกรับแจ้ง');
eq(insp_find($ins1)['salesco_id'], $staff, 'Sales Co ของงาน = Sales Co คนแรกที่ลงขั้น 2');
// ผู้รับผิดชอบประจำตำแหน่ง (งานประจำ) จนกว่า GM เอาออก
as_user($noperm);
ok(!can_edit_inspect(), 'ก่อนอยู่ในตำแหน่ง: แก้งาน Inspect ไม่ได้');
eq(insp_catalog(), [], 'แคตตาล็อก: งานที่ยังตรวจไม่เสร็จไม่ขึ้น');
throws(function () { insp_list(['status' => '']); }, ForbiddenError::class, 'ไม่อยู่ในตำแหน่ง → เปิดรายการงาน Inspect ไม่ได้ (เห็นแค่แคตตาล็อก)');
throws(function () use ($ins1) { insp_require_visible($ins1); }, ForbiddenError::class, 'ไม่อยู่ในตำแหน่ง → เปิดรายละเอียดงานไม่ได้', 'แคตตาล็อก');
throws(function () use ($ins1) { insp_save_step($ins1, 2, ['serial' => 'X']); }, ForbiddenError::class, 'ดูอย่างเดียว: บันทึกไม่ได้', 'ดูได้อย่างเดียว');
as_user($gm);
$rolesSet = ['receiver' => [$staff], 'salesco' => [$staff, $viewer], 'engineer' => [$noperm]];
insp_set_roles($rolesSet);
$rm = insp_role_members();
ok(count($rm['salesco']) === 2 && isset($rm['engineer'][$noperm]) && isset($rm['receiver'][$staff]), 'ใส่ได้หลายคนต่อตำแหน่ง');
ok($insNote($noperm, 'คุณได้รับมอบหมายเป็น Service Engineer%') === 1 && $insNote($viewer, 'คุณได้รับมอบหมายเป็น Sales Co%') === 1, 'คนที่ได้รับมอบหมายได้รับแจ้งเตือน');
insp_set_roles($rolesSet);
ok($insNote($noperm, 'คุณได้รับมอบหมายเป็น Service Engineer%') === 1, 'บันทึกคนเดิมซ้ำ → ไม่แจ้งซ้ำ');
as_user($noperm);
ok(can_view_inspect() && can_edit_inspect(), 'Service Engineer เห็นงาน Inspect และกรอกได้');
eq(insp_waiting_for($noperm), 1, 'งานที่รอขั้นของช่าง (หน้าแรก)');
eq(array_column(insp_list(['status' => '', 'mine' => '1']), 'id'), [(string) $ins1], 'เฉพาะงานของฉัน = งานที่รอขั้นของฉัน');
insp_save_step($ins1, 2, ['site' => 'Supranee Clinic สาขา 1', 'amn_no' => '4892B', 'serial' => '9914-9035-0979', 'device_name' => 'Long Pulse Nd Yag / 755', 'brand' => 'Candela', 'model' => 'GentleMax Pro', 'year_made' => '2013']);
eq(insp_find($ins1)['salesco_id'], $staff, 'ไม่แบ่งขั้น: ช่างแก้ข้อมูลเครื่อง (ขั้น 2) ได้ — Sales Co ของงานยังเป็นคนเดิม');
insp_save_step($ins1, 3, ['visit_date' => '2026-09-29', 'backend_condition' => 'เปิดติด ใช้งานได้ 80%']);
eq(insp_find($ins1)['status'], 'visit', 'ช่างนัดวัน + บันทึกสภาพหลังบ้าน → รอตรวจหน้างาน');
eq(insp_find($ins1)['engineer_id'], $noperm, 'Service Engineer คนแรกที่ลงขั้น 3 = ช่างของงานนี้');
$insX = insp_create(['clinic' => 'ช่างรับแจ้งเอง', 'phone' => '1', 'received_date' => '2026-09-26']);
ok(insp_find($insX)['receiver_id'] === $noperm, 'ไม่แบ่งขั้น: ช่างรับแจ้งงานใหม่ (ขั้น 1) ได้');
insp_cancel($insX, 'ทดสอบ');
ok(insp_find($insX)['status'] === 'cancelled', 'ช่างยกเลิกงานได้');
as_user($viewer);
ok(can_edit_inspect(), 'Sales Co กรอกได้ทุกขั้นเหมือนกัน');
eq(insp_waiting_for($viewer), 2, 'Sales Co: งานที่รอข้อมูลเครื่อง');
as_user($staff);
$ins4 = insp_create(['clinic' => 'คลินิกตำแหน่ง', 'phone' => '02-222-2222', 'received_date' => '2026-09-27']);
$i4 = insp_find($ins4);
ok($insNote($viewer, 'งาน Inspect ใหม่: ' . $i4['code']) === 1 && $insNote($staff, 'งาน Inspect ใหม่: ' . $i4['code']) === 0, 'รับแจ้งใหม่ → แจ้ง Sales Co ทุกคนในตำแหน่ง (ไม่แจ้งคนที่ทำรายการ)');
ok($i4['salesco_id'] === null && $i4['engineer_id'] === null && $i4['status'] === 'received', 'งานใหม่ยังไม่มีผู้รับผิดชอบขั้น 2–4');
as_user($viewer);
insp_save_step($ins4, 2, ['serial' => 'ROLE-001']);
eq(insp_find($ins4)['salesco_id'], $viewer, 'บันทึกชื่อ Sales Co ที่ลงขั้น 2');
ok($insNote($noperm, 'ข้อมูลเครื่องครบแล้ว: ' . $i4['code']) === 1, 'ข้อมูลเครื่องครบ → แจ้ง Service Engineer ในตำแหน่ง');
insp_save_step($ins4, 3, ['backend_condition' => 'Sales Co กรอกแทนช่าง']);
ok(insp_find($ins4)['status'] === 'visit' && insp_find($ins4)['engineer_id'] === null, 'ไม่แบ่งขั้น: Sales Co กรอกขั้น 3 แทนได้ — งานยังรอช่างรับ');
as_user($manager);
insp_save_step($ins4, 3, ['backend_condition' => 'Manager แก้']);
ok(insp_find($ins4)['engineer_id'] === null, 'Manager กรอกแทนก็ไม่ถูกนับเป็นช่างของงาน');
eq(insp_waiting_for($noperm), 2, 'ช่าง: งานของตัวเองที่รอตรวจหน้างาน + งานที่ยังไม่มีช่างรับ');
q('UPDATE sure_inspections SET engineer_id = ? WHERE id = ?', [$staff, $ins4]);
eq(insp_waiting_for($noperm), 1, 'งานที่ช่างคนอื่นรับไปแล้ว ไม่นับเป็นงานรอของช่างคนนี้');
q('UPDATE sure_inspections SET engineer_id = NULL WHERE id = ?', [$ins4]);
// เอาออกจากตำแหน่ง → หายทันที
as_user($gm);
insp_set_roles(['receiver' => [$staff], 'salesco' => [$staff], 'engineer' => []]);
as_user($noperm);
ok(can_view_inspect() && !can_edit_inspect(), 'เอาออกจากตำแหน่ง → เหลือดูอย่างเดียว');
throws(function () use ($ins4) { insp_save_step($ins4, 3, ['visit_date' => '2026-10-01']); }, ForbiddenError::class, 'เอาออกแล้วบันทึกไม่ได้');
eq(insp_waiting_for($noperm), 0, 'เอาออกแล้วไม่มีงานรอ');
as_user($viewer);
ok(!can_edit_inspect() && insp_catalog() === [], 'Sales Co ที่ถูกเอาออก → เห็นแค่แคตตาล็อก (งานที่ยังตรวจไม่เสร็จไม่ขึ้น)');
as_user($staff);
insp_cancel($ins4, 'ทดสอบ');
// 2.6: ลบทั้งงาน = GM เท่านั้น แล้วรันเลขถอย (งานที่ใหม่กว่าในปีเดียวกันเลื่อนรหัสขึ้นมาแทน)
$ins5 = insp_create(['clinic' => 'ลงผิด', 'phone' => '1', 'received_date' => '2026-09-28']);
$i5 = insp_find($ins5);
throws(function () use ($ins5) { insp_delete($ins5); }, ForbiddenError::class, 'พนักงานลบงานไม่ได้ (GM เท่านั้น)');
as_user($manager);
throws(function () use ($ins5) { insp_delete($ins5); }, ForbiddenError::class, 'Manager ที่ไม่ใช่ GM ลบงานไม่ได้', 'GM');
as_user($gm);
$fid = db_insert('sure_files', ['owner_type' => 'cost', 'owner_id' => (string) $ins5, 'purpose' => 'signed', 'stored_name' => str_repeat('0', 31) . 'd', 'orig_name' => 'x.pdf', 'mime' => 'application/pdf', 'size' => 1]);
$fakeFile = file_path(file_find((int) $fid));
@mkdir(dirname($fakeFile), 0775, true);
file_put_contents($fakeFile, 'x');
[$dc, $moved] = insp_delete($ins5);
ok($dc === $i5['code'] && $moved === [] && insp_find($ins5) === null, 'GM ลบงานล่าสุดของปี (แม้แนบเอกสารเซ็นแล้ว) → ไม่มีงานต้องเลื่อน');
eq((int) val("SELECT COUNT(*) FROM notifications WHERE link = ?", [url('inspect.view', ['id' => $ins5])]), 0, 'ลบแจ้งเตือนของงานที่ลบไปด้วย');
eq((int) val("SELECT COUNT(*) FROM sure_files WHERE owner_type = 'cost' AND owner_id = ?", [(string) $ins5]), 0, 'ลบไฟล์แนบของงานที่ลบไปด้วย');
ok(!is_file($fakeFile), 'ลบไฟล์จริงในเครื่องด้วย');
as_user($staff);
$ins5 = insp_create(['clinic' => 'งานจริง', 'phone' => '1', 'received_date' => '2026-09-28']);
eq(insp_find($ins5)['code'], $i5['code'], 'งานถัดไปใช้รหัสเดิม ' . $i5['code']);
$insA = insp_create(['clinic' => 'งานถัดไป A', 'phone' => '1', 'received_date' => '2026-09-29']);
$insB = insp_create(['clinic' => 'งานถัดไป B', 'phone' => '1', 'received_date' => '2026-09-29']);
$code5 = insp_find($ins5)['code'];
$codeA = insp_find($insA)['code'];
$codeB = insp_find($insB)['code'];
notify($manager, 'inspect', 'ทดสอบรหัส ' . $codeA, 'งาน ' . $codeA, ['inspect.view', ['id' => $insA]]);
$laterThan4 = (int) val('SELECT COUNT(*) FROM sure_inspections WHERE year = 2026 AND seq > ?', [$i4['seq']]);
as_user($gm);
[$dc, $moved] = insp_delete($ins4); // ลบงานตรงกลาง (ยกเลิกไว้แล้ว)
eq($dc, $i4['code'], 'ลบงานตรงกลางของปี ' . $i4['code']);
eq(count($moved), $laterThan4, 'เลื่อนรหัสทุกงานที่ใหม่กว่า (' . $laterThan4 . ' งาน)');
eq($moved[0], [insp_code((int) $i4['seq'] + 1, 2026), $i4['code']], 'งานถัดไปเลื่อนขึ้นมาใช้รหัสที่ลบ');
eq(insp_find($insA)['code'], $code5, 'เลื่อนต่อกัน: ' . $codeA . ' → ' . $code5);
eq(insp_find($insB)['code'], $codeA, 'เลื่อนต่อกัน: ' . $codeB . ' → ' . $codeA);
eq(insp_next_seq(2026), (int) insp_find($insB)['seq'] + 1, 'รหัสถัดไปต่อจากงานล่าสุด (ไม่มีเลขว่าง)');
$seqs = array_map('intval', array_column(all('SELECT seq FROM sure_inspections WHERE year = 2026 ORDER BY seq'), 'seq'));
eq($seqs, range(1, count($seqs)), 'รหัสปี 2026 เรียงต่อกันไม่มีช่องว่าง');
ok((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ? AND body = ?', [$manager, 'ทดสอบรหัส ' . $code5, 'งาน ' . $code5]) === 1, 'ข้อความแจ้งเตือนของงานที่เลื่อนเปลี่ยนเป็นรหัสใหม่');
ok((int) val("SELECT COUNT(*) FROM sure_cost_log WHERE inspection_id = ? AND action = 'renumber' AND note LIKE ?", [$insA, $codeA . ' → ' . $code5 . '%']) === 1, 'บันทึกประวัติการเปลี่ยนรหัส');
as_user($staff);
$ins6 = insp_create(['clinic' => 'ลงผิดมี Cost sheet', 'phone' => '1', 'received_date' => '2026-09-28']);
insp_save_step($ins6, 4, ['onsite_date' => '2026-09-28', 'onsite_condition' => 'x', 'onsite_history' => 'x', 'drive_link' => 'https://drive.google.com/drive/folders/del']);
insp_send($ins6);
as_user($gm);
cost_members_set([$manager]); // 2.11: ผู้รับผิดชอบ Cost sheet (กรอกขั้น SE แทนได้)
as_user($manager);
// 2.10: Manager กรอกขั้น Service Engineer แทนได้ · รายการที่กรอกไว้ไปอยู่ใน Cost sheet (ยังไม่มีราคา)
throws(function () use ($ins6) { cost_start($ins6); }, AppError::class, 'ยังไม่ผ่านขั้น Service Engineer → เริ่ม Cost sheet ไม่ได้', 'Service Engineer');
se_save($ins6, ['items' => ['acc' => [['name' => 'Handpiece 755', 'spec' => 'P/N 7010-1234', 'qty' => '2', 'flag' => 'ต้องซื้อ', 'est' => '50000']], 'refurb' => [['name' => 'ทำสี', 'flag' => 'รอดำเนินการ']]], 'se_note' => 'ข้อมูลเบื้องต้น']);
se_submit($ins6);
cost_start($ins6);
$ci6 = cost_items($ins6);
ok(count($ci6['acc']) === 1 && $ci6['acc'][0]['spec'] === 'P/N 7010-1234' && (float) $ci6['acc'][0]['qty'] === 2.0 && $ci6['acc'][0]['est'] === null, 'รายการจาก Service Engineer อยู่ใน Cost sheet (ราคายังว่าง ให้ Manager ใส่)');
ok(count($ci6['refurb']) === 1, 'SE กรอกงานปรับสภาพแล้ว → ไม่เพิ่มรายการเริ่มต้นซ้ำ');
ok(cost_find($ins6)['status'] === 'draft', 'งานที่มี Cost sheet ร่าง');
as_user($gm);
$codeB2 = insp_find($insB)['code'];
insp_delete($ins6);
ok(cost_find($ins6) === null && (int) val('SELECT COUNT(*) FROM sure_cost_items WHERE inspection_id = ?', [$ins6]) === 0 && (int) val('SELECT COUNT(*) FROM sure_cost_log WHERE inspection_id = ?', [$ins6]) === 0, 'ลบงาน → Cost sheet รายการ และประวัติ ลบตามไปด้วย');
insp_delete($insA);
eq(insp_find($insB)['code'], $code5, 'ลบอีกงาน → ' . $codeB2 . ' เลื่อนเป็น ' . $code5);
insp_delete($insB);
as_user($manager);
insp_cancel($ins5, 'ทดสอบ');
as_user($staff);
throws(function () use ($ins1) { insp_save_step($ins1, 4, ['drive_link' => 'drive.google.com/abc']); }, AppError::class, 'ลิงก์ Drive ต้องเป็น https://', 'https://');
as_user($gm);
$seUser = create_user_raw('se1', null, 'ช่าง SE', 'Passw0rd123', ROLE_EMPLOYEE, false, false, false);
$seInsp = create_user_raw('se2', null, 'ช่าง Inspect', 'Passw0rd123', ROLE_EMPLOYEE, false, false, false);
// 2.11: ผู้กรอก Cost sheet (Service Engineer) แยกจากตำแหน่งผู้รับผิดชอบงาน Inspect
insp_set_roles(['receiver' => [$staff], 'salesco' => [$staff], 'engineer' => [$seInsp]]);
throws(function () use ($seUser) { as_user($GLOBALS['staff']); se_members_set([$seUser]); }, ForbiddenError::class, 'เลือกผู้กรอก Cost sheet (SE) ได้เฉพาะ GM');
as_user($gm);
throws(function () { se_members_set(['not-a-user']); }, AppError::class, 'ผู้กรอกต้องเลือกจากรายชื่อ', 'รายชื่อ');
se_members_set([$seUser]);
eq(array_keys(se_members()), [$seUser], 'GM เลือกผู้กรอก Cost sheet (Service Engineer)');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'คุณเป็นผู้กรอก Cost sheet (Service Engineer) แล้ว'", [$seUser]) === 1, 'ผู้กรอกที่ได้รับเลือกได้รับแจ้ง');
as_user($seInsp);
ok(can_edit_inspect() && !can_se_cost(), 'Service Engineer ในงาน Inspect ไม่ได้สิทธิ์ Cost sheet (Service Engineer) ไปด้วย');
as_user($seUser);
ok(can_se_cost() && !can_edit_inspect(), 'ผู้กรอก Cost sheet (SE) ไม่ได้สิทธิ์งาน Inspect ไปด้วย');
as_user($staff);
$mgrNotesBefore = (int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'พร้อมทำ Cost sheet%'", [$manager]);
// 2.7: ขั้น 4 บันทึกบางส่วนได้ (ให้อีกแผนกมากรอกต่อ) · ส่งไปทำ Cost sheet ได้เมื่อกรอกครบทุกช่อง
$hrBefore = hr_metrics($staff, '2026-01-01', '2026-12-31')['inspections_done'];
insp_save_step($ins1, 4, ['onsite_date' => '2026-09-30', 'onsite_condition' => 'สภาพ 80% Laser head อ่อน', 'drive_link' => 'https://drive.google.com/drive/folders/abc123']);
eq(insp_find($ins1)['status'], 'onsite', 'ขั้น 4 บันทึกบางส่วน (มีลิงก์แล้ว) → ยังไม่ไป Cost sheet');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'พร้อมทำ Cost sheet%'", [$manager]) === $mgrNotesBefore, 'ยังไม่ส่ง → Manager ยังไม่ได้แจ้ง');
throws(function () use ($ins1) { insp_send($ins1); }, AppError::class, 'ส่งไปทำ Cost sheet ทั้งที่ขั้น 4 ยังไม่ครบ → บอกช่องที่ขาด', 'ประวัติการซ่อม (ที่พบหน้างาน)');
eq(insp_steps(insp_find($ins1))[4][1], false, 'แถบขั้นตอน: ขั้น 4 ยังไม่เสร็จจนกว่าจะส่ง');
insp_save_step($ins1, 4, ['onsite_date' => '2026-09-30', 'onsite_condition' => 'สภาพ 80% Laser head อ่อน', 'onsite_history' => 'เปลี่ยน Flashlamp 2024', 'drive_link' => 'https://drive.google.com/drive/folders/abc123']);
eq(insp_find($ins1)['status'], 'onsite', 'กรอกครบแล้วแต่ยังไม่กดส่ง → ยังแก้ได้');
insp_send($ins1);
$sent = insp_find($ins1);
ok($sent['status'] === 'se' && $sent['sent_by'] === $staff && $sent['sent_at'] !== null, '2.10: กดส่ง (ครบทุกช่อง) → รอ Service Engineer กรอกรายการ');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ?", [$seUser, 'กรอกรายการ Cost sheet (Service Engineer): ' . $sent['code']]) === 1, 'ผู้กรอก Cost sheet (SE) ได้รับแจ้งให้กรอกรายการ');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ?", [$seInsp, 'กรอกรายการ Cost sheet (Service Engineer): ' . $sent['code']]) === 0, 'Service Engineer ในงาน Inspect ไม่ได้แจ้ง (แยกกัน)');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'พร้อมทำ Cost sheet%'", [$manager]) === $mgrNotesBefore, 'ยังไม่แจ้ง Manager จนกว่า SE จะส่ง');
throws(function () use ($ins1) { insp_send($ins1); }, AppError::class, 'ส่งซ้ำไม่ได้ (ผู้รับผิดชอบดูได้อย่างเดียวแล้ว)');
// 2.10: ขั้น Service Engineer
throws(function () use ($ins1) { se_save($ins1, ['items' => []]); }, ForbiddenError::class, 'คนที่ไม่ใช่ Service Engineer / Manager กรอกขั้นนี้ไม่ได้');
as_user($seUser);
ok(can_se_cost() && !is_manager() && in_array((string) $ins1, array_column(se_list('todo'), 'id'), true), 'งานขึ้นในรายการรอกรอกของ Service Engineer');
se_save($ins1, ['items' => ['acc' => [['name' => 'Handpiece 755', 'spec' => 'P/N 7010-00-1234', 'qty' => '1', 'flag' => 'ต้องซื้อ', 'est' => '99999', 'real' => '88888']], 'part' => [['name' => '', 'spec' => 'แถวว่าง']]], 'se_note' => 'Laser head อ่อน']);
$si = se_items($ins1);
ok(count($si['acc']) === 1 && count($si['part']) === 0 && $si['acc'][0]['spec'] === 'P/N 7010-00-1234', 'SE บันทึกรายการ + Part No. (แถวไม่มีชื่อไม่บันทึก)');
ok(!array_key_exists('est', $si['acc'][0]) && !array_key_exists('real_amount', $si['acc'][0]), 'รายการที่ SE เห็นไม่มีคอลัมน์ราคา');
ok(!array_intersect(['est', 'real_amount'], array_column(all("SELECT column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sure_se_items'"), 'c'))
    && (int) val('SELECT COUNT(*) FROM sure_cost_items WHERE inspection_id = ?', [$ins1]) === 0, 'รายการของ SE เก็บแยก ไม่มีช่องราคา (ราคาที่แอบส่งมาไม่ถูกบันทึก)');
throws(function () use ($ins1) { se_save($ins1, ['items' => ['acc' => [['name' => 'x', 'flag' => 'ไม่มีตัวเลือกนี้']]]]); }, AppError::class, 'สถานะรายการต้องเลือกจากตัวเลือก');
eq(insp_find($ins1)['status'], 'se', 'บันทึก (ยังไม่ส่ง) → ยังรอ Service Engineer');
as_user($manager);
throws(function () use ($ins1) { cost_start($ins1); }, AppError::class, 'Manager เริ่ม Cost sheet ก่อน SE ส่งไม่ได้', 'Service Engineer');
as_user($seUser);
se_save($ins1, ['items' => [], 'se_note' => 'Laser head อ่อน — อุปกรณ์ / อะไหล่ Manager ประเมินเอง']);
eq(count(array_merge(...array_values(se_items($ins1)))), 0, 'บันทึกใหม่แทนชุดเดิม (เอารายการออกได้)');
se_submit($ins1);
$sent = insp_find($ins1);
ok($sent['status'] === 'ready' && $sent['se_submitted_by'] === $seUser && $sent['se_note'] === 'Laser head อ่อน — อุปกรณ์ / อะไหล่ Manager ประเมินเอง', 'SE กดส่ง → พร้อมทำ Cost sheet');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'พร้อมทำ Cost sheet%'", [$manager]) === $mgrNotesBefore + 1, 'Manager ได้รับแจ้งว่าพร้อมทำ Cost sheet (หลัง SE ส่ง)');
throws(function () use ($ins1) { se_save($ins1, ['items' => []]); }, AppError::class, 'ส่งแล้วแก้ไม่ได้', 'แก้ไม่ได้');
throws(function () use ($ins1) { se_submit($ins1); }, AppError::class, 'ส่งซ้ำไม่ได้');
ok(in_array((string) $ins1, array_column(se_list('done'), 'id'), true) && !in_array((string) $ins1, array_column(se_list('todo'), 'id'), true), 'งานย้ายไปแท็บ "ส่งแล้ว"');
throws(function () use ($ins1) { cost_start($ins1); }, ForbiddenError::class, 'Service Engineer เปิด Cost sheet ของ Manager ไม่ได้');
// SE กรอก → Manager ใส่ราคา → SE ยังเห็นแค่รายการที่ตัวเองกรอก ไม่เห็นราคา
as_user($staff);
$ins8 = insp_create(['clinic' => 'ทดสอบขั้น SE', 'phone' => '1', 'received_date' => '2026-10-02']);
insp_save_step($ins8, 4, ['onsite_date' => '2026-10-02', 'onsite_condition' => 'x', 'onsite_history' => 'x', 'drive_link' => 'https://drive.google.com/drive/folders/se8']);
insp_send($ins8);
as_user($seUser);
se_save($ins8, ['items' => ['part' => [['name' => 'Flashlamp', 'spec' => 'P/N FL-200', 'qty' => '2', 'flag' => 'จำเป็น']]]]);
se_submit($ins8);
as_user($manager);
cost_start($ins8);
$p8 = cost_items($ins8)['part'][0];
cost_save($ins8, ['buy_est' => '100000', 'items' => ['part' => [['id' => $p8['id'], 'name' => 'Flashlamp', 'spec' => 'P/N FL-200', 'qty' => '2', 'est' => '45678', 'flag' => 'จำเป็น'], ['name' => 'อะไหล่ที่ Manager เพิ่ม', 'qty' => '1', 'est' => '1000']]]]);
eq((float) cost_items($ins8)['part'][0]['est'], 45678.0, 'Manager ใส่ราคาให้รายการที่ SE กรอก');
as_user($seUser);
$si8 = se_items($ins8);
ok(count($si8['part']) === 1 && $si8['part'][0]['name'] === 'Flashlamp' && !array_key_exists('est', $si8['part'][0]) && strpos(json_encode($si8), '45678') === false, 'SE เห็นเฉพาะรายการที่ตัวเองกรอก ไม่เห็นราคา / รายการที่ Manager เพิ่ม');
throws(function () use ($ins8) { cost_save($ins8, []); }, ForbiddenError::class, 'Service Engineer แก้ Cost sheet ของ Manager ไม่ได้');
as_user($gm);
insp_delete($ins8);
ok((int) val('SELECT COUNT(*) FROM sure_se_items WHERE inspection_id = ?', [$ins8]) === 0, 'ลบงาน → รายการของ SE ลบตามไปด้วย');
as_user($staff);
eq(hr_metrics($staff, '2026-01-01', '2026-12-31')['inspections_done'], $hrBefore + 1, 'HR: งานตรวจเครื่องเสร็จนับเมื่อกดส่งไปทำ Cost sheet');
ok(count(insp_list(['status' => 'done', 'q' => '9914-9035'])) === 1, 'ค้นหางานด้วย Serial (ตัวกรอง "ตรวจครบแล้ว")');
ok(count(insp_list(['status' => 'open', 'q' => '9914-9035'])) === 0, 'ตัวกรอง "กำลังตรวจ" ไม่รวมงานที่บันทึกครบ 4 ขั้นแล้ว');
ok(count(insp_list(['status' => 'all'])) === count(insp_list(['status' => ''])) && count(insp_list(['status' => 'all'])) > count(insp_list(['status' => 'open'])), 'ตัวกรองสถานะ "ทั้งหมด" (all) เห็นทุกงาน รวมงานที่ยกเลิก');
ok(count(insp_list(['status' => '', 'mine' => '1'])) >= 1, 'กรองเฉพาะงานที่มอบหมายให้ฉัน');
// คนที่ไม่อยู่ในตำแหน่งเห็นแค่แคตตาล็อกเครื่อง: เครื่องที่ตรวจเสร็จแล้ว ข้อมูลเบื้องต้นเท่านั้น
as_user($noperm);
$cat = insp_catalog();
$seen = array_column($cat, 'id');
ok(in_array((string) $ins1, $seen, true) && !in_array((string) $ins2, $seen, true) && !in_array((string) $insX, $seen, true) && !in_array((string) $ins5, $seen, true), 'แคตตาล็อก: เห็นเครื่องที่ตรวจเสร็จแล้ว ไม่เห็นงานที่ยังไม่เสร็จ / ยกเลิก');
eq(array_keys($cat[0]), ['id', 'code', 'device_name', 'brand', 'model', 'year_made', 'price'], 'แคตตาล็อก: มีแค่ข้อมูลเบื้องต้น + ราคาเบื้องต้น (ไม่มีคลินิก เบอร์ Serial สภาพ ประวัติซ่อม ลิงก์ ต้นทุน)');
eq($cat[0]['price'], null, 'แคตตาล็อก: Cost sheet ยังไม่อนุมัติ → รอราคา');
ok($cat[0]['device_name'] === 'Long Pulse Nd Yag / 755' && $cat[0]['model'] === 'GentleMax Pro' && $cat[0]['year_made'] === '2013', 'แคตตาล็อก: ชื่อเครื่อง รุ่น ปีผลิต');
eq(insp_catalog(['q' => 'Supranee']), [], 'แคตตาล็อก: ค้นด้วยชื่อคลินิกไม่ได้ (ไม่รั่ว)');
eq(insp_catalog(['q' => '9914-9035']), [], 'แคตตาล็อก: ค้นด้วย Serial ไม่ได้');
eq(count(insp_catalog(['q' => 'GentleMax'])), 1, 'แคตตาล็อก: ค้นด้วยรุ่นได้');
throws(function () use ($ins1) { insp_require_visible($ins1); }, ForbiddenError::class, 'แคตตาล็อก: เปิดรายละเอียดงานไม่ได้ แม้ตรวจเสร็จแล้ว', 'แคตตาล็อก');
throws(function () use ($ins1) { insp_save_step($ins1, 4, ['onsite_condition' => 'แก้']); }, ForbiddenError::class, 'แคตตาล็อก: แก้ไม่ได้', 'ดูได้อย่างเดียว');
as_user($staff);
throws(function () use ($ins1) { cost_start($ins1); }, ForbiddenError::class, 'พนักงานเปิด Cost sheet ไม่ได้');

section('Cost sheet: คำนวณตามแบบฟอร์ม Excel');
as_user($gm);
eq(array_keys(cost_members()), [$manager], '2.11: GM เลือกผู้รับผิดชอบ Cost sheet');
throws(function () use ($staff) { cost_members_set([$staff]); }, AppError::class, 'ผู้รับผิดชอบ Cost sheet ต้องเป็น Manager', 'Manager');
$apprEmail = COST_APPROVER_EMAIL;
$pongsak = create_user_raw('pongsak', $apprEmail, 'Pongsak', 'Passw0rd123', ROLE_MANAGER, true, true, false);
cost_members_set([$manager, $pongsak]);
eq(array_keys(cost_members()), [$manager, $pongsak], '2.11: ผู้รับผิดชอบ Cost sheet ได้หลายคน');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'คุณเป็นผู้รับผิดชอบ Cost sheet แล้ว'", [$pongsak]) === 1, 'ผู้รับผิดชอบที่เพิ่มใหม่ได้รับแจ้ง');
throws(function () use ($pongsak) { as_user($GLOBALS['manager']); cost_members_set([$pongsak]); }, ForbiddenError::class, 'เลือกผู้รับผิดชอบ Cost sheet ได้เฉพาะ GM');
$mgrX = create_user_raw('mgrx', 'mgrx@example.test', 'Manager ไม่ได้รับมอบหมาย', 'Passw0rd123', ROLE_MANAGER, true, true, false);
as_user($mgrX);
ok(!can_cost() && !is_cost_approver() && !can_se_cost(), '2.11: Manager ที่ไม่ได้รับมอบหมาย ไม่เห็น Cost sheet');
throws(function () use ($ins1) { cost_start($ins1); }, ForbiddenError::class, 'Manager ที่ไม่ได้รับมอบหมาย เปิด Cost sheet ไม่ได้');
throws(function () use ($ins1) { cost_pdf([$ins1], 'x.pdf', 'S'); }, ForbiddenError::class, 'Manager ที่ไม่ได้รับมอบหมาย เปิด PDF ไม่ได้');
eq(cost_link_options(), [], 'Manager ที่ไม่ได้รับมอบหมาย ไม่เห็นรายการ Cost sheet ในหน้าต้นทุนเครื่อง');
as_user($gm);
throws(function () use ($ins2) { cost_start($ins2); }, AppError::class, 'งานที่ช่างยังไม่ตรวจหน้างาน → ยังทำ Cost sheet ไม่ได้', 'กรอกขั้น 4 ให้ครบ');
as_user($manager);
$c = cost_start($ins1);
eq($c['brand'] . ' ' . $c['model'] . ' ' . $c['serial'], 'Candela GentleMax Pro 9914-9035-0979', 'เริ่ม Cost sheet ดึงข้อมูลเครื่องจากงาน Inspect');
eq(count(cost_items($ins1)['refurb']), 7, 'ค่าปรับสภาพมีแถวตั้งต้น 7 รายการตามแบบฟอร์ม');
eq(insp_find($ins1)['status'], 'costing', 'สถานะ: กำลังทำ Cost sheet');
$refurb = cost_items($ins1)['refurb'];
$post = ['buy_est' => '1,000,000', 'ship_est' => '0', 'tax_est' => '0', 'other_est' => '50,000', 'margin_est' => '50', 'target_price' => '1,950,000', 'cond' => 'ใช้งานได้บางส่วน',
    'risks' => ['อะไหล่ราคาสูง', 'ต้องทดสอบเพิ่ม', 'ค่าแปลก'], 'recommend' => 'ต่อรองราคา', 'device_name' => 'Long Pulse Nd Yag / 755', 'brand' => 'Candela', 'model' => 'GentleMax Pro',
    'serial' => '9914-9035-0979', 'amn' => '4892B', 'year_made' => '2013', 'source' => 'Supranee Clinic', 'assessors' => 'Pongsak / Jeerapong', 'cond_note' => '80 %',
    'items' => [
        'acc' => [['name' => 'Stabilizer 8 K', 'qty' => '1', 'est' => '15800', 'flag' => 'ต้องซื้อ'], ['name' => 'Maintenance 1 ปี', 'qty' => '1', 'est' => '11200', 'flag' => 'ต้องซื้อ'], ['name' => '', 'qty' => '5', 'est' => '9']],
        'part' => [['name' => 'Assy, Laser Head, Alex, Picowa', 'spec' => '7122-00-9786', 'qty' => '1', 'est' => '527571', 'flag' => 'จำเป็น'], ['name' => '12/15/18 LENS CARTRIDGE', 'spec' => '7122-00-9552', 'qty' => '1', 'est' => '20782'],
            ['name' => 'DHP TURNING MIRROR ASSY', 'qty' => '1', 'est' => '19700'], ['name' => 'Sapphire Window Kit Assy', 'qty' => '1', 'est' => '8935.5'], ['name' => 'eye Sheild', 'qty' => '1', 'est' => '2254'],
            ['name' => 'SIDE FILTER', 'qty' => '1', 'est' => '17130'], ['name' => 'PRO SERIES DI CARTRIDGE/ FILTER', 'qty' => '1', 'est' => '14471'], ['name' => 'DCD', 'spec' => 'Fin101110', 'qty' => '7', 'est' => '2930.2', 'flag' => 'แนะนำ']],
        'refurb' => array_map(function ($r) { return ['id' => $r['id'], 'name' => $r['name'], 'spec' => $r['spec'], 'est' => $r['name'] === 'อื่น ๆ' ? '50000' : '', 'flag' => 'รอดำเนินการ']; }, $refurb),
    ]];
cost_save($ins1, $post);
$c = cost_find($ins1);
$it = cost_items($ins1);
$calc = cost_calc($c, $it);
eq(count($it['acc']), 2, 'แถวที่ไม่มีชื่อรายการไม่ถูกบันทึก');
eq($c['risks'], 'อะไหล่ราคาสูง|ต้องทดสอบเพิ่ม', 'ความเสี่ยงหลักรับเฉพาะตัวเลือกของแบบฟอร์ม');
eq($calc['sections']['acc']['est'], 27000.0, 'รวมค่าอุปกรณ์เพิ่ม 27,000 (ตามไฟล์ Excel)');
eq($calc['sections']['part']['lines'][7]['line_est'], 20511.4, 'DCD 7 × 2,930.20 = 20,511.40');
eq($calc['sections']['part']['est'], 631354.9, 'รวมค่าอะไหล่ = จำนวน × ราคาต่อหน่วยทุกแถว');
eq($calc['sections']['refurb']['est'], 50000.0, 'รวมค่าปรับสภาพ 50,000');
eq($calc['est']['total'], 1758354.9, 'ต้นทุนรวม (ประเมิน)');
eq($calc['est']['price'], 2637532.35, 'ราคาขายแนะนำก่อน VAT = ต้นทุนรวม × 1.5');
eq($calc['est']['vat'], 184627.2645, 'VAT 7%');
eq($calc['est']['price_vat'], 2822159.6145, 'ราคาขายแนะนำรวม VAT');
eq($calc['profit_est'], 191645.1, 'กำไรคาดการณ์ = ราคาขายเป้าหมาย − ต้นทุนรวม');
eq(round($calc['profit_est_pct'], 2), 9.83, 'กำไรคาดการณ์ %');
eq($calc['real']['total'], null, 'ยังไม่มีราคาจริง → แสดง —');
as_user($mgrX);
throws(function () use ($ins1) { cost_approve($ins1, '1950000', null); }, ForbiddenError::class, 'Manager ที่ไม่ใช่ผู้รับผิดชอบ อนุมัติไม่ได้', 'Pongsak');
throws(function () use ($ins1, $post) { cost_save($ins1, $post); }, ForbiddenError::class, 'Manager ที่ไม่ใช่ผู้รับผิดชอบ แก้ Cost sheet ไม่ได้');
as_user($manager);
cost_submit($ins1);
eq(cost_find($ins1)['status'], 'submitted', 'ส่งให้ผู้อนุมัติ');
eq(insp_find($ins1)['status'], 'submitted', 'สถานะงาน: รออนุมัติราคา');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'ขออนุมัติราคา%'", [$pongsak]) === 1, 'ผู้อนุมัติได้รับแจ้งเตือน');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'ขออนุมัติราคา%'", [$gm]) === 1, '2.7: GM (ผู้อนุมัติอัตโนมัติ) ได้รับแจ้งขออนุมัติด้วย');
as_user($gm);
ok(is_cost_approver() && cost_approver_label() === user_name($manager) . ', ' . user_name($pongsak) . ' หรือ GM', '2.7 / 2.11: GM เป็นผู้อนุมัติอัตโนมัติ คู่กับผู้รับผิดชอบ Cost sheet ทุกคน');
as_user($mgrX);
ok(!is_cost_approver(), 'Manager ที่ไม่ได้รับมอบหมายไม่ใช่ผู้อนุมัติ');
as_user($manager);
ok(is_cost_approver(), '2.11: ผู้รับผิดชอบ Cost sheet ทุกคนอนุมัติได้');
cost_save($ins1, array_merge($post, ['items' => []])); // 2.6: รออนุมัติ — ยังแก้ได้จนกว่าจะแนบเอกสารที่เซ็น
eq(cost_find($ins1)['status'], 'submitted', 'รออนุมัติ: Manager ยังแก้ Cost sheet ได้ (สถานะไม่เปลี่ยน)');
throws(function () use ($ins1) { insp_delete($ins1); }, ForbiddenError::class, 'Manager ที่ไม่ใช่ GM ลบงานไม่ได้', 'GM');
as_user($staff);
throws(function () use ($ins1) { insp_save_step($ins1, 2, ['serial' => 'X']); }, AppError::class, 'ผู้รับผิดชอบ: บันทึกครบ 4 ขั้นแล้ว → ดูได้อย่างเดียว', 'ดูได้อย่างเดียว');
ok(insp_require_visible($ins1)['id'] == $ins1, 'ผู้รับผิดชอบยังเปิดดูงานที่ส่งไป Cost sheet แล้วได้');
as_user($pongsak);
throws(function () use ($ins1) { cost_reject($ins1, ''); }, AppError::class, 'ตีกลับต้องมีเหตุผล', 'เหตุผล');
cost_reject($ins1, 'ขอใบเสนอราคาอะไหล่ Laser head เพิ่ม');
eq(cost_find($ins1)['status'], 'draft', 'ตีกลับ → กลับเป็นร่าง');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'ตีกลับ Cost sheet%'", [$manager]) === 1, 'ผู้ส่งได้รับแจ้งว่าถูกตีกลับ');
throws(function () use ($ins1) { cost_approve($ins1, '0', null); }, AppError::class, 'ราคาที่อนุมัติต้องมากกว่า 0');
cost_approve($ins1, '1,950,000', 'อนุมัติให้ขายตามราคาเป้าหมาย');
$c = cost_find($ins1);
ok($c['status'] === 'approved' && $c['approved_by'] === $pongsak && $c['approved_price'] === '1950000.00', 'อนุมัติ: ผู้อนุมัติ + ราคาขาย');
$calcA = cost_calc($c, cost_items($ins1));
ok($calcA['approved_ex'] === 1822429.91 && abs($calcA['profit_est'] - 64075.01) < 0.01, '2.7.1: ราคาที่อนุมัติรวม VAT → กำไรคาดการณ์คิดจากราคาก่อน VAT (1,950,000 / 1.07 − 1,758,354.90)');
ok($c['signature'] === null && json_decode((string) $c['snapshot'], true)['est']['total'] == 1758354.9, 'อนุมัติได้โดยไม่ต้องวาดลายเซ็น (เซ็นบนกระดาษ) และเก็บสำเนาตัวเลขประเมิน ณ เวลาที่อนุมัติ');
eq(insp_find($ins1)['status'], 'approved', 'สถานะงาน: อนุมัติแล้ว');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'อนุมัติแล้ว%'", [$gm]) === 1, 'GM ได้รับแจ้งเมื่ออนุมัติ');
as_user($manager);
cost_save($ins1, array_merge($post, ['items' => []])); // 2.6: อนุมัติแล้วแต่ยังไม่แนบเอกสารที่เซ็น → ยังแก้ได้
ok(cost_find($ins1)['status'] === 'approved' && (int) val("SELECT COUNT(*) FROM sure_cost_log WHERE inspection_id = ? AND action = 'edit_approved'", [$ins1]) === 1, 'อนุมัติแล้ว (ยังไม่เซ็น): Manager แก้ได้ สถานะยังอนุมัติ + บันทึกประวัติ');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'แก้ Cost sheet หลังอนุมัติ%'", [$pongsak]) === 1, 'แก้หลังอนุมัติ → แจ้งผู้อนุมัติ');
as_user($pongsak);
cost_approve($ins1, '1,950,000', 'ยืนยันราคาเดิม');
ok(cost_find($ins1)['approved_price'] === '1950000.00' && (int) val("SELECT COUNT(*) FROM sure_cost_log WHERE inspection_id = ? AND action = 'reapprove'", [$ins1]) === 1, 'ผู้อนุมัติแก้ราคาที่อนุมัติได้ก่อนแนบเอกสารที่เซ็น');
$pdf = cost_pdf([$ins1], 'test.pdf', 'S');
ok(strpos($pdf, '%PDF') === 0 && strlen($pdf) > 20000, 'สร้าง PDF ของ Cost sheet ที่อนุมัติแล้ว');
$pdfFile = sys_get_temp_dir() . '/sure-cs-' . getmypid() . '.pdf';
file_put_contents($pdfFile, $pdf);
$txt = (string) shell_exec('pdftotext -layout ' . escapeshellarg($pdfFile) . ' - 2>/dev/null');
// mPDF ใส่ zero-width space ระหว่างคำไทย และวางวรรณยุกต์ด้วย glyph ตำแหน่งพิเศษ (Private Use) — ตัดทิ้งทั้งสองฝั่งก่อนเทียบข้อความ
$plain = function ($t) { return preg_replace('/[\x{200B}\x{E000}-\x{F8FF}\x{0E31}\x{0E34}-\x{0E3A}\x{0E47}-\x{0E4E}\s]/u', '', $t); }; // 2.7: ฟอนต์ใหม่ — ตัดสระบน/ล่าง วรรณยุกต์ และช่องว่างที่ pdftotext แทรก
$txt = $plain($txt);
if ($txt !== '') {
    foreach (['ประเมินต้นทุนเครื่องมือแพทย์', '1) ข้อมูลเครื่องมือแพทย์', '8) ผลการประเมิน', '7) สูตร', 'SURE-INS001/2026', '1,758,354.90', '1,950,000.00', 'Pongsak', 'ลงช', 'ผู้ประเมิน', 'ผู้อนุมัติ', 'วันที่ ........'] as $needle) {
        ok(strpos($txt, $plain($needle)) !== false, 'PDF มี "' . $needle . '"');
    }
}
if (getenv('KEEP_PDF')) copy($pdfFile, getenv('KEEP_PDF'));

section('Cost sheet: แนบเอกสารอนุมัติที่ผู้บริหารเซ็นบนกระดาษแล้ว');
$unsignedBefore = cost_unsigned_count();
ok($unsignedBefore >= 1 && in_array($ins1, array_map('intval', array_column(cost_list(['signed' => '0']), 'id')), true), 'อนุมัติแล้วยังไม่แนบเอกสาร → อยู่ในรายการ "รอแนบเอกสารที่เซ็น"');
throws(function () use ($ins2, $pdfFile) { cost_attach_signed_path($ins2, $pdfFile, 'x.pdf'); }, NotFoundError::class, 'Cost sheet ที่ยังไม่เริ่ม → แนบไม่ได้');
as_user($staff);
throws(function () use ($ins1, $pdfFile) { cost_attach_signed_path($ins1, $pdfFile, 'x.pdf'); }, ForbiddenError::class, 'พนักงานแนบเอกสารเซ็นไม่ได้');
as_user($manager);
$signed = cost_attach_signed_path($ins1, $pdfFile, 'ใบอนุมัติ SURE-INS001 เซ็นแล้ว.pdf');
ok($signed['mime'] === 'application/pdf' && is_file(file_path($signed)) && count(cost_signed_docs($ins1)) === 1, 'Manager แนบ PDF ที่สแกนแล้ว');
eq(cost_unsigned_count(), $unsignedBefore - 1, 'แนบแล้ว → ไม่อยู่ในรายการรอเอกสาร');
eq((int) cost_list(['q' => 'SURE-INS001'])[0]['signed_docs'], 1, 'รายการ Cost sheet นับเอกสารที่เซ็น');
$zipTmp = sys_get_temp_dir() . '/sure-zip-' . getmypid() . '.zip';
$zz = new ZipArchive(); $zz->open($zipTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE); $zz->addFromString('a.txt', 'x'); $zz->close();
throws(function () use ($ins1, $zipTmp) { cost_attach_signed_path($ins1, $zipTmp, 'x.zip'); }, AppError::class, 'ไฟล์ ZIP → ไม่รับ (เฉพาะ PDF / รูป)', 'PDF หรือรูปภาพ');
@unlink($zipTmp);
eq(count(cost_signed_docs($ins1)), 1, 'ไฟล์ที่ไม่รับไม่ถูกเก็บไว้');
ok(cost_is_signed($ins1), 'แนบเอกสารที่เซ็นแล้ว → Cost sheet ล็อก');
ok(!cost_can_edit_est(cost_find($ins1)) && cost_can_edit_real(), 'เซ็นแล้ว: ราคาประเมิน / ข้อมูล Cost sheet แก้ไม่ได้ (ผู้รับผิดชอบลงได้แค่ราคาจริง)');
as_user($mgrX);
throws(function () use ($ins1, $post) { cost_save($ins1, array_merge($post, ['items' => []])); }, ForbiddenError::class, 'Manager ที่ไม่ได้รับมอบหมาย แก้ Cost sheet ไม่ได้');
as_user($manager);
throws(function () use ($ins1) { insp_save_step($ins1, 2, ['serial' => 'X']); }, AppError::class, 'เซ็นแล้ว: Manager แก้ข้อมูลงาน Inspect ไม่ได้', 'ล็อก');
as_user($pongsak);
$photoTmp = sys_get_temp_dir() . '/sure-signed-' . getmypid() . '.png';
$im = imagecreatetruecolor(800, 1100); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255)); imagepng($im, $photoTmp);
$signed2 = cost_attach_signed_path($ins1, $photoTmp, 'หน้า2.png');
@unlink($photoTmp);
ok($signed2['mime'] === 'image/jpeg' && count(cost_signed_docs($ins1)) === 2, 'ผู้อนุมัติแนบรูปถ่ายหน้าที่ 2 (ย่อเป็น JPEG)');
ok((int) val("SELECT COUNT(*) FROM sure_cost_log WHERE inspection_id = ? AND action = 'signed'", [$ins1]) === 2, 'บันทึกประวัติการแนบเอกสาร');
throws(function () use ($ins1) { cost_approve($ins1, '2,000,000', null); }, AppError::class, 'เซ็นแล้ว: เปลี่ยนราคาที่อนุมัติไม่ได้', 'ล็อก');
$itAcc = cost_items($ins1)['acc'];
cost_save($ins1, ['buy_real' => '980,000', 'buy_est' => '1', 'items' => ['acc' => [['id' => $itAcc[0]['id'], 'real' => '15,800', 'name' => 'แก้ชื่อไม่ได้'], ['id' => $itAcc[1]['id'], 'real' => '11,200']]]]);
$c = cost_find($ins1);
$calc = cost_calc($c, cost_items($ins1));
ok($c['buy_est'] === '1000000.00' && cost_items($ins1)['acc'][0]['name'] === 'Stabilizer 8 K', 'เซ็นแล้ว: ราคาประเมินและรายการถูกล็อก (แม้ผู้อนุมัติ)');
eq($c['buy_real'], '980000.00', 'เซ็นแล้ว: ผู้อนุมัติยังลงราคาจริงหลังซ่อมได้');
eq($calc['sections']['acc']['real'], 27000.0, 'รวมราคาจริงค่าอุปกรณ์');
// หลังเซ็น PDF ที่ให้โหลด = เอกสารที่เซ็น (PDF ที่สแกน + รูปถ่ายรวมเป็นไฟล์เดียว)
$signedPdf = cost_pdf([$ins1], 'x.pdf', 'S');
$pagesOf = function ($bin) { return preg_match_all('#/Type\s*/Page[^s]#', $bin); };
eq($pagesOf($signedPdf), $pagesOf((string) file_get_contents($pdfFile)) + 1, 'หลังเซ็น: PDF = หน้าของเอกสารที่เซ็น (PDF ที่สแกน + รูปถ่าย 1 หน้า)');
throws(function () use ($signed2) { cost_delete_signed((int) $signed2['id']); }, ForbiddenError::class, 'ผู้อนุมัติ (ผู้แนบไฟล์นี้) ลบเอกสารที่เซ็นไม่ได้ — GM เท่านั้น', 'GM');
as_user($manager);
throws(function () use ($signed2) { cost_delete_signed((int) $signed2['id']); }, ForbiddenError::class, 'Manager ลบเอกสารที่เซ็นไม่ได้ — GM เท่านั้น', 'GM');
as_user($gm);
cost_delete_signed((int) $signed2['id']);
ok(count(cost_signed_docs($ins1)) === 1 && !is_file(file_path($signed2)), 'GM ลบเอกสารได้ (ไฟล์ถูกลบด้วย)');
as_user($pongsak);
@unlink($pdfFile);
as_user($staff);
throws(function () use ($ins1) { cost_pdf([$ins1], 'x.pdf', 'S'); }, ForbiddenError::class, 'พนักงานดาวน์โหลด PDF ไม่ได้');

section('รับเครื่องเข้า SURE (เครื่อง + ต้นทุนเครื่อง)');
as_user($manager);
throws(function () use ($ins1) { cost_merge($ins1, ['cat' => '', 'acq' => 'ซื้อขาด']); }, AppError::class, 'ต้องเลือกหมวดเครื่อง', 'หมวด');
$dev = cost_merge($ins1, ['dev_id' => next_code('D'), 'regdate' => '2026-10-21', 'cat' => 'Laser', 'acq' => 'ซื้อขาด', 'stock' => 'กำลังซ่อม / Refurbish']);
as_user($manager);
$D = ds()['D'][$dev];
ok($D['brand'] === 'Candela' && $D['serial'] === '9914-9035-0979' && $D['evalform'] === 'SURE-INS001/2026' && (float) $D['listprice'] === 1822429.91, 'เครื่องใน SURE: ยี่ห้อ Serial เลขที่แบบฟอร์ม · ราคาตั้งขาย = ราคาที่อนุมัติ (รวม VAT) ถอด VAT (1,950,000 / 1.07)');
$T = ds()['T'][$dev];
eq((float) $T['cost'], 980000.0, 'ต้นทุนรับซื้อใช้ราคาจริงเมื่อมี');
eq((float) $T['refurb'], 27000.0 + 631354.9 + 50000.0, 'ค่าซ่อม = อุปกรณ์ (จริง) + อะไหล่ (ประเมิน) + ปรับสภาพ (ประเมิน)');
eq((float) $T['other'], 50000.0, 'ค่าใช้จ่ายอื่น');
eq(insp_find($ins1)['device_id'], $dev, 'งาน Inspect ผูกกับเครื่องใน SURE');
as_user($noperm);
ok(in_array((string) $ins1, array_column(insp_catalog(), 'id'), true), 'แคตตาล็อก: รับเข้า SURE แล้วแต่ยังไม่ขาย → ยังอยู่ในแคตตาล็อก');
$catPrice = function () use ($ins1) { foreach (insp_catalog() as $r) { if ((int) $r['id'] === (int) $ins1) return $r['price']; } return 'missing'; };
eq((float) $catPrice(), 1950000.0, 'แคตตาล็อก: ราคา = ราคาที่อนุมัติ (รวม VAT แล้ว) — ไม่บวก VAT ซ้ำ');
q('UPDATE sure_devices SET listprice = ? WHERE id = ?', ['1990000', $dev]);
eq((float) $catPrice(), 2129300.0, 'แคตตาล็อก: แก้ราคาตั้งขายใน SURE (ก่อน VAT) → ราคาในแคตตาล็อกตาม (× 1.07)');
q('UPDATE sure_devices SET listprice = ? WHERE id = ?', ['1822429.91', $dev]);
eq(count(insp_catalog(['price' => '0'])) + count(insp_catalog(['price' => '1'])), count(insp_catalog()), 'แคตตาล็อก: กรอง "มีราคาแล้ว" + "รอราคา" ครบทุกเครื่อง');
ok(in_array((string) $ins1, array_column(insp_catalog(['price' => '1']), 'id'), true), 'แคตตาล็อก: กรอง "มีราคาแล้ว"');
as_user($gm);
ok(in_array((string) $ins1, array_column(insp_catalog(), 'id'), true), 'แคตตาล็อก: GM / Manager ก็เห็น');
as_user($noperm);
q('UPDATE sure_devices SET stock = ? WHERE id = ?', ['ตัดจำหน่าย', $dev]);
ok(!in_array((string) $ins1, array_column(insp_catalog(), 'id'), true), 'แคตตาล็อก: เครื่องที่ตัดจำหน่ายไม่ขึ้น');
q('UPDATE sure_devices SET stock = ? WHERE id = ?', ['กำลังซ่อม / Refurbish', $dev]);
$soCat = 'SO' . substr((string) time(), -5);
q("INSERT INTO sure_sales (id, date, status, dev, cust, branch, channel, sales, price, created_at, updated_at) SELECT ?, '2026-10-25', 'มัดจำ / จองแล้ว', ?, c.id, b.id, 'ขายตรง', 'Sales Executive 1', 1, ?, ? FROM sure_customers c JOIN sure_branches b ON b.cust = c.id LIMIT 1", [$soCat, $dev, now6(), now6()]);
ok(!in_array((string) $ins1, array_column(insp_catalog(), 'id'), true), 'แคตตาล็อก: เครื่องที่มีการขายแล้วไม่ขึ้น');
q('UPDATE sure_sales SET status = ? WHERE id = ?', [SURE_CANCELLED, $soCat]);
ok(in_array((string) $ins1, array_column(insp_catalog(), 'id'), true), 'แคตตาล็อก: ยกเลิกการขาย → กลับมาในแคตตาล็อก');
q('DELETE FROM sure_sales WHERE id = ?', [$soCat]);
as_user($manager);
throws(function () use ($ins1) { cost_merge($ins1, ['cat' => 'Laser', 'acq' => 'ซื้อขาด']); }, AppError::class, 'รับเข้าซ้ำไม่ได้', 'รับเข้า SURE แล้ว');
as_user($gm);
throws(function () use ($ins1) { insp_delete($ins1); }, AppError::class, 'งานที่ลิงก์กับเครื่องใน SURE แล้ว → GM ก็ลบไม่ได้ (ลบเครื่องก่อน)', 'ลิงก์กับเครื่อง');
as_user($pongsak);
cost_save($ins1, ['buy_real' => '960,000', 'items' => []]);
as_user($manager);
eq((float) ds()['T'][$dev]['cost'], 960000.0, 'ผู้อนุมัติแก้ราคาจริง → ต้นทุนใน SURE อัปเดตตาม');
ok(!function_exists('cost_reopen'), '2.6: ไม่มีปุ่ม "เปิดแก้ไขใหม่" (แก้ได้จนกว่าจะแนบเอกสารที่เซ็น)');
$histCount = array_count_values(array_column(cost_history($ins1), 'action'));
ksort($histCount);
eq($histCount, ['approve' => 1, 'edit_approved' => 1, 'merge' => 1, 'reapprove' => 1, 'reject' => 1, 'se_submit' => 1, 'signed' => 2, 'signed_del' => 1, 'submit' => 1],
    'ประวัติ: ส่ง ตีกลับ อนุมัติ แก้หลังอนุมัติ แก้ราคาที่อนุมัติ แนบ/ลบเอกสารที่เซ็น รับเข้า SURE ครบทุกครั้ง');

section('ต้นทุนเครื่องดึงจาก Cost sheet (ลิงก์กัน)');
as_user($staff);
$ins7 = insp_create(['clinic' => 'คลินิกลิงก์', 'phone' => '1', 'received_date' => '2026-10-01']);
insp_save_step($ins7, 2, ['serial' => 'LINK-SN-77', 'brand' => 'Lumenis', 'model' => 'M22', 'device_name' => 'IPL']);
insp_save_step($ins7, 4, ['onsite_date' => '2026-10-01', 'onsite_condition' => 'ดี', 'onsite_history' => 'ไม่มี', 'drive_link' => 'https://drive.google.com/drive/folders/link7']);
insp_send($ins7);
throws(function () use ($ins7) { insp_save_step($ins7, 2, ['serial' => 'แก้']); }, AppError::class, 'ผู้รับผิดชอบบันทึกครบ 4 ขั้นแล้ว → แก้ไม่ได้', 'ดูได้อย่างเดียว');
as_user($manager);
se_submit($ins7);
insp_save_step($ins7, 3, ['backend_condition' => 'Manager แก้เพิ่มหลังครบ 4 ขั้น']);
eq(insp_find($ins7)['backend_condition'], 'Manager แก้เพิ่มหลังครบ 4 ขั้น', 'Manager / GM ยังแก้ข้อมูลงาน Inspect ได้ (จนกว่าจะเซ็น Cost sheet)');
cost_start($ins7);
$p7 = ['buy_est' => '300,000', 'other_est' => '20,000', 'margin_est' => '40', 'brand' => 'Lumenis', 'model' => 'M22', 'serial' => 'LINK-SN-77'];
cost_save($ins7, $p7 + ['items' => ['part' => [['name' => 'Lamp', 'qty' => '2', 'est' => '15000']]]]);
cost_submit($ins7);
as_user($pongsak);
cost_approve($ins7, '600,000', null);
as_user($manager);
$devL = rec_save('D', null, ['id' => next_code('D'), 'serial' => 'LINK-SN-77'] + $base['D']);
$opts = cost_link_options();
ok(isset($opts[$ins7]) && $opts[$ins7]['dev'] === $devL, 'ตัวเลือก: Cost sheet ที่อนุมัติแล้ว + เลือกเครื่องที่ Serial ตรงกันให้');
ok(!isset($opts[$ins1]), 'งานที่ลิงก์กับเครื่องอื่นแล้วไม่อยู่ในตัวเลือก');
throws(function () use ($ins2) { cost_save_device_cost(null, ['dev' => 'X', 'cost' => '1'], (string) $ins2); }, AppError::class, 'Cost sheet ที่ยังไม่อนุมัติ → ดึงต้นทุนไม่ได้', 'ยังไม่อนุมัติ');
as_user($staff);
throws(function () use ($ins7, $devL) { cost_save_device_cost(null, ['dev' => $devL, 'cost' => '1'], (string) $ins7); }, ForbiddenError::class, 'พนักงานดึงต้นทุนไม่ได้');
as_user($manager);
cost_save_device_cost(null, ['dev' => $devL, 'cost' => '1', 'refurb' => '', 'other' => '', 'note' => 'ลิงก์'], (string) $ins7);
$T = ds()['T'][$devL];
ok((float) $T['cost'] === 300000.0 && (float) $T['refurb'] === 30000.0 && (float) $T['other'] === 20000.0, 'ต้นทุนเครื่องดึงจาก Cost sheet (ไม่ใช้ค่าที่พิมพ์มา)');
eq(insp_find($ins7)['device_id'], $devL, 'งาน Inspect ลิงก์กับเครื่องนี้แล้ว');
ok(ds()['D'][$devL]['evalform'] === insp_find($ins7)['code'] && (float) ds()['D'][$devL]['listprice'] === 560747.66, 'เครื่องได้เลขที่แบบฟอร์มประเมิน + ราคาตั้งขาย (ก่อน VAT, ช่องที่ว่างอยู่) จาก Cost sheet');
eq((int) cost_linked_inspection($devL)['id'], $ins7, 'หน้าต้นทุนเครื่องรู้ว่าลิงก์กับ Cost sheet ไหน');
cost_save_device_cost($devL, ['dev' => $devL, 'cost' => '5', 'refurb' => '5', 'other' => '5'], null);
eq((float) ds()['T'][$devL]['cost'], 300000.0, 'เครื่องที่ลิงก์แล้ว: แก้ต้นทุนเองไม่ได้ (ดึงจาก Cost sheet เสมอ)');
cost_save($ins7, array_merge($p7, ['buy_est' => '310,000', 'items' => []]));
eq((float) ds()['T'][$devL]['cost'], 310000.0, 'แก้ Cost sheet (ก่อนเซ็น) → ต้นทุนเครื่องที่ลิงก์อัปเดตตาม');
$devM = rec_save('D', null, ['id' => next_code('D'), 'serial' => 'LINK-SN-78'] + $base['D']);
throws(function () use ($ins7, $devM) { cost_save_device_cost(null, ['dev' => $devM, 'cost' => '1'], (string) $ins7); }, AppError::class, 'Cost sheet ที่ลิงก์แล้ว ใช้กับเครื่องอื่นไม่ได้', 'ลิงก์กับเครื่อง');
eq(cost_save_device_cost(null, ['dev' => $devM, 'cost' => '123'], null), $devM, 'ไม่เลือกงาน Inspect → กรอกต้นทุนเองได้ตามเดิม');
eq((float) ds()['T'][$devM]['cost'], 123.0, 'ต้นทุนที่กรอกเอง');

section('แจ้งเตือนบนมือถือ (Web Push): เข้ารหัส RFC 8291 + VAPID + กัน SSRF');
ok(push_supported(), 'เครื่องนี้ส่ง Web Push ได้ (openssl EC + AES-GCM + HKDF)');
// เครื่องผู้รับจำลอง: สร้างกุญแจเอง แล้วถอดรหัสด้วยโค้ดที่เขียนแยกจากตัวส่ง (ตาม RFC 8291 / RFC 8188)
[$uaD, $uaPub] = push_ec_keypair();
$uaAuth = random_bytes(16);
$msg = json_encode(['title' => 'ทดสอบ ภาษาไทย', 'body' => str_repeat('ข', 50)], JSON_UNESCAPED_UNICODE);
$wire = push_encrypt($msg, b64u_enc($uaPub), b64u_enc($uaAuth));
$decrypt = function (string $wire, string $uaD, string $uaPub, string $auth): ?string {
    $salt = substr($wire, 0, 16);
    $rs = unpack('N', substr($wire, 16, 4))[1];
    $idlen = ord($wire[20]);
    $asPub = substr($wire, 21, $idlen);
    $ct = substr($wire, 21 + $idlen);
    if ($rs !== 4096 || $idlen !== 65) return null;
    $priv = openssl_pkey_get_private(push_private_pem($uaD, $uaPub));
    $ecdh = openssl_pkey_derive(openssl_pkey_get_public(push_public_pem($asPub)), $priv, 32);
    $prkKey = hash_hmac('sha256', $ecdh, $auth, true);
    $ikm = substr(hash_hmac('sha256', "WebPush: info\0" . $uaPub . $asPub . "\x01", $prkKey, true), 0, 32);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
    $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
    $plain = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
    if ($plain === false) return null;
    $plain = rtrim($plain, "\0");
    return substr($plain, -1) === "\x02" ? substr($plain, 0, -1) : null;
};
eq($decrypt($wire, $uaD, $uaPub, $uaAuth), $msg, 'ข้อความที่เข้ารหัสถอดกลับได้ตรงทุกไบต์ (RFC 8291 aes128gcm)');
ok($decrypt($wire, $uaD, $uaPub, random_bytes(16)) === null, 'auth secret ผิด → ถอดรหัสไม่ได้');
ok(push_encrypt($msg, b64u_enc($uaPub), b64u_enc($uaAuth)) !== $wire, 'เข้ารหัสแต่ละครั้งได้ผลต่างกัน (salt + กุญแจชั่วคราวใหม่ทุกครั้ง)');
// VAPID: JWT ES256 ตรวจด้วยกุญแจสาธารณะของระบบได้
$hdr = push_vapid_header('https://fcm.googleapis.com/fcm/send/abc');
ok((bool) preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $hdr, $mm), 'หัว Authorization แบบ vapid t=…, k=…');
$claims = json_decode(b64u_dec($mm[2]), true);
ok($claims['aud'] === 'https://fcm.googleapis.com' && $claims['exp'] > time() && $claims['exp'] <= time() + 86400 && $claims['sub'] !== '', 'JWT: aud = origin ของปลายทาง · หมดอายุไม่เกิน 24 ชม. · มี sub');
eq($mm[4], push_public_key(), 'k = กุญแจสาธารณะ VAPID ของระบบ');
$raw = b64u_dec($mm[3]);
$derInt = function ($b) { $b = ltrim($b, "\0"); if (ord($b[0]) & 0x80) $b = "\0" . $b; return "\x02" . chr(strlen($b)) . $b; };
$der = $derInt(substr($raw, 0, 32)) . $derInt(substr($raw, 32));
$der = "\x30" . chr(strlen($der)) . $der;
eq(openssl_verify($mm[1] . '.' . $mm[2], $der, push_public_pem(b64u_dec($mm[4])), OPENSSL_ALGO_SHA256), 1, 'ลายเซ็น ES256 ของ JWT ถูกต้อง');
eq(push_vapid()[0], b64u_dec(push_public_key()), 'กุญแจ VAPID เก็บไว้ใช้ซ้ำ (ไม่สร้างใหม่ทุกครั้ง)');
// กัน SSRF: ส่งได้เฉพาะบริการ Web Push ที่รู้จัก (https)
foreach (['https://fcm.googleapis.com/fcm/send/x', 'https://web.push.apple.com/QO', 'https://updates.push.services.mozilla.com/wpush/v2/x', 'https://wns2-sg2p.notify.windows.com/w/?token=x'] as $okUrl) ok(push_endpoint_ok($okUrl), 'ยอมรับปลายทาง ' . parse_url($okUrl, PHP_URL_HOST));
foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://localhost/x', 'https://evil.com/fcm.googleapis.com', 'https://fcm.googleapis.com.evil.com/x', 'https://fcm.googleapis.com:8443/x',
          'https://user@fcm.googleapis.com/x', 'file:///etc/passwd', 'https://169.254.169.254/latest', 'https://xpush.apple.com/x'] as $badUrl) ok(!push_endpoint_ok($badUrl), 'ปฏิเสธปลายทาง ' . $badUrl);
as_user($staff);
throws(function () use ($uaPub, $uaAuth) { push_subscribe('https://evil.example/push', b64u_enc($uaPub), b64u_enc($uaAuth), 'x'); }, AppError::class, 'สมัครด้วยปลายทางที่ไม่รู้จัก → ไม่รับ', 'ปลายทาง');
throws(function () use ($uaAuth) { push_subscribe('https://fcm.googleapis.com/fcm/send/t1', b64u_enc(str_repeat('a', 65)), b64u_enc($uaAuth), 'x'); }, AppError::class, 'กุญแจของเครื่องไม่ใช่จุดบนเส้นโค้ง → ไม่รับ', 'กุญแจ');
push_subscribe('https://fcm.googleapis.com/fcm/send/t1', b64u_enc($uaPub), b64u_enc($uaAuth), "Mozilla\x01 iPhone");
push_subscribe('https://fcm.googleapis.com/fcm/send/t1', b64u_enc($uaPub), b64u_enc($uaAuth), 'Mozilla iPhone');
eq(push_device_count(), 1, 'สมัครซ้ำเครื่องเดิม → ยังนับ 1 เครื่อง');
as_user($viewer);
push_subscribe('https://fcm.googleapis.com/fcm/send/t1', b64u_enc($uaPub), b64u_enc($uaAuth), 'Mozilla iPhone');
ok(push_device_count($staff) === 0 && push_device_count($viewer) === 1, 'เครื่องเดิมเปลี่ยนคนใช้ → ย้ายเป็นของคนที่เข้าสู่ระบบล่าสุด');
as_user($staff);
push_unsubscribe('https://fcm.googleapis.com/fcm/send/t1');
eq(push_device_count($viewer), 1, 'ยกเลิกได้เฉพาะเครื่องของตัวเอง');
as_user($viewer);
push_unsubscribe('https://fcm.googleapis.com/fcm/send/t1');
eq(push_device_count($viewer), 0, 'ปิดการแจ้งเตือนบนเครื่องนี้');
$pl = json_decode(push_payload('หัวข้อ', str_repeat('ก', 400), '?r=hr.tasks', 77, $viewer), true);
ok($pl['url'] === url('notifications.go', ['id' => 77]) && mb_strlen($pl['body']) === 240 && $pl['tag'] === 'n77' && is_int($pl['badge']), 'ข้อความแจ้งเตือน: กดแล้วเปิดแจ้งเตือนนั้น · ตัดข้อความยาว · มีตัวเลขบนไอคอน');

section('HR: ข้อมูลพนักงาน + ตำแหน่ง + เอกสาร');
as_user($staff);
hr_save_profile($staff, ['nickname' => 'เอ', 'phone' => '081-000-0001', 'position' => 'General Manager', 'staff_name' => 'Sales Executive 1']);
$p = hr_profile($staff);
ok($p['nickname'] === 'เอ' && $p['position'] === null && $p['staff_name'] === null, 'พนักงานแก้ข้อมูลติดต่อได้ แต่ตั้งตำแหน่งเองไม่ได้');
throws(function () use ($viewer) { hr_require_see($viewer); }, ForbiddenError::class, 'พนักงานดูข้อมูลของคนอื่นไม่ได้');
as_user($manager);
throws(function () use ($staff) { hr_require_see($staff); }, ForbiddenError::class, 'Manager ก็ดูข้อมูล HR ของคนอื่นไม่ได้ (เห็นเฉพาะ GM)');
as_user($gm);
hr_save_profile($staff, ['position' => 'Sales Executive', 'staff_name' => 'Sales Executive 1', 'start_date' => '2026-01-05', 'nickname' => 'เอ']);
ok(hr_profile($staff)['position'] === 'Sales Executive' && (int) val('SELECT COUNT(*) FROM hr_history WHERE user_id = ?', [$staff]) === 1, 'GM ตั้งตำแหน่ง → บันทึกในประวัติอัตโนมัติ');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND kind = 'hr'", [$staff]) === 1, 'พนักงานได้รับแจ้งเมื่อ GM ตั้งตำแหน่ง');
throws(function () use ($staff) { hr_save_profile($staff, ['staff_name' => 'ไม่มีชื่อนี้']); }, AppError::class, 'ชื่อในรายการพนักงานต้องมีอยู่จริง');
hr_add_history($staff, ['event_date' => '2026-04-05', 'title' => 'ผ่านทดลองงาน']);
eq(count(hr_history($staff)), 2, 'GM เพิ่มประวัติการทำงาน');
$tmpDoc = sys_get_temp_dir() . '/sure-doc-' . getmypid() . '.pdf';
file_put_contents($tmpDoc, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
$doc = file_store_path($tmpDoc, 'สัญญาจ้าง.pdf', 'hrdoc', $staff, 'document', false, ['title' => 'สัญญาจ้าง 2026', 'category' => 'สัญญาจ้าง']);
ok(is_file(file_path($doc)) && $doc['mime'] === 'application/pdf', 'อัปโหลดเอกสาร PDF');
file_put_contents($tmpDoc, "<?php echo 'x';");
throws(function () use ($tmpDoc, $staff) { file_store_path($tmpDoc, 'evil.php', 'hrdoc', $staff, 'document', false); }, AppError::class, 'ไฟล์ PHP อัปโหลดไม่ได้', 'ชนิดไฟล์');
@unlink($tmpDoc);
as_user($staff);
ok(hr_doc_require((int) $doc['id'])['id'] === $doc['id'], 'เจ้าของเปิดเอกสารของตัวเองได้');
throws(function () use ($doc) { hr_delete_doc((int) $doc['id']); }, ForbiddenError::class, 'พนักงานลบเอกสารที่ GM อัปโหลดไม่ได้');
as_user($viewer);
throws(function () use ($doc) { hr_doc_require((int) $doc['id']); }, ForbiddenError::class, 'คนอื่นเปิดเอกสารของพนักงานไม่ได้');

section('HR: การลา (GM อนุมัติก่อน)');
as_user($staff);
$lv = hr_leave_request(['type' => 'ลาป่วย', 'start_date' => '2026-09-14', 'end_date' => '2026-09-16', 'reason' => 'ไข้หวัด']);
$L = one('SELECT * FROM hr_leaves WHERE id = ?', [$lv]);
ok($L['status'] === 'pending' && $L['days'] === '3.0', 'ขอลา จ.–พ. → 3 วัน รออนุมัติ');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND kind = 'leave'", [$gm]) === 1, 'GM ได้รับแจ้งใบลา');
$lv2 = hr_leave_request(['type' => 'ลากิจ', 'start_date' => '2026-09-18', 'end_date' => '2026-09-21']);
eq(val('SELECT days FROM hr_leaves WHERE id = ?', [$lv2]), '2.0', 'ไม่นับเสาร์-อาทิตย์ (ศ. + จ. = 2 วัน)');
throws(function () { hr_leave_request(['type' => 'ลากิจ', 'start_date' => '2026-09-15']); }, AppError::class, 'ลาซ้อนวันที่ลาไว้แล้วไม่ได้', 'มีใบลา');
throws(function () { hr_leave_request(['type' => 'ลากิจ', 'start_date' => '2026-09-25', 'days' => '0.3']); }, AppError::class, 'จำนวนวันต้องทีละครึ่งวัน', 'ครึ่งวัน');
$lv3 = hr_leave_request(['type' => 'ลาพักร้อน (Holiday)', 'start_date' => '2026-09-25', 'days' => '0.5']);
eq(val('SELECT days FROM hr_leaves WHERE id = ?', [$lv3]), '0.5', 'ลาครึ่งวัน');
throws(function () use ($lv) { hr_leave_decide($lv, true, null); }, ForbiddenError::class, 'พนักงานอนุมัติใบลาเองไม่ได้');
as_user($manager);
throws(function () use ($lv) { hr_leave_decide($lv, true, null); }, ForbiddenError::class, 'Manager อนุมัติใบลาไม่ได้ (GM เท่านั้น)');
as_user($gm);
hr_leave_decide($lv, true, null);
throws(function () use ($lv2) { hr_leave_decide($lv2, false, ''); }, AppError::class, 'ไม่อนุมัติต้องระบุเหตุผล', 'เหตุผล');
hr_leave_decide($lv2, false, 'ช่วงนั้นงานติดตั้งเยอะ');
ok(one('SELECT status FROM hr_leaves WHERE id = ?', [$lv])['status'] === 'approved' && one('SELECT status FROM hr_leaves WHERE id = ?', [$lv2])['status'] === 'rejected', 'GM อนุมัติ / ไม่อนุมัติ');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND kind = 'leave'", [$staff]) === 2, 'ผู้ลาได้รับแจ้งผลทั้งสองใบ');
// 2.6: Manager / GM (outsource) อยู่ในหน้า HR ตามปกติ (ภาพรวม ข้อมูลพนักงาน ประวัติ เอกสาร) แต่ไม่นับ KPI และวันลา
throws(function () { hr_leave_request(['type' => 'ลากิจ', 'start_date' => '2026-09-14']); }, AppError::class, 'GM / Manager ยื่นใบลาไม่ได้ (ไม่นับวันลา)', 'Manager');
ok(isset(hr_people()[$gm]) && isset(hr_people()[$manager]) && isset(hr_people()[$staff]), 'รายชื่อใน HR มี Manager / GM กลับมาแล้ว');
ok(!isset(hr_staff_people()[$gm]) && !isset(hr_staff_people()[$manager]) && isset(hr_staff_people()[$staff]), 'รายชื่อสำหรับ KPI / วันลา มีเฉพาะพนักงานประจำ');
throws(function () use ($manager) { hr_leave_quota_save($manager, 2026, ['ลากิจ'], ['5']); }, AppError::class, 'ตั้งโควตาวันลาให้ Manager ไม่ได้', 'Manager');
throws(function () use ($manager) { hr_goal_save(null, ['user_id' => $manager, 'period' => '2026-09', 'title' => 'x', 'metric' => 'tasks_done', 'target' => '1']); }, AppError::class, 'ตั้ง KPI ให้ Manager ไม่ได้', 'Manager');
hr_add_history($manager, ['event_date' => '2026-09-01', 'title' => 'เริ่มสัญญา outsource']);
ok((int) val('SELECT COUNT(*) FROM hr_history WHERE user_id = ?', [$manager]) >= 1, 'GM เพิ่มประวัติการทำงานให้ Manager ได้แล้ว');
hr_save_profile($manager, ['position' => 'ที่ปรึกษา (outsource)', 'nickname' => null]);
eq(hr_profile($manager)['position'], 'ที่ปรึกษา (outsource)', 'GM ตั้งตำแหน่งให้ Manager ได้');
as_user($staff);
hr_leave_cancel($lv3);
eq(val('SELECT status FROM hr_leaves WHERE id = ?', [$lv3]), 'cancelled', 'ยกเลิกใบลาที่ยังรออนุมัติ');
throws(function () use ($lv) { hr_leave_cancel($lv); }, AppError::class, 'ใบลาที่อนุมัติแล้ว พนักงานยกเลิกเองไม่ได้');
eq(hr_leave_days($staff, '2026-09-01', '2026-09-30'), ['ลาป่วย' => 3.0], 'วันลาที่อนุมัติแล้ว (ไม่นับใบที่ไม่อนุมัติ/ยกเลิก)');
eq(count(hr_leaves($staff, null, 2026)), 3, 'พนักงานเห็นใบลาของตัวเอง');

section('HR: โควตาวันลา');
$bal = hr_leave_balance($staff, 2026);
ok($bal['ลาป่วย']['quota'] === 30.0 && $bal['ลาป่วย']['used'] === 3.0 && $bal['ลาป่วย']['remaining'] === 27.0, 'ลาป่วย: โควตาเริ่มต้น 30 ใช้ไป 3 เหลือ 27');
ok($bal['ลากิจ']['quota'] === 3.0 && $bal['ลากิจ']['used'] === 0.0 && $bal['ลากิจ']['pending'] === 0.0, 'ใบลาที่ไม่อนุมัติ / ยกเลิก ไม่นับ');
ok($bal['ลาพิเศษ']['quota'] === null && $bal['ลาพิเศษ']['remaining'] === null, 'ประเภทที่ยังไม่กำหนดโควตา');
as_user($staff);
throws(function () { leave_quota_set_defaults(['ลากิจ'], ['5']); }, ForbiddenError::class, 'พนักงานตั้งโควตาเริ่มต้นไม่ได้');
throws(function () use ($staff) { hr_leave_quota_save($staff, 2026, ['ลากิจ'], ['30']); }, ForbiddenError::class, 'พนักงานตั้งโควตาของตัวเองไม่ได้');
$lvq = hr_leave_request(['type' => 'ลากิจ', 'start_date' => '2026-11-02', 'end_date' => '2026-11-05']);
$bq = hr_leave_balance($staff, 2026)['ลากิจ'];
ok($bq['pending'] === 4.0 && $bq['used'] + $bq['pending'] > $bq['quota'], 'ขอลาเกินโควตาได้ แต่ระบบรู้ว่าเกิน (เตือนตอนส่ง + GM เห็นตอนอนุมัติ)');
as_user($gm);
leave_quota_set_defaults(['ลากิจ', 'ลาป่วย', 'ลาพักร้อน (Holiday)', 'ลาพิเศษ', 'ไม่มีประเภทนี้'], ['5', '30', '', '', '9']);
eq(leave_quota_defaults(), ['ลากิจ' => 5.0, 'ลาป่วย' => 30.0], 'GM แก้โควตาเริ่มต้น (ว่าง = ไม่กำหนด · ประเภทที่ไม่มีถูกข้าม)');
throws(function () { leave_quota_set_defaults(['ลากิจ'], ['-1']); }, AppError::class, 'โควตาต้องเป็นจำนวนวัน 0–366', 'จำนวนวัน');
throws(function () { leave_quota_set_defaults(['ลากิจ'], ['2.3']); }, AppError::class, 'โควตาทีละครึ่งวัน', 'ครึ่งวัน');
hr_leave_quota_save($staff, 2026, ['ลาพักร้อน (Holiday)', 'ลากิจ'], ['10', '']);
$b3 = hr_leave_balance($staff, 2026);
ok($b3['ลาพักร้อน (Holiday)']['quota'] === 10.0 && $b3['ลาพักร้อน (Holiday)']['custom'] && $b3['ลากิจ']['quota'] === 5.0 && !$b3['ลากิจ']['custom'], 'GM ตั้งโควตาเฉพาะคน · ประเภทที่ว่างใช้ค่าเริ่มต้น');
ok(hr_leave_balance($manager, 2026)['ลาพักร้อน (Holiday)']['quota'] === null, 'โควตาเฉพาะคนไม่กระทบคนอื่น');
ok(hr_leave_balance($staff, 2027)['ลาพักร้อน (Holiday)']['quota'] === null, 'โควตาเฉพาะคนแยกรายปี');
hr_leave_quota_save($staff, 2026, ['ลาพักร้อน (Holiday)'], ['']);
ok(!hr_leave_quota_overrides($staff, 2026), 'ล้างโควตาเฉพาะคน → กลับไปใช้ค่าเริ่มต้น');
hr_leave_cancel($lvq);
leave_quota_set_defaults(array_keys(leave_quota_seed()), array_values(leave_quota_seed()));

section('HR: งาน + ปฏิทิน + Dashboard + KPI');
as_user($gm);
$t1 = hr_task_save(null, ['user_id' => $staff, 'title' => 'ส่งใบเสนอราคา Supranee', 'due_date' => '2026-09-10', 'detail' => 'GentleMax Pro']);
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND kind = 'task'", [$staff]) >= 1, 'GM สั่งงาน → พนักงานได้รับแจ้งเตือน');
$t2 = hr_task_save(null, ['user_id' => $staff, 'title' => 'ติดตามลูกค้า 3 ราย', 'due_date' => '2026-09-20']);
$tg = hr_task_save(null, ['title' => 'งานของ GM เอง', 'due_date' => '2026-09-12']);
as_user($staff);
$t3 = hr_task_save(null, ['title' => 'งานที่ใส่เอง', 'due_date' => '2026-09-30']);
throws(function () use ($viewer) { hr_task_save(null, ['user_id' => $viewer, 'title' => 'x', 'due_date' => '2026-09-30']); }, ForbiddenError::class, 'พนักงานสั่งงานให้คนอื่นไม่ได้');
throws(function () use ($tg) { hr_task_find($tg); }, ForbiddenError::class, 'พนักงานไม่เห็นงานของคนอื่น');
throws(function () use ($t1) { hr_task_save($t1, ['title' => 'แก้ชื่อ', 'due_date' => '2026-09-11']); }, ForbiddenError::class, 'งานที่ GM สั่ง พนักงานแก้หัวข้อ/วันส่งไม่ได้');
// 2.8: สถานะรายคน — งานที่ GM สั่ง รอพนักงานกด "บันทึกงาน" · งานที่ใส่เองถือว่ารับทราบแล้ว
$f1 = hr_task_find($t1);
ok($f1['status'] === 'todo' && hr_task_person_state($f1['people'][$staff]) === 'todo', 'งานที่ GM สั่ง → รอบันทึกงาน (ยังไม่รับทราบ)');
ok(hr_task_find($t3)['status'] === 'doing' && hr_task_person_state(hr_task_find($t3)['people'][$staff]) === 'doing', 'งานที่ใส่เอง → ถือว่ารับทราบแล้ว (กำลังทำ)');
as_user($gm);
$tFuture = hr_task_save(null, ['user_id' => $staff, 'title' => 'งานล่วงหน้า (ทดสอบป้าย)', 'due_date' => add_days(today(), 3)]);
as_user($staff);
$open = array_values(array_filter(hr_open_tasks($staff, 7), function ($t) use ($tFuture) { return (int) $t['id'] === $tFuture; }));
ok($open && hr_task_badge($open[0], true)[0] === 'รอบันทึกงาน' && $open[0]['my_ack_at'] === null, 'หน้าแรกแสดง "รอบันทึกงาน" สำหรับงานที่ยังไม่กดรับทราบ');
ok(hr_calendar($staff, substr(add_days(today(), 3), 0, 7))[add_days(today(), 3)][0][3] === 'ack', 'ปฏิทิน: งานที่ยังไม่กดบันทึกงานแสดงสี "รอบันทึกงาน"');
eq(hr_task_badge(hr_open_tasks($staff, 3650)[0], true)[0], 'เลยกำหนด', 'งานเลยกำหนดที่ยังไม่เสร็จ → ป้ายเลยกำหนด');
q('DELETE FROM hr_tasks WHERE id = ?', [$tFuture]);
$rAck = hr_task_mark($t1, 'ack');
ok($rAck['status'] === 'doing' && hr_task_person_state(hr_task_find($t1)['people'][$staff]) === 'doing', 'กด "บันทึกงาน" → สถานะ กำลังทำ');
throws(function () use ($t1) { hr_task_mark($t1, 'ack'); }, AppError::class, 'กดบันทึกงานซ้ำไม่ได้', 'ไว้แล้ว');
throws(function () use ($t1) { hr_task_mark($t1, 'undo'); }, AppError::class, 'ยังไม่กดเสร็จ → ยกเลิกเสร็จไม่ได้', 'ยังไม่ได้กดเสร็จ');
throws(function () use ($t1) { hr_task_mark($t1, 'todo'); }, AppError::class, 'กลับไป "ยังไม่เริ่ม" ไม่ได้แล้ว', 'สถานะงานไม่ถูกต้อง');
hr_task_mark($t1, 'done');
q('UPDATE hr_tasks SET done_at = ?, owner_done_at = ? WHERE id = ?', ['2026-09-09 15:00:00', '2026-09-09 15:00:00', $t1]);
hr_task_mark($t2, 'done'); // กดเสร็จเลย (ไม่ได้กดบันทึกงานก่อน) = รับทราบ + เสร็จ
ok(hr_task_find($t2)['owner_ack_at'] !== null, 'กดเสร็จโดยไม่ได้กดบันทึกงานก่อน → ถือว่ารับทราบด้วย');
q('UPDATE hr_tasks SET done_at = ?, owner_done_at = ? WHERE id = ?', ['2026-09-22 10:00:00', '2026-09-22 10:00:00', $t2]);
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'งานเสร็จแล้ว%'", [$gm]) === 2, 'งานเสร็จ → GM ผู้สั่งงานได้รับแจ้ง');
as_user($gm);
throws(function () use ($t1) { hr_task_mark($t1, 'undo'); }, ForbiddenError::class, 'GM ที่ไม่ได้อยู่ในงาน กดสถานะแทนไม่ได้');
as_user($staff);
eq(count(hr_tasks($staff, '2026-09-01', '2026-09-30')), 3, 'พนักงานเห็นงานของตัวเองในเดือน');
$cal = hr_calendar($staff, '2026-09');
ok(isset($cal['2026-09-10']) && $cal['2026-09-10'][0][0] === 'task', 'ปฏิทิน: งานขึ้นวันที่ต้องเสร็จ');
ok(isset($cal['2026-09-15']) && in_array('leave', array_column($cal['2026-09-15'], 0), true), 'ปฏิทิน: วันลาขึ้นทุกวันในช่วงลา');
$calEng = hr_calendar($noperm, '2026-09'); // ช่างของงาน SURE-INS001 (คนที่ลงขั้น 3)
ok(isset($calEng['2026-09-29']) && in_array('visit', array_column($calEng['2026-09-29'], 0), true), 'ปฏิทิน: นัดตรวจเครื่องขึ้นในปฏิทินของช่าง');
$m = hr_metrics($staff, '2026-09-01', '2026-09-30');
ok($m['tasks_total'] === 3 && $m['tasks_done'] === 2 && $m['tasks_ontime'] === 1, 'งานเสร็จ 2/3 ตรงเวลา 1');
eq($m['tasks_ontime_pct'], 50.0, 'เสร็จตรงเวลา 50%');
eq($m['leave_total'], 3.0, 'วันลาในเดือน');
$sm = substr((string) insp_find($ins1)['sent_at'], 0, 7);
eq(hr_metrics($noperm, $sm . '-01', date('Y-m-t', strtotime($sm . '-01')))['inspections_done'], 1, 'ตรวจเครื่องหน้างานเสร็จ 1 งาน (ช่างของงาน · นับตามวันที่กดส่งไปทำ Cost sheet)');
ok($m['sales_count'] === 2 && $m['sales_amount'] === 1180000.0, 'ยอดขายจาก SURE ตามชื่อพนักงาน (SO26001 + SO26003)');
as_user($gm);
hr_goal_save(null, ['user_id' => $staff, 'period' => '2026-09', 'title' => 'ยอดขายเดือนกันยายน', 'metric' => 'sales_amount', 'target' => '1,000,000']);
hr_goal_save(null, ['user_id' => $staff, 'period' => '2026-09', 'title' => 'คะแนนลูกค้า', 'metric' => 'manual', 'target' => '90', 'actual_manual' => '85', 'unit' => 'คะแนน']);
$goals = hr_goals($staff, '2026-09');
eq(hr_goal_actual($goals[0], $m), 1180000.0, 'Goal ดึงผลจริงจากระบบ');
eq(hr_goal_actual($goals[1], $m), 85.0, 'Goal กรอกผลเอง');
throws(function () use ($staff) { hr_goal_save(null, ['user_id' => $staff, 'period' => '2026-13', 'title' => 'x', 'metric' => 'manual', 'target' => '1']); }, AppError::class, 'รอบต้องถูกรูปแบบ');
as_user($staff);
throws(function () use ($staff) { hr_goal_save(null, ['user_id' => $staff, 'period' => '2026', 'title' => 'x', 'metric' => 'manual', 'target' => '1']); }, ForbiddenError::class, 'พนักงานตั้งเป้าหมายเองไม่ได้ (GM เท่านั้น)');
as_user($gm);
$gmCal = hr_calendar(null, '2026-09');
ok(count(array_merge(...array_values($gmCal))) > count(array_merge(...array_values($cal))), 'GM เห็นปฏิทินรวมของทุกคน');

section('HR: ผู้รับผิดชอบร่วมในงาน');
as_user($staff);
$tc = hr_task_save(null, ['title' => 'ติดตั้งเครื่องร่วมกัน', 'due_date' => '2026-09-24', 'members' => [$viewer, $manager, $staff]]);
$mem = array_keys(hr_task_find($tc)['members']);
sort($mem);
$want = [$manager, $viewer];
sort($want);
eq($mem, $want, 'พนักงานเพิ่มงานเองแล้วเลือกผู้รับผิดชอบร่วมได้ (ไม่นับตัวเอง)');
$taskNote = function ($uid, $title) { return (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ?', [$uid, $title]); };
ok($taskNote($viewer, 'งานร่วม: ติดตั้งเครื่องร่วมกัน') === 1 && $taskNote($manager, 'งานร่วม: ติดตั้งเครื่องร่วมกัน') === 1, 'ผู้รับผิดชอบร่วมได้รับแจ้งเตือน');
throws(function () { hr_task_save(null, ['title' => 'x', 'due_date' => '2026-09-24', 'members' => ['not-a-user']]); }, AppError::class, 'ผู้รับผิดชอบร่วมต้องเลือกจากรายชื่อ', 'รายชื่อ');
as_user($viewer);
ok(in_array($tc, array_map('intval', array_column(hr_tasks($viewer, '2026-09-01', '2026-09-30'), 'id')), true), 'งานร่วมขึ้นในตารางงานของผู้ร่วม');
$vcal = hr_calendar($viewer, '2026-09');
ok(isset($vcal['2026-09-24']) && strpos($vcal['2026-09-24'][0][1], '(ร่วม) ') === 0, 'งานร่วมขึ้นในปฏิทินของผู้ร่วม');
eq(hr_task_find($tc)['title'], 'ติดตั้งเครื่องร่วมกัน', 'ผู้ร่วมเปิดดูงานได้');
throws(function () use ($tc) { hr_task_save($tc, ['title' => 'แก้', 'due_date' => '2026-09-25']); }, ForbiddenError::class, 'ผู้ร่วมแก้รายละเอียดงานไม่ได้ (เจ้าของ / GM เท่านั้น)');
// 2.8: งานร่วม — ทุกคนกดบันทึกงานเอง และงานเสร็จเมื่อทุกคนกดเสร็จครบ
$fc = hr_task_find($tc);
ok(hr_task_person_state($fc['people'][$viewer]) === 'todo' && hr_task_person_state($fc['people'][$staff]) === 'doing', 'ผู้ร่วมต้องกดบันทึกงานเอง · คนสร้างงานถือว่ารับทราบแล้ว');
eq(hr_calendar($viewer, '2026-09')['2026-09-24'][0][3], 'late', 'ปฏิทินของผู้ร่วม: งานเลยกำหนดที่ยังไม่เสร็จ → สีเลยกำหนด');
hr_task_mark($tc, 'ack');
$rv = hr_task_mark($tc, 'done');
ok($rv['status'] === 'doing' && $rv['left'] === 2, 'ผู้ร่วมกดเสร็จคนเดียว → งานยังไม่เสร็จ (รออีก 2 คน)');
ok($taskNote($staff, user_name($viewer) . ' เสร็จส่วนของตัวเองแล้ว: ติดตั้งเครื่องร่วมกัน') === 1, 'แจ้งคนสร้างงานว่าผู้ร่วมเสร็จส่วนของตัวเองแล้ว');
ok($taskNote($manager, 'งานเสร็จแล้ว: ติดตั้งเครื่องร่วมกัน') === 0, 'ยังไม่แจ้ง "งานเสร็จแล้ว" จนกว่าทุกคนจะเสร็จ');
eq(hr_task_badge(hr_tasks($viewer, '2026-09-24', '2026-09-24')[0], true)[0], 'เสร็จแล้ว · รออีก 2 คน', 'ตารางงานของผู้ร่วม: เสร็จส่วนของตัวเองแล้ว รอคนอื่น');
ok(hr_metrics($viewer, '2026-09-01', '2026-09-30')['tasks_done'] === 1, 'งานร่วมนับใน Dashboard ของผู้ร่วม (นับส่วนของตัวเอง)');
hr_task_mark($tc, 'undo');
ok(hr_task_person_state(hr_task_find($tc)['people'][$viewer]) === 'doing', 'กดผิด → ยกเลิกเสร็จ กลับเป็นกำลังทำ');
hr_task_mark($tc, 'done');
as_user($manager);
hr_task_mark($tc, 'done');
as_user($staff);
ok(hr_metrics($staff, '2026-09-01', '2026-09-30')['tasks_done'] === 2, 'เจ้าของงานยังไม่กดเสร็จ → ไม่นับว่าเสร็จสำหรับเจ้าของ');
$rs = hr_task_mark($tc, 'done');
ok($rs['status'] === 'done' && hr_task_find($tc)['done_at'] !== null, 'ทุกคนกดเสร็จครบ → งานเสร็จ');
ok($taskNote($viewer, 'งานเสร็จแล้ว: ติดตั้งเครื่องร่วมกัน') === 1 && $taskNote($manager, 'งานเสร็จแล้ว: ติดตั้งเครื่องร่วมกัน') === 1
    && $taskNote($staff, 'งานเสร็จแล้ว: ติดตั้งเครื่องร่วมกัน') === 0, 'งานเสร็จครบ → แจ้งทุกคนในงาน (ยกเว้นคนกดคนสุดท้าย)');
as_user($viewer);
as_user($staff);
hr_task_save($tc, ['title' => 'ติดตั้งเครื่องร่วมกัน', 'due_date' => '2026-09-24', 'members' => [$viewer]]);
eq(array_keys(hr_task_find($tc)['members']), [$viewer], 'แก้รายชื่อผู้ร่วม (เอาออกได้)');
as_user($manager);
throws(function () use ($tc) { hr_task_find($tc); }, ForbiddenError::class, 'คนที่ถูกเอาออกเปิดงานนั้นไม่ได้แล้ว');

section('รูปโปรไฟล์พนักงาน');
// รูปทดสอบ: สีพื้น + EXIF (Make) เพื่อตรวจว่าระบบตัดข้อมูลในรูปทิ้ง
$mkJpeg = function (int $w, int $h, ?string $exifMake = null): string {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 40, 120, 130));
    imagefilledellipse($im, (int) ($w / 2), (int) ($h / 2.5), (int) ($w / 2), (int) ($h / 2.5), imagecolorallocate($im, 236, 214, 190));
    $path = tempnam(sys_get_temp_dir(), 'av') . '.jpg';
    imagejpeg($im, $path, 90);
    imagedestroy($im);
    if ($exifMake !== null) {
        $val = $exifMake . "\0";
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVV', 0x010F, 2, strlen($val), 26) . pack('V', 0) . $val;
        $app1 = "Exif\0\0" . $tiff;
        $data = file_get_contents($path);
        file_put_contents($path, "\xFF\xD8\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($data, 2));
    }
    return $path;
};
as_user($staff);
ok(avatar_url($staff) === null && strpos(avatar_html($staff, 'พนักงาน แก้ไขได้'), '<img') === false && strpos(avatar_html($staff, 'พนักงาน แก้ไขได้'), 'พ') !== false, 'ยังไม่มีรูป → แสดงตัวอักษรแรกของชื่อ');
$src = $mkJpeg(900, 1200, 'SecretCam GPS-13.75N');
ok((@exif_read_data($src)['Make'] ?? '') === 'SecretCam GPS-13.75N', 'รูปต้นฉบับมีข้อมูล EXIF');
$av1 = avatar_save_path($staff, $src, 'me.jpg');
$info = getimagesize(file_path($av1));
ok($info[0] === AVATAR_PX && $info[1] === AVATAR_PX && $info['mime'] === 'image/jpeg', 'ย่อเป็นสี่เหลี่ยมจัตุรัส ' . AVATAR_PX . 'px JPEG');
ok(!isset((@exif_read_data(file_path($av1)) ?: [])['Make']), 'ตัดข้อมูล EXIF ในรูปทิ้ง (เช่นพิกัด GPS / รุ่นกล้อง)');
ok(strpos((string) avatar_url($staff), 'r=hr.avatar') !== false && strpos((string) avatar_url($staff), 'v=' . $av1['id']) !== false && strpos(avatar_html($staff, 'x'), '<img') !== false, 'มีรูปแล้ว → แสดงรูป (URL เปลี่ยนตามรูปใหม่)');
as_user($viewer);
throws(function () use ($staff, $mkJpeg) { avatar_save_path($staff, $mkJpeg(300, 300), 'x.jpg'); }, ForbiddenError::class, 'เปลี่ยนรูปของคนอื่นไม่ได้');
throws(function () use ($staff) { avatar_delete($staff); }, ForbiddenError::class, 'ลบรูปของคนอื่นไม่ได้');
eq((int) avatar_require($staff)['id'], (int) $av1['id'], 'ทุกคนที่เข้าสู่ระบบเห็นรูปโปรไฟล์ของคนอื่นได้');
as_user($staff);
$av2 = avatar_save_path($staff, $mkJpeg(640, 480), 'new.jpg');
ok((int) val("SELECT COUNT(*) FROM sure_files WHERE owner_type = 'avatar' AND owner_id = ?", [$staff]) === 1 && !is_file(file_path($av1)), 'เปลี่ยนรูป → ลบรูปเดิม (เหลือรูปเดียว)');
$txt = tempnam(sys_get_temp_dir(), 'av');
file_put_contents($txt, 'not an image');
throws(function () use ($staff, $txt) { avatar_save_path($staff, $txt, 'x.jpg'); }, AppError::class, 'ไฟล์ที่ไม่ใช่รูปภาพ อัปโหลดไม่ได้', 'รับเฉพาะรูปภาพ');
as_user($gm);
avatar_save_path($viewer, $mkJpeg(500, 500), 'v.jpg');
ok(avatar_url($viewer) !== null, 'GM เปลี่ยนรูปให้พนักงานได้');
avatar_delete($viewer);
as_user($staff);
avatar_delete($staff);
ok(avatar_url($staff) === null && !is_file(file_path($av2)), 'ลบรูป → กลับเป็นตัวอักษร และลบไฟล์จริง');
as_user(null);
throws(function () use ($gm) { avatar_require($gm); }, ForbiddenError::class, 'ยังไม่เข้าสู่ระบบ → เปิดรูปโปรไฟล์ไม่ได้');
as_user($manager);

section('งานประจำวัน (cron)');
as_user($gm);
$tTomorrow = hr_task_save(null, ['user_id' => $staff, 'title' => 'งานพรุ่งนี้', 'due_date' => '2026-10-22', 'members' => [$viewer]]);
$r1 = cron_daily('2026-10-21');
ok($r1['due_tomorrow'] >= 1 && $r1['overdue'] >= 1, 'เตือนงานครบกำหนดพรุ่งนี้ และงานเลยกำหนด');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'งานครบกำหนดพรุ่งนี้: งานพรุ่งนี้'", [$viewer]) === 1, 'ผู้รับผิดชอบร่วมได้รับเตือนด้วย');
$r2 = cron_daily('2026-10-21');
ok($r2['due_tomorrow'] === 0 && $r2['overdue'] === 0, 'รันซ้ำวันเดียวกัน ไม่แจ้งซ้ำ');
// 2.8: แจ้งอีกรอบในวันที่ต้องทำ — เฉพาะคนที่ยังไม่กดเสร็จ
as_user($viewer);
hr_task_mark($tTomorrow, 'done');
as_user($gm);
$r3 = cron_daily('2026-10-22');
$todayNote = function ($uid) { return (int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'วันนี้ต้องทำ: งานพรุ่งนี้'", [$uid]); };
ok($r3['due_today'] >= 1 && $todayNote($staff) === 1, 'วันที่ต้องทำ → แจ้งเตือนอีกรอบ');
ok($todayNote($viewer) === 0, 'คนที่กดเสร็จแล้ว ไม่ได้รับเตือน');
ok(strpos((string) val("SELECT body FROM notifications WHERE user_id = ? AND title = 'วันนี้ต้องทำ: งานพรุ่งนี้'", [$staff]), 'ยังไม่ได้กด "บันทึกงาน"') !== false, 'ยังไม่กดบันทึกงาน → เตือนในข้อความด้วย');
eq(cron_daily('2026-10-22')['due_today'], 0, 'วันที่ต้องทำ รันซ้ำไม่แจ้งซ้ำ');

section('วันหยุดบริษัท');
as_user($staff);
throws(function () { hr_holiday_save(null, ['name' => 'x', 'holiday_date' => '2026-12-31']); }, ForbiddenError::class, 'พนักงานทั่วไปเพิ่มวันหยุดไม่ได้');
throws(function () use ($staff) { hr_holiday_admins_set([$staff]); }, ForbiddenError::class, 'แต่งตั้งผู้ดูแลวันหยุดได้เฉพาะ GM');
as_user($gm);
hr_holiday_admins_set([$staff, $manager]);
eq(count(hr_holiday_admins()), 2, 'GM แต่งตั้งผู้ดูแลวันหยุด');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND kind = 'holiday'", [$staff]) === 1, 'ผู้ดูแลที่ได้รับแต่งตั้งได้รับแจ้ง');
throws(function () { hr_holiday_admins_set(['not-a-user']); }, AppError::class, 'ผู้ดูแลต้องเลือกจากรายชื่อ', 'รายชื่อ');
hr_holiday_admins_set([$staff]);
as_user($manager);
ok(!can_manage_holidays(), 'เอาออกจากผู้ดูแลแล้ว ตั้งค่าวันหยุดไม่ได้');
as_user($staff);
ok(can_manage_holidays(), 'ผู้ดูแลวันหยุดตั้งค่าได้');
eq(hr_holiday_save(null, ['name' => 'วันสงกรานต์', 'holiday_date' => '2027-04-13', 'end_date' => '2027-04-15']), 3, 'เพิ่มวันหยุดเป็นช่วง 3 วัน');
hr_holiday_save(null, ['name' => 'วันสิ้นปี', 'holiday_date' => '2026-12-31']);
throws(function () { hr_holiday_save(null, ['name' => 'x', 'holiday_date' => '2027-01-10', 'end_date' => '2027-01-05']); }, AppError::class, 'วันสิ้นสุดก่อนวันเริ่มไม่ได้', 'ไม่ก่อน');
throws(function () { hr_holiday_save(null, ['name' => '', 'holiday_date' => '2027-01-10']); }, AppError::class, 'ต้องมีชื่อวันหยุด', 'ชื่อวันหยุด');
throws(function () { hr_holiday_save(null, ['name' => 'x', 'holiday_date' => '2027-01-01', 'end_date' => '2027-03-01']); }, AppError::class, 'เพิ่มครั้งละไม่เกิน 31 วัน', '31');
hr_holiday_save(null, ['name' => 'สงกรานต์ (ชดเชย)', 'holiday_date' => '2027-04-15']);
eq(hr_holidays_between('2027-04-15', '2027-04-15'), ['2027-04-15' => 'สงกรานต์ (ชดเชย)'], 'เพิ่มซ้ำวันเดิม = เปลี่ยนชื่อ (ไม่เกิดซ้ำ)');
$hNewYear = (int) val("SELECT id FROM hr_holidays WHERE holiday_date = '2026-12-31'");
throws(function () use ($hNewYear) { hr_holiday_save($hNewYear, ['name' => 'x', 'holiday_date' => '2027-04-13']); }, AppError::class, 'ย้ายไปวันที่มีวันหยุดแล้วไม่ได้', 'มีวันหยุดอยู่แล้ว');
as_user($viewer);
$vc = hr_calendar($viewer, '2027-04');
ok(isset($vc['2027-04-14']) && $vc['2027-04-14'][0][0] === 'holiday' && $vc['2027-04-14'][0][1] === 'วันสงกรานต์', 'วันหยุดขึ้นในปฏิทินของทุกคน');
ok(in_array('holiday', array_column(hr_calendar(null, '2027-04')['2027-04-13'], 0), true), 'วันหยุดขึ้นในปฏิทินรวม (GM) ด้วย');
eq(weekdays_between('2027-04-12', '2027-04-16'), 2, 'นับวันลาไม่นับวันหยุดบริษัท (จ.–ศ. 5 วัน หยุด 3 วัน = 2)');
$rh = cron_daily('2027-04-12');
$hn = (int) val("SELECT COUNT(*) FROM notifications WHERE kind = 'holiday' AND title = 'พรุ่งนี้วันหยุด: วันสงกรานต์'");
ok($rh['holiday_tomorrow'] >= 3 && $hn === (int) val('SELECT COUNT(*) FROM users WHERE active = 1'), 'วันก่อนหยุด → แจ้งเตือนทุกคน');
ok(strpos((string) val("SELECT body FROM notifications WHERE kind = 'holiday' AND title = 'พรุ่งนี้วันหยุด: วันสงกรานต์' LIMIT 1"), 'หยุด 3 วัน') === 0, 'หยุดติดกันหลายวัน → บอกจำนวนวันและวันกลับมาทำงาน');
eq(cron_daily('2027-04-13')['holiday_tomorrow'], 0, 'ระหว่างวันหยุดต่อเนื่อง ไม่แจ้งซ้ำทุกวัน');
eq(cron_daily('2027-04-12')['holiday_tomorrow'], 0, 'รันซ้ำวันเดียวกัน ไม่แจ้งซ้ำ');
throws(function () use ($hNewYear) { hr_holiday_delete($hNewYear); }, ForbiddenError::class, 'พนักงานทั่วไปลบวันหยุดไม่ได้');
as_user($staff);
eq(hr_holiday_delete($hNewYear)['name'], 'วันสิ้นปี', 'ผู้ดูแลลบวันหยุดได้');
as_user($gm);
hr_holiday_admins_set([]);
q("DELETE FROM hr_holidays WHERE holiday_date BETWEEN '2027-04-13' AND '2027-04-15'");
as_user($manager);
foreach ([$lineProc] as $pr) { proc_terminate($pr); proc_close($pr); }
@unlink($lineLog);

section('เข้าสู่ระบบบนมือถือ: cookie อยู่ได้ตามเวลาไม่ได้ใช้งาน + จดจำเครื่องนี้ 30 วัน');
eq(session_cookie_seconds(), session_idle_minutes() * 60, 'cookie ของ session มีอายุ = เวลาไม่ได้ใช้งานที่ระบบให้ออกเอง (ไม่ใช่ cookie ชั่วคราวที่ iPhone ลบทิ้งเมื่อปิดแอป)');
$mkDevice = function (string $uid, string $secret, int $ttl = 86400): int {
    $sv = (int) val('SELECT session_version FROM users WHERE id = ?', [$uid]);
    return (int) db_insert('auth_tokens', ['user_id' => $uid, 'purpose' => 'device', 'secret_hash' => trusted_device_hash($uid, $sv, $secret),
        'expires_at' => date('Y-m-d H:i:s', time() + $ttl), 'ip' => '127.0.0.1', 'created_at' => now6()]);
};
$userRow = function (string $uid) { return one('SELECT * FROM users WHERE id = ?', [$uid]); };
$sec = str_repeat('Ab3_', 10) . 'xyz';
$tdv = $mkDevice($staff, $sec);
$_COOKIE[trusted_device_cookie()] = $tdv . '.' . $sec;
ok(trusted_device_ok($userRow($staff)), 'เครื่องที่จดจำไว้ → ข้ามรหัสทางอีเมลได้');
ok(!trusted_device_ok($userRow($viewer)), 'cookie ของคนหนึ่ง ใช้กับบัญชีอื่นไม่ได้');
$_COOKIE[trusted_device_cookie()] = $tdv . '.' . str_repeat('Zz9-', 10) . 'xyz';
ok(!trusted_device_ok($userRow($staff)), 'รหัสลับใน cookie ผิด → ไม่ผ่าน');
$_COOKIE[trusted_device_cookie()] = $tdv . '.' . $sec . "' OR 1=1";
ok(!trusted_device_ok($userRow($staff)), 'cookie รูปแบบแปลก → ไม่ผ่าน');
$_COOKIE[trusted_device_cookie()] = $tdv . '.' . $sec;
eq(trusted_devices_count($staff), 1, 'นับเครื่องที่จดจำไว้');
q('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$staff]);
ok(!trusted_device_ok($userRow($staff)), 'session_version เปลี่ยน (รีเซ็ตรหัส / GM สั่งออกทุกเครื่อง) → เครื่องที่จดจำไว้ต้องยืนยันใหม่');
$tdv2 = $mkDevice($staff, $sec, -60);
$_COOKIE[trusted_device_cookie()] = $tdv2 . '.' . $sec;
ok(!trusted_device_ok($userRow($staff)), 'ครบ 30 วัน (หมดอายุ) → ต้องยืนยันทางอีเมลใหม่');
$tdv3 = $mkDevice($staff, $sec);
$_COOKIE[trusted_device_cookie()] = $tdv3 . '.' . $sec;
ok(trusted_device_ok($userRow($staff)), 'จดจำใหม่หลังเปลี่ยน session_version ใช้ได้');
as_user($gm);
$ksid = session_record_start($staff);
gm_kick_session($ksid);
ok(!trusted_device_ok($userRow($staff)) && trusted_devices_count($staff) === 0, 'GM สั่งให้ออกจากเครื่องใดเครื่องหนึ่ง → ยกเลิกการจดจำทุกเครื่องของคนนั้น');
$tdv4 = $mkDevice($staff, $sec);
$_COOKIE[trusted_device_cookie()] = $tdv4 . '.' . $sec;
gm_logout_everywhere($staff);
ok(!trusted_device_ok($userRow($staff)) && trusted_devices_count($staff) === 0, 'GM สั่งออกทุกเครื่อง → ยกเลิกการจดจำ');
$mkDevice($staff, $sec);
$mkDevice($staff, $sec);
eq(trusted_devices_forget($staff), 2, 'ผู้ใช้กด "ลืมทุกเครื่อง" เอง');
unset($_COOKIE[trusted_device_cookie()]);
as_user($manager);

section('2.9: เข้าสู่ระบบแล้วไปหน้าที่ตั้งใจเปิด — ไม่ใช่รูปโปรไฟล์ / ไฟล์');
$remember = function (string $qs, array $headers = []) {
    $_SESSION = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['QUERY_STRING'] = $qs;
    unset($_SERVER['HTTP_SEC_FETCH_DEST'], $_SERVER['HTTP_ACCEPT']);
    foreach ($headers as $k => $v) $_SERVER[$k] = $v;
    remember_after_login();
    $got = $_SESSION['after_login'] ?? null;
    $_SESSION = [];
    return $got;
};
eq($remember('r=hr.tasks&month=2026-12', ['HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_ACCEPT' => 'text/html,application/xhtml+xml,*/*;q=0.8']), 'r=hr.tasks&month=2026-12', 'เปิดหน้าเว็บ → จำไว้ไปต่อหลังเข้าสู่ระบบ');
eq($remember('r=home'), 'r=home', 'เบราว์เซอร์รุ่นเก่า (ไม่บอกประเภทคำขอ) → จำหน้าเว็บได้');
eq($remember('r=hr.avatar&u=abc&v=12', ['HTTP_SEC_FETCH_DEST' => 'image', 'HTTP_ACCEPT' => 'image/webp,image/*,*/*;q=0.8']), null, 'รูปโปรไฟล์ที่หน้าเก่าโหลด → ไม่จำ (ต้นเหตุเข้าสู่ระบบแล้วเจอรูปโปรไฟล์)');
eq($remember('r=hr.avatar&u=abc&v=12', ['HTTP_ACCEPT' => 'image/webp,image/avif,video/*;q=0.8,image/png,image/*;q=0.8,*/*;q=0.5']), null, 'Safari รุ่นเก่าโหลดรูป (ดูจาก Accept) → ไม่จำ');
eq($remember('r=hr.avatar&u=abc&v=12'), null, 'ลิงก์รูปโปรไฟล์ → ไม่จำเสมอ');
eq($remember('r=hr.tasks', ['HTTP_SEC_FETCH_DEST' => 'empty', 'HTTP_ACCEPT' => '*/*']), null, 'fetch เบื้องหลัง → ไม่จำ');
foreach (['r=cost.pdf&id=5', 'r=cost.signed&id=5', 'r=hr.doc&id=3', 'r=export.csv&t=C', 'r=live&page=home', 'r=push.key', 'r=inspect.view&id=4&dl=1'] as $qsx) {
    ok($remember($qsx, ['HTTP_SEC_FETCH_DEST' => 'document']) === null, "ไฟล์ / ดาวน์โหลด / ระบบ ($qsx) → ไม่จำ");
}
ok(!after_login_target_ok('r=hr.avatar&u=abc&v=12') && after_login_target_ok('r=demand'), 'ค่าที่จำไว้จากเวอร์ชันก่อนเป็นรูปโปรไฟล์ → หลังเข้าสู่ระบบไปหน้าแรกแทน (ตรวจซ้ำตอนพาไป)');
unset($_SERVER['HTTP_SEC_FETCH_DEST'], $_SERVER['HTTP_ACCEPT'], $_SERVER['QUERY_STRING']);

section('2.9: ความต้องการลูกค้า (เครื่องมือสอง)');
as_user($staff);
ok(!can_manage_demands(), 'พนักงานทั่วไปยังไม่ใช่ผู้บันทึก');
$inspBefore = (int) val('SELECT COUNT(*) FROM insp_role_members WHERE user_id = ?', [$staff]);
throws(function () { demand_save(null, ['sales_name' => 'x', 'clinic' => 'x', 'device' => 'x']); }, ForbiddenError::class, 'คนที่ GM ไม่ได้แต่งตั้ง บันทึกไม่ได้');
throws(function () use ($staff) { demand_admins_set([$staff]); }, ForbiddenError::class, 'แต่งตั้งผู้บันทึกได้เฉพาะ GM');
as_user($gm);
demand_admins_set([$staff]);
eq(array_keys(demand_admins()), [$staff], 'GM แต่งตั้งผู้บันทึกความต้องการลูกค้า');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'คุณเป็นผู้บันทึกความต้องการลูกค้าแล้ว'", [$staff]) === 1, 'ผู้บันทึกที่ได้รับแต่งตั้งได้รับแจ้ง');
throws(function () { demand_admins_set(['not-a-user']); }, AppError::class, 'ผู้บันทึกต้องเลือกจากรายชื่อ', 'รายชื่อ');
as_user($staff);
ok(can_manage_demands() && (int) val('SELECT COUNT(*) FROM insp_role_members WHERE user_id = ?', [$staff]) === $inspBefore, 'ผู้บันทึกเพิ่มความต้องการได้ แต่ไม่ได้ตำแหน่ง / สิทธิ์งาน Inspect ไปด้วย');
throws(function () { demand_save(null, ['sales_name' => 'คุณเอ', 'clinic' => '', 'device' => 'Laser']); }, AppError::class, 'ต้องกรอกคลินิก', 'คลินิก');
throws(function () { demand_save(null, ['sales_name' => 'คุณเอ', 'clinic' => 'คลินิก', 'device' => 'Laser', 'budget' => 'แพง']); }, AppError::class, 'งบประมาณต้องเป็นตัวเลข', 'งบประมาณ');
$dm1 = demand_save(null, ['sales_name' => 'คุณเอ (AMN)', 'clinic' => 'คลินิกผิวสวย', 'device' => 'GentleMax Pro', 'budget' => '1,500,000', 'conditions' => "ปี 2020 ขึ้นไป\nมีประกัน 6 เดือน"]);
$dm2 = demand_save(null, ['sales_name' => 'คุณบี', 'clinic' => 'โรงพยาบาลตัวอย่าง', 'device' => 'Ultherapy']);
$drow = demand_find($dm1);
ok($drow['budget'] === '1500000.00' && $drow['created_by'] === $staff, 'บันทึกความต้องการ (งบ 1,500,000 · ผู้บันทึก)');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'ความต้องการลูกค้าใหม่: GentleMax Pro'", [$gm]) === 1, 'แจ้ง GM / Manager ว่ามีความต้องการใหม่');
as_user($viewer);
eq(count(demand_list()), 2, 'ทุกคนเห็นรายการความต้องการ');
eq(array_column(demand_list('ผิวสวย'), 'id'), [(string) $dm1], 'ค้นหาจากคลินิก');
eq(count(demand_list('100%_')), 0, 'ค้นหาด้วยอักขระพิเศษไม่พัง');
throws(function () use ($dm1) { demand_delete($dm1); }, ForbiddenError::class, 'คนทั่วไปลบไม่ได้');
throws(function () use ($dm1) { demand_save($dm1, ['sales_name' => 'x', 'clinic' => 'x', 'device' => 'x']); }, ForbiddenError::class, 'คนทั่วไปแก้ไม่ได้');
as_user($staff);
demand_save($dm1, ['sales_name' => 'คุณเอ (AMN)', 'clinic' => 'คลินิกผิวสวย', 'device' => 'GentleMax Pro Plus', 'budget' => '']);
ok(demand_find($dm1)['device'] === 'GentleMax Pro Plus' && demand_find($dm1)['budget'] === null, 'ผู้บันทึกแก้ไขได้ (ไม่ระบุงบได้)');
eq(demand_delete($dm2)['device'], 'Ultherapy', 'ผู้บันทึกลบได้');
as_user($gm);
demand_admins_set([]);
as_user($staff);
throws(function () use ($dm1) { demand_delete($dm1); }, ForbiddenError::class, 'GM เอาออกจากผู้บันทึกแล้ว ลบไม่ได้');
as_user($gm);
eq(demand_delete($dm1)['clinic'], 'คลินิกผิวสวย', 'GM ลบได้เสมอ');
as_user($manager);

section('2.12: แผน MA ของเครื่อง (จำนวนครั้ง + ประมาณวัน + แจ้งล่วงหน้า 7 วัน + เลื่อนเมื่อยืนยันกับลูกค้า)');
ok((bool) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('sure_ma_plans', 'sure_ma_visits')"), 'มีตาราง sure_ma_plans / sure_ma_visits');
$est = ma_estimate('2026-01-01', '2027-01-01', 4);
ok(count($est) === 4 && end($est) === '2027-01-01' && $est[0] === '2026-04-02' && $est[0] < $est[1] && $est[1] < $est[2] && $est[2] < $est[3], 'ประมาณวัน MA 4 ครั้ง เว้นระยะเท่า ๆ กัน (ครั้งสุดท้าย = MA ถึงวันที่)');
eq(ma_estimate('2026-01-01', '2026-12-31', 1), ['2026-12-31'], 'MA 1 ครั้ง = วันหมดสัญญา');
// 2.15: GM เลือกผู้ดูแลนัด MA ก่อน (ตั้งค่า SURE) — staff แก้ SURE ได้ · viewer ดูอย่างเดียว
as_user($gm);
sure_role_save('ma', [$staff, $viewer]);
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'คุณเป็นผู้ดูแลนัด MA แล้ว'", [$viewer]) === 1, 'ผู้ดูแลนัด MA ที่ GM เลือกได้รับแจ้งเตือน');
as_user($viewer);
ok(!ma_can_plan() && !ma_can_visit(null), 'ดูอย่างเดียว: วางแผน / เลื่อนนัด MA ไม่ได้');
throws(function () { ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-01-01', 'visits' => '4']); }, ForbiddenError::class, 'ดูอย่างเดียว วางแผน MA ไม่ได้');
as_user($gm);
throws(function () { ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-01-01', 'visits' => '0']); }, AppError::class, 'MA ต้องอย่างน้อย 1 ครั้ง', 'MA ทั้งหมด');
throws(function () { ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-01-01', 'visits' => '25']); }, AppError::class, 'MA ไม่เกิน 24 ครั้ง', 'MA ทั้งหมด');
throws(function () { ma_plan_save('SURE26001', ['ma_from' => '2027-01-01', 'ma_to' => '2026-01-01', 'visits' => '2']); }, AppError::class, 'MA ถึงวันที่ต้องหลังวันเริ่ม', 'หลังวันเริ่ม');
throws(function () { ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-01-01', 'visits' => '2', 'owner_id' => 'not-a-user']); }, AppError::class, 'ผู้รับผิดชอบต้องเลือกจากผู้ดูแลนัด MA', 'ผู้ดูแลนัด MA');
throws(function () use ($noperm) { ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-01-01', 'visits' => '2', 'owner_id' => $noperm]); }, AppError::class, 'คนที่ไม่ได้อยู่ในผู้ดูแลนัด MA เลือกเป็นผู้รับผิดชอบไม่ได้', 'ผู้ดูแลนัด MA');
throws(function () { ma_plan_save('SURE99999', ['ma_from' => '2026-01-01', 'ma_to' => '2027-01-01', 'visits' => '2']); }, NotFoundError::class, 'ไม่มีเครื่องนี้');
ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-01-01', 'visits' => '4', 'owner_id' => $viewer, 'note' => 'สัญญา MA ปีแรก']);
$mp = ma_plan('SURE26001');
$mv = ma_visits('SURE26001');
ok($mp && (int) $mp['visits'] === 4 && $mp['owner_id'] === $viewer && count($mv) === 4 && array_column($mv, 'plan_date') === $est, 'วางแผน MA 4 ครั้ง → สร้างนัด 4 ครั้งตามวันที่ประมาณ');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND kind = 'ma' AND title LIKE 'คุณรับผิดชอบ MA: SURE26001%'", [$viewer]) === 1, 'ผู้รับผิดชอบได้รับแจ้งเตือนทันที');
ok(ma_is_owner($viewer) && !ma_is_owner($noperm), 'ผู้รับผิดชอบของแผน');
as_user($viewer);
ok(ma_can_visit($mp), 'ผู้รับผิดชอบ (ดูอย่างเดียว) ยืนยัน / เลื่อน / บันทึกเข้า MA ได้');
$v1 = (int) $mv[0]['id'];
throws(function () use ($v1) { ma_visit_move($v1, ['plan_date' => '2026-04-20']); }, AppError::class, 'เลื่อนวันต้องยืนยันกับลูกค้าก่อน', 'ยืนยันวันใหม่กับลูกค้า');
$r = ma_visit_move($v1, ['plan_date' => '2026-04-02', 'confirmed' => '1']);
ok(!$r['moved'] && (int) val('SELECT confirmed FROM sure_ma_visits WHERE id = ?', [$v1]) === 1, 'ยืนยันวันเดิมกับลูกค้า (ไม่นับว่าเลื่อน)');
$r = ma_visit_move($v1, ['plan_date' => '2026-04-20', 'confirmed' => '1', 'note' => 'ลูกค้าขอเลื่อน']);
$x = one('SELECT * FROM sure_ma_visits WHERE id = ?', [$v1]);
ok($r['moved'] && $x['plan_date'] === '2026-04-20' && $x['est_date'] === '2026-04-02' && (int) $x['moved'] === 1 && $x['note'] === 'ลูกค้าขอเลื่อน', 'เลื่อนวัน (ยืนยันแล้ว): เก็บวันประมาณการเดิม + นับครั้งที่เลื่อน');
throws(function () use ($v1) { ma_visit_done($v1, ['done_date' => add_days(today(), 3)]); }, AppError::class, 'วันที่เข้า MA ห้ามเป็นวันในอนาคต', 'ไม่เกินวันนี้');
ma_visit_done($v1, ['done_date' => '2026-04-21']);
throws(function () use ($v1) { ma_visit_move($v1, ['plan_date' => '2026-05-01', 'confirmed' => '1']); }, AppError::class, 'เข้า MA แล้วเลื่อนไม่ได้', 'เข้า MA แล้ว');
as_user($noperm);
throws(function () use ($mv) { ma_visit_move((int) $mv[1]['id'], ['plan_date' => '2026-07-10', 'confirmed' => '1']); }, ForbiddenError::class, 'คนอื่นเลื่อนนัด MA ไม่ได้');
throws(function () use ($v1) { ma_visit_undo($v1); }, ForbiddenError::class, 'คนอื่นยกเลิก "เข้าแล้ว" ไม่ได้');
as_user($staff);
ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-07-01', 'visits' => '3', 'owner_id' => $staff]);
ok(ma_plan('SURE26001')['owner_id'] === $viewer, '2.15: ผู้ดูแลนัด MA (ไม่ใช่ GM) แก้วันที่ / จำนวนครั้งได้ แต่ส่งผู้รับผิดชอบมาก็ไม่เปลี่ยน');
$mv2 = ma_visits('SURE26001');
ok(count($mv2) === 3 && $mv2[0]['plan_date'] === '2026-04-20' && $mv2[0]['done_date'] === '2026-04-21' && $mv2[1]['plan_date'] === ma_estimate('2026-01-01', '2027-07-01', 3)[1], 'แก้แผน (3 ครั้ง ต่อสัญญา): ครั้งที่เข้าแล้วคงวันเดิม · ครั้งอื่นประมาณใหม่');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'คุณรับผิดชอบ MA: SURE26001%'", [$viewer]) === 1, 'ผู้รับผิดชอบเดิม: ไม่แจ้งซ้ำตอนแก้แผน');
ma_visit_done((int) $mv2[2]['id'], []);
throws(function () use ($viewer) { ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-07-01', 'visits' => '2', 'owner_id' => $viewer]); }, AppError::class, 'ลดจำนวนครั้งต่ำกว่าครั้งที่เข้าแล้วไม่ได้', 'ครั้งที่ 3 เข้า MA แล้ว');
ma_visit_undo((int) $mv2[2]['id']);
// แจ้งเตือนล่วงหน้า 7 วัน (cron) — วันละครั้งต่อวันนัด · เลื่อนวันแล้วแจ้งใหม่
$v2 = (int) $mv2[1]['id'];
$soon = add_days(today(), 5);
ma_visit_move($v2, ['plan_date' => $soon, 'confirmed' => '1']);
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'เลื่อนนัด MA: SURE26001%'", [$viewer]) === 1, 'คนอื่นเลื่อนนัด → ผู้รับผิดชอบได้รับแจ้ง');
$c1 = ma_cron(today());
ok($c1 >= 1 && (int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ?", [$viewer, 'นัด MA อีก 5 วัน: ' . ma_dev_label('SURE26001')]) === 1, 'นัด MA เหลือ ≤ 7 วัน → แจ้งผู้รับผิดชอบ');
eq(ma_cron(today()), 0, 'รันซ้ำวันเดียวกัน ไม่แจ้งซ้ำ');
eq(ma_cron(add_days(today(), 1)), 0, 'วันถัดไป (นัดเดิม) ไม่แจ้งซ้ำ');
ma_visit_move($v2, ['plan_date' => add_days(today(), 6), 'confirmed' => '1']);
eq(ma_cron(today()), 1, 'เลื่อนวันแล้ว → แจ้งวันนัดใหม่');
ok(isset(cron_daily(today())['ma']), 'งานประจำวัน (cron_daily) รวมแจ้งเตือน MA');
$up = array_column(ma_upcoming($viewer, 7), 'id');
ok(in_array((string) $v2, array_map('strval', $up), true) && !in_array((string) $v1, array_map('strval', $up), true), 'นัด MA ของฉัน: เฉพาะที่ยังไม่เข้า');
$cal = hr_calendar($viewer, substr(add_days(today(), 6), 0, 7));
$maEv = array_filter($cal[add_days(today(), 6)] ?? [], function ($e) { return $e[0] === 'ma'; });
ok(count($maEv) === 1 && strpos(array_values($maEv)[0][1], 'MA SURE26001 ครั้งที่ 2/3') === 0, 'ปฏิทินของผู้รับผิดชอบมีนัด MA');
[$stLabel, $stColor] = ma_visit_state(one('SELECT * FROM sure_ma_visits WHERE id = ?', [$v2]));
ok($stColor === 'amber' && strpos($stLabel, 'ยืนยันแล้ว') !== false, 'สถานะ "ใกล้ถึง · ยืนยันแล้ว"');
// ไม่มีผู้รับผิดชอบ → แจ้ง GM (คนที่เลือกผู้รับผิดชอบได้) ไม่แจ้ง Manager อื่น
ma_plan_save('SURE26002', ['ma_from' => today(), 'ma_to' => add_days(today(), 8), 'visits' => '2']);
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'แผน MA ใหม่ รอเลือกผู้รับผิดชอบ: SURE26002%'", [$gm]) === 1, '2.15: แผนใหม่ที่ยังไม่มีผู้รับผิดชอบ → แจ้ง GM ให้เลือก');
$before = [(int) val("SELECT COUNT(*) FROM notifications WHERE kind = 'ma' AND user_id = ?", [$manager]), (int) val("SELECT COUNT(*) FROM notifications WHERE kind = 'ma' AND user_id = ?", [$gm])];
ma_cron(today());
ok((int) val("SELECT COUNT(*) FROM notifications WHERE kind = 'ma' AND user_id = ?", [$manager]) === $before[0] && (int) val("SELECT COUNT(*) FROM notifications WHERE kind = 'ma' AND user_id = ?", [$gm]) === $before[1] + 1, 'นัด MA ที่ไม่มีผู้รับผิดชอบ → แจ้ง GM (ไม่แจ้ง Manager อื่น)');
ok(in_array('sure_ma_visits', live_tables('ma'), true) && in_array('sure_ma_plans', live_tables('devices.edit'), true), 'หน้านัด MA / หน้าเครื่องอัปเดตอัตโนมัติเมื่อแผน MA เปลี่ยน');
ma_plan_delete('SURE26002');
ok(ma_plan('SURE26002') === null && (int) val("SELECT COUNT(*) FROM sure_ma_visits WHERE dev = 'SURE26002'") === 0, 'ลบแผน MA → นัดหายด้วย');
as_user($viewer);
throws(function () { ma_plan_delete('SURE26001'); }, ForbiddenError::class, 'ผู้รับผิดชอบ (ดูอย่างเดียว) ลบแผนไม่ได้');

section('2.14: ผู้รับผิดชอบร่วมของแผน MA (เช่น Sales Co)');
ok((bool) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sure_ma_members'"), 'มีตาราง sure_ma_members');
as_user($gm);
sure_role_save('ma', [$staff, $viewer, $noperm]);
throws(function () use ($viewer) { ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-07-01', 'visits' => '3', 'owner_id' => $viewer, 'members' => ['not-a-user']]); }, AppError::class, 'ผู้รับผิดชอบร่วมต้องเลือกจากรายชื่อ', 'ผู้รับผิดชอบร่วม');
$ownerMsgs = (int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'คุณรับผิดชอบ MA: SURE26001%'", [$viewer]);
ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-07-01', 'visits' => '3', 'owner_id' => $viewer, 'members' => [$noperm, $viewer, $staff, $noperm, $gm]]);
$mp = ma_plan('SURE26001');
$mk = array_keys($mp['members']); sort($mk); $want = [$noperm, $staff, $gm]; sort($want);
ok($mk === $want && $mp['owner_id'] === $viewer, 'บันทึกผู้รับผิดชอบร่วมหลายคน (ไม่ซ้ำ ไม่รวมผู้รับผิดชอบหลัก)');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'คุณเป็นผู้รับผิดชอบร่วม MA: SURE26001%'", [$noperm]) === 1, 'ผู้รับผิดชอบร่วมได้รับแจ้งเตือนทันที');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'คุณเป็นผู้รับผิดชอบร่วม MA: SURE26001%'", [$gm]) === 0, 'คนที่บันทึกเองไม่ได้รับแจ้งเตือนตัวเอง');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'คุณรับผิดชอบ MA: SURE26001%'", [$viewer]) === $ownerMsgs, 'ผู้รับผิดชอบหลักเดิม: ไม่แจ้งซ้ำ');
ok(ma_is_owner($noperm, true), 'ผู้รับผิดชอบร่วมนับเป็นผู้รับผิดชอบของแผน');
ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-07-01', 'visits' => '3', 'owner_id' => $viewer, 'members' => [$noperm, $staff, $gm]]);
eq((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'คุณเป็นผู้รับผิดชอบร่วม MA: SURE26001%'", [$noperm]), 1, 'บันทึกแผนซ้ำ: ผู้รับผิดชอบร่วมเดิมไม่ได้รับแจ้งซ้ำ');
as_user($noperm);
ok(ma_can_visit(ma_plan('SURE26001')), 'ผู้รับผิดชอบร่วม (ไม่มีสิทธิ์ SURE) ยืนยัน / เลื่อน / บันทึกเข้า MA ได้');
throws(function () { ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-07-01', 'visits' => '2']); }, ForbiddenError::class, 'ผู้รับผิดชอบร่วมแก้แผนไม่ได้ (เฉพาะคนที่แก้ SURE ได้)');
$vv = ma_visits('SURE26001');
$v3 = (int) $vv[2]['id'];
$movedBefore = [(int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'เลื่อนนัด MA: SURE26001%'", [$viewer]), (int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'เลื่อนนัด MA: SURE26001%'", [$staff])];
ma_visit_move($v3, ['plan_date' => add_days(today(), 3), 'confirmed' => '1', 'note' => 'Sales Co ยืนยันกับลูกค้าแล้ว']);
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'เลื่อนนัด MA: SURE26001%'", [$viewer]) === $movedBefore[0] + 1
    && (int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'เลื่อนนัด MA: SURE26001%'", [$staff]) === $movedBefore[1] + 1
    && (int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'เลื่อนนัด MA: SURE26001%'", [$noperm]) === 0, 'ผู้รับผิดชอบร่วมเลื่อนวัน → แจ้งผู้รับผิดชอบหลัก + ร่วมคนอื่น (ไม่แจ้งตัวเอง)');
ok(in_array((string) $v3, array_map('strval', array_column(ma_upcoming($noperm, 7), 'id')), true), 'นัด MA ของฉัน: รวมเครื่องที่เป็นผู้รับผิดชอบร่วม');
$calCo = array_values(array_filter(hr_calendar($noperm, substr(add_days(today(), 3), 0, 7))[add_days(today(), 3)] ?? [], function ($e) { return $e[0] === 'ma'; }));
ok($calCo && strpos($calCo[0][1], '(ร่วม) MA SURE26001 ครั้งที่ 3/3') === 0, 'ปฏิทินของผู้รับผิดชอบร่วม: นัด MA ขึ้นป้าย (ร่วม)');
$calAll = array_values(array_filter(hr_calendar(null, substr(add_days(today(), 3), 0, 7))[add_days(today(), 3)] ?? [], function ($e) { return $e[0] === 'ma'; }));
ok($calAll && strpos($calAll[0][1], 'พนักงาน ดูอย่างเดียว +3: MA SURE26001') === 0, 'ปฏิทินทุกคน (GM): ชื่อผู้รับผิดชอบหลัก + จำนวนผู้รับผิดชอบร่วม');
ma_cron(today());
foreach ([[$viewer, 'หลัก'], [$staff, 'ร่วม'], [$noperm, 'ร่วม']] as [$uid, $kind]) {
    ok((int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ?', [$uid, 'นัด MA อีก 3 วัน: ' . ma_dev_label('SURE26001')]) === 1, "แจ้งล่วงหน้า (cron): ผู้รับผิดชอบ$kind ได้รับ");
}
as_user($gm);
ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-07-01', 'visits' => '3', 'owner_id' => $viewer, 'members' => []]);
ok(ma_plan('SURE26001')['members'] === [], 'เอาผู้รับผิดชอบร่วมออกได้');
as_user($noperm);
ok(!ma_can_visit(ma_plan('SURE26001')) && !ma_is_owner($noperm, true), 'เอาออกแล้ว → เลื่อนนัดเครื่องนี้ไม่ได้');
throws(function () use ($v3) { ma_visit_move($v3, ['plan_date' => add_days(today(), 4), 'confirmed' => '1']); }, ForbiddenError::class, 'เอาออกแล้วเลื่อนนัดไม่ได้');
// ไม่มีผู้รับผิดชอบหลัก แต่มีผู้รับผิดชอบร่วม → แจ้งผู้รับผิดชอบร่วม ไม่ใช่ Manager
as_user($gm);
ma_plan_save('SURE26002', ['ma_from' => today(), 'ma_to' => add_days(today(), 8), 'visits' => '2', 'owner_id' => '', 'members' => [$viewer]]);
eq(ma_unowned_count(), 0, 'แผนที่มีแค่ผู้รับผิดชอบร่วม ไม่นับว่า "ยังไม่มีผู้รับผิดชอบ"');
$mgrBefore = (int) val("SELECT COUNT(*) FROM notifications WHERE kind = 'ma' AND user_id = ?", [$manager]);
ma_cron(today());
ok((int) val("SELECT COUNT(*) FROM notifications WHERE kind = 'ma' AND user_id = ?", [$manager]) === $mgrBefore
    && (int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE 'นัด MA%SURE26002%'", [$viewer]) === 1, 'ไม่มีผู้รับผิดชอบหลัก → แจ้งผู้รับผิดชอบร่วม (ไม่แจ้ง Manager)');
ma_plan_delete('SURE26002');
eq((int) val("SELECT COUNT(*) FROM sure_ma_members WHERE dev = 'SURE26002'"), 0, 'ลบแผน → ผู้รับผิดชอบร่วมหายด้วย');

section('2.15: ตั้งค่า SURE (GM) — ผู้ดูแลนัด MA: เลือก = เห็นนัด MA · ไม่เลือก = ซ่อน');
ok((bool) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sure_role_members'"), 'มีตาราง sure_role_members');
as_user($manager);
throws(function () use ($staff) { sure_role_save('ma', [$staff]); }, ForbiddenError::class, 'Manager ที่ไม่ใช่ GM ตั้งค่า SURE ไม่ได้');
ok(!can_ma() && !ma_can_plan(), 'Manager ที่ GM ไม่ได้เลือก → ไม่เห็นนัด MA / วางแผนไม่ได้');
require_once APP_DIR . '/controllers/ma.php';
throws(function () { c_ma_index(); }, ForbiddenError::class, 'Manager ที่ไม่ได้เลือก เปิดหน้านัด MA → 403');
as_user($gm);
ok(can_ma() && ma_can_plan(), 'GM เห็นนัด MA เสมอ (ไม่ต้องเลือก)');
throws(function () { sure_role_save('ma', ['not-a-user']); }, AppError::class, 'เลือกได้เฉพาะรายชื่อพนักงาน', 'รายชื่อพนักงาน');
throws(function () { sure_role_save('nope', []); }, NotFoundError::class, 'ตั้งค่าที่ไม่มีอยู่ → ไม่พบ');
ok(isset(ma_staff_options()[$gm]) && isset(ma_staff_options()[$noperm]) && !isset(ma_staff_options()[$manager]), 'ตัวเลือกผู้รับผิดชอบ = ผู้ดูแลนัด MA + GM');
ma_plan_save('SURE26001', ['ma_from' => '2026-01-01', 'ma_to' => '2027-07-01', 'visits' => '3', 'owner_id' => $viewer, 'members' => [$noperm, $staff]]);
as_user($noperm);
ok(can_ma() && ma_can_visit(ma_plan('SURE26001')), 'ผู้ดูแลนัด MA (ไม่มีสิทธิ์ SURE) เห็นนัด MA และเลื่อนนัดเครื่องที่รับผิดชอบได้');
as_user($gm);
$res = sure_role_save('ma', [$staff]);
$rm = $res['removed']; sort($rm); $want = [$viewer, $noperm]; sort($want);
$mp = ma_plan('SURE26001');
ok($rm === $want && $res['unassigned'] === 2 && $mp['owner_id'] === null && array_keys($mp['members']) === [$staff], 'เอาออกจากผู้ดูแลนัด MA → ถอดจากผู้รับผิดชอบ / ผู้รับผิดชอบร่วมของแผน');
as_user($noperm);
ok(!can_ma() && !ma_can_visit(ma_plan('SURE26001')), 'เอาออกแล้ว → ไม่เห็นนัด MA (ซ่อน) เลื่อนนัดไม่ได้');
ok(!array_filter(hr_calendar($noperm, substr(add_days(today(), 3), 0, 7))[add_days(today(), 3)] ?? [], function ($e) { return $e[0] === 'ma'; }), 'เอาออกแล้ว → ปฏิทินไม่มีนัด MA');
eq(ma_upcoming($noperm, 30), [], 'เอาออกแล้ว → ไม่มีนัด MA ของฉัน');
as_user($viewer);
ok(!can_ma(), 'ผู้รับผิดชอบเดิมที่ถูกเอาออก → ไม่เห็นนัด MA');
as_user($staff);
ok(can_ma() && ma_can_plan(), 'คนที่ยังอยู่ในผู้ดูแลนัด MA (แก้ SURE ได้) วางแผนได้ตามเดิม');
as_user($manager);

section('2.12: หน้าดูข้อมูล + ค้นหาทุกอย่าง');
as_user($staff);
$C1 = ds()['C']['SURE001'];
$qa = rec_quick_actions('C', $C1);
ok(count(array_filter($qa, function ($a) { return strpos($a[1], 'tel:') === 0; })) >= 1, 'ปุ่มโทรหาลูกค้า');
$rel = rec_related('C', $C1);
$relB = array_values(array_filter($rel, function ($x) { return $x[1] === 'B'; }))[0] ?? null;
ok($relB && $relB[3] >= 1 && strpos((string) $relB[4], 'r=branches.new&cust=SURE001') !== false, 'ข้อมูลที่เกี่ยวข้อง: สาขาของลูกค้า + ปุ่มเพิ่มสาขา');
$D1 = ds()['D']['SURE26001'];
ok(strpos(view_value_html('D', 'buyer', visible_fields('D')['buyer'], $D1['buyer']), 'r=customers.edit&amp;id=SURE001') !== false, 'รหัสลูกค้าในหน้าเครื่องเป็นลิงก์');
ok(strpos(view_value_html('C', 'phone', visible_fields('C')['phone'], '02-123-4567'), 'href="tel:021234567"') !== false, 'เบอร์โทรกดโทรได้');
ok(strpos(view_value_html('C', 'name', visible_fields('C')['name'], '<b>x</b>'), '<b>') === false, 'ค่าในหน้าดูข้อมูลถูก escape');
$gs = global_search('SO26001');
ok(isset($gs['S']) && $gs['S']['rows'][0]['id'] === 'SO26001', 'ค้นหาทุกอย่าง: เจอการขาย');
ok(!isset($gs['T']), 'ค้นหาทุกอย่าง: พนักงานไม่เห็นตารางต้นทุน');
as_user($noperm);
eq(global_search('SO26001'), [], 'ไม่มีสิทธิ์ SURE: ค้นหาไม่เจอข้อมูล SURE');

section('2.12: GM ลบรายการลา');
as_user($staff);
$lvDel = hr_leave_request(['type' => 'ลากิจ', 'start_date' => '2027-06-15', 'reason' => 'ลบทดสอบ']);
throws(function () use ($lvDel) { hr_leave_delete($lvDel); }, ForbiddenError::class, 'พนักงานลบรายการลาไม่ได้');
as_user($manager);
throws(function () use ($lvDel) { hr_leave_delete($lvDel); }, ForbiddenError::class, 'Manager ที่ไม่ใช่ GM ลบรายการลาไม่ได้');
as_user($gm);
hr_leave_decide($lvDel, true, null);
$delRow = hr_leave_delete($lvDel);
ok($delRow['type'] === 'ลากิจ' && !val('SELECT id FROM hr_leaves WHERE id = ?', [$lvDel]), 'GM ลบรายการลา (อนุมัติแล้วก็ลบได้)');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'GM ลบรายการลา: ลากิจ 15/06/2027'", [$staff]) === 1, 'เจ้าของใบลาได้รับแจ้งว่า GM ลบรายการ');
throws(function () use ($lvDel) { hr_leave_delete($lvDel); }, NotFoundError::class, 'ลบซ้ำ → ไม่พบใบลา');
as_user($manager);

section('อัปเดตอัตโนมัติ (live) — แจ้งเตือนเด้ง + หน้าโหลดใหม่เมื่อข้อมูลเปลี่ยน');
as_user($staff);
$fp1 = live_fingerprint('hr.tasks');
ok(is_string($fp1) && strlen($fp1) === 16, 'หน้า HR มีรหัสความเปลี่ยนแปลง');
eq(live_fingerprint('hr.tasks'), $fp1, 'ข้อมูลไม่เปลี่ยน → รหัสเดิม (ไม่โหลดใหม่)');
$tLive = hr_task_save(null, ['title' => 'งานใหม่ทดสอบ live', 'due_date' => '2026-12-01']);
ok(live_fingerprint('hr.tasks') !== $fp1, 'มีงานใหม่ → รหัสเปลี่ยน (หน้าโหลดใหม่เอง)');
$fp2 = live_fingerprint('hr.tasks');
usleep(2000);
hr_task_mark($tLive, 'done');
ok(live_fingerprint('hr.tasks') !== $fp2, '2.8: มีคนกดสถานะงาน → หน้าของคนอื่นในงานโหลดใหม่เอง');
$lastN = live_last_notification();
as_user($gm);
hr_task_save(null, ['user_id' => $staff, 'title' => 'งานด่วนจาก GM', 'due_date' => '2026-12-02']);
as_user($staff);
ok(live_last_notification() > $lastN, 'แจ้งเตือนใหม่ → หน้าเว็บรู้ว่ามีแจ้งเตือนใหม่ (เด้งมุมจอ)');
eq(live_fingerprint('cost'), null, 'พนักงาน: หน้า Cost sheet ไม่ติดตาม');
ok(!in_array('sure_costs', live_tables('customers'), true) && !in_array('sure_costs', live_tables('home'), true), 'พนักงาน: ไม่แตะตารางต้นทุนเลย');
as_user($manager);
ok(in_array('sure_costs', live_tables('customers'), true), 'Manager: ติดตามตารางต้นทุนด้วย');
as_user($gm);
$liveOk = true;
foreach (['home', 'notifications', 'inspect', 'inspect.view', 'cost', 'cost.edit', 'hr', 'hr.tasks', 'hr.leave', 'hr.employee', 'customers', 'devices', 'costs', 'dashboard', 'profit', 'settings', 'users', 'gm', 'search'] as $rt) {
    try { live_fingerprint($rt); } catch (Throwable $e) { $liveOk = false; echo '    ' . $rt . ': ' . $e->getMessage() . "\n"; }
}
ok($liveOk, 'ทุกหน้าคำนวณรหัสความเปลี่ยนแปลงได้ ไม่ error');
// GM เอาคนออกจากตำแหน่ง Inspect → หน้างาน Inspect ที่เปิดค้างของคนนั้นโหลดใหม่เอง (เห็นว่าไม่มีสิทธิ์แล้วทันที)
insp_set_roles(['engineer' => [$noperm]]);
as_user($noperm);
$fpI = live_fingerprint('inspect');
as_user($gm);
insp_set_roles([]);
as_user($noperm);
ok($fpI !== null && live_fingerprint('inspect') !== $fpI, 'เอาออกจากตำแหน่ง → หน้า Inspect ที่เปิดค้างโหลดใหม่เอง');
as_user($gm);
// การถามอัปเดตอัตโนมัติไม่นับเป็นการใช้งาน (ไม่ยืดเวลาออกจากระบบเมื่อไม่ใช้งาน)
$sidT = session_record_start($staff);
q('UPDATE user_sessions SET last_seen_at = ? WHERE id = ?', ['2026-01-01 08:00:00', $sidT]);
ok(session_record_touch($sidT, $staff, false) && val('SELECT last_seen_at FROM user_sessions WHERE id = ?', [$sidT]) === '2026-01-01 08:00:00', 'ถามอัปเดตอัตโนมัติ → ไม่อัปเดตเวลาใช้งานล่าสุด');
ok(session_record_touch($sidT, $staff, true) && val('SELECT last_seen_at FROM user_sessions WHERE id = ?', [$sidT]) !== '2026-01-01 08:00:00', 'ใช้งานจริง → อัปเดตเวลาใช้งานล่าสุด');
session_record_end($sidT, 'logout');
ok(!session_record_touch($sidT, $staff, false), 'เครื่องที่ถูกสั่งออกแล้ว → การถามอัปเดตก็หลุดด้วย');

section('log ไม่มีรหัสผ่าน');
$badDb = ['pass' => 'Secret-Pass-123456'] + config('db');
try {
    db_connect($badDb);
    ok(false, 'รหัสฐานข้อมูลผิด → ต้อง error');
} catch (PDOException $e) {
    $logged = $e->getMessage() . "\n" . safe_trace($e) . "\n" . $e->getTraceAsString();
    ok(strpos($logged, 'Secret-Pass') === false, 'error เชื่อมต่อฐานข้อมูลไม่มีรหัสผ่านใน message / trace');
    ok(strpos($e->getMessage(), '1045') !== false, 'ยังบอกสาเหตุ (1045 Access denied) ให้แก้ได้');
}

section('ส่งอีเมลผ่าน SMTP (server ทดสอบ: ไม่เข้ารหัส / STARTTLS / SSL)');
$certFile = sys_get_temp_dir() . '/sure-test-cert-' . getmypid() . '.pem';
$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$crt = openssl_csr_sign(openssl_csr_new(['commonName' => '127.0.0.1'], $key), null, $key, 1);
openssl_x509_export($crt, $crtPem);
openssl_pkey_export($key, $keyPem);
file_put_contents($certFile, $crtPem . $keyPem);
$smtpDir = sys_get_temp_dir() . '/sure-test-smtp-' . getmypid();
$p1 = random_int(20000, 29000);
$p2 = $p1 + 1;
$procs = [];
foreach ([[$p1, 'plain'], [$p2, 'ssl']] as [$port, $mode]) {
    $procs[] = proc_open([PHP_BINARY, __DIR__ . '/fake_smtp.php', (string) $port, $smtpDir, $mode, $certFile], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp);
}
for ($i = 0; $i < 30; $i++) {
    $a = @fsockopen('127.0.0.1', $p1, $en, $es, 0.2);
    $b = @fsockopen('127.0.0.1', $p2, $en, $es, 0.2);
    if ($a && $b) { fclose($a); fclose($b); break; }
    usleep(100000);
}
$smtp = ['transport' => 'smtp', 'host' => '127.0.0.1', 'from' => 'noreply@example.test', 'from_name' => 'AMN SURE', 'username' => 'noreply@example.test', 'password' => 'secret', 'verify_peer' => false];
foreach (['none' => $p1, 'tls' => $p1, 'ssl' => $p2] as $enc => $port) {
    $to = "smtp-$enc@example.test";
    try {
        send_mail($to, 'ทดสอบ SMTP ภาษาไทย', "บรรทัดแรก\nรหัส 123 456\n", '<p>ทดสอบ</p>', $smtp + ['encryption' => $enc, 'port' => $port]);
        $m = mailbox_latest($smtpDir, $to);
        ok($m && $m['subject'] === 'ทดสอบ SMTP ภาษาไทย' && mailbox_code($m) === '123456', "SMTP $enc: ส่งถึง หัวเรื่องและเนื้อหาภาษาไทยถูกต้อง");
    } catch (Throwable $e) {
        ok(false, "SMTP $enc: " . $e->getMessage());
    }
}
throws(function () use ($smtp, $p2) { send_mail('x@example.test', 's', 't', 'h', ['password' => 'wrong', 'encryption' => 'ssl', 'port' => $p2] + $smtp); }, MailError::class, 'รหัส SMTP ผิด → แจ้ง error', '535');
throws(function () use ($smtp, $p2) { send_mail('x@example.test', 's', 't', 'h', ['encryption' => 'ssl', 'port' => $p2, 'verify_peer' => true] + $smtp); }, MailError::class, 'ใบรับรอง SSL ไม่น่าเชื่อถือ → ไม่ส่ง (ตรวจใบรับรองเป็นค่าเริ่มต้น)', 'เชื่อมต่อ SMTP');
throws(function () use ($smtp, $p2) { send_mail('x@example.test', 's', 't', 'h', ['encryption' => 'none', 'port' => $p2 + 7] + $smtp); }, MailError::class, 'เชื่อมต่อ SMTP ไม่ได้ → แจ้ง error', 'เชื่อมต่อ SMTP');
throws(function () { send_mail('x@example.test', 's', 't', 'h', ['transport' => 'smtp']); }, MailError::class, 'ไม่ได้ตั้งค่าอีเมล → แจ้ง error', 'ยังไม่ได้ตั้งค่า');
foreach ($procs as $pr) { proc_terminate($pr); proc_close($pr); }
@unlink($certFile);

section('ไฟร์วอลล์ของโฮสต์ (ModSecurity / OWASP CRS): ชื่อหน้าและชื่อช่องฟอร์มต้องไม่ชนคำต้องห้าม');
// เคยเกิดจริง: ?r=hr.profile ถูกโฮสต์บล็อก (403) เพราะ ".profile" อยู่ในรายการไฟล์ระบบของ rule 930120
$wafList = [];
foreach (file(__DIR__ . '/waf-lfi-os-files.txt', FILE_IGNORE_NEW_LINES) as $l) {
    $l = strtolower(trim($l));
    if ($l !== '' && $l[0] !== '#') $wafList[] = $l;
}
$wafStrings = [];
$rootDir = dirname(__DIR__);
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS)) as $f) {
    $path = (string) $f;
    if (substr($path, -4) !== '.php' || strpos($path, '/vendor/') !== false || strpos($path, '/tests/') !== false || strpos($path, '/tools/') !== false) continue;
    $src = (string) file_get_contents($path);
    if (preg_match_all('/function c_([a-z]+)_(?:post_)?([a-z_]+)\s*\(/', $src, $mm, PREG_SET_ORDER)) foreach ($mm as $x) $wafStrings[$x[1] . '.' . $x[2]] = 'หน้า';
    if (preg_match_all('/(?:url|redirect|redirect_back|post_button)\(\s*\'([a-z_.]+)\'/', $src, $mm)) foreach ($mm[1] as $x) $wafStrings[$x] = 'หน้า';
    if (preg_match_all('/name="([a-zA-Z0-9_\[\]]+)"/', $src, $mm)) foreach ($mm[1] as $x) $wafStrings[$x] = 'ช่องฟอร์ม';
    if (preg_match_all('/f_(?:input|select|checkbox|textarea)\(\s*\'([a-zA-Z0-9_]+)\'/', $src, $mm)) foreach ($mm[1] as $x) $wafStrings[$x] = 'ช่องฟอร์ม';
}
$wafHits = [];
foreach ($wafStrings as $s => $kind) {
    foreach ($wafList as $bad) if (strpos(strtolower($s), $bad) !== false) $wafHits[] = "$kind $s ← $bad";
}
ok(count($wafStrings) > 150 && count($wafList) > 1000, 'ตรวจ ' . count($wafStrings) . ' ชื่อ กับ ' . count($wafList) . ' คำต้องห้าม');
ok(!$wafHits, $wafHits ? 'ชนคำต้องห้าม: ' . implode(', ', $wafHits) : 'ไม่มีชื่อหน้า/ช่องฟอร์มที่ไฟร์วอลล์ของโฮสต์จะบล็อก');
ok(!isset($wafStrings['hr.profile']) && isset($wafStrings['hr.employee']), 'หน้าข้อมูลพนักงานใช้ชื่อ hr.employee');

section('.htaccess ของโฟลเดอร์หลัก: ไม่ทับค่าเวอร์ชัน PHP ที่ cPanel MultiPHP เขียนไว้');
$htDir = sys_get_temp_dir() . '/sure-ht-' . getmypid();
@mkdir($htDir);
$htTpl = $htDir . '/htaccess-root.txt';
$htFile = $htDir . '/.htaccess';
copy(dirname(__DIR__) . '/.htaccess', $htTpl);
eq(root_htaccess_ensure($htFile, $htDir . '/missing.txt', true), 'none', 'ไม่มีแม่แบบ (โค้ดจาก git) → ไม่ทำอะไร');
eq(root_htaccess_ensure($htFile, $htTpl, false), 'created', 'ไม่มี .htaccess → สร้างจากแม่แบบ');
ok(strpos((string) file_get_contents($htFile), 'Options -Indexes') !== false, 'ไฟล์ที่สร้างมีกฎของระบบ');
$cpanel = "# php -- BEGIN cPanel-generated handler, do not edit\n<IfModule mime_module>\n  AddHandler application/x-httpd-ea-php81 .php .php8 .phtml\n</IfModule>\n# php -- END cPanel-generated handler, do not edit\n";
file_put_contents($htFile, $cpanel);
eq(root_htaccess_ensure($htFile, $htTpl, false), 'kept', 'มี .htaccess ของ cPanel อยู่ (ระหว่างใช้งาน) → ไม่แตะ');
eq(root_htaccess_ensure($htFile, $htTpl, true), 'appended', 'ตอนติดตั้ง: มีแค่ของ cPanel → ต่อท้ายกฎของระบบ');
$htNow = (string) file_get_contents($htFile);
ok(strpos($htNow, 'ea-php81') !== false && strpos($htNow, '# AMN SURE') !== false, 'ค่าเวอร์ชัน PHP ของ cPanel ยังอยู่ + มีกฎของระบบ');
eq(root_htaccess_ensure($htFile, $htTpl, true), 'kept', 'มีกฎของระบบแล้ว → ไม่ต่อซ้ำ');
@unlink($htFile); @unlink($htTpl); @rmdir($htDir);
eq(notify_link_fix('?r=hr.profile&user=abc#docs'), '?r=hr.employee&user=abc#docs', 'ลิงก์แจ้งเตือนเก่า (hr.profile) เปิดไปหน้าใหม่ได้');
eq(notify_link_fix('?r=hr.profile'), '?r=hr.employee', 'ลิงก์แจ้งเตือนเก่า ไม่มีพารามิเตอร์');
eq(notify_link_fix('?r=hr.tasks&id=5'), '?r=hr.tasks&id=5', 'ลิงก์อื่นไม่ถูกแก้');

echo "\n" . str_repeat('─', 50) . "\nผ่าน {$GLOBALS['__TESTS']['pass']} · ไม่ผ่าน {$GLOBALS['__TESTS']['fail']}\n";
exit($GLOBALS['__TESTS']['fail'] > 0 ? 1 : 0);
