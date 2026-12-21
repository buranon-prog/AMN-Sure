<?php
// Cost sheet (2.11: ผู้รับผิดชอบ Cost sheet ที่ GM เลือก + GM เท่านั้น) + อนุมัติราคา + PDF (พิมพ์ไปเซ็นบนกระดาษ) + รับเข้า SURE

function c_cost_index(): void
{
    require_cost();
    $f = ['status' => (string) get('status', ''), 'q' => (string) get('q', ''), 'year' => (string) get('year', ''), 'signed' => (string) get('signed', '')];
    $years = array_column(all('SELECT DISTINCT year FROM sure_inspections ORDER BY year DESC'), 'year');
    render('cost/list', ['title' => 'Cost sheet', 'rows' => cost_list($f), 'f' => $f, 'years' => $years]);
}

function c_cost_edit(): void
{
    require_cost();
    $id = (int) get('id', 0);
    $i = insp_require($id);
    if ($i['status'] === 'se' && !cost_find($id)) {
        // 2.10: ยังรอ Service Engineer กรอกรายการ → ไปหน้าขั้น SE (Manager กรอกแทนได้)
        flash('info', 'งานนี้รอ Service Engineer กรอกรายการอุปกรณ์ / อะไหล่ก่อน — Manager กรอกแทนแล้วกดส่งได้');
        redirect('secost.edit', ['id' => $id]);
    }
    if (!cost_find($id)) cost_start($id);
    $data = cost_view_data($id);
    $data['title'] = 'Cost sheet ' . $i['code'];
    $data['history'] = cost_history($id);
    $data['signedDocs'] = cost_signed_docs($id);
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
    flash('success', 'ส่งขออนุมัติแล้ว — แจ้ง ' . cost_approver_label() . ' แล้ว');
    redirect('cost.edit', ['id' => $id]);
}

function c_cost_post_approve(): void
{
    $id = (int) post('id', 0);
    cost_approve($id, post('approved_price'), post('approve_note'));
    flash('success', 'อนุมัติแล้ว — ดาวน์โหลด PDF ไปพิมพ์และเซ็นได้');
    redirect('cost.edit', ['id' => $id]);
}

