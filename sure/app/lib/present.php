<?php
// การแสดงค่า: รูปแบบวันที่/เงิน/เปอร์เซ็นต์, ป้ายสถานะสี (สเปกหัวข้อ 8), ช่องกรอกของแต่ละฟิลด์

/** สีป้ายสถานะตามสเปกหัวข้อ 8 */
function badge_class($value): ?string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (['พร้อมขาย', 'ในประกัน', 'อยู่ใน MA', 'ชำระครบ', 'ปิดงาน', 'ภายใน 7 วัน'] as $v) $map[$v] = 'green';
        foreach (['ขายแล้ว – รอส่งมอบ', 'จองแล้ว', 'กำลังซ่อม / Refurbish', 'รอตรวจสภาพ', 'ประกันใกล้หมด', 'MA ใกล้หมด', 'ใกล้หมด (≤30 วัน)',
                     'ชำระบางส่วน', 'รับเรื่อง', 'กำลังดำเนินการ', 'วันนี้', 'เปิด / รอติดตาม', 'นอกประกัน – คิดค่าบริการ'] as $v) $map[$v] = 'amber';
        foreach (['หมดประกัน / ไม่มี MA', 'หมดประกัน', 'ยังไม่ชำระ', 'รออะไหล่', 'เลยกำหนด', 'รอชำระ'] as $v) $map[$v] = 'red';
        foreach (['ส่งมอบแล้ว', 'รอส่งมอบ', 'ยกเลิก', 'หยุดติดต่อ', 'ปิดสาขา'] as $v) $map[$v] = 'gray';
    }
    if (!is_string($value) || $value === '') return null;
    if (mb_substr($value, 0, 1) === '⚠') return 'red';
    return $map[$value] ?? null;
}

/** ค่าเป็นข้อความธรรมดา (ใช้ในตาราง ฟอร์ม และ export) */
function fmt_value(array $f, $v, bool $forCsv = false): string
{
    if ($v === null || $v === '') return '';
    switch ($f['type']) {
        case 'date':
            return $forCsv ? (string) $v : d($v);
        case 'money':
            return $forCsv ? number_format((float) $v, 2, '.', '') : number_format((float) $v, 2);
        case 'int':
            return $forCsv ? (string) (int) $v : number_format((int) $v);
        case 'percent':
            return number_format((float) $v * 100, 1) . '%';
    }
    return (string) $v;
}

/** ค่าเป็น HTML พร้อมป้ายสี / สีแดงเมื่อติดลบ */
function fmt_html(string $t, string $key, array $f, $v): string
{
    $text = fmt_value($f, $v);
    if ($text === '') return '';
    if (in_array($f['type'], ['money', 'percent', 'int'], true)) {
        $neg = (float) $v < 0;
        // หน้ารับชำระเงิน: ยอดคงค้างของการขาย > 0 แสดงสีแดง
        if ($t === 'P' && $key === 'balance' && (float) $v > 0) $neg = true;
        return $neg ? '<span class="neg">' . e($text) . '</span>' : e($text);
    }
    if (in_array($f['how'], ['option', 'auto'], true)) {
        $b = badge_class($text);
        if ($b) return '<span class="badge ' . $b . '">' . e($text) . '</span>';
    }
    if (in_array($key, ['docs', 'maps', 'photos'], true) && preg_match('#^https?://#i', $text)) {
        return '<a href="' . e($text) . '" target="_blank" rel="noopener noreferrer">' . e($text) . '</a>';
    }
    return e($text);
}

function is_numeric_type(array $f): bool
{
    return in_array($f['type'], ['money', 'int', 'percent'], true);
}

/** ตัวเลือกของ FK dropdown [รหัส => ข้อความ] + attribute ของแต่ละตัวเลือก */
function fk_options(string $src): array
{
    $ds = ds();
    $out = [];
    switch ($src) {
        case 'C':
            foreach ($ds['C'] as $id => $r) $out[$id] = ['label' => $id . ' · ' . $r['name'], 'attrs' => []];
            break;
        case 'B':
            foreach ($ds['B'] as $id => $r) $out[$id] = ['label' => $id . ' · ' . $r['bname'] . ($r['status'] === SURE_BRANCH_CLOSED ? ' (ปิดสาขา)' : ''), 'attrs' => ['data-parent' => $r['cust']]];
            break;
        case 'D':
            foreach ($ds['D'] as $id => $r) $out[$id] = ['label' => $id . ' · ' . dev_name($r) . ' · ' . $r['serial'] . ' · ' . $r['status'], 'attrs' => []];
            break;
        case 'S':
            foreach ($ds['S'] as $id => $r) $out[$id] = ['label' => $id . ' · ' . $r['custname'] . ' · ' . $r['dev'] . ($r['status'] === SURE_CANCELLED ? ' (ยกเลิก)' : ''), 'attrs' => []];
            break;
    }
    ksort($out, SORT_STRING);
    return $out;
}

