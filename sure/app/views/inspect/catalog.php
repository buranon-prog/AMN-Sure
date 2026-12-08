<div class="page-head">
  <div><h1>แคตตาล็อกเครื่อง</h1><div class="sub">เครื่องจากงาน Inspect ที่ตรวจเสร็จแล้ว และยังไม่ขาย</div></div>
</div>

<form class="filters card" method="get" action="">
  <input type="hidden" name="r" value="inspect">
  <div class="field grow"><label for="q">ค้นหา</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="ชื่อเครื่อง ยี่ห้อ รุ่น ปี"></div>
  <div class="field"><button class="btn" type="submit">ค้นหา</button><?php if ($q !== ''): ?> <a class="btn link" href="<?= e(url('inspect')) ?>">ล้าง</a><?php endif; ?></div>
</form>

<div class="card flush">
  <?php if (!$rows): ?><div class="empty-state"><?= $q !== '' ? 'ไม่พบเครื่องที่ค้นหา' : 'ยังไม่มีเครื่องในแคตตาล็อก' ?></div><?php else: ?>
  <div class="card-head"><span class="muted"><?= count($rows) ?> เครื่อง</span></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>ชื่อเครื่อง / ประเภท</th><th>ยี่ห้อ / รุ่น</th><th>ปีผลิต</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><b><?= e($r['device_name'] ?? '—') ?></b><div class="muted small"><?= e($r['code']) ?></div></td>
        <td><?= e(trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? '')) ?: '—') ?></td><td class="nowrap"><?= e($r['year_made'] ?? '—') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
