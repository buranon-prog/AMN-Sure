<?php
// แจ้งเตือนบนมือถือ / คอม (Web Push) — เด้งเหมือนแอป แม้ปิดหน้าเว็บอยู่ และไม่ขึ้นกับการเข้าสู่ระบบ
// - iPhone / iPad: iOS 16.4+ ต้อง "เพิ่มไปยังหน้าจอโฮม" แล้วเปิดจากไอคอน จึงเปิดการแจ้งเตือนได้ · Android / คอม: Chrome / Edge / Firefox
// - เข้ารหัสข้อความตาม RFC 8291 (aes128gcm) + ยืนยันผู้ส่งด้วย VAPID (RFC 8292) — เขียนเองด้วย openssl (ไม่ต้องติดตั้งไลบรารีเพิ่ม, PHP 7.4+)
// - การสมัครรับแจ้งเตือนผูกกับผู้ใช้ ไม่ผูกกับ session: หลุดจากระบบเพราะไม่ได้ใช้งาน 2 ชั่วโมง ยังได้รับแจ้งเตือนตามปกติ
//   (บัญชีที่ถูกปิดใช้งานไม่ได้รับ · กด "ปิดการแจ้งเตือนบนเครื่องนี้" เพื่อหยุด)
// - ส่งหลังตอบหน้าเว็บกลับไปแล้ว (ไม่ทำให้หน้าเว็บช้า) · บริการรับส่งตอบว่าเครื่องเลิกรับแล้ว (404 / 410) → ลบออกเอง

const PUSH_TTL = 86400;          // บริการเก็บข้อความไว้ส่งเมื่อเครื่องออนไลน์ได้นานสุด 1 วัน
const PUSH_MAX_DEVICES = 10;     // ต่อผู้ใช้ (เครื่องเก่าสุดถูกลบเมื่อเกิน)

function b64u_enc(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64u_dec(string $s): ?string
{
    if (!preg_match('/^[A-Za-z0-9_\-]*={0,2}$/', $s)) return null;
    $out = base64_decode(strtr(rtrim($s, '='), '-_', '+/'), true);
    return $out === false ? null : $out;
}

/** โฮสต์นี้ส่ง Web Push ได้ไหม (openssl รองรับ EC P-256 + AES-GCM, PHP มี hash_hkdf / openssl_pkey_derive, ออกเน็ตได้) */
function push_supported(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    $ok = extension_loaded('openssl') && function_exists('openssl_pkey_derive') && function_exists('hash_hkdf')
        && in_array('aes-128-gcm', openssl_get_cipher_methods(), true) && (function_exists('curl_init') || ini_get('allow_url_fopen'))
        && (bool) @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    return $ok;
}

/** สร้างคู่กุญแจ EC P-256 คืน [d 32 ไบต์, public จุดแบบไม่บีบอัด 65 ไบต์] */
function push_ec_keypair(): array
{
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$k) throw new RuntimeException('openssl สร้างกุญแจ EC ไม่ได้');
    $ec = openssl_pkey_get_details($k)['ec'];
    $pad = function (string $b): string { return str_pad($b, 32, "\0", STR_PAD_LEFT); };
    return [$pad($ec['d']), "\x04" . $pad($ec['x']) . $pad($ec['y'])];
}

function push_pem(string $label, string $der): string
{
    return "-----BEGIN $label-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END $label-----\n";
}

/** กุญแจสาธารณะ P-256 (จุด 65 ไบต์) → PEM (SubjectPublicKeyInfo) */
function push_public_pem(string $point): string
{
    return push_pem('PUBLIC KEY', hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point);
}

/** กุญแจลับ P-256 (d + จุดสาธารณะ) → PEM (SEC1 ECPrivateKey) */
function push_private_pem(string $d, string $point): string
{
    return push_pem('EC PRIVATE KEY', hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $point);
}

/** กุญแจ VAPID ของระบบ (สร้างครั้งแรกที่ใช้ แล้วเก็บในฐานข้อมูล) [public 65 ไบต์, PEM กุญแจลับ] */
function push_vapid(): array
{
    $pub = b64u_dec((string) setting('vapid_public', ''));
    $d = b64u_dec((string) setting('vapid_private', ''));
    if (!$pub || strlen($pub) !== 65 || !$d || strlen($d) !== 32) {
        [$d, $pub] = push_ec_keypair();
        setting_set('vapid_private', b64u_enc($d));
        setting_set('vapid_public', b64u_enc($pub));
    }
    return [$pub, push_private_pem($d, $pub)];
}

