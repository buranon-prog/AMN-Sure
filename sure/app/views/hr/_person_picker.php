<?php /** GM เลือกดูพนักงานคนอื่น · $route, $uid, $people, $extra (params อื่น) */ ?>
<?php if (is_gm() && $people): ?>
<form method="get" action="" class="person-picker">
  <input type="hidden" name="r" value="<?= e($route) ?>">
  <?php foreach ($extra ?? [] as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
  <label for="pp_user">พนักงาน</label>
  <select id="pp_user" name="user" data-autosubmit>
    <?php if (!empty($allowAll)): ?><option value="all"<?= $uid === null ? ' selected' : '' ?>>ทุกคน</option><?php endif; ?>
    <?php if (!isset($people[current_user_id()])): ?><option value="<?= e(current_user_id()) ?>"<?= $uid === current_user_id() ? ' selected' : '' ?>><?= e(current_user()['name']) ?> (ฉัน)</option><?php endif; ?>
    <?php foreach ($people as $pid => $pname): ?><option value="<?= e($pid) ?>"<?= $pid === $uid ? ' selected' : '' ?>><?= e($pname) ?><?= $pid === current_user_id() ? ' (ฉัน)' : '' ?></option><?php endforeach; ?>
  </select>
</form>
<?php endif; ?>
