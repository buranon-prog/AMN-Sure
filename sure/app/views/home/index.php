<?php $u = current_user(); ?>
<?php $h = (int) date('G'); $greet = $h < 12 ? 'สวัสดีตอนเช้า' : ($h < 17 ? 'สวัสดีตอนบ่าย' : 'สวัสดีตอนเย็น'); ?>
<section class="hero">
  <svg class="hero-rings" aria-hidden="true" viewBox="0 0 600 600" fill="none"><circle cx="300" cy="300" r="150" stroke="#F4EFE3" stroke-opacity=".10"/><circle cx="300" cy="300" r="220" stroke="#F4EFE3" stroke-opacity=".07"/><circle cx="300" cy="300" r="290" stroke="#F4EFE3" stroke-opacity=".05"/><circle cx="300" cy="300" r="220" stroke="#D4AF5A" stroke-opacity=".7" stroke-width="2" stroke-dasharray="90 1300" stroke-dashoffset="-120"/></svg>
  <div class="hero-main">
    <?= avatar_html($u['id'], $u['name'], 'xl') ?>
    <div><div class="hero-kicker"><?= e($greet) ?></div><h1><?= e($u['name']) ?></h1><div class="hero-sub"><?= e(role_name($u['role'], $u['is_gm'] === 1)) ?> · <?= e(d(today())) ?></div></div>
  </div>
  <div class="hero-stats">
    <a href="<?= e(url('notifications')) ?>"><b><?= count($notes) ?></b><span>แจ้งเตือนใหม่</span></a>
    <a href="<?= e(url('hr.tasks')) ?>"><b><?= count($tasks) ?></b><span>งานภายใน 7 วัน</span></a>
  </div>
</section>
<?php
$qa = [];
if (can_edit_sure()) {
    $qa[] = [url('customers.new'), 'ลูกค้าใหม่', 'users'];
    $qa[] = [url('devices.new'), 'เครื่องใหม่', 'device'];
    $qa[] = [url('sales.new'), 'บันทึกการขาย', 'tag'];
    $qa[] = [url('services.new'), 'งานบริการ', 'wrench'];
}
if (can_edit_inspect()) $qa[] = [url('inspect.new'), 'รับแจ้ง Inspect', 'clipboard'];
$qa[] = [url('hr.tasks', ['new' => 1]), 'เพิ่มงาน', 'calendar'];
if ($u['role'] === ROLE_EMPLOYEE) $qa[] = [url('hr.leave'), 'ขอลา', 'sun'];
if (can_view_inspect()) $qa[] = [url('catalog'), 'แคตตาล็อก', 'device'];
if (can_view_sure() || ma_is_owner()) $qa[] = [url('ma'), 'นัด MA', 'wrench'];
$qa[] = [url('search', ['mode' => 'all']), 'ค้นหา', 'search', true];
?>
<nav class="quick-actions" aria-label="ทางลัด">
  <?php foreach ($qa as $q): [$href, $label, $ic] = $q; ?><a class="qa<?= !empty($q[3]) ? ' qa-search' : '' ?>" href="<?= e($href) ?>"<?= !empty($q[3]) ? ' data-search-open' : '' ?>><span class="qa-ic"><?= icon($ic) ?></span><span><?= e($label) ?></span></a><?php endforeach; ?>
</nav>
<?php partial('push_card', ['compact' => true]); /* ชวนเปิดแจ้งเตือนบนมือถือ — ซ่อนเองเมื่อเปิดแล้ว / กด "ไว้ทีหลัง" */ ?>

<?php if ($waiting): ?>
<div class="grid-4 kpis waiting">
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
      <?php foreach (array_slice($tasks, 0, 8) as $t): $late = $t['due_date'] < today(); ?>
        <tr><td class="nowrap<?= $late ? ' neg' : '' ?>"><?= e(d($t['due_date'])) ?><?= $late ? ' (เลยกำหนด)' : '' ?></td>
          <td><a href="<?= e(url('hr.tasks', ['id' => $t['id']])) ?>"><?= e($t['title']) ?></a></td>
          <td><?php [$l, $c] = hr_task_badge($t, true); ?><span class="badge <?= e($c) ?>"><?= e($l) ?></span>
            <?php if (!$t['my_ack_at']): ?><div class="mt-xs"><?= post_button('hr.task_status', ['id' => $t['id'], 'status' => 'doing'], 'บันทึกงาน', ['class' => 'sm primary']) ?></div><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if (count($tasks) > 8): ?><a class="more-row" href="<?= e(url('hr.tasks')) ?>">ดูงานทั้งหมด <?= count($tasks) ?> งาน →</a><?php endif; ?>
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

<?php if ($ma): ?>
<div class="card flush">
  <div class="card-head"><h2>นัด MA ของฉัน</h2><a href="<?= e(url('ma')) ?>">ดูทั้งหมด</a></div>
  <div class="ma-list in-card">
  <?php foreach ($ma as $m): [$st, $col] = ma_visit_state($m); $left = days_between(today(), $m['plan_date']); ?>
    <a class="ma-item <?= e($col) ?>" href="<?= e(url('ma', ['dev' => $m['dev']])) ?>">
      <span class="ma-when"><b><?= e(date('j', strtotime($m['plan_date']))) ?></b><small><?= e(th_month_short((int) date('n', strtotime($m['plan_date'])))) ?></small></span>
      <span class="ma-what"><b><?= e(ma_dev_label($m['dev'])) ?></b><span class="small muted">ครั้งที่ <?= (int) $m['seq'] ?>/<?= (int) $m['visits'] ?></span></span>
      <span class="ma-right"><span class="badge <?= e($col) ?>"><?= e($st) ?></span><small class="<?= $left < 0 ? 'text-red' : 'muted' ?>"><?= $left < 0 ? 'เลย ' . -$left . ' วัน' : ($left === 0 ? 'วันนี้' : 'อีก ' . $left . ' วัน') ?></small></span>
    </a>
  <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if (!val('SELECT line_user_id FROM line_links WHERE user_id = ? AND line_user_id IS NOT NULL', [$u['id']]) && line_configured()): ?>
<div class="card highlight"><b>รับแจ้งเตือนทาง LINE</b> — ผูกบัญชี LINE กับระบบเพื่อรับงานใหม่ ผลการลา และงานใกล้ครบกำหนดบนมือถือ <a class="btn sm" href="<?= e(url('hr.employee')) ?>#line">ผูก LINE</a></div>
<?php endif; ?>
