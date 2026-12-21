<?php
// เครื่องมือสอง: รับแจ้ง Inspect → ข้อมูลเครื่อง (Sales Co) → ตรวจหลังบ้าน + นัดวัน (Service Engineer) → ตรวจหน้างาน + ลิงก์ Drive
// → พร้อมทำ Cost sheet (Manager / GM) → ส่งอนุมัติ → อนุมัติราคา (Manager ผู้รับผิดชอบต้นทุน)
// รหัส: SURE-INS + ลำดับ 3 หลัก + / + ปี ค.ศ. เช่น SURE-INS001/2026 (เริ่มนับใหม่ทุกปี)

/** ช่องของขั้น 4 ที่ต้องกรอกครบก่อนส่งไปทำ Cost sheet [ช่อง => ชื่อ] */
const INSP_STEP4_FIELDS = ['onsite_date' => 'วันที่ตรวจหน้างาน', 'drive_link' => 'ลิงก์ Inspect หน้างาน (Google Drive)', 'onsite_condition' => 'สภาพ (ที่พบหน้างาน)', 'onsite_history' => 'ประวัติการซ่อม (ที่พบหน้างาน)'];

/** สถานะของเครื่องที่ตรวจเสร็จแล้ว (ตรวจหน้างาน + แนบลิงก์ครบ) — ขึ้นในแคตตาล็อกเครื่อง (ไม่รวมงานยกเลิก) */
const INSP_DONE_STATUSES = ['se', 'ready', 'costing', 'submitted', 'approved']; // ผู้รับผิดชอบกรอกครบ 4 ขั้นและส่งแล้ว (2.10: se = รอ Service Engineer กรอกรายการ)
/** สถานะสต็อกของเครื่องใน SURE ที่ไม่อยู่ในสต็อกแล้ว — ไม่ขึ้นในแคตตาล็อก (เครื่องที่มีการขายที่ไม่ยกเลิกก็ไม่ขึ้นเช่นกัน) */
const INSP_CATALOG_OUT_STOCK = ['คืนเจ้าของ (ฝากขาย)', 'ตัดจำหน่าย'];

/** รายละเอียดงาน Inspect (คลินิก เบอร์ สภาพ ประวัติซ่อม ลิงก์) เห็นเฉพาะผู้รับผิดชอบ / Manager — คนอื่นเห็นแค่แคตตาล็อกเครื่อง */
function insp_visible(array $i): bool
{
    return can_edit_inspect();
}

function insp_require_visible(int $id): array
{
    require_inspect_view();
    if (!can_edit_inspect()) throw new ForbiddenError('ดูได้เฉพาะแคตตาล็อกเครื่อง — รายละเอียดงาน Inspect เห็นเฉพาะผู้รับผิดชอบ');
    return insp_require($id);
}

/**
 * แคตตาล็อกเครื่องจากงาน Inspect (ทุกคนดูได้ รวม GM / Manager): เครื่องที่ตรวจเสร็จแล้วและยังอยู่ในสต็อก (ยังไม่ขาย / ไม่คืนเจ้าของ / ไม่ตัดจำหน่าย)
 * คืนเฉพาะข้อมูลเบื้องต้น + ราคาขายเบื้องต้น — ไม่มีคลินิก เบอร์ Serial สภาพ ประวัติซ่อม ลิงก์ หรือต้นทุน · ค้นหาได้เฉพาะช่องเหล่านี้
 * ราคาเบื้องต้น (รวม VAT) = ราคาขายที่อนุมัติใน Cost sheet (2.7.1: เป็นราคารวม VAT แล้ว) · ยังไม่อนุมัติ = null (รอราคา)
 * $f['price'] = '1' เฉพาะที่มีราคาแล้ว · '0' เฉพาะที่รอราคา
 */