function select_html(string $name, string $id, array $options, $value, array $attrs = [], string $blank = '— เลือก —'): string
{
    $html = '<select' . attrs(['name' => $name, 'id' => $id] + $attrs) . '>';
    $html .= '<option value="">' . e($blank) . '</option>';
    foreach ($options as $k => $o) {
        $label = is_array($o) ? $o['label'] : $o;
        $oa = is_array($o) ? $o['attrs'] : [];
        $html .= '<option' . attrs(['value' => (string) $k, 'selected' => (string) $k === (string) $value] + $oa) . '>' . e($label) . '</option>';
    }
    return $html . '</select>';
}

/**
 * ช่องของฟิลด์ในฟอร์ม
 * ฟิลด์อัตโนมัติ / รหัสหลักของแถวที่บันทึกแล้ว / ผู้ใช้ที่แก้ไม่ได้ → แสดง read-only สีเทา
 */
function form_field(string $t, string $key, array $f, ?array $row, bool $isNew, bool $editable, array $ctx = []): string
{
    $id = 'f_' . $key;
    $req = $f['req'] && $f['how'] !== 'auto' ? ' <span class="req">*</span>' : '';
    $label = '<label for="' . e($id) . '">' . e($f['label']) . $req . '</label>';
    $current = $row[$key] ?? null;
    $wide = $f['type'] === 'textarea' ? ' full' : '';

    $readonly = $f['how'] === 'auto' || !$editable || (!$isNew && ($f['how'] === 'pk' || $key === tdef($t)['pk']));
    if ($readonly) {
        $html = fmt_html($t, $key, $f, $current);
        $cls = $f['how'] === 'auto' ? 'auto' : 'auto locked';
        if ($f['type'] === 'textarea') $cls .= ' pre';
        return '<div class="field' . $wide . '">' . $label . '<div class="' . $cls . '" id="' . e($id) . '">' . ($html === '' ? '<span class="muted">—</span>' : $html) . '</div></div>';
    }

    $value = old($key, $current);
    if ($isNew && $value === null && isset($ctx['defaults'][$key])) $value = $ctx['defaults'][$key];
    $hint = isset($f['hint']) ? '<div class="hint">' . e($f['hint']) . '</div>' : '';
    $a = ['name' => $key, 'id' => $id, 'required' => $f['req']];

    if ($f['how'] === 'option') {
        $opts = [];
        foreach (option_values($f['src']) as $o) $opts[$o] = $o;
        if ($current !== null && $current !== '' && !isset($opts[$current])) $opts[$current] = $current . ' (ไม่อยู่ในรายการแล้ว)';
        $a['data-search'] = count($opts) > 12 ? '1' : null;
        $control = select_html($key, $id, $opts, $value, ['required' => $f['req'], 'data-search' => $a['data-search']]);
    } elseif ($f['how'] === 'fk') {
        $sa = ['required' => $f['req'], 'data-search' => '1'];
        if (isset($ctx['filter_by'][$key])) $sa['data-filter-by'] = 'f_' . $ctx['filter_by'][$key];
        if (isset($ctx['next_codes'][$key])) {
            $sa['data-next-codes'] = json_encode($ctx['next_codes'][$key], JSON_UNESCAPED_UNICODE);
            $sa['data-next-target'] = 'f_' . tdef($t)['pk'];
        }
        $opts = $ctx['fk_options'][$key] ?? fk_options($f['src']);
        $control = select_html($key, $id, $opts, $value, $sa);
    } elseif ($f['type'] === 'textarea') {
        $control = '<textarea' . attrs($a + ['rows' => 3]) . '>' . e($value) . '</textarea>';
    } else {
        $a['value'] = $value;
        if ($f['type'] === 'date') {
            $a['type'] = 'date';
            $a['min'] = DATE_MIN;
            $a['max'] = DATE_MAX;
        } elseif ($f['type'] === 'money') {
            $a['type'] = 'text';
            $a['inputmode'] = 'decimal';
            $a['data-money'] = !empty($f['signed']) ? 'signed' : '1';
            if ($value !== null && $value !== '' && is_numeric($value)) $a['value'] = number_format((float) $value, 2, '.', ',');
        } elseif ($f['type'] === 'int') {
            $a['type'] = 'number';
            $a['min'] = '0';
            $a['step'] = '1';
        } else {
            $a['type'] = 'text';
            $a['maxlength'] = (string) ($f['max'] ?? 255);
            if ($f['how'] === 'pk') $a['autocomplete'] = 'off';
        }
        $control = '<input' . attrs($a) . '>';
    }
    if ($f['how'] === 'pk' && isset($ctx['next_code'])) {
        $hint = '<div class="hint next-code">รหัสถัดไป: <b data-next-label>' . e($ctx['next_code']) . '</b></div>' . $hint;
    }
    return '<div class="field' . $wide . '">' . $label . $control . $hint . '</div>';
}

