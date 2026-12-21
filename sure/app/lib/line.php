<?php
// แจ้งเตือนผ่าน LINE Official Account (Messaging API)
// - GM ใส่ Channel secret + Channel access token ในหน้า "ตั้งค่า LINE" (เก็บใน sure_settings ไม่แสดงกลับบนหน้าจอ)
// - ผู้ใช้ผูก LINE เอง: ระบบออกรหัส SURE-123456 → ผู้ใช้พิมพ์รหัสนั้นในแชท LINE OA → line-webhook.php จับคู่ userId
// - webhook ตอบกลับเฉพาะข้อความที่เป็นรหัสผูกบัญชีเท่านั้น ข้อความอื่นของลูกค้าที่ทักเข้า OA ไม่ถูกแตะ

// พักไว้ก่อน: ฟังก์ชัน LINE ทั้งหมด (เมนู, การ์ดผูก LINE, webhook, การส่ง) ซ่อน/ปิด จนกว่าจะใส่ 'line_oa' => true ใน app/config.php

const LINE_CODE_MINUTES = 15;

/** เปิดใช้ฟังก์ชัน LINE OA หรือยัง (สวิตช์ใน app/config.php — ค่าเริ่มต้น ปิด) */
function line_feature(): bool
{
    return config('line_oa', false) === true;
}

function line_require_feature(): void
{
    if (!line_feature()) throw new NotFoundError('ไม่พบหน้านี้');
}

function line_api_base(): string
{
    return rtrim((string) config('line_api_base', 'https://api.line.me'), '/');
}

function line_configured(): bool
{
    return line_feature() && setting('line_enabled') === '1' && (string) setting('line_channel_secret', '') !== '' && (string) setting('line_channel_token', '') !== '';
}

/** Basic ID ของ OA เช่น @amnsure (ใช้ทำลิงก์เพิ่มเพื่อน) */
function line_oa_id(): string
{
    return (string) setting('line_oa_id', '');
}

function line_add_friend_url(): ?string
{
    $id = trim(line_oa_id());
    return $id === '' ? null : 'https://line.me/R/ti/p/' . rawurlencode($id[0] === '@' ? $id : '@' . $id);
}

/** ส่งข้อความหา LINE userId · คืน null = สำเร็จ หรือข้อความ error */
function line_push(string $lineUserId, string $text): ?string
{
    return line_call('/v2/bot/message/push', ['to' => $lineUserId, 'messages' => [['type' => 'text', 'text' => mb_substr($text, 0, 4900)]]]);
}

function line_reply(string $replyToken, string $text): ?string
{
    return line_call('/v2/bot/message/reply', ['replyToken' => $replyToken, 'messages' => [['type' => 'text', 'text' => $text]]]);
}

function line_call(string $path, array $payload): ?string
{
    $token = (string) setting('line_channel_token', '');
    if ($token === '') return 'ยังไม่ได้ตั้งค่า Channel access token';
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $token];
    $url = line_api_base() . $path;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($resp === false) return 'เชื่อมต่อ LINE ไม่ได้ (' . $cerr . ')';
    } else {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 6, 'ignore_errors' => true]]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) return 'เชื่อมต่อ LINE ไม่ได้';
        $code = preg_match('#HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $m) ? (int) $m[1] : 0;
    }
    if ($code >= 200 && $code < 300) return null;
    $msg = json_decode((string) $resp, true)['message'] ?? substr((string) $resp, 0, 200);
    return 'LINE ตอบกลับ ' . $code . ': ' . $msg;
}

/** ตรวจลายเซ็น webhook (X-Line-Signature = base64(HMAC-SHA256(body, channel secret))) */
function line_signature_ok(string $body, string $signature): bool
{
    $secret = (string) setting('line_channel_secret', '');
    if ($secret === '' || $signature === '') return false;
    return hash_equals(base64_encode(hash_hmac('sha256', $body, $secret, true)), $signature);
}

// ---------------------------------------------------------------- ผูกบัญชี

function line_link_row(string $userId): ?array
{
    return one('SELECT * FROM line_links WHERE user_id = ?', [$userId]);
}

/** ออกรหัสผูก LINE ใหม่ให้ผู้ใช้ปัจจุบัน (ใช้ได้ 15 นาที) */
function line_new_code(): string
{
    $uid = current_user_id();
    if (!$uid) throw new ForbiddenError('กรุณาเข้าสู่ระบบ');
    for ($i = 0; $i < 5; $i++) {
        $code = 'SURE-' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        if (!val('SELECT user_id FROM line_links WHERE code = ?', [$code])) break;
    }
    q('INSERT INTO line_links (user_id, code, code_expires) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE code = VALUES(code), code_expires = VALUES(code_expires)',
        [$uid, $code, date('Y-m-d H:i:s', time() + LINE_CODE_MINUTES * 60)]);
    return $code;
}

function line_unlink(string $userId): void
{
    q('UPDATE line_links SET line_user_id = NULL, linked_at = NULL, code = NULL, code_expires = NULL WHERE user_id = ?', [$userId]);
}

/**
 * ข้อความจาก webhook: ถ้าเป็นรหัสผูกบัญชีที่ยังไม่หมดอายุ → ผูก LINE userId กับผู้ใช้ คืนชื่อผู้ใช้
 * ข้อความอื่น ๆ คืน null (ไม่ตอบ)
 */
function line_try_link(string $lineUserId, string $text): ?string
{
    $code = strtoupper(preg_replace('/\s+/', '', $text));
    if (!preg_match('/^SURE-\d{6}$/', $code)) return null;
    return tx(function () use ($lineUserId, $code) {
        $row = one('SELECT * FROM line_links WHERE code = ? AND code_expires > ? FOR UPDATE', [$code, now()]);
        if (!$row) return '';
        // LINE บัญชีเดียวผูกได้กับผู้ใช้คนเดียว
        q('UPDATE line_links SET line_user_id = NULL, linked_at = NULL WHERE line_user_id = ? AND user_id <> ?', [$lineUserId, $row['user_id']]);
        q('UPDATE line_links SET line_user_id = ?, linked_at = ?, code = NULL, code_expires = NULL WHERE user_id = ?', [$lineUserId, now(), $row['user_id']]);
        return (string) val('SELECT name FROM users WHERE id = ?', [$row['user_id']]);
    });
}

/** จำนวนข้อความ LINE ที่ระบบส่งเดือนนี้ (เทียบกับโควตาของ OA) */
function line_sent_this_month(): int
{
    return (int) val("SELECT COUNT(*) FROM notifications WHERE line_status = 'sent' AND created_at >= ?", [date('Y-m-01 00:00:00')]);
}
