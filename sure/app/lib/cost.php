<?php
// Cost sheet: ประเมินต้นทุนเครื่องมือแพทย์มือสอง (หัวข้อครบตามไฟล์ Cost_Sheet_SURE.xlsx) — Manager / GM เท่านั้น
// - ราคาประเมิน = ประเมินจากข้อมูลของช่าง (worst case) กรอกโดย Manager / GM
// - ผู้อนุมัติ (Manager ผู้รับผิดชอบต้นทุน) ตรวจ ใส่ราคาขาย แล้วเซ็นอนุมัติ → ราคาประเมินถูกล็อก
// - ราคาจริง = ผู้อนุมัติลงหลังซ่อมจริง (แก้ได้แม้หลังอนุมัติ)
// - อนุมัติแล้วสร้างเป็นเครื่อง (D) + ต้นทุนเครื่อง (T) ใน SURE ได้ ส่วนราคาขายจริงยังบันทึกผ่านการขายตามปกติ

function cost_conditions(): array { return ['ใช้งานได้', 'ใช้งานได้บางส่วน', 'เสีย/ต้องซ่อม', 'สำหรับอะไหล่']; }
function cost_risks(): array { return ['หาอะไหล่ยาก', 'อะไหล่ราคาสูง', 'ต้องทดสอบเพิ่ม', 'ไม่มี Handpiece', 'เอกสารไม่ครบ']; }
function cost_recommends(): array { return ['ควรซื้อ', 'ต่อรองราคา', 'รอประเมินอะไหล่เพิ่ม', 'ไม่แนะนำให้ซื้อ']; }

/** ตารางรายการ 3 ส่วน (พิมพ์เองทุกแถว ยกเว้นค่าปรับสภาพที่มีแถวตั้งต้นตามแบบฟอร์ม) */
function cost_sections(): array
{
    return [
        'acc' => ['title' => '3) รายการอุปกรณ์ที่ต้องเพิ่ม (Accessories / Handpiece)', 'name' => 'รายการอุปกรณ์', 'spec' => 'ยี่ห้อ/รุ่น/Part No.',
            'est' => 'ราคาประเมินต่อหน่วย', 'qty' => true, 'flag' => 'สถานะ', 'flags' => ['มีแล้ว', 'ต้องซื้อ'], 'total' => 'รวมค่าอุปกรณ์เพิ่ม', 'contractor' => false],
        'part' => ['title' => '4) อะไหล่และงานซ่อมที่จำเป็น', 'name' => 'รายการอะไหล่/งานซ่อม', 'spec' => 'Part No. / รายละเอียด',
            'est' => 'ราคาประเมิน (ต่อหน่วย)', 'qty' => true, 'flag' => 'ความจำเป็น', 'flags' => ['จำเป็น', 'แนะนำ'], 'total' => 'รวมค่าอะไหล่และงานซ่อม', 'contractor' => false],
        'refurb' => ['title' => '5) ค่าปรับสภาพตัวเครื่อง (Refurbishment)', 'name' => 'รายการปรับสภาพ', 'spec' => 'รายละเอียดงาน',
            'est' => 'ราคาประเมิน', 'qty' => false, 'flag' => 'สถานะ', 'flags' => ['รอดำเนินการ', 'เสร็จ'], 'total' => 'รวมค่าปรับสภาพ', 'contractor' => true],
    ];
}

function cost_refurb_defaults(): array
{
    return [
        ['ทำสีตัวเครื่อง', 'ขัดผิว / พ่นสี / เคลือบสี'],
        ['ซ่อม/เปลี่ยนฝาครอบ', 'Cover / Casing / Panel'],
        ['ทำความสะอาดภายใน', 'กำจัดฝุ่น / คราบ / ฆ่าเชื้อ'],
        ['เปลี่ยนสติกเกอร์/ป้ายรุ่น', 'Label / Warning Label'],
        ['เปลี่ยนล้อ / มือจับ / ยางรอง', null],
        ['ตรวจเช็กและทดสอบการทำงาน', 'Functional Test / Calibration'],
        ['อื่น ๆ', null],
    ];
}

function cost_status_label(string $s): array
{
    return ['draft' => ['ร่าง — กำลังประเมิน', 'blue'], 'submitted' => ['รออนุมัติราคา', 'purple'], 'approved' => ['อนุมัติแล้ว', 'green']][$s] ?? [$s, 'gray'];
}

/** cost sheet ของงาน Inspect (null = ยังไม่ได้เริ่ม) */
function cost_find(int $id): ?array
{
    $r = one('SELECT * FROM sure_cost_sheets WHERE inspection_id = ?', [$id]);
    return $r ?: null;
}

function cost_items(int $id): array
{
    $out = ['acc' => [], 'part' => [], 'refurb' => []];
    foreach (all('SELECT * FROM sure_cost_items WHERE inspection_id = ? ORDER BY section, sort, id', [$id]) as $r) $out[$r['section']][] = $r;
    return $out;
}

/** เริ่ม cost sheet จากข้อมูลงาน Inspect (ข้อมูลเครื่อง + ผลตรวจของช่าง) */
function cost_start(int $id): array
{
    require_cost();
    $i = insp_require($id);
    if ($i['status'] === 'cancelled') throw new AppError('งานนี้ยกเลิกแล้ว');
    if ($i['status'] === 'se') {
        throw new AppError('ยังทำ Cost sheet ไม่ได้ — รอ Service Engineer กรอกรายการอุปกรณ์ / อะไหล่ แล้วกดส่งก่อน (Manager กรอกแทนได้ที่หน้า Cost sheet — Service Engineer)');
    }
    if (!in_array($i['status'], ['ready', 'costing', 'submitted', 'approved'], true)) {
        throw new AppError('ยังทำ Cost sheet ไม่ได้ — ผู้รับผิดชอบต้องกรอกขั้น 4 ให้ครบแล้วกดส่งไปทำ Cost sheet ก่อน');
    }
    if ($c = cost_find($id)) return $c;
    tx(function () use ($i, $id) {
        db_insert('sure_cost_sheets', [
            'inspection_id' => $id, 'status' => 'draft',
            'device_name' => $i['device_name'], 'brand' => $i['brand'], 'model' => $i['model'], 'amn' => $i['amn_no'],
            'serial' => $i['serial'], 'year_made' => $i['year_made'], 'source' => $i['site'] ?: $i['clinic'],
            'assess_date' => $i['onsite_date'] ?: today(), 'assessors' => $i['engineer_name'],
            'cond_note' => $i['onsite_condition'],
        ]);
        // 2.10: รายการที่ Service Engineer กรอกไว้ → รายการตั้งต้นให้ใส่ราคา · ยังไม่มีงานปรับสภาพ → ใส่รายการเริ่มต้นตามแบบฟอร์ม
        se_copy_to_cost($id);
        if (!val("SELECT 1 FROM sure_cost_items WHERE inspection_id = ? AND section = 'refurb' LIMIT 1", [$id])) {
            foreach (cost_refurb_defaults() as $n => [$name, $spec]) {
                db_insert('sure_cost_items', ['inspection_id' => $id, 'section' => 'refurb', 'sort' => $n + 1, 'name' => $name, 'spec' => $spec, 'flag' => 'รอดำเนินการ']);
            }
        }
        insp_refresh_status($id);
    });
    return cost_find($id);
}

