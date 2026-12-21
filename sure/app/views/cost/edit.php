<?php
/** @var array $i @var array $c @var array $items @var array $calc */
$id = (int) $i['id'];
$estEdit = cost_can_edit_est($c);
$realEdit = cost_can_edit_real();
$canSave = $estEdit || $realEdit;
$approver = is_cost_approver();
$signed = (bool) $signedDocs; // แนบเอกสารที่เซ็นแล้ว = ล็อกถาวร
[$stLabel, $stColor] = cost_status_label($c['status']);
$m = function ($v) { return $v === null ? '' : number_format((float) $v, 2); };
$show = function ($v) { return $v === null ? '<span class="muted">—</span>' : number_format((float) $v, 2); };
/** ช่องเงิน: แก้ได้หรือแสดงอย่างเดียว */
$money = function (string $name, $value, bool $editable, string $extra = '') use ($m) {
    return '<input type="text" inputmode="decimal" data-money="1" name="' . e($name) . '" value="' . e($m($value)) . '"' . ($editable ? '' : ' readonly tabindex="-1" class="ro"') . $extra . '>';
};
$text = function (string $name, $value, bool $editable, string $ph = '') {
    return '<input type="text" name="' . e($name) . '" value="' . e($value) . '"' . ($ph !== '' ? ' placeholder="' . e($ph) . '"' : '') . ($editable ? '' : ' readonly tabindex="-1" class="ro"') . '>';
};
$risks = $c['risks'] ? explode('|', $c['risks']) : [];
$vat = (float) $calc['vat'];
?>
<div class="crumbs"><a href="<?= e(url('cost')) ?>">Cost sheet</a> › <a href="<?= e(url('inspect.view', ['id' => $id])) ?>"><?= e($i['code']) ?></a></div>
<div class="page-head">
  <div><h1>Cost Sheet: ประเมินต้นทุนเครื่องมือแพทย์</h1>
    <div class="sub"><span class="ref"><?= e($i['code']) ?></span> <span class="badge <?= e($stColor) ?>"><?= e($stLabel) ?></span> <?= e($i['clinic']) ?>
      · ผู้รับผิดชอบ / ผู้อนุมัติ: <b><?= e(cost_approver_label()) ?></b></div></div>
  <div class="actions">
    <?php if ($c['status'] === 'approved'): ?><a class="btn primary" href="<?= e(url('cost.pdf', ['id' => $id])) ?>" target="_blank" rel="noopener"><?= $signed ? 'เปิด PDF ที่เซ็นแล้ว' : 'เปิด PDF' ?></a><a class="btn" href="<?= e(url('cost.pdf', ['id' => $id, 'dl' => 1])) ?>" data-download>ดาวน์โหลด PDF</a><?php endif; ?>
    <a class="btn" href="<?= e(url('inspect.view', ['id' => $id])) ?>">ข้อมูลงาน Inspect</a>
    <?php if ($i['drive_link']): ?><a class="btn" href="<?= e($i['drive_link']) ?>" target="_blank" rel="noopener noreferrer">ลิงก์ Inspect หน้างาน ↗</a><?php endif; ?>
  </div>
</div>
<p class="lead">ใช้สำหรับประเมินต้นทุนการจัดซื้อ ซ่อมแซม ปรับสภาพ และกำหนดช่วงราคาขายของเครื่องมือแพทย์มือสอง/เครื่องปรับสภาพ
  · <b>ราคาประเมิน</b> = ประเมินจากข้อมูลของช่าง (worst case) · <b>ราคาจริง</b> = ผู้อนุมัติ (<?= e(cost_approver_label()) ?>) ลงหลังซ่อมจริง</p>

<?php if (!empty($i['se_submitted_at']) && ($seByName || s($i['se_note'] ?? null) !== null)): ?>
<div class="card se-info">
  <div class="card-head"><h2>ข้อมูลจาก Service Engineer</h2><span class="muted small">ส่งรายการ <?= e(dt($i['se_submitted_at'])) ?><?= $seByName ? ' โดย ' . e($seByName) : '' ?></span></div>
  <?php if (s($i['se_note'] ?? null) !== null): ?><div class="dm-cond se-note"><?= nl2br(e($i['se_note'])) ?></div><?php else: ?><p class="muted small">ไม่มีข้อมูลเบื้องต้นเพิ่มเติม — รายการอุปกรณ์ / อะไหล่อยู่ในหัวข้อ 3–5</p><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($c['reject_note'] && $c['status'] === 'draft'): ?><div class="flash warning">ถูกตีกลับ: <?= e($c['reject_note']) ?></div><?php endif; ?>
