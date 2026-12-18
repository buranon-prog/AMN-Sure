<?php $gm = is_gm(); ?>
<div class="page-head">
  <div><h1>การลา</h1><div class="sub"><?= $gm ? 'คุณเป็นผู้อนุมัติ' : 'GM เป็นผู้อนุมัติ' ?></div></div>
</div>

<?php if ($isStaff): ?>
<div class="grid-2">
<section class="card">
  <h2>ขอลา<?= $gm ? ' / บันทึกการลาของฉัน' : '' ?></h2>
  <form method="post" action="<?= e(url('hr.leave')) ?>"><?= csrf_field() ?>
    <div class="form-grid">
      <?php $typeOpts = [];
        foreach ($types as $t) { $b = $balance[$t] ?? null; $typeOpts[$t] = $t . ($b && $b['remaining'] !== null ? ' (เหลือ ' . rtrim(rtrim(number_format($b['remaining'], 1), '0'), '.') . ' วัน)' : ''); } ?>
      <?= f_select('type', 'ประเภทการลา', $typeOpts, null, ['required' => true, 'blank' => '— เลือก —']) ?>
      <?= f_input('days', 'จำนวนวัน', null, ['placeholder' => 'ว่าง = นับ จ.–ศ. ให้อัตโนมัติ', 'hint' => 'ลาครึ่งวันใส่ 0.5']) ?>
      <?= f_input('start_date', 'ตั้งแต่วันที่', null, ['type' => 'date', 'required' => true]) ?>
      <?= f_input('end_date', 'ถึงวันที่', null, ['type' => 'date', 'hint' => 'ว่าง = วันเดียว']) ?>
      <?= f_textarea('reason', 'เหตุผล', null, ['class' => 'full', 'rows' => 2]) ?>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit"><?= $gm ? 'บันทึกการลา' : 'ส่งใบลาให้ GM อนุมัติ' ?></button></div>
  </form>
</section>
<section class="card">
  <h2>สิทธิ์วันลาของฉัน ปี <?= (int) $year ?></h2>
  <?php partial_hr('_leave_balance', ['balance' => $balance, 'year' => $year]); ?>
</section>
</div>
<?php endif; ?>

<?php if ($gm): ?>
<details class="card" id="quota"<?= $quotaDefaults ? '' : ' open' ?>>
  <summary><b>โควตาวันลาเริ่มต้น (ทุกคน ต่อปี)</b> <span class="muted small">— GM ตั้งเฉพาะคนได้ที่หน้า ข้อมูลพนักงาน</span></summary>
  <form method="post" action="<?= e(url('hr.leave_defaults')) ?>" class="mt"><?= csrf_field() ?>
    <div class="form-grid three">
      <?php foreach ($types as $i => $t): ?>
        <input type="hidden" name="qt[<?= (int) $i ?>]" value="<?= e($t) ?>">
        <?= f_input('qd[' . (int) $i . ']', $t . ' (วัน/ปี)', isset($quotaDefaults[$t]) ? rtrim(rtrim(number_format($quotaDefaults[$t], 1), '0'), '.') : null, ['placeholder' => 'ว่าง = ไม่กำหนด']) ?>
      <?php endforeach; ?>
    </div>
    <p class="hint">ตั้งต้นตามกฎหมายแรงงาน — แก้ให้ตรงระเบียบบริษัทได้</p>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกโควตาเริ่มต้น</button></div>
  </form>
</details>
<?php endif; ?>

<form class="filters card" method="get" action="">
  <input type="hidden" name="r" value="hr.leave">
  <?php if ($gm): ?><div class="field"><label for="lv_user">พนักงาน</label><select id="lv_user" name="user" data-autosubmit><option value="">ทุกคน</option>
    <?php foreach ($people as $pid => $pname): ?><option value="<?= e($pid) ?>"<?= get('user') === $pid ? ' selected' : '' ?>><?= e($pname) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div class="field"><label for="lv_status">สถานะ</label><select id="lv_status" name="status" data-autosubmit><option value="">ทั้งหมด</option>
    <?php foreach (LEAVE_STATUS as $k => [$label]): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="lv_year">ปี</label><input type="number" id="lv_year" name="year" value="<?= (int) $year ?>" min="2000" max="2099"></div>
  <button class="btn" type="submit">แสดง</button>
