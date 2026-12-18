<?php
// แผน MA ของเครื่อง (2.12)
// สัญญา MA (เริ่ม → MA ถึงวันที่) + MA ทั้งหมดกี่ครั้ง → ระบบประมาณวันเข้า MA แต่ละครั้งให้ (เว้นระยะเท่า ๆ กัน)
// ผู้รับผิดชอบได้แจ้งเตือนล่วงหน้า 7 วัน · คุยกับลูกค้าแล้ว: ยืนยันวัน / เลื่อนวันของครั้งนั้นได้ · เข้า MA แล้วกด "เสร็จแล้ว"
// - วางแผน / แก้แผน: คนที่แก้ข้อมูล SURE ได้ · ยืนยัน / เลื่อน / เสร็จ: คนที่แก้ SURE ได้ และผู้รับผิดชอบของเครื่องนั้น
// - เห็นแผน: คนที่ดูข้อมูล SURE ได้ (หน้าเครื่อง + หน้า "แผน MA") · ผู้รับผิดชอบเห็นในปฏิทินของตัวเองด้วย

const MA_REMIND_DAYS = 7;
const MA_MAX_VISITS = 24;

function ma_plan(string $dev): ?array
{
    try {
        $p = one('SELECT p.*, u.name AS owner_name FROM sure_ma_plans p LEFT JOIN users u ON u.id = p.owner_id WHERE p.dev = ?', [$dev]);
    } catch (PDOException $e) {
        return null; // ก่อนอัปเกรดฐานข้อมูลรุ่น 14
    }
    return $p ?: null;
}

function ma_visits(string $dev): array
{
    try {
        return all('SELECT * FROM sure_ma_visits WHERE dev = ? ORDER BY seq', [$dev]);
    } catch (PDOException $e) {
        return [];
    }
}

/** วันเข้า MA ที่ประมาณไว้ n ครั้ง เว้นระยะเท่า ๆ กันจากวันเริ่มถึงวันหมดสัญญา (ครั้งสุดท้าย = ใกล้วันหมด) */
function ma_estimate(string $from, string $to, int $n): array
{
    $span = max(1, days_between($from, $to));
    $out = [];
    for ($i = 1; $i <= $n; $i++) $out[] = add_days($from, (int) round($span * $i / $n));
    return $out;
}

/** ค่าเริ่มต้นของฟอร์มวางแผน: เริ่ม = วันเปิดงาน "ต่อสัญญา MA" ล่าสุด (ไม่มี = วันส่งมอบ) · ถึง = MA ถึงวันที่ของเครื่อง */
function ma_defaults(string $dev): array
{
    $ds = ds();
    $d = $ds['D'][$dev] ?? [];
    $from = null;
    foreach ($ds['V'] as $v) {
        if ($v['dev'] === $dev && $v['maend'] && ($from === null || $v['date'] > $from)) $from = $v['date'];
    }
    return ['from' => $from ?? ($d['delivdate'] ?? null), 'to' => $d['maend'] ?? null];
}

/** สถานะของครั้งนั้น [ข้อความ, สี] */
function ma_visit_state(array $v): array
{
    if ($v['done_date']) return ['เข้า MA แล้ว', 'green'];
    if ($v['plan_date'] < today()) return ['เลยกำหนด', 'red'];
    if ($v['plan_date'] <= add_days(today(), MA_REMIND_DAYS)) return [$v['confirmed'] ? 'ใกล้ถึง · ยืนยันแล้ว' : 'ใกล้ถึง · ยังไม่ยืนยัน', 'amber'];
    return [$v['confirmed'] ? 'ยืนยันวันแล้ว' : 'ประมาณการ', $v['confirmed'] ? 'blue' : 'gray'];
}

function ma_can_plan(): bool
{
    return can_edit_sure();
}

/** ยืนยัน / เลื่อน / เสร็จ: คนที่แก้ SURE ได้ หรือผู้รับผิดชอบของเครื่องนั้น */
function ma_can_visit(?array $plan): bool
{
    return can_edit_sure() || ($plan !== null && $plan['owner_id'] !== null && $plan['owner_id'] === current_user_id());
}

