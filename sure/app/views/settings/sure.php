<?php /** ตั้งค่า SURE (GM) — @var array $members @var array $people @var array $maLoad @var array $unowned */ ?>
<div class="page-head">
  <div><h1>ตั้งค่า SURE</h1><div class="sub">GM เท่านั้น — เลือกคนเข้า / ออก สำหรับงานในหมวด SURE ที่ต้องกำหนดสิทธิ์</div></div>
</div>

<?php foreach (SURE_ROLES as $role => $def): $chosen = $members[$role] ?? []; ?>
<form method="post" action="<?= e(url('settings.sure_role')) ?>" class="card role-card" id="role-<?= e($role) ?>" data-confirm="บันทึก<?= e($def['title']) ?>? <?= e($def['remove_note']) ?>">
  <?= csrf_field() ?><input type="hidden" name="role" value="<?= e($role) ?>">
  <div class="card-head"><h2><span class="rg-ic"><?= icon('calendar') ?></span><?= e($def['title']) ?></h2><span class="badge <?= $chosen ? 'green' : 'gray' ?>"><?= count($chosen) ?> คน</span></div>
  <p class="muted"><?= e($def['desc']) ?> · GM เห็นและเลือกผู้รับผิดชอบได้เสมอ (ไม่ต้องเลือก)</p>
  <?php if ($chosen): ?><div class="chips mb"><?php foreach ($chosen as $uid => $name): ?><span class="chip-person"><?= avatar_html($uid, $name, 'sm') ?><?= e($name) ?><?php if ($role === 'ma' && !empty($maLoad[$uid])): ?><small><?= (int) $maLoad[$uid] ?> เครื่อง</small><?php endif; ?></span><?php endforeach; ?></div><?php endif; ?>
  <fieldset class="check-list role-pick"><legend>เลือกคน</legend>
    <?php foreach (array_intersect_key($people, $chosen) + $people as $uid => $name): $cid = 'sr_' . $role . '_' . substr(md5($uid), 0, 8); ?>
      <label for="<?= e($cid) ?>"><input type="checkbox" id="<?= e($cid) ?>" name="members[]" value="<?= e($uid) ?>"<?= isset($chosen[$uid]) ? ' checked' : '' ?>> <?= e($name) ?></label>
    <?php endforeach; ?>
  </fieldset>
  <p class="hint"><?= e($def['remove_note']) ?> · คนที่เพิ่มใหม่ได้รับแจ้งเตือน</p>
  <div class="form-actions"><button class="btn primary" type="submit">บันทึก<?= e($def['title']) ?></button></div>
</form>
<?php endforeach; ?>

<section class="card flush">
  <div class="card-head"><h2>แผน MA ที่ยังไม่มีผู้รับผิดชอบ</h2><a href="<?= e(url('ma', ['who' => 'all'])) ?>">นัด MA ทุกเครื่อง</a></div>
  <?php if (!$unowned): ?><p class="muted pad mb-0">ทุกแผนมีผู้รับผิดชอบแล้ว</p><?php else: ?>
  <ul class="result-list pad-x">
    <?php foreach ($unowned as $u): ?>
      <li><a href="<?= e(url('devices.edit', ['id' => $u['dev']])) ?>#ma"><b class="rl-code"><?= e($u['dev']) ?></b><span class="rl-main"><?= e(ma_dev_label($u['dev'])) ?></span><span class="rl-sub">MA <?= (int) $u['visits'] ?> ครั้ง · ถึง <?= e(d($u['ma_to'])) ?> — กดเพื่อเลือกผู้รับผิดชอบ</span></a></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
