<?php
// End-to-end test ผ่าน HTTP จริง (สเปกหัวข้อ 12 ข้อ 9 — ตรวจ payload จริง ไม่ใช่แค่หน้าจอ)
// เตรียม: ติดตั้งระบบ (install.php) + ใส่ข้อมูลตัวอย่าง (php tools/seed-demo.php <manager>) แล้วรัน
//   php tests/http_test.php http://127.0.0.1:8090 <manager-email> <manager-password> <โฟลเดอร์อีเมล>
// <โฟลเดอร์อีเมล> = ที่ server เขียนอีเมลที่ส่ง ('mail' => ['transport' => 'file', 'dir' => …] หรือ tests/fake_smtp.php)
// test จะสร้างบัญชีพนักงาน 3 แบบผ่านหน้า "บัญชีผู้ใช้" (เปิดใช้งานด้วยลิงก์ในอีเมล เข้าสู่ระบบด้วยรหัสทางอีเมล)
// แล้วตรวจทุกหน้า ทุก action และทุก export ในนามแต่ละบัญชี

require __DIR__ . '/mailbox.php';
if ($argc < 5) {
    fwrite(STDERR, "วิธีใช้: php tests/http_test.php <base-url> <manager-email> <manager-password> <โฟลเดอร์อีเมล>\n");
    exit(2);
}
$base = rtrim($argv[1], '/');
$mUser = $argv[2];
$mPass = $argv[3];
$MAILDIR = $argv[4];
$tmp = sys_get_temp_dir() . '/sure-http-' . getmypid();
date_default_timezone_set('Asia/Bangkok');
$today = date('Y-m-d');
@mkdir($tmp);

$pass = 0;
$fail = 0;
function ok($c, $m) { global $pass, $fail; if ($c) { $pass++; return; } $fail++; echo "  ✗ $m\n"; }
function section($n) { echo "\n▶ $n\n"; }

class Client
{
    public $base; public $jar; public $csrf = ''; public $name; public $afterLogin = ''; public $skippedCode = false;
    public $last = ['status' => 0, 'body' => '', 'location' => null, 'headers' => ''];
    function __construct($base, $jar, $name) { $this->base = $base; $this->jar = $jar; $this->name = $name; @unlink($jar); }
    function req($method, $path, $data = null, $headers = [])
    {
        $ch = curl_init($this->base . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30]);
        if ($headers) curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }
        $raw = curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $headers = substr($raw, 0, $hs);
        $body = substr($raw, $hs);
        $loc = preg_match('/^Location:\s*(.+)$/mi', $headers, $m) ? trim($m[1]) : null;
        if (preg_match('/name="_csrf" value="([a-f0-9]+)"/', $body, $m)) $this->csrf = $m[1];
        $this->last = ['status' => $status, 'body' => $body, 'location' => $loc, 'headers' => $headers];
        return $this->last;
    }
    function get($route, $params = []) { return $this->req('GET', 'index.php?' . http_build_query(['r' => $route] + $params)); }
    /** POST แบบ multipart พร้อมไฟล์ ($files = [ชื่อช่อง => path]) */
    function upload($route, $data, $files)
    {
        if (!$this->csrf) $this->get('home');
        $data['_csrf'] = $this->csrf;
        foreach ($files as $k => $path) $data[$k] = new CURLFile($path, ['.png' => 'image/png', '.jpg' => 'image/jpeg'][substr($path, -4)] ?? 'application/pdf', basename($path));
        $ch = curl_init($this->base . '/index.php?r=' . $route);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $data, CURLOPT_TIMEOUT => 60]);
        $raw = curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $headers = substr($raw, 0, $hs);
        $loc = preg_match('/^Location:\s*(.+)$/mi', $headers, $m) ? trim($m[1]) : null;
        $this->last = ['status' => $status, 'body' => substr($raw, $hs), 'location' => $loc, 'headers' => $headers];
        return $this->last;
    }
    function post($route, $data)
    {
        if (!$this->csrf) $this->get('home');
        $data['_csrf'] = $this->csrf;
        return $this->req('POST', 'index.php?r=' . $route, $data);
    }
    /** ตาม redirect จนถึงหน้าที่แสดงผล (สูงสุด 4 ครั้ง) */
    function follow()
    {
        for ($i = 0; $i < 4 && $this->last['location']; $i++) {
            $l = $this->last['location'];
            $this->req('GET', (strpos($l, '?') === 0 ? 'index.php' : '') . preg_replace('#^https?://[^/]+/#', '', $l));
        }
        return $this->last;
    }
    function flashError() { return preg_match('/class="flash error">([^<]*)/', $this->last['body'], $m) ? html_entity_decode($m[1]) : null; }
    function flashSuccess() { return preg_match('/class="flash success">([^<]*)/', $this->last['body'], $m) ? html_entity_decode($m[1]) : null; }
    /** มีข้อความแจ้งสำเร็จที่ขึ้นต้นด้วย $text (ในบรรดาข้อความทั้งหมดที่ค้างอยู่) */
    function flashHas($text) { preg_match_all('/class="flash success">([^<]*)/', $this->last['body'], $m); foreach ($m[1] as $f) if (strpos(html_entity_decode($f), $text) === 0) return true; return false; }
    /** เข้าสู่ระบบ 2 ขั้นตอน: อีเมล + รหัสผ่าน → อ่านรหัส 6 หลักจากอีเมล → ใส่รหัส */
    function login($email, $pw, $remember = false)
    {
        global $MAILDIR;
        $this->skippedCode = false;
        $this->get('auth.login');
        $t = microtime(true);
        $r = $this->post('auth.login', ['login' => $email, 'password' => $pw]);
        $loc = (string) $r['location'];
        if ($loc !== '' && strpos($loc, 'r=auth.') === false) {
            // เครื่องที่จดจำไว้: ไม่ต้องใส่รหัสทางอีเมล
            $this->skippedCode = true;
            $this->afterLogin = $loc;
            $this->follow();
            return true;
        }
        if (strpos($loc, 'r=auth.verify') === false) return false;
        $code = mailbox_code(mailbox_latest($MAILDIR, mb_strtolower($email), $t));
        if (!$code) return false;
        $this->get('auth.verify');
        $r = $this->post('auth.verify', ['code' => $code] + ($remember ? ['remember' => '1'] : []));
        $this->afterLogin = (string) $r['location'];
        if ($this->afterLogin === '' || strpos($this->afterLogin, 'r=auth.') !== false) return false;
        $this->follow();
        return true;
    }
    /** เปิดใช้งานบัญชีจากลิงก์ในอีเมล: ตั้งรหัสผ่าน → เข้าสู่ระบบทันที */
    function activate($token, $pw)
    {
        $this->req('GET', 'index.php?r=auth.activate&t=' . $token);
        if (strpos($this->last['body'], 'name="new_password"') === false) return false;
        $r = $this->post('auth.activate', ['t' => $token, 'new_password' => $pw, 'password_confirm' => $pw]);
        if (strpos((string) $r['location'], 'r=home') === false) return false;
        $this->follow();
        return true;
    }
    function logout()
    {
        $this->get('settings');
        $this->post('auth.logout', []);
        $this->csrf = '';
    }
    /** หน้าเรียบร้อย: 200 และไม่มีข้อความ error ของระบบ */
    function okPage($label)
    {
        $b = $this->last['body'];
        $good = $this->last['status'] === 200 && strpos($b, 'ระบบขัดข้อง') === false && strpos($b, 'Fatal error') === false && strpos($b, 'Warning:') === false;
        ok($good, "[{$this->name}] $label → {$this->last['status']}" . (preg_match('/ระบบขัดข้อง[^<]*/u', $b, $m) ? ' ' . $m[0] : ''));
        return $good;
    }
}

/** ใช้ตอนต้องรู้ค่าที่พนักงาน "ต้องไม่เห็น" — ตัวเลขที่มีเฉพาะในข้อมูลต้นทุน/กำไรของชุดข้อมูลตัวอย่าง */
// (ไม่ใส่ 35,000 = VAT ของ SO26004, 20,000/40,000 = รหัสไปรษณีย์ 20000/40000, 300,000/420,000/480,000 = ค่าที่พนักงานเห็นได้)
const COST_ONLY_NUMBERS = ['450,000', '30,000', '600,000', '250,000', '90,000', '380,000', '700,000',
    '650,000', '285,000', '320,000', '740,000', '1,920,000', '870,000', '1,445,000', '1,025,000', '240,000', '60,000', '140,000', '130,000'];
const COST_ONLY_TEXT = ['ราคารับซื้อเบื้องต้น รอผลตรวจ', 'เทิร์นเครื่อง — หักจากราคาขายเครื่องใหม่', 'ฝากขาย — จ่ายเจ้าของเมื่อขายได้'];
const MANAGER_LABELS = ['ต้นทุน', 'กำไร', 'GP %', 'GP&nbsp;%', 'ความสัมพันธ์กับ SURE', 'จำนวนสาขา', 'เครื่องที่ซื้อ (เครื่อง)', 'ยอดซื้อรวม ก่อน VAT',
    'ซื้อล่าสุด', 'ยอดค้างชำระ (บาท)', 'เครื่องที่ขาย/ฝากขายให้ SURE', 'ติดต่อล่าสุด', 'นัดติดตามถัดไป', 'Manager เท่านั้น'];
const MANAGER_LINKS = ['r=dashboard', 'r=profit', 'r=costs', 'r=users'];

/**
 * ตรวจว่า response ไม่มีข้อมูลต้องห้ามของ EMPLOYEE
 * $allowSummary = หน้าค้นหา (สรุปลูกค้าอนุญาต) · $errorPage = หน้า 403 (ข้อความ "สำหรับ Manager เท่านั้น" เป็นข้อความแจ้ง ไม่ใช่ข้อมูล)
 */
function no_leak(Client $c, string $label, bool $allowSummary = false, bool $errorPage = false): void
{
    $b = $c->last['body'];
    $found = [];
    foreach (COST_ONLY_NUMBERS as $n) {
        $raw = str_replace(',', '', $n);
        if (preg_match('/(?<![\d,.])' . preg_quote($n, '/') . '(?![\d,])/', $b) || preg_match('/(?<![\d.,])' . $raw . '(\.0+)?(?![\d,])/', $b)) $found[] = $n;
    }
    if (preg_match('/\d+\.\d%/', $b, $m)) $found[] = 'percent ' . $m[0];
    foreach (COST_ONLY_TEXT as $t) if (strpos($b, $t) !== false) $found[] = $t;
    foreach (MANAGER_LINKS as $l) if (strpos($b, $l) !== false) $found[] = $l;
    $labels = $errorPage ? ['ต้นทุน', 'กำไร', 'GP %'] : MANAGER_LABELS;
    if ($allowSummary) $labels = ['ต้นทุน', 'กำไร', 'GP %', 'GP&nbsp;%', 'ความสัมพันธ์กับ SURE', 'Manager เท่านั้น'];
    foreach ($labels as $l) if (strpos($b, $l) !== false) $found[] = $l;
    ok(!$found, "[{$c->name}] $label ไม่มีข้อมูลต้องห้าม" . ($found ? ' — พบ: ' . implode(' | ', array_unique($found)) : ''));
}

// ================================================================ Manager
section('Manager: เข้าสู่ระบบ + สร้างบัญชีพนักงาน 3 แบบผ่านหน้าเว็บ');
$m = new Client($base, "$tmp/m.txt", 'manager');
ok($m->login($mUser, $mPass), 'manager เข้าสู่ระบบได้');
$m->get('home');
ok($m->last['status'] === 200 && strpos($m->last['body'], 'สวัสดี') !== false && strpos($m->last['body'], 'r=dashboard') !== false, 'Manager เข้าแล้วเห็นหน้าแรก + เมนูสรุป');
$suffix = substr((string) time(), -6);
$accounts = [];
foreach ([['staff', 1, 1], ['viewer', 1, 0], ['noperm', 0, 0]] as [$kind, $v, $ed]) {
    $u = $kind . $suffix . '@example.test';
    $pw = 'Pass' . $suffix . 'abc';
    $data = ['name' => "ทดสอบ $kind", 'email' => $u, 'role' => 'EMPLOYEE', 'active' => '1'];
    if ($v) $data['can_view'] = '1';
    if ($ed) $data['can_edit'] = '1';
    $t = microtime(true);
    $m->post('users.save', $data);
    ok(strpos((string) $m->last['location'], 'users.edit') !== false, "สร้างบัญชี $kind ด้วยอีเมล");
    $m->follow();
    ok(strpos((string) $m->flashSuccess(), 'ส่งลิงก์ตั้งรหัสผ่านไปที่ ' . $u) !== false, "ส่งลิงก์เปิดใช้งานให้ $kind แล้ว");
    $tok = mailbox_token(mailbox_latest($MAILDIR, $u, $t));
    ok($tok !== null, "$kind ได้รับลิงก์เปิดใช้งานทางอีเมล");
    $accounts[$kind] = [$u, $pw, $tok];
}

section('Manager: ทุกหน้าเปิดได้ และตัวเลขตรงเกณฑ์');
$pages = ['dashboard', 'profit', 'costs', 'costs.new', 'customers', 'branches', 'followups', 'devices', 'sales', 'payments', 'services',
    'settings', 'export', 'users', 'users.new', 'customers.new', 'branches.new', 'followups.new', 'devices.new', 'sales.new', 'payments.new', 'services.new'];
foreach ($pages as $p) { $m->get($p); $m->okPage($p); }
$m->get('dashboard', ['year' => '2026']);
foreach (['2,790,000.00', '870,000.00', '31.2%', '1,062,200.00', '1,445,000.00'] as $n) ok(strpos($m->last['body'], $n) !== false, "หน้าสรุปแสดง $n");
$m->get('profit');
foreach (['2,790,000.00', '1,920,000.00', '870,000.00'] as $n) ok(strpos($m->last['body'], $n) !== false, "หน้ากำไรแสดง $n");
ok(strpos($m->last['body'], 'row-cancelled') !== false, 'แถวยกเลิกสีเทา');
$m->get('costs');
ok(strpos($m->last['body'], 'ยังไม่ใส่ต้นทุน 0 เครื่อง') !== false, 'หน้าต้นทุน: ยังไม่ใส่ต้นทุน 0 เครื่อง');
$m->get('costs.edit', ['id' => 'SURE26001']);
ok(strpos($m->last['body'], '480,000.00') !== false && strpos($m->last['body'], '36.0%') !== false && strpos($m->last['body'], '240,000.00') !== false, 'SURE26001 ต้นทุน 480,000 · 36.0% · กำไร 240,000');
$m->get('search', ['mode' => 'customer', 'code' => 'SURE001']);
ok(strpos($m->last['body'], 'SURE001-03') !== false && strpos($m->last['body'], '1,180,000.00') !== false && strpos($m->last['body'], 'ซื้อและขายเครื่อง') !== false, 'ค้นหาลูกค้า SURE001');
$m->get('sales.edit', ['id' => 'SO26001']);
ok(strpos($m->last['body'], '770,400.00') !== false && strpos($m->last['body'], 'ชำระครบ') !== false, 'SO26001 รับชำระแล้ว 770,400 ชำระครบ');
$m->get('devices.edit', ['id' => 'SURE26001']);
ok(strpos($m->last['body'], '14/03/2027') !== false, 'SURE26001 วันหมดประกัน 14/03/2027');
$m->get('export.csv', ['t' => 'T']);
ok($m->last['status'] === 200 && strpos($m->last['body'], "\xEF\xBB\xBF") === 0 && strpos($m->last['body'], 'ต้นทุนรวม (บาท)') !== false, 'Manager export ต้นทุนเครื่องได้ (มี BOM)');
$m->get('export.csv', ['t' => 'S']);
ok(strpos($m->last['body'], 'กำไรขั้นต้น (บาท)') !== false, 'Manager export การขายมีคอลัมน์ Manager');

// ================================================================ EMPLOYEE ดู+แก้
// ================================================================ ยืนยันตัวตนทางอีเมล
section('เข้าใช้ครั้งแรกด้วยลิงก์ในอีเมล + เข้าสู่ระบบด้วยรหัสทางอีเมล');
[$su, $sp, $stok] = $accounts['staff'];
$e = new Client($base, "$tmp/e.txt", 'staff');
$e->get('auth.login');
ok(strpos($e->last['body'], 'สมัคร') === false && strpos($e->last['body'], 'r=auth.first') !== false, 'หน้าเข้าสู่ระบบไม่มีปุ่มสมัคร มีเฉพาะ "เข้าใช้ครั้งแรก"');
$e->post('auth.login', ['login' => $su, 'password' => $sp]);
$e->follow();
ok($e->flashError() === 'อีเมลหรือรหัสผ่านไม่ถูกต้อง', 'ก่อนเปิดใช้งาน → เข้าสู่ระบบไม่ได้');
$e->req('GET', 'index.php?r=auth.activate&t=' . $stok);
ok(strpos($e->last['body'], 'ตั้งรหัสผ่าน') !== false && strpos($e->last['body'], 'ทดสอบ staff') !== false, 'ลิงก์ในอีเมลเปิดหน้าตั้งรหัสผ่าน');
$e->post('auth.activate', ['t' => $stok, 'new_password' => 'short1', 'password_confirm' => 'short1']);
$e->follow();
ok(strpos((string) $e->flashError(), 'อย่างน้อย 10') !== false, 'รหัสผ่านสั้น → ปฏิเสธ');
ok($e->activate($stok, $sp), 'ตั้งรหัสผ่านจากลิงก์ → เข้าสู่ระบบทันที');
$e->req('GET', 'index.php?r=auth.activate&t=' . $stok);
ok(strpos($e->last['body'], 'ลิงก์นี้ใช้ไม่ได้แล้ว') !== false, 'ลิงก์ใช้ซ้ำไม่ได้');
$e->logout();
$e->get('auth.login');
$t = microtime(true);
$e->post('auth.login', ['login' => $su, 'password' => $sp]);
ok(strpos((string) $e->last['location'], 'r=auth.verify') !== false, 'รหัสผ่านถูก → ไปหน้ายืนยันทางอีเมล (ยังไม่เข้าสู่ระบบ)');
$e->get('customers');
ok($e->last['status'] === 303 && strpos((string) $e->last['location'], 'auth.login') !== false, 'ระหว่างรอรหัส เปิดหน้าข้อมูลไม่ได้');
$e->get('auth.verify');
ok(strpos($e->last['body'], 's•') !== false && strpos($e->last['body'], '@example.test') !== false && strpos($e->last['body'], $su) === false, 'หน้ายืนยันแสดงอีเมลแบบซ่อนบางส่วน');
$code = mailbox_code(mailbox_latest($MAILDIR, $su, $t));
ok($code !== null, 'ได้รับรหัส 6 หลักทางอีเมล');
$e->post('auth.verify', ['code' => $code === '000000' ? '111111' : '000000']);
$e->follow();
ok(strpos((string) $e->flashError(), 'รหัสไม่ถูกต้อง') === 0, 'รหัสผิด → ปฏิเสธ');
$e->post('auth.resend', []);
$e->follow();
ok(strpos((string) $e->flashError(), 'ส่งรหัสใหม่ได้อีกครั้งใน') === 0, 'ส่งรหัสใหม่ทันทีไม่ได้ (ต้องรอ 60 วินาที)');
$e->post('auth.verify', ['code' => $code]);
ok(strpos((string) $e->last['location'], 'r=home') !== false, 'รหัสถูก → เข้าสู่ระบบ');
$e->follow();
$e->logout();
$e->get('auth.verify');
ok($e->last['status'] === 303 && strpos((string) $e->last['location'], 'auth.login') !== false, 'ไม่มีการเข้าสู่ระบบค้างอยู่ → หน้ายืนยันพาไปหน้าเข้าสู่ระบบ');
$x0 = new Client($base, "$tmp/x0.txt", 'anon');
$x0->get('auth.first');
$x0->post('auth.first', ['email' => 'nobody' . $suffix . '@example.test']);
$a1 = $x0->last['location'];
$x0->post('auth.first', ['email' => $su]);
ok($a1 !== null && $a1 === $x0->last['location'] && strpos((string) $a1, 'sent=1') !== false, 'หน้าเข้าใช้ครั้งแรกตอบเหมือนกันทุกอีเมล (ไม่บอกว่าอีเมลไหนมีบัญชี)');
ok(mailbox_latest($MAILDIR, 'nobody' . $suffix . '@example.test') === null, 'อีเมลที่ไม่มีบัญชี → ไม่ได้รับอะไร (สมัครเองไม่ได้)');