function insp_catalog(array $f = []): array
{
    require_inspect_view();
    // ราคารวม VAT: ราคาที่อนุมัติใน Cost sheet (รวม VAT แล้ว) · ถ้าราคาตั้งขายใน SURE (ก่อน VAT) ถูกแก้ภายหลัง → ใช้ราคาตั้งขาย × (1 + VAT)
    $lp = fcol(tdef('D')['fields']['listprice'], 'listprice');
    $fx = sprintf('%.6F', 1 + vat_rate());
    $price = "(CASE WHEN c.status = 'approved' AND (d.`$lp` IS NULL OR ABS(d.`$lp` * $fx - c.approved_price) <= 1) THEN c.approved_price
                    WHEN d.`$lp` IS NOT NULL THEN ROUND(d.`$lp` * $fx, 2) END)";
    $p = array_merge(INSP_DONE_STATUSES, [SURE_CANCELLED], INSP_CATALOG_OUT_STOCK);
    $in = function (array $a) { return implode(', ', array_fill(0, count($a), '?')); };
    $where = 'i.status IN (' . $in(INSP_DONE_STATUSES) . ')
        AND NOT EXISTS (SELECT 1 FROM sure_sales s WHERE s.dev = i.device_id AND s.status <> ?)
        AND (d.stock IS NULL OR d.stock NOT IN (' . $in(INSP_CATALOG_OUT_STOCK) . '))';
    if (($q = s($f['q'] ?? null)) !== null) {
        $where .= ' AND (i.code LIKE ? OR i.device_name LIKE ? OR i.brand LIKE ? OR i.model LIKE ? OR i.year_made LIKE ?)';
        $like = '%' . $q . '%';
        array_push($p, $like, $like, $like, $like, $like);
    }
    if (($f['price'] ?? '') === '1') $where .= " AND $price IS NOT NULL";
    if (($f['price'] ?? '') === '0') $where .= " AND $price IS NULL";
    return all("SELECT i.id, i.code, i.device_name, i.brand, i.model, i.year_made, $price AS price FROM sure_inspections i
                LEFT JOIN sure_devices d ON d.id = i.device_id LEFT JOIN sure_cost_sheets c ON c.inspection_id = i.id
                WHERE " . $where . ' ORDER BY i.year DESC, i.seq DESC LIMIT 500', $p);
}

function insp_status_labels(): array
{
    return [
        'received' => ['รอข้อมูลเครื่อง', 'gray'],
        'device' => ['รอช่างตรวจหลังบ้าน', 'amber'],
        'visit' => ['รอตรวจหน้างาน', 'amber'],
        'onsite' => ['กรอกผลหน้างานแล้วบางส่วน', 'amber'],
        'se' => ['รอ Service Engineer กรอกรายการ', 'amber'],
        'ready' => ['พร้อมทำ Cost sheet', 'blue'],
        'costing' => ['กำลังทำ Cost sheet', 'blue'],
        'submitted' => ['รออนุมัติราคา', 'purple'],
        'approved' => ['อนุมัติแล้ว', 'green'],
        'cancelled' => ['ยกเลิก', 'gray'],
    ];
}

function insp_status_badge(string $status): string
{
    [$label, $color] = insp_status_labels()[$status] ?? [$status, 'gray'];
    return '<span class="badge ' . e($color) . '">' . e($label) . '</span>';
}

/** สถานะคำนวณจากข้อมูลที่กรอกแล้ว + สถานะ cost sheet */
function insp_compute_status(array $r, ?string $costStatus): string
{
    if ($r['cancelled_at']) return 'cancelled';
    if ($costStatus === 'approved') return 'approved';
    if ($costStatus === 'submitted') return 'submitted';
    if ($costStatus === 'draft') return 'costing';
    // 2.7: ไป Cost sheet เมื่อกด "ส่งไปทำ Cost sheet" (ต้องกรอกขั้น 4 ครบทุกช่อง) — บันทึกขั้น 4 บางส่วนไว้ให้อีกแผนกมากรอกต่อได้
    // 2.10: ส่งแล้ว → Service Engineer กรอกรายการอุปกรณ์ / อะไหล่ (ไม่มีราคา) แล้วกดส่ง → พร้อมให้ Manager ใส่ราคา
    if (!empty($r['sent_at'])) return array_key_exists('se_submitted_at', $r) && empty($r['se_submitted_at']) ? 'se' : 'ready';
    foreach (INSP_STEP4_FIELDS as $k => $_) {
        if (s($r[$k] ?? null) !== null) return 'onsite';
    }
    // ผู้รับผิดชอบ (GM มอบหมายไว้ล่วงหน้าได้) ไม่ทำให้ขั้นเดินหน้า — ขั้น 3 เสร็จเมื่อช่างกรอกนัดวัน / สภาพจากข้อมูลหลังบ้าน
    if ($r['visit_date'] || s($r['backend_condition'] ?? null) !== null) return 'visit';
    if (s($r['serial'] ?? null) !== null || s($r['device_name'] ?? null) !== null || s($r['amn_no'] ?? null) !== null) return 'device';
    return 'received';
}

