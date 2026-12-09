<?php
// บริการ Web Push จำลองสำหรับ tests/http_test.php — รัน: SURE_PUSH_SINK_DIR=/tmp/sink php -S localhost:8099 tests/push_sink.php
// เก็บทุก request (path + headers + body) เป็นไฟล์ JSON แล้วตอบ 201 · path ที่ขึ้นต้นด้วย /gone ตอบ 410 (เครื่องเลิกรับแล้ว)
$dir = getenv('SURE_PUSH_SINK_DIR') ?: sys_get_temp_dir() . '/sure-push-sink';
@mkdir($dir, 0700, true);
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$headers = function_exists('getallheaders') ? array_change_key_case(getallheaders(), CASE_LOWER) : [];
file_put_contents($dir . '/' . sprintf('%.6f', microtime(true)) . '-' . mt_rand() . '.json',
    json_encode(['path' => $path, 'headers' => $headers, 'body' => base64_encode((string) file_get_contents('php://input'))]));
http_response_code(strpos($path, '/gone') === 0 ? 410 : 201);
