<?php
// HR: ภาพรวม/Dashboard · ข้อมูลพนักงาน + เอกสาร + LINE · การลา · งาน & ปฏิทิน · Goal/KPI
// ทุกคนเห็นของตัวเอง · GM เลือกดูของทุกคนด้วย ?user= และมีหน้า "ภาพรวมทุกคน"

function hr_period_param(): string
{
    $p = (string) get('period', date('Y-m'));
    hr_period_range($p);
    return $p;
}

/** ภาพรวมของฉัน: ตัวเลขรายเดือน/รายปี + Goal/KPI */
function c_hr_index(): void
{
    $uid = hr_target_user();
    $period = hr_period_param();
    // Manager / GM (outsource): เห็นภาพรวมงานของตัวเองได้ แต่ไม่มี Goal / KPI และวันลา
    $isStaff = hr_is_staff($uid);
    [$from, $to] = hr_period_range($period);
    $metrics = hr_metrics($uid, $from, $to);
    $goals = $isStaff ? hr_goals($uid, $period) : [];
    // goal รายปีแสดงในหน้ารายเดือนด้วย (เทียบกับยอดทั้งปี)
    $yearGoals = $isStaff && strlen($period) === 7 ? hr_goals($uid, substr($period, 0, 4)) : [];
    $yearMetrics = $yearGoals ? hr_metrics($uid, ...hr_period_range(substr($period, 0, 4))) : null;
    render('hr/index', ['title' => 'ภาพรวม HR', 'uid' => $uid, 'isStaff' => $isStaff, 'person' => hr_require_see($uid), 'profile' => hr_profile($uid), 'period' => $period,
        'metrics' => $metrics, 'goals' => $goals, 'yearGoals' => $yearGoals, 'yearMetrics' => $yearMetrics,
        'monthly' => strlen($period) === 4 ? hr_monthly_series($uid, $period) : null, 'people' => is_gm() ? hr_people() : []]);
}

/** ตัวเลขรายเดือนของทั้งปี (ตารางในหน้ารายปี) */
function hr_monthly_series(string $uid, string $year): array
{
    $out = [];
    for ($mo = 1; $mo <= 12; $mo++) {
        $p = $year . '-' . str_pad((string) $mo, 2, '0', STR_PAD_LEFT);
        $out[$p] = hr_metrics($uid, ...hr_period_range($p));
    }
    return $out;
}

/** GM: สรุปของทุกคนในรอบที่เลือก */
function c_hr_team(): void
{
    require_gm();
    $period = hr_period_param();
    [$from, $to] = hr_period_range($period);
    $rows = [];
    // ทุกคน — Manager / GM (outsource) แยกตารางไว้ด้านล่าง และไม่นับ Goal / KPI และวันลา
    foreach (all('SELECT u.id, u.name, u.role, u.is_gm, p.position FROM users u LEFT JOIN hr_profiles p ON p.user_id = u.id WHERE u.active = 1 ORDER BY u.role = ?, u.name', [ROLE_MANAGER]) as $u) {
        $m = hr_metrics($u['id'], $from, $to);
        $goals = $u['role'] === ROLE_EMPLOYEE ? hr_goals($u['id'], $period) : [];
        $hit = 0;
        foreach ($goals as $g) {
            $a = hr_goal_actual($g, $m);
            if ($a !== null && (float) $g['target'] > 0 && $a >= (float) $g['target']) $hit++;
        }
        $rows[] = $u + ['m' => $m, 'goals' => count($goals), 'hit' => $hit];
    }
    render('hr/team', ['title' => 'ภาพรวมทุกคน', 'rows' => $rows, 'period' => $period,
        'pendingLeaves' => (int) val("SELECT COUNT(*) FROM hr_leaves l JOIN users u ON u.id = l.user_id WHERE l.status = 'pending' AND u.role = ?", [ROLE_EMPLOYEE])]);
}

// ---------------------------------------------------------------- ข้อมูลพนักงาน + เอกสาร + LINE

function c_hr_employee(): void
{
    $uid = hr_target_user();
    $isStaff = hr_is_staff($uid); // Manager / GM: ไม่มีส่วนวันลา
    render('hr/profile', ['title' => 'ข้อมูลพนักงาน', 'uid' => $uid, 'isStaff' => $isStaff, 'person' => hr_require_see($uid), 'p' => hr_profile($uid),
        'history' => hr_history($uid), 'docs' => hr_docs($uid), 'people' => is_gm() ? hr_people() : [],
        'line' => line_link_row($uid), 'balance' => hr_leave_balance($uid, (int) date('Y')), 'quotaOwn' => hr_leave_quota_overrides($uid, (int) date('Y')),
        'quotaDefaults' => leave_quota_defaults(), 'leaveTypes' => option_values('leavetype')]);
}

