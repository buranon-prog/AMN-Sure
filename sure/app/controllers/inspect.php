<?php
// เครื่องมือสอง: งาน Inspect — ผู้รับผิดชอบประจำตำแหน่ง (GM ใส่) กรอกได้ทุกขั้นจนบันทึกครบ 4 ขั้น แล้วดูย้อนหลังได้อย่างเดียว
// Manager / GM แก้ได้จนกว่า Cost sheet แนบเอกสารที่เซ็น · ลบงาน = GM เท่านั้น (รันเลขถอย)
// คนอื่นเห็นแค่แคตตาล็อกเครื่อง (หน้า catalog — ทุกคนเปิดได้)

function c_inspect_index(): void
{
    require_inspect_view();
    if (!can_edit_inspect()) redirect('catalog', get('q') !== null ? ['q' => (string) get('q')] : []);
    $f = ['status' => (string) get('status', 'all'), 'q' => (string) get('q', ''), 'year' => (string) get('year', ''), 'mine' => (string) get('mine', '')];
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
    if ($step === 4 && post('send') === '1') {
        insp_send($id); // ไม่ครบ → แจ้งช่องที่ขาด (ข้อมูลที่กรอกบันทึกไว้แล้ว)
        // 2.10: ขั้นถัดไป = Service Engineer กรอกรายการอุปกรณ์ / อะไหล่ (ไม่มีราคา) แล้วกดส่งให้ Manager ใส่ราคา
        if (can_se_cost()) {
            flash('success', 'ส่งไปทำ Cost sheet แล้ว — ขั้นถัดไป: กรอกรายการอุปกรณ์ / Part No. / ข้อมูลเบื้องต้น แล้วกดส่งให้ Manager');
            redirect('secost.edit', ['id' => $id]);
        }
        flash('success', 'ส่งไปทำ Cost sheet แล้ว — แจ้ง Service Engineer ให้กรอกรายการอุปกรณ์ / อะไหล่แล้ว');
        redirect('inspect.view', ['id' => $id]);
    }
    flash('success', 'บันทึกขั้นที่ ' . $step . ' แล้ว' . ($step === 4 ? ' (ยังไม่ส่ง — กรอกครบแล้วกด "ส่งไปทำ Cost sheet")' : ''));
    redirect('inspect.view', ['id' => $id], 'step' . $step);
}

/** GM ลบทั้งงาน (Inspect + Cost sheet) แล้วรันเลขถอย — เรียกได้ทั้งจากหน้างาน Inspect และหน้า Cost sheet */
function c_inspect_post_delete(): void
{
    [$code, $moved] = insp_delete((int) post('id', 0));
    $msg = 'ลบงาน ' . $code . ' แล้ว';
    if ($moved) {
        $msg .= ' — เลื่อนรหัส ' . count($moved) . ' งาน: ' . implode(', ', array_map(function ($m) { return $m[0] . ' → ' . $m[1]; }, array_slice($moved, 0, 5))) . (count($moved) > 5 ? ' …' : '');
    } else {
        $msg .= ' — งานที่รับแจ้งถัดไปจะใช้รหัส ' . $code;
    }
    flash('success', $msg);
    redirect(post('from') === 'cost' ? 'cost' : 'inspect');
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
