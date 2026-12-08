<?php
// หน้าแรกของทุกคน: แจ้งเตือน งานของฉัน และเรื่องที่รอให้ตัวเองดำเนินการ (อนุมัติลา / อนุมัติราคา / งานตรวจเครื่อง)

function c_home_index(): void
{
    $u = current_user();
    $uid = $u['id'];
    $waiting = [];
    if (is_gm()) {
        $n = (int) val("SELECT COUNT(*) FROM hr_leaves WHERE status = 'pending'");
        if ($n) $waiting[] = ['ใบลารออนุมัติ', $n, url('hr.leave', ['status' => 'pending'])];
    }
    if (is_cost_approver()) {
        $n = (int) val("SELECT COUNT(*) FROM sure_cost_sheets WHERE status = 'submitted'");
        if ($n) $waiting[] = ['Cost sheet รออนุมัติราคา', $n, url('cost', ['status' => 'submitted'])];
    }
    if (is_cost_approver() || is_gm()) {
        $n = cost_unsigned_count();
        if ($n) $waiting[] = ['Cost sheet อนุมัติแล้ว รอแนบเอกสารที่เซ็น', $n, url('cost', ['status' => 'approved', 'signed' => '0'])];
    }
    if (is_manager()) {
        $n = (int) val("SELECT COUNT(*) FROM sure_inspections WHERE status = 'ready'");
        if ($n) $waiting[] = ['งาน Inspect พร้อมทำ Cost sheet', $n, url('cost', ['status' => 'ready'])];
    }
    if (can_view_inspect()) {
        $n = (int) val("SELECT COUNT(*) FROM sure_inspections WHERE engineer_id = ? AND status = 'visit'", [$uid]);
        if ($n) $waiting[] = ['งานตรวจเครื่องที่มอบหมายให้ฉัน', $n, url('inspect', ['mine' => 1])];
    }
    render('home/index', [
        'title' => 'หน้าแรก',
        'notes' => my_notifications(8, true),
        'tasks' => hr_open_tasks($uid, 7),
        'waiting' => $waiting,
        'visits' => all("SELECT id, code, clinic, visit_date FROM sure_inspections WHERE engineer_id = ? AND cancelled_at IS NULL AND visit_date >= ? AND drive_link IS NULL ORDER BY visit_date LIMIT 5", [$uid, today()]),
    ]);
}
