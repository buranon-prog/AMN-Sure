<?php
// HR: ข้อมูลพนักงาน ตำแหน่ง ประวัติ เอกสาร การลา งาน/ปฏิทิน Goal/KPI และ Dashboard
// สิทธิ์: GM เห็นและจัดการของทุกคน · คนอื่น (รวม Manager) เห็นเฉพาะของตัวเอง

const LEAVE_STATUS = ['pending' => ['รออนุมัติ', 'amber'], 'approved' => ['อนุมัติแล้ว', 'green'], 'rejected' => ['ไม่อนุมัติ', 'red'], 'cancelled' => ['ยกเลิก', 'gray']];
const TASK_STATUS = ['todo' => ['รอบันทึกงาน', 'amber'], 'doing' => ['กำลังทำ', 'blue'], 'done' => ['เสร็จแล้ว', 'green']]; // สถานะรวมของงาน (2.8: รายคนดู hr_task_person_state)

function hr_can_see(string $userId): bool
{
    return is_gm() || $userId === current_user_id();
}

function hr_require_see(string $userId): array
{
    if (!current_user()) throw new ForbiddenError('กรุณาเข้าสู่ระบบ');
    if (!hr_can_see($userId)) throw new ForbiddenError('ดูได้เฉพาะข้อมูลของตัวเอง');
    $u = one('SELECT id, name, email, role, is_gm, active FROM users WHERE id = ?', [$userId]);
    if (!$u) throw new NotFoundError('ไม่พบพนักงาน');
    return $u;
}

/** ผู้ใช้ที่จะดู: GM เลือกคนอื่นได้ด้วย ?user= · คนอื่นเป็นตัวเองเสมอ */
function hr_target_user(): string
{
    $uid = (string) current_user_id();
    $want = (string) get('user', '');
    if ($want !== '' && $want !== $uid) {
        if (!is_gm()) throw new ForbiddenError('ดูได้เฉพาะข้อมูลของตัวเอง');
        hr_require_see($want);
        return $want;
    }
    return $uid;
}

/**
 * ทุกคนที่ใช้งานอยู่ (GM ใช้เลือกคน) [id => ชื่อ] — Manager / GM ขึ้นในหน้า HR ตามปกติ (ภาพรวม ข้อมูลพนักงาน ประวัติ เอกสาร งาน)
 * แต่ไม่นับใน KPI และวันลา (ดู hr_staff_people / hr_is_staff)
 */
function hr_people(): array
{
    $out = [];
    foreach (all('SELECT id, name FROM users WHERE active = 1 ORDER BY name') as $r) $out[$r['id']] = $r['name'];
    return $out;
}

/** พนักงานประจำ (EMPLOYEE) ที่ใช้งานอยู่ — ใช้กับ KPI / วันลา [id => ชื่อ] */
function hr_staff_people(): array
{
    $out = [];
    foreach (all('SELECT id, name FROM users WHERE active = 1 AND role = ? ORDER BY name', [ROLE_EMPLOYEE]) as $r) $out[$r['id']] = $r['name'];
    return $out;
}

/**
 * นับใน KPI และวันลาไหม = พนักงานประจำ (EMPLOYEE)
 * Manager / GM ส่วนใหญ่เป็น outsource → ไม่มี Goal / KPI ไม่มีโควตาวันลา ไม่ยื่นใบลา และไม่ถูกรวมในยอดสรุปวันลา / KPI
 */
function hr_is_staff(?string $userId): bool
{
    return $userId !== null && val('SELECT role FROM users WHERE id = ?', [$userId]) === ROLE_EMPLOYEE;
}

function hr_require_staff(string $userId): void
{
    if (!hr_is_staff($userId)) throw new AppError('Manager (outsource) ไม่นับใน KPI และวันลา — ไม่มี Goal / KPI และโควตาวันลา');
}

function hr_profile(string $userId): array
{
    $p = one('SELECT * FROM hr_profiles WHERE user_id = ?', [$userId]);
    return $p ?: ['user_id' => $userId, 'emp_code' => null, 'nickname' => null, 'position' => null, 'department' => null, 'start_date' => null,
        'phone' => null, 'emergency' => null, 'staff_name' => null, 'note' => null];
}

/**
 * บันทึกข้อมูลพนักงาน: GM แก้ได้ทุกช่อง (รวมตำแหน่ง) · เจ้าของแก้ได้เฉพาะชื่อเล่น เบอร์โทร ผู้ติดต่อฉุกเฉิน
 * GM เปลี่ยนตำแหน่ง → บันทึกในประวัติการทำงานและแจ้งเจ้าของอัตโนมัติ
 */
function hr_save_profile(string $userId, array $d): void
{
    hr_require_see($userId);
    $before = hr_profile($userId);
    $data = [
        'nickname' => v_maxlen(s($d['nickname'] ?? null), 100, 'ชื่อเล่น'),
        'phone' => v_maxlen(s($d['phone'] ?? null), 50, 'เบอร์โทร'),
        'emergency' => v_maxlen(s($d['emergency'] ?? null), 255, 'ผู้ติดต่อฉุกเฉิน'),
    ];
    if (is_gm()) {
        $data += [
            'emp_code' => v_maxlen(s($d['emp_code'] ?? null), 30, 'รหัสพนักงาน'),
            'position' => v_maxlen(s($d['position'] ?? null), 190, 'ตำแหน่ง'),
            'department' => v_maxlen(s($d['department'] ?? null), 190, 'แผนก'),
            'start_date' => v_date($d['start_date'] ?? null, 'วันที่เริ่มงาน'),
            'staff_name' => v_in($d['staff_name'] ?? null, option_values('staff'), 'ชื่อในรายการพนักงาน SURE', false),
            'note' => s($d['note'] ?? null),
        ];
    }
    tx(function () use ($userId, $data, $before) {
        if (val('SELECT user_id FROM hr_profiles WHERE user_id = ?', [$userId])) {
            db_update('hr_profiles', 'user_id', $userId, $data);
        } else {
            db_insert('hr_profiles', $data + ['user_id' => $userId]);
        }
        if (array_key_exists('position', $data) && $data['position'] !== null && $data['position'] !== $before['position']) {
            db_insert('hr_history', ['user_id' => $userId, 'event_date' => today(), 'title' => 'ตำแหน่ง: ' . $data['position'],
                'detail' => $before['position'] ? 'จากตำแหน่ง ' . $before['position'] : null]);
        }
    });
    if (array_key_exists('position', $data) && $data['position'] !== null && $data['position'] !== $before['position'] && $userId !== current_user_id()) {
        notify($userId, 'hr', 'ตำแหน่งของคุณ: ' . $data['position'], 'GM อัปเดตตำแหน่งในระบบ HR', ['hr.employee']);
    }
}

function hr_history(string $userId): array
{
    return all('SELECT h.*, u.name AS by_name FROM hr_history h LEFT JOIN users u ON u.id = h.created_by WHERE h.user_id = ? ORDER BY h.event_date DESC, h.id DESC', [$userId]);
}

function hr_add_history(string $userId, array $d): void
{
    require_gm();
    hr_require_see($userId);
    $title = v_maxlen(s($d['title'] ?? null), 190, 'หัวข้อ');
    if ($title === null) throw new AppError('กรุณากรอกหัวข้อประวัติการทำงาน');
    db_insert('hr_history', ['user_id' => $userId, 'event_date' => v_date($d['event_date'] ?? null, 'วันที่', true), 'title' => $title, 'detail' => s($d['detail'] ?? null)]);
}