function c_hr_post_employee(): void
{
    $uid = (string) post('user', current_user_id());
    hr_save_profile($uid, $_POST);
    flash('success', 'บันทึกข้อมูลพนักงานแล้ว');
    redirect('hr.employee', ['user' => $uid === current_user_id() ? null : $uid]);
}

function c_hr_post_history(): void
{
    $uid = (string) post('user', '');
    hr_add_history($uid, $_POST);
    flash('success', 'เพิ่มประวัติการทำงานแล้ว');
    redirect('hr.employee', ['user' => $uid === current_user_id() ? null : $uid], 'history');
}

function c_hr_post_history_delete(): void
{
    $uid = (string) post('user', '');
    hr_delete_history((int) post('id', 0));
    flash('success', 'ลบประวัติแล้ว');
    redirect('hr.employee', ['user' => $uid === current_user_id() ? null : $uid], 'history');
}

function c_hr_post_doc(): void
{
    $uid = (string) post('user', current_user_id());
    hr_upload_doc($uid, 'file', $_POST);
    flash('success', 'อัปโหลดเอกสารแล้ว');
    redirect('hr.employee', ['user' => $uid === current_user_id() ? null : $uid], 'docs');
}

/** รูปโปรไฟล์ (URL มี ?v=รหัสไฟล์ → เก็บไว้ในเบราว์เซอร์ได้ 1 วัน เปลี่ยนรูปแล้ว URL เปลี่ยนตาม) */
function c_hr_avatar(): void
{
    file_send(avatar_require((string) get('u', '')), true, 86400);
}

function c_hr_post_avatar(): void
{
    $uid = (string) post('user', current_user_id());
    avatar_save($uid);
    flash('success', 'เปลี่ยนรูปโปรไฟล์แล้ว');
    redirect('hr.employee', ['user' => $uid === current_user_id() ? null : $uid]);
}

function c_hr_post_avatar_delete(): void
{
    $uid = (string) post('user', current_user_id());
    avatar_delete($uid);
    flash('success', 'ลบรูปโปรไฟล์แล้ว');
    redirect('hr.employee', ['user' => $uid === current_user_id() ? null : $uid]);
}

function c_hr_doc(): void
{
    $f = hr_doc_require((int) get('f', 0));
    file_send($f, in_array($f['mime'], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true) && get('dl') !== '1');
}

function c_hr_post_doc_delete(): void
{
    $f = hr_doc_require((int) post('f', 0));
    hr_delete_doc((int) $f['id']);
    flash('success', 'ลบเอกสารแล้ว');
    redirect('hr.employee', ['user' => $f['owner_id'] === current_user_id() ? null : $f['owner_id']], 'docs');
}

function c_hr_post_line_code(): void
{
    line_require_feature();
    if (!line_configured()) throw new AppError('ยังไม่ได้ตั้งค่า LINE OA — แจ้ง GM');
    $code = line_new_code();
    flash('success', 'รหัสผูก LINE ของคุณ: ' . $code . ' — พิมพ์ส่งในแชท LINE OA ภายใน ' . LINE_CODE_MINUTES . ' นาที');
    redirect('hr.employee', [], 'line');
}

function c_hr_post_line_unlink(): void
{
    line_require_feature();
    line_unlink((string) current_user_id());
    flash('success', 'ยกเลิกการเชื่อม LINE แล้ว');
    redirect('hr.employee', [], 'line');
}

// ---------------------------------------------------------------- การลา

function c_hr_leave(): void
{
    $status = s(get('status'));
    if ($status !== null && !isset(LEAVE_STATUS[$status])) $status = null;
    $year = (int) get('year', date('Y'));
    if (is_gm()) {
        $want = s(get('user'));
        $rows = hr_leaves($want, $status, $year);
        $uid = (string) current_user_id();
    } else {
        $uid = (string) current_user_id();
        $rows = hr_leaves($uid, $status, $year);
    }
    // GM: สิทธิ์วันลาของเจ้าของใบลาที่รออนุมัติ (ดูว่าเกินโควตาไหม)
    $pendingBalance = [];
    if (is_gm()) {
        foreach ($rows as $l) {
            $k = $l['user_id'] . '|' . substr($l['start_date'], 0, 4);
            if ($l['status'] === 'pending' && !isset($pendingBalance[$k])) $pendingBalance[$k] = hr_leave_balance($l['user_id'], (int) substr($l['start_date'], 0, 4));
        }
    }
    render('hr/leave', ['title' => 'การลา', 'rows' => $rows, 'status' => $status, 'year' => $year, 'people' => is_gm() ? hr_staff_people() : [], 'isStaff' => hr_is_staff((string) current_user_id()),
        'balance' => hr_leave_balance((string) current_user_id(), $year), 'types' => option_values('leavetype'),
        'quotaDefaults' => leave_quota_defaults(), 'pendingBalance' => $pendingBalance]);
}

