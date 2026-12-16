<?php
// ความต้องการของลูกค้า (2.9) — เครื่องมือสอง
// Sales (ของ AMN) เก็บความต้องการจากลูกค้า: อยากได้เครื่องอะไร งบเท่าไร เงื่อนไข → ให้บริษัทช่วยหาเครื่องมือสอง
// - ผู้บันทึก: คนที่ GM แต่งตั้ง (ตั้งค่าเครื่องมือสอง) และ GM — เพิ่ม / แก้ / ลบ
// - ทุกคนที่เข้าสู่ระบบเห็นรายการ (ลบไม่ได้)

/** ผู้บันทึกความต้องการลูกค้า [user_id => ชื่อ] (เฉพาะบัญชีที่ใช้งานอยู่) */
function demand_admins(): array
{
    $out = [];
    foreach (all('SELECT a.user_id, u.name FROM sure_demand_admins a JOIN users u ON u.id = a.user_id WHERE u.active = 1 ORDER BY u.name') as $r) $out[$r['user_id']] = $r['name'];
    return $out;
}

/** เพิ่ม / แก้ / ลบความต้องการลูกค้าได้: GM หรือผู้บันทึกที่ GM แต่งตั้ง */
function can_manage_demands(): bool
{
    if (is_gm()) return true;
    $uid = current_user_id();
    if ($uid === null) return false;
    try {
        return (bool) val('SELECT 1 FROM sure_demand_admins a JOIN users u ON u.id = a.user_id WHERE a.user_id = ? AND u.active = 1', [$uid]);
    } catch (PDOException $e) {
        return false; // ก่อนอัปเกรดฐานข้อมูลรุ่น 11
    }
}

function require_demand_admin(): void
{
    if (!can_manage_demands()) throw new ForbiddenError('บันทึก / แก้ / ลบความต้องการลูกค้าได้เฉพาะผู้ที่ GM แต่งตั้ง และ GM');
}

/** GM ตั้งรายชื่อผู้บันทึก (เลือกได้ทุกคนที่ใช้งานอยู่) · คนที่เพิ่มใหม่ได้รับแจ้ง */
function demand_admins_set(array $ids): void
{
    require_gm();
    $valid = hr_member_options();
    $want = [];
    foreach ($ids as $uid) {
        $uid = (string) $uid;
        if ($uid === '') continue;
        if (!isset($valid[$uid])) throw new AppError('เลือกผู้บันทึกจากรายชื่อพนักงานเท่านั้น');
        $want[$uid] = true;
    }
    if (count($want) > 30) throw new AppError('ผู้บันทึกได้ไม่เกิน 30 คน');
    $added = tx(function () use ($want) {
        $have = array_column(all('SELECT user_id FROM sure_demand_admins'), 'user_id', 'user_id');
        foreach (array_diff_key($have, $want) as $uid => $_) q('DELETE FROM sure_demand_admins WHERE user_id = ?', [$uid]);
        $added = array_keys(array_diff_key($want, $have));
        foreach ($added as $uid) q('INSERT INTO sure_demand_admins (user_id, created_at, created_by) VALUES (?, ?, ?)', [$uid, now6(), current_user_id()]);
        return $added;
    });
    foreach ($added as $uid) {
        if ((string) $uid !== current_user_id()) notify((string) $uid, 'inspect', 'คุณเป็นผู้บันทึกความต้องการลูกค้าแล้ว', 'เพิ่มได้ที่ เครื่องมือสอง › ความต้องการลูกค้า', ['demand', []]);
    }
}

/** รายการความต้องการ (ใหม่สุดก่อน) · $q ค้นจาก Sales / คลินิก / เครื่อง / เงื่อนไข */
function demand_list(string $q = ''): array
{
    $where = '';
    $p = [];
    $q = trim($q);
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where = 'WHERE d.sales_name LIKE ? OR d.clinic LIKE ? OR d.device LIKE ? OR d.conditions LIKE ?';
        $p = [$like, $like, $like, $like];
    }
    return all("SELECT d.*, c.name AS created_name, u.name AS updated_name FROM sure_demands d
                LEFT JOIN users c ON c.id = d.created_by LEFT JOIN users u ON u.id = d.updated_by
                $where ORDER BY d.created_at DESC, d.id DESC LIMIT 500", $p);
}

function demand_find(int $id): array
{
    $d = one('SELECT * FROM sure_demands WHERE id = ?', [$id]);
    if (!$d) throw new NotFoundError('ไม่พบรายการความต้องการนี้');
    return $d;
}

/** บันทึก (เพิ่มใหม่เมื่อ $id = null) คืน id */
function demand_save(?int $id, array $d): int
{
    require_demand_admin();
    $row = [
        'sales_name' => v_maxlen(s($d['sales_name'] ?? null), 120, 'ชื่อ Sales'),
        'clinic' => v_maxlen(s($d['clinic'] ?? null), 190, 'คลินิก / โรงพยาบาล'),
        'device' => v_maxlen(s($d['device'] ?? null), 190, 'เครื่องที่สนใจ'),
        'budget' => v_money($d['budget'] ?? null, 'งบประมาณ'),
        'conditions' => v_maxlen(s($d['conditions'] ?? null), 3000, 'เงื่อนไขเพิ่มเติม'),
    ];
    foreach (['sales_name' => 'ชื่อ Sales ที่รับผิดชอบ', 'clinic' => 'คลินิก / โรงพยาบาลที่สนใจ', 'device' => 'เครื่องที่สนใจ'] as $k => $label) {
        if ($row[$k] === null) throw new AppError('กรุณากรอก ' . $label);
    }
    if ($id) {
        demand_find($id);
        db_update('sure_demands', 'id', $id, $row);
        return $id;
    }
    $id = (int) db_insert('sure_demands', $row);
    // แจ้ง GM / Manager ว่ามีความต้องการใหม่ (ช่วยกันหาเครื่อง)
    notify_managers('inspect', 'ความต้องการลูกค้าใหม่: ' . $row['device'], $row['clinic'] . ' · Sales ' . $row['sales_name'] . ($row['budget'] !== null ? ' · งบ ' . money($row['budget']) . ' บาท' : ''), ['demand', []]);
    return $id;
}

function demand_delete(int $id): array
{
    require_demand_admin();
    $d = demand_find($id);
    q('DELETE FROM sure_demands WHERE id = ?', [$id]);
    return $d;
}
