<?php
// แผน MA (2.12) — หน้า "นัด MA" + ปุ่มในหน้าเครื่อง (วางแผน / ยืนยัน / เลื่อน / เข้าแล้ว)

/** หน้านัด MA: ?dev= = แผนของเครื่องนั้น · ไม่ระบุ = นัดของฉัน / ทั้งหมด (คนที่ดู SURE ได้) */
function c_ma_index(): void
{
    // 2.15: เห็นเฉพาะ GM + ผู้ดูแลนัด MA ที่ GM เลือก (ตั้งค่า SURE)
    if (!can_ma()) throw new ForbiddenError('นัด MA เห็นได้เฉพาะ GM และผู้ดูแลนัด MA ที่ GM เลือก');
    $dev = s(get('dev'));
    if ($dev !== null) {
        $plan = ma_plan($dev);
        $row = ds()['D'][$dev] ?? null;
        if (!$row) throw new NotFoundError('ไม่พบเครื่อง ' . $dev);
        // ผู้รับผิดชอบที่ไม่มีสิทธิ์ดู SURE เห็นได้เฉพาะแผน MA ของเครื่องที่ตัวเองรับผิดชอบ
        if (!can_view_sure() && !is_gm() && !in_array((string) current_user_id(), ma_people($plan), true)) throw new ForbiddenError('ดูได้เฉพาะผู้รับผิดชอบ MA ของเครื่องนี้');
        if (can_view_sure()) redirect('devices.edit', ['id' => $dev], 'ma');
        render('ma/device', ['title' => 'แผน MA ' . $dev, 'dev' => $dev, 'devRow' => $row, 'plan' => $plan, 'visits' => ma_visits($dev),
            'defaults' => ma_defaults($dev), 'people' => ma_staff_options()]);
        return;
    }
    $all = can_view_sure() && get('who') === 'all';
    $owner = $all ? null : current_user_id();
    $days = (int) get('days', 60);
    if (!in_array($days, [7, 30, 60, 180, 365], true)) $days = 60;
    $rows = ma_upcoming($owner, $days);
    $ds = ds();
    foreach ($rows as &$r) $r['devrow'] = $ds['D'][$r['dev']] ?? null;
    unset($r);
    render('ma/index', ['title' => 'นัด MA', 'rows' => $rows, 'all' => $all, 'days' => $days, 'canAll' => can_view_sure(),
        'noOwner' => $all ? ma_unowned_count() : 0]);
}

function c_ma_post_plan(): void
{
    $dev = (string) post('dev', '');
    ma_plan_save($dev, $_POST);
    flash('success', 'บันทึกแผน MA ของ ' . $dev . ' แล้ว — ประมาณวันเข้า MA ให้แล้ว แก้ / เลื่อนแต่ละครั้งได้');
    redirect('devices.edit', ['id' => $dev], 'ma');
}

function c_ma_post_delete(): void
{
    $dev = (string) post('dev', '');
    ma_plan_delete($dev);
    flash('success', 'ลบแผน MA ของ ' . $dev . ' แล้ว');
    redirect('devices.edit', ['id' => $dev], 'ma');
}

function c_ma_post_move(): void
{
    $r = ma_visit_move((int) post('id', 0), $_POST);
    flash('success', $r['moved'] ? 'เลื่อนนัด MA ครั้งที่ ' . $r['seq'] . ' เป็น ' . d($r['date']) . ' แล้ว' : 'บันทึกวันนัด MA ครั้งที่ ' . $r['seq'] . ' แล้ว');
    redirect_back('ma');
}

function c_ma_post_done(): void
{
    ma_visit_done((int) post('id', 0), $_POST);
    flash('success', 'บันทึกว่าเข้า MA แล้ว');
    redirect_back('ma');
}

function c_ma_post_undo(): void
{
    ma_visit_undo((int) post('id', 0));
    flash('success', 'ยกเลิกการบันทึกว่าเข้า MA แล้ว');
    redirect_back('ma');
}