function insp_refresh_status(int $id): string
{
    $r = one('SELECT * FROM sure_inspections WHERE id = ?', [$id]);
    if (!$r) return '';
    $cs = val('SELECT status FROM sure_cost_sheets WHERE inspection_id = ?', [$id]);
    $st = insp_compute_status($r, $cs ?: null);
    if ($st !== $r['status']) q('UPDATE sure_inspections SET status = ? WHERE id = ?', [$st, $id]);
    return $st;
}

function insp_find(int $id): ?array
{
    $r = one('SELECT i.*, u.name AS engineer_name, rc.name AS receiver_name, sc.name AS salesco_name FROM sure_inspections i
              LEFT JOIN users u ON u.id = i.engineer_id LEFT JOIN users rc ON rc.id = i.receiver_id LEFT JOIN users sc ON sc.id = i.salesco_id WHERE i.id = ?', [$id]);
    return $r ?: null;
}

function insp_require(int $id): array
{
    $r = insp_find($id);
    if (!$r) throw new NotFoundError('ไม่พบงาน Inspect');
    return $r;
}

/**
 * แก้ข้อมูลงาน Inspect ได้ไหม (null = แก้ได้)
 * - ยกเลิกแล้ว = ล็อก
 * - แนบเอกสาร Cost sheet ที่เซ็นแล้ว = ล็อกทุกคน (GM ลบงานได้อย่างเดียว)
 * - ผู้รับผิดชอบบันทึกครบ 4 ขั้นแล้ว (พร้อมทำ Cost sheet ขึ้นไป) = ผู้รับผิดชอบดูได้อย่างเดียว · Manager / GM ยังแก้ได้จนกว่าจะแนบเอกสารที่เซ็น
 */
function insp_locked(array $r): ?string
{
    if ($r['status'] === 'cancelled') return 'งานนี้ยกเลิกแล้ว';
    if (cost_is_signed((int) $r['id'])) return 'Cost sheet แนบเอกสารที่เซ็นแล้ว ข้อมูลงานนี้ถูกล็อก — แก้ไม่ได้ (GM ลบงานได้อย่างเดียว)';
    if (!is_manager() && in_array($r['status'], INSP_DONE_STATUSES, true)) return 'บันทึกครบ 4 ขั้นแล้ว — ดูได้อย่างเดียว (แก้ไขได้เฉพาะ Manager / GM)';
    return null;
}

function insp_next_seq(int $year): int
{
    return (int) val('SELECT COALESCE(MAX(seq), 0) + 1 FROM sure_inspections WHERE year = ?', [$year]);
}

function insp_code(int $seq, int $year): string
{
    return 'SURE-INS' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT) . '/' . $year;
}

/** ตำแหน่งผู้รับผิดชอบงาน Inspect [ตำแหน่ง => [ชื่อ, งานหลัก, คอลัมน์ที่บันทึกว่าใครรับผิดชอบงานนี้]] — ทุกตำแหน่งกรอกได้ทุกขั้น */
function insp_roles(): array
{
    return [
        'receiver' => ['ผู้รับเรื่อง', 'งานหลัก: ขั้น 1 รับแจ้ง', 'receiver_id'],
        'salesco' => ['Sales Co', 'งานหลัก: ขั้น 2 ข้อมูลเครื่อง', 'salesco_id'],
        'engineer' => ['Service Engineer', 'งานหลัก: ขั้น 3–4 ตรวจหลังบ้าน + หน้างาน', 'engineer_id'],
    ];
}

/** คนในแต่ละตำแหน่ง (เฉพาะบัญชีที่ใช้งานอยู่) [ตำแหน่ง => [user_id => ชื่อ]] */
function insp_role_members(): array
{
    $out = array_fill_keys(array_keys(insp_roles()), []);
    foreach (all('SELECT m.role, m.user_id, u.name FROM insp_role_members m JOIN users u ON u.id = m.user_id WHERE u.active = 1 ORDER BY u.name') as $r) {
        if (isset($out[$r['role']])) $out[$r['role']][$r['user_id']] = $r['name'];
    }
    return $out;
}

/**
 * GM ตั้งผู้รับผิดชอบประจำตำแหน่ง ($d[ตำแหน่ง] = [user_id, …]) — งานประจำ: คนในตำแหน่งเห็นงาน Inspect กรอกได้ทุกขั้นทุกงาน
 * และได้แจ้งเตือนตามตำแหน่ง จนกว่า GM เอาออก (เอาออกจากทุกตำแหน่งแล้วเมนูหายทันที ยกเว้น Manager)
 */