function num($v): ?float
{
    return $v === null || $v === '' ? null : (float) $v;
}

/** ผลรวมที่มีค่าอย่างน้อย 1 ตัว (ทุกตัวว่าง = null เพื่อแสดง "—") */
function sum_or_null(array $vals): ?float
{
    $vals = array_filter($vals, function ($v) { return $v !== null; });
    return $vals ? array_sum($vals) : null;
}

/**
 * คำนวณทุกช่องอัตโนมัติ (สูตรตามหัวข้อ 7 ของแบบฟอร์ม)
 * - รวมราคาประเมินต่อรายการ = จำนวน × ราคาประเมินต่อหน่วย (ค่าปรับสภาพ = ราคาประเมินของรายการ)
 * - ต้นทุนรวม = ต้นทุนจัดซื้อ + ค่าอุปกรณ์เพิ่ม + ค่าอะไหล่/ซ่อม + ค่าปรับสภาพ + ค่าแรงช่าง + ค่าใช้จ่ายอื่น
 * - ราคาขายก่อน VAT = ต้นทุนรวม × (1 + %กำไร) · ราคาขายรวม VAT = ราคาขายก่อน VAT × (1 + VAT)
 */
function cost_calc(array $c, array $items): array
{
    $vat = vat_rate() * 100; // เปอร์เซ็นต์ เช่น 7
    $sec = [];
    foreach (cost_sections() as $key => $def) {
        $lines = [];
        $estSum = [];
        $realSum = [];
        foreach ($items[$key] as $it) {
            $qty = num($it['qty']);
            $unit = num($it['est']);
            $lineEst = $def['qty'] ? ($unit === null ? null : $unit * ($qty ?? 1)) : $unit;
            $real = num($it['real_amount']);
            $lines[] = $it + ['line_est' => $lineEst];
            $estSum[] = $lineEst;
            $realSum[] = $real;
        }
        $sec[$key] = ['lines' => $lines, 'est' => sum_or_null($estSum), 'real' => sum_or_null($realSum)];
    }
    $buy = [
        'est' => sum_or_null([num($c['buy_est']), num($c['ship_est']), num($c['tax_est'])]),
        'real' => sum_or_null([num($c['buy_real']), num($c['ship_real']), num($c['tax_real'])]),
    ];
    $rows = [
        'buy' => ['ต้นทุนจัดซื้อเครื่อง', $buy['est'], $buy['real']],
        'acc' => ['ค่าอุปกรณ์เพิ่ม เช่น Handpiece', $sec['acc']['est'], $sec['acc']['real']],
        'part' => ['ค่าอะไหล่และงานซ่อม', $sec['part']['est'], $sec['part']['real']],
        'refurb' => ['ค่าปรับสภาพเครื่อง', $sec['refurb']['est'], $sec['refurb']['real']],
        'labor' => ['ค่าแรงช่าง / ค่าทดสอบ / Calibration', num($c['labor_est']), num($c['labor_real'])],
        'other' => ['ค่าใช้จ่ายอื่น ๆ / สำรองความเสี่ยง', num($c['other_est']), num($c['other_real'])],
    ];
    $out = ['vat' => $vat, 'sections' => $sec, 'buy' => $buy, 'rows' => $rows];
    foreach (['est' => 1, 'real' => 2] as $side => $idx) {
        $total = sum_or_null(array_map(function ($r) use ($idx) { return $r[$idx]; }, $rows));
        $margin = num($c['margin_' . $side] ?? null);
        if ($side === 'real' && $margin === null) $margin = num($c['margin_est']);
        $pre = $total === null ? null : $total * (1 + ($margin ?? 0) / 100);
        $out[$side] = ['total' => $total, 'margin' => $margin, 'price' => $pre, 'vat' => $pre === null ? null : $pre * $vat / 100, 'price_vat' => $pre === null ? null : $pre * (1 + $vat / 100)];
    }
    // 8) ผลการประเมิน: กำไรคาดการณ์ = ราคาขาย (ก่อน VAT) − ต้นทุนรวม
    // 2.7.1: ราคาขายที่อนุมัติ = ราคารวม VAT แล้ว → ถอด VAT ก่อนเทียบกับต้นทุน · ยังไม่อนุมัติใช้ราคาขายเป้าหมาย
    $out['approved_ex'] = cost_price_ex_vat(num($c['approved_price'] ?? null));
    $target = $out['approved_ex'] ?? num($c['target_price']);
    $out['target'] = $target;
    foreach (['est', 'real'] as $side) {
        $tc = $out[$side]['total'];
        $out['profit_' . $side] = ($target !== null && $tc !== null) ? $target - $tc : null;
        $out['profit_' . $side . '_pct'] = ($target && $tc !== null) ? ($target - $tc) * 100 / $target : null;
    }
    return $out;
}

/** แนบเอกสารอนุมัติที่เซ็นแล้วหรือยัง — แนบแล้ว = Cost sheet ล็อกถาวร (GM ลบทั้งงานได้อย่างเดียว) */
function cost_is_signed(int $id): bool
{
    return (bool) val('SELECT 1 FROM sure_files WHERE owner_type = ? AND owner_id = ? AND purpose = ? LIMIT 1', ['cost', (string) $id, 'signed']);
}

/**
 * แก้ Cost sheet (ราคาประเมิน + ข้อมูลทั้งหมด) ได้ไหม: Manager / GM แก้ได้ทุกสถานะ (ร่าง / รออนุมัติ / อนุมัติแล้ว)
 * จนกว่าจะแนบเอกสารที่เซ็น — แก้หลังอนุมัติ ระบบแจ้งผู้อนุมัติ
 */
function cost_can_edit_est(array $c): bool
{
    return can_cost() && !cost_is_signed((int) $c['inspection_id']);
}

/** ราคารวม VAT → ก่อน VAT (ราคาขายที่อนุมัติเป็นราคารวม VAT แล้ว — 2.7.1) */
function cost_price_ex_vat($incl): ?float
{
    return $incl === null ? null : round((float) $incl / (1 + vat_rate()), 2);
}

/** แก้ราคาจริงได้ไหม (ผู้อนุมัติเท่านั้น) */
function cost_can_edit_real(): bool
{
    return is_cost_approver();
}

function cost_money($v, string $label): ?string
{
    return v_money($v, $label);
}

/**
 * บันทึกฟอร์ม cost sheet: ราคาประเมินบันทึกได้เมื่อเป็นร่าง (Manager / GM) · ราคาจริงบันทึกได้โดยผู้อนุมัติเท่านั้น
 * $post['items'][section][] = [id, name, spec, qty, est, real, flag, contractor] — แถวที่ไม่มีชื่อถูกข้าม/ลบ
 */