function hr_delete_history(int $id): void
{
    require_gm();
    q('DELETE FROM hr_history WHERE id = ?', [$id]);
}

// ---------------------------------------------------------------- เอกสาร

function hr_docs(string $userId): array
{
    return all("SELECT f.*, u.name AS by_name FROM sure_files f LEFT JOIN users u ON u.id = f.created_by
                WHERE f.owner_type = 'hrdoc' AND f.owner_id = ? ORDER BY f.created_at DESC", [$userId]);
}

function hr_upload_doc(string $userId, string $field, array $d): void
{
    hr_require_see($userId);
    $title = v_maxlen(s($d['title'] ?? null), 190, 'ชื่อเอกสาร');
    $cat = v_in($d['category'] ?? null, option_values('doccat'), 'หมวดเอกสาร', false);
    $f = file_store_upload($field, 'hrdoc', $userId, 'document', false, ['title' => $title, 'category' => $cat]);
    if ($userId !== current_user_id()) notify($userId, 'hr', 'เอกสารใหม่ในแฟ้มของคุณ: ' . ($title ?? $f['orig_name']), null, ['hr.employee']);
}

/** ไฟล์เอกสารที่ผู้ใช้ปัจจุบันมีสิทธิ์ (เจ้าของแฟ้ม หรือ GM) */
function hr_doc_require(int $fileId): array
{
    $f = file_find($fileId);
    if (!$f || $f['owner_type'] !== 'hrdoc') throw new NotFoundError('ไม่พบเอกสาร');
    hr_require_see($f['owner_id']);
    return $f;
}

function hr_delete_doc(int $fileId): void
{
    $f = hr_doc_require($fileId);
    if (!is_gm() && $f['created_by'] !== current_user_id()) throw new ForbiddenError('ลบได้เฉพาะเอกสารที่ตัวเองอัปโหลด');
    file_delete($f);
}

// ---------------------------------------------------------------- การลา (GM อนุมัติก่อนทุกครั้ง)

/** นับวันทำงาน จันทร์–ศุกร์ ระหว่างวันที่ (รวมหัวท้าย) ไม่นับวันหยุดบริษัท (2.8) */
function weekdays_between(string $from, string $to): int
{
    $off = hr_holidays_between($from, $to);
    $n = 0;
    for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime('+1 day', $t)) {
        if ((int) date('N', $t) <= 5 && !isset($off[date('Y-m-d', $t)])) $n++;
    }
    return $n;
}

function hr_leave_request(array $d): int
{
    $uid = (string) current_user_id();
    if (!$uid) throw new ForbiddenError('กรุณาเข้าสู่ระบบ');
    if (!hr_is_staff($uid)) throw new AppError('Manager (outsource) ไม่ยื่นใบลาและไม่มีโควตาวันลาในระบบ');
    $type = v_in($d['type'] ?? null, option_values('leavetype'), 'ประเภทการลา');
    $from = v_date($d['start_date'] ?? null, 'ลาตั้งแต่วันที่', true);
    $to = v_date($d['end_date'] ?? null, 'ถึงวันที่') ?? $from;
    if ($to < $from) throw new AppError('วันสิ้นสุดต้องไม่ก่อนวันเริ่มลา');
    $span = days_between($from, $to) + 1;
    if ($span > 120) throw new AppError('ลาได้ครั้งละไม่เกิน 120 วัน');
    $days = s($d['days'] ?? null);
    if ($days === null) {
        $days = (string) max(1, weekdays_between($from, $to));
    } else {
        $days = str_replace(',', '.', $days);
        if (!is_numeric($days) || (float) $days <= 0 || fmod((float) $days * 2, 1) != 0) throw new AppError('จำนวนวันลาต้องเป็นตัวเลขทีละครึ่งวัน เช่น 0.5, 1, 2.5');
        if ((float) $days > $span) throw new AppError('จำนวนวันลาเกินช่วงวันที่ที่เลือก (' . $span . ' วัน)');
    }
    $clash = val("SELECT id FROM hr_leaves WHERE user_id = ? AND status IN ('pending', 'approved') AND start_date <= ? AND end_date >= ?", [$uid, $to, $from]);
    if ($clash) throw new AppError('ช่วงวันที่นี้มีใบลาที่รออนุมัติหรืออนุมัติแล้วอยู่ก่อน');
    $id = (int) db_insert('hr_leaves', ['user_id' => $uid, 'type' => $type, 'start_date' => $from, 'end_date' => $to,
        'days' => number_format((float) $days, 1, '.', ''), 'reason' => s($d['reason'] ?? null), 'status' => 'pending']);
    if (is_gm()) {
        // GM ลาเอง: ไม่มีผู้อนุมัติเหนือกว่า บันทึกเป็นอนุมัติแล้ว
        db_update('hr_leaves', 'id', $id, ['status' => 'approved', 'decided_by' => $uid, 'decided_at' => now(), 'decision_note' => 'GM บันทึกการลาของตัวเอง']);
    } else {
        notify_gm('leave', 'ขออนุมัติลา: ' . user_name($uid), $type . ' ' . d($from) . ($to !== $from ? ' – ' . d($to) : '') . ' (' . rtrim(rtrim($days, '0'), '.') . ' วัน)', ['hr.leave', ['status' => 'pending']]);
    }
    return $id;
}

function hr_leave_find(int $id): array
{
    $l = one('SELECT * FROM hr_leaves WHERE id = ?', [$id]);
    if (!$l) throw new NotFoundError('ไม่พบใบลา');
    hr_require_see($l['user_id']);
    return $l;
}

function hr_leave_cancel(int $id): void
{
    $l = hr_leave_find($id);
    if ($l['user_id'] !== current_user_id() && !is_gm()) throw new ForbiddenError('ยกเลิกได้เฉพาะใบลาของตัวเอง');
    if ($l['status'] !== 'pending' && !is_gm()) throw new AppError('ยกเลิกได้เฉพาะใบลาที่ยังรออนุมัติ');
    if (!in_array($l['status'], ['pending', 'approved'], true)) throw new AppError('ใบลานี้ยกเลิกไม่ได้');
    db_update('hr_leaves', 'id', $id, ['status' => 'cancelled']);
}

/** 2.12: GM ลบรายการลาออกถาวร (ทุกสถานะ) — วันลาที่อนุมัติแล้วคืนโควตา · แจ้งเจ้าของใบลา */
function hr_leave_delete(int $id): array
{
    require_gm();
    $l = one('SELECT l.*, u.name FROM hr_leaves l JOIN users u ON u.id = l.user_id WHERE l.id = ?', [$id]);
    if (!$l) throw new NotFoundError('ไม่พบใบลา');
    q('DELETE FROM hr_leaves WHERE id = ?', [$id]);
    app_log('LEAVE DELETE #' . $id . ' by ' . current_user_id() . ': ' . $l['user_id'] . ' ' . $l['type'] . ' ' . $l['start_date'] . '–' . $l['end_date'] . ' (' . $l['status'] . ')');
    if ($l['user_id'] !== current_user_id()) {
        notify($l['user_id'], 'leave', 'GM ลบรายการลา: ' . $l['type'] . ' ' . d($l['start_date']), d($l['start_date']) . ($l['end_date'] !== $l['start_date'] ? ' – ' . d($l['end_date']) : '') . ' (' . rtrim(rtrim($l['days'], '0'), '.') . ' วัน)', ['hr.leave']);
    }
    return $l;
}

