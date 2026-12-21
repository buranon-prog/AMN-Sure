<?php
// ตั้งค่า LINE OA (GM เท่านั้น) — Channel secret / access token เก็บใน sure_settings และไม่แสดงกลับบนหน้าจอ

function c_line_index(): void
{
    line_require_feature();
    require_gm();
    render('line/settings', ['title' => 'ตั้งค่า LINE', 'linked' => (int) val('SELECT COUNT(*) FROM line_links WHERE line_user_id IS NOT NULL'),
        'users' => (int) val('SELECT COUNT(*) FROM users WHERE active = 1'), 'sent' => line_sent_this_month(),
        'failed' => (int) val("SELECT COUNT(*) FROM notifications WHERE line_status = 'failed' AND created_at >= ?", [date('Y-m-01 00:00:00')]),
        'webhook' => rtrim(base_url(), '/') . '/line-webhook.php']);
}

function c_line_post_save(): void
{
    line_require_feature();
    require_gm();
    $secret = s(post('channel_secret'));
    $token = s(post('channel_token'));
    if ($secret !== null) {
        if (!preg_match('/^[A-Za-z0-9]{20,64}$/', $secret)) throw new AppError('Channel secret ไม่ถูกต้อง (ตัวอักษรและตัวเลข 32 ตัว จาก LINE Developers)');
        setting_set('line_channel_secret', $secret);
    }
    if ($token !== null) {
        if (!preg_match('#^[A-Za-z0-9+/=._-]{40,400}$#', $token)) throw new AppError('Channel access token ไม่ถูกต้อง (คัดลอกแบบ long-lived จาก LINE Developers)');
        setting_set('line_channel_token', $token);
    }
    $oa = s(post('oa_id'));
    if ($oa !== null && !preg_match('/^@?[A-Za-z0-9._-]{3,30}$/', $oa)) throw new AppError('Basic ID ของ OA ไม่ถูกต้อง เช่น @amnsure');
    setting_set('line_oa_id', $oa);
    setting_set('line_enabled', post_bool('enabled') ? '1' : '0');
    flash('success', 'บันทึกการตั้งค่า LINE แล้ว');
    redirect('line');
}

/** ส่งข้อความทดสอบเข้า LINE ของ GM เอง */
function c_line_post_test(): void
{
    line_require_feature();
    require_gm();
    if (!line_configured()) throw new AppError('ยังตั้งค่าไม่ครบ หรือยังไม่ได้เปิดใช้งาน');
    $lineId = val('SELECT line_user_id FROM line_links WHERE user_id = ? AND line_user_id IS NOT NULL', [current_user_id()]);
    if (!$lineId) throw new AppError('บัญชีของคุณยังไม่ได้เชื่อม LINE — เชื่อมที่หน้า "ข้อมูลของฉัน & LINE" ก่อน');
    $err = line_push((string) $lineId, APP_NAME . ': ทดสอบการแจ้งเตือน ' . date('d/m/Y H:i'));
    if ($err !== null) throw new AppError('ส่งไม่สำเร็จ: ' . $err);
    flash('success', 'ส่งข้อความทดสอบเข้า LINE ของคุณแล้ว');
    redirect('line');
}
