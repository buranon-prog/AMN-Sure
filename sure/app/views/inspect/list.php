<div class="page-head">
  <div><h1>งาน Inspect</h1><div class="sub">เครื่องมือสองที่รับแจ้งให้ช่างตรวจ</div></div>
  <div class="actions"><a class="btn" href="<?= e(url('catalog')) ?>"><?= icon('device') ?> แคตตาล็อก</a><?php if (can_edit_inspect()): ?><a class="btn primary" href="<?= e(url('inspect.new')) ?>">+ รับแจ้ง Inspect</a><?php endif; ?></div>
</div>

<form class="filters card" method="get" action="">
  <input type="hidden" name="r" value="inspect">
  <div class="field field-search"><label for="q">ค้นหา</label><input type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="รหัส คลินิก Serial AMN รุ่น"></div>
  <div class="field"><label for="flt_status">สถานะ</label><select id="flt_status" name="status" data-autosubmit>
    <option value="all"<?= $f['status'] === 'all' ? ' selected' : '' ?>>ทั้งหมด</option>
    <option value="open"<?= $f['status'] === 'open' ? ' selected' : '' ?>>กำลังตรวจ (ยังไม่ครบ 4 ขั้น)</option>
    <option value="done"<?= $f['status'] === 'done' ? ' selected' : '' ?>>ตรวจครบแล้ว (ดูย้อนหลัง)</option>
    <?php foreach (insp_status_labels() as $k => [$label]): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
  </select></div>
  <div class="field"><label for="flt_year">ปี</label><select id="flt_year" name="year" data-autosubmit><option value="">ทุกปี</option>
    <?php foreach ($years as $y): ?><option value="<?= (int) $y ?>"<?= (string) $f['year'] === (string) $y ? ' selected' : '' ?>><?= (int) $y ?></option><?php endforeach; ?></select></div>
  <div class="field check"><label for="flt_mine"><input type="checkbox" id="flt_mine" name="mine" value="1" data-autosubmit<?= $f['mine'] ? ' checked' : '' ?>> เฉพาะงานของฉัน (รอขั้นของฉัน / ฉันลงไว้)</label></div>
  <div class="field field-toggle"><button type="button" class="btn" data-filter-toggle aria-expanded="false"><?= icon('sliders') ?> ตัวกรอง</button></div>
  <div class="field field-submit"><button class="btn" type="submit">ค้นหา</button></div>
</form>

<div class="card flush">
  <?php if (!$rows): ?><div class="empty-state">ไม่พบงาน Inspect<?php if (can_edit_inspect()): ?> — กด "+ รับแจ้ง Inspect" เพื่อเริ่มงานแรก<?php endif; ?></div><?php else: ?>
  <div class="table-wrap list-wrap"><table class="table cards">
    <thead><tr><th>รหัส</th><th>วันที่รับแจ้ง</th><th>คลินิก / ลูกค้า</th><th>เครื่อง</th><th>Serial / AMN</th><th>Sales Co / ช่าง</th><th>นัดตรวจ</th><th>สถานะ</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr data-href="<?= e(url('inspect.view', ['id' => $r['id']])) ?>">
        <td data-label="รหัส" class="nowrap"><a href="<?= e(url('inspect.view', ['id' => $r['id']])) ?>"><b><?= e($r['code']) ?></b></a></td>
        <td data-label="วันที่รับแจ้ง" class="nowrap"><?= e(d($r['received_date'])) ?></td>
        <td data-label="คลินิก / ลูกค้า"><?= e($r['clinic']) ?><div class="muted small"><?= e($r['phone']) ?></div></td>
        <td data-label="เครื่อง"><?= e(trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? '')) ?: ($r['device_name'] ?? '—')) ?></td>
        <td data-label="Serial / AMN" class="nowrap"><?= e($r['serial'] ?? '—') ?><?= $r['amn_no'] ? '<div class="muted small">AMN ' . e($r['amn_no']) . '</div>' : '' ?></td>
        <td data-label="Sales Co / ช่าง"><span class="muted small">SC</span> <?= e($r['salesco_name'] ?? '—') ?><div><span class="muted small">ช่าง</span> <?= e($r['engineer_name'] ?? '—') ?></div></td>
        <td data-label="นัดตรวจ" class="nowrap"><?= e(d($r['visit_date'])) ?></td>
        <td data-label="สถานะ"><?= insp_status_badge($r['status']) ?><?= $r['device_id'] ? ' <span class="badge gray">' . e($r['device_id']) . '</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <ul class="m-list">
    <?php foreach ($rows as $r): ?>
      <li><a href="<?= e(url('inspect.view', ['id' => $r['id']])) ?>">
        <span class="ml-top"><b class="ml-code"><?= e($r['code']) ?></b><span class="ml-badges"><?= insp_status_badge($r['status']) ?></span></span>
        <span class="ml-title"><?= e($r['clinic']) ?></span>
        <span class="ml-sub"><?= e(implode(' · ', array_filter([trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? '')) ?: ($r['device_name'] ?? null), $r['serial'] ?? null, $r['visit_date'] ? 'นัดตรวจ ' . d($r['visit_date']) : null]))) ?></span>
      </a></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
