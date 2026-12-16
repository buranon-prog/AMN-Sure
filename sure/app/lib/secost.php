<?php
// Cost sheet — Service Engineer (2.10)
// งาน Inspect ที่ส่งไปทำ Cost sheet แล้ว → Service Engineer กรอกรายการอุปกรณ์ / อะไหล่ / งานปรับสภาพ (ชื่อ · Part No. · จำนวน · สถานะ)
// และข้อมูลเบื้องต้น โดยไม่มีช่องราคา → กดส่ง → Manager ใส่ราคาประเมิน / ราคาจริง อนุมัติ และเซ็นตามเดิม
// - รายการของ SE เก็บในตาราง sure_se_items (ไม่มีคอลัมน์ราคา) — Manager เริ่ม Cost sheet แล้วระบบคัดลอกไปให้ใส่ราคา (cost_start)
// - SE ไม่เห็นราคา / หน้า Cost sheet ของ Manager / PDF (ไฟล์นี้ไม่อ่านตาราง Cost sheet เลย)
// - กรอกได้: คนที่ GM เลือกเป็นผู้กรอก Cost sheet (Service Engineer) (2.11 — แยกจากตำแหน่งงาน Inspect) · ผู้รับผิดชอบ Cost sheet / GM กรอกแทนได้
// - แก้ได้จนกว่าจะกดส่ง · หลังส่ง Manager แก้รายการในหน้า Cost sheet เอง

/**
 * ผู้กรอก Cost sheet (Service Engineer) (2.11) — GM เลือกเฉพาะงานนี้ แยกจากตำแหน่งผู้รับผิดชอบงาน Inspect [user_id => ชื่อ]
 */
function se_members(): array
{
    $out = [];
    try {
        foreach (all('SELECT m.user_id, u.name FROM sure_se_members m JOIN users u ON u.id = m.user_id WHERE u.active = 1 ORDER BY u.name') as $r) $out[$r['user_id']] = $r['name'];
    } catch (PDOException $e) {
        // ก่อนอัปเกรดฐานข้อมูลรุ่น 13
    }
    return $out;
}

/** กรอกขั้น Service Engineer ได้: คนที่ GM เลือก · ผู้รับผิดชอบ Cost sheet และ GM กรอกแทนได้ */
function can_se_cost(): bool
{
    $u = current_user();
    return $u !== null && (isset(se_members()[$u['id']]) || can_cost());
}

/** GM เลือกผู้กรอก Cost sheet (Service Engineer) — เลือกได้ทุกคนที่ใช้งานอยู่ · คนที่เพิ่มใหม่ได้รับแจ้ง */
function se_members_set(array $ids): void
{
    require_gm();
    $valid = hr_member_options();
    $want = [];
    foreach ($ids as $uid) {
        $uid = (string) $uid;
        if ($uid === '') continue;
        if (!isset($valid[$uid])) throw new AppError('เลือกผู้กรอกจากรายชื่อพนักงานเท่านั้น');
        $want[$uid] = true;
    }
    if (count($want) > 30) throw new AppError('ผู้กรอกได้ไม่เกิน 30 คน');
    $added = tx(function () use ($want) {
        $have = array_column(all('SELECT user_id FROM sure_se_members'), 'user_id', 'user_id');
        foreach (array_diff_key($have, $want) as $uid => $_) q('DELETE FROM sure_se_members WHERE user_id = ?', [$uid]);
        $added = array_keys(array_diff_key($want, $have));
        foreach ($added as $uid) q('INSERT INTO sure_se_members (user_id, created_at, created_by) VALUES (?, ?, ?)', [$uid, now6(), current_user_id()]);
        return $added;
    });
    foreach ($added as $uid) {
        if ((string) $uid !== current_user_id()) notify((string) $uid, 'cost', 'คุณเป็นผู้กรอก Cost sheet (Service Engineer) แล้ว', 'กรอกรายการอุปกรณ์ / Part No. / ข้อมูลเบื้องต้น (ไม่มีราคา) ที่ เครื่องมือสอง › Cost sheet (Service Engineer)', ['secost', []]);
    }
}

