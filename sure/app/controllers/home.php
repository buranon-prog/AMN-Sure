<?php
// หน้าแรกของทุกคน: แจ้งเตือน งานของฉัน และเรื่องที่รอให้ตัวเองดำเนินการ (อนุมัติลา / อนุมัติราคา / งานตรวจเครื่อง)

function c_home_index(): void
{
    $u = current_user();
    $uid = $u['id'];
    $waiting = [];
    if (is_gm()) {
        $n = (int) val("SELECT COUNT(*) FROM hr_leaves l JOIN users u ON u.id = l.user_id WHERE l.status = 'pending' AND u.role = ?", [ROLE_EMPLOYEE]);
        if ($n) $waiting[] = ['ใบลารออนุมัติ', $n, url('hr.leave', ['status' => 'pending']), 'sun'];
    }
    if (can_cost()) {
        $n = (int) val("SELECT COUNT(*) FROM sure_cost_sheets WHERE status = 'submitted'");
        if ($n) $waiting[] = ['Cost sheet รออนุมัติราคา', $n, url('cost', ['status' => 'submitted']), 'calc'];
    }
    if (can_cost()) {
        $n = cost_unsigned_count();
        if ($n) $waiting[] = ['Cost sheet อนุมัติแล้ว รอแนบเอกสารที่เซ็น', $n, url('cost', ['status' => 'approved', 'signed' => '0']), 'upload'];
    }
    if (can_cost()) {
        $n = (int) val("SELECT COUNT(*) FROM sure_inspections WHERE status = 'ready'");
        if ($n) $waiting[] = ['งาน Inspect พร้อมทำ Cost sheet', $n, url('cost', ['status' => 'ready']), 'calc'];
    }
    if (can_se_cost()) {
        $n = se_todo_count();
        if ($n) $waiting[] = ['รอกรอกรายการ Cost sheet (Service Engineer)', $n, url('secost'), 'wrench'];
    }
    if (can_view_inspect()) {
        $n = insp_waiting_for($uid);
        if ($n) $waiting[] = ['งาน Inspect ที่รอขั้นของฉัน', $n, url('inspect', ['mine' => 1]), 'clipboard'];
    }
    // 2.12: นัด MA ที่ตัวเองรับผิดชอบ (เลยกำหนด + 30 วันข้างหน้า)
    $ma = can_ma() ? ma_upcoming($uid, 30) : [];
    $maSoon = count(array_filter($ma, function ($m) { return $m['plan_date'] <= add_days(today(), MA_REMIND_DAYS); }));
    if ($maSoon) $waiting[] = ['นัด MA ของฉัน ภายใน ' . MA_REMIND_DAYS . ' วัน', $maSoon, url('ma', ['days' => 7]), 'wrench'];
    render('home/index', [
        'ma' => array_slice($ma, 0, 5),
        'title' => 'หน้าแรก',
        'notes' => my_notifications(8, true),
        'tasks' => hr_open_tasks($uid, 7),
        'waiting' => $waiting,
        'visits' => all("SELECT id, code, clinic, visit_date FROM sure_inspections WHERE engineer_id = ? AND cancelled_at IS NULL AND visit_date >= ? AND sent_at IS NULL ORDER BY visit_date LIMIT 5", [$uid, today()]),
    ]);
}