/** "บันทึกโดย / แก้ไขล่าสุดโดย" */
function audit_line(array $row): string
{
    if (empty($row['_created_at'])) return '';
    return 'บันทึกโดย ' . e(user_name($row['_created_by'] ?? null)) . ' · ' . e(dt($row['_created_at']))
        . ' / แก้ไขล่าสุดโดย ' . e(user_name($row['_updated_by'] ?? null)) . ' · ' . e(dt($row['_updated_at']));
}

/** ลิงก์ไปหน้ารายละเอียดของแถว */
function rec_url(string $t, $pk): string
{
    return url(tdef($t)['route'] . '.edit', ['id' => (string) $pk]);
}

// ---------------------------------------------------------------- 2.12: ค้นหาทุกอย่าง + สรุปแถวแบบสั้น

/** ชื่อหลักของแถว (ใช้ในผลค้นหา / รายการที่เกี่ยวข้อง / หัวการ์ด) */
function rec_title(string $t, array $r): string
{
    switch ($t) {
        case 'C': return (string) ($r['name'] ?? '');
        case 'B': return trim((string) ($r['bname'] ?? '')) ?: (string) ($r['custname'] ?? '');
        case 'A': return trim(($r['custname'] ?? '') . ($r['topic'] ? ' · ' . $r['topic'] : ''));
        case 'D': return trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? ''));
        case 'S': return (string) ($r['custname'] ?? '');
        case 'P': return (string) ($r['custname'] ?? '');
        case 'V': return trim(($r['devname'] ?? '') . ($r['type'] ? ' · ' . $r['type'] : ''));
        case 'T': return (string) ($r['dev'] ?? '');
    }
    return '';
}

/** รายละเอียดสั้นของแถว: คอลัมน์ในรายการที่ไม่ใช่รหัส / ชื่อหลัก 3 ช่องแรกที่มีค่า */
function rec_sub(string $t, array $r, int $max = 3, bool $noBadges = false): string
{
    $def = tdef($t);
    $fields = visible_fields($t);
    $skip = [$def['pk'], 'name', 'bname', 'custname', 'brand', 'model', 'devname', 'topic', 'type'];
    if ($noBadges) $skip = array_merge($skip, ['status', 'cover', 'jstatus', 'paystatus', 'wstatus', 'result', 'rel']); // แสดงเป็นป้ายแล้ว
    $out = [];
    foreach ($def['list'] as $k) {
        if (in_array($k, $skip, true) || !isset($fields[$k])) continue;
        $v = fmt_value($fields[$k], $r[$k] ?? null);
        if ($v === '' || $v === '–') continue;
        $out[] = $v;
        if (count($out) >= $max) break;
    }
    return implode(' · ', $out);
}

/** แถวตรงกับข้อความค้นหาไหม (ทุกฟิลด์ที่ผู้ใช้เห็น — เหมือนช่องค้นหาของหน้ารายการ) */
function rec_matches(array $r, array $fields, string $needle): bool
{
    foreach ($fields as $k => $f) {
        $v = $r[$k] ?? null;
        if ($v === null || $v === '') continue;
        if (mb_strpos(mb_strtolower((string) $v), $needle) !== false) return true;
        if ($f['type'] !== 'text' && $f['type'] !== 'textarea' && mb_strpos(fmt_value($f, $v), $needle) !== false) return true;
    }
    return false;
}

