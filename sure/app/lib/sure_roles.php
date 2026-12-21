<?php
// ตั้งค่า SURE (2.15) — GM คนเดียวเลือกคนเข้า / ออก สำหรับงานในหมวด SURE ที่ต้องกำหนดสิทธิ์
// เพิ่มงานใหม่ได้โดยเพิ่ม role ใน SURE_ROLES (ไม่ต้องเปลี่ยนฐานข้อมูล)

const SURE_ROLES = [
    'ma' => [
        'title' => 'ผู้ดูแลนัด MA',
        'desc' => 'คนที่เลือก: เห็นเมนู SURE › นัด MA และแผน MA ในหน้าเครื่อง · GM เลือกเป็นผู้รับผิดชอบ / ผู้รับผิดชอบร่วมของแต่ละเครื่องได้ · ไม่ได้เลือก = ไม่เห็นนัด MA (ซ่อนไว้)',
        'remove_note' => 'คนที่เอาออกจะไม่เห็นนัด MA และถูกถอดจากแผน MA ที่รับผิดชอบอยู่',
    ],
];

/** คนในตำแหน่ง [user_id => ชื่อ] (เฉพาะบัญชีที่ใช้งานอยู่) */
function sure_role_members(string $role): array
{
    $out = [];
    try {
        foreach (all('SELECT r.user_id, u.name FROM sure_role_members r JOIN users u ON u.id = r.user_id WHERE r.role = ? AND u.active = 1 ORDER BY u.name', [$role]) as $r) $out[$r['user_id']] = $r['name'];
    } catch (PDOException $e) {
        // ก่อนอัปเกรดฐานข้อมูลรุ่น 16
    }
    return $out;
}

function sure_has_role(string $role, ?string $uid = null): bool
{
    $uid = $uid ?? current_user_id();
    if ($uid === null) return false;
    if (!isset($GLOBALS['__SURE_ROLES'][$role])) $GLOBALS['__SURE_ROLES'][$role] = sure_role_members($role);
    return isset($GLOBALS['__SURE_ROLES'][$role][$uid]);
}

/** GM เลือกคนในตำแหน่ง (แทนทั้งชุด) → ['added' => [...], 'removed' => [...]] */
function sure_role_set(string $role, array $ids): array
{
    require_gm();
    if (!isset(SURE_ROLES[$role])) throw new NotFoundError('ไม่พบการตั้งค่านี้');
    $valid = hr_member_options();
    $want = [];
    foreach ($ids as $uid) {
        $uid = (string) $uid;
        if ($uid === '') continue;
        if (!isset($valid[$uid])) throw new AppError('เลือกจากรายชื่อพนักงานที่ใช้งานอยู่เท่านั้น');
        $want[$uid] = true;
    }
    if (count($want) > 200) throw new AppError('เลือกได้ไม่เกิน 200 คน');
    $res = tx(function () use ($role, $want) {
        $have = array_column(all('SELECT user_id FROM sure_role_members WHERE role = ?', [$role]), 'user_id', 'user_id');
        $removed = array_keys(array_diff_key($have, $want));
        $added = array_keys(array_diff_key($want, $have));
        foreach ($removed as $uid) q('DELETE FROM sure_role_members WHERE role = ? AND user_id = ?', [$role, $uid]);
        foreach ($added as $uid) q('INSERT INTO sure_role_members (role, user_id, created_at, created_by) VALUES (?, ?, ?, ?)', [$role, $uid, now6(), current_user_id()]);
        return ['added' => $added, 'removed' => $removed];
    });
    unset($GLOBALS['__SURE_ROLES'][$role]);
    return $res;
}

/**
 * GM บันทึกคนในตำแหน่ง + ผลต่อเนื่องของแต่ละงาน — ['added', 'removed', 'unassigned']
 * ma: คนที่เอาออกถูกถอดจากผู้รับผิดชอบ / ผู้รับผิดชอบร่วมทุกแผน · คนที่เพิ่มใหม่ได้รับแจ้งเตือน
 */
function sure_role_save(string $role, array $ids): array
{
    $res = sure_role_set($role, $ids) + ['unassigned' => 0];
    if ($role === 'ma') {
        $res['unassigned'] = ma_unassign($res['removed']);
        foreach ($res['added'] as $uid) {
            if ((string) $uid !== (string) current_user_id()) notify((string) $uid, 'ma', 'คุณเป็นผู้ดูแลนัด MA แล้ว', 'เห็นเมนู SURE › นัด MA · GM จะเลือกคุณเป็นผู้รับผิดชอบนัด MA ของแต่ละเครื่อง', ['ma', []]);
        }
    }
    return $res;
}
