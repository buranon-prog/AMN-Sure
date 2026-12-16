<?php
// Cost sheet — Service Engineer (2.10): กรอกรายการอุปกรณ์ / อะไหล่ / ปรับสภาพ (ไม่มีราคา) แล้วส่งให้ Manager ใส่ราคา

function c_secost_index(): void
{
    require_se_cost();
    $tab = get('tab') === 'done' ? 'done' : 'todo';
    render('secost/list', ['title' => 'Cost sheet (Service Engineer)', 'tab' => $tab, 'rows' => se_list($tab), 'todo' => se_todo_count()]);
}

function c_secost_edit(): void
{
    $id = (int) get('id', 0);
    $i = se_require($id);
    $items = se_items($id);
    $edit = se_can_edit($i);
    // ยังไม่เคยบันทึกงานปรับสภาพ → ใส่รายการเริ่มต้นให้ในฟอร์ม (ลบชื่อออกได้)
    if ($edit && !$items['refurb'] && !$items['acc'] && !$items['part']) $items['refurb'] = se_default_refurb();
    render('secost/edit', ['title' => 'Cost sheet (Service Engineer) ' . $i['code'], 'i' => $i, 'items' => $items, 'edit' => $edit,
        'seByName' => !empty($i['se_submitted_by']) ? user_name($i['se_submitted_by']) : null]);
}

function c_secost_post_save(): void
{
    $id = (int) post('id', 0);
    se_save($id, $_POST);
    if (post('submit') === '1') {
        se_submit($id);
        flash('success', 'ส่งรายการแล้ว — แจ้ง Manager ให้ใส่ราคาแล้ว');
        redirect('secost.edit', ['id' => $id]);
    }
    flash('success', 'บันทึกแล้ว (ยังไม่ส่ง) — กรอกต่อได้ เสร็จแล้วกด "บันทึกและส่งให้ Manager"');
    redirect('secost.edit', ['id' => $id]);
}