function c_hr_post_leave(): void
{
    $id = hr_leave_request($_POST);
    $l = hr_leave_find($id);
    flash('success', is_gm() ? 'บันทึกการลาแล้ว' : 'ส่งใบลาแล้ว — รอ GM อนุมัติ');
    $b = hr_leave_balance($l['user_id'], (int) substr($l['start_date'], 0, 4))[$l['type']] ?? null;
    if ($b && $b['quota'] !== null && $b['used'] + $b['pending'] > $b['quota']) {
        flash('warning', $l['type'] . ' เกินโควตาปีนี้ ' . rtrim(rtrim(number_format($b['used'] + $b['pending'] - $b['quota'], 1), '0'), '.') . ' วัน (โควตา '
            . rtrim(rtrim(number_format($b['quota'], 1), '0'), '.') . ' วัน) — GM จะเห็นตอนพิจารณาอนุมัติ');
    }
    redirect('hr.leave');
}

/** GM: โควตาวันลาเริ่มต้นของทุกคน (ต่อปี) */
function c_hr_post_leave_defaults(): void
{
    leave_quota_set_defaults((array) ($_POST['qt'] ?? []), (array) ($_POST['qd'] ?? []));
    flash('success', 'บันทึกโควตาวันลาเริ่มต้นแล้ว');
    redirect('hr.leave', [], 'quota');
}

/** GM: โควตาวันลาเฉพาะคน (ว่าง = ใช้ค่าเริ่มต้น) */
function c_hr_post_leave_quota(): void
{
    $uid = (string) post('user', '');
    hr_leave_quota_save($uid, (int) post('year', date('Y')), (array) ($_POST['qt'] ?? []), (array) ($_POST['qd'] ?? []));
    flash('success', 'บันทึกโควตาวันลาของ ' . user_name($uid) . ' แล้ว');
    redirect('hr.employee', ['user' => $uid === current_user_id() ? null : $uid], 'leave');
}

function c_hr_post_leave_cancel(): void
{
    hr_leave_cancel((int) post('id', 0));
    flash('success', 'ยกเลิกใบลาแล้ว');
    redirect_back('hr.leave');
}

/** 2.12: GM ลบรายการลา */
function c_hr_post_leave_delete(): void
{
    $l = hr_leave_delete((int) post('id', 0));
    flash('success', 'ลบรายการลาของ ' . $l['name'] . ' (' . $l['type'] . ' ' . d($l['start_date']) . ') แล้ว');
    redirect_back('hr.leave');
}

function c_hr_post_leave_decide(): void
{
    $approve = post('decision') === 'approve';
    hr_leave_decide((int) post('id', 0), $approve, post('note'));
    flash('success', $approve ? 'อนุมัติแล้ว' : 'ไม่อนุมัติ — แจ้งผู้ลาแล้ว');
    redirect_back('hr.leave');
}

// ---------------------------------------------------------------- งาน & ปฏิทิน

function c_hr_tasks(): void
{
    $all = is_gm() && get('user') === 'all';
    $uid = $all ? null : hr_target_user();
    $month = (string) get('month', date('Y-m'));
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $month = date('Y-m');
    [$from, $to] = hr_period_range($month);
    $edit = null;
    if (($id = (int) get('id', 0)) > 0) {
        $edit = hr_task_find($id);
        $month = substr($edit['due_date'], 0, 7);
        [$from, $to] = hr_period_range($month);
        // งานที่ร่วมรับผิดชอบ: เปิดในปฏิทินของตัวเอง · งานของคนอื่น (GM): เปิดในปฏิทินของเจ้าของงาน
        if (!$all && $edit['user_id'] !== $uid && !isset($edit['members'][$uid])) $uid = $edit['user_id'];
    }
    render('hr/tasks', ['title' => 'งาน & ปฏิทิน', 'uid' => $uid, 'all' => $all, 'month' => $month, 'events' => hr_calendar($uid, $month),
        'holidays' => hr_holidays_between($from, $to), 'canHolidays' => can_manage_holidays(),
        'tasks' => hr_tasks($uid, $from, $to), 'edit' => $edit, 'showForm' => $edit !== null || get('new') === '1', 'people' => is_gm() ? hr_people() : [],
        'memberOptions' => hr_member_options(), 'assignPeople' => hr_member_options()]);
}

