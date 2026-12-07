<?php
// เครื่องมือสอง: รับแจ้ง Inspect → ข้อมูลเครื่อง (Sales Co) → ตรวจหลังบ้าน + นัดวัน (Service Engineer) → ตรวจหน้างาน + ลิงก์ Drive
// → พร้อมทำ Cost sheet (Manager / GM) → ส่งอนุมัติ → อนุมัติราคา (Manager ผู้รับผิดชอบต้นทุน)
// รหัส: SURE-INS + ลำดับ 3 หลัก + / + ปี ค.ศ. เช่น SURE-INS001/2026 (เริ่มนับใหม่ทุกปี)

function insp_status_labels(): array
{
    return [
        'received' => ['รอข้อมูลเครื่อง', 'gray'],
        'device' => ['รอช่างตรวจหลังบ้าน', 'amber'],
        'visit' => ['รอตรวจหน้างาน', 'amber'],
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
    if (s($r['drive_link'] ?? null) !== null) return 'ready';
    if ($r['engineer_id'] || $r['visit_date'] || s($r['backend_condition'] ?? null) !== null) return 'visit';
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
    $r = one('SELECT i.*, u.name AS engineer_name FROM sure_inspections i LEFT JOIN users u ON u.id = i.engineer_id WHERE i.id = ?', [$id]);
    return $r ?: null;
}

function insp_require(int $id): array
{
    $r = insp_find($id);
    if (!$r) throw new NotFoundError('ไม่พบงาน Inspect');
    return $r;
}

/** แก้ข้อมูลงาน Inspect ได้ไหม (ยกเลิกแล้ว / ส่งอนุมัติหรืออนุมัติแล้ว = ล็อก) */
function insp_locked(array $r): ?string
{
    if ($r['status'] === 'cancelled') return 'งานนี้ยกเลิกแล้ว';
    if (in_array($r['status'], ['submitted', 'approved'], true)) return 'Cost sheet ส่งอนุมัติ/อนุมัติแล้ว ข้อมูลงาน Inspect จึงถูกล็อก — ให้ผู้อนุมัติเปิดแก้ไข Cost sheet ก่อน';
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

/** ผู้ที่เลือกเป็นช่างผู้ตรวจได้: Manager + ผู้ที่มีสิทธิ์แก้งาน Inspect */
function insp_engineer_options(): array
{
    $rows = all('SELECT u.id, u.name FROM users u LEFT JOIN user_permissions p ON p.user_id = u.id AND p.module = ?
                 WHERE u.active = 1 AND (u.role = ? OR (p.can_view = 1 AND p.can_edit = 1)) ORDER BY u.name', [INSPECT_MODULE, ROLE_MANAGER]);
    $out = [];
    foreach ($rows as $r) $out[$r['id']] = $r['name'];
    return $out;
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
    return tx(function () use ($d, $clinic, $phone, $received, $cust) {
        $year = (int) substr($received, 0, 4);
        q('SELECT id FROM sure_inspections WHERE year = ? FOR UPDATE', [$year]);
        $seq = insp_next_seq($year);
        $id = (int) db_insert('sure_inspections', [
            'code' => insp_code($seq, $year), 'year' => $year, 'seq' => $seq, 'status' => 'received', 'received_date' => $received,
            'clinic' => $clinic, 'contact_name' => v_maxlen(s($d['contact_name'] ?? null), 190, 'ผู้ติดต่อ'), 'phone' => $phone,
            'cust' => $cust, 'note' => s($d['note'] ?? null),
        ]);
        insp_refresh_status($id);
        return $id;
    });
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
            $eng = s($d['engineer_id'] ?? null);
            if ($eng !== null && !array_key_exists($eng, insp_engineer_options())) throw new AppError('เลือกช่างผู้ตรวจจากรายชื่อเท่านั้น');
            $data['engineer_id'] = $eng;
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
    tx(function () use ($id, $data) {
        db_update('sure_inspections', 'id', $id, $data);
        insp_refresh_status($id);
    });
    $after = insp_require($id);
    $link = ['inspect.view', ['id' => $id]];
    // แจ้งช่างเมื่อถูกมอบหมาย หรือเปลี่ยนวันนัด
    if ($after['engineer_id'] && $after['engineer_id'] !== current_user_id()
        && ($after['engineer_id'] !== $before['engineer_id'] || $after['visit_date'] !== $before['visit_date'])) {
        notify($after['engineer_id'], 'inspect', 'งาน Inspect ' . $after['code'] . ' — ' . $after['clinic'],
            'มอบหมายให้ตรวจเครื่อง' . ($after['visit_date'] ? ' นัดเข้าตรวจหน้างาน ' . d($after['visit_date']) : ''), $link);
    }
    if ($after['status'] === 'ready' && $before['status'] !== 'ready') {
        notify_managers('inspect', 'พร้อมทำ Cost sheet: ' . $after['code'], $after['clinic'] . ' — ช่างตรวจหน้างานและแนบลิงก์แล้ว', ['cost.edit', ['id' => $id]]);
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
    $where = ['1 = 1'];
    $p = [];
    if (($f['status'] ?? '') === 'open') {
        $where[] = "i.status NOT IN ('approved', 'cancelled')";
    } elseif (s($f['status'] ?? null) !== null) {
        $where[] = 'i.status = ?';
        $p[] = $f['status'];
    }
    if (s($f['year'] ?? null) !== null) {
        $where[] = 'i.year = ?';
        $p[] = (int) $f['year'];
    }
    if (s($f['mine'] ?? null) !== null && current_user_id()) {
        $where[] = 'i.engineer_id = ?';
        $p[] = current_user_id();
    }
    if (($q = s($f['q'] ?? null)) !== null) {
        $where[] = '(i.code LIKE ? OR i.clinic LIKE ? OR i.serial LIKE ? OR i.amn_no LIKE ? OR i.site LIKE ? OR i.device_name LIKE ? OR i.model LIKE ?)';
        for ($n = 0; $n < 7; $n++) $p[] = '%' . $q . '%';
    }
    return all('SELECT i.*, u.name AS engineer_name FROM sure_inspections i LEFT JOIN users u ON u.id = i.engineer_id
                WHERE ' . implode(' AND ', $where) . ' ORDER BY i.year DESC, i.seq DESC LIMIT 500', $p);
}

/** ความคืบหน้า 4 ขั้นของงาน (ใช้แสดงแถบขั้นตอน) */
function insp_steps(array $r): array
{
    return [
        1 => ['รับแจ้ง', true],
        2 => ['ข้อมูลเครื่อง', s($r['serial']) !== null || s($r['device_name']) !== null || s($r['amn_no']) !== null],
        3 => ['ตรวจหลังบ้าน + นัดวัน', (bool) $r['engineer_id'] || (bool) $r['visit_date'] || s($r['backend_condition']) !== null],
        4 => ['ตรวจหน้างาน + ลิงก์', s($r['drive_link']) !== null],
    ];
}