/** ชื่อเครื่องสำหรับข้อความแจ้งเตือน "SURE26001 Candela GentleMax · คลินิก…" */
function ma_dev_label(string $dev): string
{
    $d = ds()['D'][$dev] ?? null;
    if (!$d) return $dev;
    return $dev . ' ' . trim(($d['brand'] ?? '') . ' ' . ($d['model'] ?? '')) . ($d['buyername'] ? ' · ' . $d['buyername'] : '');
}

/** วางแผน / แก้แผน MA — ครั้งที่เข้าแล้ว / ยืนยันวันแล้ว คงวันเดิม · ครั้งอื่นประมาณวันใหม่ */
function ma_plan_save(string $dev, array $in): void
{
    if (!ma_can_plan()) throw new ForbiddenError('วางแผน MA ได้เฉพาะคนที่แก้ข้อมูล SURE ได้');
    if (!val('SELECT id FROM sure_devices WHERE id = ?', [$dev])) throw new NotFoundError('ไม่พบเครื่อง ' . $dev);
    $from = v_date($in['ma_from'] ?? null, 'เริ่มสัญญา MA', true);
    $to = v_date($in['ma_to'] ?? null, 'MA ถึงวันที่', true);
    if ($to <= $from) throw new AppError('MA ถึงวันที่ ต้องหลังวันเริ่มสัญญา');
    $n = v_int($in['visits'] ?? null, 'MA ทั้งหมด (ครั้ง)', true, 1, MA_MAX_VISITS);
    $owner = s($in['owner_id'] ?? null);
    if ($owner !== null && !isset(hr_member_options()[$owner])) throw new AppError('เลือกผู้รับผิดชอบจากรายชื่อพนักงานเท่านั้น');
    $note = v_maxlen(s($in['note'] ?? null), 255, 'หมายเหตุ');
    $before = ma_plan($dev);
    tx(function () use ($dev, $from, $to, $n, $owner, $note, $before) {
        $have = [];
        foreach (all('SELECT * FROM sure_ma_visits WHERE dev = ? FOR UPDATE', [$dev]) as $v) $have[(int) $v['seq']] = $v;
        foreach ($have as $seq => $v) {
            if ($seq > $n && $v['done_date']) throw new AppError('ครั้งที่ ' . $seq . ' เข้า MA แล้ว — ลดจำนวนครั้งให้น้อยกว่านี้ไม่ได้');
        }
        $row = ['ma_from' => $from, 'ma_to' => $to, 'visits' => $n, 'owner_id' => $owner, 'note' => $note];
        if ($before) db_update('sure_ma_plans', 'dev', $dev, $row);
        else db_insert('sure_ma_plans', $row + ['dev' => $dev]);
        foreach (ma_estimate($from, $to, $n) as $i => $date) {
            $seq = $i + 1;
            $v = $have[$seq] ?? null;
            if (!$v) {
                db_insert('sure_ma_visits', ['dev' => $dev, 'seq' => $seq, 'plan_date' => $date, 'est_date' => $date]);
            } elseif ($v['done_date'] || (int) $v['confirmed'] === 1) {
                db_update('sure_ma_visits', 'id', $v['id'], ['est_date' => $date]);
            } else {
                db_update('sure_ma_visits', 'id', $v['id'], ['plan_date' => $date, 'est_date' => $date]);
            }
        }
        q('DELETE FROM sure_ma_visits WHERE dev = ? AND seq > ?', [$dev, $n]);
    });
    if ($owner !== null && $owner !== current_user_id() && (!$before || $before['owner_id'] !== $owner)) {
        notify($owner, 'ma', 'คุณรับผิดชอบ MA: ' . ma_dev_label($dev), 'MA ' . $n . ' ครั้ง ' . d($from) . ' – ' . d($to) . ' · แจ้งเตือนก่อนถึงวันนัด ' . MA_REMIND_DAYS . ' วัน', ['ma', ['dev' => $dev]]);
    }
}

function ma_plan_delete(string $dev): void
{
    if (!ma_can_plan()) throw new ForbiddenError('ลบแผน MA ได้เฉพาะคนที่แก้ข้อมูล SURE ได้');
    if (!ma_plan($dev)) throw new NotFoundError('เครื่องนี้ยังไม่มีแผน MA');
    q('DELETE FROM sure_ma_plans WHERE dev = ?', [$dev]);
}