/** ค้นหาทุกตาราง SURE ที่ผู้ใช้เห็น [t => ['total' => n, 'rows' => [แถวแรก ๆ]]] */
function global_search(string $q, int $per = 5): array
{
    $needle = mb_strtolower(trim($q));
    if ($needle === '' || !can_view_sure()) return [];
    $ds = ds();
    $out = [];
    foreach (['C', 'B', 'D', 'S', 'V', 'A', 'P', 'T'] as $t) {
        if (tdef($t)['mgr'] && !is_manager()) continue;
        $fields = visible_fields($t);
        $hits = [];
        foreach ($ds[$t] as $r) if (rec_matches($r, $fields, $needle)) $hits[] = $r;
        if (!$hits) continue;
        $pk = tdef($t)['pk'];
        usort($hits, function ($a, $b) use ($pk) { return strnatcmp((string) $b[$pk], (string) $a[$pk]); });
        $out[$t] = ['total' => count($hits), 'rows' => array_slice($hits, 0, $per)];
    }
    return $out;
}

/** ไอคอนของตาราง */
function table_icon(string $t): string
{
    return ['C' => 'users', 'B' => 'building', 'A' => 'chat', 'D' => 'device', 'S' => 'tag', 'P' => 'card', 'V' => 'wrench', 'T' => 'coins'][$t] ?? 'search';
}

// ---------------------------------------------------------------- 2.12: หน้าดูข้อมูล (ไม่ใช่ฟอร์ม)

/** ค่าในหน้าดูข้อมูล: รหัสที่อ้างถึงตารางอื่นเป็นลิงก์ · เบอร์โทรกดโทรได้ · อีเมลกดส่งได้ */
function view_value_html(string $t, string $key, array $f, $v): string
{
    if ($v === null || $v === '') return '';
    $ref = null;
    if ($f['how'] === 'fk') $ref = $f['src'];
    // รหัสที่ระบบดึงมาเอง (ฟิลด์อัตโนมัติ) ซึ่งเป็นรหัสของตารางอื่น
    $autoRefs = ['D' => ['buyer' => 'C', 'branch' => 'B', 'soid' => 'S'], 'V' => ['owner' => 'C'], 'P' => ['cust' => 'C', 'dev' => 'D']];
    if ($ref === null && isset($autoRefs[$t][$key])) $ref = $autoRefs[$t][$key];
    if ($ref !== null && (!tdef($ref)['mgr'] || is_manager())) {
        return '<a href="' . e(rec_url($ref, (string) $v)) . '">' . e((string) $v) . '</a>';
    }
    if (in_array($key, ['phone', 'phone2'], true)) {
        $digits = preg_replace('/[^0-9+]/', '', (string) $v);
        if (strlen($digits) >= 6) return '<a href="tel:' . e($digits) . '">' . e((string) $v) . '</a>';
    }
    if ($key === 'email' && filter_var((string) $v, FILTER_VALIDATE_EMAIL)) return '<a href="mailto:' . e((string) $v) . '">' . e((string) $v) . '</a>';
    if ($key === 'social' && preg_match('#^https?://#i', (string) $v)) return '<a href="' . e((string) $v) . '" target="_blank" rel="noopener noreferrer">' . e((string) $v) . '</a>';
    return fmt_html($t, $key, $f, $v);
}

