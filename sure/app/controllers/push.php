<?php
// แจ้งเตือนบนมือถือ / คอม (Web Push): สมัคร · ยกเลิก · ทดสอบ — ตอบเป็น JSON ให้ app.js

function push_json(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    throw new RedirectSignal();
}

function c_push_post_subscribe(): void
{
    try {
        push_subscribe((string) post('endpoint', ''), (string) post('p256dh', ''), (string) post('auth', ''), $_SERVER['HTTP_USER_AGENT'] ?? null);
    } catch (AppError $e) {
        push_json(['ok' => false, 'error' => $e->getMessage()], 400);
    }
    push_json(['ok' => true, 'devices' => push_device_count()]);
}

function c_push_post_unsubscribe(): void
{
    push_unsubscribe((string) post('endpoint', ''));
    push_json(['ok' => true, 'devices' => push_device_count()]);
}

/** ส่งแจ้งเตือนทดสอบถึงทุกเครื่องของฉัน */
function c_push_post_test(): void
{
    if (!push_supported()) push_json(['ok' => false, 'error' => 'เซิร์ฟเวอร์นี้ยังส่งแจ้งเตือนไม่ได้'], 400);
    // กันกดรัว: ทดสอบได้ไม่เกิน 5 ครั้งต่อนาที
    $now = time();
    $hits = array_values(array_filter((array) ($_SESSION['push_test'] ?? []), function ($t) use ($now) { return is_int($t) && $t > $now - 60; }));
    if (count($hits) >= 5) push_json(['ok' => false, 'error' => 'ทดสอบบ่อยเกินไป — รอ 1 นาทีแล้วลองใหม่'], 429);
    $hits[] = $now;
    $_SESSION['push_test'] = $hits;
    [$ok, $fail, $errors] = push_send_now((string) current_user_id(), 'ทดสอบการแจ้งเตือน', 'ถ้าเห็นข้อความนี้ แปลว่าเครื่องนี้รับแจ้งเตือนจาก ' . APP_NAME . ' ได้แล้ว');
    push_json(['ok' => $ok > 0, 'sent' => $ok, 'failed' => $fail, 'errors' => array_slice($errors, 0, 3)]);
}
