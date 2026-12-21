<?php
// รายการตัวเลือก & ค่าตั้งต้น (สเปก 7.6) — ดูได้ทุกคนที่มีสิทธิ์ SURE · แก้ได้ MANAGER เท่านั้น

function c_settings_index(): void
{
    require_sure_view();
    $rows = [];
    foreach (all('SELECT * FROM sure_options ORDER BY list_key, sort, id') as $r) $rows[$r['list_key']][] = $r;
    render('settings/index', ['title' => 'รายการตัวเลือก & ค่าตั้งต้น', 'rows' => $rows, 'canEdit' => is_manager()]);
}

function c_settings_post_add(): void
{
    $list = (string) post('list', '');
    option_add($list, $_POST['value'] ?? null, $_POST['sort'] ?? null);
    flash('success', 'เพิ่มตัวเลือกแล้ว');
    redirect('settings', [], 'list-' . $list);
}

function c_settings_post_update(): void
{
    $id = (int) post('id', 0);
    $list = option_row($id)['list_key'];
    option_update($id, $_POST['value'] ?? null, $_POST['sort'] ?? null);
    flash('success', 'บันทึกแล้ว');
    redirect('settings', [], 'list-' . $list);
}

function c_settings_post_delete(): void
{
    $id = (int) post('id', 0);
    $list = option_row($id)['list_key'];
    option_delete($id);
    flash('success', 'ลบตัวเลือกแล้ว');
    redirect('settings', [], 'list-' . $list);
}

function c_settings_post_vat(): void
{
    vat_set($_POST['vat'] ?? null);
    flash('success', 'บันทึกอัตรา VAT แล้ว');
    redirect('settings');
}

// ---------------------------------------------------------------- ตั้งค่า SURE (2.15) — GM คนเดียว

function c_settings_sure(): void
{
    require_gm();
    $members = [];
    foreach (array_keys(SURE_ROLES) as $role) $members[$role] = sure_role_members($role);
    $gmIds = ma_gm_ids();
    $people = array_diff_key(hr_member_options(), array_flip($gmIds)); // GM ทำได้เสมอ ไม่ต้องเลือก
    $load = [];
    foreach (all('SELECT uid, COUNT(DISTINCT dev) AS n FROM (SELECT owner_id AS uid, dev FROM sure_ma_plans WHERE owner_id IS NOT NULL UNION ALL SELECT user_id, dev FROM sure_ma_members) x GROUP BY uid') as $r) $load[$r['uid']] = (int) $r['n'];
    $unowned = all('SELECT p.dev, p.visits, p.ma_to FROM sure_ma_plans p WHERE p.owner_id IS NULL AND NOT EXISTS (SELECT 1 FROM sure_ma_members m WHERE m.dev = p.dev) ORDER BY p.dev LIMIT 50');
    render('settings/sure', ['title' => 'ตั้งค่า SURE', 'members' => $members, 'people' => $people, 'maLoad' => $load, 'unowned' => $unowned]);
}

/** GM เลือกคนเข้า / ออก ของงานในหมวด SURE */
function c_settings_post_sure_role(): void
{
    $role = (string) post('role', '');
    $res = sure_role_save($role, (array) ($_POST['members'] ?? []));
    $msg = 'บันทึก' . SURE_ROLES[$role]['title'] . ' แล้ว';
    if ($res['removed']) $msg .= ' — เอาออก ' . count($res['removed']) . ' คน' . ($res['unassigned'] ? ' (ถอดจากแผน MA ' . $res['unassigned'] . ' รายการ)' : '');
    flash('success', $msg);
    redirect('settings.sure', [], 'role-' . $role);
}
