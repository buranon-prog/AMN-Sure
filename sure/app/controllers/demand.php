<?php
// ความต้องการของลูกค้า (2.9) — ทุกคนเห็น · ผู้บันทึกที่ GM แต่งตั้ง + GM เพิ่ม / แก้ / ลบ

function c_demand_index(): void
{
    require_inspect_view();
    $q = (string) get('q', '');
    $canManage = can_manage_demands();
    $edit = null;
    if ($canManage && ($id = (int) get('id', 0)) > 0) $edit = demand_find($id);
    render('demand/index', ['title' => 'ความต้องการลูกค้า', 'rows' => demand_list($q), 'q' => $q, 'canManage' => $canManage, 'edit' => $edit,
        'showForm' => $canManage && ($edit !== null || get('new') === '1'), 'admins' => demand_admins()]);
}

function c_demand_post_save(): void
{
    $id = (int) post('id', 0) ?: null;
    demand_save($id, $_POST);
    flash('success', $id ? 'แก้ไขความต้องการลูกค้าแล้ว' : 'บันทึกความต้องการลูกค้าแล้ว — ทุกคนเห็นในหน้านี้');
    redirect('demand');
}

function c_demand_post_delete(): void
{
    $d = demand_delete((int) post('id', 0));
    flash('success', 'ลบความต้องการ ' . $d['device'] . ' (' . $d['clinic'] . ') แล้ว');
    redirect('demand');
}

/** GM แต่งตั้งผู้บันทึก (ฟอร์มอยู่ในหน้า ตั้งค่าเครื่องมือสอง) */
function c_demand_post_admins(): void
{
    demand_admins_set((array) ($_POST['admins'] ?? []));
    flash('success', 'บันทึกผู้บันทึกความต้องการลูกค้าแล้ว — คนที่เพิ่มใหม่ได้รับแจ้งเตือน');
    redirect('cost.settings', [], 'demand-admins');
}
