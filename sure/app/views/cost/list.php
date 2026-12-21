<div class="page-head">
  <div><h1>Cost sheet</h1><div class="sub">ผู้รับผิดชอบ <b><?= e(cost_approver_label()) ?></b></div></div>
  <div class="actions">
    <a class="btn" href="<?= e(url('cost.pdf_all', ['year' => $f['year'] ?: null])) ?>" target="_blank" rel="noopener">PDF รวมทุกเครื่องที่อนุมัติ<?= $f['year'] ? ' ปี ' . e($f['year']) : '' ?></a>
    <?php if (class_exists('ZipArchive')): ?><a class="btn" href="<?= e(url('cost.pdf_all', ['year' => $f['year'] ?: null, 'format' => 'zip'])) ?>" data-download>ZIP แยกไฟล์</a><?php endif; ?>
  </div>
</div>
<form class="filters card" method="get" action="">
  <input type="hidden" name="r" value="cost">
  <div class="field field-search"><label for="q">ค้นหา</label><input type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="รหัส คลินิก Serial รุ่น"></div>
  <div class="field"><label for="flt_status">สถานะ</label><select id="flt_status" name="status" data-autosubmit><option value="">ทั้งหมด</option>
    <?php foreach (['se', 'ready', 'costing', 'submitted', 'approved'] as $k): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e(insp_status_labels()[$k][0]) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="flt_year">ปี</label><select id="flt_year" name="year" data-autosubmit><option value="">ทุกปี</option>
    <?php foreach ($years as $y): ?><option value="<?= (int) $y ?>"<?= (string) $f['year'] === (string) $y ? ' selected' : '' ?>><?= (int) $y ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="flt_signed">เอกสารเซ็น</label><select id="flt_signed" name="signed" data-autosubmit><option value="">ทั้งหมด</option>
    <option value="0"<?= $f['signed'] === '0' ? ' selected' : '' ?>>อนุมัติแล้ว รอแนบเอกสารที่เซ็น</option></select></div>
  <div class="field field-toggle"><button type="button" class="btn" data-filter-toggle aria-expanded="false"><?= icon('sliders') ?> ตัวกรอง</button></div>
  <div class="field field-submit"><button class="btn" type="submit">ค้นหา</button></div>
</form>
<div class="card flush">
  <?php if (!$rows): ?><div class="empty-state">ยังไม่มีงานที่พร้อมทำ Cost sheet — งานจะมาที่นี่เมื่อช่างตรวจหน้างานและแนบลิงก์ Google Drive แล้ว</div><?php else: ?>
  <div class="table-wrap list-wrap"><table class="table cards">
    <thead><tr><th>รหัส</th><th>คลินิก / ลูกค้า</th><th>เครื่อง</th><th>Serial</th><th class="num">ราคาขายเป้าหมาย</th><th class="num">ราคาที่อนุมัติ (รวม VAT)</th><th>สถานะ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $href = $r['status'] === 'se' ? url('secost.edit', ['id' => $r['id']]) : url('cost.edit', ['id' => $r['id']]); ?>
      <tr data-href="<?= e($href) ?>">
        <td data-label="รหัส" class="nowrap"><a href="<?= e($href) ?>"><b><?= e($r['code']) ?></b></a></td>
        <td data-label="คลินิก / ลูกค้า"><?= e($r['clinic']) ?></td>
        <td data-label="เครื่อง"><?= e(trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? '')) ?: '—') ?></td>
        <td data-label="Serial" class="nowrap"><?= e($r['serial'] ?? '—') ?></td>
        <td data-label="ราคาขายเป้าหมาย" class="num"><?= $r['target_price'] !== null ? e(money($r['target_price'])) : '—' ?></td>
        <td data-label="ราคาที่อนุมัติ (รวม VAT)" class="num"><?= $r['approved_price'] !== null ? e(money($r['approved_price'])) : '—' ?></td>
        <td data-label="สถานะ"><?= insp_status_badge($r['status']) ?><?php if ($r['status'] === 'approved'): ?> <?= (int) $r['signed_docs'] > 0 ? '<span class="badge green">เซ็นแล้ว</span>' : '<span class="badge amber">รอเอกสารเซ็น</span>' ?><?php endif; ?><?= $r['device_id'] ? ' <span class="badge gray">' . e($r['device_id']) . '</span>' : '' ?></td>
        <td data-label="" class="nowrap"><?php if ($r['status'] === 'approved'): ?><a class="btn sm" href="<?= e(url('cost.pdf', ['id' => $r['id']])) ?>" target="_blank" rel="noopener">PDF</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <ul class="m-list">
    <?php foreach ($rows as $r): $href = $r['status'] === 'se' ? url('secost.edit', ['id' => $r['id']]) : url('cost.edit', ['id' => $r['id']]); ?>
      <li><a href="<?= e($href) ?>">
        <span class="ml-top"><b class="ml-code"><?= e($r['code']) ?></b><span class="ml-badges"><?= insp_status_badge($r['status']) ?><?php if ($r['status'] === 'approved'): ?><?= (int) $r['signed_docs'] > 0 ? '<span class="badge green">เซ็นแล้ว</span>' : '<span class="badge amber">รอเอกสารเซ็น</span>' ?><?php endif; ?></span></span>
        <span class="ml-title"><?= e($r['clinic']) ?></span>
        <span class="ml-sub"><?= e(implode(' · ', array_filter([trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? '')) ?: null, $r['approved_price'] !== null ? 'อนุมัติ ' . money($r['approved_price']) : ($r['target_price'] !== null ? 'เป้าหมาย ' . money($r['target_price']) : null)]))) ?></span>
      </a></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