function c_cost_post_reject(): void
{
    $id = (int) post('id', 0);
    cost_reject($id, post('reject_note'));
    flash('success', 'ตีกลับให้แก้ไขแล้ว');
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

/** แนบเอกสารอนุมัติที่ผู้บริหารเซ็นบนกระดาษแล้ว (สแกน / ถ่ายรูป) */
function c_cost_post_signed(): void
{
    $id = (int) post('id', 0);
    cost_upload_signed($id, 'file');
    flash('success', 'แนบเอกสารอนุมัติที่เซ็นแล้ว');
    redirect('cost.edit', ['id' => $id], 'signed');
}

function c_cost_signed(): void
{
    $f = cost_signed_require((int) get('f', 0));
    file_send($f, get('dl') !== '1');
}

function c_cost_post_signed_delete(): void
{
    $f = cost_delete_signed((int) post('f', 0));
    flash('success', 'ลบเอกสารแล้ว');
    redirect('cost.edit', ['id' => (int) $f['owner_id']], 'signed');
}

/** รูปเครื่องในหัวข้อ 1 (ผู้รับผิดชอบ Cost sheet / GM เท่านั้น) */
function c_cost_photo(): void
{
    require_cost();
    $f = file_find((int) get('f', 0));
    if (!$f || $f['owner_type'] !== 'cost') throw new NotFoundError('ไม่พบรูป');
    file_send($f, true);
}

function c_cost_pdf(): void
{
    require_cost();
    $id = (int) get('id', 0);
    $i = insp_require($id);
    // ค่าเริ่มต้น = เปิดดูในเบราว์เซอร์ (iPad / iPhone / แอป LINE ดาวน์โหลดไฟล์แบบแนบไม่ได้ — เปิดแล้วกดแชร์ › บันทึกไปยังไฟล์ / พิมพ์) · &dl=1 = ดาวน์โหลด
    $name = 'CostSheet_' . str_replace('/', '-', $i['code']);
    $dest = get('dl') === '1' ? 'D' : 'I';
    // เซ็นแล้ว → ให้เอกสารที่เซ็น: PDF ไฟล์เดียวส่งตามเดิม · รูป / หลายไฟล์รวมเป็น PDF เดียว (รวมไม่ได้ = ส่งไฟล์แรก)
    $docs = cost_signed_docs($id);
    if ($docs) {
        if (count($docs) === 1 && $docs[0]['mime'] === 'application/pdf') file_send($docs[0], $dest === 'I', 0, $name . '_signed.pdf');
        $mpdf = cost_mpdf($name . '_signed.pdf');
        if (!cost_pdf_add_signed($mpdf, $docs)) file_send($docs[0], $dest === 'I');
        header_remove('Content-Security-Policy');
        $mpdf->Output($name . '_signed.pdf', $dest === 'I' ? \Mpdf\Output\Destination::INLINE : \Mpdf\Output\Destination::DOWNLOAD);
        exit;
    }
    cost_pdf([$id], $name . '.pdf', $dest);
    exit;
}

/** PDF รวมทุกเครื่องที่อนุมัติแล้ว (เลือกปีได้) หรือ ZIP แยกไฟล์ */
function c_cost_pdf_all(): void
{
    require_cost();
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
            $name = 'CostSheet_' . str_replace('/', '-', $code);
            // เซ็นแล้ว: PDF ไฟล์เดียวใส่ไฟล์ที่เซ็นตามเดิม (ไม่ต้องแปลง) · รูป / หลายไฟล์รวมเป็น PDF เดียว
            $docs = cost_signed_docs((int) $id);
            if (count($docs) === 1 && $docs[0]['mime'] === 'application/pdf' && is_file(file_path($docs[0]))) {
                $zip->addFile(file_path($docs[0]), $name . '_signed.pdf');
                continue;
            }
            $zip->addFromString($name . ($docs ? '_signed' : '') . '.pdf', cost_pdf([$id], $code, 'S'));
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
    cost_pdf($ids, 'CostSheets_' . $label . '.pdf', get('dl') === '1' ? 'D' : 'I');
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
    foreach (all('SELECT id, name FROM users WHERE role = ? AND active = 1 AND is_gm = 0 ORDER BY name', [ROLE_MANAGER]) as $r) $managers[$r['id']] = $r['name']; // GM ทำได้เสมอ ไม่ต้องเลือก
    render('cost/settings', ['title' => 'ตั้งค่าเครื่องมือสอง', 'managers' => $managers, 'costMembers' => cost_members(), 'seMembers' => se_members(),
        'roles' => insp_role_members(), 'people' => hr_member_options(), 'demandAdmins' => demand_admins(),
        // พนักงานที่เคยได้สิทธิ์ "งาน Inspect" ในหน้าบัญชีผู้ใช้ (เลิกใช้ตั้งแต่ 2.2.1) — ช่วยให้ GM ไม่ลืมใส่ในตำแหน่ง
        'legacy' => array_flip(array_column(all('SELECT p.user_id FROM user_permissions p JOIN users u ON u.id = p.user_id
            WHERE p.module = ? AND p.can_view = 1 AND u.role = ? AND u.active = 1', [INSPECT_MODULE, ROLE_EMPLOYEE]), 'user_id'))]);
}

/** ผู้รับผิดชอบประจำตำแหน่งของงาน Inspect (งานประจำ) */
function c_cost_post_insp_roles(): void
{
    insp_set_roles((array) ($_POST['roles'] ?? []));
    flash('success', 'บันทึกผู้รับผิดชอบงาน Inspect แล้ว — คนที่เพิ่มใหม่ได้รับแจ้งเตือน · คนที่เอาออกจะไม่เห็นขั้นนั้นอีก');
    redirect('cost.settings', [], 'insp-roles');
}

/** ผู้รับผิดชอบ Cost sheet (2.11 — Manager หลายคน: เห็น / ใส่ราคา / อนุมัติ) */
function c_cost_post_settings(): void
{
    cost_members_set((array) ($_POST['members'] ?? []));
    $names = array_values(cost_members());
    flash('success', 'บันทึกผู้รับผิดชอบ Cost sheet แล้ว: ' . ($names ? implode(', ', $names) . ' + GM' : 'GM คนเดียว') . ' — Manager คนอื่นไม่เห็น Cost sheet');
    redirect('cost.settings');
}

/** ผู้กรอก Cost sheet (Service Engineer) — 2.11 แยกจากตำแหน่งผู้รับผิดชอบงาน Inspect */
function c_cost_post_se_members(): void
{
    se_members_set((array) ($_POST['members'] ?? []));
    flash('success', 'บันทึกผู้กรอก Cost sheet (Service Engineer) แล้ว — คนที่เพิ่มใหม่ได้รับแจ้งเตือน');
    redirect('cost.settings', [], 'se-members');
}