section('EMPLOYEE (ดู+แก้): หน้า Manager ถูกปฏิเสธ');
ok($e->login($su, $sp), 'พนักงานเข้าสู่ระบบด้วยรหัสทางอีเมลได้');
$e->get('home');
ok($e->last['status'] === 200 && strpos($e->last['body'], 'r=search') !== false && strpos($e->last['body'], 'r=dashboard') === false, 'พนักงานเข้าแล้วเห็นหน้าแรก (มีเมนูค้นหา ไม่มีเมนูสรุป)');
foreach (['costs', 'costs.new', 'profit', 'dashboard', 'users', 'users.new'] as $p) {
    $e->get($p);
    ok($e->last['status'] === 403, "เปิด $p → 403");
    no_leak($e, "403 $p", false, true);
}
$e->get('costs.edit', ['id' => 'SURE26001']);
ok($e->last['status'] === 403, 'เปิด costs.edit → 403');
no_leak($e, '403 costs.edit', false, true);
$e->get('export.csv', ['t' => 'T']);
ok($e->last['status'] === 403, 'export ต้นทุนเครื่อง → 403');
$e->get('dashboard', ['year' => '2026']);
ok($e->last['status'] === 403, 'สรุป (เลือกปี) → 403');

section('EMPLOYEE: ทุกหน้า/ทุก export ไม่มีต้นทุน กำไร GP หรือคอลัมน์สรุปลูกค้า');
$tables = ['customers' => 'C', 'branches' => 'B', 'followups' => 'A', 'devices' => 'D', 'sales' => 'S', 'payments' => 'P', 'services' => 'V'];
foreach (array_keys($tables) as $p) {
    foreach ([[], ['cols' => 'all'], ['cols' => 'all', 'sort' => 'gp', 'dir' => 'desc'], ['cols' => 'all', 'sort' => 'totalcost'], ['f' => ['rel' => 'ผู้ซื้อ']]] as $params) {
        $e->get($p, $params);
        $e->okPage("$p " . http_build_query($params));
        no_leak($e, "$p " . urldecode(http_build_query($params)));
    }
    // ค้นหาด้วยตัวเลขต้นทุน ต้องไม่เจอแถวใด (ค้นได้เฉพาะฟิลด์ที่พนักงานเห็น)
    foreach (['450000', '480000.00', '1920000'] as $qq) {
        $e->get($p, ['q' => $qq, 'cols' => 'all']);
        ok(strpos($e->last['body'], 'ไม่พบข้อมูล') !== false || ($p === 'devices' && $qq === '480000.00'), "$p ค้นหา \"$qq\" ไม่เจอแถวจากข้อมูลต้นทุน");
    }
    $e->get($p . '.new');
    $e->okPage("$p.new");
    no_leak($e, "$p.new");
    // ทุกแถว: เปิดหน้ารายละเอียดของทุกรหัสที่อยู่ในรายการ
    $e->get($p, ['cols' => 'all']);
    preg_match_all('/r=' . $p . '\.edit&amp;id=([^"&]+)/', $e->last['body'], $mm);
    $ids = array_unique(array_map('urldecode', $mm[1]));
    ok(count($ids) > 0, "$p มีแถวให้ตรวจ");
    foreach ($ids as $id) {
        $e->get($p . '.edit', ['id' => $id]);
        $e->okPage("$p.edit $id");
        no_leak($e, "$p.edit $id");
    }
    $e->get('export.csv', ['t' => $tables[$p]]);
    ok($e->last['status'] === 200 && strpos($e->last['headers'], 'text/csv') !== false, "export $p ได้");
    no_leak($e, "export.csv $p");
}
foreach (['SURE26001', 'SURE26002', 'SURE26003', 'SURE26005', 'SURE26006', 'SURE26008'] as $code) {
    $e->get('search', ['code' => $code]);
    $e->okPage("ค้นหาเครื่อง $code");
    no_leak($e, "ค้นหาเครื่อง $code");
}
foreach (['SURE001', 'SURE002', 'SURE003', 'SURE008'] as $code) {
    $e->get('search', ['mode' => 'customer', 'code' => $code]);
    $e->okPage("ค้นหาลูกค้า $code");
    no_leak($e, "ค้นหาลูกค้า $code", true);
}
$e->get('search', ['mode' => 'customer', 'code' => 'SURE001']);
ok(strpos($e->last['body'], '1,180,000.00') !== false && strpos($e->last['body'], 'ซื้อและขายเครื่อง') !== false, 'หน้าค้นหาลูกค้า: พนักงานเห็นสรุปกับ SURE (ตามสเปก 7.2)');
foreach (['settings', 'export', 'home', 'auth.password'] as $p) {
    $e->get($p);
    if ($p === 'home') { $e->follow(); }
    $e->okPage($p);
    no_leak($e, $p);
}
$e->get('settings');
ok(strpos($e->last['body'], 'settings.add') === false && strpos($e->last['body'], 'settings.update') === false, 'หน้ารายการตัวเลือก: พนักงานไม่มีฟอร์มแก้ไข');

section('EMPLOYEE: action ที่ห้าม');
$e->get('customers');
foreach (['settings.add' => ['list' => 'ctype', 'value' => 'แอบเพิ่ม'], 'settings.vat' => ['vat' => '9'], 'settings.delete' => ['id' => '1'], 'settings.update' => ['id' => '1', 'value' => 'x', 'sort' => '1']] as $route => $data) {
    $e->post($route, $data);
    ok($e->last['status'] === 403, "POST $route → 403");
}
foreach (['customers' => 'SURE001', 'sales' => 'SO26001', 'payments' => 'RC26-0001', 'devices' => 'SURE26008', 'followups' => '1', 'branches' => 'SURE001-02', 'services' => 'SV26008'] as $p => $id) {
    $e->post($p . '.delete', ['_pk' => $id]);
    ok($e->last['status'] === 403, "ลบ $p $id → 403");
}
$e->post('costs.save', ['_pk' => 'SURE26001', 'cost' => '1']);
ok($e->last['status'] === 403, 'แก้ต้นทุน → 403');
$e->post('costs.delete', ['_pk' => 'SURE26001']);
ok($e->last['status'] === 403, 'ลบต้นทุน → 403');
$e->post('users.save', ['name' => 'แฮก', 'email' => 'hack' . $suffix . '@example.test', 'role' => 'MANAGER', 'active' => '1']);
ok($e->last['status'] === 403, 'สร้างบัญชี Manager → 403');
$m->get('sales.edit', ['id' => 'SO26001']);
ok(strpos($m->last['body'], 'SO26001') !== false, 'ข้อมูลยังอยู่ครบหลังพนักงานพยายามลบ');
$m->get('costs.edit', ['id' => 'SURE26001']);
ok(strpos($m->last['body'], '480,000.00') !== false, 'ต้นทุนไม่ถูกแก้');

section('EMPLOYEE: กรอกข้อมูลผ่านฟอร์ม C → B → D → S → P / V / A');
$e->get('customers.new');
preg_match('/id="f_id"[^>]*value="(SURE\d{3})"/', $e->last['body'], $mm);
$cust = $mm[1] ?? null;
ok($cust !== null, 'ฟอร์มลูกค้าแสดงรหัสถัดไป ' . $cust);
$custFields = ['id' => $cust, 'since' => '2026-10-21', 'name' => 'คลินิกทดสอบ <script>alert(1)</script>', 'ctype' => 'คลินิกความงาม', 'contact' => 'คุณทดสอบ',
    'prov' => 'ขอนแก่น', 'phone' => '080-000-0000', 'taxid' => '', 'status' => 'ใช้งาน'];
$e->post('customers.save', $custFields);
// server ที่มีไฟร์วอลล์ (ModSecurity) จะบล็อกข้อความ <script> ก่อนถึงระบบ (403 หน้าของเว็บเซิร์ฟเวอร์) → บันทึกด้วยชื่อที่ยังทดสอบการ escape ได้แทน
$wafBlocked = $e->last['status'] === 403 && strpos($e->last['body'], 'AMN SURE') === false;
if ($wafBlocked) {
    ok(true, 'XSS: ไฟร์วอลล์ของเว็บเซิร์ฟเวอร์บล็อก <script> ก่อนถึงระบบ');
    $e->post('customers.save', ['name' => 'คลินิกทดสอบ A&B "x"'] + $custFields);
}
ok(strpos((string) $e->last['location'], 'customers.edit') !== false, 'เพิ่มลูกค้าได้');
$e->follow();
ok($wafBlocked ? strpos($e->last['body'], 'A&amp;B &quot;x&quot;') !== false
    : strpos($e->last['body'], '<script>alert(1)</script>') === false && strpos($e->last['body'], '&lt;script&gt;') !== false, 'XSS: ชื่อถูก escape');
ok(strpos($e->last['body'], 'ภาคตะวันออกเฉียงเหนือ') !== false, 'ภาคขึ้นอัตโนมัติจากจังหวัด');
ok(strpos($e->last['body'], 'บันทึกโดย ทดสอบ staff') !== false, 'แสดง "บันทึกโดย / แก้ไขล่าสุดโดย"');
$e->get('branches.new', ['cust' => $cust]);
ok(strpos($e->last['body'], 'value="' . $cust . '-01"') !== false, 'ฟอร์มสาขา: รหัสถัดไป ' . $cust . '-01');
$e->post('branches.save', ['id' => $cust . '-01', 'cust' => $cust, 'bname' => 'สาขาแรก', 'since' => '2026-10-21', 'addr' => '1 ถ.ทดสอบ', 'prov' => 'ขอนแก่น']);
ok(strpos((string) $e->last['location'], 'branches.edit') !== false, 'เพิ่มสาขาได้');
$e->post('branches.save', ['id' => 'SURE001-09', 'cust' => $cust, 'bname' => 'ผิด', 'since' => '2026-10-21', 'addr' => '1', 'prov' => 'ขอนแก่น']);
$e->follow();
ok($e->flashError() === '⚠ รหัสสาขาไม่ตรงกับรหัสลูกค้า', 'สาขารหัสไม่ตรงลูกค้า → ถูกปฏิเสธ');
$e->get('devices.new');
preg_match('/id="f_id"[^>]*value="(SURE\d{5})"/', $e->last['body'], $mm);
$dev = $mm[1] ?? null;
ok($dev !== null, 'ฟอร์มเครื่องแสดงรหัสถัดไป ' . $dev);
$serial = 'HTTP-' . $suffix;
$e->post('devices.save', ['id' => $dev, 'regdate' => '2026-10-21', 'cat' => 'Laser', 'brand' => 'Brand H', 'model' => 'H-1', 'serial' => $serial, 'acq' => 'ซื้อขาด', 'listprice' => '555,000', 'stock' => 'พร้อมขาย']);
ok(strpos((string) $e->last['location'], 'devices.edit') !== false, 'เพิ่มเครื่องได้');
$e->get('devices.new');
preg_match('/id="f_id"[^>]*value="(SURE\d{5})"/', $e->last['body'], $mm);
$e->post('devices.save', ['id' => $mm[1] ?? '', 'regdate' => '2026-10-21', 'cat' => 'Laser', 'brand' => 'B', 'model' => 'M', 'serial' => $serial, 'acq' => 'ซื้อขาด']);
$e->follow();
ok(strpos((string) $e->flashError(), 'Serial Number นี้มีอยู่แล้ว') !== false, 'Serial ซ้ำ → ถูกปฏิเสธ');
$e->get('sales.new');
preg_match('/id="f_id"[^>]*value="(SO\d{5})"/', $e->last['body'], $mm);
$so = $mm[1] ?? null;
$sale = ['id' => $so, 'date' => '2026-10-21', 'status' => 'มัดจำ / จองแล้ว', 'dev' => $dev, 'cust' => $cust, 'branch' => 'SURE002-01', 'channel' => 'SURE ขายตรง', 'sales' => 'Sales Executive 1', 'price' => '400,000.00', 'wmonths' => '6'];
$e->post('sales.save', $sale);
$e->follow();
ok($e->flashError() === '⚠ สาขานี้ไม่ใช่ของลูกค้านี้', 'การขาย: สาขาไม่ใช่ของลูกค้า → ถูกปฏิเสธ');
$e->post('sales.save', ['date' => '1999-12-31', 'branch' => $cust . '-01'] + $sale);
$e->follow();
ok(strpos((string) $e->flashError(), '01/01/2000 ถึง 31/12/2099') !== false, 'การขาย: วันที่นอกช่วง → ถูกปฏิเสธ');
$e->post('sales.save', ['branch' => $cust . '-01'] + $sale);
ok(strpos((string) $e->last['location'], 'sales.edit') !== false, 'บันทึกการขายได้ ' . $so);
$e->follow();
ok(strpos($e->last['body'], '428,000.00') !== false && strpos($e->last['body'], 'ยังไม่ชำระ') !== false, 'การขาย: ยอดรวม VAT 428,000 · ยังไม่ชำระ');
no_leak($e, 'หน้าการขายที่พนักงานเพิ่งบันทึก');
$e->get('sales.new');
preg_match('/id="f_id"[^>]*value="(SO\d{5})"/', $e->last['body'], $mm);
$e->post('sales.save', ['id' => $mm[1] ?? '', 'branch' => $cust . '-01'] + $sale);
$e->follow();
ok($e->flashError() === 'เครื่องนี้มีการขายที่ยังไม่ยกเลิกอยู่แล้ว (' . $so . ')', 'ขายเครื่องซ้ำ → ถูกปฏิเสธ');
$e->post('payments.save', ['receipt' => 'HT' . $suffix, 'date' => '2026-10-21', 'so' => $so, 'type' => 'มัดจำ', 'method' => 'โอนเงิน', 'amount' => '100,000', 'by' => 'Finance & Accounting 1']);
ok(strpos((string) $e->last['location'], 'payments.edit') !== false, 'บันทึกรับชำระเงินได้');
$e->follow();
ok(strpos($e->last['body'], '328,000.00') !== false, 'ยอดคงค้างของการขายนี้ 328,000');
$e->post('payments.save', ['receipt' => 'HT' . $suffix, 'date' => '2026-10-21', 'so' => $so, 'type' => 'มัดจำ', 'method' => 'โอนเงิน', 'amount' => '1', 'by' => 'Finance & Accounting 1']);
$e->follow();
ok(strpos((string) $e->flashError(), 'ห้ามซ้ำ') !== false, 'เลขที่ใบเสร็จซ้ำ → ถูกปฏิเสธ');
$e->get('services.new');
preg_match('/id="f_id"[^>]*value="(SV\d{5})"/', $e->last['body'], $mm);
$sv = $mm[1] ?? '';
$e->post('services.save', ['id' => $sv, 'date' => '2026-10-21', 'dev' => $dev, 'type' => 'ซ่อม', 'eng' => 'Service Engineer 1', 'jstatus' => 'รับเรื่อง']);
ok(strpos((string) $e->last['location'], 'services.edit') !== false, 'เปิดงานบริการได้');
$e->follow();
ok(strpos($e->last['body'], 'เครื่องในสต็อก SURE') !== false, 'บริการ: เครื่องยังไม่ส่งมอบ → เครื่องในสต็อก SURE');
$e->post('followups.save', ['date' => '2026-10-21', 'cust' => $cust, 'branch' => $cust . '-01', 'topic' => 'สนใจซื้อเครื่อง', 'result' => 'เปิด / รอติดตาม', 'nextdate' => $today, 'by' => 'Sales Executive 1']);
ok(strpos((string) $e->last['location'], 'followups.edit') !== false, 'บันทึกติดตามลูกค้าได้');
$fu = preg_match('/id=(\d+)/', (string) $e->last['location'], $mm) ? $mm[1] : '';
$e->follow();
ok(strpos($e->last['body'], '>วันนี้<') !== false || strpos($e->last['body'], 'วันนี้</span>') !== false, 'ครบกำหนดติดตาม: นัดวันนี้ → วันนี้');
$e->post('sales.save', array_merge($sale, ['_pk' => $so, 'id' => 'SO99999', 'branch' => $cust . '-01', 'deliv' => '2026-10-21', 'status' => 'ส่งมอบแล้ว', 'vat' => '0', 'paid' => '9']));
ok(strpos((string) $e->last['location'], 'id=' . $so) !== false, 'แก้ไขการขาย: รหัสหลักไม่เปลี่ยน');
$e->follow();
ok(strpos($e->last['body'], '28,000.00') !== false, 'ฟิลด์อัตโนมัติ (VAT) ไม่รับค่าจากฟอร์ม');
$e->get('devices.edit', ['id' => $dev]);
ok(strpos($e->last['body'], 'ส่งมอบแล้ว') !== false, 'ใส่วันที่ส่งมอบ → เครื่องเปลี่ยนเป็น ส่งมอบแล้ว');
no_leak($e, 'หน้าเครื่องหลังขาย');