function insp_set_roles(array $d): void
{
    require_gm();
    $valid = hr_member_options();
    $before = insp_role_members();
    $want = [];
    foreach (insp_roles() as $role => $_) {
        $want[$role] = [];
        foreach ((array) ($d[$role] ?? []) as $uid) {
            $uid = (string) $uid;
            if ($uid === '') continue;
            if (!isset($valid[$uid])) throw new AppError('เลือกผู้รับผิดชอบจากรายชื่อพนักงานเท่านั้น');
            $want[$role][$uid] = true;
        }
    }
    tx(function () use ($want) {
        foreach ($want as $role => $uids) {
            q('DELETE FROM insp_role_members WHERE role = ?', [$role]);
            foreach (array_keys($uids) as $uid) q('INSERT INTO insp_role_members (role, user_id, created_at, created_by) VALUES (?, ?, ?, ?)', [$role, $uid, now6(), current_user_id()]);
        }
    });
    foreach ($want as $role => $uids) {
        [$label, $stepLabel] = insp_roles()[$role];
        foreach (array_keys($uids) as $uid) {
            if (!isset($before[$role][$uid]) && $uid !== current_user_id()) {
                notify($uid, 'inspect', 'คุณได้รับมอบหมายเป็น ' . $label . ' ของงาน Inspect', 'งานประจำ: เห็นเมนู เครื่องมือสอง › งาน Inspect และกรอกได้ทุกขั้น · ' . $stepLabel, ['inspect', ['mine' => 1]]);
            }
        }
    }
}

/** แจ้งคนในตำแหน่ง (ยกเว้นคนที่ทำรายการ) */
function insp_notify_role(string $role, string $title, ?string $body, array $link): void
{
    foreach (array_keys(insp_role_members()[$role] ?? []) as $uid) {
        if ($uid !== current_user_id()) notify($uid, 'inspect', $title, $body, $link);
    }
}

/** เงื่อนไข SQL: งานที่รอขั้นของผู้ใช้ตามตำแหน่ง (Sales Co → รอข้อมูลเครื่อง · ช่าง → รอตรวจ ที่ยังไม่มีช่างคนอื่นรับ) [sql, params] */
function insp_waiting_sql(string $uid, string $a = 'i'): array
{
    $roles = array_column(all('SELECT role FROM insp_role_members WHERE user_id = ?', [$uid]), 'role');
    $or = [];
    $p = [];
    if (in_array('salesco', $roles, true)) $or[] = "$a.status IN ('received', 'onsite')"; // ขั้น 4 ทั้งสองแผนกช่วยกันกรอกให้ครบ
    if (in_array('engineer', $roles, true)) { $or[] = "($a.status IN ('device', 'visit', 'onsite') AND ($a.engineer_id IS NULL OR $a.engineer_id = ?))"; $p[] = $uid; }
    return [$or ? '(' . implode(' OR ', $or) . ')' : '0 = 1', $p];
}

function insp_clean_link(?string $v): ?string
{
    $v = s($v);
    if ($v === null) return null;
    if (!preg_match('#^https://[^\s]+$#i', $v)) throw new AppError('ลิงก์ Inspect หน้างานต้องขึ้นต้นด้วย https:// (คัดลอกลิงก์แชร์จาก Google Drive)');
    return v_maxlen($v, 500, 'ลิงก์ Inspect หน้างาน');
}

/** รับแจ้งใหม่ คืน id */
function insp_create(array $d): int
{
    require_inspect_edit();
    $clinic = v_maxlen(s($d['clinic'] ?? null), 190, 'ชื่อคลินิก / ลูกค้า');
    $phone = v_maxlen(s($d['phone'] ?? null), 50, 'เบอร์ติดต่อ');
    if (!$clinic || !$phone) throw new AppError('กรุณากรอกชื่อคลินิก / ลูกค้า และเบอร์ติดต่อ');
    $received = v_date($d['received_date'] ?? null, 'วันที่รับแจ้ง') ?? sure_today();
    $cust = s($d['cust'] ?? null);
    if ($cust !== null && !val('SELECT id FROM sure_customers WHERE id = ?', [$cust])) throw new AppError('ไม่พบลูกค้า ' . $cust);
    $id = tx(function () use ($d, $clinic, $phone, $received, $cust) {
        $year = (int) substr($received, 0, 4);
        q('SELECT id FROM sure_inspections WHERE year = ? FOR UPDATE', [$year]);
        $seq = insp_next_seq($year);
        $id = (int) db_insert('sure_inspections', [
            'code' => insp_code($seq, $year), 'year' => $year, 'seq' => $seq, 'status' => 'received', 'received_date' => $received,
            'clinic' => $clinic, 'contact_name' => v_maxlen(s($d['contact_name'] ?? null), 190, 'ผู้ติดต่อ'), 'phone' => $phone,
            'cust' => $cust, 'note' => s($d['note'] ?? null), 'receiver_id' => current_user_id(),
        ]);
        insp_refresh_status($id);
        return $id;
    });
    // งานใหม่ → แจ้ง Sales Co ประจำตำแหน่ง (ขั้นถัดไป)
    $new = insp_require($id);
    insp_notify_role('salesco', 'งาน Inspect ใหม่: ' . $new['code'], $new['clinic'] . ' — รอข้อมูลเครื่อง (ขั้น 2)', ['inspect.view', ['id' => $id]]);
    return $id;
}

