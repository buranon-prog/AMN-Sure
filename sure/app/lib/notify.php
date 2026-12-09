<?php
// แจ้งเตือน: เก็บในตาราง notifications (แสดงที่หน้าแรก + กระดิ่งด้านบน) · เด้งบนมือถือ / คอมที่เปิดการแจ้งเตือนไว้ (Web Push)
// และส่งเข้า LINE OA ถ้าผู้ใช้ผูก LINE ไว้ (พักไว้)

/**
 * แจ้งเตือนผู้ใช้ 1 คน · $link = route + params ภายในระบบ เช่น ['hr.tasks', ['id' => 5]]
 * $dedupe = กันแจ้งซ้ำเรื่องเดิม (เช่น เตือนงานใกล้ครบกำหนดวันละครั้ง) — ถ้าเคยแจ้งแล้วจะไม่แจ้งอีก
 * ส่ง LINE ไม่สำเร็จไม่ทำให้งานหลักล้ม (บันทึกสาเหตุไว้ในแถวแจ้งเตือน)
 */
function notify(string $userId, string $kind, string $title, ?string $body = null, ?array $link = null, ?string $dedupe = null): ?int
{
    $active = val('SELECT active FROM users WHERE id = ?', [$userId]);
    if ((int) $active !== 1) return null;
    if ($dedupe !== null && val('SELECT id FROM notifications WHERE dedupe_key = ?', [$dedupe])) return null;
    $href = $link ? url($link[0], $link[1] ?? []) : null;
    try {
        $id = (int) db_insert('notifications', [
            'user_id' => $userId, 'kind' => $kind, 'title' => mb_substr($title, 0, 255), 'body' => $body,
            'link' => $href, 'dedupe_key' => $dedupe, 'created_at' => now6(),
        ]);
    } catch (PDOException $e) {
        if (is_duplicate_error($e)) return null;
        throw $e;
    }
    notify_line($id, $userId, $title, $body, $href);
    push_queue($userId, $title, $body, $href, $id); // เด้งบนมือถือ — ส่งหลังตอบหน้าเว็บแล้ว
    return $id;
}

/** แจ้ง Manager ทุกคน (รวม GM) ยกเว้นผู้ทำรายการเอง */
function notify_managers(string $kind, string $title, ?string $body = null, ?array $link = null): void
{
    foreach (all('SELECT id FROM users WHERE role = ? AND active = 1', [ROLE_MANAGER]) as $u) {
        if ($u['id'] !== current_user_id()) notify($u['id'], $kind, $title, $body, $link);
    }
}

/** แจ้ง GM */
function notify_gm(string $kind, string $title, ?string $body = null, ?array $link = null): void
{
    foreach (all('SELECT id FROM users WHERE is_gm = 1 AND role = ? AND active = 1', [ROLE_MANAGER]) as $u) {
        if ($u['id'] !== current_user_id()) notify($u['id'], $kind, $title, $body, $link);
    }
}

function notify_line(int $notifId, string $userId, string $title, ?string $body, ?string $href): void
{
    if (!line_configured()) return;
    $lineId = val('SELECT line_user_id FROM line_links WHERE user_id = ? AND line_user_id IS NOT NULL', [$userId]);
    if (!$lineId) return;
    $text = APP_NAME . ': ' . $title;
    if ($body) $text .= "\n" . $body;
    if ($href) $text .= "\n" . rtrim(base_url(), '/') . '/' . ltrim($href, '/');
    $err = line_push((string) $lineId, $text);
    q('UPDATE notifications SET line_status = ?, line_error = ? WHERE id = ?', [$err === null ? 'sent' : 'failed', $err === null ? null : mb_substr($err, 0, 255), $notifId]);
    if ($err !== null) app_log('LINE push ' . $userId . ': ' . $err);
}

/** ลิงก์ที่บันทึกก่อน 2.0.2 ใช้ชื่อหน้า hr.profile ซึ่งไฟร์วอลล์ของโฮสต์ (ModSecurity) บล็อก → เปลี่ยนเป็นชื่อใหม่ตอนเปิด */
function notify_link_fix(string $link): string
{
    return (string) preg_replace('/([?&]r=)hr\.profile(?=&|#|$)/', '$1hr.employee', $link);
}

function unread_count(): int
{
    $uid = current_user_id();
    return $uid ? (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$uid]) : 0;
}

/** แจ้งเตือนของผู้ใช้ปัจจุบัน (ล่าสุดก่อน) */
function my_notifications(int $limit = 50, bool $unreadOnly = false): array
{
    return all('SELECT * FROM notifications WHERE user_id = ?' . ($unreadOnly ? ' AND read_at IS NULL' : '') . ' ORDER BY created_at DESC LIMIT ' . (int) $limit, [current_user_id()]);
}

function notifications_mark_read(?int $id = null): void
{
    if ($id === null) {
        q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), current_user_id()]);
    } else {
        q('UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ? AND read_at IS NULL', [now(), $id, current_user_id()]);
    }
}

/** งานประจำวันของ cron.php คืนจำนวนที่แจ้งแต่ละประเภท */
function cron_daily(?string $today = null): array
{
    $today = $today ?? today();
    $tomorrow = add_days($today, 1);
    $n = ['due_tomorrow' => 0, 'overdue' => 0, 'visit_tomorrow' => 0, 'pruned' => 0];
    // เจ้าของงาน + ผู้รับผิดชอบร่วม (คีย์กันแจ้งซ้ำแยกต่อคน)
    $people = function (array $t): array {
        $out = [$t['user_id'] => ''];
        foreach (all('SELECT user_id FROM hr_task_members WHERE task_id = ?', [$t['id']]) as $m) $out[$m['user_id']] = ':m:' . $m['user_id'];
        return $out;
    };
    foreach (all("SELECT * FROM hr_tasks WHERE status <> 'done' AND due_date = ?", [$tomorrow]) as $t) {
        foreach ($people($t) as $uid => $sfx) {
            if (notify($uid, 'task', 'งานครบกำหนดพรุ่งนี้: ' . $t['title'], 'ต้องเสร็จ ' . d($t['due_date']), ['hr.tasks', ['id' => $t['id']]], 'task_due:' . $t['id'] . ':' . $t['due_date'] . $sfx)) $n['due_tomorrow']++;
        }
    }
    foreach (all("SELECT * FROM hr_tasks WHERE status <> 'done' AND due_date < ?", [$today]) as $t) {
        foreach ($people($t) as $uid => $sfx) {
            if (notify($uid, 'task', 'งานเลยกำหนด: ' . $t['title'], 'ครบกำหนด ' . d($t['due_date']), ['hr.tasks', ['id' => $t['id']]], 'task_overdue:' . $t['id'] . ':' . $t['due_date'] . $sfx)) $n['overdue']++;
        }
    }
    foreach (all('SELECT * FROM sure_inspections WHERE visit_date = ? AND engineer_id IS NOT NULL AND cancelled_at IS NULL AND drive_link IS NULL', [$tomorrow]) as $i) {
        if (notify($i['engineer_id'], 'inspect', 'พรุ่งนี้นัดตรวจเครื่อง ' . $i['code'], $i['clinic'] . ' · โทร ' . $i['phone'], ['inspect.view', ['id' => $i['id']]], 'visit:' . $i['id'] . ':' . $i['visit_date'])) $n['visit_tomorrow']++;
    }
    $n['pruned'] = q('DELETE FROM notifications WHERE read_at IS NOT NULL AND created_at < ?', [date('Y-m-d H:i:s', strtotime($today . ' -180 days'))])->rowCount();
    return $n;
}