// ================================================================ ดูอย่างเดียว
section('EMPLOYEE ดูอย่างเดียว');
[$vu, $vp, $vtok] = $accounts['viewer'];
$v = new Client($base, "$tmp/v.txt", 'viewer');
ok($v->activate($vtok, $vp), 'viewer เปิดใช้งานจากลิงก์ในอีเมลได้');
$v->logout();
ok($v->login($vu, $vp), 'viewer เข้าสู่ระบบได้');
$v->get('customers');
$v->okPage('customers');
ok(strpos($v->last['body'], 'customers.new') === false, 'ไม่มีปุ่ม + เพิ่ม');
no_leak($v, 'customers');
$v->get('customers.new');
ok($v->last['status'] === 403, 'เปิดฟอร์มเพิ่ม → 403');
$v->get('customers.edit', ['id' => 'SURE001']);
$v->okPage('customers.edit');
ok(strpos($v->last['body'], 'customers.save') === false, 'หน้ารายละเอียดเป็นแบบอ่านอย่างเดียว');
$v->get('customers.edit', ['id' => 'SURE001', 'mode' => 'edit']);
ok($v->last['status'] === 200 && strpos($v->last['body'], 'ดูอย่างเดียว') !== false && strpos($v->last['body'], 'customers.save') === false && strpos($v->last['body'], 'mode=edit') === false, 'ดูอย่างเดียว: ใส่ mode=edit ก็ยังเป็นหน้าดูข้อมูล');
$v->get('devices.edit', ['id' => 'SURE26001']);
$v->okPage('devices.edit (ดูอย่างเดียว)');
ok(strpos($v->last['body'], 'id="ma"') === false && strpos($v->last['body'], 'href="?r=ma"') === false, '2.15: ไม่ได้อยู่ในผู้ดูแลนัด MA → ไม่เห็นแผน MA / เมนูนัด MA (ซ่อน)');
$v->post('ma.plan', ['dev' => 'SURE26001', 'ma_from' => '2026-01-01', 'ma_to' => '2027-01-01', 'visits' => '2']);
ok($v->last['status'] === 403, '2.12: ดูอย่างเดียว วางแผน MA ไม่ได้ → 403');
$v->post('customers.save', ['_pk' => 'SURE001', 'name' => 'แก้']);
ok($v->last['status'] === 403, 'POST แก้ไข → 403');
$v->get('export.csv', ['t' => 'S']);
ok($v->last['status'] === 200, 'export ได้');
no_leak($v, 'export sales');

// ================================================================ ไม่มีสิทธิ์ SURE
section('EMPLOYEE ที่ไม่มีสิทธิ์ SURE');
[$nu, $np, $ntok] = $accounts['noperm'];
$n = new Client($base, "$tmp/n.txt", 'noperm');
ok($n->activate($ntok, $np), 'noperm เปิดใช้งานจากลิงก์ในอีเมลได้');
$n->logout();
ok($n->login($nu, $np), 'noperm เข้าสู่ระบบได้');
$n->get('home');
$n->okPage('home');
ok(strpos($n->last['body'], 'r=customers') === false && strpos($n->last['body'], 'r=hr.tasks') !== false, 'ไม่มีสิทธิ์ SURE: ไม่เห็นเมนู SURE แต่ยังมีเมนู HR ของตัวเอง');
foreach (array_keys($tables) as $p) ok(strpos($n->last['body'], 'r=' . $p) === false, "ไม่เห็นเมนู $p");
ok(strpos($n->last['body'], 'r=settings') === false && strpos($n->last['body'], 'r=export') === false, 'ไม่เห็นเมนูตัวเลือก/export');
ok(strpos($n->last['body'], 'r=search&amp;mode=all') !== false && strpos($n->last['body'], 'id="search-sheet"') !== false, '2.12: ปุ่มค้นหาทุกอย่างมีให้ทุกคน (แคตตาล็อก / ความต้องการลูกค้า)');
ok(strpos($n->last['body'], 'data-search-chip') !== false && strpos($n->last['body'], 'r=customers') === false, '2.12: แผ่นค้นหาของคนที่ไม่มีสิทธิ์ SURE ไม่มีหมวด SURE');
foreach (array_merge(array_keys($tables), ['search', 'settings', 'export', 'costs', 'profit', 'dashboard', 'users', 'customers.new']) as $p) {
    $n->get($p);
    ok($n->last['status'] === 403, "เปิด $p → 403");
}
$n->get('customers.edit', ['id' => 'SURE001']);
ok($n->last['status'] === 403, 'เปิดรายละเอียดลูกค้า → 403');
$n->get('export.csv', ['t' => 'C']);
ok($n->last['status'] === 403, 'export → 403');
$n->get('search', ['code' => 'SURE26001']);
ok($n->last['status'] === 403 && strpos($n->last['body'], 'HF300-21A045') === false, 'ค้นหา → 403 ไม่มีข้อมูลเครื่อง');
$n->get('search', ['q' => 'SO26001']);
ok($n->last['status'] === 200 && strpos($n->last['body'], 'r=sales.edit') === false && strpos($n->last['body'], 'HF300-21A045') === false, 'ไม่มีสิทธิ์ SURE: ค้นหาได้ แต่ไม่เห็นข้อมูล SURE');
no_leak($n, 'ค้นหาทุกอย่าง (ไม่มีสิทธิ์ SURE)', false, true);
$n->get('ma', ['dev' => 'SURE26001']);
ok($n->last['status'] === 403, '2.12: ไม่มีสิทธิ์ SURE และไม่ใช่ผู้รับผิดชอบ → เปิดแผน MA ของเครื่องไม่ได้');
$n->get('ma');
ok($n->last['status'] === 403, '2.15: ไม่ได้อยู่ในผู้ดูแลนัด MA → เปิดหน้านัด MA ไม่ได้');

// ================================================================ ความปลอดภัยอื่น ๆ
section('ความปลอดภัย');
$x = new Client($base, "$tmp/x.txt", 'anon');
foreach (['customers', 'costs', 'dashboard', 'export.csv'] as $p) {
    $x->get($p, ['t' => 'T']);
    ok($x->last['status'] === 303 && strpos((string) $x->last['location'], 'auth.login') !== false, "ไม่ล็อกอิน: $p → ไปหน้าเข้าสู่ระบบ");
}
$e->req('POST', 'index.php?r=customers.save', ['id' => 'SURE999', 'name' => 'x']);
ok($e->last['status'] === 403, 'POST ไม่มี CSRF token → 403');
$m->get('users');
preg_match('/r=users\.edit&amp;id=([0-9a-f-]{36})"><b>ทดสอบ viewer<\/b><\/a><\/td><td>' . preg_quote($vu, '/') . '</', $m->last['body'], $mm);
$vid = $mm[1] ?? '';
$m->post('users.save', ['id' => $vid, 'name' => 'ทดสอบ viewer', 'email' => $vu, 'role' => 'EMPLOYEE', 'can_view' => '1']);
$v->get('customers');
ok($v->last['status'] === 303 && strpos((string) $v->last['location'], 'auth.login') !== false, 'Manager ปิดบัญชี → ผู้ใช้ถูกออกจากระบบทันที');
$m->get('users');
preg_match('/r=users\.edit&amp;id=([0-9a-f-]{36})"><b>ทดสอบ noperm<\/b><\/a><\/td><td>' . preg_quote($nu, '/') . '</', $m->last['body'], $mm);
$m->post('users.reset', ['id' => $mm[1] ?? '']);
$m->follow();
ok(strpos((string) $m->flashSuccess(), 'ส่งลิงก์ตั้งรหัสผ่านไปที่ ' . $nu) !== false, 'Manager ส่งลิงก์ตั้งรหัสผ่านใหม่ทางอีเมล');
$n->get('home');
ok($n->last['status'] === 303 && strpos((string) $n->last['location'], 'auth.login') !== false, 'ส่งลิงก์ตั้งรหัสใหม่ → ผู้ใช้ถูกออกจากระบบทันที');
ok(!$n->login($nu, $np), 'รหัสผ่านเดิมใช้ไม่ได้แล้ว');
$e->get('customers');
ok(preg_match("/Content-Security-Policy: default-src 'self'/i", $e->last['headers']) === 1, 'มี Content-Security-Policy');
ok(stripos($e->last['headers'], 'X-Frame-Options: DENY') !== false, 'มี X-Frame-Options');
$m->post('customers.delete', ['_pk' => 'SURE001']);
$m->follow();
ok(strpos((string) $m->flashError(), 'ลบไม่ได้ เพราะมีข้อมูลในตารางอื่นอ้างถึง') !== false, 'Manager ลบลูกค้าที่มีข้อมูลอ้างถึง → ข้อความที่อ่านเข้าใจ');

// ================================================================ GM
section('GM: ผู้ใช้ออนไลน์ + คุมสถานะบัญชีของทุกคน');
$m->get('gm');
if ($m->last['status'] !== 200) {
    ok($m->last['status'] === 403, 'Manager ที่ไม่ใช่ GM เปิดหน้า GM → 403');
    echo "  (บัญชี $mUser ไม่ใช่ GM — ข้ามส่วนที่ทดสอบในนาม GM)\n";
} else {
    $m->okPage('gm');
    ok(strpos($m->last['body'], 'r=gm"') !== false, 'GM เห็นเมนู "ผู้ใช้ออนไลน์ (GM)"');
    $userRow = function ($body, $email) {
        $q = preg_quote(htmlspecialchars($email), '/');
        return preg_match('/presence (on|idle|off)">[^<]*<\/span><\/td>\s*<td>(?:<div class="person-row">(?:(?!<\/tr>).)*?<div>)?<b>[^<]*<\/b>(?:\s*<span[^>]*>[^<]*<\/span>)?<div class="muted small">' . $q . '<\/div>(?:<\/div><\/div>)?(.*?)<\/tr>/s', $body, $mm) ? ['presence' => $mm[1], 'rest' => $mm[2]] : null;
    };
    $sessionSid = function ($body, $email) {
        $q = preg_quote(htmlspecialchars($email), '/');
        return preg_match('/<div class="muted small">' . $q . '<\/div><\/td>.*?name="sid" value="([0-9a-f]{32})"/s', $body, $mm) ? $mm[1] : null;
    };
    $e->get('customers');
    $m->get('gm');
    $row = $userRow($m->last['body'], $su);
    ok($row && $row['presence'] === 'on', 'พนักงานที่กำลังใช้งาน → ออนไลน์');
    ok($row && preg_match('/<td class="num">1<\/td>/', $row['rest']), 'นับเครื่องที่เปิดอยู่ 1 เครื่อง');
    $nrow = $userRow($m->last['body'], $nu);
    ok($nrow && $nrow['presence'] === 'off', 'บัญชีที่ถูกรีเซ็ตรหัส → ออฟไลน์');
    ok(strpos($m->last['body'], 'เครื่องนี้') !== false, 'เห็นเครื่องที่ตัวเองใช้อยู่');
    ok(strpos($m->last['body'], 'data-autorefresh="30"') !== false, 'หน้ารีเฟรชเองทุก 30 วินาที');

    $sid = $sessionSid($m->last['body'], $su);
    ok($sid !== null, 'รายการเครื่องที่เข้าสู่ระบบอยู่ มีเครื่องของพนักงาน');
    $m->post('gm.kick', ['sid' => (string) $sid]);
    $m->follow();
    ok(strpos((string) $m->flashSuccess(), 'ออกจากระบบบนเครื่องนั้นแล้ว') !== false, 'GM ให้ออกจากระบบรายเครื่อง');
    $e->get('customers');
    ok($e->last['status'] === 303 && strpos((string) $e->last['location'], 'auth.login') !== false, 'เครื่องที่ถูกสั่งออก → หลุดทันที');
    ok($e->login($su, $sp), 'เข้าสู่ระบบใหม่ได้');

    $m->get('gm');
    preg_match('/<div class="muted small">' . preg_quote($su, '/') . '<\/div>.*?name="id" value="([0-9a-f-]{36})"/s', $m->last['body'], $mm);
    $sid2 = $mm[1] ?? '';
    $m->post('gm.logout_all', ['id' => $sid2]);
    $m->follow();
    ok(strpos((string) $m->flashSuccess(), 'ออกจากระบบทุกเครื่องแล้ว') !== false, 'GM ให้ออกจากระบบทุกเครื่อง');
    $e->get('customers');
    ok($e->last['status'] === 303, 'พนักงานหลุดจากทุกเครื่อง');
    $m->post('gm.active', ['id' => $sid2, 'active' => '0']);
    $m->follow();
    ok(strpos((string) $m->flashSuccess(), 'ปิดบัญชี') === 0, 'GM ปิดบัญชีจากหน้า GM');
    ok(!$e->login($su, $sp), 'บัญชีที่ถูกปิด → เข้าสู่ระบบไม่ได้');
    $m->post('gm.active', ['id' => $sid2, 'active' => '1']);
    $m->follow();
    ok($e->login($su, $sp), 'GM เปิดบัญชีคืน → เข้าสู่ระบบได้');
    $m->get('gm');
    ok(strpos($m->last['body'], 'GM สั่งออกจากระบบ') !== false && strpos($m->last['body'], 'เข้าไม่สำเร็จ') !== false, 'ประวัติแสดงการถูกสั่งออก และการเข้าไม่สำเร็จ');

    // Manager คนที่ 2 (ไม่ใช่ GM)
    $mu2 = 'mgr' . $suffix . '@example.test';
    $mp2 = 'Mgr' . $suffix . 'pass';
    $t = microtime(true);
    $m->post('users.save', ['name' => 'ทดสอบ manager2', 'email' => $mu2, 'role' => 'MANAGER', 'active' => '1']);
    $m2 = new Client($base, "$tmp/m2.txt", 'manager2');
    ok($m2->activate((string) mailbox_token(mailbox_latest($MAILDIR, $mu2, $t)), $mp2), 'Manager คนที่ 2 เปิดใช้งานบัญชี');
    $m2->get('gm');
    ok($m2->last['status'] === 403, 'Manager ที่ไม่ใช่ GM เปิดหน้า GM → 403');
    $m2->get('users');
    ok(strpos($m2->last['body'], 'r=gm"') === false, 'Manager ที่ไม่ใช่ GM ไม่เห็นเมนู GM');
    $m->get('users');
    preg_match('/r=users\.edit&amp;id=([0-9a-f-]{36})"><b>[^<]*<\/b><\/a><\/td><td>' . preg_quote(mb_strtolower($mUser), '/') . '</', $m->last['body'], $mm);
    $gmId = $mm[1] ?? '';
    ok($gmId !== '' && strpos($m2->last['body'], 'id=' . $gmId) === false, 'Manager คนอื่นไม่มีลิงก์แก้บัญชี GM');
    $m2->get('users.edit', ['id' => $gmId]);
    ok($m2->last['status'] === 403, 'Manager คนอื่นเปิดหน้าแก้บัญชี GM → 403');
    $m2->post('users.save', ['id' => $gmId, 'name' => 'x', 'email' => $mUser, 'role' => 'MANAGER']);
    ok($m2->last['status'] === 403, 'Manager คนอื่นปิดบัญชี GM → 403');
    $m2->post('users.reset', ['id' => $gmId]);
    ok($m2->last['status'] === 403, 'Manager คนอื่นรีเซ็ตรหัสผ่าน GM → 403');
    $m2->post('gm.logout_all', ['id' => $gmId]);
    ok($m2->last['status'] === 403, 'Manager คนอื่นสั่ง GM ออกจากระบบ → 403');
    // 2.11: Cost sheet เห็นเฉพาะผู้รับผิดชอบที่ GM เลือก + GM
    $m2->get('cost');
    ok($m2->last['status'] === 403, '2.11: Manager ที่ไม่ได้รับมอบหมาย เปิด Cost sheet → 403');
    $m2->get('home');
    ok(strpos($m2->last['body'], 'href="?r=cost"') === false && strpos($m2->last['body'], 'href="?r=secost"') === false, '2.11: Manager ที่ไม่ได้รับมอบหมาย ไม่มีเมนู Cost sheet');
    $e->get('gm');
    ok($e->last['status'] === 403, 'พนักงานเปิดหน้า GM → 403');
    $m->get('home');
    ok(strpos((string) $m->last['location'], 'auth.login') === false, 'GM ยังอยู่ในระบบ');
    $m->get('gm');
    preg_match('/<div class="muted small">' . preg_quote($mu2, '/') . '<\/div>.*?name="id" value="([0-9a-f-]{36})"/s', $m->last['body'], $mm);
    $m->post('gm.active', ['id' => $mm[1] ?? '', 'active' => '0']);
    $m2->get('users');
    ok($m2->last['status'] === 303, 'GM ปิดบัญชี Manager คนอื่นได้ → Manager นั้นหลุดทันที');
}

// ================================================================ เวอร์ชัน 2.0
section('v2.0: หน้าใหม่เปิดได้ และสิทธิ์ของแต่ละหน้า');
$m->get('gm');
$isGm = $m->last['status'] === 200;
// สวิตช์ LINE ('line_oa' ใน config ของ server): ปิด → หน้า line = 404 ทุกคน · เปิด → GM 200 / คนอื่น 403
$m->get('line');
$lineOn = $m->last['status'] === ($isGm ? 200 : 403);
echo '  (LINE OA ' . ($lineOn ? 'เปิด' : 'พักไว้') . " บน server นี้)\n";
$mgrPages = ['home', 'notifications', 'catalog', 'inspect', 'inspect.new', 'cost', 'hr', 'hr.tasks', 'hr.leave', 'hr.employee'];
if ($isGm) $mgrPages = array_merge($mgrPages, ['hr.team', 'cost.settings']);
if ($isGm && $lineOn) $mgrPages[] = 'line';
foreach ($mgrPages as $p) { $m->get($p); $m->okPage($p); }
// 2.6: Manager / GM (outsource) กลับมาอยู่ในหน้า HR — แต่ไม่มี Goal / KPI และวันลา
$m->get('hr', ['period' => '2026']);
$m->okPage('hr ทั้งปี (Manager)');
ok(strpos($m->last['body'], 'id="goals"') === false && strpos($m->last['body'], 'ไม่มี Goal / KPI และวันลา') !== false, 'ภาพรวมของ Manager: ไม่มี Goal / KPI และวันลา');
$m->get('hr.employee');
ok(strpos($m->last['body'], 'ประวัติการทำงาน') !== false && strpos($m->last['body'], 'เอกสารของพนักงาน') !== false && strpos($m->last['body'], 'สิทธิ์วันลา') === false && strpos($m->last['body'], 'name="photo"') !== false, 'หน้าข้อมูลของ Manager: มีประวัติ + เอกสาร + รูป แต่ไม่มีโควตาวันลา');
$m->get('hr.leave');
ok(strpos($m->last['body'], 'สิทธิ์วันลาของฉัน') === false && strpos($m->last['body'], 'name="start_date"') === false, 'Manager ไม่มีฟอร์มขอลาและโควตาวันลาของตัวเอง');
if ($isGm) {
    $m->get('hr.team', ['period' => '2026']);
    $m->okPage('ภาพรวมทุกคน ทั้งปี');
    ok(strpos($m->last['body'], 'id="managers"') !== false && strpos($m->last['body'], 'ไม่นับ KPI และวันลา') !== false && strpos($m->last['body'], 'id="staff"') !== false, 'ภาพรวมทุกคน: พนักงานประจำ + Manager แยกตาราง (Manager ไม่นับ KPI / วันลา)');
}
foreach (['hr', 'hr.tasks', 'hr.leave', 'hr.employee', 'notifications', 'catalog'] as $p) { $e->get($p); $e->okPage("พนักงาน $p"); no_leak($e, "พนักงาน $p"); }
foreach (['inspect.new', 'cost', 'cost.settings', 'hr.team'] as $p) { $e->get($p); ok($e->last['status'] === 403, "พนักงาน (ไม่อยู่ในตำแหน่ง Inspect) เปิด $p → 403"); }
$e->get('line');
ok($e->last['status'] === ($lineOn ? 403 : 404), 'พนักงานเปิดหน้า ตั้งค่า LINE → ' . ($lineOn ? 403 : 404));
ok(strpos($e->last['body'], 'r=cost"') === false, 'พนักงานไม่เห็นเมนู Cost sheet');