/** ปุ่มลัดบนหัวการ์ด: โทร · LINE · อีเมล · แผนที่ · โฟลเดอร์เอกสาร [[ข้อความ, href, ไอคอน, เปิดแท็บใหม่]] */
function rec_quick_actions(string $t, array $r): array
{
    $out = [];
    foreach (['phone' => 'โทร', 'phone2' => 'โทรสำรอง'] as $k => $label) {
        $digits = preg_replace('/[^0-9+]/', '', (string) ($r[$k] ?? ''));
        if (strlen($digits) >= 6) $out[] = [$label, 'tel:' . $digits, 'phone', false];
    }
    $line = trim((string) ($r['line'] ?? ''));
    if ($line !== '' && preg_match('/^@?[A-Za-z0-9._-]{2,40}$/', $line)) $out[] = ['LINE', 'https://line.me/R/ti/p/' . rawurlencode(strpos($line, '@') === 0 ? $line : '~' . $line), 'message', true];
    if (filter_var((string) ($r['email'] ?? ''), FILTER_VALIDATE_EMAIL)) $out[] = ['อีเมล', 'mailto:' . $r['email'], 'chat', false];
    foreach (['maps' => ['แผนที่', 'building'], 'docs' => ['เอกสาร', 'clipboard'], 'photos' => ['รูป / รายงาน', 'camera']] as $k => [$label, $ic]) {
        if (preg_match('#^https?://#i', (string) ($r[$k] ?? ''))) $out[] = [$label, (string) $r[$k], $ic, true];
    }
    if ($t === 'C') $out[] = ['สรุปลูกค้า', url('search', ['mode' => 'customer', 'code' => $r['id']]), 'search', false];
    if ($t === 'D') $out[] = ['สรุปเครื่อง', url('search', ['mode' => 'device', 'code' => $r['id']]), 'search', false];
    return $out;
}

/**
 * รายการที่เกี่ยวข้องของแถว (สูงสุด 5 แถวต่อกลุ่ม) [[ชื่อกลุ่ม, ตาราง, แถว, ทั้งหมด, ลิงก์ "เพิ่ม" (null = ไม่มี)]]
 * เฉพาะตารางที่ผู้ใช้เห็นได้
 */
function rec_related(string $t, array $r): array
{
    $ds = ds();
    $pk = (string) $r[tdef($t)['pk']];
    $groups = [
        'C' => [['สาขา', 'B', 'cust'], ['เครื่องที่ซื้อ', 'D', 'buyer'], ['การขาย', 'S', 'cust'], ['งานบริการ', 'V', 'owner'], ['ติดตามลูกค้า', 'A', 'cust']],
        'B' => [['เครื่องที่ติดตั้ง', 'D', 'branch'], ['การขาย', 'S', 'branch'], ['ติดตามลูกค้า', 'A', 'branch']],
        'D' => [['การขาย', 'S', 'dev'], ['งานบริการ', 'V', 'dev'], ['รับชำระเงิน', 'P', 'dev'], ['ติดตามลูกค้า', 'A', 'dev']],
        'S' => [['รับชำระเงิน', 'P', 'so']],
    ][$t] ?? [];
    $out = [];
    foreach ($groups as [$label, $rt, $col]) {
        $rd = tdef($rt);
        if ($rd['mgr'] && !is_manager()) continue;
        $rows = array_values(array_filter($ds[$rt], function ($x) use ($col, $pk) { return (string) ($x[$col] ?? '') === $pk; }));
        $rpk = $rd['pk'];
        usort($rows, function ($a, $b) use ($rpk) { return strnatcmp((string) $b[$rpk], (string) $a[$rpk]); });
        // "เพิ่ม" พร้อมเลือกรหัสให้แล้ว (เฉพาะคอลัมน์ที่เป็น FK กรอกเองได้)
        $add = null;
        if (can_edit_sure() && ($rd['fields'][$col]['how'] ?? '') === 'fk') {
            $params = [$col => $pk];
            if ($t === 'B' && isset($rd['fields']['cust'])) $params['cust'] = $r['cust'];
            $add = url($rd['route'] . '.new', $params);
        }
        $out[] = [$label, $rt, array_slice($rows, 0, 5), count($rows), $add];
    }
    return $out;
}

/** ป้ายสถานะของแถว (หัวหน้าดูข้อมูล + รายการแบบการ์ดบนมือถือ) — เฉพาะฟิลด์ที่ผู้ใช้เห็น */
function rec_badges(string $t, array $r, int $max = 3): array
{
    $fields = visible_fields($t);
    $out = [];
    foreach (['status', 'cover', 'jstatus', 'paystatus', 'wstatus', 'result', 'rel'] as $k) {
        $v = $r[$k] ?? null;
        if (!isset($fields[$k]) || $v === null || $v === '' || $v === '–') continue;
        $h = fmt_html($t, $k, $fields[$k], $v);
        if ($h === '') continue;
        $out[] = strpos($h, 'badge') !== false ? $h : '<span class="badge">' . $h . '</span>';
        if (count($out) >= $max) break;
    }
    return $out;
}