function cost_save(int $id, array $post): void
{
    require_cost();
    $c = cost_find($id);
    if (!$c) throw new NotFoundError('ยังไม่ได้เริ่ม Cost sheet');
    $est = cost_can_edit_est($c);
    $real = cost_can_edit_real();
    if (!$est && !$real) throw new ForbiddenError('Cost sheet นี้แนบเอกสารที่เซ็นแล้ว — ล็อก แก้ไม่ได้ (ผู้อนุมัติลงราคาจริงได้ · GM ลบทั้งงานได้)');

    $data = [];
    if ($est) {
        foreach (['device_name' => [190, 'ชื่อเครื่อง / ประเภท'], 'brand' => [100, 'ยี่ห้อ'], 'model' => [100, 'รุ่น'], 'amn' => [50, 'AMN'],
                  'serial' => [100, 'Serial Number'], 'year_made' => [20, 'ปีผลิต / ปีนำเข้า'], 'source' => [190, 'แหล่งที่มา / ผู้ขาย'],
                  'assessors' => [190, 'ผู้ประเมิน'], 'repair_time' => [190, 'ระยะเวลาซ่อมโดยประมาณ'],
                  'buy_note' => [255, 'หมายเหตุ'], 'ship_note' => [255, 'หมายเหตุ'], 'tax_note' => [255, 'หมายเหตุ']] as $k => [$max, $label]) {
            $data[$k] = v_maxlen(s($post[$k] ?? null), $max, $label);
        }
        $data['cond'] = v_in($post['cond'] ?? null, cost_conditions(), 'สภาพเครื่องก่อนดำเนินการ', false);
        $data['assess_date'] = v_date($post['assess_date'] ?? null, 'วันที่ประเมิน');
        $data['cond_note'] = s($post['cond_note'] ?? null);
        foreach (['buy_est' => 'ราคาเสนอซื้อ (ประเมิน)', 'ship_est' => 'ค่าขนส่งรับเข้า (ประเมิน)', 'tax_est' => 'ภาษี / ค่าดำเนินการ (ประเมิน)',
                  'labor_est' => 'ค่าแรงช่าง (ประเมิน)', 'other_est' => 'ค่าใช้จ่ายอื่น (ประเมิน)', 'market_low' => 'ราคาตลาดต่ำสุด',
                  'market_mid' => 'ราคาตลาดกลาง', 'market_high' => 'ราคาตลาดสูงสุด', 'target_price' => 'ราคาขายเป้าหมาย'] as $k => $label) {
            $data[$k] = cost_money($post[$k] ?? null, $label);
        }
        $data['margin_est'] = cost_percent($post['margin_est'] ?? null, 'กำไรที่ต้องการ (ประเมิน)');
        $risks = array_values(array_intersect(cost_risks(), (array) ($post['risks'] ?? [])));
        $data['risks'] = $risks ? implode('|', $risks) : null;
        $data['recommend'] = v_in($post['recommend'] ?? null, cost_recommends(), 'ข้อเสนอแนะ', false);
    }
    if ($real) {
        foreach (['buy_real' => 'ราคาเสนอซื้อ (จริง)', 'ship_real' => 'ค่าขนส่งรับเข้า (จริง)', 'tax_real' => 'ภาษี / ค่าดำเนินการ (จริง)',
                  'labor_real' => 'ค่าแรงช่าง (จริง)', 'other_real' => 'ค่าใช้จ่ายอื่น (จริง)'] as $k => $label) {
            $data[$k] = cost_money($post[$k] ?? null, $label);
        }
        $data['margin_real'] = cost_percent($post['margin_real'] ?? null, 'กำไรที่ต้องการ (จริง)');
    }

    tx(function () use ($id, $c, $data, $post, $est, $real) {
        db_update('sure_cost_sheets', 'inspection_id', $id, $data);
        $existing = [];
        foreach (all('SELECT * FROM sure_cost_items WHERE inspection_id = ?', [$id]) as $r) $existing[(string) $r['id']] = $r;
        foreach (cost_sections() as $sec => $def) {
            $rows = (array) ($post['items'][$sec] ?? []);
            $sort = 0;
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $rid = s($row['id'] ?? null);
                $cur = $rid !== null ? ($existing[$rid] ?? null) : null;
                if ($rid !== null && (!$cur || $cur['section'] !== $sec)) continue;
                $name = v_maxlen(s($row['name'] ?? null), 255, $def['name']);
                if ($est) {
                    if ($name === null) {
                        if ($cur) q('DELETE FROM sure_cost_items WHERE id = ?', [$cur['id']]);
                        continue;
                    }
                    $sort++;
                    $vals = [
                        'sort' => $sort, 'name' => $name, 'spec' => v_maxlen(s($row['spec'] ?? null), 255, $def['spec']),
                        'qty' => $def['qty'] ? cost_qty($row['qty'] ?? null) : null,
                        'est' => cost_money($row['est'] ?? null, $def['est'] . ' (' . $name . ')'),
                        'flag' => v_in($row['flag'] ?? null, $def['flags'], $def['flag'], false),
                        'contractor' => $def['contractor'] ? v_maxlen(s($row['contractor'] ?? null), 190, 'ผู้รับผิดชอบ/ผู้รับจ้าง') : null,
                    ];
                    if ($real) $vals['real_amount'] = cost_money($row['real'] ?? null, 'ราคาจริง (' . $name . ')');
                    if ($cur) {
                        db_update('sure_cost_items', 'id', $cur['id'], $vals);
                    } else {
                        db_insert('sure_cost_items', $vals + ['inspection_id' => $id, 'section' => $sec]);
                    }
                } elseif ($cur) {
                    // หลังอนุมัติ: ผู้อนุมัติแก้ได้เฉพาะราคาจริงของรายการเดิม (และสถานะงาน)
                    $vals = ['real_amount' => cost_money($row['real'] ?? null, 'ราคาจริง (' . $cur['name'] . ')')];
                    if (array_key_exists('flag', $row)) $vals['flag'] = v_in($row['flag'], $def['flags'], $def['flag'], false);
                    db_update('sure_cost_items', 'id', $cur['id'], $vals);
                }
            }
        }
        if ($est && $c['status'] === 'approved') cost_log($id, 'edit_approved');
        cost_sync_sure_cost($id); // ลิงก์กับต้นทุนเครื่องใน SURE แล้ว → ต้นทุนตรงกับ Cost sheet เสมอ
    });
    // แก้หลังอนุมัติ (ก่อนแนบเอกสารที่เซ็น) → แจ้งผู้อนุมัติให้ตรวจก่อนเซ็น
    // แจ้งคนที่อนุมัติใบนี้ (และผู้อนุมัติที่ตั้งไว้)
    if ($est && $c['status'] === 'approved') {
        $i = insp_require($id);
        notify_cost_people('แก้ Cost sheet หลังอนุมัติ: ' . $i['code'], user_name(current_user_id()) . ' แก้ไขก่อนแนบเอกสารที่เซ็น — ตรวจก่อนเซ็น', ['cost.edit', ['id' => $id]], [$c['approved_by']]);
    }
}

