<?php $u = current_user(); ?>
<?php $h = (int) date('G'); $greet = $h < 12 ? 'สวัสดีตอนเช้า' : ($h < 17 ? 'สวัสดีตอนบ่าย' : 'สวัสดีตอนเย็น'); ?>
<section class="hero">
  <svg class="hero-rings" aria-hidden="true" viewBox="0 0 600 600" fill="none"><circle cx="300" cy="300" r="150" stroke="#F4EFE3" stroke-opacity=".10"/><circle cx="300" cy="300" r="220" stroke="#F4EFE3" stroke-opacity=".07"/><circle cx="300" cy="300" r="290" stroke="#F4EFE3" stroke-opacity=".05"/><circle cx="300" cy="300" r="220" stroke="#D4AF5A" stroke-opacity=".7" stroke-width="2" stroke-dasharray="90 1300" stroke-dashoffset="-120"/></svg>
  <div class="hero-main">
    <?= avatar_html($u['id'], $u['name'], 'xl') ?>
    <div><div class="hero-kicker"><?= e($greet) ?></div><h1><?= e($u['name']) ?></h1><div class="hero-sub"><?= e(role_name($u['role'], $u['is_gm'] === 1)) ?> · <?= e(d(today())) ?></div></div>
  </div>
  <div class="hero-actions"><a class="btn ghost-light" href="<?= e(url('hr.tasks')) ?>">งาน & ปฏิทิน</a><a class="btn gold" href="<?= e(url('hr.tasks', ['new' => 1])) ?>">+ เพิ่มงาน</a></div>
</section>

<?php if ($waiting): ?>
<div class="grid-4 kpis">
  <?php foreach ($waiting as $w): [$label, $n, $href] = $w; ?>
    <a class="stat link-stat" href="<?= e($href) ?>"><span class="chip-ic"><?= icon($w[3] ?? 'chart') ?></span><div class="l"><?= e($label) ?></div><div class="n"><?= (int) $n ?></div></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid-2">
  <div class="card flush">
    <div class="card-head"><h2>แจ้งเตือนใหม่</h2><a href="<?= e(url('notifications')) ?>">ดูทั้งหมด</a></div>
    <?php if (!$notes): ?><div class="empty-state small-empty"><?= icon('bell') ?><div>ไม่มีแจ้งเตือนใหม่</div></div><?php else: ?>
    <ul class="notif-list">
      <?php foreach ($notes as $n): ?>
        <li><form method="post" action="<?= e(url('notifications.open')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
          <button type="submit" class="notif-item unread"><?= notif_icon($n['kind']) ?><b><?= e($n['title']) ?></b><?php if ($n['body']): ?><span><?= e($n['body']) ?></span><?php endif; ?><small><?= e(ago($n['created_at'])) ?></small></button>
        </form></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>

  <div class="card flush">
    <div class="card-head"><h2>งานของฉัน (เลยกำหนด + 7 วันข้างหน้า)</h2><a href="<?= e(url('hr.tasks')) ?>">ปฏิทิน</a></div>
    <?php if (!$tasks): ?><div class="empty-state small-empty"><?= icon('check') ?><div>ไม่มีงานค้าง</div></div><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>ต้องเสร็จ</th><th>งาน</th><th>สถานะ</th></tr></thead>
      <tbody>
      <?php foreach ($tasks as $t): $late = $t['due_date'] < today(); ?>
        <tr><td class="nowrap<?= $late ? ' neg' : '' ?>"><?= e(d($t['due_date'])) ?><?= $late ? ' (เลยกำหนด)' : '' ?></td>
          <td><a href="<?= e(url('hr.tasks', ['id' => $t['id']])) ?>"><?= e($t['title']) ?></a></td>
          <td><?php [$l, $c] = TASK_STATUS[$t['status']]; ?><span class="badge <?= e($c) ?>"><?= e($l) ?></span></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>

<?php if ($visits): ?>
<div class="card flush">
  <div class="card-head"><h2>นัดตรวจเครื่องของฉัน</h2><a href="<?= e(url('inspect', ['mine' => 1])) ?>">งาน Inspect ของฉัน</a></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>วันนัด</th><th>รหัส</th><th>คลินิก / ลูกค้า</th></tr></thead>
    <tbody><?php foreach ($visits as $v): ?><tr><td class="nowrap"><?= e(d($v['visit_date'])) ?></td><td><a href="<?= e(url('inspect.view', ['id' => $v['id']])) ?>"><?= e($v['code']) ?></a></td><td><?= e($v['clinic']) ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
</div>
<?php endif; ?>

<?php if (!val('SELECT line_user_id FROM line_links WHERE user_id = ? AND line_user_id IS NOT NULL', [$u['id']]) && line_configured()): ?>
<div class="card highlight"><b>รับแจ้งเตือนทาง LINE</b> — ผูกบัญชี LINE กับระบบเพื่อรับงานใหม่ ผลการลา และงานใกล้ครบกำหนดบนมือถือ <a class="btn sm" href="<?= e(url('hr.employee')) ?>#line">ผูก LINE</a></div>
<?php endif; ?>