if (!$isGm) {
    echo "  (บัญชี $mUser ไม่ใช่ GM — ข้ามส่วนที่ทดสอบในนาม GM)\n";
} else {
    section('v2.0: งาน Inspect ผ่านหน้าเว็บ');
    $m->get('users');
    preg_match('/r=users\.edit&amp;id=([0-9a-f-]{36})"><b>ทดสอบ staff<\/b><\/a><\/td><td>' . preg_quote($su, '/') . '</', $m->last['body'], $mm);
    $sid = $mm[1] ?? '';
    // 2.2.1: เห็นงาน Inspect เฉพาะคนที่ GM ใส่ในตำแหน่ง (สิทธิ์ Inspect ในหน้าบัญชีผู้ใช้เลิกใช้) · ทุกตำแหน่งกรอกได้ทุกขั้น
    $m->get('users.edit', ['id' => $sid]);
    ok(strpos($m->last['body'], 'name="insp_view"') === false && strpos($m->last['body'], 'ไม่ได้อยู่ในตำแหน่งผู้รับผิดชอบ') !== false, 'หน้าบัญชีผู้ใช้ไม่มีช่องสิทธิ์ Inspect แล้ว — บอกว่าอยู่ในตำแหน่งไหน');
    $m->post('users.save', ['id' => $sid, 'name' => 'ทดสอบ staff', 'email' => $su, 'role' => 'EMPLOYEE', 'active' => '1', 'can_view' => '1', 'can_edit' => '1', 'insp_view' => '1', 'insp_edit' => '1']);
    $e->get('inspect');
    ok($e->last['status'] === 303 && strpos((string) $e->last['location'], 'r=catalog') !== false, 'ไม่ได้อยู่ในตำแหน่ง → เปิดงาน Inspect แล้วไปแคตตาล็อกเครื่อง (ส่งค่าสิทธิ์ Inspect แบบเดิมมาก็แก้ไม่ได้)');
    $e->get('catalog');
    ok($e->last['status'] === 200 && strpos($e->last['body'], '<h1>แคตตาล็อกเครื่อง</h1>') !== false && strpos($e->last['body'], 'r=catalog"') !== false && strpos($e->last['body'], 'r=inspect"') === false && strpos($e->last['body'], '+ รับแจ้ง Inspect') === false, 'แคตตาล็อกเครื่อง: เมนูแคตตาล็อก ไม่มีเมนูงาน Inspect');
    $m->get('cost.settings');
    ok(strpos($m->last['body'], 'name="roles[engineer][]"') !== false && strpos($m->last['body'], 'name="roles[salesco][]"') !== false && strpos($m->last['body'], 'name="roles[receiver][]"') !== false, 'GM เห็นฟอร์มผู้รับผิดชอบประจำตำแหน่ง 3 ตำแหน่ง');
    // เก็บคนที่อยู่ในตำแหน่งเดิมไว้ (ไม่ทับข้อมูลจริงของ server)
    preg_match_all('/name="roles\[(\w+)\]\[\]" value="([0-9a-f-]{36})" checked/', $m->last['body'], $cm, PREG_SET_ORDER);
    $origRoles = ['receiver' => [], 'salesco' => [], 'engineer' => []];
    foreach ($cm as $c) if ($c[2] !== $sid) $origRoles[$c[1]][] = $c[2];
    $e->post('cost.insp_roles', ['roles' => ['engineer' => [$sid]]]);
    ok($e->last['status'] === 403, 'พนักงานตั้งผู้รับผิดชอบเองไม่ได้ (GM เท่านั้น)');
    $withMe = $origRoles;
    $withMe['engineer'][] = $sid;
    $m->post('cost.insp_roles', ['roles' => $withMe]);
    $m->follow();
    ok($m->flashHas('บันทึกผู้รับผิดชอบงาน Inspect แล้ว') && preg_match('/value="' . preg_quote($sid, '/') . '" checked/', $m->last['body']) === 1, 'GM ใส่พนักงานเป็น Service Engineer ประจำตำแหน่ง');
    // 2.11: ผู้กรอก Cost sheet (Service Engineer) แยกจากตำแหน่ง Inspect — เก็บค่าเดิมไว้คืนทีหลัง
    $m->get('cost.settings');
    preg_match_all('/id="sm_[0-9a-f]{8}" name="members\[\]" value="([0-9a-f-]{36})" checked/', $m->last['body'], $smm);
    $origSe = array_values(array_diff($smm[1], [$sid]));
    preg_match_all('/id="cm_[0-9a-f]{8}" name="members\[\]" value="([0-9a-f-]{36})" checked/', $m->last['body'], $cmm2);
    $origCostMembers = $cmm2[1];
    ok(strpos($m->last['body'], 'id="cost-members"') !== false && strpos($m->last['body'], 'id="se-members"') !== false, '2.11: ตั้งค่า: ผู้รับผิดชอบ Cost sheet (หลายคน) + ผู้กรอก Cost sheet (Service Engineer)');
    $m->post('cost.se_members', ['members' => $origSe]);
    $m->get('users.edit', ['id' => $sid]);
    ok(strpos($m->last['body'], 'อยู่ในตำแหน่ง: <b>Service Engineer</b>') !== false, 'หน้าบัญชีผู้ใช้แสดงตำแหน่ง');
    $e->get('notifications');
    ok(strpos($e->last['body'], 'คุณได้รับมอบหมายเป็น Service Engineer ของงาน Inspect') !== false, 'พนักงานได้รับแจ้งว่าได้รับมอบหมาย');
    $e->get('inspect');
    ok($e->last['status'] === 200 && strpos($e->last['body'], 'r=inspect"') !== false && strpos($e->last['body'], '+ รับแจ้ง Inspect') !== false, 'อยู่ในตำแหน่ง → เห็นเมนูงาน Inspect + ปุ่มรับแจ้ง');
    // ไม่แบ่งขั้น: Service Engineer รับแจ้งและลงข้อมูลเครื่องเองได้ (สลับกันกรอกจนจบงาน)
    $e->post('inspect.create', ['clinic' => 'คลินิกทดสอบ ' . $suffix, 'phone' => '081-555-' . substr($suffix, -4), 'received_date' => $today]);
    ok(preg_match('/r=inspect\.view&id=(\d+)/', (string) $e->last['location'], $mm) === 1, 'รับแจ้ง Inspect → เปิดหน้างาน');
    $iid = $mm[1] ?? '0';
    $e->follow();
    ok(preg_match('/SURE-INS\d{3}\/' . substr($today, 0, 4) . '/', $e->last['body']) === 1 && strpos((string) $e->flashSuccess(), 'รับแจ้งแล้ว') === 0, 'ได้รหัส SURE-INS###/ปี');
    ok(strpos($e->last['body'], 'name="step" value="1"') !== false && strpos($e->last['body'], 'name="step" value="2"') !== false && strpos($e->last['body'], 'name="step" value="3"') !== false && strpos($e->last['body'], 'name="step" value="4"') !== false, 'เห็นฟอร์มครบทั้ง 4 ขั้น (ไม่แบ่งขั้นตามตำแหน่ง)');
    ok(preg_match('#<div class="pr-label">Service Engineer</div>\s*<div class="pr-names">[^<]*ทดสอบ staff#', $e->last['body']) === 1, 'กล่องผู้รับผิดชอบแสดงชื่อในตำแหน่ง');
    $e->post('inspect.step', ['id' => $iid, 'step' => 2, 'serial' => 'HTTP-SN-' . $suffix, 'brand' => 'Candela', 'model' => 'GentleMax Pro', 'device_name' => 'Long Pulse Nd Yag / 755', 'amn_no' => 'A' . $suffix]);
    $e->follow();
    ok(strpos((string) $e->flashSuccess(), 'บันทึกขั้นที่ 2') === 0, 'Service Engineer ลงข้อมูลเครื่อง (ขั้น 2) แทน Sales Co ได้');
    $e->get('home');
    ok(strpos($e->last['body'], 'งาน Inspect ที่รอขั้นของฉัน') !== false, 'หน้าแรก: งาน Inspect ที่รอขั้นของฉัน');
    $e->get('secost');
    ok($e->last['status'] === 403, '2.11: Service Engineer ในงาน Inspect ยังไม่ได้เป็นผู้กรอก Cost sheet (SE) → เปิดไม่ได้ (แยกกัน)');
    $e->post('cost.se_members', ['members' => [$sid]]);
    ok($e->last['status'] === 403, 'พนักงานเลือกผู้กรอก Cost sheet (SE) เองไม่ได้');
    $m->post('cost.se_members', ['members' => array_merge($origSe, [$sid])]);
    $m->follow();
    ok($m->flashHas('บันทึกผู้กรอก Cost sheet (Service Engineer) แล้ว'), '2.11: GM เลือกพนักงานเป็นผู้กรอก Cost sheet (Service Engineer)');
    $e->get('inspect', ['mine' => 1]);
    ok(strpos($e->last['body'], 'คลินิกทดสอบ ' . $suffix) !== false, 'งานขึ้นใน "งานของฉัน"');
    $e->post('inspect.step', ['id' => $iid, 'step' => 3, 'visit_date' => $today, 'backend_condition' => 'ใช้งานได้ 80%']);
    // 2.7: ขั้น 4 บันทึกบางส่วนได้ · ส่งไปทำ Cost sheet ต้องกรอกครบทุกช่อง
    $e->post('inspect.step', ['id' => $iid, 'step' => 4, 'onsite_date' => $today, 'onsite_condition' => 'Laser head อ่อน', 'drive_link' => 'https://drive.google.com/drive/folders/test' . $suffix]);
    $e->follow();
    ok($e->flashHas('บันทึกขั้นที่ 4 แล้ว (ยังไม่ส่ง') && strpos($e->last['body'], 'กรอกผลหน้างานแล้วบางส่วน') !== false && strpos($e->last['body'], 'name="send" value="1"') !== false, 'ขั้น 4 บันทึกบางส่วน (แนบลิงก์แล้ว) → ยังไม่ไป Cost sheet + มีปุ่มส่ง');
    $e->post('inspect.step', ['id' => $iid, 'step' => 4, 'send' => '1', 'onsite_date' => $today, 'onsite_condition' => 'Laser head อ่อน', 'drive_link' => 'https://drive.google.com/drive/folders/test' . $suffix]);
    $e->follow();
    ok(strpos((string) $e->flashError(), 'ประวัติการซ่อม (ที่พบหน้างาน)') !== false && strpos($e->last['body'], 'พร้อมทำ Cost sheet') === false, 'กดส่งทั้งที่ยังไม่ครบ → บอกช่องที่ขาด (ไม่ส่ง)');
    $e->post('inspect.step', ['id' => $iid, 'step' => 4, 'send' => '1', 'onsite_date' => $today, 'onsite_condition' => 'Laser head อ่อน', 'onsite_history' => 'เปลี่ยนเลนส์ 2024', 'drive_link' => 'https://drive.google.com/drive/folders/test' . $suffix]);
    $e->follow();
    ok(strpos((string) $e->flashSuccess(), 'ส่งไปทำ Cost sheet แล้ว') === 0 && strpos($e->last['body'], 'รอ Service Engineer กรอกรายการ') !== false && strpos($e->last['body'], 'รายการสำหรับ Cost sheet') !== false, '2.10: กรอกครบแล้วกดส่ง → Service Engineer ไปหน้ากรอกรายการต่อทันที');
    // 2.10: ขั้น Service Engineer — กรอกรายการอุปกรณ์ / Part No. / ข้อมูลเบื้องต้น (ไม่มีราคา) → ส่งให้ Manager
    ok(strpos($e->last['body'], '[est]') === false && strpos($e->last['body'], '[real]') === false && strpos($e->last['body'], 'ราคาประเมิน') === false, 'หน้า Service Engineer ไม่มีช่องราคา');
    ok(strpos($e->last['body'], 'ทำสีตัวเครื่อง') !== false, 'มีรายการปรับสภาพเริ่มต้นให้');
    $e->get('secost');
    $e->okPage('secost');
    ok(strpos($e->last['body'], 'คลินิกทดสอบ ' . $suffix) !== false, 'งานขึ้นในรายการรอกรอกของ Service Engineer');
    $e->get('home');
    ok(strpos($e->last['body'], 'รอกรอกรายการ Cost sheet (Service Engineer)') !== false && strpos($e->last['body'], 'href="?r=secost"') !== false, 'หน้าแรก + เมนู: งานรอกรอกรายการ (Service Engineer)');
    $m->get('cost.edit', ['id' => $iid]);
    ok($m->last['status'] === 303 && strpos((string) $m->last['location'], 'secost.edit') !== false, 'Manager เปิด Cost sheet ก่อน SE ส่ง → พาไปหน้ากรอกรายการ (กรอกแทนได้)');
    $e->post('secost.save', ['id' => $iid, 'items' => ['acc' => [['name' => 'Handpiece 755 ' . $suffix, 'spec' => 'P/N 7010-1234', 'qty' => '1', 'flag' => 'ต้องซื้อ', 'est' => '99999']]], 'se_note' => 'ทดสอบ SE ' . $suffix]);
    $e->follow();
    ok($e->flashHas('บันทึกแล้ว (ยังไม่ส่ง)') && strpos($e->last['body'], 'Handpiece 755 ' . $suffix) !== false && strpos($e->last['body'], 'P/N 7010-1234') !== false && strpos($e->last['body'], '99,999') === false, 'SE บันทึกรายการ (ยังไม่ส่ง) — ราคาที่แอบส่งมาไม่ถูกบันทึก');
    // เอารายการออก (ให้ตัวเลข Cost sheet ด้านล่างตรงเดิม) แล้วส่ง
    $e->post('secost.save', ['id' => $iid, 'submit' => '1', 'items' => ['refurb' => []], 'se_note' => 'Laser head อ่อน ' . $suffix]);
    $e->follow();
    ok($e->flashHas('ส่งรายการแล้ว') && strpos($e->last['body'], 'ส่งรายการแล้ว') !== false && strpos($e->last['body'], 'name="submit"') === false, 'SE กดส่ง → ดูได้อย่างเดียว');
    $e->post('secost.save', ['id' => $iid, 'items' => [], 'se_note' => 'แก้']);
    $e->follow();
    ok(strpos((string) $e->flashError(), 'แก้ไม่ได้') !== false, 'ส่งแล้วแก้ไม่ได้');
    $e->get('inspect.view', ['id' => $iid]);
    ok(strpos($e->last['body'], 'name="step" value="4"') === false && strpos($e->last['body'], 'ส่งไปทำ Cost sheet แล้ว') !== false, 'ส่งแล้ว: ผู้รับผิดชอบดูได้อย่างเดียว');
    ok(strpos($e->last['body'], 'เริ่มทำ Cost sheet') === false && strpos($e->last['body'], 'r=cost.edit') === false, 'พนักงานไม่เห็นปุ่ม Cost sheet');
    $e->get('cost.edit', ['id' => $iid]);
    ok($e->last['status'] === 403, 'พนักงานเปิด Cost sheet → 403');
    $m->get('home');
    ok(strpos($m->last['body'], 'พร้อมทำ Cost sheet') !== false, 'หน้าแรกของ Manager มีงานพร้อมทำ Cost sheet + แจ้งเตือน');
    $m->get('inspect', ['status' => 'all']);
    ok(strpos($m->last['body'], '<option value="all" selected>ทั้งหมด</option>') !== false && strpos($m->last['body'], 'คลินิกทดสอบ ' . $suffix) !== false, 'ตัวกรองสถานะ "ทั้งหมด" ใช้ได้ (ไม่เด้งกลับเป็น ยังไม่เสร็จ)');
    // เอาออกจากตำแหน่ง → หายทันที
    $m->post('cost.insp_roles', ['roles' => $origRoles]);
    $m->post('cost.se_members', ['members' => $origSe]);
    $e->get('secost');
    ok($e->last['status'] === 403, '2.11: GM เอาออกจากผู้กรอก Cost sheet (SE) → เปิดไม่ได้ทันที');
    $e->get('catalog');
    ok($e->last['status'] === 200 && strpos($e->last['body'], '<h1>แคตตาล็อกเครื่อง</h1>') !== false && strpos($e->last['body'], 'GentleMax Pro') !== false && strpos($e->last['body'], 'r=inspect"') === false, 'GM เอาออกจากตำแหน่ง → เหลือแคตตาล็อกเครื่อง · เห็นเครื่องที่ตรวจเสร็จแล้ว');
    ok(strpos($e->last['body'], 'รอราคา') !== false, 'แคตตาล็อก: Cost sheet ยังไม่อนุมัติ → รอราคา');
    ok(strpos($e->last['body'], 'คลินิกทดสอบ') === false && strpos($e->last['body'], 'HTTP-SN-') === false && strpos($e->last['body'], 'r=inspect.view') === false, 'แคตตาล็อก: ไม่มีชื่อคลินิก Serial หรือลิงก์ไปรายละเอียดงาน');
    $e->get('catalog', ['q' => 'คลินิกทดสอบ ' . $suffix]);
    ok(strpos($e->last['body'], 'ไม่พบเครื่องที่ค้นหา') !== false, 'แคตตาล็อก: ค้นด้วยชื่อคลินิกไม่ได้');
    $m->get('catalog');
    ok($m->last['status'] === 200 && strpos($m->last['body'], 'GentleMax Pro') !== false, 'แคตตาล็อก: GM / Manager ก็เปิดได้');
    $e->get('inspect.view', ['id' => $iid]);
    ok($e->last['status'] === 403 && strpos($e->last['body'], 'แคตตาล็อก') !== false, 'แคตตาล็อก: เปิดรายละเอียดงานไม่ได้ (ข้อมูลคลินิก สภาพ ประวัติซ่อม)');
    $e->post('inspect.step', ['id' => $iid, 'step' => 3, 'backend_condition' => 'x']);
    ok($e->last['status'] === 403, 'เอาออกแล้วบันทึกขั้นไม่ได้');
    // 2.2: ลบงานที่ลงผิด / ทดสอบ (Manager) — ลบงานล่าสุดของปี รหัสกลับมาใช้ได้
    $m->get('inspect.new');
    preg_match('/SURE-INS\d{3}\/\d{4}/', $m->last['body'], $nm);
    $nextCode = $nm[0] ?? '?';
    $m->post('inspect.create', ['clinic' => 'ลงผิด ' . $suffix, 'phone' => '1', 'received_date' => $today]);
    preg_match('/r=inspect\.view&id=(\d+)/', (string) $m->last['location'], $mm);
    $delId = $mm[1] ?? '0';
    $m->get('inspect.view', ['id' => $delId]);
    ok($isGm ? (strpos($m->last['body'], 'ลบทั้งงาน (GM)') !== false && strpos($m->last['body'], 'งานที่รับแจ้งถัดไปจะใช้รหัส <b>' . $nextCode) !== false) : strpos($m->last['body'], 'ลบทั้งงาน') === false, $isGm ? 'GM เห็นปุ่มลบทั้งงาน + บอกว่ารหัสจะกลับมาใช้' : 'Manager ที่ไม่ใช่ GM ไม่เห็นปุ่มลบงาน');
    $e->get('inspect.view', ['id' => $delId]);
    ok($e->last['status'] === 403, 'แคตตาล็อก: เปิดงานที่ยังตรวจไม่เสร็จไม่ได้');
    $e->get('catalog');
    ok(strpos($e->last['body'], 'ลงผิด ' . $suffix) === false, 'ดูอย่างเดียว: งานที่ยังตรวจไม่เสร็จไม่ขึ้นในรายการ');
    $e->post('inspect.delete', ['id' => $delId]);
    ok($e->last['status'] === 403, 'พนักงานลบงานไม่ได้');
    if ($isGm) {
        $m->post('inspect.delete', ['id' => $delId]);
        $m->follow();
        ok($m->flashHas('ลบงาน ' . $nextCode . ' แล้ว — งานที่รับแจ้งถัดไปจะใช้รหัส ' . $nextCode), 'GM ลบงานแล้ว — แจ้งว่างานถัดไปใช้รหัสเดิม');
        $m->get('inspect.view', ['id' => $delId]);
        ok($m->last['status'] === 404, 'งานที่ลบเปิดไม่ได้แล้ว');
        $m->get('inspect.new');
        ok(strpos($m->last['body'], $nextCode) !== false, 'หน้ารับแจ้ง: รหัสถัดไปกลับเป็น ' . $nextCode);
    } else {
        $m->post('inspect.delete', ['id' => $delId]);
        ok($m->last['status'] === 403, 'Manager ที่ไม่ใช่ GM ลบงานไม่ได้');
    }
    $e->get('inspect.view', ['id' => $iid]);
    ok($e->last['status'] === 403, 'คนนอกตำแหน่งเปิดงานไม่ได้');

    section('v2.0: Cost sheet → อนุมัติพร้อมลายเซ็น → PDF → รับเข้า SURE');
    $m->get('cost.edit', ['id' => $iid]);
    $m->okPage('cost.edit');
    ok(strpos($m->last['body'], 'Candela') !== false && strpos($m->last['body'], '7) สูตรที่ระบบใช้คำนวณ') !== false && strpos($m->last['body'], '8) ผลการประเมิน') !== false, 'Cost sheet ครบทุกหัวข้อ ดึงข้อมูลเครื่องจากงาน Inspect');
    ok(strpos($m->last['body'], 'ข้อมูลจาก Service Engineer') !== false && strpos($m->last['body'], 'Laser head อ่อน ' . $suffix) !== false, '2.10: Manager เห็นข้อมูลเบื้องต้นจาก Service Engineer ในหน้า Cost sheet');
    $e->get('secost.edit', ['id' => $iid]);
    ok($e->last['status'] === 403 || strpos($e->last['body'], '[est]') === false, '2.10: หน้า Service Engineer ไม่มีราคา แม้ Manager เริ่มใส่ราคาแล้ว');
    preg_match_all('/name="items\[refurb\]\[(\d+)\]\[id\]" value="(\d+)"/', $m->last['body'], $rr, PREG_SET_ORDER);
    $items = ['acc' => [['name' => 'Handpiece 755', 'qty' => '1', 'est' => '120000', 'flag' => 'ต้องซื้อ']], 'part' => [['name' => 'DCD', 'spec' => 'Fin101110', 'qty' => '7', 'est' => '2930.2']], 'refurb' => []];
    foreach ($rr as $r) $items['refurb'][] = ['id' => $r[2], 'name' => 'ปรับสภาพ ' . $r[1], 'est' => $r[1] === '0' ? '10000' : ''];
    $m->post('cost.save', ['id' => $iid, 'buy_est' => '500,000', 'margin_est' => '40', 'target_price' => '1,000,000', 'cond' => 'ใช้งานได้บางส่วน', 'brand' => 'Candela', 'model' => 'GentleMax Pro', 'serial' => 'HTTP-SN-' . $suffix, 'items' => $items]);
    $m->follow();
    ok(strpos((string) $m->flashSuccess(), 'บันทึก Cost sheet แล้ว') === 0, 'Manager บันทึกราคาประเมิน');
    ok(strpos($m->last['body'], '650,511.40') !== false && strpos($m->last['body'], '910,715.96') !== false, 'ต้นทุนรวม 650,511.40 · ราคาขายแนะนำก่อน VAT ×1.4 = 910,715.96');
    // 2.7 / 2.11: GM เป็นผู้อนุมัติอัตโนมัติ (ไม่ต้องอยู่ในรายชื่อผู้รับผิดชอบ)
    $m->get('cost.edit', ['id' => $iid]);
    ok(strpos($m->last['body'], 'name="approved_price"') !== false, 'GM เห็นฟอร์มอนุมัติเองได้');
    $m->post('cost.settings', ['members' => $origCostMembers]);
    $m->follow();
    ok($m->flashHas('บันทึกผู้รับผิดชอบ Cost sheet แล้ว'), '2.11: GM บันทึกผู้รับผิดชอบ Cost sheet (หลายคน)');
    $m->get('cost.signature');
    ok($m->last['status'] === 404, 'ไม่มีหน้าวาดลายเซ็นแล้ว (เซ็นบนกระดาษ)');
    $m->get('cost.edit', ['id' => $iid]);
    ok(strpos($m->last['body'], 'วาดลายเซ็น') === false && strpos($m->last['body'], 'เซ็นชื่อบนกระดาษ') !== false, 'อนุมัติได้เลยโดยไม่ต้องวาดลายเซ็น');
    $m->post('cost.approve', ['id' => $iid, 'approved_price' => '980,000', 'approve_note' => 'ทดสอบอนุมัติ']);
    $m->follow();
    ok($m->flashHas('อนุมัติแล้ว') && strpos($m->last['body'], '980,000.00') !== false, 'ผู้อนุมัติใส่ราคาขายและเซ็นอนุมัติ');
    ok(strpos($m->last['body'], 'ดาวน์โหลด PDF') !== false, 'อนุมัติแล้วมีปุ่มดาวน์โหลด PDF ไปพิมพ์และเซ็น');
    $e->get('catalog', ['q' => 'GentleMax']);
    ok(strpos($e->last['body'], '980,000.00') !== false && strpos($e->last['body'], 'รวม VAT แล้ว') !== false && strpos($e->last['body'], '1,048,600.00') === false, '2.7.1: แคตตาล็อก — ราคาที่อนุมัติเป็นราคารวม VAT แล้ว (ไม่บวก VAT ซ้ำ)');
    $m->get('cost.edit', ['id' => $iid]);
    ok(strpos($m->last['body'], 'บาท (รวม VAT แล้ว) · ก่อน VAT 915,887.85') !== false, '2.7.1: Cost sheet แสดงราคาที่อนุมัติ (รวม VAT) + ก่อน VAT');
    ok(preg_match('/href="[^"]*r=cost\.pdf&amp;id=' . $iid . '&amp;dl=1" data-download>/', $m->last['body']) === 1, '2.7.1: ปุ่มดาวน์โหลด PDF รองรับ iPhone / iPad (เมนูแชร์ → บันทึกไปยังไฟล์)');
    ok(strpos($m->last['body'], 'อนุมัติแล้ว — ยังแก้ได้จนกว่าจะแนบเอกสารที่เซ็น') !== false && strpos($m->last['body'], 'เปิดแก้ไขใหม่') === false, '2.6: อนุมัติแล้วยังแก้ได้จนกว่าจะแนบเอกสารที่เซ็น (ไม่มีปุ่มเปิดแก้ไขใหม่)');
    $m->post('cost.save', ['id' => $iid, 'buy_est' => '500,000', 'margin_est' => '40', 'target_price' => '1,000,000', 'cond' => 'ใช้งานได้บางส่วน', 'brand' => 'Candela', 'model' => 'GentleMax Pro', 'serial' => 'HTTP-SN-' . $suffix, 'repair_time' => '4 สัปดาห์']);
    $m->follow();
    ok(strpos((string) $m->flashSuccess(), 'บันทึก Cost sheet แล้ว') === 0 && strpos($m->last['body'], '4 สัปดาห์') !== false, 'Manager แก้ Cost sheet หลังอนุมัติ (ก่อนเซ็น) ได้');
    $m->get('cost.pdf', ['id' => $iid]);
    ok($m->last['status'] === 200 && stripos($m->last['headers'], 'application/pdf') !== false && strpos($m->last['body'], '%PDF') === 0, 'ดาวน์โหลด PDF ของเครื่องนี้');
    ok(preg_match('/^Content-disposition:\s*inline/mi', $m->last['headers']) === 1 && stripos($m->last['headers'], 'Content-Security-Policy') === false, 'PDF เปิดดูในเบราว์เซอร์ได้ (inline · ไม่มี CSP — iPad / แอป LINE เปิดได้)');
    $pdfBody = $m->last['body'];
    $m->get('cost.pdf', ['id' => $iid, 'dl' => 1]);
    ok($m->last['status'] === 200 && preg_match('/^Content-disposition:\s*attachment/mi', $m->last['headers']) === 1 && strpos($m->last['body'], '%PDF') === 0, 'ปุ่มดาวน์โหลด PDF (attachment) ยังใช้ได้');
    $m->last['body'] = $pdfBody;
    // พิมพ์ → ผู้บริหารเซ็น → สแกนแล้วอัปโหลดกลับ (ใช้ PDF ที่ดาวน์โหลดแทนไฟล์สแกน)
    $signedPdf = sys_get_temp_dir() . '/sure-signed-' . getmypid() . '.pdf';
    file_put_contents($signedPdf, $m->last['body']);
    $listRow = function ($body) use ($iid) { return preg_match('#<tr[^>]*>\s*<td[^>]*><a href="\?r=cost\.edit&amp;id=' . $iid . '">.*?</tr>#s', $body, $rm) ? $rm[0] : ''; };
    $m->get('cost', ['status' => 'approved', 'signed' => '0']);
    ok(strpos($listRow($m->last['body']), 'รอเอกสารเซ็น') !== false, 'รายการ Cost sheet: อนุมัติแล้ว รอแนบเอกสารที่เซ็น');
    $m->upload('cost.signed', ['id' => $iid], ['file' => $signedPdf]);
    @unlink($signedPdf);
    ok(strpos((string) $m->last['location'], 'cost.edit') !== false, 'อัปโหลดเอกสารอนุมัติที่เซ็นแล้ว (PDF สแกน)');
    $m->follow();
    ok($m->flashHas('แนบเอกสารอนุมัติที่เซ็นแล้ว') && preg_match('/href="\?r=cost\.signed&amp;f=(\d+)"/', $m->last['body'], $sm) === 1, 'Cost sheet แสดงเอกสารที่เซ็นแล้ว');
    $signedId = $sm[1] ?? '0';
    $m->get('cost.signed', ['f' => $signedId]);
    ok($m->last['status'] === 200 && strpos($m->last['body'], '%PDF') === 0, 'เปิดเอกสารที่เซ็นแล้วได้');
    ok(stripos($m->last['headers'], 'sandbox') === false && preg_match('/^Content-Disposition:\s*inline/mi', $m->last['headers']) === 1, 'เอกสาร PDF ที่เซ็นแล้วเปิดดูในเบราว์เซอร์ได้ (ไม่ถูก sandbox บล็อกการแสดง PDF)');
    $e->get('cost.signed', ['f' => $signedId]);
    ok($e->last['status'] === 403, 'พนักงานเปิดเอกสารที่เซ็นแล้วไม่ได้ → 403');
    $m->get('cost.edit', ['id' => $iid]);
    ok(strpos($m->last['body'], 'เซ็นแล้ว — Cost sheet ล็อก') !== false && strpos($m->last['body'], 'เปิด PDF ที่เซ็นแล้ว') !== false, '2.6: แนบเอกสารที่เซ็นแล้ว → Cost sheet ล็อก · ปุ่มเปิด PDF ที่เซ็นแล้ว');
    $m->post('cost.save', ['id' => $iid, 'buy_est' => '1', 'repair_time' => 'แก้หลังเซ็น']);
    $m->get('cost.edit', ['id' => $iid]);
    ok(strpos($m->last['body'], 'แก้หลังเซ็น') === false && strpos($m->last['body'], 'value="500,000.00"') !== false, 'เซ็นแล้ว: ราคาประเมิน / ข้อมูล Cost sheet แก้ไม่ได้ (ผู้อนุมัติลงได้แค่ราคาจริง)');
    $m->get('cost.pdf', ['id' => $iid]);
    ok($m->last['status'] === 200 && strpos($m->last['body'], '%PDF') === 0 && stripos($m->last['headers'], '_signed.pdf') !== false && preg_match('/^Content-Disposition:\s*inline/mi', $m->last['headers']) === 1, '2.6: หลังเซ็น ปุ่ม PDF ให้เอกสารที่เซ็นแล้ว (เปิดดูในเบราว์เซอร์ · ชื่อไฟล์ CostSheet_…_signed.pdf)');
    $m->get('cost.pdf', ['id' => $iid, 'dl' => 1]);
    ok($m->last['status'] === 200 && preg_match('/^Content-Disposition:\s*attachment/mi', $m->last['headers']) === 1 && stripos($m->last['headers'], '_signed.pdf') !== false, 'หลังเซ็น ดาวน์โหลด = เอกสารที่เซ็นแล้ว');
    $m->get('cost', ['status' => 'approved']);
    ok(strpos($listRow($m->last['body']), 'เซ็นแล้ว') !== false && strpos($listRow($m->last['body']), 'รอเอกสารเซ็น') === false, 'รายการ Cost sheet แสดงว่าเซ็นแล้ว');
    $m->get('cost.pdf_all');
    ok($m->last['status'] === 200 && strpos($m->last['body'], '%PDF') === 0, 'ดาวน์โหลด PDF รวมทุกเครื่องที่อนุมัติ');
    $m->get('cost.pdf_all', ['format' => 'zip']);
    ok($m->last['status'] === 200 && strpos($m->last['body'], "PK\x03\x04") === 0, 'ดาวน์โหลด ZIP แยกไฟล์');
    $m->get('cost.edit', ['id' => $iid]);
    preg_match('/name="dev_id" id="f_dev_id" value="(SURE\d{5})"/', $m->last['body'], $mm);
    $newDev = $mm[1] ?? '';
    $m->post('cost.merge', ['id' => $iid, 'regdate' => $today, 'cat' => 'Laser', 'acq' => 'ซื้อขาด', 'stock' => 'กำลังซ่อม / Refurbish']);
    $m->follow();
    ok(strpos((string) $m->flashSuccess(), 'สร้างเครื่อง ' . $newDev) === 0, 'รับเครื่องเข้า SURE เป็นเครื่อง ' . $newDev);
    $m->get('costs.edit', ['id' => $newDev, 'mode' => 'edit']);
    ok(strpos($m->last['body'], '500,000.00') !== false, 'ต้นทุนเครื่องใน SURE มาจาก Cost sheet');
    ok(strpos($m->last['body'], 'ลิงก์กับ Cost sheet') !== false && strpos($m->last['body'], 'data-cost-link-fixed') !== false, '2.6: หน้าต้นทุนเครื่องบอกว่าลิงก์กับ Cost sheet (ต้นทุนดึงจาก Cost sheet)');
    $m->get('costs.new');
    ok(strpos($m->last['body'], 'ดึงต้นทุนจาก Cost sheet') !== false && strpos($m->last['body'], 'name="_insp"') !== false, '2.6: เพิ่มต้นทุนเครื่อง → เลือกงาน Inspect เพื่อดึงต้นทุนได้');
    $e->get('devices.edit', ['id' => $newDev]);
    ok($e->last['status'] === 200 && strpos($e->last['body'], 'HTTP-SN-' . $suffix) !== false, 'พนักงานเห็นเครื่องใหม่ใน SURE');
    no_leak($e, 'เครื่องที่รับเข้าจาก Cost sheet');

    section('v2.0: HR — ลา งาน เอกสาร แจ้งเตือน');
    $leaveDay = date('Y-m-d', strtotime('next monday +' . (int) substr($suffix, -2) . ' weeks'));
    $e->post('hr.leave', ['type' => 'ลากิจ', 'start_date' => $leaveDay, 'reason' => 'ธุระส่วนตัว']);
    $e->follow();
    ok(strpos((string) $e->flashSuccess(), 'รอ GM อนุมัติ') !== false, 'พนักงานส่งใบลา');
    $m->get('hr.leave', ['status' => 'pending', 'year' => substr($leaveDay, 0, 4)]);
    ok(preg_match('/<b>ทดสอบ staff<\/b><\/td>\s*<td data-label="ประเภท">ลากิจ.*?name="id" value="(\d+)"/s', $m->last['body'], $mm) === 1, 'GM เห็นใบลารออนุมัติ');
    ok(preg_match('/<td data-label="ประเภท">ลากิจ\s*<div class="small (muted|neg)">ใช้แล้ว [0-9.]+\/[0-9.]+ วัน/', $m->last['body']) === 1, 'GM เห็นโควตาที่ใช้แล้วของคนที่ขอลา');
    $m->post('hr.leave_decide', ['id' => $mm[1] ?? '0', 'decision' => 'approve']);
    $e->get('hr.leave', ['year' => substr($leaveDay, 0, 4)]);
    ok(strpos($e->last['body'], 'อนุมัติแล้ว') !== false, 'พนักงานเห็นว่าอนุมัติแล้ว');
    ok(strpos($e->last['body'], 'สิทธิ์วันลาของฉัน') !== false && preg_match('/<td>ลากิจ<\/td>\s*<td class="num">[0-9.]+<\/td>\s*<td class="num">[0-9.]+<\/td>/', $e->last['body']) === 1, 'พนักงานเห็นโควตา / ใช้ไป / คงเหลือ');
    $m->post('hr.leave_quota', ['user' => $sid, 'year' => date('Y'), 'qt' => ['ลากิจ'], 'qd' => ['10']]);
    $m->follow();
    ok($m->flashHas('บันทึกโควตาวันลาของ ทดสอบ staff แล้ว'), 'GM ตั้งโควตาวันลาเฉพาะคน');
    $e->get('hr.employee');
    ok(preg_match('/<td>ลากิจ <span class="badge blue"[^>]*>เฉพาะคน<\/span><\/td>\s*<td class="num">10<\/td>/', $e->last['body']) === 1, 'พนักงานเห็นโควตาที่ GM ตั้งให้');
    $e->post('hr.leave_quota', ['user' => $sid, 'year' => date('Y'), 'qt' => ['ลากิจ'], 'qd' => ['99']]);
    ok($e->last['status'] === 403, 'พนักงานตั้งโควตาเองไม่ได้');
    $m->post('hr.task', ['user_id' => $sid, 'title' => 'งานจาก GM ' . $suffix, 'due_date' => $today, 'detail' => 'ทดสอบ']);
    $m->follow();
    ok($m->flashHas('สั่งงานให้ ทดสอบ staff แล้ว'), 'GM สั่งงาน');
    $e->get('home');
    ok(strpos($e->last['body'], 'งานจาก GM ' . $suffix) !== false, 'งานขึ้นหน้าแรกและแจ้งเตือนของพนักงาน');
    preg_match('/r=hr\.tasks&amp;id=(\d+)"><b>งานจาก GM|r=hr\.tasks&amp;id=(\d+)">งานจาก GM/', $e->last['body'], $mm);
    $tid = $mm[1] ?: ($mm[2] ?? '');
    $e->get('hr.tasks');
    ok(strpos($e->last['body'], 'งานจาก GM ' . $suffix) !== false && strpos($e->last['body'], 'class="cal"') !== false, 'งานเด้งลงปฏิทินของพนักงาน');
    // 2.8: งานที่ได้รับมอบหมาย → กด "บันทึกงาน" (รับทราบ) → กำลังทำ → "เสร็จแล้ว"
    $e->get('home');
    ok(strpos($e->last['body'], 'รอบันทึกงาน') !== false && strpos($e->last['body'], '>บันทึกงาน</button>') !== false, 'หน้าแรก: งานที่ยังไม่กดรับทราบมีป้าย "รอบันทึกงาน" + ปุ่มบันทึกงาน');
    $e->get('hr.tasks', ['id' => $tid]);
    ok(strpos($e->last['body'], 'งานนี้ยังรอคุณรับทราบ') !== false && strpos($e->last['body'], 'name="status" value="doing"') !== false
        && strpos($e->last['body'], 'name="status" value="done"') === false && strpos($e->last['body'], 'ยังไม่เริ่ม') === false, 'หน้างาน: มีแค่ปุ่ม "บันทึกงาน" (ยังกดเสร็จไม่ได้ ไม่มี "ยังไม่เริ่ม")');
    $e->post('hr.task_status', ['id' => $tid, 'status' => 'doing']);
    $e->follow();
    ok($e->flashHas('บันทึกงานแล้ว'), 'กด "บันทึกงาน" → สถานะกำลังทำ');
    $e->get('hr.tasks', ['id' => $tid]);
    ok(strpos($e->last['body'], 'name="status" value="done"') !== false && strpos($e->last['body'], 'name="status" value="doing"') === false, 'บันทึกงานแล้ว → เหลือปุ่ม "เสร็จแล้ว"');
    $e->post('hr.task_status', ['id' => $tid, 'status' => 'doing']);
    $e->follow();
    ok($e->flashError() === 'บันทึกงานนี้ไว้แล้ว', 'กดบันทึกงานซ้ำไม่ได้');
    $e->post('hr.task_status', ['id' => $tid, 'status' => 'done']);
    $e->follow();
    ok($e->flashHas('เสร็จงานแล้ว'), 'กด "เสร็จแล้ว" → งานเสร็จ');
    // 2.1: ผู้รับผิดชอบร่วม
    // ผู้ร่วม = GM (viewer ถูกปิดบัญชีไปแล้วในเทสช่วงต้น)
    $m->get('users');
    preg_match('/r=users\.edit&amp;id=([0-9a-f-]{36})"><b>[^<]+<\/b><\/a><\/td><td>' . preg_quote($mUser, '/') . '</', $m->last['body'], $gmm);
    $gmId = $gmm[1] ?? '';
    $e->get('hr.tasks', ['new' => 1]);
    ok(strpos($e->last['body'], 'name="members[]"') !== false, 'ฟอร์มเพิ่มงานมีช่องผู้รับผิดชอบร่วม');
    $e->post('hr.task', ['title' => 'งานร่วม ' . $suffix, 'due_date' => $today, 'members' => [$gmId]]);
    $m->get('hr.tasks');
    ok(strpos($m->last['body'], 'งานร่วม ' . $suffix) !== false && strpos($m->last['body'], 'งานร่วม</span> เจ้าของงาน ทดสอบ staff') !== false, 'ผู้รับผิดชอบร่วมเห็นงานในตารางและปฏิทินของตัวเอง');
    $m->get('notifications');
    ok(strpos($m->last['body'], 'งานร่วม: งานร่วม ' . $suffix) !== false, 'ผู้รับผิดชอบร่วมได้รับแจ้งเตือน');
    // 2.8: งานร่วม — ทุกคนกดเสร็จครบงานจึงเสร็จ
    $m->get('hr.tasks');
    preg_match('/r=hr\.tasks&amp;id=(\d+)[^"]*"><b>งานร่วม ' . preg_quote($suffix, '/') . '/', $m->last['body'], $sm);
    $stid = $sm[1] ?? '';
    $m->get('hr.tasks', ['id' => $stid]);
    ok(strpos($m->last['body'], 'งานนี้ยังรอคุณรับทราบ') !== false && strpos($m->last['body'], 'tp tp-doing') !== false && strpos($m->last['body'], 'tp tp-todo') !== false, 'ผู้ร่วมงานเห็นปุ่มบันทึกงาน + ความคืบหน้ารายคน');
    $m->post('hr.task_status', ['id' => $stid, 'status' => 'done']);
    $m->follow();
    ok($m->flashHas('บันทึกว่าคุณทำเสร็จแล้ว — รอผู้ร่วมงานอีก 1 คน'), 'ผู้ร่วมกดเสร็จ → รอเจ้าของงานกดเสร็จด้วย');
    $e->get('hr.tasks', ['id' => $stid]);
    ok(strpos($e->last['body'], 'ความคืบหน้า 1/2 คนเสร็จ') !== false, 'เจ้าของงานเห็นว่าผู้ร่วมเสร็จแล้ว 1/2');
    $e->post('hr.task_status', ['id' => $stid, 'status' => 'done']);
    $e->follow();
    ok($e->flashHas('เสร็จงานแล้ว'), 'ทุกคนกดเสร็จครบ → งานเสร็จ');
    // 2.1: อัปเดตอัตโนมัติ
    $e->get('home');
    ok(strpos($e->last['body'], 'data-live-url="?r=live"') !== false && strpos($e->last['body'], 'name="csrf-token"') !== false, 'หน้าเว็บเปิดระบบอัปเดตอัตโนมัติ');
    $e->get('live', ['page' => 'hr.tasks', 'since' => '0']);
    $lj = json_decode($e->last['body'], true);
    ok($e->last['status'] === 200 && is_array($lj) && isset($lj['unread'], $lj['last']) && is_string($lj['fp'] ?? null), 'ถามอัปเดต → ได้ JSON ของหน้านั้น');
    $m->post('hr.task', ['user_id' => $sid, 'title' => 'งานเด้ง ' . $suffix, 'due_date' => $today]);
    $e->get('live', ['page' => 'hr.tasks', 'since' => (string) ($lj['last'] ?? 0)]);
    $lj2 = json_decode($e->last['body'], true);
    $noteTitles = array_column($lj2['notes'] ?? [], 'title');
    ok(($lj2['fp'] ?? '') !== ($lj['fp'] ?? '') && (bool) array_filter($noteTitles, function ($t) use ($suffix) { return strpos($t, 'งานเด้ง ' . $suffix) !== false; }), 'GM สั่งงาน → หน้าของพนักงานรู้ทันที (แจ้งเตือนเด้ง + โหลดหน้าใหม่)');
    $e->get('live', ['page' => 'cost', 'since' => '0']);
    $lc = json_decode($e->last['body'], true);
    ok(is_array($lc) && array_key_exists('fp', $lc) && $lc['fp'] === null, 'พนักงาน: ไม่ติดตามหน้า Cost sheet');
    $xl = new Client($base, "$tmp/xl.txt", 'anon');
    $xl->get('live');
    ok($xl->last['status'] === 401 && strpos($xl->last['body'], '"auth":false') !== false, 'ไม่ได้เข้าสู่ระบบ → 401 (หน้าเว็บพาไปหน้าเข้าสู่ระบบ)');
    $m->get('notifications');
    ok(strpos($m->last['body'], 'งานเสร็จแล้ว: งานจาก GM ' . $suffix) !== false, 'พนักงานทำงานเสร็จ → GM ได้รับแจ้งเตือน');
    $m->get('users');
    preg_match('/r=users\.edit&amp;id=([0-9a-f-]{36})"><b>ทดสอบ viewer<\/b>/', $m->last['body'], $mm);
    $e->get('hr.tasks', ['user' => $mm[1] ?? '']);
    ok($e->last['status'] === 403, 'พนักงานดูงานของคนอื่นไม่ได้');
    $e->get('hr.employee', ['user' => $mm[1] ?? '']);
    ok($e->last['status'] === 403, 'พนักงานดูข้อมูล HR ของคนอื่นไม่ได้');
    $m->post('hr.employee', ['user' => $sid, 'position' => 'Sales Executive', 'staff_name' => 'Sales Executive 1', 'nickname' => 'ทดสอบ']);
    $e->get('hr.employee');
    ok(strpos($e->last['body'], 'Sales Executive') !== false && strpos($e->last['body'], 'ตำแหน่ง: Sales Executive') !== false, 'GM ตั้งตำแหน่ง → พนักงานเห็นตำแหน่งและประวัติ');
    $docFile = $tmp . '/สัญญาจ้าง.pdf';
    file_put_contents($docFile, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    $m->upload('hr.doc', ['user' => $sid, 'title' => 'สัญญาจ้าง ' . $suffix, 'category' => 'สัญญาจ้าง'], ['file' => $docFile]);
    $m->follow();
    ok($m->flashHas('อัปโหลดเอกสารแล้ว'), 'GM อัปโหลดเอกสารให้พนักงาน');
    $e->get('hr.employee');
    ok(preg_match('/r=hr\.doc&amp;f=(\d+)"[^>]*><b>สัญญาจ้าง ' . $suffix . '/', $e->last['body'], $mm) === 1, 'พนักงานเห็นเอกสารของตัวเอง');
    $fid = $mm[1] ?? '0';
    $e->get('hr.doc', ['f' => $fid, 'dl' => 1]);
    ok($e->last['status'] === 200 && strpos($e->last['body'], '%PDF') === 0 && stripos($e->last['headers'], 'attachment') !== false, 'พนักงานดาวน์โหลดเอกสารของตัวเองได้');
    $x = new Client($base, "$tmp/x2.txt", 'anon');
    $x->get('hr.doc', ['f' => $fid]);
    ok($x->last['status'] === 303, 'ไม่ล็อกอิน → เปิดเอกสารไม่ได้');
    ok(@file_get_contents($base . '/storage/files/') === false, 'โฟลเดอร์ไฟล์แนบเปิดผ่านเว็บตรง ๆ ไม่ได้');
    $m->post('hr.doc_delete', ['f' => $fid]);
    $e->get('notifications');
    ok(preg_match('/name="id" value="(\d+)">\s*<button type="submit" class="notif-item unread">(?:<i class="ni[^"]*">.*?<\/i>)?<b>งานใหม่จาก/', $e->last['body'], $mm) === 1, 'หน้าแจ้งเตือนของพนักงาน');
    $e->post('notifications.open', ['id' => $mm[1] ?? '0']);
    ok(strpos((string) $e->last['location'], 'r=hr.tasks') !== false, 'กดแจ้งเตือน → ไปหน้างาน');

    section('v2.4: รูปโปรไฟล์พนักงาน');
    $img = imagecreatetruecolor(800, 1000);
    imagefill($img, 0, 0, imagecolorallocate($img, 40, 120, 130));
    $photo = sys_get_temp_dir() . '/sure-avatar-' . getmypid() . '.jpg';
    imagejpeg($img, $photo, 88);
    imagedestroy($img);
    $e->get('hr.employee');
    ok(strpos($e->last['body'], 'name="photo"') !== false && strpos($e->last['body'], 'ใส่รูปโปรไฟล์') !== false, 'หน้าข้อมูลพนักงานมีปุ่มใส่รูปโปรไฟล์');
    $e->upload('hr.avatar', ['user' => $sid], ['photo' => $photo]);
    ok(strpos((string) $e->last['location'], 'hr.employee') !== false, 'พนักงานอัปโหลดรูปโปรไฟล์ของตัวเอง');
    $e->follow();
    ok($e->flashHas('เปลี่ยนรูปโปรไฟล์แล้ว') && preg_match('/<img src="(\?r=hr\.avatar&amp;u=[0-9a-f-]{36}&amp;v=\d+)"/', $e->last['body'], $am) === 1, 'รูปขึ้นแทนตัวอักษร');
    $avatarUrl = html_entity_decode($am[1] ?? '');
    $ch = curl_init($base . '/index.php' . $avatarUrl);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => $m->jar]);
    $raw = curl_exec($ch);
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $imgInfo = @getimagesizefromstring(substr($raw, $hs));
    ok($code === 200 && stripos(substr($raw, 0, $hs), 'image/jpeg') !== false && $imgInfo && $imgInfo[0] === $imgInfo[1], 'คนอื่นที่เข้าสู่ระบบเปิดรูปได้ · เป็นรูปสี่เหลี่ยมจัตุรัส');
    $m->get('hr.team');
    ok(strpos($m->last['body'], $avatarUrl === '' ? '__none__' : htmlspecialchars($avatarUrl, ENT_QUOTES)) !== false, 'รูปขึ้นในหน้าภาพรวมทุกคน (GM)');
    $m->get('hr.employee');
    preg_match('/name="user" value="([0-9a-f-]{36})"/', $m->last['body'], $gmm);
    $e->upload('hr.avatar', ['user' => $gmm[1] ?? ''], ['photo' => $photo]);
    ok($e->last['status'] === 403, 'พนักงานเปลี่ยนรูปของคนอื่นไม่ได้');
    $e->get('hr.employee');
    $e->post('hr.avatar_delete', ['user' => $sid]);
    $e->follow();
    ok($e->flashHas('ลบรูปโปรไฟล์แล้ว') && strpos($e->last['body'], 'ใส่รูปโปรไฟล์') !== false, 'ลบรูปโปรไฟล์ได้');
    @unlink($photo);

    section('v2.0: LINE webhook' . ($lineOn ? '' : ' (พักไว้ — ต้องปิดทุกทาง)'));
    $wh = function ($body, $sig) use ($base) {
        $ch = curl_init($base . '/line-webhook.php');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Line-Signature: ' . $sig], CURLOPT_TIMEOUT => 30]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code;
    };
  if (!$lineOn) {
    ok($wh('{"events":[]}', 'bad') === 404, 'webhook ตอนพัก LINE → 404');
    $m->get('home');
    ok(strpos($m->last['body'], 'r=line"') === false && strpos($m->last['body'], 'ข้อมูลของฉัน & LINE') === false, 'GM ไม่เห็นเมนู ตั้งค่า LINE');
    $e->get('hr.employee');
    ok($e->last['status'] === 200 && strpos($e->last['body'], 'id="line"') === false && strpos($e->last['body'], 'รับรหัสเชื่อม LINE') === false, 'หน้าข้อมูลของฉันไม่มีการ์ดผูก LINE');
    $e->post('hr.line_code', []);
    ok($e->last['status'] === 404, 'ขอรหัสผูก LINE ตอนพัก → 404');
  } else {
    ok($wh('{"events":[]}', 'bad') === 401, 'webhook ลายเซ็นไม่ถูก → 401');
    $secret = 'httptestsecret0123456789abcdefgh';
    $m->post('line.save', ['channel_secret' => $secret, 'channel_token' => 'test-token-0123456789abcdefghijklmnopqrstuvwxyz', 'oa_id' => '@amnsure', 'enabled' => '1']);
    $e->post('hr.line_code', []);
    $e->follow();
    preg_match('/SURE-\d{6}/', (string) $e->flashSuccess(), $mm);
    $lineCode = $mm[0] ?? 'none';
    $sign = function ($b) use ($secret) { return base64_encode(hash_hmac('sha256', $b, $secret, true)); };
    $ev = function ($text) { return json_encode(['events' => [['type' => 'message', 'replyToken' => 'r1', 'source' => ['type' => 'user', 'userId' => 'Uhttp' . getmypid()], 'message' => ['type' => 'text', 'text' => $text]]]], JSON_UNESCAPED_UNICODE); };
    $b1 = $ev('สอบถามราคาเครื่อง');
    ok($wh($b1, $sign($b1)) === 200, 'webhook ข้อความลูกค้าทั่วไป → 200 (ไม่ผูก ไม่ตอบ)');
    $b2 = $ev($lineCode);
    ok($wh($b2, $sign($b2)) === 200, 'webhook รหัสผูกบัญชี → 200');
    $e->get('hr.employee');
    ok(strpos($e->last['body'], 'เชื่อม LINE แล้ว') !== false, 'พนักงานส่งรหัสในแชท LINE OA → เชื่อมบัญชีสำเร็จ');
    $e->post('hr.line_unlink', []);
    $m->post('line.save', ['oa_id' => '@amnsure']);
  }
}