function require_se_cost(): void
{
    if (!can_se_cost()) throw new ForbiddenError('หน้านี้สำหรับผู้กรอก Cost sheet (Service Engineer) ที่ GM เลือก · ผู้รับผิดชอบ Cost sheet และ GM');
}

/** คอลัมน์ของรายการที่ SE กรอก — ไม่มีราคา */
const SE_ITEM_COLS = 'id, section, sort, name, spec, qty, flag, contractor';

/** รายการที่ SE กรอกของงาน แยกตามหมวด (ไม่มีราคา) */
function se_items(int $id): array
{
    $out = ['acc' => [], 'part' => [], 'refurb' => []];
    foreach (all('SELECT ' . SE_ITEM_COLS . ' FROM sure_se_items WHERE inspection_id = ? ORDER BY section, sort, id', [$id]) as $r) {
        if (isset($out[$r['section']])) $out[$r['section']][] = $r;
    }
    return $out;
}

/** งานที่ส่งไปทำ Cost sheet แล้ว (ไม่ยกเลิก) */
function se_require(int $id): array
{
    require_se_cost();
    $i = insp_require($id);
    if (empty($i['sent_at'])) throw new AppError('งานนี้ยังไม่ได้ส่งไปทำ Cost sheet — ผู้รับผิดชอบต้องกรอกขั้น 4 ครบแล้วกดส่งก่อน');
    if ($i['status'] === 'cancelled') throw new AppError('งานนี้ยกเลิกแล้ว');
    return $i;
}

/** ยังแก้ได้ (ยังไม่กดส่ง และ Manager ยังไม่เริ่ม Cost sheet) */
function se_can_edit(array $i): bool
{
    return can_se_cost() && $i['status'] === 'se' && empty($i['se_submitted_at']);
}

/** รายการงานของหน้า SE: todo = รอกรอก · done = ส่งแล้ว (ล่าสุด 200 งาน) */
function se_list(string $tab): array
{
    require_se_cost();
    $cols = 'i.id, i.code, i.clinic, i.device_name, i.brand, i.model, i.serial, i.status, i.sent_at, i.se_submitted_at, sb.name AS se_by_name,
             (SELECT COUNT(*) FROM sure_se_items it WHERE it.inspection_id = i.id) AS items_n';
    $from = 'FROM sure_inspections i LEFT JOIN users sb ON sb.id = i.se_submitted_by';
    if ($tab === 'done') {
        return all("SELECT $cols $from WHERE i.se_submitted_at IS NOT NULL AND i.cancelled_at IS NULL ORDER BY i.se_submitted_at DESC LIMIT 200");
    }
    return all("SELECT $cols $from WHERE i.status = 'se' ORDER BY i.sent_at, i.id");
}

function se_todo_count(): int
{
    return (int) val("SELECT COUNT(*) FROM sure_inspections WHERE status = 'se'");
}

/** แถวรายการเริ่มต้นของหมวดปรับสภาพ (ยังไม่บันทึก — แสดงในฟอร์มให้ติ๊ก/ลบได้) */
function se_default_refurb(): array
{
    $out = [];
    foreach (cost_refurb_defaults() as [$name, $spec]) $out[] = ['id' => null, 'name' => $name, 'spec' => $spec, 'qty' => null, 'flag' => 'รอดำเนินการ', 'contractor' => null];
    return $out;
}

/**
 * บันทึกรายการ (ยังไม่ส่ง) — $post['items'][หมวด][] = [name, spec, qty, flag, contractor] · แถวที่ไม่มีชื่อ = ไม่บันทึก
 * ยังไม่มีราคาในขั้นนี้ จึงบันทึกใหม่ทั้งชุด
 */
