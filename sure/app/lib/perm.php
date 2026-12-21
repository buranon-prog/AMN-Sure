<?php
// สิทธิ์ (สเปกหัวข้อ 3) — ตรวจที่ server ทุกหน้า ทุก action และทุก export
// MANAGER: เห็นและทำได้ทุกอย่าง
// EMPLOYEE: ต้องได้สิทธิ์โมดูล SURE — canView = ดูตาราง C B A D S P V + หน้าค้นหา, canEdit = เพิ่ม/แก้ไขตารางเหล่านั้น
//           ห้ามลบแถว ห้ามเห็นต้นทุน/กำไร/GP/หน้าสรุป/หน้ากำไร/ฟิลด์ Manager เท่านั้น

const SURE_MODULE = 'SURE';
const INSPECT_MODULE = 'INSPECT';                     // เครื่องมือสอง: รับแจ้ง Inspect + ข้อมูลเครื่อง + ผลตรวจของช่าง
const COST_APPROVER_EMAIL = 'pongsak@astracom.co.th'; // ผู้อนุมัติ cost sheet เริ่มต้น (GM เปลี่ยนได้)
const ROLE_MANAGER = 'MANAGER';
const ROLE_EMPLOYEE = 'EMPLOYEE';
// GM = Manager ที่คุมสถานะบัญชีของทุกคน (รวม Manager คนอื่น) และดูผู้ใช้ออนไลน์ได้ — มีได้คนเดียว ตั้งจากตัวติดตั้ง
const GM_EMAIL = 'buranon@amn.co.th';

function role_name(string $role, bool $gm = false): string
{
    if ($gm) return 'GM';
    return $role === ROLE_MANAGER ? 'Manager' : 'พนักงาน (Employee)';
}

function is_gm(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === ROLE_MANAGER && $u['is_gm'] === 1;
}

function require_gm(): void
{
    if (!is_gm()) throw new ForbiddenError('หน้านี้สำหรับ GM เท่านั้น');
}

function is_manager(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === ROLE_MANAGER;
}

function can_view_sure(): bool
{
    $u = current_user();
    if (!$u) return false;
    return $u['role'] === ROLE_MANAGER || $u['sure_view'] === 1;
}

function can_edit_sure(): bool
{
    $u = current_user();
    if (!$u) return false;
    return $u['role'] === ROLE_MANAGER || ($u['sure_view'] === 1 && $u['sure_edit'] === 1);
}

function require_sure_view(): void
{
    if (!can_view_sure()) throw new ForbiddenError('บัญชีนี้ยังไม่ได้รับสิทธิ์ใช้งานโมดูล SURE — ติดต่อ Manager');
}

function require_sure_edit(): void
{
    require_sure_view();
    if (!can_edit_sure()) throw new ForbiddenError('บัญชีนี้มีสิทธิ์ดูอย่างเดียว เพิ่ม/แก้ไขข้อมูลไม่ได้');
}

function require_manager(): void
{
    if (!is_manager()) throw new ForbiddenError('หน้านี้สำหรับ Manager เท่านั้น');
}

// ---------------------------------------------------------------- เครื่องมือสอง (Inspect + Cost sheet)

/** อยู่ในตำแหน่งนี้ไหม (receiver | salesco | engineer) — GM ใส่ / เอาออกที่หน้า ตั้งค่าเครื่องมือสอง */
function insp_has_role(string $role): bool
{
    $u = current_user();
    return $u !== null && in_array($role, $u['insp_roles'] ?? [], true);
}

/**
 * งาน Inspect (2.3.1): ทุกคนที่เข้าสู่ระบบดูได้ — คนที่ไม่อยู่ในตำแหน่งเห็นเฉพาะเครื่องที่ตรวจเสร็จแล้ว (insp_visible) และดูอย่างเดียว
 * (สิทธิ์ "งาน Inspect" ในหน้าบัญชีผู้ใช้เลิกใช้ตั้งแต่ 2.2.1 — ข้อมูลเดิมใน user_permissions คงไว้แต่ไม่มีผล)
 */
function can_view_inspect(): bool
{
    return current_user() !== null;
}

/** เห็นทุกงาน + กรอกได้ทุกขั้น (ไม่แบ่งขั้น สลับกันกรอกได้): Manager และคนที่ GM ใส่ในตำแหน่ง ผู้รับเรื่อง / Sales Co / Service Engineer */
function can_edit_inspect(): bool
{
    $u = current_user();
    return $u !== null && ($u['role'] === ROLE_MANAGER || !empty($u['insp_roles']));
}