/**
 * บันทึกทีละขั้น: 1 รับแจ้ง · 2 ข้อมูลเครื่อง · 3 ตรวจหลังบ้าน + นัดวัน · 4 ตรวจหน้างาน + ลิงก์ Drive
 * ทุกช่องในขั้น 2–4 เว้นว่างแล้วมากรอกทีหลังได้
 */
function insp_save_step(int $id, int $step, array $d): void
{
    require_inspect_edit();
    $before = insp_require($id);
    if ($why = insp_locked($before)) throw new AppError($why);
    $data = [];
    switch ($step) {
        case 1:
            $data['clinic'] = v_maxlen(s($d['clinic'] ?? null), 190, 'ชื่อคลินิก / ลูกค้า');
            $data['phone'] = v_maxlen(s($d['phone'] ?? null), 50, 'เบอร์ติดต่อ');
            if (!$data['clinic'] || !$data['phone']) throw new AppError('กรุณากรอกชื่อคลินิก / ลูกค้า และเบอร์ติดต่อ');
            $data['contact_name'] = v_maxlen(s($d['contact_name'] ?? null), 190, 'ผู้ติดต่อ');
            $data['received_date'] = v_date($d['received_date'] ?? null, 'วันที่รับแจ้ง', true);
            $cust = s($d['cust'] ?? null);
            if ($cust !== null && !val('SELECT id FROM sure_customers WHERE id = ?', [$cust])) throw new AppError('ไม่พบลูกค้า ' . $cust);
            $data['cust'] = $cust;
            $data['note'] = s($d['note'] ?? null);
            break;
        case 2:
            foreach (['site' => [190, 'เครื่องของคลินิก / โรงพยาบาล'], 'amn_no' => [50, 'AMN NO.'], 'serial' => [100, 'Serial Number'],
                      'device_name' => [190, 'ชื่อเครื่อง / ประเภท'], 'brand' => [100, 'ยี่ห้อ'], 'model' => [100, 'รุ่น'], 'year_made' => [20, 'ปีผลิต / ปีนำเข้า']] as $k => [$max, $label]) {
                $data[$k] = v_maxlen(s($d[$k] ?? null), $max, $label);
            }
            break;
        case 3:
            // ช่างผู้ตรวจ (Service Engineer) GM มอบหมายในกล่อง "ผู้รับผิดชอบ"
            $data['backend_condition'] = s($d['backend_condition'] ?? null);
            $data['backend_history'] = s($d['backend_history'] ?? null);
            $data['visit_date'] = v_date($d['visit_date'] ?? null, 'วันที่เข้าตรวจหน้างาน');
            break;
        case 4:
            $data['onsite_date'] = v_date($d['onsite_date'] ?? null, 'วันที่ตรวจหน้างาน');
            $data['onsite_condition'] = s($d['onsite_condition'] ?? null);
            $data['onsite_history'] = s($d['onsite_history'] ?? null);
            $data['drive_link'] = insp_clean_link($d['drive_link'] ?? null);
            break;
        default:
            throw new AppError('ขั้นตอนไม่ถูกต้อง');
    }
    // ผู้รับผิดชอบของงานนี้: Sales Co คนแรกที่ลงขั้น 2 · Service Engineer คนแรกที่ลงขั้น 3/4 (คนตำแหน่งอื่นกรอกแทนได้ แต่ไม่นับเป็นเจ้าของขั้นนั้น)
    if ($step === 2 && !$before['salesco_id'] && insp_has_role('salesco')) $data['salesco_id'] = current_user_id();
    if (($step === 3 || $step === 4) && !$before['engineer_id'] && insp_has_role('engineer')) $data['engineer_id'] = current_user_id();
    tx(function () use ($id, $data) {
        db_update('sure_inspections', 'id', $id, $data);
        insp_refresh_status($id);
    });
    $after = insp_require($id);
    $link = ['inspect.view', ['id' => $id]];
    // ส่งต่อให้ตำแหน่งของขั้นถัดไป: ข้อมูลเครื่องครบ → Service Engineer ประจำตำแหน่ง
    if ($before['status'] === 'received' && $after['status'] === 'device') {
        insp_notify_role('engineer', 'ข้อมูลเครื่องครบแล้ว: ' . $after['code'], $after['clinic'] . ' — รอตรวจข้อมูลหลังบ้าน + นัดวันตรวจ', $link);
    }
    if ($after['engineer_id'] && $after['engineer_id'] !== current_user_id() && $after['visit_date'] && $after['visit_date'] !== $before['visit_date']) {
        notify($after['engineer_id'], 'inspect', 'นัดตรวจเครื่อง ' . $after['code'] . ' วันที่ ' . d($after['visit_date']), $after['clinic'], $link);
    }
    // ขั้น 4 บันทึกไว้บางส่วน (ครั้งแรก) → แจ้งอีกแผนกให้ช่วยกรอกให้ครบแล้วกดส่ง
    if ($after['status'] === 'onsite' && $before['status'] !== 'onsite') {
        $msg = 'บันทึกผลตรวจหน้างานไว้บางส่วน — ช่วยกรอกขั้น 4 ให้ครบแล้วกด "ส่งไปทำ Cost sheet"';
        insp_notify_role('salesco', 'ขั้น 4 รอกรอกต่อ: ' . $after['code'], $msg, $link);
        insp_notify_role('engineer', 'ขั้น 4 รอกรอกต่อ: ' . $after['code'], $msg, $link);
    }
}