section('v2.6: แอปบนหน้าจอโฮม + แจ้งเตือนบนมือถือ (Web Push)');
$raw = function ($path) use ($base) {
    $ch = curl_init($base . '/' . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20]);
    $r = (string) curl_exec($ch);
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $st = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$st, substr($r, 0, $hs), substr($r, $hs)];
};
[$st, $hd, $bd] = $raw('manifest.webmanifest');
$mf = json_decode($bd, true);
ok($st === 200 && ($mf['display'] ?? '') === 'standalone' && count($mf['icons'] ?? []) >= 3, 'manifest: เปิดเป็นแอปเต็มจอ + ไอคอน');
foreach (($mf['icons'] ?? []) as $icn) { [$st2] = $raw($icn['src']); ok($st2 === 200, 'ไอคอนแอป ' . $icn['src']); }
[$st, $hd, $bd] = $raw('assets/icons/apple-touch-icon.png');
ok($st === 200 && substr($bd, 0, 8) === "\x89PNG\r\n\x1a\n", 'ไอคอนสำหรับ iPhone / iPad (apple-touch-icon)');
[$st, $hd, $bd] = $raw('sw.js');
ok($st === 200 && strpos($bd, "addEventListener('push'") !== false && preg_match('/^Content-Type:\s*(text|application)\/javascript/mi', $hd) === 1, 'service worker (รับแจ้งเตือน)');
$x = new Client($base, "$tmp/x.txt", 'guest');
$x->get('auth.login');
ok(strpos($x->last['body'], 'rel="apple-touch-icon"') !== false && strpos($x->last['body'], 'rel="manifest"') !== false, 'หน้าเข้าสู่ระบบมีไอคอนแอป (เพิ่มไปยังหน้าจอโฮมจากหน้านี้ได้)');
$m->get('notifications');
ok(preg_match('/data-push-key="([\w-]{80,90})"/', $m->last['body'], $pk) === 1 && strpos($m->last['body'], 'data-push-card') !== false, 'หน้าแจ้งเตือนมีการ์ด "แจ้งเตือนบนมือถือ" + กุญแจ VAPID');
$m->get('home');
ok(strpos($m->last['body'], 'data-push-compact') !== false && strpos($m->last['body'], 'r=catalog') !== false, 'หน้าแรก: ชวนเปิดแจ้งเตือน + ทางลัดแคตตาล็อก');
$b64u = function ($b) { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); };
$ecK = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$ecD = openssl_pkey_get_details($ecK)['ec'];
$uaPub = "\x04" . str_pad($ecD['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ecD['y'], 32, "\0", STR_PAD_LEFT);
$uaAuth = random_bytes(16);
$keys = ['p256dh' => $b64u($uaPub), 'auth' => $b64u($uaAuth)];
$m->post('push.subscribe', ['endpoint' => 'https://evil.example.com/push'] + $keys);
ok($m->last['status'] === 400 && (json_decode($m->last['body'], true)['ok'] ?? true) === false, 'ปลายทางที่ไม่ใช่บริการ Web Push → ไม่รับ (กัน SSRF)');
$m->post('push.subscribe', ['endpoint' => 'https://127.0.0.1/push'] + $keys);
ok(in_array($m->last['status'], [400, 403], true), 'ปลายทางเป็น IP ภายใน → ไม่รับ (400 จากระบบ หรือ 403 ไฟร์วอลล์ของโฮสต์บล็อกก่อน)');
$x->req('POST', 'index.php?r=push.subscribe', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/x'] + $keys);
ok($x->last['status'] === 403, 'ยังไม่เข้าสู่ระบบ → สมัครไม่ได้');
$ep = 'https://fcm.googleapis.com/fcm/send/sure-http-' . $suffix;
$m->post('push.subscribe', ['endpoint' => $ep] + $keys);
$pj = json_decode($m->last['body'], true);
ok($m->last['status'] === 200 && ($pj['ok'] ?? false) === true && ($pj['devices'] ?? 0) >= 1, 'สมัครรับแจ้งเตือน (Chrome / Android) → บันทึกเครื่องแล้ว');
$m->post('push.unsubscribe', ['endpoint' => $ep]);
ok((json_decode($m->last['body'], true)['ok'] ?? false) === true, 'ปิดการแจ้งเตือนบนเครื่องนี้');
$sink = getenv('SURE_PUSH_SINK');
$sinkDir = getenv('SURE_PUSH_SINK_DIR');
if ($sink && $sinkDir && isset($sid)) {
    // บริการ Web Push จำลอง (tests/push_sink.php) + config push_test_hosts → ตรวจว่าข้อความถึงจริงและถอดรหัสได้
    foreach (glob($sinkDir . '/*.json') ?: [] as $f) @unlink($f);
    $decrypt = function (string $wire) use ($ecK, $uaPub, $uaAuth): ?array {
        $salt = substr($wire, 0, 16);
        $idlen = ord($wire[20]);
        $asPub = substr($wire, 21, $idlen);
        $ct = substr($wire, 21 + $idlen);
        $peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $asPub), 64, "\n") . "-----END PUBLIC KEY-----\n");
        $ecdh = openssl_pkey_derive($peer, $ecK, 32);
        $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPub . $asPub, $uaAuth);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $plain = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
        return $plain === false ? null : json_decode(substr(rtrim($plain, "\0"), 0, -1), true);
    };
    $sinkMsgs = function () use ($sinkDir, $decrypt) {
        $out = [];
        $files = glob($sinkDir . '/*.json') ?: [];
        sort($files);
        foreach ($files as $f) { $j = json_decode((string) file_get_contents($f), true); $j['msg'] = $decrypt(base64_decode($j['body'])); $out[] = $j; }
        return $out;
    };
    $e->post('push.subscribe', ['endpoint' => rtrim($sink, '/') . '/push/e-' . $suffix] + $keys);
    ok((json_decode($e->last['body'], true)['ok'] ?? false) === true, 'พนักงานเปิดแจ้งเตือน (บริการ Web Push จำลอง)');
    $e->post('push.test', []);
    $tj = json_decode($e->last['body'], true);
    ok(($tj['sent'] ?? 0) === 1, 'ปุ่ม "ทดสอบ" → ส่งถึง 1 เครื่อง');
    $m->post('hr.task', ['user_id' => $sid, 'title' => 'งานมือถือ ' . $suffix, 'due_date' => $today]);
    usleep(400000);
    $msgs = $sinkMsgs();
    $titles = array_map(function ($j) { return $j['msg']['title'] ?? '(ถอดรหัสไม่ได้)'; }, $msgs);
    ok(in_array('ทดสอบการแจ้งเตือน', $titles, true), 'ข้อความทดสอบถึงบริการ Web Push และถอดรหัสได้ (RFC 8291)');
    ok((bool) array_filter($titles, function ($t) use ($suffix) { return strpos($t, 'งานใหม่') === 0 && strpos($t, 'งานมือถือ ' . $suffix) !== false; }), 'GM สั่งงาน → เด้งบนมือถือของพนักงาน');
    $h0 = $msgs[0]['headers'] ?? [];
    ok(($h0['content-encoding'] ?? '') === 'aes128gcm' && (int) ($h0['ttl'] ?? 0) > 0 && strpos($h0['authorization'] ?? '', 'vapid t=') === 0 && strpos($h0['authorization'] ?? '', 'k=' . $pk[1]) !== false, 'หัวข้อความ: aes128gcm + TTL + VAPID (กุญแจของระบบ)');
    $last = end($msgs);
    ok(strpos($last['msg']['url'] ?? '', 'r=notifications.go') !== false && is_int($last['msg']['badge'] ?? null), 'กดแจ้งเตือน → เปิดหน้าที่เกี่ยวข้อง + ตัวเลขบนไอคอนแอป');
    $e->post('push.subscribe', ['endpoint' => rtrim($sink, '/') . '/gone/e-' . $suffix] + $keys);
    $e->post('push.test', []);
    $tj = json_decode($e->last['body'], true);
    ok(($tj['sent'] ?? 0) === 1 && ($tj['failed'] ?? 0) === 1, 'เครื่องที่เลิกรับแล้ว (410) → ส่งไม่สำเร็จ');
    $e->post('push.test', []);
    $tj = json_decode($e->last['body'], true);
    ok(($tj['sent'] ?? 0) === 1 && ($tj['failed'] ?? 0) === 0, 'เครื่องที่เลิกรับแล้วถูกลบออกเอง');
    $e->post('push.unsubscribe', ['endpoint' => rtrim($sink, '/') . '/push/e-' . $suffix]);
} else {
    echo "  (ข้ามการส่งจริง: ไม่ได้ตั้ง SURE_PUSH_SINK / SURE_PUSH_SINK_DIR)\n";
}
// หลุดจากระบบแล้วกดลิงก์ (เช่น แจ้งเตือนบนมือถือ) → เข้าสู่ระบบแล้วกลับไปหน้านั้น
$y = new Client($base, "$tmp/y.txt", 'relogin');
$y->get('hr.tasks', ['month' => substr($today, 0, 7)]);
ok($y->last['status'] === 303 && strpos((string) $y->last['location'], 'auth.login') !== false, 'ยังไม่เข้าสู่ระบบ → ไปหน้าเข้าสู่ระบบ');
ok($y->login($mUser, $mPass) && strpos($y->afterLogin, '?r=hr.tasks&month=' . substr($today, 0, 7)) === 0, 'เข้าสู่ระบบแล้วกลับไปหน้าที่ตั้งใจเปิด');
// 2.9: หน้าเก่าโหลดรูปโปรไฟล์ตอนหลุดจากระบบ → ต้องไม่พาไปที่รูปหลังเข้าสู่ระบบ
preg_match('/r=hr\.avatar&amp;u=([0-9a-f-]{36})&amp;v=(\d+)/', $y->last['body'], $avm);
$y->logout();
$y->req('GET', 'index.php?r=hr.tasks&month=' . substr($today, 0, 7), null, ['Sec-Fetch-Dest: document', 'Accept: text/html,*/*;q=0.8']);
$y->req('GET', 'index.php?r=hr.avatar&u=' . ($avm[1] ?? 'x') . '&v=' . ($avm[2] ?? '1'), null, ['Sec-Fetch-Dest: image', 'Accept: image/webp,image/*,*/*;q=0.8']);
ok($y->last['status'] === 303, 'ยังไม่เข้าสู่ระบบ: โหลดรูปโปรไฟล์ไม่ได้');
ok($y->login($mUser, $mPass) && strpos($y->afterLogin, '?r=hr.tasks&month=') === 0 && strpos($y->afterLogin, 'avatar') === false, 'รูปโปรไฟล์ที่โหลดทีหลังไม่ทับหน้าที่ตั้งใจเปิด (เข้าสู่ระบบแล้วไม่เจอรูปโปรไฟล์)');
$y->logout();
$y->req('GET', 'index.php?r=hr.avatar&u=' . ($avm[1] ?? 'x') . '&v=' . ($avm[2] ?? '1'), null, ['Accept: image/webp,image/avif,image/*,*/*;q=0.5']);
ok($y->login($mUser, $mPass) && strpos($y->afterLogin, 'avatar') === false && strpos($y->afterLogin, 'r=home') !== false, 'มีแค่คำขอรูปโปรไฟล์ → เข้าสู่ระบบแล้วไปหน้าแรก');
$y->logout();

