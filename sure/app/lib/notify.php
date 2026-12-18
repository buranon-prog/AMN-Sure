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

/**
 * 2.8: ทำงานประจำวันจากหน้าเว็บด้วย — สำรองกรณียังไม่ได้ตั้ง Cron Job ใน cPanel
 * ทำครั้งแรกของวัน (หลัง 07:00) เมื่อมีคนเปิดระบบ หลังส่งหน้าเว็บให้ผู้ใช้แล้ว
 * ทุกแจ้งเตือนมีคีย์กันซ้ำ: Cron Job กับหน้าเว็บทำงานซ้อนกันก็ไม่แจ้งซ้ำ · ปิดได้ด้วย 'web_cron' => false ใน config
 */
function cron_web_tick(): void
{
    if (config('web_cron', true) === false || (int) date('G') < 7) return;
    $today = today();
    $cur = val("SELECT setting_value FROM sure_settings WHERE setting_key = 'cron_web_day'");
    if ($cur === $today) return;
    // จองงานของวันนี้ (หลาย request พร้อมกัน ทำได้คนเดียว)
    if ($cur === null || $cur === false) {
        try {
            q("INSERT INTO sure_settings (setting_key, setting_value, created_at, updated_at) VALUES ('cron_web_day', ?, ?, ?)", [$today, now6(), now6()]);
        } catch (PDOException $e) {
            return;
        }
    } elseif (!q("UPDATE sure_settings SET setting_value = ?, updated_at = ? WHERE setting_key = 'cron_web_day' AND setting_value = ?", [$today, now6(), $cur])->rowCount()) {
        return;
    }
    register_shutdown_function(function () use ($today) {
        if (PHP_SAPI !== 'cli') {
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
        }
        @set_time_limit(120);
        try {
            cron_daily($today);
        } catch (Throwable $e) {
            app_log('cron (web): ' . $e->getMessage());
        }
    });
}

/** งานประจำวันของ cron.php คืนจำนวนที่แจ้งแต่ละประเภท */
function cron_daily(?string $today = null): array
{
    $today = $today ?? today();
    $tomorrow = add_days($today, 1);
    $n = ['due_tomorrow' => 0, 'due_today' => 0, 'overdue' => 0, 'visit_tomorrow' => 0, 'holiday_tomorrow' => 0, 'ma' => 0, 'pruned' => 0];
    // 2.8: แจ้งเฉพาะคนในงานที่ยังไม่ได้กด "เสร็จแล้ว" (เจ้าของงาน + ผู้รับผิดชอบร่วม — คีย์กันแจ้งซ้ำแยกต่อคน)
    $people = function (array $t): array {
        $out = [];
        if ($t['owner_done_at'] === null) $out[$t['user_id']] = ['', $t['owner_ack_at'] !== null];
        foreach (all('SELECT user_id, ack_at FROM hr_task_members WHERE task_id = ? AND done_at IS NULL', [$t['id']]) as $m) $out[$m['user_id']] = [':m:' . $m['user_id'], $m['ack_at'] !== null];
        return $out;
    };
    $ackNote = function (bool $acked): string { return $acked ? '' : ' · ยังไม่ได้กด "บันทึกงาน"'; };
    foreach (all("SELECT * FROM hr_tasks WHERE status <> 'done' AND due_date = ?", [$tomorrow]) as $t) {
        foreach ($people($t) as $uid => [$sfx, $acked]) {
            if (notify((string) $uid, 'task', 'งานครบกำหนดพรุ่งนี้: ' . $t['title'], 'ต้องเสร็จ ' . d($t['due_date']) . $ackNote($acked), ['hr.tasks', ['id' => $t['id']]], 'task_due:' . $t['id'] . ':' . $t['due_date'] . $sfx)) $n['due_tomorrow']++;
        }
    }
    // 2.8: แจ้งอีกรอบในวันที่ต้องทำ (วันครบกำหนด)
    foreach (all("SELECT * FROM hr_tasks WHERE status <> 'done' AND due_date = ?", [$today]) as $t) {
        foreach ($people($t) as $uid => [$sfx, $acked]) {
            if (notify((string) $uid, 'task', 'วันนี้ต้องทำ: ' . $t['title'], 'ครบกำหนดวันนี้ ' . d($t['due_date']) . $ackNote($acked), ['hr.tasks', ['id' => $t['id']]], 'task_today:' . $t['id'] . ':' . $t['due_date'] . $sfx)) $n['due_today']++;
        }
    }
    foreach (all("SELECT * FROM hr_tasks WHERE status <> 'done' AND due_date < ?", [$today]) as $t) {
        foreach ($people($t) as $uid => [$sfx, $acked]) {
            if (notify((string) $uid, 'task', 'งานเลยกำหนด: ' . $t['title'], 'ครบกำหนด ' . d($t['due_date']), ['hr.tasks', ['id' => $t['id']]], 'task_overdue:' . $t['id'] . ':' . $t['due_date'] . $sfx)) $n['overdue']++;
        }
    }
    // 2.8: พรุ่งนี้วันหยุดบริษัท → แจ้งทุกคน (หยุดติดกันหลายวัน แจ้งครั้งเดียวก่อนวันแรก)
    $off = hr_holidays_between($today, add_days($today, 40));
    if (isset($off[$tomorrow]) && !isset($off[$today])) {
        $last = $tomorrow;
        while (isset($off[add_days($last, 1)])) $last = add_days($last, 1);
        $days = days_between($tomorrow, $last) + 1;
        $body = $days > 1 ? 'หยุด ' . $days . ' วัน ' . d($tomorrow) . ' – ' . d($last) . ' · กลับมาทำงาน ' . d(add_days($last, 1)) : 'หยุด ' . d($tomorrow);
        foreach (all('SELECT id FROM users WHERE active = 1') as $u) {
            if (notify((string) $u['id'], 'holiday', 'พรุ่งนี้วันหยุด: ' . $off[$tomorrow], $body, ['hr.tasks', ['month' => substr($tomorrow, 0, 7)]], 'holiday:' . $tomorrow . ':' . $u['id'])) $n['holiday_tomorrow']++;
        }
    }
    foreach (all('SELECT * FROM sure_inspections WHERE visit_date = ? AND engineer_id IS NOT NULL AND cancelled_at IS NULL AND sent_at IS NULL', [$tomorrow]) as $i) {
        if (notify($i['engineer_id'], 'inspect', 'พรุ่งนี้นัดตรวจเครื่อง ' . $i['code'], $i['clinic'] . ' · โทร ' . $i['phone'], ['inspect.view', ['id' => $i['id']]], 'visit:' . $i['id'] . ':' . $i['visit_date'])) $n['visit_tomorrow']++;
    }
    $n['ma'] = ma_cron($today); // 2.12: นัด MA ภายใน 7 วัน → แจ้งผู้รับผิดชอบ
    $n['pruned'] = q('DELETE FROM notifications WHERE read_at IS NOT NULL AND created_at < ?', [date('Y-m-d H:i:s', strtotime($today . ' -180 days'))])->rowCount();
    return $n;
}
