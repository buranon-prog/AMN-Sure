<?php
// Session, CSRF (ขั้นตอนเข้าสู่ระบบ + ยืนยันทางอีเมล อยู่ใน twofactor.php)
// - โหลดผู้ใช้และ role จากฐานข้อมูลทุก request: ปิดบัญชี/เปลี่ยนสิทธิ์แล้วมีผลทันที
// - session_version: เพิ่มค่าเมื่อรีเซ็ตรหัส/เปลี่ยนอีเมล → session เก่าทุกเครื่องหลุดทันที
// - user_sessions: 1 แถวต่อการเข้าสู่ระบบ 1 เครื่อง (presence.php) — GM สั่งปิดแถวไหน เครื่องนั้นหลุดทันที

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = is_https();
    // cookie ผูกกับ subdomain นี้เท่านั้น (ไม่ตั้ง domain) — เว็บหลัก amnsure.co.th และ subdomain อื่นอ่าน/เขียนทับไม่ได้
    // https ใช้ชื่อขึ้นต้น __Host- ซึ่งเบราว์เซอร์บังคับว่าต้องมาจาก host นี้โดยตรงเท่านั้น
    session_name($secure ? '__Host-AMNSURESESS' : 'AMNSURESESS');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $secure, true);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    // เก็บไฟล์ session ในโฟลเดอร์ของระบบเอง: โฮสต์ cPanel ลบไฟล์ในโฟลเดอร์ session กลางตามค่าของเซิร์ฟเวอร์ (ปกติ 24 นาที)
    // ซึ่งทำให้หลุดก่อนครบเวลาที่ตั้งไว้ — ในโฟลเดอร์นี้ PHP ลบเองเมื่อเกินเวลาไม่ได้ใช้งานของระบบเท่านั้น
    $dir = STORAGE_DIR . '/sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    }
    ini_set('session.gc_maxlifetime', (string) (SESSION_IDLE_DEFAULT * 60 + 600));
    session_start();
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (($_SERVER['SERVER_PORT'] ?? null) == 443) return true;
    // หลัง reverse proxy / Cloudflare
    return strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/** ผู้ใช้ปัจจุบัน (array: id, username, name, role, sure_view, sure_edit …) หรือ null */
function current_user(): ?array
{
    if (array_key_exists('__USER', $GLOBALS)) return $GLOBALS['__USER'];
    $GLOBALS['__USER'] = null;
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['uid'])) return null;

    $idleLimit = 60 * session_idle_minutes();
    if (isset($_SESSION['last_seen']) && time() - (int) $_SESSION['last_seen'] > $idleLimit) {
        logout('idle');
        return null;
    }
    $user = load_user($_SESSION['uid']);
    if (!$user || !$user['active'] || (int) $user['session_version'] !== (int) ($_SESSION['sv'] ?? -1)) {
        logout('revoked');
        return null;
    }
    $passive = !empty($GLOBALS['__PASSIVE']); // อัปเดตอัตโนมัติ: ตรวจสิทธิ์ตามปกติ แต่ไม่นับเป็นการใช้งาน
    if (!session_record_touch((string) ($_SESSION['sid'] ?? ''), $user['id'], !$passive)) {
        logout('kicked');
        return null;
    }
    if (!$passive) $_SESSION['last_seen'] = time();
    $GLOBALS['__USER'] = $user;
    return $user;
}

function current_user_id(): ?string
{
    $u = $GLOBALS['__USER'] ?? null;
    return $u['id'] ?? null;
}

function load_user(string $id): ?array
{
    $user = one('SELECT u.id, u.username, u.email, u.name, u.role, u.is_gm, u.active, u.must_change_password, u.session_version,
                        COALESCE(p.can_view, 0) AS sure_view, COALESCE(p.can_edit, 0) AS sure_edit
                 FROM users u LEFT JOIN user_permissions p ON p.user_id = u.id AND p.module = ?
                 WHERE u.id = ?', [SURE_MODULE, $id]);
    if (!$user) return null;
    $user['active'] = (int) $user['active'];
    $user['is_gm'] = (int) $user['is_gm'];
    $user['sure_view'] = (int) $user['sure_view'];
    $user['sure_edit'] = (int) $user['sure_edit'];
    // ตำแหน่งผู้รับผิดชอบงาน Inspect (ก่อนอัปเกรดฐานข้อมูลรุ่น 6 ยังไม่มีตาราง)
    try {
        $user['insp_roles'] = array_column(all('SELECT role FROM insp_role_members WHERE user_id = ?', [$id]), 'role');
    } catch (PDOException $e) {
        $user['insp_roles'] = [];
    }
    return $user;
}

/** ใช้ใน automated test: ทำงานในนามผู้ใช้คนนี้ */
function act_as(?string $userId): void
{
    $GLOBALS['__USER'] = $userId ? load_user($userId) : null;
}

/** $reason บันทึกใน user_sessions: logout (กดออกเอง) | idle | revoked (ปิดบัญชี/รีเซ็ตรหัส) | kicked (GM สั่ง) */
function logout(string $reason = 'logout'): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (!empty($_SESSION['sid'])) session_record_end((string) $_SESSION['sid'], $reason);
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
    $GLOBALS['__USER'] = null;
}

function password_policy(string $password): void
{
    if (mb_strlen($password) < 10) throw new AppError('รหัสผ่านต้องยาวอย่างน้อย 10 ตัวอักษร');
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        throw new AppError('รหัสผ่านต้องมีทั้งตัวอักษรและตัวเลข');
    }
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** จำหน้าที่ตั้งใจเปิดก่อนถูกส่งไปหน้าเข้าสู่ระบบ (เฉพาะ GET ภายในระบบ ?r=…) */
function remember_after_login(): void
{
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && strlen($qs) <= 300 && preg_match('/^r=[a-z_]+(\.[a-z_]+)?(&[A-Za-z0-9_]+=[A-Za-z0-9_%.\-]*)*$/', $qs)
        && !preg_match('/^r=(auth|live|errors)[.&]/', $qs . '&')) {
        $_SESSION['after_login'] = $qs;
    }
}

/** หลังเข้าสู่ระบบสำเร็จ: ไปหน้าที่จำไว้ (ถ้ามี) ไม่งั้นหน้าแรก */
function redirect_after_login(): void
{
    $qs = $_SESSION['after_login'] ?? null;
    unset($_SESSION['after_login']);
    if (is_string($qs) && preg_match('/^r=[a-z_]+(\.[a-z_]+)?(&[A-Za-z0-9_]+=[A-Za-z0-9_%.\-]*)*$/', $qs)) {
        header('Location: ?' . $qs, true, 303);
        throw new RedirectSignal();
    }
    redirect('home');
}

function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        throw new ForbiddenError('แบบฟอร์มหมดอายุ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง');
    }
}