<?php if ($signed): ?><div class="flash info"><b>เซ็นแล้ว — Cost sheet ล็อก</b> แก้ไม่ได้<?= $realEdit ? ' · คุณยังลงราคาจริงหลังซ่อมได้' : '' ?> · ลบได้เฉพาะ GM (ลบทั้งงาน)</div>
<?php elseif ($estEdit && $c['status'] !== 'draft'): ?><div class="flash info"><?= $c['status'] === 'approved' ? 'อนุมัติแล้ว' : 'รออนุมัติ' ?> — ยังแก้ได้จนกว่าจะแนบเอกสารที่เซ็น<?= $c['status'] === 'approved' ? ' (แก้แล้วระบบแจ้งผู้อนุมัติ)' : '' ?></div><?php endif; ?>

<form method="post" action="<?= e(url('cost.save')) ?>" id="costform" class="costsheet" data-vat="<?= e($vat) ?>">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">

  <section class="card" id="sec1">
    <h2>1) ข้อมูลเครื่องมือแพทย์</h2>
    <div class="table-wrap"><table class="table cs">
      <thead><tr><th style="width:32%">รายการ</th><th>รายละเอียด</th></tr></thead>
      <tbody>
        <?php foreach (['photo_device' => ['รูปภาพเครื่อง', $photoDevice, 'วาง/แทรกรูปภาพด้านหน้าเครื่อง'], 'photo_plate' => ['รูปภาพ Serial Number / Nameplate', $photoPlate, 'วาง/แทรกรูปป้ายข้อมูลเครื่อง']] as $purpose => [$label, $ph, $hint]): ?>
        <tr><td><?= e($label) ?></td><td>
          <?php if ($ph): ?><a href="<?= e(url('cost.photo', ['f' => $ph['id']])) ?>" target="_blank" rel="noopener"><img class="cs-photo" src="<?= e(url('cost.photo', ['f' => $ph['id']])) ?>" alt="<?= e($label) ?>"></a><?php else: ?><span class="muted"><?= e($hint) ?></span><?php endif; ?>
          <?php if ($estEdit): ?><div class="upload-row"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" form="up_<?= e($purpose) ?>" aria-label="<?= e($label) ?>"><button class="btn sm" type="submit" form="up_<?= e($purpose) ?>"><?= $ph ? 'เปลี่ยนรูป' : 'อัปโหลดรูป' ?></button></div><?php endif; ?>
        </td></tr>
        <?php endforeach; ?>
        <tr><td>ชื่อเครื่อง / ประเภท</td><td><?= $text('device_name', $c['device_name'], $estEdit, 'Long Pulse Nd Yag / 755') ?></td></tr>
        <tr><td>ยี่ห้อ (Brand)</td><td><?= $text('brand', $c['brand'], $estEdit) ?></td></tr>
        <tr><td>รุ่น (Model)</td><td><?= $text('model', $c['model'], $estEdit) ?></td></tr>
        <tr><td>AMN</td><td><?= $text('amn', $c['amn'], $estEdit) ?></td></tr>
        <tr><td>Serial Number (S/N)</td><td><?= $text('serial', $c['serial'], $estEdit) ?></td></tr>
        <tr><td>ปีผลิต / ปีนำเข้า</td><td><?= $text('year_made', $c['year_made'], $estEdit) ?></td></tr>
        <tr><td>สภาพเครื่องก่อนดำเนินการ</td><td><div class="radio-row"><?php foreach (cost_conditions() as $opt): ?><label><input type="radio" name="cond" value="<?= e($opt) ?>"<?= $c['cond'] === $opt ? ' checked' : '' ?><?= $estEdit ? '' : ' disabled' ?>> <?= e($opt) ?></label><?php endforeach; ?></div></td></tr>
        <tr><td>แหล่งที่มา / ผู้ขาย</td><td><?= $text('source', $c['source'], $estEdit) ?></td></tr>
        <tr><td>วันที่ประเมิน</td><td><input type="date" name="assess_date" value="<?= e($c['assess_date']) ?>"<?= $estEdit ? '' : ' readonly class="ro"' ?>></td></tr>
        <tr><td>ผู้ประเมิน</td><td><?= $text('assessors', $c['assessors'], $estEdit, 'Pongsak / Jeerapong') ?></td></tr>
        <tr><td>หมายเหตุสภาพเบื้องต้น</td><td><textarea name="cond_note" rows="2"<?= $estEdit ? '' : ' readonly class="ro"' ?>><?= e($c['cond_note']) ?></textarea></td></tr>
      </tbody>
    </table></div>
  </section>

  <section class="card">
    <h2>2) ราคาสินค้า / ต้นทุนจัดซื้อ</h2>
    <div class="table-wrap"><table class="table cs">
      <thead><tr><th>รายการ</th><th class="num">ราคาประเมิน (บาท)</th><th class="num">ราคาจริง (บาท)</th><th>หมายเหตุ</th></tr></thead>
      <tbody>
        <?php foreach (['buy' => 'ราคาเสนอซื้อ / ราคาทุนเครื่อง', 'ship' => 'ค่าขนส่งรับเข้า', 'tax' => 'ภาษี / ค่าดำเนินการ / ค่าธรรมเนียม'] as $k => $label): ?>
        <tr><td><?= e($label) ?></td><td class="num"><?= $money($k . '_est', $c[$k . '_est'], $estEdit, ' data-sum="buy-est"') ?></td><td class="num"><?= $money($k . '_real', $c[$k . '_real'], $realEdit, ' data-sum="buy-real"') ?></td><td><?= $text($k . '_note', $c[$k . '_note'], $estEdit) ?></td></tr>
        <?php endforeach; ?>
        <tr class="total"><td>รวมต้นทุนจัดซื้อ</td><td class="num" data-out="buy-est"><?= $show($calc['buy']['est']) ?></td><td class="num" data-out="buy-real"><?= $show($calc['buy']['real']) ?></td><td></td></tr>
      </tbody>
    </table></div>
  </section>

  <?php foreach (cost_sections() as $sec => $def): $lines = $calc['sections'][$sec]['lines']; $blank = $estEdit ? 3 : 0; $count = count($lines) + $blank; ?>
  <section class="card">
    <div class="card-head"><h2><?= e($def['title']) ?></h2><?php if ($estEdit): ?><button type="button" class="btn sm" data-add-row="rows_<?= e($sec) ?>">+ เพิ่มแถว</button><?php endif; ?></div>
    <?php if ($estEdit): ?><p class="hint">ลบแถว = ลบชื่อรายการแล้วบันทึก</p><?php endif; ?>
    <div class="table-wrap"><table class="table cs items">
      <thead><tr><th>ลำดับ</th><th><?= e($def['name']) ?></th><th><?= e($def['spec']) ?></th>
        <?php if ($def['qty']): ?><th class="num">จำนวน</th><th class="num"><?= e($def['est']) ?></th><th class="num">รวมราคาประเมิน</th><?php else: ?><th class="num"><?= e($def['est']) ?></th><?php endif; ?>
        <th class="num">ราคาจริง (บาท)</th><?php if ($def['contractor']): ?><th>ผู้รับผิดชอบ/ผู้รับจ้าง</th><?php endif; ?><th><?= e($def['flag']) ?></th></tr></thead>
      <tbody id="rows_<?= e($sec) ?>" data-section="<?= e($sec) ?>" data-qty="<?= $def['qty'] ? '1' : '0' ?>">
      <?php for ($n = 0; $n < $count; $n++): $it = $lines[$n] ?? null; $p = 'items[' . $sec . '][' . $n . ']'; ?>
        <tr data-row>
          <td class="num seq"><?= $n + 1 ?><?php if ($it): ?><input type="hidden" name="<?= e($p) ?>[id]" value="<?= (int) $it['id'] ?>"><?php endif; ?></td>
          <td><?= $text($p . '[name]', $it['name'] ?? null, $estEdit) ?></td>
          <td><?= $text($p . '[spec]', $it['spec'] ?? null, $estEdit) ?></td>
          <?php if ($def['qty']): ?>
            <td class="num"><input type="text" inputmode="decimal" class="qty<?= $estEdit ? '' : ' ro' ?>" name="<?= e($p) ?>[qty]" value="<?= e(isset($it['qty']) && $it['qty'] !== null ? rtrim(rtrim($it['qty'], '0'), '.') : '') ?>"<?= $estEdit ? '' : ' readonly tabindex="-1"' ?>></td>
            <td class="num"><?= $money($p . '[est]', $it['est'] ?? null, $estEdit, ' data-unit') ?></td>
            <td class="num" data-line><?= $it ? $show($it['line_est']) : '' ?></td>
          <?php else: ?>
            <td class="num"><?= $money($p . '[est]', $it['est'] ?? null, $estEdit, ' data-unit') ?></td>
          <?php endif; ?>
          <td class="num"><?= $money($p . '[real]', $it['real_amount'] ?? null, $realEdit && ($estEdit || $it), ' data-real') ?></td>
          <?php if ($def['contractor']): ?><td><?= $text($p . '[contractor]', $it['contractor'] ?? null, $estEdit) ?></td><?php endif; ?>
          <td><div class="radio-row tight"><?php foreach ($def['flags'] as $fl): ?><label><input type="radio" name="<?= e($p) ?>[flag]" value="<?= e($fl) ?>"<?= ($it['flag'] ?? null) === $fl ? ' checked' : '' ?><?= ($estEdit || ($realEdit && $it)) ? '' : ' disabled' ?>> <?= e($fl) ?></label><?php endforeach; ?></div></td>
        </tr>
      <?php endfor; ?>
      </tbody>
      <tfoot><tr class="total"><td></td><td colspan="<?= $def['qty'] ? 4 : 2 ?>"><?= e($def['total']) ?></td><td class="num" data-out="<?= e($sec) ?>-est"><?= $show($calc['sections'][$sec]['est']) ?></td><td class="num" data-out="<?= e($sec) ?>-real"><?= $show($calc['sections'][$sec]['real']) ?></td><td colspan="<?= $def['contractor'] ? 2 : 1 ?>"></td></tr></tfoot>
    </table></div>
  </section>
  <?php endforeach; ?>

  <section class="card">
    <h2>6) สรุปช่วงต้นทุนและราคาขายประเมิน</h2>
    <div class="table-wrap"><table class="table cs">
      <thead><tr><th>รายการ</th><th class="num">ราคาประเมิน (บาท)</th><th class="num">ราคาจริง (บาท)</th></tr></thead>
      <tbody>
        <?php foreach ($calc['rows'] as $k => [$label, $est, $real]): ?>
          <?php if ($k === 'labor' || $k === 'other'): ?>
            <tr><td><?= e($label) ?></td><td class="num"><?= $money($k . '_est', $c[$k . '_est'], $estEdit, ' data-row-est="' . $k . '"') ?></td><td class="num"><?= $money($k . '_real', $c[$k . '_real'], $realEdit, ' data-row-real="' . $k . '"') ?></td></tr>
          <?php else: ?>
            <tr><td><?= e($label) ?></td><td class="num" data-out="sum-<?= e($k) ?>-est"><?= $show($est) ?></td><td class="num" data-out="sum-<?= e($k) ?>-real"><?= $show($real) ?></td></tr>
          <?php endif; ?>
        <?php endforeach; ?>
        <tr class="total"><td>ต้นทุนรวม</td><td class="num" data-out="total-est"><?= $show($calc['est']['total']) ?></td><td class="num" data-out="total-real"><?= $show($calc['real']['total']) ?></td></tr>
        <tr><td>กำไรที่ต้องการ (%)</td>
          <td class="num"><input type="text" inputmode="decimal" name="margin_est" value="<?= e($c['margin_est'] === null ? '' : rtrim(rtrim($c['margin_est'], '0'), '.')) ?>" placeholder="เช่น 50" data-margin="est"<?= $estEdit ? '' : ' readonly class="ro"' ?>></td>
          <td class="num"><input type="text" inputmode="decimal" name="margin_real" value="<?= e($c['margin_real'] === null ? '' : rtrim(rtrim($c['margin_real'], '0'), '.')) ?>" placeholder="ใช้ค่าประเมิน" data-margin="real"<?= $realEdit ? '' : ' readonly class="ro"' ?>></td></tr>
        <tr><td>ราคาขายแนะนำก่อน VAT</td><td class="num" data-out="price-est"><?= $show($calc['est']['price']) ?></td><td class="num" data-out="price-real"><?= $show($calc['real']['price']) ?></td></tr>
        <tr><td>VAT <?= e(rtrim(rtrim(number_format($vat, 2), '0'), '.')) ?>%</td><td class="num" data-out="vat-est"><?= $show($calc['est']['vat']) ?></td><td class="num" data-out="vat-real"><?= $show($calc['real']['vat']) ?></td></tr>
        <tr class="total"><td>ราคาขายแนะนำรวม VAT</td><td class="num" data-out="pricevat-est"><?= $show($calc['est']['price_vat']) ?></td><td class="num" data-out="pricevat-real"><?= $show($calc['real']['price_vat']) ?></td></tr>
      </tbody>
    </table></div>
  </section>

  <section class="card">
    <h2>8) ผลการประเมิน</h2>
    <div class="table-wrap"><table class="table cs">
      <thead><tr><th style="width:32%">หัวข้อ</th><th>รายละเอียด</th></tr></thead>
      <tbody>
        <tr><td>ราคาตลาดเครื่องสภาพพร้อมใช้งาน (บาท)</td><td><div class="market-row">
          <label>ต่ำสุด <?= $money('market_low', $c['market_low'], $estEdit) ?></label><label>กลาง <?= $money('market_mid', $c['market_mid'], $estEdit) ?></label><label>สูงสุด <?= $money('market_high', $c['market_high'], $estEdit) ?></label></div></td></tr>
        <tr><td>ราคาขายเป้าหมาย (บาท)</td><td><?= $money('target_price', $c['target_price'], $estEdit) ?></td></tr>
        <tr><td>กำไรคาดการณ์</td><td><?= $show($calc['profit_est']) ?> บาท · <?= $calc['profit_est_pct'] === null ? '—' : e(number_format($calc['profit_est_pct'], 1)) ?> %
          <?php if ($calc['profit_real'] !== null && $calc['real']['total'] !== null): ?><span class="muted"> (ตามราคาจริง <?= $show($calc['profit_real']) ?> บาท · <?= e(number_format((float) $calc['profit_real_pct'], 1)) ?> %)</span><?php endif; ?>
          <?php if ($c['approved_price'] !== null): ?><div class="hint">คิดจากราคาขายที่อนุมัติ <?= e(money($c['approved_price'])) ?> บาท (รวม VAT) → ก่อน VAT <?= e(money($calc['approved_ex'])) ?> บาท</div><?php endif; ?></td></tr>
        <tr><td>ระยะเวลาซ่อมโดยประมาณ</td><td><?= $text('repair_time', $c['repair_time'], $estEdit, 'เช่น 4–6 สัปดาห์') ?></td></tr>
        <tr><td>ความเสี่ยงหลัก</td><td><div class="radio-row"><?php foreach (cost_risks() as $opt): ?><label><input type="checkbox" name="risks[]" value="<?= e($opt) ?>"<?= in_array($opt, $risks, true) ? ' checked' : '' ?><?= $estEdit ? '' : ' disabled' ?>> <?= e($opt) ?></label><?php endforeach; ?></div></td></tr>
        <tr><td>ข้อเสนอแนะ</td><td><div class="radio-row"><?php foreach (cost_recommends() as $opt): ?><label><input type="radio" name="recommend" value="<?= e($opt) ?>"<?= $c['recommend'] === $opt ? ' checked' : '' ?><?= $estEdit ? '' : ' disabled' ?>> <?= e($opt) ?></label><?php endforeach; ?></div></td></tr>
        <tr><td>ผู้อนุมัติ</td><td><?= $approverName ? e($approverName) : '<span class="muted">ยังไม่ได้อนุมัติ</span>' ?></td></tr>
        <tr><td>วันที่อนุมัติ</td><td><?= $c['approved_at'] ? e(d($c['approved_at'])) : '<span class="muted">—</span>' ?></td></tr>
      </tbody>
    </table></div>
  </section>

  <section class="card">
    <h2>7) สูตรที่ระบบใช้คำนวณ</h2>
    <div class="table-wrap"><table class="table cs">
      <thead><tr><th style="width:32%">รายการ</th><th>สูตร</th></tr></thead>
      <tbody>
        <tr><td>รวมราคาประเมินต่อรายการ</td><td>จำนวน × ราคาประเมินต่อหน่วย</td></tr>
        <tr><td>ต้นทุนรวม</td><td>ต้นทุนจัดซื้อ + ค่าอุปกรณ์เพิ่ม + ค่าอะไหล่/ซ่อม + ค่าปรับสภาพ + ค่าแรงช่าง + ค่าใช้จ่ายอื่น</td></tr>
        <tr><td>ราคาขายก่อน VAT</td><td>ต้นทุนรวม × (1 + %กำไร)</td></tr>
        <tr><td>ราคาขายรวม VAT</td><td>ราคาขายก่อน VAT × <?= e(number_format(1 + $vat / 100, 2)) ?></td></tr>
        <tr><td>เงินสำรองความเสี่ยง</td><td>ต้นทุนรวมก่อนสำรอง × 5% ถึง 15% (กรอกในแถว "ค่าใช้จ่ายอื่น ๆ / สำรองความเสี่ยง")</td></tr>
      </tbody>
    </table></div>
  </section>

  <?php if ($canSave): ?>
  <div class="form-actions sticky-actions">
    <button class="btn primary" type="submit">บันทึก Cost sheet</button>
    <?php if ($c['status'] === 'draft'): ?><button class="btn" type="submit" formaction="<?= e(url('cost.submit')) ?>" name="save_first" value="1"<?= $approver ? ' title="ให้ผู้รับผิดชอบคนอื่นตรวจและอนุมัติ"' : '' ?>>บันทึกและส่งขออนุมัติ</button><?php endif; ?>
  </div>
  <?php endif; ?>