function c_hr_post_task(): void
{
    $id = (int) post('id', 0) ?: null;
    $tid = hr_task_save($id, $_POST);
    $t = hr_task_find($tid);
    flash('success', $id ? 'บันทึกงานแล้ว' : ($t['user_id'] === current_user_id() ? 'เพิ่มงานแล้ว' : 'สั่งงานให้ ' . $t['name'] . ' แล้ว — แจ้งเตือนเจ้าของงานแล้ว'));
    redirect('hr.tasks', ['month' => substr($t['due_date'], 0, 7), 'user' => $t['user_id'] === current_user_id() ? null : $t['user_id']]);
}

/** 2.8: คนในงานกดสถานะของตัวเอง — doing = "บันทึกงาน" (รับทราบ) · done = "เสร็จแล้ว" · undo = ยกเลิกเสร็จ */
function c_hr_post_task_status(): void
{
    $action = ['doing' => 'ack', 'ack' => 'ack', 'done' => 'done', 'undo' => 'undo'][(string) post('status', '')] ?? '';
    $r = hr_task_mark((int) post('id', 0), $action);
    if ($action === 'ack') {
        flash('success', 'บันทึกงานแล้ว — สถานะของคุณ: กำลังทำ');
    } elseif ($action === 'done') {
        flash('success', $r['status'] === 'done' ? 'เสร็จงานแล้ว 🎉' : 'บันทึกว่าคุณทำเสร็จแล้ว — รอผู้ร่วมงานอีก ' . $r['left'] . ' คนกดเสร็จ');
    } else {
        flash('success', 'ยกเลิกสถานะเสร็จแล้ว — สถานะของคุณกลับเป็น กำลังทำ');
    }
    redirect_back('hr.tasks');
}

function c_hr_post_task_delete(): void
{
    hr_task_delete((int) post('id', 0));
    flash('success', 'ลบงานแล้ว');
    redirect('hr.tasks');
}

// ---------------------------------------------------------------- วันหยุดบริษัท (2.8)

function c_hr_holidays(): void
{
    $year = (int) get('year', date('Y'));
    if ($year < 2000 || $year > 2100) $year = (int) date('Y');
    $edit = null;
    if (($id = (int) get('id', 0)) > 0 && can_manage_holidays()) {
        $edit = one('SELECT * FROM hr_holidays WHERE id = ?', [$id]);
        if (!$edit) throw new NotFoundError('ไม่พบวันหยุด');
        $year = (int) substr($edit['holiday_date'], 0, 4);
    }
    render('hr/holidays', ['title' => 'วันหยุดบริษัท', 'year' => $year, 'rows' => hr_holidays_year($year), 'edit' => $edit,
        'canManage' => can_manage_holidays(), 'admins' => hr_holiday_admins(), 'people' => is_gm() ? hr_member_options() : []]);
}

function c_hr_post_holiday(): void
{
    $id = (int) post('id', 0) ?: null;
    $n = hr_holiday_save($id, $_POST);
    $date = (string) post('holiday_date', '');
    flash('success', $id ? 'แก้วันหยุดแล้ว' : 'เพิ่มวันหยุด ' . $n . ' วันแล้ว — ขึ้นในปฏิทินของทุกคน และแจ้งเตือนทุกคน 1 วันก่อนหยุด');
    redirect('hr.holidays', ['year' => preg_match('/^\d{4}/', $date) ? substr($date, 0, 4) : date('Y')]);
}

function c_hr_post_holiday_delete(): void
{
    $h = hr_holiday_delete((int) post('id', 0));
    flash('success', 'ลบวันหยุด ' . $h['name'] . ' (' . d($h['holiday_date']) . ') แล้ว');
    redirect('hr.holidays', ['year' => substr($h['holiday_date'], 0, 4)]);
}

function c_hr_post_holiday_admins(): void
{
    hr_holiday_admins_set((array) ($_POST['admins'] ?? []));
    flash('success', 'บันทึกผู้ดูแลวันหยุดแล้ว');
    redirect('hr.holidays');
}

// ---------------------------------------------------------------- Goal / KPI (GM)

function c_hr_post_goal(): void
{
    $id = (int) post('id', 0) ?: null;
    hr_goal_save($id, $_POST);
    flash('success', 'บันทึกเป้าหมายแล้ว');
    $uid = (string) post('user_id', '');
    redirect('hr', ['user' => $uid === current_user_id() ? null : $uid, 'period' => post('period')], 'goals');
}

function c_hr_post_goal_delete(): void
{
    hr_goal_delete((int) post('id', 0));
    flash('success', 'ลบเป้าหมายแล้ว');
    redirect_back('hr');
}