function cost_percent($v, string $label): ?string
{
    $v = s(is_string($v) ? str_replace('%', '', $v) : $v);
    if ($v === null) return null;
    $v = str_replace(',', '', $v);
    if (!is_numeric($v) || (float) $v < 0 || (float) $v > 1000) throw new AppError($label . ' ต้องเป็นตัวเลข 0–1000 (%)');
    return number_format((float) $v, 2, '.', '');
}

function cost_qty($v): ?string
{
    $v = s($v);
    if ($v === null) return null;
    $v = str_replace(',', '', $v);
    if (!is_numeric($v) || (float) $v < 0) throw new AppError('จำนวนต้องเป็นตัวเลขไม่ติดลบ');
    return number_format((float) $v, 2, '.', '');
}

function cost_log(int $id, string $action, ?string $note = null, $amount = null): void
{
    db_insert('sure_cost_log', ['inspection_id' => $id, 'action' => $action, 'user_id' => current_user_id(), 'note' => $note, 'amount' => $amount, 'created_at' => now6()]);
}

function cost_history(int $id): array
{
    return all('SELECT l.*, u.name FROM sure_cost_log l LEFT JOIN users u ON u.id = l.user_id WHERE l.inspection_id = ? ORDER BY l.created_at DESC', [$id]);
}

/** ส่งให้ผู้อนุมัติ */
function cost_submit(int $id): void
{
    require_cost();
    $c = cost_find($id);
    if (!$c) throw new NotFoundError('ยังไม่ได้เริ่ม Cost sheet');
    if ($c['status'] !== 'draft') throw new AppError('Cost sheet นี้ส่งอนุมัติแล้ว');
    if ($c['buy_est'] === null) throw new AppError('กรุณากรอกราคาเสนอซื้อ / ราคาทุนเครื่อง (ประเมิน) ก่อนส่งอนุมัติ');
    tx(function () use ($id) {
        db_update('sure_cost_sheets', 'inspection_id', $id, ['status' => 'submitted', 'submitted_at' => now(), 'submitted_by' => current_user_id(), 'reject_note' => null]);
        cost_log($id, 'submit');
        insp_refresh_status($id);
    });
    $i = insp_require($id);
    // แจ้งผู้รับผิดชอบ Cost sheet ทุกคน + GM — คนใดคนหนึ่งอนุมัติได้
    notify_cost_people('ขออนุมัติราคา: ' . $i['code'], $i['clinic'] . ' — ' . trim(($c['brand'] ?? '') . ' ' . ($c['model'] ?? '')), ['cost.edit', ['id' => $id]]);
}

/**
 * อนุมัติ: ผู้อนุมัติใส่ราคาขาย · เก็บสำเนาราคาประเมิน ณ ตอนอนุมัติ · ลายเซ็นจริงเซ็นบน PDF ที่พิมพ์ออกมา
 * อนุมัติแล้วแต่ยังไม่แนบเอกสารที่เซ็น → ผู้อนุมัติแก้ราคาที่อนุมัติได้ (อนุมัติซ้ำ)
 */
function cost_approve(int $id, $price, ?string $note): void
{
    if (!is_cost_approver()) throw new ForbiddenError('อนุมัติได้เฉพาะผู้อนุมัติ Cost sheet (' . cost_approver_label() . ')');
    $c = cost_find($id);
    if (!$c) throw new NotFoundError('ยังไม่ได้เริ่ม Cost sheet');
    if (cost_is_signed($id)) throw new AppError('แนบเอกสารที่เซ็นแล้ว — Cost sheet ล็อก เปลี่ยนราคาที่อนุมัติไม่ได้');
    $again = $c['status'] === 'approved';
    if ($c['buy_est'] === null) throw new AppError('กรุณากรอกราคาเสนอซื้อ / ราคาทุนเครื่อง (ประเมิน) ก่อนอนุมัติ');
    $price = v_money($price, 'ราคาขายที่อนุมัติ (รวม VAT)', true);
    if ((float) $price <= 0) throw new AppError('ราคาขายที่อนุมัติต้องมากกว่า 0');
    $calc = cost_calc($c, cost_items($id));
    tx(function () use ($id, $c, $price, $note, $calc, $again) {
        db_update('sure_cost_sheets', 'inspection_id', $id, [
            'status' => 'approved', 'approved_at' => now(), 'approved_by' => current_user_id(), 'approved_price' => $price,
            'approve_note' => v_maxlen(s($note), 255, 'หมายเหตุการอนุมัติ'), 'signature' => null, 'reject_note' => null,
            'snapshot' => json_encode(['est' => $calc['est'], 'rows' => $calc['rows'], 'vat' => $calc['vat']], JSON_UNESCAPED_UNICODE),
            'submitted_at' => $c['submitted_at'] ?? now(), 'submitted_by' => $c['submitted_by'] ?? current_user_id(),
        ]);
        cost_log($id, $again ? 'reapprove' : 'approve', s($note), $price);
        insp_refresh_status($id);
    });
    if ($again) return; // แก้ราคาที่อนุมัติ — ไม่ต้องแจ้งซ้ำ
    $i = insp_require($id);
    $msg = 'ราคาขาย ' . money($price) . ' บาท (รวม VAT)';
    if ($c['submitted_by'] && $c['submitted_by'] !== current_user_id()) notify($c['submitted_by'], 'cost', 'อนุมัติแล้ว: ' . $i['code'], $msg, ['cost.edit', ['id' => $id]]);
    notify_gm('cost', 'อนุมัติแล้ว: ' . $i['code'] . ' — ' . $i['clinic'], $msg, ['cost.edit', ['id' => $id]]);
}

/** ตีกลับให้แก้ (กลับเป็นร่าง) */
function cost_reject(int $id, ?string $note): void
{
    if (!is_cost_approver()) throw new ForbiddenError('ตีกลับได้เฉพาะผู้อนุมัติ');
    $c = cost_find($id);
    if (!$c || $c['status'] !== 'submitted') throw new AppError('Cost sheet นี้ไม่ได้รออนุมัติ');
    $note = v_maxlen(s($note), 255, 'เหตุผล');
    if ($note === null) throw new AppError('กรุณาระบุเหตุผลที่ตีกลับ');
    tx(function () use ($id, $note) {
        db_update('sure_cost_sheets', 'inspection_id', $id, ['status' => 'draft', 'reject_note' => $note]);
        cost_log($id, 'reject', $note);
        insp_refresh_status($id);
    });
    $i = insp_require($id);
    if ($c['submitted_by'] && $c['submitted_by'] !== current_user_id()) notify($c['submitted_by'], 'cost', 'ตีกลับ Cost sheet: ' . $i['code'], $note, ['cost.edit', ['id' => $id]]);
}