function ma_visit_find(int $id): array
{
    $v = one('SELECT * FROM sure_ma_visits WHERE id = ?', [$id]);
    if (!$v) throw new NotFoundError('ไม่พบนัด MA');
    $v['plan'] = ma_plan($v['dev']);
    return $v;
}

/** ยืนยันวัน / เลื่อนวันของครั้งนั้น (คุยกับลูกค้าแล้ว) */
function ma_visit_move(int $id, array $in): array
{
    $v = ma_visit_find($id);
    if (!ma_can_visit($v['plan'])) throw new ForbiddenError('เลื่อน / ยืนยันนัด MA ได้เฉพาะผู้รับผิดชอบ หรือคนที่แก้ข้อมูล SURE ได้');
    if ($v['done_date']) throw new AppError('ครั้งนี้เข้า MA แล้ว');
    $date = v_date($in['plan_date'] ?? null, 'วันนัด MA', true);
    $confirmed = ($in['confirmed'] ?? '') === '1';
    if ($date !== $v['plan_date'] && !$confirmed) throw new AppError('เลื่อนวันได้เมื่อยืนยันวันใหม่กับลูกค้าแล้ว — ติ๊ก "ยืนยันกับลูกค้าแล้ว"');
    $note = v_maxlen(s($in['note'] ?? null), 255, 'หมายเหตุ');
    $moved = $date !== $v['plan_date'];
    db_update('sure_ma_visits', 'id', $id, ['plan_date' => $date, 'confirmed' => $confirmed ? 1 : 0, 'moved' => (int) $v['moved'] + ($moved ? 1 : 0), 'note' => $note ?? $v['note']]);
    $owner = $v['plan']['owner_id'] ?? null;
    if ($owner && $owner !== current_user_id()) {
        notify($owner, 'ma', ($moved ? 'เลื่อนนัด MA: ' : 'ยืนยันนัด MA: ') . ma_dev_label($v['dev']), 'ครั้งที่ ' . $v['seq'] . ' · ' . ($moved ? d($v['plan_date']) . ' → ' : '') . d($date) . ' โดย ' . user_name(current_user_id()), ['ma', ['dev' => $v['dev']]]);
    }
    return ['moved' => $moved, 'date' => $date, 'seq' => (int) $v['seq']];
}

function ma_visit_done(int $id, array $in): void
{
    $v = ma_visit_find($id);
    if (!ma_can_visit($v['plan'])) throw new ForbiddenError('บันทึกเข้า MA ได้เฉพาะผู้รับผิดชอบ หรือคนที่แก้ข้อมูล SURE ได้');
    if ($v['done_date']) throw new AppError('ครั้งนี้บันทึกว่าเข้า MA แล้ว');
    $date = v_date($in['done_date'] ?? null, 'วันที่เข้า MA') ?? today();
    if ($date > today()) throw new AppError('วันที่เข้า MA ต้องไม่เกินวันนี้');
    db_update('sure_ma_visits', 'id', $id, ['done_date' => $date, 'note' => v_maxlen(s($in['note'] ?? null), 255, 'หมายเหตุ') ?? $v['note']]);
}

function ma_visit_undo(int $id): void
{
    $v = ma_visit_find($id);
    if (!ma_can_visit($v['plan'])) throw new ForbiddenError('แก้ได้เฉพาะผู้รับผิดชอบ หรือคนที่แก้ข้อมูล SURE ได้');
    db_update('sure_ma_visits', 'id', $id, ['done_date' => null]);
}

/**
 * นัด MA ที่ยังไม่เข้า (เลยกำหนด + ภายใน $days วัน) — $ownerId = ของผู้รับผิดชอบคนนั้น · null = ทุกเครื่อง
 * แถวมี dev, seq, plan_date, confirmed, owner_id, owner_name, visits
 */