</form>

<?php foreach (['photo_device', 'photo_plate'] as $purpose): ?>
<form method="post" action="<?= e(url('cost.photo')) ?>" enctype="multipart/form-data" id="up_<?= e($purpose) ?>" hidden><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="purpose" value="<?= e($purpose) ?>"></form>
<?php endforeach; ?>

<section class="card<?= $c['status'] === 'submitted' && $approver ? ' highlight' : '' ?>" id="approve">
  <h2>การอนุมัติราคา</h2>
  <?php if ($c['status'] === 'approved'): ?>
    <p>อนุมัติโดย <b><?= e($approverName) ?></b> เมื่อ <?= e(dt($c['approved_at'])) ?> · ราคาขายที่อนุมัติ <b><?= e(money($c['approved_price'])) ?></b> บาท (รวม VAT แล้ว) · ก่อน VAT <?= e(money($calc['approved_ex'])) ?> บาท<?= $c['approve_note'] ? ' · ' . e($c['approve_note']) : '' ?></p>
    <?php if ($approver && !$signed): ?>
      <details><summary>แก้ราคาขายที่อนุมัติ (ก่อนแนบเอกสารที่เซ็น)</summary>
        <form method="post" action="<?= e(url('cost.approve')) ?>" class="mt" data-confirm="เปลี่ยนราคาขายที่อนุมัติ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <div class="form-grid">
            <?= f_input('approved_price', 'ราคาขายที่อนุมัติ (รวม VAT แล้ว, บาท)', $c['approved_price'], ['type' => 'money', 'required' => true]) ?>
            <?= f_input('approve_note', 'หมายเหตุ', $c['approve_note']) ?>
          </div>
          <button class="btn primary sm" type="submit">บันทึกราคาที่อนุมัติ</button></form></details>
    <?php endif; ?>
    <div id="signed" class="mt">
      <h3>เอกสารอนุมัติที่เซ็นแล้ว</h3>
      <?php if (!$signedDocs): ?>
        <div class="flash warning">ยังไม่ได้แนบ — กด <b>เปิด PDF</b> → พิมพ์ → ให้ผู้บริหารเซ็น → สแกนหรือถ่ายรูปแล้วอัปโหลดด้านล่าง · <b>แนบแล้ว Cost sheet จะล็อก แก้ไม่ได้</b></div>
      <?php else: ?>
        <ul class="list-plain">
        <?php foreach ($signedDocs as $sd): ?>
          <li><span class="badge green">เซ็นแล้ว</span> <a href="<?= e(url('cost.signed', ['f' => $sd['id']])) ?>" target="_blank" rel="noopener"><?= e($sd['orig_name']) ?></a>
            <span class="muted small"><?= e(human_size((int) $sd['size'])) ?> · แนบโดย <?= e($sd['uploader'] ?? '—') ?> <?= e(dt($sd['created_at'])) ?></span>
            <a class="small" href="<?= e(url('cost.signed', ['f' => $sd['id'], 'dl' => 1])) ?>" data-download>ดาวน์โหลด</a>
            <?php if (is_gm()): ?><?= post_button('cost.signed_delete', ['f' => $sd['id']], 'ลบ', ['class' => 'sm', 'confirm' => 'ลบเอกสารที่เซ็นนี้? (ลบไฟล์สุดท้ายแล้ว Cost sheet กลับมาแก้ได้)']) ?><?php endif; ?></li>
        <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <form method="post" action="<?= e(url('cost.signed')) ?>" enctype="multipart/form-data" class="upload-row"<?= $signed ? '' : ' data-confirm="แนบเอกสารที่เซ็นแล้ว? หลังแนบ Cost sheet จะล็อก แก้ไม่ได้"' ?>><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <input type="file" name="file" accept="application/pdf,image/jpeg,image/png,image/webp" required aria-label="ไฟล์เอกสารที่เซ็นแล้ว">
        <button class="btn sm primary" type="submit">อัปโหลดเอกสารที่เซ็นแล้ว</button></form>
      <p class="hint">PDF หรือรูปภาพ (JPG / PNG) ไม่เกิน 10 MB · หลายหน้าอัปโหลดทีละไฟล์ได้</p>
    </div>
  <?php elseif ($approver): ?>
      <form method="post" action="<?= e(url('cost.approve')) ?>" data-confirm="อนุมัติให้ขายในราคาที่กำหนด?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <div class="form-grid">
          <?= f_input('approved_price', 'ราคาขายที่อนุมัติ (รวม VAT แล้ว, บาท)', $c['target_price'] ?? ($calc['est']['price_vat'] !== null ? round($calc['est']['price_vat'], 2) : null), ['type' => 'money', 'required' => true,
              'hint' => 'ใส่ราคาขายรวม VAT · ราคาขายแนะนำรวม VAT ' . ($calc['est']['price_vat'] !== null ? money($calc['est']['price_vat']) : '—') . ($c['target_price'] !== null ? ' · ราคาขายเป้าหมาย ' . money($c['target_price']) : '')]) ?>
          <?= f_input('approve_note', 'หมายเหตุ', null) ?>
        </div>
        <p class="hint">อนุมัติแล้วพิมพ์ PDF ไปเซ็นชื่อบนกระดาษ</p>
        <div class="form-actions"><button class="btn primary" type="submit">อนุมัติ</button></div>
      </form>
      <?php if ($c['status'] === 'submitted'): ?>
      <details class="mt"><summary>ตีกลับให้แก้ไข</summary>
        <form method="post" action="<?= e(url('cost.reject')) ?>" class="mt"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <?= f_input('reject_note', 'เหตุผลที่ตีกลับ', null, ['required' => true]) ?><button class="btn warn" type="submit">ตีกลับ</button></form></details>
      <?php endif; ?>
  <?php elseif ($c['status'] === 'submitted'): ?>
    <p>ส่งขออนุมัติเมื่อ <?= e(dt($c['submitted_at'])) ?> โดย <?= e(user_name($c['submitted_by'])) ?> — รอ <?= e(cost_approver_label()) ?> อนุมัติ</p>
  <?php else: ?>
    <p class="muted">ยังไม่ได้ส่งอนุมัติ</p>
  <?php endif; ?>

  <?php if ($history): ?>
  <h3 class="mt">ประวัติ</h3>
  <ul class="list-plain small">
    <?php $act = ['se_submit' => 'Service Engineer ส่งรายการ', 'submit' => 'ส่งขออนุมัติ', 'approve' => 'อนุมัติ', 'reapprove' => 'แก้ราคาที่อนุมัติ', 'reject' => 'ตีกลับ', 'reopen' => 'เปิดแก้ไขใหม่', 'edit_approved' => 'แก้ไขหลังอนุมัติ',
        'merge' => 'รับเข้า SURE', 'link' => 'ลิงก์ต้นทุนเครื่อง', 'signed' => 'แนบเอกสารที่เซ็นแล้ว', 'signed_del' => 'ลบเอกสารที่เซ็นแล้ว', 'renumber' => 'เปลี่ยนรหัส']; ?>
    <?php foreach ($history as $h): ?><li><?= e(dt($h['created_at'])) ?> · <b><?= e($act[$h['action']] ?? $h['action']) ?></b> โดย <?= e($h['name'] ?? '—') ?><?= $h['amount'] !== null ? ' · ' . e(money($h['amount'])) . ' บาท' : '' ?><?= $h['note'] ? ' · ' . e($h['note']) : '' ?></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php if ($c['status'] === 'approved'): ?>