/** ช่องขั้น 4 ที่ยังว่าง [ชื่อช่อง, …] */
function insp_step4_missing(array $r): array
{
    $out = [];
    foreach (INSP_STEP4_FIELDS as $k => $label) {
        if (s($r[$k] ?? null) === null) $out[] = $label;
    }
    return $out;
}

/**
 * ส่งงานไปทำ Cost sheet (Service Engineer / Sales Co / Manager) — ขั้น 4 ต้องกรอกครบทุกช่อง
 * ส่งแล้ว: สถานะ "พร้อมทำ Cost sheet" · แจ้ง Manager · นับเป็นงานตรวจเครื่องเสร็จใน HR · ผู้รับผิดชอบดูได้อย่างเดียว
 */
function insp_send(int $id): void
{
    require_inspect_edit();
    $before = insp_require($id);
    if ($why = insp_locked($before)) throw new AppError($why);
    if (!empty($before['sent_at'])) throw new AppError('งานนี้ส่งไปทำ Cost sheet แล้ว');
    if ($missing = insp_step4_missing($before)) {
        throw new AppError('ยังส่งไปทำ Cost sheet ไม่ได้ — ขั้น 4 ต้องกรอกให้ครบ: ' . implode(', ', $missing) . ' (ข้อมูลที่กรอกไว้บันทึกแล้ว)');
    }
    $data = ['sent_at' => now(), 'sent_by' => current_user_id()];
    if (!$before['engineer_id'] && insp_has_role('engineer')) $data['engineer_id'] = current_user_id();
    tx(function () use ($id, $data) {
        db_update('sure_inspections', 'id', $id, $data);
        insp_refresh_status($id);
    });
    $after = insp_require($id);
    // 2.10 / 2.11: แจ้งผู้กรอก Cost sheet (Service Engineer) ที่ GM เลือก ให้กรอกรายการก่อน (ยังไม่ได้เลือกใคร → แจ้งผู้รับผิดชอบ Cost sheet + GM ให้กรอกแทน)
    $se = array_keys(se_members());
    $title = 'กรอกรายการ Cost sheet (Service Engineer): ' . $after['code'];
    $body = $after['clinic'] . ' — ตรวจหน้างานครบ ส่งโดย ' . user_name(current_user_id()) . ' · กรอกรายการอุปกรณ์ / Part No. / ข้อมูลเบื้องต้น แล้วกดส่ง';
    if ($se) {
        foreach ($se as $uid) if ((string) $uid !== current_user_id()) notify((string) $uid, 'inspect', $title, $body, ['secost.edit', ['id' => $id]]);
    } else {
        foreach (cost_people_ids() as $uid) if ($uid !== current_user_id()) notify($uid, 'inspect', $title, $body . ' (ยังไม่ได้เลือกผู้กรอก — กรอกแทนได้)', ['secost.edit', ['id' => $id]]);
    }
}

