<?php
// LINE Messaging API ปลอม สำหรับ tests (router ของ php -S) — บันทึกทุก request ลงไฟล์ FAKE_LINE_LOG
// token "Bearer good-token-0123456789abcdefghijklmnopqrstuvwxyz" = ผ่าน · อย่างอื่น = 401 เหมือน LINE จริง
$log = getenv('FAKE_LINE_LOG') ?: sys_get_temp_dir() . '/fake-line.log';
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$body = (string) file_get_contents('php://input');
file_put_contents($log, json_encode(['path' => $_SERVER['REQUEST_URI'], 'auth' => $auth, 'body' => json_decode($body, true)], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');
if ($auth !== 'Bearer good-token-0123456789abcdefghijklmnopqrstuvwxyz') {
    http_response_code(401);
    echo '{"message":"Authentication failed. Confirm that the access token in the authorization header is valid."}';
    return true;
}
echo '{}';
return true;