section('2.9: ความต้องการลูกค้า (เครื่องมือสอง)');
$e->get('demand');
$e->okPage('demand (พนักงาน)');
ok(strpos($e->last['body'], 'name="device"') === false && strpos($e->last['body'], 'r=demand&amp;new=1') === false, 'พนักงานทั่วไปเห็นหน้าแต่ไม่มีปุ่ม/ฟอร์มเพิ่ม');
$e->get('home');
ok(strpos($e->last['body'], 'href="?r=demand"') !== false, 'เมนูเครื่องมือสองมี "ความต้องการลูกค้า" ให้ทุกคน');
$e->post('demand.save', ['sales_name' => 'x', 'clinic' => 'x', 'device' => 'x']);
ok($e->last['status'] === 403, 'พนักงานที่ไม่ได้รับแต่งตั้งบันทึกไม่ได้');
if ($isGm) {
    $m->get('cost.settings');
    ok(strpos($m->last['body'], 'id="demand-admins"') !== false && strpos($m->last['body'], 'name="admins[]"') !== false, 'ตั้งค่าเครื่องมือสอง (GM): เลือกผู้บันทึกความต้องการลูกค้า');
    $m->post('demand.admins', ['admins' => [$sid]]);
    $m->follow();
    ok($m->flashHas('บันทึกผู้บันทึกความต้องการลูกค้าแล้ว'), 'GM แต่งตั้งพนักงานเป็นผู้บันทึก');
    $e->get('demand', ['new' => 1]);
    ok(strpos($e->last['body'], 'name="sales_name"') !== false && strpos($e->last['body'], 'ยืนยันบันทึก? หลังบันทึกทุกคนจะเห็นรายการนี้') !== false, 'ผู้บันทึกเห็นฟอร์ม (ยืนยันก่อนบันทึก)');
    $e->post('demand.save', ['sales_name' => 'Sales AMN ' . $suffix, 'clinic' => 'คลินิกทดสอบ ' . $suffix, 'device' => 'เครื่องเลเซอร์ ' . $suffix, 'budget' => '1,250,000', 'conditions' => 'ปี 2021 ขึ้นไป']);
    $e->follow();
    ok($e->flashHas('บันทึกความต้องการลูกค้าแล้ว'), 'ผู้บันทึกเพิ่มความต้องการลูกค้า');
    $m->get('demand', ['q' => $suffix]);
    ok(strpos($m->last['body'], 'เครื่องเลเซอร์ ' . $suffix) !== false && strpos($m->last['body'], '1,250,000') !== false && strpos($m->last['body'], 'Sales AMN ' . $suffix) !== false, 'คนอื่นเห็นความต้องการ (เครื่อง งบ Sales)');
    preg_match('/name="id" value="(\d+)"><button type="submit" class="btn sm danger">ลบ/', $m->last['body'], $dmm);
    $dmid = $dmm[1] ?? '';
    $m->get('notifications');
    ok(strpos($m->last['body'], 'ความต้องการลูกค้าใหม่: เครื่องเลเซอร์ ' . $suffix) !== false, 'GM ได้รับแจ้งความต้องการใหม่');
    $m->post('demand.admins', []);
    $e->post('demand.delete', ['id' => $dmid]);
    ok($e->last['status'] === 403, 'เอาออกจากผู้บันทึกแล้ว → ลบไม่ได้');
    $m->post('demand.delete', ['id' => $dmid]);
    $m->follow();
    ok($m->flashHas('ลบความต้องการ เครื่องเลเซอร์ ' . $suffix), 'GM ลบได้');
}

