<div class="page-head">
  <div><h1>แจ้งเตือน</h1><div class="sub">ล่าสุด 200 รายการ</div></div>
  <div class="actions"><?= post_button('notifications.read_all', [], 'ทำเครื่องหมายว่าอ่านทั้งหมด') ?></div>
</div>
<?php partial('push_card'); ?>
<div class="card flush">
  <?php if (!$rows): ?><div class="empty-state"><?= icon('bell') ?><div>ยังไม่มีแจ้งเตือน</div></div><?php else: ?>
  <ul class="notif-list">
    <?php foreach ($rows as $n): ?>
      <li><form method="post" action="<?= e(url('notifications.open')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
        <button type="submit" class="notif-item<?= $n['read_at'] ? '' : ' unread' ?>"><?= notif_icon($n['kind']) ?><b><?= e($n['title']) ?></b><?php if ($n['body']): ?><span><?= e($n['body']) ?></span><?php endif; ?>
          <small><?= e(dt($n['created_at'])) ?><?= $n['line_status'] === 'sent' ? ' · ส่ง LINE แล้ว' : ($n['line_status'] === 'failed' ? ' · ส่ง LINE ไม่สำเร็จ' : '') ?></small></button>
      </form></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
