<?php /** สิทธิ์วันลาในปี: $balance (hr_leave_balance), $year */
$fd = function ($v) { return $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.'); };
?>
<div class="table-wrap"><table class="table compact">
  <thead><tr><th>ประเภท</th><th class="num">โควตา</th><th class="num">ใช้ไป</th><th class="num">รออนุมัติ</th><th class="num">คงเหลือ</th></tr></thead>
  <tbody>
  <?php foreach ($balance as $type => $b): $over = $b['quota'] !== null && $b['used'] + $b['pending'] > $b['quota']; ?>
    <tr>
      <td><?= e($type) ?><?= $b['custom'] ? ' <span class="badge blue" title="GM ตั้งโควตาเฉพาะคนนี้">เฉพาะคน</span>' : '' ?></td>
      <td class="num"><?= $b['quota'] === null ? '<span class="muted">ไม่กำหนด</span>' : e($fd($b['quota'])) ?></td>
      <td class="num"><?= e($fd($b['used'])) ?></td>
      <td class="num"><?= $b['pending'] > 0 ? e($fd($b['pending'])) : '<span class="muted">0</span>' ?></td>
      <td class="num<?= $over ? ' neg' : '' ?>"><b><?= $b['remaining'] === null ? '—' : e($fd($b['remaining'])) ?></b><?= $over ? '<div class="small">เกินโควตา ' . e($fd($b['used'] + $b['pending'] - $b['quota'])) . ' วัน</div>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="hint mb-0">ปี <?= (int) $year ?> · นับวันทำงานของใบลาที่เริ่มในปีนี้ · คงเหลือ = โควตา − ใช้ไป (อนุมัติแล้ว)</p>
