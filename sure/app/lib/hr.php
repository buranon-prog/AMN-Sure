<?php
// HR: ข้อมูลพนักงาน ตำแหน่ง ประวัติ เอกสาร การลา งาน/ปฏิทิน Goal/KPI และ Dashboard
// สิทธิ์: GM เห็นและจัดการของทุกคน · คนอื่น (รวม Manager) เห็นเฉพาะของตัวเอง

const LEAVE_STATUS = ['pending' => ['รออนุมัติ', 'amber'], 'approved' => ['อนุมัติแล้ว', 'green'], 'rejected' => ['ไม่อนุมัติ', 'red'], 'cancelled' => ['ยกเลิก', 'gray']];
const TASK_STATUS = ['todo' => ['ยังไม่เริ่ม', 'gray'], 'doing' => ['กำลังทำ', 'blue'], 'done' => ['เสร็จแล้ว', 'green']];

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

/** พนักงานทั้งหมดที่ใช้งานอยู่ (GM ใช้เลือกคน) [id => ชื่อ] */
function hr_people(): array
{
    $out = [];
    foreach (all('SELECT id, name FROM users WHERE active = 1 ORDER BY name') as $r) $out[$r['id']] = $r['name'];
    return $out;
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

/** นับวันทำงาน จันทร์–ศุกร์ ระหว่างวันที่ (รวมหัวท้าย) */
function weekdays_between(string $from, string $to): int
{
    $n = 0;
    for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime('+1 day', $t)) {
        if ((int) date('N', $t) <= 5) $n++;
    }
    return $n;
}

function hr_leave_request(array $d): int
{
    $uid = (string) current_user_id();
    if (!$uid) throw new ForbiddenError('กรุณาเข้าสู่ระบบ');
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
    $where = ['1 = 1'];
    $p = [];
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

// ---------------------------------------------------------------- งาน (สั่งโดย GM หรือใส่เอง)

function hr_task_find(int $id): array
{
    $t = one('SELECT t.*, u.name, c.name AS creator_name FROM hr_tasks t JOIN users u ON u.id = t.user_id LEFT JOIN users c ON c.id = t.created_by WHERE t.id = ?', [$id]);
    if (!$t) throw new NotFoundError('ไม่พบงาน');
    hr_require_see($t['user_id']);
    return $t;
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
    if ($id) {
        $t = hr_task_find($id);
        if (!hr_task_can_edit($t)) throw new ForbiddenError('แก้ได้เฉพาะงานที่ตัวเองสร้าง หรือ GM');
        db_update('hr_tasks', 'id', $id, ['title' => $title, 'due_date' => $due, 'detail' => $detail, 'user_id' => $assignee]);
        if ($assignee !== $me && ($assignee !== $t['user_id'] || $due !== $t['due_date'])) {
            notify($assignee, 'task', ($assignee !== $t['user_id'] ? 'งานใหม่: ' : 'งานเปลี่ยนวันส่ง: ') . $title, 'ต้องเสร็จ ' . d($due), ['hr.tasks', ['id' => $id]]);
        }
        return $id;
    }
    $id = (int) db_insert('hr_tasks', ['user_id' => $assignee, 'title' => $title, 'due_date' => $due, 'detail' => $detail, 'status' => 'todo']);
    if ($assignee !== $me) notify($assignee, 'task', 'งานใหม่จาก ' . user_name($me) . ': ' . $title, 'ต้องเสร็จ ' . d($due), ['hr.tasks', ['id' => $id]]);
    return $id;
}

function hr_task_status(int $id, string $status): void
{
    $t = hr_task_find($id);
    if (!isset(TASK_STATUS[$status])) throw new AppError('สถานะงานไม่ถูกต้อง');
    db_update('hr_tasks', 'id', $id, ['status' => $status, 'done_at' => $status === 'done' ? ($t['done_at'] ?? now()) : null]);
    if ($status === 'done' && $t['created_by'] && $t['created_by'] !== current_user_id() && $t['created_by'] !== $t['user_id']) {
        notify($t['created_by'], 'task', 'งานเสร็จแล้ว: ' . $t['title'], user_name($t['user_id']), ['hr.tasks', ['id' => $id, 'user' => $t['user_id']]]);
    }
}

function hr_task_delete(int $id): void
{
    $t = hr_task_find($id);
    if (!hr_task_can_edit($t)) throw new ForbiddenError('ลบได้เฉพาะงานที่ตัวเองสร้าง หรือ GM');
    q('DELETE FROM hr_tasks WHERE id = ?', [$id]);
}

function hr_tasks(?string $userId, string $from, string $to): array
{
    $where = ['t.due_date BETWEEN ? AND ?'];
    $p = [$from, $to];
    if ($userId !== null) { $where[] = 't.user_id = ?'; $p[] = $userId; }
    return all('SELECT t.*, u.name, c.name AS creator_name FROM hr_tasks t JOIN users u ON u.id = t.user_id LEFT JOIN users c ON c.id = t.created_by
                WHERE ' . implode(' AND ', $where) . ' ORDER BY t.due_date, t.id', $p);
}

/** งานที่ยังไม่เสร็จ (เลยกำหนด + ภายใน N วันข้างหน้า) ของผู้ใช้ */
function hr_open_tasks(string $userId, int $days = 7): array
{
    return all("SELECT * FROM hr_tasks WHERE user_id = ? AND status <> 'done' AND due_date <= ? ORDER BY due_date, id", [$userId, add_days(today(), $days)]);
}

// ---------------------------------------------------------------- ปฏิทิน

/** เหตุการณ์ในเดือน: งาน (วันส่ง) · การลา (ทุกวันในช่วง) · นัดตรวจเครื่อง (ช่าง) [Y-m-d => [[type, label, link, badge], …]] */
function hr_calendar(?string $userId, string $month): array
{
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $ev = [];
    foreach (hr_tasks($userId, $from, $to) as $t) {
        $ev[$t['due_date']][] = ['task', ($userId === null ? $t['name'] . ': ' : '') . $t['title'], url('hr.tasks', ['id' => $t['id'], 'user' => $userId === null ? $t['user_id'] : null]), $t['status'] === 'done' ? 'done' : ($t['due_date'] < today() ? 'late' : 'task')];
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
    ksort($ev);
    return $ev;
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
    $t = one("SELECT COUNT(*) AS total,
                     SUM(status = 'done') AS done,
                     SUM(status = 'done' AND DATE(done_at) <= due_date) AS ontime,
                     SUM(status <> 'done' AND due_date < ?) AS overdue
              FROM hr_tasks WHERE user_id = ? AND due_date BETWEEN ? AND ?", [$today, $userId, $from, $to]);
    $done = (int) $t['done'];
    $m = [
        'tasks_total' => (int) $t['total'], 'tasks_done' => $done, 'tasks_ontime' => (int) $t['ontime'], 'tasks_overdue' => (int) $t['overdue'],
        'tasks_ontime_pct' => $done ? round((int) $t['ontime'] * 100 / $done, 1) : null,
        'leave' => hr_leave_days($userId, $from, $to),
        'inspections_done' => (int) val('SELECT COUNT(*) FROM sure_inspections WHERE engineer_id = ? AND drive_link IS NOT NULL AND onsite_date BETWEEN ? AND ?', [$userId, $from, $to]),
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
