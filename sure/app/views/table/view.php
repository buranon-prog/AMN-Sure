<?php
/** @var string $t @var array $def @var array $row @var bool $canEdit @var array $related @var array $ctx — 2.12: หน้าดูข้อมูล (กด "แก้ไข" จึงพิมพ์ได้) */
$fields = visible_fields($t);
$pkVal = (string) $row[$def['pk']];
$title = rec_title($t, $row);
$editUrl = url($def['route'] . '.edit', ['id' => $pkVal, 'mode' => 'edit']);
$quick = rec_quick_actions($t, $row);
// ป้ายสถานะบนหัวการ์ด
$badges = [];
foreach (['status', 'cover', 'jstatus', 'paystatus', 'wstatus', 'result', 'rel'] as $k) {
    if (!isset($fields[$k]) || ($row[$k] ?? '') === '' || ($row[$k] ?? '') === '–' || ($row[$k] ?? null) === null) continue;
    $h = fmt_html($t, $k, $fields[$k], $row[$k]);
    $badges[] = strpos($h, 'badge') !== false ? $h : '<span class="badge">' . $h . '</span>';
}
?>
<div class="crumbs"><a href="<?= e(url($def['route'])) ?>"><?= e($def['title']) ?></a> › <?= e($pkVal) ?></div>

<section class="rec-hero">
  <div class="rh-top">
    <span class="rh-ic"><?= icon(table_icon($t)) ?></span>
    <div class="rh-text">
      <div class="rh-kicker"><?= e($def['title']) ?> <span class="ref"><?= e($pkVal) ?></span></div>
      <h1><?= e($title !== '' ? $title : $pkVal) ?></h1>
      <?php $sub = rec_sub($t, $row, 4); if ($sub !== ''): ?><div class="rh-sub"><?= e($sub) ?></div><?php endif; ?>
      <?php if ($badges): ?><div class="rh-badges"><?= implode(' ', array_slice($badges, 0, 3)) ?></div><?php endif; ?>
    </div>
    <div class="rh-actions">
      <?php if ($canEdit): ?><a class="btn primary" href="<?= e($editUrl) ?>"><?= icon('edit') ?> แก้ไข</a><?php else: ?><span class="badge gray">ดูอย่างเดียว</span><?php endif; ?>
    </div>
  </div>
  <?php if ($quick): ?>
  <nav class="rh-quick" aria-label="ทางลัด">
    <?php foreach ($quick as [$label, $href, $ic, $newTab]): ?><a href="<?= e($href) ?>"<?= $newTab ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><span><?= icon($ic) ?></span><?= e($label) ?></a><?php endforeach; ?>
  </nav>
  <?php endif; ?>
</section>

<?php if ($t === 'D' && isset($ma)) echo render_to_string('ma/card', ['dev' => $pkVal, 'devRow' => $row] + $ma); ?>

<?php if (isset($ctx['cost_link'])): $cl = $ctx['cost_link']; ?>
  <section class="card link-box" id="cost-link">
    <h2>ดึงต้นทุนจาก Cost sheet</h2>
    <?php if ($cl['linked']): ?>
      <p class="mb-0"><?= icon('check') ?> ลิงก์กับ Cost sheet <?php if (can_cost()): ?><a href="<?= e(url('cost.edit', ['id' => $cl['linked']['id']])) ?>"><b><?= e($cl['linked']['code']) ?></b></a><?php else: ?><b><?= e($cl['linked']['code']) ?></b><?php endif; ?> — ต้นทุนดึงจาก Cost sheet อัตโนมัติ</p>
    <?php else: ?><p class="muted mb-0">ยังไม่ลิงก์กับ Cost sheet<?= $canEdit ? ' — กด "แก้ไข" เพื่อเลือก' : '' ?></p><?php endif; ?>
  </section>
<?php endif; ?>

<div class="rec-groups">
<?php foreach ($def['groups'] as $g):
    $keys = array_values(array_filter($g[1], function ($k) use ($fields) { return isset($fields[$k]); }));
    if (!$keys) continue;
    $mgrOnly = true;
    foreach ($keys as $k) { if (!$fields[$k]['mgr']) { $mgrOnly = false; break; } }
    $legend = $g[0] !== '' ? $g[0] : ($mgrOnly && !$def['mgr'] ? 'Manager เท่านั้น' : 'อื่น ๆ'); ?>
  <section class="card rec-group<?= $mgrOnly && !$def['mgr'] ? ' mgr' : '' ?>">
    <h2><?= e($legend) ?></h2>
    <dl class="rec-kv">
      <?php foreach ($keys as $k): $f = $fields[$k]; $html = view_value_html($t, $k, $f, $row[$k] ?? null); ?>
        <div class="<?= $f['type'] === 'textarea' ? 'full' : '' ?>"><dt><?= e($f['label']) ?></dt><dd class="<?= $f['type'] === 'textarea' ? 'pre' : '' ?>"><?= $html === '' ? '<span class="muted">—</span>' : $html ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </section>
<?php endforeach; ?>
</div>

<?php if ($related): ?>
<div class="rec-related">
  <?php foreach ($related as [$label, $rt, $rows, $total, $add]): $rd = tdef($rt); ?>
    <section class="card result-group">
      <div class="card-head"><h2><span class="rg-ic"><?= icon(table_icon($rt)) ?></span><?= e($label) ?> <span class="badge gray"><?= (int) $total ?></span></h2>
        <span class="rr-links"><?php if ($total > count($rows)): ?><a href="<?= e(url($rd['route'], ['q' => $pkVal])) ?>">ดูทั้งหมด</a><?php endif; ?><?php if ($add): ?><a class="btn sm" href="<?= e($add) ?>"><?= icon('plus') ?> เพิ่ม</a><?php endif; ?></span></div>
      <?php if (!$rows): ?><p class="muted small mb-0">ยังไม่มี</p><?php else: ?>
      <ul class="result-list">
        <?php foreach ($rows as $x): $xpk = (string) $x[$rd['pk']]; ?>
          <li><a href="<?= e(rec_url($rt, $xpk)) ?>"><b class="rl-code"><?= e($xpk) ?></b><span class="rl-main"><?= e(rec_title($rt, $x) ?: '—') ?></span><span class="rl-sub"><?= e(rec_sub($rt, $x)) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<p class="muted small audit-foot"><?= audit_line($row) ?></p>

<?php if (is_manager()): ?>
  <form method="post" action="<?= e(url($def['route'] . '.delete')) ?>" class="card danger delete-box" data-confirm="ลบ <?= e($def['title']) ?> <?= e($pkVal) ?> ถาวร? (กู้คืนไม่ได้)">
    <?= csrf_field() ?><input type="hidden" name="_pk" value="<?= e($pkVal) ?>">
    <div><b>ลบแถวนี้</b> <span class="muted">— เฉพาะ Manager · ถ้ามีข้อมูลอื่นอ้างถึงจะลบไม่ได้</span></div>
    <button class="btn danger" type="submit">ลบ</button>
  </form>
<?php endif; ?>

<?php if ($canEdit): ?>
<div class="rec-bar">
  <?php foreach (array_slice($quick, 0, 1) as [$label, $href, $ic, $newTab]): ?><a class="btn" href="<?= e($href) ?>"<?= $newTab ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= icon($ic) ?> <?= e($label) ?></a><?php endforeach; ?>
  <a class="btn primary" href="<?= e($editUrl) ?>"><?= icon('edit') ?> แก้ไข</a>
</div>
<?php endif; ?>
