<?php
$withPrice = count(array_filter($rows, function ($r) { return $r['price'] !== null; }));
$tabs = ['' => 'ทั้งหมด', '1' => 'มีราคาแล้ว', '0' => 'รอราคา'];
?>
<div class="page-head">
  <div><h1>แคตตาล็อกเครื่อง</h1><div class="sub">เครื่องที่ตรวจแล้ว พร้อมขาย</div></div>
  <?php if (can_edit_inspect()): ?><div class="actions"><a class="btn" href="<?= e(url('inspect')) ?>"><?= icon('clipboard') ?> งาน Inspect</a></div><?php endif; ?>
</div>

<form class="filters card" method="get" action="">
  <input type="hidden" name="r" value="catalog">
  <?php if ($price !== ''): ?><input type="hidden" name="price" value="<?= e($price) ?>"><?php endif; ?>
  <div class="field grow"><label for="q">ค้นหา</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="ชื่อเครื่อง ยี่ห้อ รุ่น ปี"></div>
  <div class="field"><button class="btn" type="submit">ค้นหา</button><?php if ($q !== ''): ?> <a class="btn link" href="<?= e(url('catalog', $price !== '' ? ['price' => $price] : [])) ?>">ล้าง</a><?php endif; ?></div>
</form>

<nav class="seg" aria-label="กรองตามราคา">
  <?php foreach ($tabs as $k => $label): ?><a href="<?= e(url('catalog', array_filter(['q' => $q, 'price' => $k], 'strlen'))) ?>" class="<?= $price === (string) $k ? 'on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
</nav>

<?php if (!$rows): ?>
  <div class="card"><div class="empty-state"><?= $q !== '' ? 'ไม่พบเครื่องที่ค้นหา' : 'ยังไม่มีเครื่องในแคตตาล็อก' ?></div></div>
<?php else: ?>
  <p class="muted small"><?= count($rows) ?> เครื่อง<?= $price === '' ? ' · มีราคาแล้ว ' . $withPrice : '' ?></p>
  <div class="device-grid">
  <?php foreach ($rows as $r): $bm = trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? '')); ?>
    <article class="device-card">
      <div class="dc-icon" aria-hidden="true"><?= icon('device') ?></div>
      <div class="dc-body">
        <h3><?= e($r['device_name'] ?? ($bm !== '' ? $bm : 'ไม่ระบุชื่อเครื่อง')) ?></h3>
        <div class="dc-meta"><?= e($bm !== '' ? $bm : '—') ?><?= $r['year_made'] ? ' · ปี ' . e($r['year_made']) : '' ?></div>
        <div class="dc-code"><?= e($r['code']) ?></div>
      </div>
      <div class="dc-price">
        <?php if ($r['price'] !== null): ?>
          <b><?= e(money($r['price'])) ?></b><span>บาท + VAT</span>
          <small>รวม VAT <?= e(money((float) $r['price'] * (1 + $vat / 100))) ?></small>
        <?php else: ?>
          <span class="badge amber">รอราคา</span>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