<section class="card" id="merge">
  <h2>รับเครื่องเข้า SURE</h2>
  <?php if ($i['device_id']): ?>
    <p>รับเข้าแล้วเป็นเครื่อง <a href="<?= e(url('devices.edit', ['id' => $i['device_id']])) ?>"><b><?= e($i['device_id']) ?></b></a> พร้อมต้นทุนเครื่อง ·
      ต้นทุนใน SURE อัปเดตตามราคาจริงทุกครั้งที่ผู้อนุมัติบันทึก · ราคาขายจริงบันทึกที่เมนู <a href="<?= e(url('sales.new')) ?>">การขาย</a> ตามปกติ</p>
  <?php else: ?>
    <p class="muted">สร้างเครื่องและต้นทุนเครื่องใน SURE จากใบนี้ · ราคาขายจริงบันทึกที่หน้าการขาย</p>
    <form method="post" action="<?= e(url('cost.merge')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
      <div class="form-grid three">
        <?= f_input('dev_id', 'รหัสเครื่อง', next_code('D'), ['required' => true, 'hint' => 'รหัสถัดไปของ SURE']) ?>
        <?= f_input('regdate', 'วันที่รับเข้า / ลงทะเบียน', sure_today(), ['type' => 'date', 'required' => true]) ?>
        <?= f_select('cat', 'หมวดเครื่อง', array_combine(option_values('cat'), option_values('cat')), null, ['required' => true, 'blank' => '— เลือก —']) ?>
        <?= f_select('acq', 'ประเภทการได้มา', array_combine(option_values('acq'), option_values('acq')), 'ซื้อขาด', ['required' => true]) ?>
        <?= f_select('stock', 'สถานะสต็อก', array_combine(option_values('stock'), option_values('stock')), 'กำลังซ่อม / Refurbish', ['blank' => '—']) ?>
      </div>
      <div class="form-actions"><button class="btn primary" type="submit">สร้างเครื่องใน SURE</button></div>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<p class="muted small">บันทึกโดย <?= e(user_name($c['created_by'])) ?> <?= e(dt($c['created_at'])) ?> · แก้ไขล่าสุดโดย <?= e(user_name($c['updated_by'])) ?> <?= e(dt($c['updated_at'])) ?></p>
