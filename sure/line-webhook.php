<?php
// Webhook ของ LINE OA: รับข้อความเพื่อผูกบัญชี LINE กับผู้ใช้ (รหัส SURE-123456 ที่ออกจากหน้า "ข้อมูลของฉัน")
// - ตรวจลายเซ็น X-Line-Signature ทุกครั้ง · ตอบกลับเฉพาะข้อความที่เป็นรหัสผูกบัญชีเท่านั้น
// - ข้อความอื่นของลูกค้าที่ทักเข้า OA ไม่ถูกตอบหรือบันทึก (แชทของ OA ใช้งานได้ตามปกติ)

require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo '{"error":"POST only"}';
    exit;
}
if (!app_installed()) {
    http_response_code(503);
    exit;
}
if (!line_feature()) {
    // ฟังก์ชัน LINE ยังพักไว้ ('line_oa' ใน app/config.php)
    http_response_code(404);
    exit;
}
try {
    db_assert_ours();
    $body = (string) file_get_contents('php://input');
    if (!line_signature_ok($body, (string) ($_SERVER['HTTP_X_LINE_SIGNATURE'] ?? ''))) {
        http_response_code(401);
        echo '{"error":"bad signature"}';
        exit;
    }
    $payload = json_decode($body, true);
    foreach (($payload['events'] ?? []) as $ev) {
        if (($ev['type'] ?? '') !== 'message' || ($ev['message']['type'] ?? '') !== 'text') continue;
        $lineUser = (string) ($ev['source']['userId'] ?? '');
        if ($lineUser === '' || ($ev['source']['type'] ?? '') !== 'user') continue;
        $name = line_try_link($lineUser, (string) ($ev['message']['text'] ?? ''));
        if ($name === null) continue; // ไม่ใช่รหัสผูกบัญชี — ไม่ตอบ
        $reply = $name === ''
            ? 'รหัสนี้หมดอายุหรือไม่ถูกต้อง — ขอรหัสใหม่ที่หน้า "ข้อมูลของฉัน & LINE" ในระบบ ' . APP_NAME
            : 'เชื่อม LINE กับบัญชี ' . $name . ' ในระบบ ' . APP_NAME . ' แล้ว — แจ้งเตือนจะส่งมาที่แชทนี้';
        if (!empty($ev['replyToken'])) {
            $err = line_reply((string) $ev['replyToken'], $reply);
            if ($err !== null) app_log('LINE reply: ' . $err);
        }
    }
    echo '{}';
} catch (Throwable $e) {
    app_log('LINE webhook ERROR: ' . get_class($e) . ': ' . $e->getMessage() . "\n" . safe_trace($e));
    http_response_code(500);
    echo '{}';
}