function require_inspect_view(): void
{
    if (!can_view_inspect()) throw new ForbiddenError('กรุณาเข้าสู่ระบบ');
}

function require_inspect_edit(): void
{
    require_inspect_view();
    if (!can_edit_inspect()) throw new ForbiddenError('ดูได้อย่างเดียว — แก้ไขงาน Inspect ได้เฉพาะผู้รับผิดชอบที่ GM ใส่ในตำแหน่ง');
}

/** ผู้อนุมัติราคาใน cost sheet (Manager ที่รับผิดชอบต้นทุน) — GM เปลี่ยนได้ในหน้าตั้งค่าเครื่องมือสอง */
function cost_approver_id(): ?string
{
    $id = setting('cost_approver_id');
    return $id ?: null;
}

/**
 * ผู้รับผิดชอบ Cost sheet (2.11) — Manager ที่ GM เลือก ได้หลายคน [user_id => ชื่อ]
 * เห็น Cost sheet / ใส่ราคาประเมิน + ราคาจริง / อนุมัติ · Manager คนอื่นไม่เห็น Cost sheet · GM เห็นและทำได้เสมอ
 */
function cost_members(): array
{
    if (isset($GLOBALS['__COST_MEMBERS'])) return $GLOBALS['__COST_MEMBERS'];
    $out = [];
    try {
        foreach (all('SELECT m.user_id, u.name FROM sure_cost_members m JOIN users u ON u.id = m.user_id WHERE u.active = 1 AND u.role = ? ORDER BY u.name', [ROLE_MANAGER]) as $r) $out[$r['user_id']] = $r['name'];
    } catch (PDOException $e) {
        // ก่อนอัปเกรดฐานข้อมูลรุ่น 13: ผู้อนุมัติคนเดียวแบบเดิม
        $id = cost_approver_id();
        if ($id) $out[$id] = user_name($id);
    }
    return $GLOBALS['__COST_MEMBERS'] = $out;
}

/** เปิด / กรอก / อนุมัติ Cost sheet ได้: GM หรือผู้รับผิดชอบ Cost sheet */
function can_cost(): bool
{
    $u = current_user();
    if ($u === null || $u['role'] !== ROLE_MANAGER) return false;
    return (int) $u['is_gm'] === 1 || isset(cost_members()[$u['id']]);
}

function require_cost(): void
{
    if (!can_cost()) throw new ForbiddenError('Cost sheet เปิดได้เฉพาะผู้รับผิดชอบ Cost sheet ที่ GM เลือก และ GM');
}

/** ผู้อนุมัติ Cost sheet = ผู้รับผิดชอบ Cost sheet ทุกคน + GM (2.11) */
function is_cost_approver(): bool
{
    return can_cost();
}

/** ชื่อผู้อนุมัติสำหรับแสดง เช่น "Pongsak, Somchai หรือ GM" */
function cost_approver_label(): string
{
    $names = array_values(cost_members());
    return $names ? implode(', ', $names) . ' หรือ GM' : 'GM';
}

/** คนที่ต้องได้แจ้งเรื่อง Cost sheet: ผู้รับผิดชอบ Cost sheet + GM (user id) */
function cost_people_ids(): array
{
    $gm = array_column(all('SELECT id FROM users WHERE is_gm = 1 AND role = ? AND active = 1', [ROLE_MANAGER]), 'id');
    return array_values(array_unique(array_merge(array_map('strval', array_keys(cost_members())), $gm)));
}

/** แจ้งผู้รับผิดชอบ Cost sheet + GM (ยกเว้นคนที่ทำรายการ) */
function notify_cost_people(string $title, ?string $body, array $link, array $also = []): void
{
    foreach (array_unique(array_merge(cost_people_ids(), array_filter(array_map('strval', $also)))) as $uid) {
        if ($uid !== current_user_id()) notify($uid, 'cost', $title, $body, $link);
    }
}

/** สิทธิ์ดูตาราง: ต้นทุนเครื่อง (T) = Manager เท่านั้น */
function require_table_view(string $t): void
{
    if (tdef($t)['mgr']) require_manager();
    require_sure_view();
}

function require_table_edit(string $t): void
{
    if (tdef($t)['mgr']) require_manager();
    require_sure_edit();
}
