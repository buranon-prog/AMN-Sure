<?php
// ?r=live — ข้อมูลอัปเดตอัตโนมัติของหน้าที่เปิดอยู่ (JSON) · ไม่นับเป็นการใช้งาน (ดู app/lib/live.php)

function c_live_index(): void
{
    $uid = (string) current_user_id();
    $since = max(0, (int) get('since', 0));
    $notes = [];
    if ($since > 0) {
        foreach (all('SELECT id, title, body, link FROM notifications WHERE user_id = ? AND id > ? AND read_at IS NULL ORDER BY id DESC LIMIT 5', [$uid, $since]) as $n) {
            $notes[] = ['id' => (int) $n['id'], 'title' => $n['title'], 'body' => $n['body']];
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['unread' => unread_count(), 'last' => live_last_notification(), 'notes' => array_reverse($notes),
        'fp' => live_fingerprint((string) get('page', 'home'))], JSON_UNESCAPED_UNICODE);
    throw new RedirectSignal();
}