section('v2.8: จดจำเครื่องนี้ 30 วัน (ไม่ต้องใส่รหัสทางอีเมลทุกครั้ง) + cookie ไม่หายเมื่อปิดแอป');
/** cookie ใน cookie jar ของ curl → [ชื่อ => วันหมดอายุ (0 = cookie ชั่วคราว)] */
$jarCookies = function (string $jar): array {
    $out = [];
    foreach (@file($jar) ?: [] as $line) {
        $line = preg_replace('/^#HttpOnly_/', '', rtrim($line, "\r\n"));
        if ($line === '' || $line[0] === '#') continue;
        $f = explode("\t", $line);
        if (count($f) >= 7) $out[$f[5]] = (int) $f[4];
    }
    return $out;
};
$d = new Client($base, "$tmp/dev.txt", 'device');
$d->get('auth.login');
$d->post('auth.login', ['login' => $su, 'password' => $sp]);
$d->follow();
ok(strpos($d->last['body'], 'name="remember"') !== false && strpos($d->last['body'], 'จดจำเครื่องนี้ 30 วัน') !== false, 'หน้าใส่รหัสทางอีเมลมีตัวเลือก "จดจำเครื่องนี้ 30 วัน" (ไม่ติ๊กไว้ก่อน)');
ok(strpos($d->last['body'], 'name="remember" value="1" checked') === false, 'ตัวเลือกจดจำเครื่องไม่ได้ติ๊กไว้ให้');
$d = new Client($base, "$tmp/dev.txt", 'device');
ok($d->login($su, $sp, true) && !$d->skippedCode, 'ครั้งแรก: ใส่รหัสทางอีเมล + ติ๊กจดจำเครื่องนี้');
$jc = $jarCookies("$tmp/dev.txt");
$sessName = isset($jc['__Host-AMNSURESESS']) ? '__Host-AMNSURESESS' : 'AMNSURESESS';
$tdName = isset($jc['__Host-AMNSURETD']) ? '__Host-AMNSURETD' : 'AMNSURETD';
ok(($jc[$sessName] ?? 0) > time() + 3600, 'cookie ของ session มีวันหมดอายุ (ปิดแอป/Safari แล้วเปิดใหม่ยังอยู่ในระบบ)');
ok(($jc[$tdName] ?? 0) > time() + 29 * 86400 && ($jc[$tdName] ?? 0) < time() + 31 * 86400, 'cookie จดจำเครื่องอายุ 30 วัน');
$d->get('auth.password');
ok(strpos($d->last['body'], 'เครื่องที่จดจำไว้') !== false && strpos($d->last['body'], '(รวมเครื่องนี้)') !== false, 'หน้าเปลี่ยนรหัสผ่าน: เห็นจำนวนเครื่องที่จดจำไว้');
$d->logout();
ok($d->login($su, $sp) && $d->skippedCode, 'ครั้งต่อไป: ใส่แค่อีเมล + รหัสผ่าน ไม่ต้องรอรหัสทางอีเมล');
$d2 = new Client($base, "$tmp/dev2.txt", 'device2');
ok($d2->login($su, $sp) && !$d2->skippedCode, 'เครื่องอื่นที่ไม่ได้จดจำ → ยังต้องใส่รหัสทางอีเมล');
$d2->logout();
ok($d2->login($su, $sp) && !$d2->skippedCode, 'ไม่ติ๊กจดจำ → ครั้งต่อไปก็ยังต้องใส่รหัสทางอีเมล');
$d2->logout();
$d->post('auth.login', ['login' => $su, 'password' => 'WrongPass999']);
$d->follow();
ok($d->flashError() === 'อีเมลหรือรหัสผ่านไม่ถูกต้อง', 'เครื่องที่จดจำไว้ก็ยังต้องใส่รหัสผ่านถูก');
$d->login($su, $sp);
$d->post('auth.forget_devices', []);
$d->follow();
ok($d->flashHas('ยกเลิกการจดจำ 1 เครื่องแล้ว'), 'กด "ลืมทุกเครื่อง"');
$d->logout();
ok($d->login($su, $sp) && !$d->skippedCode, 'ลืมเครื่องแล้ว → ต้องใส่รหัสทางอีเมลอีกครั้ง');
$d->logout();
if ($isGm) {
    $d = new Client($base, "$tmp/dev.txt", 'device');
    $d->login($su, $sp, true);
    $d->logout();
    $m->post('gm.logout_all', ['id' => $sid]);
    ok($d->login($su, $sp) && !$d->skippedCode, 'GM สั่งออกทุกเครื่อง → เครื่องที่จดจำไว้ต้องใส่รหัสทางอีเมลใหม่');
    $d->logout();
    // staff ($e) ถูกสั่งออกด้วย → เข้าใหม่
    $okRe = $e->login($su, $sp);
    if (!$okRe) { $e->follow(); echo '    (debug) ' . $e->last['status'] . ' ' . $e->last['location'] . ' ' . $e->flashError() . "\n"; }
    ok($okRe, 'พนักงานเข้าสู่ระบบใหม่หลัง GM สั่งออกทุกเครื่อง');
}

section('v2.8: วันหยุดบริษัท + ผู้ดูแลวันหยุด');
$hy = (string) ((int) date('Y') + 1);
$e->get('hr.holidays');
$e->okPage('hr.holidays (พนักงาน)');
ok(strpos($e->last['body'], 'name="holiday_date"') === false, 'พนักงานทั่วไปดูวันหยุดได้ แต่ไม่มีฟอร์มเพิ่ม');
$e->post('hr.holiday', ['name' => 'ทดสอบ', 'holiday_date' => $hy . '-12-28']);
ok($e->last['status'] === 403, 'พนักงานทั่วไปเพิ่มวันหยุดไม่ได้');
$e->get('hr.tasks');
ok(strpos($e->last['body'], 'r=hr.holidays') !== false, 'หน้าปฏิทินมีลิงก์วันหยุดบริษัท');
if ($isGm) {
    $m->get('hr.holidays');
    $m->okPage('hr.holidays (GM)');
    ok(strpos($m->last['body'], 'name="holiday_date"') !== false && strpos($m->last['body'], 'name="admins[]"') !== false, 'GM: ฟอร์มเพิ่มวันหยุด + เลือกผู้ดูแลวันหยุด');
    $m->post('hr.holiday_admins', ['admins' => [$sid]]);
    $m->follow();
    ok($m->flashHas('บันทึกผู้ดูแลวันหยุดแล้ว'), 'GM แต่งตั้งพนักงานเป็นผู้ดูแลวันหยุด');
    $e->post('hr.holiday', ['name' => 'หยุดทดสอบ ' . $suffix, 'holiday_date' => $hy . '-12-28', 'end_date' => $hy . '-12-29']);
    $e->follow();
    ok($e->flashHas('เพิ่มวันหยุด 2 วันแล้ว'), 'ผู้ดูแลวันหยุดเพิ่มวันหยุด (ช่วง 2 วัน)');
    $m->get('hr.tasks', ['month' => $hy . '-12']);
    ok(strpos($m->last['body'], 'class="ev holiday"') !== false && strpos($m->last['body'], 'หยุดทดสอบ ' . $suffix) !== false && strpos($m->last['body'], ' holiday"') !== false, 'วันหยุดขึ้นในปฏิทินของคนอื่นด้วย');
    $e->get('hr.holidays', ['year' => $hy]);
    preg_match_all('/name="id" value="(\d+)"><button type="submit" class="btn sm danger">ลบ/', $e->last['body'], $hids);
    foreach ($hids[1] as $hid) $e->post('hr.holiday_delete', ['id' => $hid]);
    $e->get('hr.holidays', ['year' => $hy]);
    ok(count($hids[1]) === 2 && strpos($e->last['body'], '<b>หยุดทดสอบ ' . $suffix) === false && $e->flashHas('ลบวันหยุด หยุดทดสอบ'), 'ผู้ดูแลลบวันหยุดได้');
    $m->post('hr.holiday_admins', []);
    $e->post('hr.holiday', ['name' => 'ทดสอบ', 'holiday_date' => $hy . '-12-28']);
    ok($e->last['status'] === 403, 'GM เอาออกจากผู้ดูแล → เพิ่มวันหยุดไม่ได้แล้ว');
}

