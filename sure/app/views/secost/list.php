<div class="page-head">
  <div><h1>Cost sheet (Service Engineer)</h1><div class="sub">กรอกรายการอุปกรณ์ / Part No. / ข้อมูลเบื้องต้น แล้วส่งให้ Manager ใส่ราคา</div></div>
</div>
<nav class="seg" aria-label="สถานะ">
  <a href="<?= e(url('secost')) ?>" class="<?= $tab === 'todo' ? 'on' : '' ?>">รอกรอก<?= $todo ? ' (' . (int) $todo . ')' : '' ?></a>
  <a href="<?= e(url('secost', ['tab' => 'done'])) ?>" class="<?= $tab === 'done' ? 'on' : '' ?>">ส่งแล้ว</a>
</nav>
<div class="card flush">
  <?php if (!$rows): ?><div class="empty-state"><?= $tab === 'todo' ? 'ไม่มีงานรอกรอก — งานจะมาที่นี่เมื่อผู้รับผิดชอบงาน Inspect กดส่งไปทำ Cost sheet' : 'ยังไม่มีงานที่ส่งแล้ว' ?></div><?php else: ?>
  <div class="table-wrap"><table class="table cards">
    <thead><tr><th>รหัส</th><th>คลินิก / ลูกค้า</th><th>เครื่อง</th><th>Serial</th><th><?= $tab === 'todo' ? 'ส่งมาเมื่อ' : 'ส่งรายการเมื่อ' ?></th><th class="num">รายการ</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $href = url('secost.edit', ['id' => $r['id']]); $dev = trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? '')); ?>
      <tr data-href="<?= e($href) ?>">
        <td data-label="รหัส" class="nowrap"><a href="<?= e($href) ?>"><b><?= e($r['code']) ?></b></a></td>
        <td data-label="คลินิก / ลูกค้า"><?= e($r['clinic']) ?></td>
        <td data-label="เครื่อง"><?= e($r['device_name'] ?: ($dev !== '' ? $dev : '—')) ?><?= $r['device_name'] && $dev !== '' ? '<div class="muted small">' . e($dev) . '</div>' : '' ?></td>
        <td data-label="Serial" class="nowrap"><?= e($r['serial'] ?? '—') ?></td>
        <td data-label="<?= $tab === 'todo' ? 'ส่งมาเมื่อ' : 'ส่งรายการเมื่อ' ?>" class="nowrap"><?= e(dt($tab === 'todo' ? $r['sent_at'] : $r['se_submitted_at'])) ?><?= $tab === 'done' && $r['se_by_name'] ? '<div class="muted small">โดย ' . e($r['se_by_name']) . '</div>' : '' ?></td>
        <td data-label="รายการ" class="num"><?= (int) $r['items_n'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
