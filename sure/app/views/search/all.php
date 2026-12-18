<?php
/** @var string $q @var array $results @var array $catalog @var array $demands — ค้นหาทุกอย่าง (2.12) */
$view = can_view_sure();
$totalHits = array_sum(array_column($results, 'total')) + count($catalog) + count($demands);
$chips = [];
if ($view) foreach (['C', 'B', 'D', 'S', 'V', 'A', 'P'] as $t) $chips[] = [tdef($t)['route'], tdef($t)['title'], table_icon($t)];
if (is_manager()) $chips[] = ['costs', tdef('T')['title'], table_icon('T')];
$chips[] = ['catalog', 'แคตตาล็อก', 'device'];
$chips[] = ['demand', 'ความต้องการลูกค้า', 'chat'];
?>
<div class="page-head"><div><h1>ค้นหา</h1><div class="sub">พิมพ์รหัส ชื่อ เบอร์โทร Serial หรือคำใดก็ได้</div></div></div>

<?php if ($view): ?>
<nav class="subnav">
  <a href="<?= e(url('search', ['mode' => 'all'])) ?>" class="active">ทุกอย่าง</a>
  <a href="<?= e(url('search', ['mode' => 'device'])) ?>">ค้นหาเครื่อง</a>
  <a href="<?= e(url('search', ['mode' => 'customer'])) ?>">ค้นหาลูกค้า</a>
</nav>
<?php endif; ?>

<form class="card search-hero" method="get" action="">
  <input type="hidden" name="r" value="search"><input type="hidden" name="mode" value="all">
  <div class="search-hero-box"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="เช่น SURE001, ชื่อคลินิก, 081…, Serial" aria-label="คำค้นหา" autocomplete="off" enterkeyhint="search"<?= $q === '' ? ' autofocus' : '' ?>></div>
  <button class="btn primary" type="submit">ค้นหา</button>
</form>

<nav class="chip-row" aria-label="เปิดหมวด">
  <?php foreach ($chips as [$route, $label, $ic]): ?><a class="chip-link" href="<?= e(url($route, $q !== '' ? ['q' => $q] : [])) ?>"><?= icon($ic) ?><span><?= e($label) ?></span></a><?php endforeach; ?>
</nav>

<?php if ($q !== ''): ?>
  <p class="muted small"><?= $totalHits ? 'พบ ' . number_format($totalHits) . ' รายการ' : 'ไม่พบ "' . e($q) . '"' ?></p>
  <div class="result-groups">
  <?php foreach ($results as $t => $g): $def = tdef($t); ?>
    <section class="card result-group">
      <div class="card-head"><h2><span class="rg-ic"><?= icon(table_icon($t)) ?></span><?= e($def['title']) ?> <span class="badge gray"><?= (int) $g['total'] ?></span></h2>
        <?php if ($g['total'] > count($g['rows'])): ?><a href="<?= e(url($def['route'], ['q' => $q])) ?>">ดูทั้งหมด</a><?php endif; ?></div>
      <ul class="result-list">
        <?php foreach ($g['rows'] as $r): $pk = (string) $r[$def['pk']]; ?>
          <li><a href="<?= e(rec_url($t, $pk)) ?>"><b class="rl-code"><?= e($pk) ?></b><span class="rl-main"><?= e(rec_title($t, $r) ?: '—') ?></span><span class="rl-sub"><?= e(rec_sub($t, $r)) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endforeach; ?>
  <?php if ($catalog): ?>
    <section class="card result-group">
      <div class="card-head"><h2><span class="rg-ic"><?= icon('device') ?></span>แคตตาล็อกเครื่อง</h2><a href="<?= e(url('catalog', ['q' => $q])) ?>">ดูทั้งหมด</a></div>
      <ul class="result-list">
        <?php foreach ($catalog as $r): ?><li><a href="<?= e(url('catalog', ['q' => $r['code']])) ?>"><b class="rl-code"><?= e($r['code']) ?></b><span class="rl-main"><?= e($r['device_name'] ?? trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? ''))) ?></span><span class="rl-sub"><?= e(trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? ''))) ?><?= $r['price'] !== null ? ' · ' . e(money($r['price'])) . ' บาท' : ' · รอราคา' ?></span></a></li><?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
  <?php if ($demands): ?>
    <section class="card result-group">
      <div class="card-head"><h2><span class="rg-ic"><?= icon('chat') ?></span>ความต้องการลูกค้า</h2><a href="<?= e(url('demand', ['q' => $q])) ?>">ดูทั้งหมด</a></div>
      <ul class="result-list">
        <?php foreach ($demands as $r): ?><li><a href="<?= e(url('demand', ['q' => $r['device']])) ?>"><b class="rl-code"><?= e($r['device']) ?></b><span class="rl-main"><?= e($r['clinic']) ?></span><span class="rl-sub">Sales <?= e($r['sales_name']) ?><?= $r['budget'] !== null ? ' · งบ ' . e(money($r['budget'])) : '' ?></span></a></li><?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
  </div>
<?php endif; ?>
