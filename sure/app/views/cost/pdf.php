<?php
/**
 * HTML สำหรับ mPDF — หัวข้อตรงตามแบบฟอร์ม Cost_Sheet_SURE.xlsx
 * 2.7: ฟอนต์ IBM Plex Sans Thai ทั้งเอกสาร (ไทย + อังกฤษ + ตัวเลขชุดเดียวกัน วางสระ / วรรณยุกต์ด้วย OpenType) · จัดหน้ากระชับ ~2 หน้า
 *      หัวตารางซ้ำเมื่อขึ้นหน้าใหม่ · หัวข้อไม่แยกจากตาราง · ตารางเล็กไม่ถูกตัดกลางหน้า · ลายเซ็นผู้อนุมัติ 2 คน
 */
$n = function ($v) { return $v === null ? '' : number_format((float) $v, 2); };
$dash = function ($v) use ($n) { $s = $n($v); return $s === '' ? '–' : $s; };
// ช่องติ๊ก: กล่องกับคำติดกันเสมอ (ไม่ขึ้นบรรทัดใหม่กลางตัวเลือก)
$box = function (array $opts, $selected) {
    $sel = is_array($selected) ? $selected : [$selected];
    $out = [];
    foreach ($opts as $o) $out[] = '<span class="opt"><span class="cb">' . (in_array($o, $sel, true) ? '☑' : '☐') . '</span>&nbsp;' . str_replace(' ', '&nbsp;', e($o)) . '</span>';
    return implode(' &nbsp; ', $out);
};
$risks = $c['risks'] ? explode('|', $c['risks']) : [];
$vat = (float) $calc['vat'];
$img = function (?array $f) { return $f && is_file(file_path($f)) ? '<img src="' . e(file_path($f)) . '" style="max-height:42mm; max-width:80mm">' : ''; };
$v = function ($x) { $x = trim((string) $x); return $x === '' ? '<span class="muted">–</span>' : e($x); };
?>
<style>
  body { font-family: plexthai; font-size: 8.8pt; color: #1c2430; line-height: 1.3; }
  h1 { font-size: 14pt; margin: 0; font-weight: bold; color: #0b2a30; }
  h2 { font-size: 10pt; margin: 3.2mm 0 1.2mm 0; color: #0a5f59; font-weight: bold; }
  .muted { color: #7a8794; }
  .small { font-size: 7.8pt; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 0.2mm solid #b4bec9; padding: 0.9mm 1.4mm; vertical-align: top; }
  th { background: #e8eef2; font-weight: bold; text-align: left; }
  td.num, th.num { text-align: right; white-space: nowrap; }
  td.c, th.c { text-align: center; }
  tr.total td { font-weight: bold; background: #f3f6f8; }
  td.k { width: 19%; background: #fafbfc; color: #3c4a57; }
  td.k8 { width: 30%; background: #fafbfc; color: #3c4a57; }
  .head td { border: none; padding: 0; vertical-align: bottom; }
  .code { border: 0.35mm solid #0a5f59; color: #0a5f59; font-weight: bold; font-size: 11pt; padding: 1.2mm 2.5mm; text-align: center; }
  .cb { font-family: dejavusanscondensed; }
  .opt { white-space: nowrap; }
  .keep { page-break-inside: avoid; }
  .sign td { border: none; text-align: center; vertical-align: bottom; padding: 0 4mm; line-height: 2.3; }
  .note { font-size: 7.6pt; color: #66727e; }
</style>

<table class="head"><tr>
  <td><h1>Cost Sheet: ประเมินต้นทุนเครื่องมือแพทย์</h1>
    <div class="small muted">ประเมินต้นทุนการจัดซื้อ ซ่อมแซม ปรับสภาพ และกำหนดช่วงราคาขายของเครื่องมือแพทย์มือสอง / เครื่องปรับสภาพ</div></td>
  <td style="width:44mm; text-align:right"><div class="code"><?= e($i['code']) ?></div></td>
</tr></table>

<h2>1) ข้อมูลเครื่องมือแพทย์</h2>
<table class="keep">
  <?php if ($photoDevice || $photoPlate): ?>
  <tr><td class="k">รูปภาพเครื่อง</td><td><?= $img($photoDevice) ?: '<span class="muted">ไม่มีรูป</span>' ?></td>
      <td class="k">รูป Serial / Nameplate</td><td><?= $img($photoPlate) ?: '<span class="muted">ไม่มีรูป</span>' ?></td></tr>
  <?php endif; ?>
  <tr><td class="k">ชื่อเครื่อง / ประเภท</td><td><?= $v($c['device_name']) ?></td><td class="k">ยี่ห้อ (Brand)</td><td><?= $v($c['brand']) ?></td></tr>
  <tr><td class="k">รุ่น (Model)</td><td><?= $v($c['model']) ?></td><td class="k">Serial Number (S/N)</td><td><?= $v($c['serial']) ?></td></tr>
  <tr><td class="k">AMN</td><td><?= $v($c['amn']) ?></td><td class="k">ปีผลิต / ปีนำเข้า</td><td><?= $v($c['year_made']) ?></td></tr>
  <tr><td class="k">แหล่งที่มา / ผู้ขาย</td><td><?= $v($c['source']) ?></td><td class="k">วันที่ประเมิน</td><td><?= $c['assess_date'] ? e(d($c['assess_date'])) : '<span class="muted">–</span>' ?></td></tr>
  <tr><td class="k">ผู้ประเมิน</td><td colspan="3"><?= $v($c['assessors']) ?></td></tr>
  <tr><td class="k">สภาพก่อนดำเนินการ</td><td colspan="3"><?= $box(cost_conditions(), $c['cond']) ?></td></tr>
  <tr><td class="k">หมายเหตุสภาพ</td><td colspan="3"><?= $c['cond_note'] ? nl2br(e($c['cond_note'])) : '<span class="muted">–</span>' ?></td></tr>
</table>

<h2>2) ราคาสินค้า / ต้นทุนจัดซื้อ</h2>
<table class="keep">
  <thead><tr><th style="width:38%">รายการ</th><th class="num" style="width:17%">ราคาประเมิน (บาท)</th><th class="num" style="width:17%">ราคาจริง (บาท)</th><th>หมายเหตุ</th></tr></thead>
  <?php foreach (['buy' => 'ราคาเสนอซื้อ / ราคาทุนเครื่อง', 'ship' => 'ค่าขนส่งรับเข้า', 'tax' => 'ภาษี / ค่าดำเนินการ / ค่าธรรมเนียม'] as $k => $label): ?>
  <tr><td><?= e($label) ?></td><td class="num"><?= $n($c[$k . '_est']) ?></td><td class="num"><?= $n($c[$k . '_real']) ?></td><td><?= e($c[$k . '_note']) ?></td></tr>
  <?php endforeach; ?>
  <tr class="total"><td>รวมต้นทุนจัดซื้อ</td><td class="num"><?= $n($calc['buy']['est']) ?></td><td class="num"><?= $n($calc['buy']['real']) ?></td><td></td></tr>
</table>

<?php foreach (cost_sections() as $sec => $def): $lines = $calc['sections'][$sec]['lines']; $qty = $def['qty']; $con = $def['contractor']; ?>
<h2><?= e($def['title']) ?></h2>
<table<?= count($lines) <= 12 ? ' class="keep"' : '' ?>>
  <thead><tr><th class="c" style="width:5%">ที่</th>
    <th style="width:<?= $con ? 21 : 22 ?>%"><?= e($def['name']) ?></th><th style="width:<?= $con ? 15 : 13 ?>%"><?= str_replace(' / ', ' /<br>', e($def['spec'])) ?></th>
    <?php if ($qty): ?><th class="num" style="width:7.5%">จำนวน</th><th class="num" style="width:11%">ราคา/หน่วย</th><th class="num" style="width:11%">รวมประเมิน</th>
    <?php else: ?><th class="num" style="width:11%">ราคาประเมิน</th><?php endif; ?>
    <th class="num" style="width:10%">ราคาจริง</th><?php if ($con): ?><th style="width:14%">ผู้รับผิดชอบ / ผู้รับจ้าง</th><?php endif; ?>
    <th><?= e($def['flag']) ?></th></tr></thead>
  <?php if (!$lines): ?><tr><td colspan="<?= $qty ? 8 : ($con ? 7 : 6) ?>" class="muted">— ไม่มีรายการ —</td></tr><?php endif; ?>
  <?php foreach ($lines as $k => $it): ?>
  <tr><td class="c"><?= $k + 1 ?></td><td><?= e($it['name']) ?></td><td><?= e($it['spec']) ?></td>
    <?php if ($qty): ?><td class="num"><?= $it['qty'] === null ? '' : e(rtrim(rtrim($it['qty'], '0'), '.')) ?></td><td class="num"><?= $n($it['est']) ?></td><td class="num"><?= $n($it['line_est']) ?></td>
    <?php else: ?><td class="num"><?= $n($it['est']) ?></td><?php endif; ?>
    <td class="num"><?= $n($it['real_amount']) ?></td><?php if ($con): ?><td><?= e($it['contractor']) ?></td><?php endif; ?>
    <td><?= $box($def['flags'], $it['flag']) ?></td></tr>
  <?php endforeach; ?>
  <tr class="total"><td></td><td colspan="<?= $qty ? 4 : 2 ?>"><?= e($def['total']) ?></td><td class="num"><?= $n($calc['sections'][$sec]['est']) ?></td><td class="num"><?= $n($calc['sections'][$sec]['real']) ?></td><td colspan="<?= $con ? 2 : 1 ?>"></td></tr>
</table>
<?php endforeach; ?>

<h2>6) สรุปช่วงต้นทุนและราคาขายประเมิน</h2>
<table class="keep">
  <thead><tr><th style="width:52%">รายการ</th><th class="num" style="width:24%">ราคาประเมิน (บาท)</th><th class="num">ราคาจริง (บาท)</th></tr></thead>
  <?php foreach ($calc['rows'] as [$label, $est, $real]): ?><tr><td><?= e($label) ?></td><td class="num"><?= $n($est) ?></td><td class="num"><?= $n($real) ?></td></tr><?php endforeach; ?>
  <tr class="total"><td>ต้นทุนรวม</td><td class="num"><?= $n($calc['est']['total']) ?></td><td class="num"><?= $n($calc['real']['total']) ?></td></tr>
  <tr><td>กำไรที่ต้องการ</td><td class="num"><?= $calc['est']['margin'] === null ? '' : e(number_format($calc['est']['margin'], 2)) . ' %' ?></td><td class="num"><?= $calc['real']['total'] === null || $calc['real']['margin'] === null ? '' : e(number_format($calc['real']['margin'], 2)) . ' %' ?></td></tr>
  <tr><td>ราคาขายแนะนำก่อน VAT</td><td class="num"><?= $n($calc['est']['price']) ?></td><td class="num"><?= $n($calc['real']['price']) ?></td></tr>
  <tr><td>VAT <?= e(rtrim(rtrim(number_format($vat, 2), '0'), '.')) ?>%</td><td class="num"><?= $n($calc['est']['vat']) ?></td><td class="num"><?= $n($calc['real']['vat']) ?></td></tr>
  <tr class="total"><td>ราคาขายแนะนำรวม VAT</td><td class="num"><?= $n($calc['est']['price_vat']) ?></td><td class="num"><?= $n($calc['real']['price_vat']) ?></td></tr>
</table>

<h2>8) ผลการประเมิน</h2>
<table class="keep">
  <tr><td class="k8">ราคาตลาด (สภาพพร้อมใช้งาน)</td><td>ต่ำสุด <?= $dash($c['market_low']) ?> · กลาง <?= $dash($c['market_mid']) ?> · สูงสุด <?= $dash($c['market_high']) ?> บาท</td></tr>
  <tr><td class="k8">ราคาขายเป้าหมาย</td><td><?= $dash($c['target_price']) ?> บาท</td></tr>
  <tr><td class="k8">ราคาขายที่อนุมัติ</td><td><b><?= $dash($c['approved_price']) ?></b> บาท (ก่อน VAT) · รวม VAT <b><?= $dash($c['approved_price'] === null ? null : (float) $c['approved_price'] * (1 + $vat / 100)) ?></b> บาท</td></tr>
  <tr><td class="k8">กำไรคาดการณ์</td><td><?= $dash($calc['profit_est']) ?> บาท · <?= $calc['profit_est_pct'] === null ? '–' : e(number_format($calc['profit_est_pct'], 1)) ?> %<?php if ($calc['real']['total'] !== null && $calc['profit_real'] !== null): ?> <span class="muted">(ตามราคาจริง <?= $n($calc['profit_real']) ?> บาท · <?= e(number_format((float) $calc['profit_real_pct'], 1)) ?> %)</span><?php endif; ?></td></tr>
  <tr><td class="k8">ระยะเวลาซ่อมโดยประมาณ</td><td><?= $v($c['repair_time']) ?></td></tr>
  <tr><td class="k8">ความเสี่ยงหลัก</td><td><?= $box(cost_risks(), $risks) ?></td></tr>
  <tr><td class="k8">ข้อเสนอแนะ</td><td><?= $box(cost_recommends(), $c['recommend']) ?></td></tr>
  <tr><td class="k8">อนุมัติในระบบ</td><td><?= $approverName ? e($approverName) . ' · ' . e(d($c['approved_at'])) : '<span class="muted">–</span>' ?><?= $c['approve_note'] ? ' · ' . e($c['approve_note']) : '' ?></td></tr>
</table>

<?php /* ลายเซ็นบนกระดาษ: ผู้อนุมัติ 2 คน — ซ้าย = ผู้อนุมัติ Cost sheet (มีชื่อ) · ขวา = ผู้อนุมัติอีกคน (เว้นชื่อไว้เขียนมือ) */ ?>
<table class="sign keep" style="margin-top:7mm">
  <tr>
    <td style="width:50%">ลงชื่อ ..........................................................<br>( <?= e($approverName ?: '....................................................') ?> )<br><b>ผู้อนุมัติ</b><br>วันที่ ......... / ......... / ..............</td>
    <td style="width:50%">ลงชื่อ ..........................................................<br>( .................................................... )<br><b>ผู้อนุมัติ</b><br>วันที่ ......... / ......... / ..............</td>
  </tr>
</table>

<div class="note" style="margin-top:4mm">
  <b>7) สูตรสำหรับคำนวณ:</b> รวมราคาประเมินต่อรายการ = จำนวน × ราคาต่อหน่วย · ต้นทุนรวม = ต้นทุนจัดซื้อ + อุปกรณ์เพิ่ม + อะไหล่/ซ่อม + ปรับสภาพ + ค่าแรงช่าง + ค่าใช้จ่ายอื่น
  · ราคาขายก่อน VAT = ต้นทุนรวม × (1 + %กำไร) · ราคาขายรวม VAT = ราคาขายก่อน VAT × <?= e(number_format(1 + $vat / 100, 2)) ?> · เงินสำรองความเสี่ยง = ต้นทุนรวมก่อนสำรอง × 5% – 15%<br>
  ข้อมูลงาน Inspect: <?= e($i['clinic']) ?> · โทร <?= e($i['phone']) ?><?= $i['drive_link'] ? ' · ลิงก์ Inspect หน้างาน: ' . e($i['drive_link']) : '' ?>
</div>