/**
 * GM เลือกผู้รับผิดชอบ Cost sheet (2.11) — Manager ได้หลายคน · ว่าง = GM คนเดียว
 * คนที่เลือก: เห็น Cost sheet / ใส่ราคา / อนุมัติ · Manager คนอื่นไม่เห็น Cost sheet
 */
function cost_members_set(array $ids): void
{
    require_gm();
    $want = [];
    foreach ($ids as $uid) {
        $uid = (string) $uid;
        if ($uid === '') continue;
        if (!val('SELECT id FROM users WHERE id = ? AND role = ? AND active = 1', [$uid, ROLE_MANAGER])) throw new AppError('ผู้รับผิดชอบ Cost sheet ต้องเป็น Manager ที่ใช้งานอยู่');
        $want[$uid] = true;
    }
    if (count($want) > 20) throw new AppError('ผู้รับผิดชอบ Cost sheet ได้ไม่เกิน 20 คน');
    $added = tx(function () use ($want) {
        $have = array_column(all('SELECT user_id FROM sure_cost_members'), 'user_id', 'user_id');
        foreach (array_diff_key($have, $want) as $uid => $_) q('DELETE FROM sure_cost_members WHERE user_id = ?', [$uid]);
        $added = array_keys(array_diff_key($want, $have));
        foreach ($added as $uid) q('INSERT INTO sure_cost_members (user_id, created_at, created_by) VALUES (?, ?, ?)', [$uid, now6(), current_user_id()]);
        // เวอร์ชันก่อน 2.11 ใช้ผู้อนุมัติคนเดียว — เก็บคนแรกไว้เผื่อย้อนเวอร์ชัน
        setting_set('cost_approver_id', array_keys($want)[0] ?? null);
        return $added;
    });
    unset($GLOBALS['__COST_MEMBERS']);
    foreach ($added as $uid) {
        if ((string) $uid !== current_user_id()) notify((string) $uid, 'cost', 'คุณเป็นผู้รับผิดชอบ Cost sheet แล้ว', 'เห็น Cost sheet / ใส่ราคาประเมิน + ราคาจริง / อนุมัติ ได้ที่ เครื่องมือสอง › Cost sheet', ['cost', []]);
    }
}

// ---------------------------------------------------------------- รูปเครื่องในหัวข้อ 1

function cost_photo(int $id, string $purpose): ?array
{
    return one('SELECT * FROM sure_files WHERE owner_type = ? AND owner_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1', ['cost', (string) $id, $purpose]);
}

function cost_upload_photo(int $id, string $purpose, string $field): void
{
    require_cost();
    if (!in_array($purpose, ['photo_device', 'photo_plate'], true)) throw new AppError('ประเภทรูปไม่ถูกต้อง');
    $c = cost_find($id);
    if (!$c) throw new NotFoundError('ยังไม่ได้เริ่ม Cost sheet');
    if (!cost_can_edit_est($c)) throw new AppError('Cost sheet แนบเอกสารที่เซ็นแล้ว — ล็อก เปลี่ยนรูปไม่ได้');
    $old = cost_photo($id, $purpose);
    file_store_upload($field, 'cost', (string) $id, $purpose, true);
    if ($old) file_delete($old);
}

// ---------------------------------------------------------------- เอกสารอนุมัติที่เซ็นแล้ว
// อนุมัติในระบบด้วยปุ่ม (ใช้ต่อในระบบ) → ดาวน์โหลด PDF ไปพิมพ์ → ผู้บริหารเซ็นบนกระดาษ → สแกน/ถ่ายรูปแล้วอัปโหลดกลับมาที่ใบนั้น

const COST_SIGNED_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