function push_public_key(): string
{
    return b64u_enc(push_vapid()[0]);
}

/**
 * ปลายทางที่ยอมส่งให้ (กัน SSRF): https ไปบริการ Web Push ที่รู้จักเท่านั้น — Google (Chrome / Android / Edge ใหม่), Mozilla, Apple, Microsoft
 * config 'push_test_hosts' => ['localhost:8099'] ใช้ในการทดสอบอัตโนมัติเท่านั้น (อนุญาต http ไปโฮสต์:พอร์ตนั้น)
 */
function push_endpoint_ok(string $url): bool
{
    if (strlen($url) > 1000 || preg_match('/[\s"\'<>\\\\]/', $url)) return false;
    $p = parse_url($url);
    if (!$p || empty($p['host']) || !empty($p['user']) || !empty($p['pass'])) return false;
    $host = strtolower($p['host']);
    $hostPort = $host . (isset($p['port']) ? ':' . (int) $p['port'] : '');
    if (in_array($hostPort, (array) config('push_test_hosts', []), true)) return in_array($p['scheme'] ?? '', ['http', 'https'], true);
    if (($p['scheme'] ?? '') !== 'https' || isset($p['port'])) return false;
    $exact = ['fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];
    if (in_array($host, $exact, true)) return true;
    foreach (['.push.apple.com', '.notify.windows.com', '.push.services.mozilla.com'] as $sfx) {
        if (substr($host, -strlen($sfx)) === $sfx && preg_match('/^[a-z0-9.-]+$/', $host)) return true;
    }
    return false;
}

/** บันทึกการสมัครรับแจ้งเตือนของเครื่องนี้ ให้ผู้ใช้ปัจจุบัน (เครื่องเดิมเปลี่ยนคนใช้ → ย้ายมาเป็นของคนใหม่) */
function push_subscribe(string $endpoint, string $p256dh, string $auth, ?string $ua): void
{
    $uid = current_user_id();
    if (!$uid) throw new ForbiddenError('กรุณาเข้าสู่ระบบ');
    if (!push_supported()) throw new AppError('เซิร์ฟเวอร์นี้ยังส่งแจ้งเตือนไม่ได้ (ต้องมี PHP openssl / curl)');
    if (!push_endpoint_ok($endpoint)) throw new AppError('ปลายทางการแจ้งเตือนไม่ถูกต้อง');
    $pub = b64u_dec($p256dh);
    $sec = b64u_dec($auth);
    if (!$pub || strlen($pub) !== 65 || $pub[0] !== "\x04" || !$sec || strlen($sec) !== 16) throw new AppError('กุญแจของเครื่องไม่ถูกต้อง');
    if (!@openssl_pkey_get_public(push_public_pem($pub))) throw new AppError('กุญแจของเครื่องไม่ถูกต้อง');
    $hash = hash('sha256', $endpoint);
    $ua = $ua !== null ? mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', $ua), 0, 255) : null;
    q('INSERT INTO push_subscriptions (endpoint_hash, endpoint, p256dh, auth, user_id, user_agent, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE endpoint = VALUES(endpoint), p256dh = VALUES(p256dh), auth = VALUES(auth), user_id = VALUES(user_id),
       user_agent = VALUES(user_agent), updated_at = VALUES(updated_at), fail_count = 0',
        [$hash, $endpoint, b64u_enc($pub), b64u_enc($sec), $uid, $ua, now6(), now6()]);
    // เกินจำนวนเครื่องต่อคน → ลบเครื่องที่ไม่ได้อัปเดตนานที่สุด
    $ids = array_column(all('SELECT id FROM push_subscriptions WHERE user_id = ? ORDER BY updated_at DESC', [$uid]), 'id');
    if (count($ids) > PUSH_MAX_DEVICES) {
        $old = array_slice($ids, PUSH_MAX_DEVICES);
        q('DELETE FROM push_subscriptions WHERE id IN (' . implode(',', array_fill(0, count($old), '?')) . ')', $old);
    }
}

function push_unsubscribe(string $endpoint): void
{
    q('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND user_id = ?', [hash('sha256', $endpoint), current_user_id()]);
}

function push_device_count(?string $userId = null): int
{
    $uid = $userId ?? current_user_id();
    return $uid ? (int) val('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?', [$uid]) : 0;
}

/** เข้ารหัสข้อความสำหรับเครื่องปลายทาง (RFC 8291 / RFC 8188 aes128gcm, record เดียว) คืน body ที่ส่งได้ทันที */
function push_encrypt(string $payload, string $p256dhB64u, string $authB64u): string
{
    $uaPub = b64u_dec($p256dhB64u);
    $authSecret = b64u_dec($authB64u);
    if (!$uaPub || strlen($uaPub) !== 65 || !$authSecret || strlen($authSecret) !== 16) throw new RuntimeException('bad subscription keys');
    [$asD, $asPub] = push_ec_keypair();
    $shared = openssl_pkey_derive(openssl_pkey_get_public(push_public_pem($uaPub)), openssl_pkey_get_private(push_private_pem($asD, $asPub)), 32);
    if ($shared === false || strlen($shared) !== 32) throw new RuntimeException('ECDH failed');
    $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPub . $asPub, $authSecret);
    $salt = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $tag = '';
    $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($cipher === false) throw new RuntimeException('AES-GCM failed');
    return $salt . pack('N', 4096) . chr(65) . $asPub . $cipher . $tag;
}