section('2.12: หน้าดูข้อมูล (กด "แก้ไข" จึงพิมพ์ได้) + ค้นหาทุกอย่าง + แผน MA + GM ลบรายการลา');
$e->get('customers.edit', ['id' => $cust]);
$e->okPage('customers.edit (ดูข้อมูล)');
ok(strpos($e->last['body'], 'class="rec-hero"') !== false && strpos($e->last['body'], 'action="?r=customers.save"') === false && strpos($e->last['body'], 'id="f_name"') === false, 'เปิดรหัสลูกค้า → หน้าดูข้อมูล (ไม่มีช่องให้พิมพ์)');
ok(strpos($e->last['body'], 'r=customers.edit&amp;id=' . $cust . '&amp;mode=edit') !== false, 'มีปุ่ม "แก้ไข" ไปหน้าฟอร์ม');
ok(strpos($e->last['body'], 'href="tel:0800000000"') !== false, 'ปุ่มโทรหาลูกค้า (tel:)');
ok(strpos($e->last['body'], 'r=branches.edit&amp;id=' . $cust . '-01') !== false && strpos($e->last['body'], 'r=branches.new&amp;cust=' . $cust) !== false, 'ข้อมูลที่เกี่ยวข้อง: สาขาของลูกค้า + ปุ่มเพิ่มสาขา (ใส่รหัสลูกค้าให้)');
no_leak($e, 'หน้าดูข้อมูลลูกค้า');
$e->get('customers.edit', ['id' => $cust, 'mode' => 'edit']);
ok(strpos($e->last['body'], 'action="?r=customers.save"') !== false && strpos($e->last['body'], 'id="f_name"') !== false && strpos($e->last['body'], 'ดูข้อมูล') !== false, 'กด "แก้ไข" → ฟอร์มแก้ไข (มีปุ่มกลับไปดูข้อมูล)');
$e->get('devices.edit', ['id' => $dev]);
ok(strpos($e->last['body'], 'r=customers.edit&amp;id=' . $cust) !== false || strpos($e->last['body'], 'ส่งมอบแล้ว') !== false, 'หน้าดูข้อมูลเครื่อง: รหัสที่อ้างถึงเป็นลิงก์');
ok(strpos($e->last['body'], 'id="ma"') === false, '2.15: ยังไม่ได้อยู่ในผู้ดูแลนัด MA → หน้าเครื่องไม่มีแผน MA');
$e->get('ma');
ok($e->last['status'] === 403, '2.15: ยังไม่ได้อยู่ในผู้ดูแลนัด MA → เปิดหน้านัด MA ไม่ได้');
$e->get('settings.sure');
ok($e->last['status'] === 403, '2.15: พนักงานเปิดตั้งค่า SURE ไม่ได้');
$m->get('users');
preg_match('/r=users\.edit&amp;id=([0-9a-f-]{36})"><b>ทดสอบ staff<\/b><\/a><\/td><td>' . preg_quote($su, '/') . '</', $m->last['body'], $mm);
$staffId = $mm[1] ?? '';
$e->post('settings.sure_role', ['role' => 'ma', 'members' => [$staffId]]);
ok($e->last['status'] === 403, '2.15: พนักงานเลือกผู้ดูแลนัด MA เองไม่ได้');
$m->get('settings.sure');
$m->okPage('settings.sure (GM)');
ok(strpos($m->last['body'], 'id="role-ma"') !== false && strpos($m->last['body'], 'value="' . $staffId . '"') !== false && strpos($m->last['body'], 'href="?r=settings.sure"') !== false, '2.15: GM — เมนู/หน้า ตั้งค่า SURE เลือกผู้ดูแลนัด MA');
$m->post('settings.sure_role', ['role' => 'ma', 'members' => [$staffId]]);
$m->follow();
ok($m->flashHas('บันทึกผู้ดูแลนัด MA แล้ว'), '2.15: GM เลือกพนักงานเป็นผู้ดูแลนัด MA');
$e->get('home');
ok(strpos($e->last['body'], 'href="?r=ma"') !== false, '2.15: เลือกแล้ว → เมนูนัด MA ขึ้น');
$e->get('notifications');
ok(strpos($e->last['body'], 'คุณเป็นผู้ดูแลนัด MA แล้ว') !== false, '2.15: ผู้ดูแลนัด MA ที่ถูกเลือกได้รับแจ้งเตือน');
$e->get('devices.edit', ['id' => $dev]);
ok(strpos($e->last['body'], 'id="ma"') !== false && strpos($e->last['body'], 'action="?r=ma.plan"') !== false && strpos($e->last['body'], 'name="owner_id"') === false && strpos($e->last['body'], 'GM เป็นผู้เลือก') !== false, 'หน้าเครื่องมีการ์ด "แผน MA" + ฟอร์มวางแผน · ช่องเลือกผู้รับผิดชอบเฉพาะ GM');

$e->get('search', ['q' => 'SO26001']);
$e->okPage('search?q= (ทุกอย่าง)');
ok(strpos($e->last['body'], 'r=sales.edit&amp;id=SO26001') !== false && strpos($e->last['body'], 'class="search-hero') !== false, 'ค้นหาทุกอย่าง: เจอการขาย SO26001');
$e->get('search', ['q' => 'SURE001']);
ok($e->last['status'] === 303 && strpos((string) $e->last['location'], 'mode=customer') !== false, 'พิมพ์รหัสลูกค้าตรงตัว → หน้าสรุปลูกค้า');
$e->get('home');
ok(strpos($e->last['body'], 'data-search-open') !== false && strpos($e->last['body'], 'class="bn-fab"') !== false && strpos($e->last['body'], 'viewport-fit=cover') !== false, 'มือถือ: ปุ่มค้นหากลางแถบล่าง + แผ่นค้นหา + เว้นที่แถบสถานะ (viewport-fit)');

// แผน MA: Manager วางแผน 4 ครั้ง ให้พนักงาน (staff) รับผิดชอบ → พนักงานได้แจ้งเตือน เลื่อนวัน (ต้องยืนยันกับลูกค้า) บันทึกเข้าแล้ว
$m->get('users');
preg_match('/r=users\.edit&amp;id=([0-9a-f-]{36})"><b>ทดสอบ staff<\/b><\/a><\/td><td>' . preg_quote($su, '/') . '</', $m->last['body'], $mm);
$staffId = $mm[1] ?? '';
$m->get('devices.edit', ['id' => $dev]);
ok($staffId !== '' && strpos($m->last['body'], '<option value="' . $staffId . '">ทดสอบ staff</option>') !== false, 'ฟอร์มแผน MA: เลือกผู้รับผิดชอบจากรายชื่อพนักงาน');
$maFrom = date('Y-m-d');
$maTo = date('Y-m-d', strtotime('+1 year'));
$m->post('ma.plan', ['dev' => $dev, 'ma_from' => $maFrom, 'ma_to' => $maTo, 'visits' => '4', 'owner_id' => $staffId, 'note' => 'MA ทดสอบ']);
ok(strpos((string) $m->last['location'], 'devices.edit') !== false && strpos((string) $m->last['location'], '#ma') !== false, 'บันทึกแผน MA → กลับหน้าเครื่อง (#ma)');
$m->follow();
ok($m->flashHas('บันทึกแผน MA ของ ' . $dev) && substr_count($m->last['body'], 'class="ma-v ') === 4 && strpos($m->last['body'], 'เข้าแล้ว 0/4 ครั้ง') !== false, 'ประมาณวันเข้า MA ให้ 4 ครั้ง');
$m->post('ma.plan', ['dev' => $dev, 'ma_from' => $maTo, 'ma_to' => $maFrom, 'visits' => '4']);
$m->follow();
ok($m->flashError() === 'MA ถึงวันที่ ต้องหลังวันเริ่มสัญญา', 'วันที่ผิด → ถูกปฏิเสธ');
$e->get('notifications');
ok(strpos($e->last['body'], 'คุณรับผิดชอบ MA: ' . $dev) !== false, 'ผู้รับผิดชอบได้รับแจ้งเตือน');
$e->get('devices.edit', ['id' => $dev]);
preg_match_all('/action="\?r=ma\.move" class="ma-form"><input type="hidden" name="_csrf" value="[^"]*">\s*<input type="hidden" name="id" value="(\d+)"/', $e->last['body'], $mv);
$v1 = $mv[1][0] ?? '';
ok(count($mv[1]) === 4, 'ผู้รับผิดชอบเห็นปุ่ม ยืนยัน / เลื่อนวัน ทุกครั้ง');
$soon = date('Y-m-d', strtotime('+3 days'));
$e->post('ma.move', ['id' => $v1, 'plan_date' => $soon, 'note' => 'ลูกค้าขอเลื่อน']);
$e->follow();
ok($e->flashError() === 'เลื่อนวันได้เมื่อยืนยันวันใหม่กับลูกค้าแล้ว — ติ๊ก "ยืนยันกับลูกค้าแล้ว"', 'เลื่อนวันโดยยังไม่ยืนยันกับลูกค้า → ถูกปฏิเสธ');
$e->post('ma.move', ['id' => $v1, 'plan_date' => $soon, 'confirmed' => '1', 'note' => 'ลูกค้าขอเลื่อน']);
$e->follow();
ok($e->flashHas('เลื่อนนัด MA ครั้งที่ 1 เป็น ' . date('d/m/Y', strtotime($soon))), 'ยืนยันกับลูกค้าแล้ว → เลื่อนวันได้');
$e->get('devices.edit', ['id' => $dev]);
ok(strpos($e->last['body'], 'เลื่อน 1 ครั้ง') !== false && strpos($e->last['body'], 'ลูกค้าขอเลื่อน') !== false, 'แสดงว่าเลื่อนแล้ว + หมายเหตุ');
$e->get('home');
ok(strpos($e->last['body'], 'นัด MA ของฉัน') !== false && strpos($e->last['body'], 'r=ma&amp;dev=' . $dev) !== false, 'หน้าแรก: นัด MA ของฉัน (ภายใน 7 วัน)');
$e->get('ma');
$e->okPage('ma (นัด MA ของฉัน)');
ok(strpos($e->last['body'], $dev) !== false && strpos($e->last['body'], 'class="ma-item') !== false, 'หน้านัด MA: เห็นเครื่องที่รับผิดชอบ');
$e->get('hr.tasks', ['month' => substr($soon, 0, 7)]);
ok(strpos($e->last['body'], 'class="ev ma"') !== false && strpos($e->last['body'], 'MA ' . $dev . ' ครั้งที่ 1/4') !== false, 'ปฏิทินของผู้รับผิดชอบมีนัด MA');
$e->post('ma.done', ['id' => $v1]);
$e->follow();
ok($e->flashHas('บันทึกว่าเข้า MA แล้ว'), 'กด "เข้า MA แล้ว"');
$e->get('devices.edit', ['id' => $dev]);
ok(strpos($e->last['body'], 'เข้าแล้ว 1/4 ครั้ง') !== false, 'ความคืบหน้า 1/4');
$m->post('ma.plan', ['dev' => $dev, 'ma_from' => $maFrom, 'ma_to' => $maTo, 'visits' => '3', 'owner_id' => $staffId]);
$m->follow();
ok(substr_count($m->last['body'], 'class="ma-v ') === 3 && strpos($m->last['body'], 'เข้าแล้ว 1/3 ครั้ง') !== false, 'แก้แผนเหลือ 3 ครั้ง: ครั้งที่เข้าแล้วยังอยู่');
// 2.14: ผู้รับผิดชอบร่วม (เช่น Sales Co) — เลือกได้หลายคน · เห็นนัดในหน้า "นัด MA ของฉัน" พร้อมป้าย "ร่วม"
ok(strpos($m->last['body'], 'name="members[]" value="' . $staffId . '"') !== false, '2.14: ฟอร์มแผน MA เลือกผู้รับผิดชอบร่วมได้หลายคน');
$m->post('ma.plan', ['dev' => $dev, 'ma_from' => $maFrom, 'ma_to' => $maTo, 'visits' => '3', 'owner_id' => '', 'members' => [$staffId]]);
$m->follow();
ok($m->flashHas('บันทึกแผน MA ของ ' . $dev) && strpos($m->last['body'], 'ร่วม: ทดสอบ staff') !== false, '2.14: การ์ดแผน MA แสดงผู้รับผิดชอบร่วม');
$e->get('ma', ['days' => 365]);
ok(strpos($e->last['body'], 'r=ma&amp;dev=' . $dev) !== false && strpos($e->last['body'], '<span class="badge purple">ร่วม</span>') !== false, '2.14: ผู้รับผิดชอบร่วมเห็นนัดในหน้า "นัด MA ของฉัน" (ป้าย ร่วม)');
$m->post('ma.plan', ['dev' => $dev, 'ma_from' => $maFrom, 'ma_to' => $maTo, 'visits' => '3', 'owner_id' => '', 'members' => ['00000000-0000-0000-0000-000000000000']]);
$m->follow();
ok($m->flashError() === 'เลือกผู้รับผิดชอบร่วมจากผู้ดูแลนัด MA (ตั้งค่า SURE) เท่านั้น', '2.14: ผู้รับผิดชอบร่วมนอกรายชื่อ → ถูกปฏิเสธ');
$m->post('ma.delete', ['dev' => $dev]);
$m->follow();
ok($m->flashHas('ลบแผน MA ของ ' . $dev), 'ลบแผน MA');
$m->post('settings.sure_role', ['role' => 'ma', 'members' => []]);
$e->get('ma');
ok($e->last['status'] === 403, '2.15: GM เอาออกจากผู้ดูแลนัด MA → ไม่เห็นนัด MA ทันที');

if ($isGm) {
    $lvDay = date('Y-m-d', strtotime('next wednesday +' . (20 + (int) substr($suffix, -2)) . ' weeks'));
    $e->post('hr.leave', ['type' => 'ลากิจ', 'start_date' => $lvDay, 'reason' => 'ลา 2.12 ' . $suffix]);
    $m->get('hr.leave', ['year' => substr($lvDay, 0, 4)]);
    ok(preg_match('/ลา 2\.12 ' . preg_quote($suffix, '/') . '<\/td>.*?action="\?r=hr\.leave_delete"[^>]*><input type="hidden" name="_csrf" value="[^"]*"><input type="hidden" name="id" value="(\d+)"/s', $m->last['body'], $lm) === 1, 'GM: ทุกรายการลามีปุ่ม "ลบ"');
    $lid = $lm[1] ?? '';
    $e->post('hr.leave_delete', ['id' => $lid]);
    ok($e->last['status'] === 403, 'พนักงานลบรายการลาไม่ได้ → 403');
    $m->post('hr.leave_delete', ['id' => $lid]);
    $m->follow();
    ok($m->flashHas('ลบรายการลาของ ทดสอบ staff'), 'GM ลบรายการลาได้');
    $m->get('hr.leave', ['year' => substr($lvDay, 0, 4)]);
    ok(strpos($m->last['body'], 'ลา 2.12 ' . $suffix) === false, 'รายการลาหายไปแล้ว');
    $e->get('notifications');
    ok(strpos($e->last['body'], 'GM ลบรายการลา: ลากิจ') !== false, 'เจ้าของใบลาได้รับแจ้งว่า GM ลบรายการ');
}

section('2.13: หน้าตาเดียวกันทั้งคอมพิวเตอร์และแอป');
$e->get('customers');
ok(strpos($e->last['body'], 'class="page-head has-ic"><span class="ph-ic" aria-hidden="true"><svg') !== false, 'หัวหน้าทุกหน้ามีไอคอนเดียวกับเมนู');
ok(strpos($e->last['body'], '<ul class="m-list">') !== false && strpos($e->last['body'], 'class="ml-code">' . $cust . '</b>') !== false && strpos($e->last['body'], 'href="?r=customers.edit&amp;id=' . $cust . '"') !== false, 'รายการ SURE มีการ์ดสั้นสำหรับมือถือ (แตะแล้วเปิดหน้าดูข้อมูล)');
no_leak($e, 'รายการลูกค้า (การ์ดมือถือ)');
foreach (['devices', 'sales', 'payments', 'services'] as $p) { $e->get($p); no_leak($e, "รายการ $p (การ์ดมือถือ)"); }
$e->get('customers', ['f' => ['ctype' => 'คลินิกความงาม']]);
ok(strpos($e->last['body'], 'class="filters card fold open"') !== false, 'มีตัวกรองที่ใช้อยู่ → แผงตัวกรองเปิดไว้');
$e->get('hr.tasks');
ok(strpos($e->last['body'], 'class="cal-agenda"') !== false, 'ปฏิทินมีรายการตามวันสำหรับมือถือ');
$e->get('home');
ok(strpos($e->last['body'], 'class="quick-actions"') !== false && strpos($e->last['body'], 'qa-search') !== false, 'หน้าแรก: แผงทางลัดแบบไอคอน');

section('ล้างข้อมูลที่ test สร้าง (Manager ลบ) — รันซ้ำได้');
if (!empty($newDev)) {
    $m->post('costs.delete', ['_pk' => $newDev]);
    $m->post('devices.delete', ['_pk' => $newDev]);
    ok(strpos((string) $m->last['location'], 'r=devices') !== false, "ลบเครื่องที่รับเข้าจาก Cost sheet $newDev");
}
if (!empty($isGm) && !empty($iid)) {
    $m->post('inspect.delete', ['id' => $iid]);
    $m->follow();
    ok($m->flashHas('ลบงาน '), 'GM ลบงาน Inspect ที่ test สร้าง (เซ็นแล้วก็ลบได้ เมื่อลบเครื่องใน SURE แล้ว)');
}
foreach ([['payments', 'HT' . $suffix], ['services', $sv], ['followups', $fu], ['sales', $so], ['branches', $cust . '-01'], ['devices', $dev], ['customers', $cust]] as [$p, $id]) {
    $m->post($p . '.delete', ['_pk' => $id]);
    ok(strpos((string) $m->last['location'], 'r=' . $p) !== false && strpos((string) $m->last['location'], '.edit') === false, "ลบ $p $id");
}
$m->get('dashboard', ['year' => '2026']);
ok(strpos($m->last['body'], '2,790,000.00') !== false, 'ข้อมูลกลับเป็นชุดตัวอย่างเดิม');

echo "\n" . str_repeat('─', 50) . "\nผ่าน $pass · ไม่ผ่าน $fail\n";
exit($fail > 0 ? 1 : 0);