function hr_leave_decide(int $id, bool $approve, ?string $note): void
{
    require_gm();
    $l = hr_leave_find($id);
    if ($l['status'] !== 'pending') throw new AppError('ใบลานี้ไม่ได้รออนุมัติ');
    $note = v_maxlen(s($note), 255, 'หมายเหตุ');
    if (!$approve && $note === null) throw new AppError('กรุณาระบุเหตุผลที่ไม่อนุมัติ');
    db_update('hr_leaves', 'id', $id, ['status' => $approve ? 'approved' : 'rejected', 'decided_by' => current_user_id(), 'decided_at' => now(), 'decision_note' => $note]);
    notify($l['user_id'], 'leave', ($approve ? 'อนุมัติการลา: ' : 'ไม่อนุมัติการลา: ') . $l['type'] . ' ' . d($l['start_date']), $note, ['hr.leave']);
}

function hr_leaves(?string $userId, ?string $status, ?int $year): array
{
    $where = ['u.role = ?']; // เฉพาะพนักงานประจำ (Manager ไม่นับวันลา)
    $p = [ROLE_EMPLOYEE];
    if ($userId !== null) { $where[] = 'l.user_id = ?'; $p[] = $userId; }
    if ($status !== null) { $where[] = 'l.status = ?'; $p[] = $status; }
    if ($year !== null) { $where[] = 'YEAR(l.start_date) = ?'; $p[] = $year; }
    return all('SELECT l.*, u.name, d.name AS decided_name FROM hr_leaves l JOIN users u ON u.id = l.user_id LEFT JOIN users d ON d.id = l.decided_by
                WHERE ' . implode(' AND ', $where) . ' ORDER BY l.start_date DESC, l.id DESC LIMIT 500', $p);
}

/** วันลาที่อนุมัติแล้วแยกตามประเภท (นับตามวันเริ่มลาในช่วง) */
function hr_leave_days(string $userId, string $from, string $to): array
{
    $out = [];
    foreach (all("SELECT type, SUM(days) AS n FROM hr_leaves WHERE user_id = ? AND status = 'approved' AND start_date BETWEEN ? AND ? GROUP BY type", [$userId, $from, $to]) as $r) {
        $out[$r['type']] = (float) $r['n'];
    }
    return $out;
}

// ---------------------------------------------------------------- โควตาวันลา (ต่อปี)
// ค่าเริ่มต้นของบริษัทอยู่ใน sure_settings: leave_quota_default (JSON {ประเภท: วัน}) · GM ตั้งรายคนได้ (hr_leave_quotas)

function leave_days_value($v, string $label): ?string
{
    $v = s($v);
    if ($v === null) return null;
    $v = str_replace(',', '.', $v);
    if (!is_numeric($v) || (float) $v < 0 || (float) $v > 366 || fmod((float) $v * 2, 1) != 0) throw new AppError($label . ': ใส่จำนวนวัน 0–366 ทีละครึ่งวัน เช่น 6 หรือ 7.5');
    return number_format((float) $v, 1, '.', '');
}

/** โควตาเริ่มต้นของบริษัท [ประเภท => วัน] */
function leave_quota_defaults(): array
{
    $d = json_decode((string) setting('leave_quota_default', '{}'), true);
    $out = [];
    foreach (is_array($d) ? $d : [] as $type => $days) if (is_numeric($days)) $out[(string) $type] = (float) $days;
    return $out;
}

/** GM ตั้งโควตาเริ่มต้นของทุกคน ($types[i] ⇄ $days[i]) */
function leave_quota_set_defaults(array $types, array $days): void
{
    require_gm();
    $valid = option_values('leavetype');
    $out = [];
    foreach ($types as $i => $type) {
        if (!in_array($type, $valid, true)) continue;
        $v = leave_days_value($days[$i] ?? null, $type);
        if ($v !== null) $out[$type] = (float) $v;
    }
    setting_set('leave_quota_default', json_encode($out, JSON_UNESCAPED_UNICODE));
}

/** โควตาที่ GM ตั้งเฉพาะคนในปีนั้น [ประเภท => วัน] */
function hr_leave_quota_overrides(string $userId, int $year): array
{
    $out = [];
    foreach (all('SELECT type, days FROM hr_leave_quotas WHERE user_id = ? AND year = ?', [$userId, $year]) as $r) $out[$r['type']] = (float) $r['days'];
    return $out;
}

/** GM ตั้งโควตารายคน (ว่าง = ใช้ค่าเริ่มต้นของบริษัท) */
function hr_leave_quota_save(string $userId, int $year, array $types, array $days): void
{
    require_gm();
    hr_require_see($userId);
    hr_require_staff($userId);
    if ($year < 2000 || $year > 2099) throw new AppError('ปีไม่ถูกต้อง');
    $valid = option_values('leavetype');
    tx(function () use ($userId, $year, $types, $days, $valid) {
        foreach ($types as $i => $type) {
            if (!in_array($type, $valid, true)) continue;
            $v = leave_days_value($days[$i] ?? null, $type);
            if ($v === null) {
                q('DELETE FROM hr_leave_quotas WHERE user_id = ? AND year = ? AND type = ?', [$userId, $year, $type]);
            } else {
                q('INSERT INTO hr_leave_quotas (user_id, year, type, days, created_at, updated_at, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE days = VALUES(days), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)',
                    [$userId, $year, $type, $v, now6(), now6(), current_user_id(), current_user_id()]);
            }
        }
    });
}

/**
 * สิทธิ์วันลาของพนักงานในปี: [ประเภท => [quota|null, used (อนุมัติแล้ว), pending (รออนุมัติ), remaining|null, custom (GM ตั้งเฉพาะคน)]]
 * นับใบลาตามปีของวันเริ่มลา · ไม่มีโควตา = ไม่จำกัด / ยังไม่กำหนด
 */
function hr_leave_balance(string $userId, int $year): array
{
    $def = leave_quota_defaults();
    $own = hr_leave_quota_overrides($userId, $year);
    $types = option_values('leavetype');
    $used = $pend = [];
    foreach (all("SELECT type, status, SUM(days) AS n FROM hr_leaves WHERE user_id = ? AND YEAR(start_date) = ? AND status IN ('approved', 'pending') GROUP BY type, status", [$userId, $year]) as $r) {
        if ($r['status'] === 'approved') $used[$r['type']] = (float) $r['n']; else $pend[$r['type']] = (float) $r['n'];
        if (!in_array($r['type'], $types, true)) $types[] = $r['type'];
    }
    $out = [];
    foreach ($types as $type) {
        $quota = $own[$type] ?? $def[$type] ?? null;
        $u = $used[$type] ?? 0.0;
        $out[$type] = ['quota' => $quota, 'used' => $u, 'pending' => $pend[$type] ?? 0.0, 'remaining' => $quota === null ? null : $quota - $u, 'custom' => isset($own[$type])];
    }
    return $out;
}

// ---------------------------------------------------------------- งาน (สั่งโดย GM หรือใส่เอง)
// 2.8: สถานะรายคน — ทุกคนในงาน (เจ้าของ + ผู้รับผิดชอบร่วม) กด "บันทึกงาน" = รับทราบ → กำลังทำ → กด "เสร็จแล้ว"
// งานเสร็จเมื่อทุกคนกดเสร็จครบ · คนที่สร้างงานแล้วอยู่ในงานด้วย ถือว่ารับทราบแล้ว
// เจ้าของงาน: hr_tasks.owner_ack_at / owner_done_at · ผู้รับผิดชอบร่วม: hr_task_members.ack_at / done_at
// hr_tasks.status / done_at = สถานะรวม (คำนวณใหม่ทุกครั้งที่มีคนกด — hr_task_refresh)

/** ผู้รับผิดชอบร่วมของงาน [user_id => ชื่อ] */
function hr_task_members(int $taskId): array
{
    $out = [];
    foreach (all('SELECT m.user_id, u.name FROM hr_task_members m JOIN users u ON u.id = m.user_id WHERE m.task_id = ? ORDER BY u.name', [$taskId]) as $r) $out[$r['user_id']] = $r['name'];
    return $out;
}

/** ทุกคนในงาน (เจ้าของก่อน) [user_id => ['name', 'ack_at', 'done_at', 'owner' => bool]] */
function hr_task_people(int $taskId): array
{
    $t = one('SELECT t.user_id, t.owner_ack_at, t.owner_done_at, u.name FROM hr_tasks t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$taskId]);
    if (!$t) return [];
    $out = [$t['user_id'] => ['name' => $t['name'], 'ack_at' => $t['owner_ack_at'], 'done_at' => $t['owner_done_at'], 'owner' => true]];
    foreach (all('SELECT m.user_id, m.ack_at, m.done_at, u.name FROM hr_task_members m JOIN users u ON u.id = m.user_id WHERE m.task_id = ? ORDER BY u.name', [$taskId]) as $m) {
        $out[$m['user_id']] = ['name' => $m['name'], 'ack_at' => $m['ack_at'], 'done_at' => $m['done_at'], 'owner' => false];
    }
    return $out;
}

/** สถานะของคนหนึ่งในงาน: todo (ยังไม่กดบันทึกงาน) | doing | done · null = ไม่ได้อยู่ในงาน */
function hr_task_person_state(?array $p): ?string
{
    if (!$p) return null;
    return $p['done_at'] ? 'done' : ($p['ack_at'] ? 'doing' : 'todo');
}

/** คำนวณสถานะรวมใหม่: ทุกคนกดเสร็จ = เสร็จ · มีคนกดบันทึกงานแล้ว = กำลังทำ · ยังไม่มีใครกด = รอบันทึกงาน */
function hr_task_refresh(int $taskId): string
{
    $people = hr_task_people($taskId);
    $done = array_filter(array_column($people, 'done_at'));
    $ack = array_filter(array_column($people, 'ack_at'));
    if ($people && count($done) === count($people)) {
        $status = 'done';
        $doneAt = max($done);
    } else {
        $status = $ack ? 'doing' : 'todo';
        $doneAt = null;
    }
    q('UPDATE hr_tasks SET status = ?, done_at = ? WHERE id = ?', [$status, $doneAt, $taskId]);
    return $status;
}

/** รายชื่อที่เลือกเป็นผู้รับผิดชอบร่วมได้ (พนักงานที่ใช้งานอยู่ทุกคน) */
function hr_member_options(): array
{
    $out = [];
    foreach (all('SELECT id, name FROM users WHERE active = 1 ORDER BY name') as $r) $out[$r['id']] = $r['name'];
    return $out;
}

/** เงื่อนไข SQL: งานที่ผู้ใช้เป็นเจ้าของหรือร่วมรับผิดชอบ (ต้องส่ง user id 2 ครั้ง) */
function hr_task_of_sql(string $alias = 't'): string
{
    return "($alias.user_id = ? OR EXISTS (SELECT 1 FROM hr_task_members mm WHERE mm.task_id = $alias.id AND mm.user_id = ?))";
}

/** คอลัมน์สถานะของผู้ใช้คนหนึ่งในงาน (my_ack_at, my_done_at) + จำนวนคนในงาน/คนที่เสร็จแล้ว (ต้องส่ง user id 4 ครั้ง) */
function hr_task_my_cols(string $alias = 't'): string
{
    return "CASE WHEN $alias.user_id = ? THEN $alias.owner_ack_at ELSE (SELECT m1.ack_at FROM hr_task_members m1 WHERE m1.task_id = $alias.id AND m1.user_id = ?) END AS my_ack_at,
            CASE WHEN $alias.user_id = ? THEN $alias.owner_done_at ELSE (SELECT m2.done_at FROM hr_task_members m2 WHERE m2.task_id = $alias.id AND m2.user_id = ?) END AS my_done_at,
            1 + (SELECT COUNT(*) FROM hr_task_members m3 WHERE m3.task_id = $alias.id) AS people_n,
            ($alias.owner_done_at IS NOT NULL) + (SELECT COUNT(*) FROM hr_task_members m4 WHERE m4.task_id = $alias.id AND m4.done_at IS NOT NULL) AS done_n";
}

function hr_task_find(int $id): array
{
    $t = one('SELECT t.*, u.name, c.name AS creator_name FROM hr_tasks t JOIN users u ON u.id = t.user_id LEFT JOIN users c ON c.id = t.created_by WHERE t.id = ?', [$id]);
    if (!$t) throw new NotFoundError('ไม่พบงาน');
    $t['members'] = hr_task_members($id);
    $t['people'] = hr_task_people($id);
    // เจ้าของงาน / GM / ผู้รับผิดชอบร่วม เปิดงานนี้ได้
    if (!isset($t['members'][(string) current_user_id()])) hr_require_see($t['user_id']);
    return $t;
}

/**
 * ตั้งผู้รับผิดชอบร่วม คืนรายชื่อที่เพิ่งเข้ามาในงาน (ไว้แจ้งเตือน)
 * $before = hr_task_people() ก่อนแก้ — คนที่ย้ายจากเจ้าของงานมาเป็นผู้ร่วม สถานะเดิมติดมาด้วย
 */
function hr_task_set_members(int $taskId, string $ownerId, array $ids, array $before = []): array
{
    $valid = hr_member_options();
    $want = [];
    foreach ($ids as $uid) {
        $uid = (string) $uid;
        if ($uid === '' || $uid === $ownerId) continue;
        if (!isset($valid[$uid])) throw new AppError('เลือกผู้รับผิดชอบร่วมจากรายชื่อพนักงานเท่านั้น');
        $want[$uid] = true;
    }
    if (count($want) > 30) throw new AppError('ผู้รับผิดชอบร่วมได้ไม่เกิน 30 คน');
    $have = hr_task_members($taskId);
    foreach (array_diff_key($have, $want) as $uid => $_) q('DELETE FROM hr_task_members WHERE task_id = ? AND user_id = ?', [$taskId, $uid]);
    $me = (string) current_user_id();
    $added = [];
    foreach (array_keys(array_diff_key($want, $have)) as $uid) {
        $uid = (string) $uid;
        $prev = $before[$uid] ?? null;
        $ack = $prev['ack_at'] ?? ($uid === $me ? now() : null); // คนที่ใส่ชื่อตัวเองเข้างาน = รับทราบแล้ว
        q('INSERT INTO hr_task_members (task_id, user_id, created_at, ack_at, done_at) VALUES (?, ?, ?, ?, ?)', [$taskId, $uid, now6(), $ack, $prev['done_at'] ?? null]);
        if (!$prev) $added[] = $uid;
    }
    q('DELETE FROM hr_task_members WHERE task_id = ? AND user_id = ?', [$taskId, $ownerId]);
    return $added;
}

/** แก้หัวข้อ/วันที่/รายละเอียดได้: GM หรือผู้สร้างงาน (ถ้าเป็นงานของตัวเอง) */
function hr_task_can_edit(array $t): bool
{
    return is_gm() || ($t['created_by'] === current_user_id() && $t['user_id'] === current_user_id());
}

function hr_task_save(?int $id, array $d): int
{
    $me = (string) current_user_id();
    $title = v_maxlen(s($d['title'] ?? null), 190, 'ชื่องาน');
    if ($title === null) throw new AppError('กรุณากรอกชื่องาน');
    $due = v_date($d['due_date'] ?? null, 'วันที่ต้องเสร็จ', true);
    $detail = s($d['detail'] ?? null);
    $assignee = s($d['user_id'] ?? null) ?? $me;
    if ($assignee !== $me && !is_gm()) throw new ForbiddenError('สั่งงานให้คนอื่นได้เฉพาะ GM');
    if (!val('SELECT id FROM users WHERE id = ? AND active = 1', [$assignee])) throw new AppError('ไม่พบผู้รับผิดชอบงาน');
    $link = function (int $id): array { return ['hr.tasks', ['id' => $id]]; };
    $ackHint = ' · กด "บันทึกงาน" เพื่อรับทราบ';
    if ($id) {
        $t = hr_task_find($id);
        if (!hr_task_can_edit($t)) throw new ForbiddenError('แก้ได้เฉพาะงานที่ตัวเองสร้าง หรือ GM');
        $before = $t['people'];
        $added = tx(function () use ($id, $t, $title, $due, $detail, $assignee, $d, $before, $me) {
            $row = ['title' => $title, 'due_date' => $due, 'detail' => $detail, 'user_id' => $assignee];
            if ($assignee !== $t['user_id']) {
                // เปลี่ยนเจ้าของงาน: เจ้าของใหม่เริ่มที่ "รอบันทึกงาน" (ถ้าเคยเป็นผู้ร่วมงาน สถานะเดิมติดมาด้วย)
                $prev = $before[$assignee] ?? null;
                $row['owner_ack_at'] = $prev['ack_at'] ?? ($assignee === $me ? now() : null);
                $row['owner_done_at'] = $prev['done_at'] ?? null;
            }
            db_update('hr_tasks', 'id', $id, $row);
            $added = hr_task_set_members($id, $assignee, (array) ($d['members'] ?? []), $before);
            hr_task_refresh($id);
            return $added;
        });
        foreach (hr_task_people($id) as $uid => $p) {
            $uid = (string) $uid;
            if ($uid === $me || in_array($uid, $added, true)) continue;
            if (!isset($before[$uid])) {
                notify($uid, 'task', 'งานใหม่: ' . $title, 'ต้องเสร็จ ' . d($due) . $ackHint, $link($id));
            } elseif ($due !== $t['due_date'] && !$p['done_at']) {
                notify($uid, 'task', 'งานเปลี่ยนวันส่ง: ' . $title, 'ต้องเสร็จ ' . d($due), $link($id));
            }
        }
        hr_task_notify_members($id, $added, $title, $due);
        return $id;
    }
    [$id, $added] = tx(function () use ($assignee, $title, $due, $detail, $d, $me) {
        $id = (int) db_insert('hr_tasks', ['user_id' => $assignee, 'title' => $title, 'due_date' => $due, 'detail' => $detail, 'status' => 'todo',
            'owner_ack_at' => $assignee === $me ? now() : null]);
        $added = hr_task_set_members($id, $assignee, (array) ($d['members'] ?? []));
        hr_task_refresh($id);
        return [$id, $added];
    });
    if ($assignee !== $me) notify($assignee, 'task', 'งานใหม่จาก ' . user_name($me) . ': ' . $title, 'ต้องเสร็จ ' . d($due) . $ackHint, $link($id));
    hr_task_notify_members($id, $added, $title, $due);
    return $id;
}

function hr_task_notify_members(int $id, array $added, string $title, string $due): void
{
    foreach ($added as $uid) {
        if ($uid !== current_user_id()) notify($uid, 'task', 'งานร่วม: ' . $title, user_name(current_user_id()) . ' เพิ่มคุณเป็นผู้รับผิดชอบร่วม · ต้องเสร็จ ' . d($due) . ' · กด "บันทึกงาน" เพื่อรับทราบ', ['hr.tasks', ['id' => $id]]);
    }
}

/**
 * คนในงานกดสถานะของตัวเอง: ack = "บันทึกงาน" (รับทราบ → กำลังทำ) · done = "เสร็จแล้ว" · undo = ยกเลิกเสร็จ (กดผิด)
 * คืน ['task' => งาน, 'status' => สถานะรวมใหม่, 'left' => จำนวนคนที่ยังไม่เสร็จ]
 */
function hr_task_mark(int $id, string $action): array
{
    if (!in_array($action, ['ack', 'done', 'undo'], true)) throw new AppError('สถานะงานไม่ถูกต้อง');
    $me = (string) current_user_id();
    $r = tx(function () use ($id, $action, $me) {
        if (!db_lock('hr_tasks', 'id', $id)) throw new NotFoundError('ไม่พบงาน');
        $t = hr_task_find($id);
        $p = $t['people'][$me] ?? null;
        if (!$p) throw new ForbiddenError('กดสถานะได้เฉพาะคนที่อยู่ในงานนี้');
        $state = hr_task_person_state($p);
        $now = now();
        if ($action === 'ack') {
            if ($state !== 'todo') throw new AppError('บันทึกงานนี้ไว้แล้ว');
            [$ack, $done] = [$now, null];
        } elseif ($action === 'done') {
            if ($state === 'done') throw new AppError('กดเสร็จงานนี้ไว้แล้ว');
            [$ack, $done] = [$p['ack_at'] ?? $now, $now];
        } else {
            if ($state !== 'done') throw new AppError('งานนี้ยังไม่ได้กดเสร็จ');
            [$ack, $done] = [$p['ack_at'] ?? $now, null];
        }
        if ($p['owner']) {
            q('UPDATE hr_tasks SET owner_ack_at = ?, owner_done_at = ? WHERE id = ?', [$ack, $done, $id]);
        } else {
            q('UPDATE hr_task_members SET ack_at = ?, done_at = ? WHERE task_id = ? AND user_id = ?', [$ack, $done, $id, $me]);
        }
        $status = hr_task_refresh($id);
        q('UPDATE hr_tasks SET updated_at = ?, updated_by = ? WHERE id = ?', [now6(), $me, $id]); // หน้าของคนอื่นในงานโหลดใหม่เอง (live)
        $left = count(array_filter(hr_task_people($id), function ($x) { return !$x['done_at']; }));
        return ['task' => $t, 'status' => $status, 'was' => $t['status'], 'left' => $left];
    });
    $t = $r['task'];
    if ($action === 'done') {
        $link = ['hr.tasks', ['id' => $id]];
        if ($r['status'] === 'done' && $r['was'] !== 'done') {
            // ทุกคนเสร็จครบ: แจ้งผู้สั่งงาน + ทุกคนในงาน (ยกเว้นคนที่กดคนสุดท้าย)
            $to = array_unique(array_filter(array_merge([$t['created_by']], array_map('strval', array_keys($t['people'])))));
            $by = count($t['people']) > 1 ? 'ทุกคนกดเสร็จครบแล้ว (คนสุดท้าย: ' . user_name($me) . ')' : 'โดย ' . user_name($me);
            foreach ($to as $uid) if ($uid !== $me) notify($uid, 'task', 'งานเสร็จแล้ว: ' . $t['title'], $by, $link);
        } elseif ($r['status'] !== 'done' && $t['created_by'] && $t['created_by'] !== $me) {
            notify($t['created_by'], 'task', user_name($me) . ' เสร็จส่วนของตัวเองแล้ว: ' . $t['title'], 'รออีก ' . $r['left'] . ' คนกดเสร็จ', $link);
        }
    }
    return $r;
}

function hr_task_delete(int $id): void
{
    $t = hr_task_find($id);
    if (!hr_task_can_edit($t)) throw new ForbiddenError('ลบได้เฉพาะงานที่ตัวเองสร้าง หรือ GM');
    q('DELETE FROM hr_tasks WHERE id = ?', [$id]);
}

/** งานที่ครบกำหนดในช่วงวันที่ — $userId = งานของคนนั้น (my_ack_at / my_done_at = สถานะของคนนั้น) · null = ทุกคน (GM) */
function hr_tasks(?string $userId, string $from, string $to): array
{
    $where = ['t.due_date BETWEEN ? AND ?'];
    $me = (string) $userId;
    $p = [$me, $me, $me, $me, $from, $to];
    if ($userId !== null) { $where[] = hr_task_of_sql(); array_push($p, $userId, $userId); }
    return all('SELECT t.*, u.name, c.name AS creator_name, ' . hr_task_my_cols() . ',
                (SELECT GROUP_CONCAT(mu.name ORDER BY mu.name SEPARATOR \', \') FROM hr_task_members m JOIN users mu ON mu.id = m.user_id WHERE m.task_id = t.id) AS member_names
                FROM hr_tasks t JOIN users u ON u.id = t.user_id LEFT JOIN users c ON c.id = t.created_by
                WHERE ' . implode(' AND ', $where) . ' ORDER BY t.due_date, t.id', $p);
}

/** งานที่ผู้ใช้ยังไม่ได้กดเสร็จ (เลยกำหนด + ภายใน N วันข้างหน้า) */
function hr_open_tasks(string $userId, int $days = 7): array
{
    return all('SELECT t.*, ' . hr_task_my_cols() . ' FROM hr_tasks t
                WHERE ((t.user_id = ? AND t.owner_done_at IS NULL) OR EXISTS (SELECT 1 FROM hr_task_members m WHERE m.task_id = t.id AND m.user_id = ? AND m.done_at IS NULL))
                  AND t.due_date <= ? ORDER BY t.due_date, t.id', [$userId, $userId, $userId, $userId, $userId, $userId, add_days(today(), $days)]);
}

/** ป้ายสถานะของแถวงาน [ข้อความ, สี] — มี my_* = มุมมองของคนในงาน · ไม่มี = สถานะรวม */
function hr_task_badge(array $t, bool $personal): array
{
    if ($personal && array_key_exists('my_ack_at', $t)) {
        if ($t['my_done_at']) {
            return $t['status'] === 'done' ? ['เสร็จแล้ว', 'green'] : ['เสร็จแล้ว · รออีก ' . max(1, (int) $t['people_n'] - (int) $t['done_n']) . ' คน', 'green'];
        }
        if ($t['due_date'] < today()) return ['เลยกำหนด', 'red'];
        return $t['my_ack_at'] ? ['กำลังทำ', 'blue'] : ['รอบันทึกงาน', 'amber'];
    }
    if ($t['status'] !== 'done' && $t['due_date'] < today()) return ['เลยกำหนด', 'red'];
    [$l, $c] = TASK_STATUS[$t['status']] ?? TASK_STATUS['todo'];
    return [$l, $c];
}

// ---------------------------------------------------------------- ปฏิทิน

/** เหตุการณ์ในเดือน: งาน (วันส่ง) · การลา (ทุกวันในช่วง) · นัดตรวจเครื่อง (ช่าง) [Y-m-d => [[type, label, link, badge], …]] */
function hr_calendar(?string $userId, string $month): array
{
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $ev = [];
    // วันหยุดบริษัท: ขึ้นในปฏิทินของทุกคน
    foreach (hr_holidays_between($from, $to) as $date => $name) {
        $ev[$date][] = ['holiday', $name, url('hr.holidays', ['year' => substr($date, 0, 4)]), 'holiday'];
    }
    foreach (hr_tasks($userId, $from, $to) as $t) {
        // ปฏิทินของคนในงาน: สถานะของคนนั้นเอง (ยังไม่กด "บันทึกงาน" = ack) · ปฏิทินทุกคน: สถานะรวม
        $myDone = $userId !== null ? $t['my_done_at'] !== null : $t['status'] === 'done';
        $cls = $myDone ? 'done' : ($t['due_date'] < today() ? 'late' : ($userId !== null && $t['my_ack_at'] === null ? 'ack' : 'task'));
        $ev[$t['due_date']][] = ['task', ($userId === null ? $t['name'] . ': ' : ($t['user_id'] !== $userId ? '(ร่วม) ' : '')) . $t['title'], url('hr.tasks', ['id' => $t['id'], 'user' => $userId === null ? $t['user_id'] : null]), $cls];
    }
    $lp = [$to, $from];
    $lw = '';
    if ($userId !== null) { $lw = ' AND l.user_id = ?'; $lp[] = $userId; }
    foreach (all("SELECT l.*, u.name FROM hr_leaves l JOIN users u ON u.id = l.user_id WHERE l.status IN ('pending', 'approved') AND l.start_date <= ? AND l.end_date >= ?" . $lw, $lp) as $l) {
        for ($t = max(strtotime($l['start_date']), strtotime($from)); $t <= min(strtotime($l['end_date']), strtotime($to)); $t = strtotime('+1 day', $t)) {
            $ev[date('Y-m-d', $t)][] = ['leave', ($userId === null ? $l['name'] . ': ' : '') . $l['type'] . ($l['status'] === 'pending' ? ' (รออนุมัติ)' : ''), url('hr.leave', ['user' => $userId === null ? $l['user_id'] : null]), $l['status'] === 'pending' ? 'pending' : 'leave'];
        }
    }
    $ip = [$from, $to];
    $iw = '';
    if ($userId !== null) { $iw = ' AND i.engineer_id = ?'; $ip[] = $userId; }
    foreach (all("SELECT i.id, i.code, i.clinic, i.visit_date, u.name FROM sure_inspections i LEFT JOIN users u ON u.id = i.engineer_id
                  WHERE i.visit_date BETWEEN ? AND ? AND i.cancelled_at IS NULL AND i.engineer_id IS NOT NULL" . $iw, $ip) as $i) {
        $ev[$i['visit_date']][] = ['visit', ($userId === null ? $i['name'] . ': ' : '') . 'ตรวจเครื่อง ' . $i['code'] . ' ' . $i['clinic'], url('inspect.view', ['id' => $i['id']]), 'visit'];
    }
    // 2.12: นัด MA ของเครื่องที่รับผิดชอบ (ปฏิทินทุกคน: ทุกเครื่องที่มีผู้รับผิดชอบ)
    $maRows = ($userId === null || is_gm() || sure_has_role('ma', $userId)) ? ma_between($userId, $from, $to) : []; // 2.15: เฉพาะผู้ดูแลนัด MA
    foreach ($maRows as $m) {
        if ($userId === null && !$m['owner_id'] && !(int) $m['member_n']) continue;
        $who = $userId === null ? ($m['owner_name'] ?: 'ผู้รับผิดชอบร่วม') . ((int) $m['member_n'] ? ' +' . (int) $m['member_n'] : '') . ': ' : ($m['owner_id'] !== $userId ? '(ร่วม) ' : '');
        $ev[$m['done_date'] ?: $m['plan_date']][] = ['ma', $who . 'MA ' . $m['dev'] . ' ครั้งที่ ' . $m['seq'] . '/' . $m['visits'] . ($m['done_date'] ? ' ✓' : ((int) $m['confirmed'] === 1 ? '' : ' (ประมาณ)')), url('ma', ['dev' => $m['dev']]), $m['done_date'] ? 'done' : 'ma'];
    }
    ksort($ev);
    return $ev;
}

// ---------------------------------------------------------------- วันหยุดบริษัท (2.8)
// GM แต่งตั้งพนักงานเป็นผู้ดูแลวันหยุด → ผู้ดูแล (และ GM) เพิ่ม/แก้/ลบวันหยุดได้ · ทุกคนเห็นในปฏิทิน · แจ้งเตือนทุกคน 1 วันก่อนหยุด

/** [Y-m-d => ชื่อวันหยุด] ในช่วงวันที่ */
function hr_holidays_between(string $from, string $to): array
{
    $out = [];
    try {
        foreach (all('SELECT holiday_date, name FROM hr_holidays WHERE holiday_date BETWEEN ? AND ? ORDER BY holiday_date', [$from, $to]) as $r) $out[$r['holiday_date']] = $r['name'];
    } catch (PDOException $e) {
        // ก่อนอัปเกรดฐานข้อมูลรุ่น 10 ยังไม่มีตาราง
    }
    return $out;
}

function hr_holidays_year(int $year): array
{
    return all('SELECT h.*, u.name AS by_name FROM hr_holidays h LEFT JOIN users u ON u.id = COALESCE(h.updated_by, h.created_by)
                WHERE h.holiday_date BETWEEN ? AND ? ORDER BY h.holiday_date', [$year . '-01-01', $year . '-12-31']);
}

/** ผู้ดูแลวันหยุด [user_id => ชื่อ] */
function hr_holiday_admins(): array
{
    $out = [];
    foreach (all('SELECT a.user_id, u.name FROM hr_holiday_admins a JOIN users u ON u.id = a.user_id WHERE u.active = 1 ORDER BY u.name') as $r) $out[$r['user_id']] = $r['name'];
    return $out;
}

/** เพิ่ม/แก้/ลบวันหยุดได้: GM หรือผู้ดูแลวันหยุดที่ GM แต่งตั้ง */
function can_manage_holidays(): bool
{
    if (is_gm()) return true;
    $uid = current_user_id();
    return $uid !== null && (bool) val('SELECT 1 FROM hr_holiday_admins a JOIN users u ON u.id = a.user_id WHERE a.user_id = ? AND u.active = 1', [$uid]);
}

function require_holiday_admin(): void
{
    if (!can_manage_holidays()) throw new ForbiddenError('ตั้งค่าวันหยุดได้เฉพาะ GM หรือผู้ดูแลวันหยุดที่ GM แต่งตั้ง');
}

/** GM ตั้งรายชื่อผู้ดูแลวันหยุด (เลือกได้ทุกคนที่ใช้งานอยู่) */
function hr_holiday_admins_set(array $ids): void
{
    require_gm();
    $valid = hr_member_options();
    $want = [];
    foreach ($ids as $uid) {
        $uid = (string) $uid;
        if ($uid === '') continue;
        if (!isset($valid[$uid])) throw new AppError('เลือกผู้ดูแลจากรายชื่อพนักงานเท่านั้น');
        $want[$uid] = true;
    }
    if (count($want) > 20) throw new AppError('ผู้ดูแลวันหยุดได้ไม่เกิน 20 คน');
    tx(function () use ($want) {
        $have = array_column(all('SELECT user_id FROM hr_holiday_admins'), 'user_id', 'user_id');
        foreach (array_diff_key($have, $want) as $uid => $_) q('DELETE FROM hr_holiday_admins WHERE user_id = ?', [$uid]);
        foreach (array_keys(array_diff_key($want, $have)) as $uid) {
            q('INSERT INTO hr_holiday_admins (user_id, created_at, created_by) VALUES (?, ?, ?)', [$uid, now6(), current_user_id()]);
            if ($uid !== current_user_id()) notify((string) $uid, 'holiday', 'คุณเป็นผู้ดูแลวันหยุดบริษัทแล้ว', 'เพิ่ม/แก้วันหยุดได้ที่ งาน & ปฏิทิน → วันหยุดบริษัท', ['hr.holidays', []]);
        }
    });
}

/**
 * เพิ่มวันหยุด (ช่วงวันที่ได้ เช่น สงกรานต์ 13–15) หรือแก้วันหยุด 1 วัน ($id) · คืนจำนวนวันที่บันทึก
 * วันที่มีวันหยุดอยู่แล้ว: เพิ่มใหม่ = เปลี่ยนชื่อเป็นชื่อใหม่
 */
function hr_holiday_save(?int $id, array $d): int
{
    require_holiday_admin();
    $name = v_maxlen(s($d['name'] ?? null), 190, 'ชื่อวันหยุด');
    if ($name === null) throw new AppError('กรุณากรอกชื่อวันหยุด');
    $from = v_date($d['holiday_date'] ?? null, 'วันที่', true);
    if ($id) {
        $h = one('SELECT * FROM hr_holidays WHERE id = ?', [$id]);
        if (!$h) throw new NotFoundError('ไม่พบวันหยุด');
        $other = val('SELECT id FROM hr_holidays WHERE holiday_date = ? AND id <> ?', [$from, $id]);
        if ($other) throw new AppError('วันที่ ' . d($from) . ' มีวันหยุดอยู่แล้ว');
        db_update('hr_holidays', 'id', $id, ['holiday_date' => $from, 'name' => $name]);
        return 1;
    }
    $to = v_date($d['end_date'] ?? null, 'ถึงวันที่') ?? $from;
    if ($to < $from) throw new AppError('วันที่สิ้นสุดต้องไม่ก่อนวันเริ่ม');
    if (days_between($from, $to) > 30) throw new AppError('เพิ่มได้ครั้งละไม่เกิน 31 วัน');
    return tx(function () use ($from, $to, $name) {
        $n = 0;
        for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime('+1 day', $t)) {
            $date = date('Y-m-d', $t);
            $hid = val('SELECT id FROM hr_holidays WHERE holiday_date = ? FOR UPDATE', [$date]);
            if ($hid) db_update('hr_holidays', 'id', (int) $hid, ['name' => $name]);
            else db_insert('hr_holidays', ['holiday_date' => $date, 'name' => $name]);
            $n++;
        }
        return $n;
    });
}

function hr_holiday_delete(int $id): array
{
    require_holiday_admin();
    $h = one('SELECT * FROM hr_holidays WHERE id = ?', [$id]);
    if (!$h) throw new NotFoundError('ไม่พบวันหยุด');
    q('DELETE FROM hr_holidays WHERE id = ?', [$id]);
    return $h;
}

// ---------------------------------------------------------------- Dashboard + Goal / KPI

/** ช่วงวันที่ของรอบ: 2026 = ทั้งปี · 2026-12 = รายเดือน */
function hr_period_range(string $period): array
{
    if (preg_match('/^\d{4}$/', $period)) return [$period . '-01-01', $period . '-12-31'];
    if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) return [$period . '-01', date('Y-m-t', strtotime($period . '-01'))];
    throw new AppError('รอบไม่ถูกต้อง (ใช้ ปปปป หรือ ปปปป-ดด)');
}

function hr_period_label(string $period): string
{
    $m = ['', 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    if (preg_match('/^(\d{4})-(\d{2})$/', $period, $x)) return $m[(int) $x[2]] . ' ' . $x[1];
    return 'ทั้งปี ' . $period;
}

/** ตัวชี้วัดที่ดึงจากระบบอัตโนมัติ [key => [ชื่อ, หน่วย]] — 'manual' = กรอกผลเอง */
function hr_metric_defs(): array
{
    return [
        'tasks_done' => ['งานที่ทำเสร็จ', 'งาน'],
        'tasks_ontime_pct' => ['งานเสร็จตรงเวลา', '%'],
        'sales_count' => ['ปิดการขาย (ตามชื่อใน SURE)', 'รายการ'],
        'sales_amount' => ['ยอดขาย ก่อน VAT (ตามชื่อใน SURE)', 'บาท'],
        'services_done' => ['งานบริการที่ปิดงาน (ตามชื่อใน SURE)', 'งาน'],
        'inspections_done' => ['ตรวจเครื่องหน้างานเสร็จ (Inspect)', 'งาน'],
        'manual' => ['กรอกผลเอง', ''],
    ];
}

/** ตัวเลขของพนักงาน 1 คนในช่วงวันที่ */
function hr_metrics(string $userId, string $from, string $to): array
{
    $today = today();
    // 2.8: นับตามที่คนนั้นกด "เสร็จแล้ว" เอง (งานร่วม: แต่ละคนนับส่วนของตัวเอง)
    $t = one("SELECT COUNT(*) AS total,
                     SUM(x.my_done IS NOT NULL) AS done,
                     SUM(x.my_done IS NOT NULL AND DATE(x.my_done) <= x.due_date) AS ontime,
                     SUM(x.my_done IS NULL AND x.due_date < ?) AS overdue
              FROM (SELECT t.due_date, t.owner_done_at AS my_done FROM hr_tasks t WHERE t.user_id = ? AND t.due_date BETWEEN ? AND ?
                    UNION ALL
                    SELECT t.due_date, m.done_at FROM hr_task_members m JOIN hr_tasks t ON t.id = m.task_id WHERE m.user_id = ? AND t.due_date BETWEEN ? AND ?) x",
        [$today, $userId, $from, $to, $userId, $from, $to]);
    $done = (int) $t['done'];
    $m = [
        'tasks_total' => (int) $t['total'], 'tasks_done' => $done, 'tasks_ontime' => (int) $t['ontime'], 'tasks_overdue' => (int) $t['overdue'],
        'tasks_ontime_pct' => $done ? round((int) $t['ontime'] * 100 / $done, 1) : null,
        'leave' => hr_leave_days($userId, $from, $to),
        // 2.7: นับเมื่อกด "ส่งไปทำ Cost sheet" (ขั้น 4 ครบ) — นับให้ช่าง Sales Co และคนที่กดส่งของงานนั้น
        'inspections_done' => (int) val('SELECT COUNT(*) FROM sure_inspections WHERE (engineer_id = ? OR salesco_id = ? OR sent_by = ?) AND sent_at >= ? AND sent_at < DATE_ADD(?, INTERVAL 1 DAY) AND cancelled_at IS NULL',
            [$userId, $userId, $userId, $from, $to]),
        'staff_name' => hr_profile($userId)['staff_name'],
        'sales_count' => null, 'sales_amount' => null, 'services_done' => null,
    ];
    $m['leave_total'] = array_sum($m['leave']);
    if ($m['staff_name']) {
        $s = one('SELECT COUNT(*) AS n, SUM(price) AS amt FROM sure_sales WHERE sales = ? AND status <> ? AND date BETWEEN ? AND ?', [$m['staff_name'], SURE_CANCELLED, $from, $to]);
        $m['sales_count'] = (int) $s['n'];
        $m['sales_amount'] = (float) ($s['amt'] ?? 0);
        $m['services_done'] = (int) val('SELECT COUNT(*) FROM sure_services WHERE eng = ? AND jstatus = ? AND close_date BETWEEN ? AND ?', [$m['staff_name'], SURE_JOB_CLOSED, $from, $to]);
    }
    return $m;
}

function hr_goals(string $userId, string $period): array
{
    return all('SELECT * FROM hr_goals WHERE user_id = ? AND period = ? ORDER BY id', [$userId, $period]);
}

/** ผลจริงของ goal: ตัวชี้วัดจากระบบ หรือค่าที่กรอกเอง */
function hr_goal_actual(array $g, array $metrics): ?float
{
    if ($g['metric'] === 'manual') return $g['actual_manual'] === null ? null : (float) $g['actual_manual'];
    $v = $metrics[$g['metric']] ?? null;
    if ($v === null && $g['actual_manual'] !== null) return (float) $g['actual_manual'];
    return $v === null ? null : (float) $v;
}

function hr_goal_save(?int $id, array $d): void
{
    require_gm();
    $uid = s($d['user_id'] ?? null);
    if (!$uid || !val('SELECT id FROM users WHERE id = ?', [$uid])) throw new AppError('ไม่พบพนักงาน');
    hr_require_staff($uid);
    $period = s($d['period'] ?? null) ?? date('Y');
    hr_period_range($period);
    $title = v_maxlen(s($d['title'] ?? null), 190, 'ชื่อเป้าหมาย');
    if ($title === null) throw new AppError('กรุณากรอกชื่อเป้าหมาย');
    $metric = v_in($d['metric'] ?? null, array_keys(hr_metric_defs()), 'ตัวชี้วัด');
    $target = v_money($d['target'] ?? null, 'เป้าหมาย', true);
    $data = ['user_id' => $uid, 'period' => $period, 'title' => $title, 'metric' => $metric, 'target' => $target,
        'actual_manual' => v_money($d['actual_manual'] ?? null, 'ผลที่กรอกเอง'), 'unit' => v_maxlen(s($d['unit'] ?? null), 30, 'หน่วย') ?? (hr_metric_defs()[$metric][1] ?: null)];
    if ($id) {
        if (!val('SELECT id FROM hr_goals WHERE id = ?', [$id])) throw new NotFoundError('ไม่พบเป้าหมาย');
        db_update('hr_goals', 'id', $id, $data);
    } else {
        db_insert('hr_goals', $data);
        if ($uid !== current_user_id()) notify($uid, 'goal', 'เป้าหมายใหม่: ' . $title, hr_period_label($period) . ' · เป้า ' . rtrim(rtrim(number_format((float) $target, 2), '0'), '.') . ' ' . ($data['unit'] ?? ''), ['hr', ['period' => $period]]);
    }
}

function hr_goal_delete(int $id): void
{
    require_gm();
    q('DELETE FROM hr_goals WHERE id = ?', [$id]);
}

function fmt_num($v, int $dec = 0): string
{
    if ($v === null) return '—';
    return number_format((float) $v, $dec);
}

/** ส่วนย่อยของหน้า HR (app/views/hr/_*.php) */
function partial_hr(string $name, array $vars = []): void
{
    echo render_to_string('hr/' . $name, $vars);
}