function insp_cancel(int $id, ?string $reason): void
{
    require_inspect_edit();
    $r = insp_require($id);
    if ($why = insp_locked($r)) throw new AppError($why);
    db_update('sure_inspections', 'id', $id, ['cancelled_at' => now(), 'cancel_reason' => v_maxlen(s($reason), 255, 'เหตุผล')]);
    insp_refresh_status($id);
}

function insp_restore(int $id): void
{
    require_inspect_edit();
    insp_require($id);
    db_update('sure_inspections', 'id', $id, ['cancelled_at' => null, 'cancel_reason' => null]);
    insp_refresh_status($id);
}

/** รายการงาน Inspect พร้อมตัวกรอง: status, q (รหัส/คลินิก/Serial/AMN), year */
function insp_list(array $f): array
{
    require_inspect_edit(); // คนอื่นใช้ insp_catalog()
    $where = ['1 = 1'];
    $p = [];
    $st = (string) ($f['status'] ?? 'all');
    if ($st === 'open') { // กำลังตรวจ = ยังบันทึกไม่ครบ 4 ขั้น
        $where[] = "i.status IN ('received', 'device', 'visit', 'onsite')";
    } elseif ($st === 'done') { // ตรวจครบ 4 ขั้นแล้ว (ส่งไป Cost sheet แล้ว) — ผู้รับผิดชอบดูย้อนหลังได้
        $where[] = "i.status IN ('" . implode("', '", INSP_DONE_STATUSES) . "')";
    } elseif ($st !== '' && $st !== 'all') { // 'all' = ทุกสถานะ (ค่าเริ่มต้น)
        $where[] = 'i.status = ?';
        $p[] = $f['status'];
    }
    if (s($f['year'] ?? null) !== null) {
        $where[] = 'i.year = ?';
        $p[] = (int) $f['year'];
    }
    if (s($f['mine'] ?? null) !== null && current_user_id()) {
        // งานของฉัน = งานที่รอขั้นของฉัน (ตามตำแหน่ง) + งานที่ฉันลงขั้นใดขั้นหนึ่งไว้
        [$wsql, $wp] = insp_waiting_sql((string) current_user_id());
        $where[] = '(' . $wsql . ' OR i.engineer_id = ? OR i.salesco_id = ? OR i.receiver_id = ?)';
        array_push($p, ...$wp);
        array_push($p, current_user_id(), current_user_id(), current_user_id());
    }
    if (($q = s($f['q'] ?? null)) !== null) {
        $where[] = '(i.code LIKE ? OR i.clinic LIKE ? OR i.serial LIKE ? OR i.amn_no LIKE ? OR i.site LIKE ? OR i.device_name LIKE ? OR i.model LIKE ?)';
        for ($n = 0; $n < 7; $n++) $p[] = '%' . $q . '%';
    }
    return all('SELECT i.*, u.name AS engineer_name, sc.name AS salesco_name, rc.name AS receiver_name FROM sure_inspections i
                LEFT JOIN users u ON u.id = i.engineer_id LEFT JOIN users sc ON sc.id = i.salesco_id LEFT JOIN users rc ON rc.id = i.receiver_id
                WHERE ' . implode(' AND ', $where) . ' ORDER BY i.year DESC, i.seq DESC LIMIT 500', $p);
}

/** จำนวนงาน Inspect ที่รอขั้นของฉัน (ตามตำแหน่ง): Sales Co → รอข้อมูลเครื่อง · Service Engineer → รอตรวจหลังบ้าน / หน้างาน */
function insp_waiting_for(string $uid): int
{
    [$wsql, $wp] = insp_waiting_sql($uid, 'i');
    return (int) val('SELECT COUNT(*) FROM sure_inspections i WHERE i.cancelled_at IS NULL AND ' . $wsql, $wp);
}

/**
 * ลบทั้งงาน (งาน Inspect + Cost sheet + เอกสารที่แนบ) — GM เท่านั้น ใช้ได้ทุกสถานะ (รวม Cost sheet ที่เซ็นแล้ว)
 * แล้วรันเลขถอย: งานที่ใหม่กว่าในปีเดียวกันเลื่อนขึ้นมาแทน เช่น ลบ SURE-INS002/2026 → 003 เป็น 002, 004 เป็น 003
 * ยกเว้นงานที่ลิงก์กับเครื่องใน SURE แล้ว (ลบเครื่อง / ต้นทุนเครื่องใน SURE ก่อน)
 * คืน [รหัสที่ลบ, [[รหัสเดิม, รหัสใหม่], …]]
 */
function insp_delete(int $id): array
{
    require_gm();
    $i = insp_require($id);
    if ($i['device_id']) throw new AppError('งานนี้ลิงก์กับเครื่อง ' . $i['device_id'] . ' ใน SURE แล้ว — ลบเครื่องนั้นใน SURE ก่อน (หรือใช้ "ยกเลิกงาน")');
    $files = all("SELECT * FROM sure_files WHERE owner_type = 'cost' AND owner_id = ?", [(string) $id]);
    $moved = tx(function () use ($id, $i) {
        $year = (int) $i['year'];
        q('SELECT id FROM sure_inspections WHERE year = ? FOR UPDATE', [$year]); // กันรับแจ้งงานใหม่ปีเดียวกันระหว่างเลื่อนเลข
        q("DELETE FROM sure_files WHERE owner_type = 'cost' AND owner_id = ?", [(string) $id]);
        q('DELETE FROM notifications WHERE link IN (?, ?, ?)', [url('inspect.view', ['id' => $id]), url('cost.edit', ['id' => $id]), url('secost.edit', ['id' => $id])]);
        q('DELETE FROM sure_inspections WHERE id = ?', [$id]); // Cost sheet + รายการ + ประวัติ ลบตามกันอัตโนมัติ
        return insp_renumber_after($year, (int) $i['seq'], $i['code']);
    });
    foreach ($files as $f) @unlink(file_path($f)); // ลบไฟล์จริงหลังลบในฐานข้อมูลสำเร็จแล้ว
    return [$i['code'], $moved];
}

/**
 * เลื่อนรหัสงานที่ใหม่กว่า (ปีเดียวกัน) ขึ้นมาแทนเลขที่ว่าง — ทำทีละงานจากเลขน้อยไปมาก จึงไม่ชนรหัสกัน
 * อัปเดตข้อความที่อ้างรหัสเดิมด้วย: แจ้งเตือนของงานนั้น · เลขที่แบบฟอร์มประเมิน / หมายเหตุของเครื่องและต้นทุนเครื่องใน SURE
 */
function insp_renumber_after(int $year, int $seq, string $deletedCode): array
{
    $moved = [];
    $dFields = tdef('D')['fields'];
    $tFields = tdef('T')['fields'];
    foreach (all('SELECT id, seq, code, device_id FROM sure_inspections WHERE year = ? AND seq > ? ORDER BY seq', [$year, $seq]) as $r) {
        $newSeq = (int) $r['seq'] - 1;
        $old = $r['code'];
        $new = insp_code($newSeq, $year);
        q('UPDATE sure_inspections SET seq = ?, code = ? WHERE id = ?', [$newSeq, $new, $r['id']]);
        q('UPDATE notifications SET title = REPLACE(title, ?, ?), body = REPLACE(body, ?, ?) WHERE link IN (?, ?)',
            [$old, $new, $old, $new, url('inspect.view', ['id' => $r['id']]), url('cost.edit', ['id' => $r['id']])]);
        if ($r['device_id']) {
            $ef = fcol($dFields['evalform'], 'evalform');
            $dn = fcol($dFields['note'], 'note');
            q("UPDATE sure_devices SET `$ef` = ? WHERE id = ? AND `$ef` = ?", [$new, $r['device_id'], $old]);
            q("UPDATE sure_devices SET `$dn` = REPLACE(`$dn`, ?, ?) WHERE id = ?", [$old, $new, $r['device_id']]);
            $tn = fcol($tFields['note'], 'note');
            q("UPDATE sure_costs SET `$tn` = REPLACE(`$tn`, ?, ?) WHERE dev = ?", [$old, $new, $r['device_id']]);
        }
        cost_log((int) $r['id'], 'renumber', $old . ' → ' . $new . ' (GM ลบงาน ' . $deletedCode . ')');
        $moved[] = [$old, $new];
    }
    if ($moved) ds_reset();
    return $moved;
}

/** ความคืบหน้า 4 ขั้นของงาน (ใช้แสดงแถบขั้นตอน) */
function insp_steps(array $r): array
{
    return [
        1 => ['รับแจ้ง', true],
        2 => ['ข้อมูลเครื่อง', s($r['serial']) !== null || s($r['device_name']) !== null || s($r['amn_no']) !== null],
        3 => ['ตรวจหลังบ้าน + นัดวัน', (bool) $r['visit_date'] || s($r['backend_condition']) !== null],
        4 => ['ตรวจหน้างาน + ส่ง Cost sheet', !empty($r['sent_at'])],
    ];
}