function ma_upcoming(?string $ownerId, int $days = MA_REMIND_DAYS, bool $withOverdue = true): array
{
    $where = ['v.done_date IS NULL', 'v.plan_date <= ?'];
    $p = [add_days(today(), $days)];
    if (!$withOverdue) { $where[] = 'v.plan_date >= ?'; $p[] = today(); }
    if ($ownerId !== null) { $where[] = 'p.owner_id = ?'; $p[] = $ownerId; }
    try {
        return all('SELECT v.*, p.owner_id, p.visits, u.name AS owner_name FROM sure_ma_visits v JOIN sure_ma_plans p ON p.dev = v.dev LEFT JOIN users u ON u.id = p.owner_id
                    WHERE ' . implode(' AND ', $where) . ' ORDER BY v.plan_date, v.dev', $p);
    } catch (PDOException $e) {
        return [];
    }
}

/** นัด MA ในช่วงวันที่ (ปฏิทิน) — $ownerId = ผู้รับผิดชอบ · null = ทุกเครื่อง */
function ma_between(?string $ownerId, string $from, string $to): array
{
    $where = ['v.plan_date BETWEEN ? AND ?'];
    $p = [$from, $to];
    if ($ownerId !== null) { $where[] = 'p.owner_id = ?'; $p[] = $ownerId; }
    try {
        return all('SELECT v.*, p.owner_id, p.visits, u.name AS owner_name FROM sure_ma_visits v JOIN sure_ma_plans p ON p.dev = v.dev LEFT JOIN users u ON u.id = p.owner_id
                    WHERE ' . implode(' AND ', $where) . ' ORDER BY v.plan_date, v.dev', $p);
    } catch (PDOException $e) {
        return [];
    }
}

/** งานประจำวัน: แจ้งผู้รับผิดชอบเมื่อนัด MA เหลือ ≤ 7 วัน (ครั้งเดียวต่อวันนัด · เลื่อนวันแล้วแจ้งใหม่) — ไม่มีผู้รับผิดชอบ → แจ้ง Manager */
function ma_cron(string $today): int
{
    $n = 0;
    try {
        $rows = all('SELECT v.*, p.owner_id, p.visits FROM sure_ma_visits v JOIN sure_ma_plans p ON p.dev = v.dev
                     WHERE v.done_date IS NULL AND v.plan_date BETWEEN ? AND ?', [$today, add_days($today, MA_REMIND_DAYS)]);
    } catch (PDOException $e) {
        return 0;
    }
    foreach ($rows as $v) {
        $left = days_between($today, $v['plan_date']);
        $title = 'นัด MA ' . ($left === 0 ? 'วันนี้' : 'อีก ' . $left . ' วัน') . ': ' . ma_dev_label($v['dev']);
        $body = 'ครั้งที่ ' . $v['seq'] . '/' . $v['visits'] . ' · ' . d($v['plan_date']) . ((int) $v['confirmed'] === 1 ? ' (ยืนยันกับลูกค้าแล้ว)' : ' — ยังไม่ยืนยันวันกับลูกค้า: โทรยืนยันหรือเลื่อนวันในหน้าเครื่อง');
        $to = $v['owner_id'] ? [$v['owner_id']] : array_column(all('SELECT id FROM users WHERE role = ? AND active = 1', [ROLE_MANAGER]), 'id');
        foreach ($to as $uid) {
            if (notify((string) $uid, 'ma', $title, $body, ['ma', ['dev' => $v['dev']]], 'ma:' . $v['id'] . ':' . $v['plan_date'] . ':' . $uid)) $n++;
        }
    }
    return $n;
}

/** จำนวนเครื่องที่มีแผน MA แต่ยังไม่มีผู้รับผิดชอบ */
function ma_unowned_count(): int
{
    try {
        return (int) val('SELECT COUNT(*) FROM sure_ma_plans WHERE owner_id IS NULL');
    } catch (PDOException $e) {
        return 0;
    }
}

/** ผู้ใช้เป็นผู้รับผิดชอบ MA ของเครื่องใดอยู่ไหม (แสดงเมนู "นัด MA" ให้คนที่ไม่มีสิทธิ์ดู SURE) */
function ma_is_owner(?string $uid = null): bool
{
    static $cache = [];
    $uid = $uid ?? current_user_id();
    if ($uid === null) return false;
    if (!array_key_exists($uid, $cache)) {
        try {
            $cache[$uid] = (bool) val('SELECT 1 FROM sure_ma_plans WHERE owner_id = ? LIMIT 1', [$uid]);
        } catch (PDOException $e) {
            $cache[$uid] = false;
        }
    }
    return $cache[$uid];
}