function cost_signed_docs(int $id): array
{
    return all('SELECT f.*, u.name AS uploader FROM sure_files f LEFT JOIN users u ON u.id = f.created_by
                WHERE f.owner_type = ? AND f.owner_id = ? AND f.purpose = ? ORDER BY f.id', ['cost', (string) $id, 'signed']);
}

function cost_signed_can_attach(int $id): void
{
    require_cost();
    $c = cost_find($id);
    if (!$c) throw new NotFoundError('ยังไม่ได้เริ่ม Cost sheet');
    if ($c['status'] !== 'approved') throw new AppError('แนบเอกสารที่เซ็นแล้วได้หลังกดอนุมัติในระบบ');
}

function cost_signed_store(int $id, array $f): array
{
    if (!in_array($f['mime'], COST_SIGNED_TYPES, true)) {
        file_delete($f);
        throw new AppError('เอกสารที่เซ็นแล้ว รับเฉพาะ PDF หรือรูปภาพ (JPG / PNG)');
    }
    cost_log($id, 'signed', mb_substr($f['orig_name'], 0, 255));
    return $f;
}

/** อัปโหลดเอกสารที่เซ็นแล้ว (PDF / รูป · ไม่เกิน 10 MB · หลายไฟล์ได้ เช่น ถ่ายทีละหน้า) */
function cost_upload_signed(int $id, string $field): array
{
    cost_signed_can_attach($id);
    return cost_signed_store($id, file_store_upload($field, 'cost', (string) $id, 'signed', false, ['title' => 'เอกสารอนุมัติที่เซ็นแล้ว']));
}

/** แนบจากไฟล์ใน path (ใช้ใน automated test) */
function cost_attach_signed_path(int $id, string $path, string $name): array
{
    cost_signed_can_attach($id);
    return cost_signed_store($id, file_store_path($path, $name, 'cost', (string) $id, 'signed', false, ['title' => 'เอกสารอนุมัติที่เซ็นแล้ว']));
}

function cost_signed_require(int $fileId): array
{
    require_cost();
    $f = file_find($fileId);
    if (!$f || $f['owner_type'] !== 'cost' || $f['purpose'] !== 'signed') throw new NotFoundError('ไม่พบเอกสาร');
    return $f;
}

/** ลบเอกสารที่เซ็นแล้ว: GM เท่านั้น (ลบไฟล์สุดท้ายแล้ว Cost sheet กลับมาแก้ได้) */
function cost_delete_signed(int $fileId): array
{
    $f = cost_signed_require($fileId);
    if (!is_gm()) throw new ForbiddenError('เอกสารที่เซ็นแล้วลบได้เฉพาะ GM');
    file_delete($f);
    cost_log((int) $f['owner_id'], 'signed_del', mb_substr($f['orig_name'], 0, 255));
    return $f;
}

/** จำนวน Cost sheet ที่อนุมัติแล้วแต่ยังไม่ได้แนบเอกสารที่เซ็น */
function cost_unsigned_count(): int
{
    return (int) val("SELECT COUNT(*) FROM sure_cost_sheets c WHERE c.status = 'approved' AND NOT EXISTS
        (SELECT 1 FROM sure_files f WHERE f.owner_type = 'cost' AND f.owner_id = CAST(c.inspection_id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci AND f.purpose = 'signed')");
}

// ---------------------------------------------------------------- รับเข้า SURE (ตาราง D + T)

/** ต้นทุนเครื่องสำหรับตาราง T: ใช้ราคาจริงของแต่ละส่วนถ้ามี ไม่งั้นใช้ราคาประเมิน */
function cost_sure_amounts(array $calc): array
{
    $pick = function ($row) { return $row[2] ?? $row[1] ?? 0.0; };
    $r = $calc['rows'];
    return [
        'cost' => $pick($r['buy']),
        'refurb' => $pick($r['acc']) + $pick($r['part']) + $pick($r['refurb']),
        'other' => $pick($r['labor']) + $pick($r['other']),
    ];
}

function fmt2($v): string
{
    return number_format((float) $v, 2, '.', '');
}

/** สร้างเครื่องใน SURE จาก cost sheet ที่อนุมัติแล้ว คืนรหัสเครื่อง */
function cost_merge(int $id, array $in): string
{
    require_cost();
    $c = cost_find($id);
    $i = insp_require($id);
    if (!$c || $c['status'] !== 'approved') throw new AppError('รับเข้า SURE ได้หลังอนุมัติ Cost sheet แล้วเท่านั้น');
    if ($i['device_id']) throw new AppError('งานนี้รับเข้า SURE แล้ว เป็นเครื่อง ' . $i['device_id']);
    foreach (['brand' => 'ยี่ห้อ', 'model' => 'รุ่น', 'serial' => 'Serial Number'] as $k => $label) {
        if (s($c[$k]) === null) throw new AppError('กรุณากรอก ' . $label . ' ในหัวข้อ 1 ของ Cost sheet ก่อน (เปิดแก้ไขใหม่)');
    }
    $items = cost_items($id);
    $calc = cost_calc($c, $items);
    $acc = implode(', ', array_map(function ($r) { return $r['name']; }, $items['acc']));
    $amt = cost_sure_amounts($calc);
    $year = preg_match('/(19|20)\d{2}/', (string) $c['year_made'], $m) ? $m[0] : null;
    return tx(function () use ($id, $c, $i, $in, $acc, $amt, $year) {
        $dev = rec_save('D', null, [
            'id' => s($in['dev_id'] ?? null) ?? next_code('D'), 'regdate' => s($in['regdate'] ?? null) ?? sure_today(),
            'cat' => $in['cat'] ?? null, 'brand' => $c['brand'], 'model' => $c['model'], 'serial' => $c['serial'], 'year' => $year,
            'acc' => mb_substr($acc, 0, 500) ?: null, 'photos' => $i['drive_link'], 'acq' => $in['acq'] ?? null,
            'seller' => s($in['seller'] ?? null) ?? $i['cust'], 'inspect' => $i['onsite_date'],
            // ราคาตั้งขายใน SURE เก็บแบบก่อน VAT (เทียบกับต้นทุนคิด GP) = ราคาที่อนุมัติ (รวม VAT) ถอด VAT
            'evalform' => $i['code'], 'approver' => user_name($c['approved_by']), 'listprice' => fmt2(cost_price_ex_vat($c['approved_price'])),
            'stock' => $in['stock'] ?? null, 'note' => 'รับเข้าจากงาน Inspect ' . $i['code'],
        ]);
        rec_save('T', null, ['dev' => $dev, 'cost' => fmt2($amt['cost']), 'refurb' => fmt2($amt['refurb']), 'other' => fmt2($amt['other']),
            'note' => 'จาก Cost sheet ' . $i['code'] . ' (ราคาจริงถ้ามี ไม่งั้นใช้ราคาประเมิน)']);
        db_update('sure_inspections', 'id', $id, ['device_id' => $dev]);
        cost_log($id, 'merge', 'รับเข้า SURE เป็นเครื่อง ' . $dev);
        return $dev;
    });
}

/** ผู้อนุมัติลงราคาจริงแล้ว → อัปเดตต้นทุนเครื่อง (T) ใน SURE ให้ตรง */
function cost_sync_sure_cost(int $id): void
{
    $dev = val('SELECT device_id FROM sure_inspections WHERE id = ?', [$id]);
    if (!$dev) return;
    $t = rec_raw_lock('T', $dev);
    if (!$t) return;
    $c = cost_find($id);
    $amt = cost_sure_amounts(cost_calc($c, cost_items($id)));
    rec_save('T', $dev, ['dev' => $dev, 'cost' => fmt2($amt['cost']), 'refurb' => fmt2($amt['refurb']), 'other' => fmt2($amt['other']),
        'paidseller' => $t['paidseller'] ?? null, 'note' => $t['note'] ?? null]);
}

// ---------------------------------------------------------------- ต้นทุนเครื่อง (T) ลิงก์กับ Cost sheet
// ผู้บริหารเลือกงาน Inspect ที่ Cost sheet อนุมัติแล้ว → ต้นทุนรับซื้อ / ค่าซ่อม / ค่าใช้จ่ายอื่น ดึงจาก Cost sheet และตรงกันเสมอ
// (ราคาจริงถ้ามี ไม่งั้นราคาประเมิน — ผู้อนุมัติลงราคาจริงแล้วต้นทุนเครื่องอัปเดตตาม)

/** งาน Inspect ที่ลิงก์กับเครื่องนี้ (null = ยังไม่ลิงก์) */
function cost_linked_inspection(string $dev): ?array
{
    $r = one('SELECT i.id, i.code FROM sure_inspections i WHERE i.device_id = ? ORDER BY i.id LIMIT 1', [$dev]);
    return $r ?: null;
}

/**
 * ตัวเลือกงาน Inspect สำหรับฟอร์มต้นทุนเครื่อง: Cost sheet อนุมัติแล้ว ไม่ยกเลิก และยังไม่ลิงก์กับเครื่องอื่น
 * [id => ['code', 'label', 'serial', 'amt' => [cost, refurb, other], 'dev' => เครื่องใน SURE ที่ Serial ตรงกัน (ช่วยเลือกให้)]]
 */
function cost_link_options(?string $dev = null): array
{
    require_manager();
    if (!can_cost()) return []; // 2.11: Manager ที่ไม่ได้รับผิดชอบ Cost sheet ไม่เห็นรายการ Cost sheet (ลิงก์ใหม่ไม่ได้)
    $serials = [];
    foreach (all('SELECT d.id, d.serial FROM sure_devices d LEFT JOIN sure_costs t ON t.dev = d.id WHERE t.dev IS NULL OR d.id = ?', [(string) $dev]) as $d) {
        if (s($d['serial']) !== null) $serials[mb_strtolower(trim($d['serial']))] = $d['id'];
    }
    $out = [];
    $rows = all("SELECT c.*, i.id AS insp_id, i.code, i.device_id FROM sure_inspections i JOIN sure_cost_sheets c ON c.inspection_id = i.id
                 WHERE c.status = 'approved' AND i.cancelled_at IS NULL AND (i.device_id IS NULL OR i.device_id = ?) ORDER BY i.year DESC, i.seq DESC LIMIT 300", [(string) $dev]);
    foreach ($rows as $r) {
        $id = (int) $r['insp_id'];
        $amt = cost_sure_amounts(cost_calc($r, cost_items($id)));
        $bm = trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? ''));
        $out[$id] = ['code' => $r['code'], 'serial' => $r['serial'], 'amt' => $amt,
            'label' => $r['code'] . ' · ' . ($bm !== '' ? $bm : ($r['device_name'] ?? '—')) . ($r['serial'] ? ' · S/N ' . $r['serial'] : '') . ' · ต้นทุนรวม ' . money(array_sum($amt)),
            'dev' => $r['device_id'] ?: ($r['serial'] ? ($serials[mb_strtolower(trim($r['serial']))] ?? null) : null)];
    }
    return $out;
}

/**
 * บันทึกต้นทุนเครื่อง (T) — ถ้าเลือกงาน Inspect (หรือเครื่องลิงก์ไว้แล้ว) ต้นทุนทั้ง 3 ช่องมาจาก Cost sheet (ผู้ใช้แก้เองไม่ได้)
 * และผูกงาน Inspect กับเครื่องนี้ (เติมเลขที่แบบฟอร์มประเมิน / ผู้อนุมัติ / ราคาตั้งขายของเครื่องถ้ายังว่าง)
 */
function cost_save_device_cost(?string $pk, array $input, ?string $inspId): string
{
    require_manager();
    $dev = s($pk) ?? strtoupper((string) s($input['dev'] ?? null));
    $linked = $dev !== '' ? cost_linked_inspection($dev) : null;
    $want = s($inspId) !== null ? (int) $inspId : ($linked ? (int) $linked['id'] : 0);
    if (!$want) return rec_save('T', $pk, $input);
    if (!$linked && !can_cost()) throw new ForbiddenError('ลิงก์ต้นทุนเครื่องกับ Cost sheet ได้เฉพาะผู้รับผิดชอบ Cost sheet และ GM');
    if ($linked && (int) $linked['id'] !== $want) throw new AppError('เครื่อง ' . $dev . ' ลิงก์กับ Cost sheet ' . $linked['code'] . ' อยู่แล้ว');
    $i = insp_require($want);
    $c = cost_find($want);
    if (!$c || $c['status'] !== 'approved') throw new AppError('Cost sheet ' . $i['code'] . ' ยังไม่อนุมัติ — ดึงต้นทุนได้หลังอนุมัติ');
    if ($i['status'] === 'cancelled') throw new AppError('งาน ' . $i['code'] . ' ยกเลิกแล้ว');
    if ($i['device_id'] && $i['device_id'] !== $dev) throw new AppError('Cost sheet ' . $i['code'] . ' ลิงก์กับเครื่อง ' . $i['device_id'] . ' แล้ว');
    $amt = cost_sure_amounts(cost_calc($c, cost_items($want)));
    $input['cost'] = fmt2($amt['cost']);
    $input['refurb'] = fmt2($amt['refurb']);
    $input['other'] = fmt2($amt['other']);
    return tx(function () use ($pk, $input, $i, $c, $want, $linked) {
        $saved = rec_save('T', $pk, $input);
        if (!$linked) {
            db_update('sure_inspections', 'id', $want, ['device_id' => $saved]);
            $df = tdef('D')['fields'];
            foreach (['evalform' => $i['code'], 'approver' => user_name($c['approved_by']), 'listprice' => fmt2(cost_price_ex_vat($c['approved_price']))] as $k => $v) {
                $col = fcol($df[$k], $k);
                q("UPDATE sure_devices SET `$col` = ? WHERE id = ? AND (`$col` IS NULL OR `$col` = '')", [$v, $saved]);
            }
            cost_log($want, 'link', 'ต้นทุนเครื่อง ' . $saved . ' ดึงจาก Cost sheet นี้');
            ds_reset();
        }
        return $saved;
    });
}

/** รายการ cost sheet สำหรับหน้า "Cost sheet" (Manager / GM) */
function cost_list(array $f): array
{
    $where = ["i.status IN ('se', 'ready', 'costing', 'submitted', 'approved')"];
    $p = [];
    if (s($f['status'] ?? null) !== null) {
        $where[] = 'i.status = ?';
        $p[] = $f['status'];
    }
    if (s($f['year'] ?? null) !== null) {
        $where[] = 'i.year = ?';
        $p[] = (int) $f['year'];
    }
    $signedCount = "(SELECT COUNT(*) FROM sure_files f WHERE f.owner_type = 'cost' AND f.owner_id = CAST(i.id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci AND f.purpose = 'signed')";
    if (($f['signed'] ?? '') === '0') $where[] = "c.status = 'approved' AND $signedCount = 0";
    if (($q = s($f['q'] ?? null)) !== null) {
        $where[] = '(i.code LIKE ? OR i.clinic LIKE ? OR c.serial LIKE ? OR c.model LIKE ? OR i.serial LIKE ?)';
        for ($n = 0; $n < 5; $n++) $p[] = '%' . $q . '%';
    }
    return all('SELECT i.id, i.code, i.clinic, i.status, i.device_id, i.year, c.brand, c.model, c.serial, c.target_price, c.approved_price, c.approved_at, c.approved_by,
                ' . $signedCount . ' AS signed_docs
                FROM sure_inspections i LEFT JOIN sure_cost_sheets c ON c.inspection_id = i.id
                WHERE ' . implode(' AND ', $where) . ' ORDER BY i.year DESC, i.seq DESC LIMIT 500', $p);
}

// ---------------------------------------------------------------- PDF

function pdf_available(): bool
{
    return is_file(ROOT_DIR . '/vendor/autoload.php');
}

function cost_mpdf(string $title): \Mpdf\Mpdf
{
    if (!pdf_available()) throw new AppError('ไม่พบไลบรารีสร้าง PDF (โฟลเดอร์ vendor) — อัปโหลดไฟล์ zip เวอร์ชันล่าสุดให้ครบ');
    if (!extension_loaded('gd')) throw new AppError('โฮสต์นี้ไม่มี PHP extension gd (ต้องใช้สร้าง PDF) — เปิดใน cPanel › Select PHP Version › Extensions');
    require_once ROOT_DIR . '/vendor/autoload.php';
    @ini_set('memory_limit', '512M');
    @set_time_limit(300);
    $tmp = STORAGE_DIR . '/tmp/mpdf';
    if (!is_dir($tmp)) @mkdir($tmp, 0750, true);
    // 2.7: ฟอนต์ IBM Plex Sans Thai (app/fonts) — ไทย อังกฤษ ตัวเลข ชุดเดียวกัน · useOTL = วางสระ / วรรณยุกต์ และตัดคำไทยถูกต้อง
    $fontDirs = (new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'];
    $fontData = (new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'];
    $plex = is_file(APP_DIR . '/fonts/IBMPlexSansThai-Regular.ttf');
    $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $tmp,
        'fontDir' => array_merge($fontDirs, [APP_DIR . '/fonts']),
        'fontdata' => $fontData + ['plexthai' => ['R' => 'IBMPlexSansThai-Regular.ttf', 'B' => 'IBMPlexSansThai-SemiBold.ttf', 'useOTL' => 0xFF]],
        'default_font' => $plex ? 'plexthai' : 'garuda', 'useSubstitutions' => true, 'backupSubsFont' => ['dejavusanscondensed'],
        'margin_left' => 11, 'margin_right' => 11, 'margin_top' => 11, 'margin_bottom' => 13, 'margin_footer' => 6,
    ]);
    $mpdf->use_kwt = true; // หัวข้อไม่ถูกแยกจากตารางที่ตามมา
    $mpdf->SetTitle($title);
    $mpdf->SetAuthor(APP_NAME);
    return $mpdf;
}

/**
 * เพิ่มเอกสารที่เซ็นแล้วลงใน PDF: รูป (JPG / PNG / WebP) = 1 หน้า A4 ย่อให้พอดี · PDF = นำเข้าทุกหน้าตามขนาดเดิม
 * ตรวจทุกไฟล์ก่อนเพิ่มหน้า — ถ้ามีไฟล์ที่อ่านไม่ได้ (PDF เข้ารหัส / บีบอัดแบบที่ตัวอ่านไม่รองรับ) คืน false โดยไม่เพิ่มอะไรเลย
 */
function cost_pdf_add_signed(\Mpdf\Mpdf $mpdf, array $docs): bool
{
    $plan = [];
    try {
        foreach ($docs as $f) {
            $path = file_path($f);
            if (!is_file($path)) return false;
            if ($f['mime'] === 'application/pdf') {
                $n = $mpdf->setSourceFile($path);
                if ($n < 1) return false;
                $plan[] = ['pdf', $path, $n];
            } else {
                $size = @getimagesize($path);
                if (!$size || $size[0] < 1 || $size[1] < 1) return false;
                $plan[] = ['img', $path, $size];
            }
        }
        foreach ($plan as [$kind, $path, $info]) {
            if ($kind === 'pdf') {
                $mpdf->setSourceFile($path);
                for ($p = 1; $p <= $info; $p++) {
                    $tpl = $mpdf->importPage($p);
                    $sz = $mpdf->getTemplateSize($tpl);
                    $mpdf->AddPageByArray(['orientation' => $sz['width'] > $sz['height'] ? 'L' : 'P', 'sheet-size' => [$sz['width'], $sz['height']]]);
                    $mpdf->useTemplate($tpl);
                }
            } else {
                [$w, $h] = $info;
                $land = $w > $h;
                $mpdf->AddPageByArray(['orientation' => $land ? 'L' : 'P', 'sheet-size' => 'A4']);
                $pw = $land ? 297 : 210;
                $ph = $land ? 210 : 297;
                $scale = min(($pw - 10) / $w, ($ph - 10) / $h);
                $iw = $w * $scale;
                $ih = $h * $scale;
                $mpdf->Image($path, ($pw - $iw) / 2, ($ph - $ih) / 2, $iw, $ih, '', '', true, false);
            }
        }
    } catch (\Throwable $e) {
        error_log('cost_pdf_add_signed: ' . $e->getMessage());
        return false;
    }
    return true;
}

/**
 * PDF ของ cost sheet ที่อนุมัติแล้ว (หลายเครื่องรวมไฟล์เดียวได้) — ใบที่แนบเอกสารที่เซ็นแล้ว ใช้เอกสารที่เซ็นแทนใบที่ระบบสร้าง
 * (ถ้าเอกสารที่เซ็นรวมเข้า PDF ไม่ได้ ใช้ใบที่ระบบสร้างแทนใบนั้น)
 * ฟอนต์ไทย Garuda ฝังในไฟล์ PDF (ตัดคำ/วางสระวรรณยุกต์ถูกต้อง) · ☐☑ ใช้ฟอนต์ DejaVu แทน
 * $dest: D = ดาวน์โหลด · I = เปิดดูในเบราว์เซอร์ · S = คืนเป็นข้อความ (ใส่ใน ZIP)
 */
function cost_pdf(array $ids, string $filename, string $dest = 'D')
{
    require_cost();
    $mpdf = cost_mpdf($filename);
    $first = true;
    foreach ($ids as $id) {
        $c = cost_find((int) $id);
        if (!$c || $c['status'] !== 'approved') continue;
        $docs = cost_signed_docs((int) $id);
        if ($docs && cost_pdf_add_signed($mpdf, $docs)) {
            $first = false;
            continue;
        }
        $data = cost_view_data((int) $id);
        $html = render_to_string('cost/pdf', $data);
        // ท้ายกระดาษ: รหัสงาน · หน้า (นับเฉพาะใบนี้)
        $mpdf->SetHTMLFooter('<table width="100%" style="font-family:' . (is_file(APP_DIR . '/fonts/IBMPlexSansThai-Regular.ttf') ? 'plexthai' : 'garuda') . '; font-size:7.5pt; color:#7a8794; border:none"><tr><td style="border:none">'
            . e($data['i']['code']) . ' · ' . e(APP_NAME) . ' · พิมพ์ ' . e(date('d/m/Y H:i')) . '</td><td style="border:none; text-align:right">หน้า {PAGENO} / {nb}</td></tr></table>');
        if (!$first) $mpdf->AddPageByArray(['orientation' => 'P', 'sheet-size' => 'A4', 'resetpagenum' => 1]);
        $mpdf->WriteHTML($html);
        $first = false;
    }
    if ($first) throw new AppError('ไม่มี Cost sheet ที่อนุมัติแล้วให้สร้าง PDF');
    if ($dest === 'S') return $mpdf->Output($filename, \Mpdf\Output\Destination::STRING_RETURN);
    // ไฟล์ที่ระบบสร้างเอง: ไม่ส่ง CSP ของหน้าเว็บ (บางเบราว์เซอร์ไม่ยอมแสดง PDF เมื่อมี CSP) · I = เปิดดูในเบราว์เซอร์ (iPad / มือถือ / แอป LINE) · D = ดาวน์โหลด
    header_remove('Content-Security-Policy');
    return $mpdf->Output($filename, $dest === 'I' ? \Mpdf\Output\Destination::INLINE : \Mpdf\Output\Destination::DOWNLOAD);
}

/** ข้อมูลทั้งหมดของหน้า cost sheet / PDF */
function cost_view_data(int $id): array
{
    $i = insp_require($id);
    $c = cost_find($id);
    $items = $c ? cost_items($id) : ['acc' => [], 'part' => [], 'refurb' => []];
    return [
        'i' => $i, 'c' => $c, 'items' => $items, 'calc' => $c ? cost_calc($c, $items) : null,
        'photoDevice' => $c ? cost_photo($id, 'photo_device') : null, 'photoPlate' => $c ? cost_photo($id, 'photo_plate') : null,
        'approverName' => $c && $c['approved_by'] ? user_name($c['approved_by']) : null,
        'seByName' => !empty($i['se_submitted_by']) ? user_name($i['se_submitted_by']) : null,
    ];
}