</form>

<div class="card flush">
  <?php if (!$rows): ?><div class="empty-state">ไม่มีใบลา</div><?php else: ?>
  <div class="table-wrap"><table class="table cards">
    <thead><tr><?php if ($gm): ?><th>พนักงาน</th><?php endif; ?><th>ประเภท</th><th>วันที่</th><th class="num">วัน</th><th>เหตุผล</th><th>สถานะ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $l): [$sl, $sc] = LEAVE_STATUS[$l['status']]; ?>
      <tr>
        <?php if ($gm): ?><td data-label=""><b><?= e($l['name']) ?></b></td><?php endif; ?>
        <td data-label="ประเภท"><?= e($l['type']) ?><?php
          $pb = $pendingBalance[$l['user_id'] . '|' . substr($l['start_date'], 0, 4)][$l['type']] ?? null;
          if ($pb && $pb['quota'] !== null): $after = $pb['quota'] - $pb['used'] - (float) $l['days']; ?>
            <div class="small <?= $after < 0 ? 'neg' : 'muted' ?>">ใช้แล้ว <?= e(rtrim(rtrim(number_format($pb['used'], 1), '0'), '.')) ?>/<?= e(rtrim(rtrim(number_format($pb['quota'], 1), '0'), '.')) ?> วัน · <?= $after < 0 ? 'อนุมัติแล้วเกินโควตา ' . e(rtrim(rtrim(number_format(-$after, 1), '0'), '.')) . ' วัน' : 'อนุมัติแล้วเหลือ ' . e(rtrim(rtrim(number_format($after, 1), '0'), '.')) . ' วัน' ?></div>
          <?php endif; ?></td>
        <td class="nowrap" data-label="วันที่"><?= e(d($l['start_date'])) ?><?= $l['end_date'] !== $l['start_date'] ? ' – ' . e(d($l['end_date'])) : '' ?></td>
        <td class="num" data-label="วัน"><?= e(rtrim(rtrim($l['days'], '0'), '.')) ?></td>
        <td data-label="เหตุผล"><?= nl2br(e($l['reason'])) ?></td>
        <td data-label="สถานะ"><span class="badge <?= e($sc) ?>"><?= e($sl) ?></span><?php if ($l['decided_name']): ?><div class="muted small"><?= e($l['decided_name']) ?> <?= e(dt($l['decided_at'])) ?><?= $l['decision_note'] ? ' · ' . e($l['decision_note']) : '' ?></div><?php endif; ?></td>
        <td class="nowrap leave-acts" data-label="">
          <?php if ($gm && $l['status'] === 'pending'): ?>
            <form method="post" action="<?= e(url('hr.leave_decide')) ?>" class="inline-form tight"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
              <input type="text" name="note" placeholder="หมายเหตุ (ไม่อนุมัติต้องระบุ)" aria-label="หมายเหตุ">
              <button class="btn sm primary" type="submit" name="decision" value="approve">อนุมัติ</button>
              <button class="btn sm danger" type="submit" name="decision" value="reject">ไม่อนุมัติ</button>
            </form>
          <?php endif; ?>
          <?php if (($l['status'] === 'pending' && $l['user_id'] === current_user_id()) || ($gm && in_array($l['status'], ['pending', 'approved'], true))): ?>
            <?= post_button('hr.leave_cancel', ['id' => $l['id']], 'ยกเลิก', ['class' => 'sm', 'confirm' => 'ยกเลิกใบลานี้?']) ?>
          <?php endif; ?>
          <?php if ($gm): ?>
            <?= post_button('hr.leave_delete', ['id' => $l['id']], 'ลบ', ['class' => 'sm danger', 'confirm' => 'ลบรายการลาของ ' . $l['name'] . ' (' . $l['type'] . ' ' . d($l['start_date']) . ') ถาวร? กู้คืนไม่ได้ — ถ้าอนุมัติแล้ว วันลาจะคืนโควตา']) ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