<?php if (is_gm()): ?>
<details class="card danger-zone" id="delete">
  <summary>ลบทั้งงาน (GM)</summary>
  <?php if ($i['device_id']): ?>
    <p class="muted mt">งานนี้ลิงก์กับเครื่อง <?= e($i['device_id']) ?> ใน SURE แล้ว — ลบเครื่องนั้นใน SURE ก่อน จึงจะลบงานนี้ได้</p>
  <?php else: $later = (int) val('SELECT COUNT(*) FROM sure_inspections WHERE year = ? AND seq > ?', [$i['year'], $i['seq']]); ?>
    <p class="muted mt">ลบงาน Inspect + Cost sheet + เอกสารที่แนบ · กู้คืนไม่ได้<?= $later ? '<br>งานที่ใหม่กว่าในปี ' . (int) $i['year'] . ' อีก ' . $later . ' งานจะเลื่อนรหัสขึ้นมาแทน' : '' ?></p>
    <form method="post" action="<?= e(url('inspect.delete')) ?>" data-confirm="ลบงาน <?= e($i['code']) ?> ทั้งงานถาวร?<?= $later ? ' รหัสงานที่ใหม่กว่าจะเลื่อนขึ้นมาแทน' : '' ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="from" value="cost">
      <button class="btn danger" type="submit">ลบทั้งงานถาวร</button>
    </form>
  <?php endif; ?>
</details>
<?php endif; ?>