function se_save(int $id, array $post): void
{
    $i = se_require($id);
    if (!se_can_edit($i)) throw new AppError('ส่งรายการไปแล้ว — แก้ไม่ได้ (Manager แก้รายการได้ในหน้า Cost sheet)');
    $rows = [];
    foreach (cost_sections() as $sec => $def) {
        $sort = 0;
        foreach ((array) ($post['items'][$sec] ?? []) as $row) {
            if (!is_array($row)) continue;
            $name = v_maxlen(s($row['name'] ?? null), 255, $def['name']);
            if ($name === null) continue;
            $sort++;
            $rows[] = [
                'inspection_id' => $id, 'section' => $sec, 'sort' => $sort, 'name' => $name,
                'spec' => v_maxlen(s($row['spec'] ?? null), 255, $def['spec']),
                'qty' => $def['qty'] ? cost_qty($row['qty'] ?? null) : null,
                'flag' => v_in($row['flag'] ?? null, $def['flags'], $def['flag'] . ' (' . $name . ')', false),
                'contractor' => $def['contractor'] ? v_maxlen(s($row['contractor'] ?? null), 190, 'ผู้รับผิดชอบ/ผู้รับจ้าง') : null,
            ];
            if ($sort > 100) throw new AppError($def['name'] . ' ได้ไม่เกิน 100 รายการ');
        }
    }
    $note = v_maxlen(s($post['se_note'] ?? null), 5000, 'ข้อมูลเบื้องต้น');
    tx(function () use ($id, $rows, $note) {
        $lock = db_lock('sure_inspections', 'id', $id);
        if (!$lock || !empty($lock['se_submitted_at']) || cost_find($id)) throw new AppError('ส่งรายการไปแล้ว — แก้ไม่ได้');
        q('DELETE FROM sure_se_items WHERE inspection_id = ?', [$id]);
        foreach ($rows as $r) db_insert('sure_se_items', $r);
        db_update('sure_inspections', 'id', $id, ['se_note' => $note]);
    });
}

/** ส่งรายการให้ผู้รับผิดชอบ Cost sheet ใส่ราคา (แจ้งผู้รับผิดชอบ Cost sheet + GM) */
function se_submit(int $id): void
{
    $i = se_require($id);
    if (!se_can_edit($i)) throw new AppError('ส่งรายการไปแล้ว');
    tx(function () use ($id) {
        $lock = db_lock('sure_inspections', 'id', $id);
        if (!$lock || !empty($lock['se_submitted_at'])) throw new AppError('ส่งรายการไปแล้ว');
        db_update('sure_inspections', 'id', $id, ['se_submitted_at' => now(), 'se_submitted_by' => current_user_id()]);
        cost_log($id, 'se_submit');
        insp_refresh_status($id);
    });
    $n = (int) val('SELECT COUNT(*) FROM sure_se_items WHERE inspection_id = ?', [$id]);
    notify_cost_people('พร้อมทำ Cost sheet: ' . $i['code'], $i['clinic'] . ' — Service Engineer ' . user_name(current_user_id()) . ' กรอกรายการแล้ว ' . $n . ' รายการ · ใส่ราคาประเมิน / ราคาจริง', ['cost.edit', ['id' => $id]]);
}

/** Manager เริ่ม Cost sheet (เรียกใน transaction ของ cost_start): คัดลอกรายการของ SE เป็นรายการตั้งต้น (ราคาว่าง) คืนจำนวนแถว */
function se_copy_to_cost(int $id): int
{
    $n = 0;
    foreach (all('SELECT ' . SE_ITEM_COLS . ' FROM sure_se_items WHERE inspection_id = ? ORDER BY section, sort, id', [$id]) as $r) {
        db_insert('sure_cost_items', ['inspection_id' => $id, 'section' => $r['section'], 'sort' => $r['sort'], 'name' => $r['name'], 'spec' => $r['spec'],
            'qty' => $r['qty'], 'flag' => $r['flag'], 'contractor' => $r['contractor']]);
        $n++;
    }
    return $n;
}
