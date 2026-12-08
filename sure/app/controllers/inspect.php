<?php
// เครื่องมือสอง: งาน Inspect — ผู้รับผิดชอบประจำตำแหน่ง (GM ใส่) กรอกได้ทุกขั้น · Manager ทำได้ทุกอย่าง + ลบงาน
// คนอื่นเห็นแค่แคตตาล็อกเครื่อง (ชื่อเครื่อง ยี่ห้อ รุ่น ปีผลิต ของเครื่องที่ตรวจเสร็จแล้วและยังอยู่ในสต็อก)

function c_inspect_index(): void
{
    require_inspect_view();
    if (!can_edit_inspect()) {
        $q = (string) get('q', '');
        render('inspect/catalog', ['title' => 'แคตตาล็อกเครื่อง', 'rows' => insp_catalog(['q' => $q]), 'q' => $q]);
        return;
    }
    $f = ['status' => (string) get('status', 'open'), 'q' => (string) get('q', ''), 'year' => (string) get('year', ''), 'mine' => (string) get('mine', '')];
    $years = array_column(all('SELECT DISTINCT year FROM sure_inspections ORDER BY year DESC'), 'year');
    render('inspect/list', ['title' => 'งาน Inspect', 'rows' => insp_list($f), 'f' => $f, 'years' => $years]);
}

function c_inspect_new(): void
{
    require_inspect_edit();
    $year = (int) substr(sure_today(), 0, 4);
    render('inspect/new', ['title' => 'รับแจ้ง Inspect', 'nextCode' => insp_code(insp_next_seq($year), $year), 'customers' => insp_customer_options()]);
}

function c_inspect_post_create(): void
{
    $id = insp_create($_POST);
    flash('success', 'รับแจ้งแล้ว รหัส ' . val('SELECT code FROM sure_inspections WHERE id = ?', [$id]));
    redirect('inspect.view', ['id' => $id]);
}

function c_inspect_view(): void
{
    $i = insp_require_visible((int) get('id', 0));
    render('inspect/view', ['title' => $i['code'], 'i' => $i, 'roles' => insp_role_members(), 'customers' => insp_customer_options(),
        'cost' => is_manager() ? cost_find((int) $i['id']) : null]);
}

function c_inspect_post_step(): void
{
    $id = (int) post('id', 0);
    $step = (int) post('step', 0);
    insp_save_step($id, $step, $_POST);
    flash('success', 'บันทึกขั้นที่ ' . $step . ' แล้ว');
    redirect('inspect.view', ['id' => $id], 'step' . $step);
}

/** Manager ลบงานที่ลงผิด / ลงทดสอบ */
function c_inspect_post_delete(): void
{
    [$code, $reused] = insp_delete((int) post('id', 0));
    flash('success', 'ลบงาน ' . $code . ' แล้ว — ' . ($reused ? 'งานที่รับแจ้งถัดไปจะใช้รหัส ' . $code : 'รหัสนี้จะไม่ถูกนำกลับมาใช้ เพราะมีงานที่ใหม่กว่าแล้ว'));
    redirect('inspect');
}

function c_inspect_post_cancel(): void
{
    $id = (int) post('id', 0);
    insp_cancel($id, post('reason'));
    flash('success', 'ยกเลิกงานแล้ว');
    redirect('inspect.view', ['id' => $id]);
}

function c_inspect_post_restore(): void
{
    $id = (int) post('id', 0);
    insp_restore($id);
    flash('success', 'นำงานกลับมาแล้ว');
    redirect('inspect.view', ['id' => $id]);
}

/** ลูกค้าในระบบ SURE (เลือกผูกได้ ไม่บังคับ) [รหัส => รหัส ชื่อ] */
function insp_customer_options(): array
{
    $out = [];
    foreach (all('SELECT id, name FROM sure_customers ORDER BY id') as $r) $out[$r['id']] = $r['id'] . ' ' . $r['name'];
    return $out;
}
