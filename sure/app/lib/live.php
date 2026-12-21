<?php
// อัปเดตอัตโนมัติ (2.1): หน้าเว็บถามเซิร์ฟเวอร์ทุก ~20 วินาที (?r=live) ว่ามีแจ้งเตือนใหม่ / ข้อมูลของหน้านั้นเปลี่ยนไหม
// - แจ้งเตือนใหม่เด้งมุมจอ + ตัวเลขกระดิ่ง · ข้อมูลเปลี่ยน → โหลดหน้าใหม่เอง (ถ้าไม่ได้พิมพ์ฟอร์มค้างอยู่)
// - การถามนี้และการโหลดหน้าใหม่อัตโนมัติ (&_live=1) ไม่นับเป็นการใช้งาน: ไม่ยืดเวลาออกจากระบบเมื่อไม่ใช้งาน 2 ชั่วโมง
// - ส่งกลับแค่ "รหัสความเปลี่ยนแปลง" (hash) ไม่ส่งข้อมูลจริง และนับเฉพาะตารางที่ผู้ใช้มีสิทธิ์เห็นในหน้านั้น

const LIVE_SURE_TABLES = ['sure_customers', 'sure_branches', 'sure_followups', 'sure_devices', 'sure_sales', 'sure_payments', 'sure_services'];

/** ตารางที่หน้านั้นแสดง (ตามสิทธิ์ผู้ใช้) — ว่าง = ไม่ต้องโหลดใหม่อัตโนมัติ */
function live_tables(string $route): array
{
    $m = explode('.', $route)[0];
    $mgr = is_manager();
    $sure = can_view_sure() ? array_merge(LIVE_SURE_TABLES, $mgr ? ['sure_costs'] : []) : [];
    switch ($m) {
        case 'home':
            return array_merge(['hr_tasks', 'hr_task_members', 'hr_leaves', 'notifications_me', 'insp_role_members', 'sure_ma_visits'], can_view_inspect() ? ['sure_inspections'] : [], can_cost() ? ['sure_cost_sheets'] : []);
        case 'notifications':
            return ['notifications_me'];
        case 'demand':
            return ['sure_demands'];
        case 'ma':
            return ['sure_ma_plans', 'sure_ma_visits'];
        case 'secost':
            return can_se_cost() ? ['sure_inspections'] : [];
        case 'inspect':
            // ตำแหน่งผู้รับผิดชอบเปลี่ยน → โหลดหน้าใหม่ (คนที่ถูกเอาออกจะเห็นว่าไม่มีสิทธิ์แล้วทันที)
            return array_merge(['insp_role_members'], can_view_inspect() ? ['sure_inspections'] : [], can_edit_inspect() ? [] : ['sure_devices', 'sure_sales'], can_cost() ? ['sure_cost_sheets'] : []);
        case 'cost':
            return can_cost() ? ['sure_inspections', 'sure_cost_sheets', 'sure_cost_items', 'sure_cost_log', 'sure_files'] : [];
        case 'hr':
            return ['hr_tasks', 'hr_task_members', 'hr_leaves', 'hr_leave_quotas', 'hr_profiles', 'hr_history', 'hr_goals', 'sure_files', 'sure_settings'];
        case 'dashboard':
        case 'profit':
            return $mgr ? $sure : [];
        case 'settings':
            return can_view_sure() ? ['sure_options', 'sure_settings'] : [];
        case 'users':
            return $mgr ? ['users', 'user_permissions'] : [];
    }
    if (table_key_for_route($m) === null || !$sure) return [];
    return $m === 'devices' ? array_merge($sure, ['sure_ma_plans', 'sure_ma_visits']) : $sure;
}

/** รหัสความเปลี่ยนแปลงของข้อมูลในหน้า (จำนวนแถว + เวลาแก้ล่าสุดของแต่ละตาราง) · null = หน้านี้ไม่ติดตาม */
function live_fingerprint(string $route): ?string
{
    $tables = live_tables($route);
    if (!$tables) return null;
    $parts = [];
    foreach ($tables as $t) {
        switch ($t) {
            case 'notifications_me':
                $r = one('SELECT COUNT(*) AS n, MAX(id) AS m, SUM(read_at IS NULL) AS u FROM notifications WHERE user_id = ?', [current_user_id()]);
                break;
            case 'hr_task_members':
            case 'insp_role_members':
                $r = one('SELECT COUNT(*) AS n, MAX(created_at) AS m FROM ' . db_ident($t));
                break;
            case 'sure_cost_log':
                $r = one('SELECT COUNT(*) AS n, MAX(id) AS m FROM sure_cost_log');
                break;
            default:
                $r = one('SELECT COUNT(*) AS n, MAX(updated_at) AS m FROM ' . db_ident($t));
        }
        $parts[] = $t . ':' . implode(',', array_map('strval', $r ?: []));
    }
    return substr(hash('sha256', implode('|', $parts)), 0, 16);
}

/** id แจ้งเตือนล่าสุดของผู้ใช้ (จุดเริ่มนับแจ้งเตือนใหม่) */
function live_last_notification(): int
{
    $uid = current_user_id();
    return $uid ? (int) val('SELECT COALESCE(MAX(id), 0) FROM notifications WHERE user_id = ?', [$uid]) : 0;
}
