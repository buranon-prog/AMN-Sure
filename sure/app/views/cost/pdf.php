<?php
/** HTML สำหรับ mPDF (ใช้ CSS ชุดเล็ก: ตาราง เส้นขอบ ขนาดตัวอักษร) — หัวข้อตรงตามแบบฟอร์ม Cost_Sheet_SURE.xlsx */
$n = function ($v) { return $v === null ? '' : number_format((float) $v, 2); };
$box = function (array $opts, $selected) {
    $sel = is_array($selected) ? $selected : [$selected];
    $out = [];
    foreach ($opts as $o) $out[] = (in_array($o, $sel, true) ? '☑' : '☐') . ' ' . e($o);
    return implode('&nbsp;&nbsp; ', $out);
};
$risks = $c['risks'] ? explode('|', $c['risks']) : [];
$vat = (float) $calc['vat'];
$img = function (?array $f) { return $f && is_file(file_path($f)) ? '<img src="' . e(file_path($f)) . '" style="max-height:48mm; max-width:80mm">' : ''; };
?>
<style>
  body { font-family: garuda; font-size: 9.5pt; color: #1c2430; }
  h1 { font-size: 15pt; margin: 0 0 1mm 0; }
  h2 { font-size: 11pt; margin: 4mm 0 1.5mm 0; color: #0a5f59; }
  .sub { color: #555; font-size: 8.5pt; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 0.2mm solid #9aa4b2; padding: 1.2mm 1.6mm; vertical-align: top; }
  th { background: #e9eef3; font-weight: bold; text-align: left; }
  td.num, th.num { text-align: right; }
  tr.total td { font-weight: bold; background: #f4f6f8; }
  .label { width: 34%; }
  .head td { border: none; padding: 0; }
  .sign td { border: none; }
</style>
<table class="head"><tr>
  <td><h1>แบบฟอร์ม Cost Sheet: ประเมินต้นทุนเครื่องมือแพทย์</h1>
    <div class="sub">ใช้สำหรับประเมินต้นทุนการจัดซื้อ ซ่อมแซม ปรับสภาพ และกำหนดช่วงราคาขายของเครื่องมือแพทย์มือสอง/เครื่องปรับสภาพ</div></td>
  <td style="text-align:right; width:45mm"><b><?= e($i['code']) ?></b><br><span class="sub"><?= e(APP_NAME) ?> · พิมพ์ <?= e(date('d/m/Y H:i')) ?></span></td>
</tr></table>

<h2>1) ข้อมูลเครื่องมือแพทย์</h2>
<table>
  <tr><th class="label">รายการ</th><th>รายละเอียด</th></tr>
  <tr><td>รูปภาพเครื่อง</td><td><?= $img($photoDevice) ?: '<span class="sub">ไม่มีรูป</span>' ?></td></tr>
  <tr><td>รูปภาพ Serial Number / Nameplate</td><td><?= $img($photoPlate) ?: '<span class="sub">ไม่มีรูป</span>' ?></td></tr>
  <tr><td>ชื่อเครื่อง / ประเภท</td><td><?= e($c['device_name']) ?></td></tr>
  <tr><td>ยี่ห้อ (Brand)</td><td><?= e($c['brand']) ?></td></tr>
  <tr><td>รุ่น (Model)</td><td><?= e($c['model']) ?></td></tr>
  <tr><td>AMN</td><td><?= e($c['amn']) ?></td></tr>
  <tr><td>Serial Number (S/N)</td><td><?= e($c['serial']) ?></td></tr>
  <tr><td>ปีผลิต / ปีนำเข้า</td><td><?= e($c['year_made']) ?></td></tr>
  <tr><td>สภาพเครื่องก่อนดำเนินการ</td><td><?= $box(cost_conditions(), $c['cond']) ?></td></tr>
  <tr><td>แหล่งที่มา / ผู้ขาย</td><td><?= e($c['source']) ?></td></tr>
  <tr><td>วันที่ประเมิน</td><td><?= e(d($c['assess_date'])) ?></td></tr>
  <tr><td>ผู้ประเมิน</td><td><?= e($c['assessors']) ?></td></tr>
  <tr><td>หมายเหตุสภาพเบื้องต้น</td><td><?= nl2br(e($c['cond_note'])) ?></td></tr>
</table>

<h2>2) ราคาสินค้า / ต้นทุนจัดซื้อ</h2>
<table>
  <tr><th class="label">รายการ</th><th class="num">ราคาประเมิน (บาท)</th><th class="num">ราคาจริง (บาท)</th><th>หมายเหตุ</th></tr>
  <?php foreach (['buy' => 'ราคาเสนอซื้อ / ราคาทุนเครื่อง', 'ship' => 'ค่าขนส่งรับเข้า', 'tax' => 'ภาษี / ค่าดำเนินการ / ค่าธรรมเนียม'] as $k => $label): ?>
  <tr><td><?= e($label) ?></td><td class="num"><?= $n($c[$k . '_est']) ?></td><td class="num"><?= $n($c[$k . '_real']) ?></td><td><?= e($c[$k . '_note']) ?></td></tr>
  <?php endforeach; ?>
  <tr class="total"><td>รวมต้นทุนจัดซื้อ</td><td class="num"><?= $n($calc['buy']['est']) ?></td><td class="num"><?= $n($calc['buy']['real']) ?></td><td></td></tr>
</table>

<?php foreach (cost_sections() as $sec => $def): $lines = $calc['sections'][$sec]['lines']; ?>
<h2><?= e($def['title']) ?></h2>
<table>
  <tr><th style="width:9mm">ลำดับ</th><th><?= e($def['name']) ?></th><th><?= e($def['spec']) ?></th>
    <?php if ($def['qty']): ?><th class="num">จำนวน</th><th class="num"><?= e($def['est']) ?></th><th class="num">รวมราคาประเมิน</th><?php else: ?><th class="num"><?= e($def['est']) ?></th><?php endif; ?>
    <th class="num">ราคาจริง (บาท)</th><?php if ($def['contractor']): ?><th>ผู้รับผิดชอบ/ผู้รับจ้าง</th><?php endif; ?><th><?= e($def['flag']) ?></th></tr>
  <?php if (!$lines): ?><tr><td colspan="<?= $def['qty'] ? 8 : 7 ?>" class="sub">— ไม่มีรายการ —</td></tr><?php endif; ?>
  <?php foreach ($lines as $k => $it): ?>
  <tr><td class="num"><?= $k + 1 ?></td><td><?= e($it['name']) ?></td><td><?= e($it['spec']) ?></td>
    <?php if ($def['qty']): ?><td class="num"><?= $it['qty'] === null ? '' : e(rtrim(rtrim($it['qty'], '0'), '.')) ?></td><td class="num"><?= $n($it['est']) ?></td><td class="num"><?= $n($it['line_est']) ?></td><?php else: ?><td class="num"><?= $n($it['est']) ?></td><?php endif; ?>
    <td class="num"><?= $n($it['real_amount']) ?></td><?php if ($def['contractor']): ?><td><?= e($it['contractor']) ?></td><?php endif; ?>
    <td><?= $box($def['flags'], $it['flag']) ?></td></tr>
  <?php endforeach; ?>
  <tr class="total"><td></td><td colspan="<?= $def['qty'] ? 4 : 2 ?>"><?= e($def['total']) ?></td><td class="num"><?= $n($calc['sections'][$sec]['est']) ?></td><td class="num"><?= $n($calc['sections'][$sec]['real']) ?></td><td colspan="<?= $def['contractor'] ? 2 : 1 ?>"></td></tr>
</table>
<?php endforeach; ?>

<h2>6) สรุปช่วงต้นทุนและราคาขายประเมิน</h2>
<table>
  <tr><th class="label">รายการ</th><th class="num">ราคาประเมิน (บาท)</th><th class="num">ราคาจริง (บาท)</th></tr>
  <?php foreach ($calc['rows'] as [$label, $est, $real]): ?><tr><td><?= e($label) ?></td><td class="num"><?= $n($est) ?></td><td class="num"><?= $n($real) ?></td></tr><?php endforeach; ?>
  <tr class="total"><td>ต้นทุนรวม</td><td class="num"><?= $n($calc['est']['total']) ?></td><td class="num"><?= $n($calc['real']['total']) ?></td></tr>
  <tr><td>กำไรที่ต้องการ</td><td class="num"><?= $calc['est']['margin'] === null ? '' : e(number_format($calc['est']['margin'], 2)) . ' %' ?></td><td class="num"><?= $calc['real']['total'] === null || $calc['real']['margin'] === null ? '' : e(number_format($calc['real']['margin'], 2)) . ' %' ?></td></tr>
  <tr><td>ราคาขายแนะนำก่อน VAT</td><td class="num"><?= $n($calc['est']['price']) ?></td><td class="num"><?= $n($calc['real']['price']) ?></td></tr>
  <tr><td>VAT <?= e(rtrim(rtrim(number_format($vat, 2), '0'), '.')) ?>%</td><td class="num"><?= $n($calc['est']['vat']) ?></td><td class="num"><?= $n($calc['real']['vat']) ?></td></tr>
  <tr class="total"><td>ราคาขายแนะนำรวม VAT</td><td class="num"><?= $n($calc['est']['price_vat']) ?></td><td class="num"><?= $n($calc['real']['price_vat']) ?></td></tr>
</table>

<h2>8) ผลการประเมิน</h2>
<table>
  <tr><th class="label">หัวข้อ</th><th>รายละเอียด</th></tr>
  <tr><td>ราคาตลาดเครื่องสภาพพร้อมใช้งาน</td><td>ต่ำสุด <?= $n($c['market_low']) ?: '-' ?> / กลาง <?= $n($c['market_mid']) ?: '-' ?> / สูงสุด <?= $n($c['market_high']) ?: '-' ?> บาท</td></tr>
  <tr><td>ราคาขายเป้าหมาย</td><td><?= $n($c['target_price']) ?: '-' ?> บาท</td></tr>
  <tr><td>ราคาขายที่อนุมัติ (ก่อน VAT)</td><td><b><?= $n($c['approved_price']) ?></b> บาท · รวม VAT <?= $n($c['approved_price'] === null ? null : (float) $c['approved_price'] * (1 + $vat / 100)) ?> บาท</td></tr>
  <tr><td>กำไรคาดการณ์</td><td><?= $n($calc['profit_est']) ?> บาท · <?= $calc['profit_est_pct'] === null ? '-' : e(number_format($calc['profit_est_pct'], 1)) ?> %<?php if ($calc['real']['total'] !== null && $calc['profit_real'] !== null): ?> (ตามราคาจริง <?= $n($calc['profit_real']) ?> บาท · <?= e(number_format((float) $calc['profit_real_pct'], 1)) ?> %)<?php endif; ?></td></tr>
  <tr><td>ระยะเวลาซ่อมโดยประมาณ</td><td><?= e($c['repair_time']) ?></td></tr>
  <tr><td>ความเสี่ยงหลัก</td><td><?= $box(cost_risks(), $risks) ?></td></tr>
  <tr><td>ข้อเสนอแนะ</td><td><?= $box(cost_recommends(), $c['recommend']) ?></td></tr>
  <tr><td>ผู้อนุมัติ</td><td><?= e($approverName) ?><?= $c['approve_note'] ? '<br><span class="sub">' . e($c['approve_note']) . '</span>' : '' ?></td></tr>
  <tr><td>วันที่อนุมัติ</td><td><?= e(d($c['approved_at'])) ?></td></tr>
</table>

<h2>7) สูตรสำหรับคำนวณ</h2>
<table>
  <tr><th class="label">รายการ</th><th>สูตร</th></tr>
  <tr><td>รวมราคาประเมินต่อรายการ</td><td>จำนวน × ราคาประเมินต่อหน่วย</td></tr>
  <tr><td>ต้นทุนรวม</td><td>ต้นทุนจัดซื้อ + ค่าอุปกรณ์เพิ่ม + ค่าอะไหล่/ซ่อม + ค่าปรับสภาพ + ค่าแรงช่าง + ค่าใช้จ่ายอื่น</td></tr>
  <tr><td>ราคาขายก่อน VAT</td><td>ต้นทุนรวม × (1 + %กำไร)</td></tr>
  <tr><td>ราคาขายรวม VAT</td><td>ราคาขายก่อน VAT × <?= e(number_format(1 + $vat / 100, 2)) ?></td></tr>
  <tr><td>เงินสำรองความเสี่ยง</td><td>ต้นทุนรวมก่อนสำรอง × 5% ถึง 15%</td></tr>
</table>
<p class="sub">ข้อมูลงาน Inspect: <?= e($i['clinic']) ?> · โทร <?= e($i['phone']) ?><?= $i['drive_link'] ? ' · ลิงก์ Inspect หน้างาน: ' . e($i['drive_link']) : '' ?></p>

<?php /* ลายเซ็น: พิมพ์เอกสารแล้วเซ็นบนกระดาษ */ ?>
<table class="sign" style="margin-top:10mm; page-break-inside:avoid">
  <tr>
    <td style="width:50%; text-align:center; line-height:2.4; padding-top:6mm">ลงชื่อ ........................................................<br>( <?= e($c['assessors'] ?: '........................................') ?> )<br>ผู้ประเมิน<br>วันที่ ........ / ........ / ............</td>
    <td style="width:50%; text-align:center; line-height:2.4; padding-top:6mm">ลงชื่อ ........................................................<br>( <?= e($approverName ?: '........................................') ?> )<br>ผู้อนุมัติ<br>วันที่ ........ / ........ / ............</td>
  </tr>
</table>