/** ลายเซ็น ECDSA แบบ DER → r||s 64 ไบต์ (รูปแบบของ JWT ES256) */
function push_der_to_raw(string $der): string
{
    $pos = 2;
    if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f;
    $out = '';
    for ($n = 0; $n < 2; $n++) {
        if (ord($der[$pos]) !== 0x02) throw new RuntimeException('bad DER');
        $len = ord($der[$pos + 1]);
        $int = ltrim(substr($der, $pos + 2, $len), "\0");
        $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
        $pos += 2 + $len;
    }
    return $out;
}

/** หัว Authorization แบบ VAPID สำหรับปลายทางนี้ */
function push_vapid_header(string $endpoint): string
{
    [$pub, $pem] = push_vapid();
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $base = (string) config('base_url', '');
    $sub = (string) config('push_contact', str_starts_with($base, 'https://') ? rtrim($base, '/') : 'mailto:noreply@amnsure.co.th');
    $h = b64u_enc(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $c = b64u_enc(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
    $der = '';
    if (!openssl_sign($h . '.' . $c, $der, $pem, OPENSSL_ALGO_SHA256)) throw new RuntimeException('VAPID sign failed');
    return 'vapid t=' . $h . '.' . $c . '.' . b64u_enc(push_der_to_raw($der)) . ', k=' . b64u_enc($pub);
}

/** ข้อความแจ้งเตือน (JSON ไม่เกิน ~1 KB) */
function push_payload(string $title, ?string $body, ?string $href, ?int $notifId, string $userId): string
{
    $badge = (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
    $url = $notifId ? url('notifications.go', ['id' => $notifId]) : ($href ?: url('home'));
    return json_encode(['title' => mb_substr($title, 0, 120), 'body' => $body !== null ? mb_substr($body, 0, 240) : '', 'url' => $url,
        'tag' => $notifId ? 'n' . $notifId : 'sure', 'badge' => $badge], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** เข้าคิวไว้ส่งหลังตอบหน้าเว็บกลับไปแล้ว */
function push_queue(string $userId, string $title, ?string $body, ?string $href, ?int $notifId): void
{
    if (!push_supported() || !push_device_count($userId)) return;
    if (empty($GLOBALS['__PUSH_Q'])) {
        $GLOBALS['__PUSH_Q'] = [];
        register_shutdown_function('push_flush');
    }
    $GLOBALS['__PUSH_Q'][] = [$userId, push_payload($title, $body, $href, $notifId, $userId)];
}

/** ส่งคิวทั้งหมด — ปล่อยหน้าเว็บให้ผู้ใช้ก่อน (PHP-FPM / LiteSpeed) แล้วค่อยส่ง */
function push_flush(): void
{
    $q = $GLOBALS['__PUSH_Q'] ?? [];
    $GLOBALS['__PUSH_Q'] = [];
    if (!$q) return;
    if (PHP_SAPI !== 'cli') {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    }
    @set_time_limit(60);
    try {
        $jobs = [];
        foreach ($q as [$uid, $payload]) {
            foreach (all('SELECT s.* FROM push_subscriptions s JOIN users u ON u.id = s.user_id WHERE s.user_id = ? AND u.active = 1', [$uid]) as $sub) $jobs[] = [$sub, $payload];
        }
        push_send_jobs($jobs);
    } catch (Throwable $e) {
        app_log('push flush: ' . $e->getMessage());
    }
}

/** ส่งทันทีถึงทุกเครื่องของผู้ใช้ (ปุ่ม "ทดสอบการแจ้งเตือน") คืน [ส่งสำเร็จ, ไม่สำเร็จ, ข้อความผิดพลาด] */
function push_send_now(string $userId, string $title, ?string $body): array
{
    $payload = push_payload($title, $body, url('notifications'), null, $userId);
    $jobs = [];
    foreach (all('SELECT * FROM push_subscriptions WHERE user_id = ?', [$userId]) as $sub) $jobs[] = [$sub, $payload];
    return push_send_jobs($jobs);
}

/** ส่งหลายเครื่องพร้อมกัน (curl_multi) แล้วจัดการผลตอบกลับ */
function push_send_jobs(array $jobs): array
{
    $ok = 0;
    $fail = 0;
    $errors = [];
    if (!$jobs) return [0, 0, []];
    $reqs = [];
    foreach ($jobs as [$sub, $payload]) {
        try {
            $body = push_encrypt($payload, $sub['p256dh'], $sub['auth']);
            $headers = ['TTL: ' . PUSH_TTL, 'Urgency: high', 'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm',
                'Content-Length: ' . strlen($body), 'Authorization: ' . push_vapid_header($sub['endpoint'])];
            $reqs[] = [$sub, $body, $headers];
        } catch (Throwable $e) {
            $fail++;
            $errors[] = $e->getMessage();
        }
    }
    foreach (push_http($reqs) as $n => [$code, $err]) {
        $sub = $reqs[$n][0];
        if ($code >= 200 && $code < 300) {
            $ok++;
            q('UPDATE push_subscriptions SET last_ok_at = ?, fail_count = 0 WHERE id = ?', [now(), $sub['id']]);
            continue;
        }
        $fail++;
        $errors[] = $code ? 'HTTP ' . $code : $err;
        if (in_array($code, [403, 404, 410], true)) {
            // เครื่องเลิกรับแล้ว (404 / 410) หรือกุญแจไม่ตรง (403) → ลบ ให้เครื่องสมัครใหม่เองเมื่อเปิดแอปครั้งถัดไป
            q('DELETE FROM push_subscriptions WHERE id = ?', [$sub['id']]);
        } else {
            q('UPDATE push_subscriptions SET fail_count = fail_count + 1 WHERE id = ?', [$sub['id']]);
            q('DELETE FROM push_subscriptions WHERE id = ? AND fail_count >= 50', [$sub['id']]);
        }
        app_log('push ' . $sub['user_id'] . ' ' . parse_url($sub['endpoint'], PHP_URL_HOST) . ': ' . ($code ? 'HTTP ' . $code : $err));
    }
    return [$ok, $fail, array_values(array_unique($errors))];
}

/** POST หลายรายการ [[sub, body, headers], …] คืน [[http code, error], …] ตามลำดับ */
function push_http(array $reqs): array
{
    $out = [];
    if (!$reqs) return $out;
    if (function_exists('curl_multi_init')) {
        $mh = curl_multi_init();
        $hs = [];
        foreach ($reqs as $n => [$sub, $body, $headers]) {
            $ch = curl_init($sub['endpoint']);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
            curl_multi_add_handle($mh, $ch);
            $hs[$n] = $ch;
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 1.0);
        } while ($running && $st === CURLM_OK);
        foreach ($hs as $n => $ch) {
            $out[$n] = [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), curl_error($ch)];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }
    foreach ($reqs as $n => [$sub, $body, $headers]) {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 10, 'ignore_errors' => true, 'follow_location' => 0]]);
        $res = @file_get_contents($sub['endpoint'], false, $ctx);
        $code = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) $code = (int) $m[1];
        }
        $out[$n] = [$code, $res === false && !$code ? 'connect failed' : ''];
    }
    return $out;
}
