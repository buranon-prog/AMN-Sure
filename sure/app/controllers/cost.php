<?php
// Cost sheet (Manager / GM เท่านั้น) + อนุมัติราคา + ลายเซ็น + PDF + รับเข้า SURE

function c_cost_index(): void
{
    require_manager();
    $f = ['status' => (string) get('status', ''), 'q' => (string) get('q', ''), 'year' => (string) get('year', '')];
    $years = array_column(all('SELECT DISTINCT year FROM sure_inspections ORDER BY year DESC'), 'year');
    render('cost/list', ['title' => 'Cost sheet', 'rows' => cost_list($f), 'f' => $f, 'years' => $years]);
}

function c_cost_edit(): void
{
    require_manager();
    $id = (int) get('id', 0);
    $i = insp_require($id);
    if (!cost_find($id)) cost_start($id);
    $data = cost_view_data($id);
    $data['title'] = 'Cost sheet ' . $i['code'];
    $data['history'] = cost_history($id);
    $data['approverId'] = cost_approver_id();
    $data['mySignature'] = signature_get(current_user_id());
    render('cost/edit', $data);
}

function c_cost_post_save(): void
{
    $id = (int) post('id', 0);
    cost_save($id, $_POST);
    flash('success', 'บันทึก Cost sheet แล้ว');
    redirect('cost.edit', ['id' => $id]);
}

function c_cost_post_submit(): void
{
    $id = (int) post('id', 0);
    if (post('save_first') === '1') cost_save($id, $_POST);
    cost_submit($id);
    flash('success', 'ส่งให้ ' . user_name(cost_approver_id()) . ' อนุมัติแล้ว');
    redirect('cost.edit', ['id' => $id]);
}

function c_cost_post_approve(): void
{
    $id = (int) post('id', 0);
    cost_approve($id, post('approved_price'), post('approve_note'));
    flash('success', 'อนุมัติแล้ว — ดาวน์โหลด PDF พร้อมลายเซ็นได้');
    redirect('cost.edit', ['id' => $id]);
}

function c_cost_post_reject(): void
{
    $id = (int) post('id', 0);
    cost_reject($id, post('reject_note'));
    flash('success', 'ตีกลับให้แก้ไขแล้ว');
    redirect('cost.edit', ['id' => $id]);
}

function c_cost_post_reopen(): void
{
    $id = (int) post('id', 0);
    cost_reopen($id, post('reopen_note'));
    flash('success', 'เปิดแก้ไขแล้ว — ต้องอนุมัติใหม่อีกครั้ง');
    redirect('cost.edit', ['id' => $id]);
}

function c_cost_post_photo(): void
{
    $id = (int) post('id', 0);
    $purpose = (string) post('purpose', '');
    cost_upload_photo($id, $purpose, 'photo');
    flash('success', 'อัปโหลดรูปแล้ว');
    redirect('cost.edit', ['id' => $id], 'sec1');
}

/** รูปเครื่องในหัวข้อ 1 (Manager / GM เท่านั้น) */
function c_cost_photo(): void
{
    require_manager();
    $f = file_find((int) get('f', 0));
    if (!$f || $f['owner_type'] !== 'cost') throw new NotFoundError('ไม่พบรูป');
    file_send($f, true);
}

function c_cost_pdf(): void
{
    require_manager();
    $id = (int) get('id', 0);
    $i = insp_require($id);
    cost_pdf([$id], 'CostSheet_' . str_replace('/', '-', $i['code']) . '.pdf');
    exit;
}

/** PDF รวมทุกเครื่องที่อนุมัติแล้ว (เลือกปีได้) หรือ ZIP แยกไฟล์ */
function c_cost_pdf_all(): void
{
    require_manager();
    $year = (int) get('year', 0);
    $ids = array_column(all("SELECT i.id FROM sure_inspections i JOIN sure_cost_sheets c ON c.inspection_id = i.id
                              WHERE c.status = 'approved'" . ($year ? ' AND i.year = ' . $year : '') . ' ORDER BY i.year, i.seq'), 'id');
    if (!$ids) throw new AppError('ยังไม่มี Cost sheet ที่อนุมัติแล้ว' . ($year ? 'ในปี ' . $year : ''));
    $label = $year ? (string) $year : 'all';
    if (get('format') === 'zip') {
        if (!class_exists('ZipArchive')) throw new AppError('โฮสต์นี้ไม่มี PHP extension zip — ใช้ "PDF รวมไฟล์เดียว" แทน');
        $zipPath = tempnam(sys_get_temp_dir(), 'cs');
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        foreach ($ids as $id) {
            $code = (string) val('SELECT code FROM sure_inspections WHERE id = ?', [$id]);
            $zip->addFromString('CostSheet_' . str_replace('/', '-', $code) . '.pdf', cost_pdf([$id], $code, 'S'));
        }
        $zip->close();
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="CostSheets_' . $label . '.zip"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }
    cost_pdf($ids, 'CostSheets_' . $label . '.pdf');
    exit;
}

function c_cost_post_merge(): void
{
    $id = (int) post('id', 0);
    $dev = cost_merge($id, $_POST);
    flash('success', 'สร้างเครื่อง ' . $dev . ' และต้นทุนเครื่องใน SURE แล้ว — ราคาขายจริงบันทึกในเมนูการขายตามปกติ');
    redirect('cost.edit', ['id' => $id]);
}

function c_cost_settings(): void
{
    require_gm();
    $managers = [];
    foreach (all('SELECT id, name FROM users WHERE role = ? AND active = 1 ORDER BY name', [ROLE_MANAGER]) as $r) $managers[$r['id']] = $r['name'];
    render('cost/settings', ['title' => 'ตั้งค่าเครื่องมือสอง', 'managers' => $managers, 'approver' => cost_approver_id()]);
}

function c_cost_post_settings(): void
{
    cost_set_approver((string) post('approver_id', ''));
    flash('success', 'เปลี่ยนผู้อนุมัติ Cost sheet เป็น ' . user_name(cost_approver_id()) . ' แล้ว');
    redirect('cost.settings');
}

function c_cost_signature(): void
{
    require_manager();
    render('cost/signature', ['title' => 'ลายเซ็นของฉัน', 'sig' => signature_get(current_user_id()), 'back' => (int) get('back', 0)]);
}

function c_cost_post_signature(): void
{
    signature_save((string) post('signature', ''));
    flash('success', 'บันทึกลายเซ็นแล้ว');
    $back = (int) post('back', 0);
    if ($back) redirect('cost.edit', ['id' => $back], 'approve');
    redirect('cost.signature');
}
