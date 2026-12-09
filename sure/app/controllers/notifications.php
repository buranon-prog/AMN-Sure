<?php
// แจ้งเตือนของฉัน

function c_notifications_index(): void
{
    render('notifications/index', ['title' => 'แจ้งเตือน', 'rows' => my_notifications(200)]);
}

/** เปิดแจ้งเตือน: ทำเครื่องหมายว่าอ่านแล้ว แล้วไปหน้าที่เกี่ยวข้อง */
function c_notifications_post_open(): void
{
    $id = (int) post('id', 0);
    $n = one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$id, current_user_id()]);
    if (!$n) throw new NotFoundError('ไม่พบแจ้งเตือน');
    notifications_mark_read($id);
    if ($n['link'] && strpos($n['link'], '?r=') === 0) {
        header('Location: ' . notify_link_fix($n['link']), true, 303);
        throw new RedirectSignal();
    }
    redirect('notifications');
}

/** เปิดจากการแจ้งเตือนที่เด้งบนมือถือ (GET) — ทำเครื่องหมายว่าอ่านแล้ว แล้วไปหน้าที่เกี่ยวข้อง (หลุดจากระบบอยู่ → เข้าสู่ระบบแล้วกลับมาที่นี่) */
function c_notifications_go(): void
{
    $n = one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [(int) get('id', 0), current_user_id()]);
    if (!$n) redirect('notifications');
    notifications_mark_read((int) $n['id']);
    if ($n['link'] && strpos($n['link'], '?r=') === 0) {
        header('Location: ' . notify_link_fix($n['link']), true, 303);
        throw new RedirectSignal();
    }
    redirect('notifications');
}

function c_notifications_post_read_all(): void
{
    notifications_mark_read(null);
    flash('success', 'ทำเครื่องหมายว่าอ่านทั้งหมดแล้ว');
    redirect_back('notifications');
}
