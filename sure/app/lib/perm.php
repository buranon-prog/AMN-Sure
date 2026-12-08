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

/** ตำแหน่งผู้รับผิดชอบงาน Inspect → ขั้นที่ทำได้ */
const INSP_ROLE_STEPS = ['receiver' => [1], 'salesco' => [2], 'engineer' => [3, 4]];

/** อยู่ในตำแหน่งนี้ไหม (receiver | salesco | engineer) — GM ใส่ / เอาออกที่หน้า ตั้งค่าเครื่องมือสอง */
function insp_has_role(string $role): bool
{
    $u = current_user();
    return $u !== null && in_array($role, $u['insp_roles'] ?? [], true);
}

function can_view_inspect(): bool
{
    $u = current_user();
    return $u !== null && ($u['role'] === ROLE_MANAGER || $u['insp_view'] === 1 || !empty($u['insp_roles']));
}

/** ทำขั้นนี้ได้ไหม: Manager / สิทธิ์ "แก้ไขงาน Inspect" (ทุกขั้น) / คนในตำแหน่งของขั้นนั้น */
function insp_can_step(int $step): bool
{
    if (can_edit_inspect()) return true;
    foreach (INSP_ROLE_STEPS as $role => $steps) {
        if (in_array($step, $steps, true) && insp_has_role($role)) return true;
    }
    return false;
}

function require_inspect_step(int $step): void
{
    require_inspect_view();
    if (!insp_can_step($step)) throw new ForbiddenError('ขั้นนี้ทำได้เฉพาะผู้รับผิดชอบประจำตำแหน่งของขั้นนี้ หรือ Manager');
}

function can_edit_inspect(): bool
{
    $u = current_user();
    return $u !== null && ($u['role'] === ROLE_MANAGER || ($u['insp_view'] === 1 && $u['insp_edit'] === 1));
}

function require_inspect_view(): void
{
    if (!can_view_inspect()) throw new ForbiddenError('บัญชีนี้ยังไม่ได้รับสิทธิ์ใช้งานงาน Inspect — ติดต่อ Manager');
}

function require_inspect_edit(): void
{
    require_inspect_view();
    if (!can_edit_inspect()) throw new ForbiddenError('บัญชีนี้มีสิทธิ์ดูงาน Inspect อย่างเดียว');
}

/** ผู้อนุมัติราคาใน cost sheet (Manager ที่รับผิดชอบต้นทุน) — GM เปลี่ยนได้ในหน้าตั้งค่าเครื่องมือสอง */
function cost_approver_id(): ?string
{
    $id = setting('cost_approver_id');
    return $id ?: null;
}

function is_cost_approver(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === ROLE_MANAGER && $u['id'] === cost_approver_id();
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
