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
    // 2.8: cookie มีวันหมดอายุ (= เวลาไม่ได้ใช้งานที่ระบบให้ออกเอง) แทน cookie ชั่วคราว
    // iPhone/iPad ลบ cookie ชั่วคราวทุกครั้งที่ปิดแอปหรือ Safari ถูกปิดเบื้องหลัง → ต้องเข้าสู่ระบบใหม่บ่อย
    $life = session_cookie_seconds();
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => $life,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params($life, '/; samesite=Lax', '', $secure, true);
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
    ini_set('session.gc_maxlifetime', (string) ($life + 600));
    session_start();
}

/** อายุ cookie ของ session (วินาที) = เวลาไม่ได้ใช้งานที่ระบบให้ออกเอง — ต่ออายุทุกครั้งที่ใช้งาน */
function session_cookie_seconds(): int
{
    $minutes = SESSION_IDLE_DEFAULT;
    try {
        if (app_installed()) $minutes = session_idle_minutes();
    } catch (Throwable $e) {
        // ยังติดตั้งไม่เสร็จ / ต่อฐานข้อมูลไม่ได้ → ใช้ค่าตั้งต้น
    }
    return max(5, $minutes) * 60;
}

/** ใช้งานอยู่ → ต่ออายุ cookie ของ session (ไม่เกิน 5 นาทีครั้ง) เพื่อไม่ให้หมดอายุก่อนระบบให้ออกเอง */
function session_cookie_refresh(bool $force = false): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || headers_sent() || !ini_get('session.use_cookies')) return;
    if (!$force && time() - (int) ($_SESSION['ck'] ?? 0) < 300) return;
    $_SESSION['ck'] = time();
    $p = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires' => time() + session_cookie_seconds() + 600,
        'path' => $p['path'] ?: '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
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
        logout_fresh('idle');
        return null;
    }
    $user = load_user($_SESSION['uid']);
    if (!$user || !$user['active'] || (int) $user['session_version'] !== (int) ($_SESSION['sv'] ?? -1)) {
        logout_fresh('revoked');
        return null;
    }
    $passive = !empty($GLOBALS['__PASSIVE']); // อัปเดตอัตโนมัติ: ตรวจสิทธิ์ตามปกติ แต่ไม่นับเป็นการใช้งาน
    if (!session_record_touch((string) ($_SESSION['sid'] ?? ''), $user['id'], !$passive)) {
        logout_fresh('kicked');
        return null;
    }
    if (!$passive) {
        $_SESSION['last_seen'] = time();
        session_cookie_refresh();
    }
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

/**
 * ระบบให้ออกเอง (ไม่ได้ใช้งานนาน / ถูกสั่งออก) แล้วเริ่ม session ใหม่ทันที
 * เพื่อให้หน้าเข้าสู่ระบบที่แสดงต่อจากนี้มีรหัสกันปลอมแบบฟอร์ม (CSRF) ที่ใช้ได้ — ไม่งั้นกดเข้าสู่ระบบครั้งแรกจะขึ้น "แบบฟอร์มหมดอายุ"
 */
function logout_fresh(string $reason): void
{
    logout($reason);
    if (!headers_sent()) session_boot();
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

/**
 * ลิงก์ที่จำไว้ไปต่อหลังเข้าสู่ระบบได้: หน้าเว็บภายในระบบ ?r=… เท่านั้น
 * 2.9: ไม่รวมรูปโปรไฟล์ / ไฟล์แนบ / PDF / Export / คำขอเบื้องหลัง — เดิมรูปโปรไฟล์ที่หน้าเก่าโหลดค้างไว้มาจำทับหน้าที่เปิด
 * ทำให้เข้าสู่ระบบแล้วไปเจอรูปโปรไฟล์แทนหน้าแรก
 */
function after_login_target_ok(string $qs): bool
{
    if (strlen($qs) > 300 || !preg_match('/^r=[a-z_]+(\.[a-z_]+)?(&[A-Za-z0-9_]+=[A-Za-z0-9_%.\-]*)*$/', $qs)) return false;
    $route = explode('&', substr($qs, 2), 2)[0];
    $module = explode('.', $route, 2)[0];
    if (in_array($module, ['auth', 'live', 'errors', 'export', 'push'], true)) return false;
    if (in_array($route, ['hr.avatar', 'hr.doc', 'cost.signed', 'cost.photo', 'cost.pdf', 'cost.pdf_all'], true)) return false;
    return !preg_match('/&dl=1(&|$)/', $qs);
}

/** จำหน้าที่ตั้งใจเปิดก่อนถูกส่งไปหน้าเข้าสู่ระบบ (เฉพาะการเปิดหน้าเว็บจริง — ไม่ใช่รูป / ไฟล์ / fetch ของหน้าเก่า) */
function remember_after_login(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
    // เบราว์เซอร์บอกว่าคำขอนี้มาจากอะไร: document = เปิดหน้า · image / script / empty (fetch) = ไม่จำ
    $dest = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
    if ($dest !== '' && !in_array($dest, ['document', 'iframe'], true)) return;
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    if ($accept !== '' && stripos($accept, 'text/html') === false && strpos($accept, '*/*') === false) return;
    if ($accept !== '' && stripos($accept, 'text/html') === false && stripos($accept, 'image/') !== false) return;
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if (after_login_target_ok($qs)) $_SESSION['after_login'] = $qs;
}

/** หลังเข้าสู่ระบบสำเร็จ: ไปหน้าที่จำไว้ (ถ้ามี) ไม่งั้นหน้าแรก */
function redirect_after_login(): void
{
    $qs = $_SESSION['after_login'] ?? null;
    unset($_SESSION['after_login']);
    if (is_string($qs) && after_login_target_ok($qs)) {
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
