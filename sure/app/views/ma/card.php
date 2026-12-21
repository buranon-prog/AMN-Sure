<?php
/** การ์ดแผน MA ของเครื่อง (2.12) — @var string $dev @var ?array $plan @var array $visits @var array $defaults @var array $people */
$canPlan = ma_can_plan();
$canVisit = ma_can_visit($plan);
$done = 0;
$next = null;
foreach ($visits as $v) {
    if ($v['done_date']) $done++;
    elseif ($next === null) $next = $v;
}
$total = $plan ? (int) $plan['visits'] : 0;
$pct = $total > 0 ? (int) round($done * 100 / $total) : 0;
$openForm = !$plan && $canPlan && ($defaults['to'] ?? null);
?>
<section class="card ma-card" id="ma">
  <div class="card-head">
    <h2><span class="rg-ic"><?= icon('wrench') ?></span>แผน MA</h2>
    <?php if ($plan): ?><span class="badge <?= $done >= $total ? 'green' : 'blue' ?>">เข้าแล้ว <?= $done ?>/<?= $total ?> ครั้ง</span><?php endif; ?>
  </div>

  <?php if ($plan): ?>
    <div class="ma-sum">
      <div><span>สัญญา MA</span><b><?= e(d($plan['ma_from'])) ?> – <?= e(d($plan['ma_to'])) ?></b></div>
      <div><span>ผู้รับผิดชอบ</span><b><?= $plan['owner_name'] ? e($plan['owner_name']) : ($plan['members'] ? '<span class="muted">—</span>' : '<span class="muted">ยังไม่กำหนด (แจ้ง GM)</span>') ?></b>
        <?php if ($plan['members']): ?><small class="ma-co">ร่วม: <?= e(implode(', ', $plan['members'])) ?></small><?php endif; ?></div>
      <div><span>นัดถัดไป</span><b><?php if ($next): $left = days_between(today(), $next['plan_date']); ?><?= e(d($next['plan_date'])) ?> <small class="<?= $left < 0 ? 'text-red' : ($left <= MA_REMIND_DAYS ? 'text-amber' : 'muted') ?>">(<?= $left < 0 ? 'เลย ' . -$left . ' วัน' : ($left === 0 ? 'วันนี้' : 'อีก ' . $left . ' วัน') ?>)</small><?php else: ?><span class="muted">ครบแล้ว</span><?php endif; ?></b></div>
    </div>
    <div class="ma-progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $total ?>" aria-valuenow="<?= $done ?>"><span style="width: <?= $pct ?>%"></span></div>
    <?php if ($plan['note']): ?><p class="small muted"><?= e($plan['note']) ?></p><?php endif; ?>

    <ol class="ma-visits">
      <?php foreach ($visits as $v): [$st, $col] = ma_visit_state($v); $isNext = $next && (int) $next['id'] === (int) $v['id']; ?>
        <li class="ma-v <?= e($col) ?><?= $isNext ? ' next' : '' ?><?= $v['done_date'] ? ' done' : '' ?>">
          <span class="ma-seq"><?= $v['done_date'] ? icon('check') : (int) $v['seq'] ?></span>
          <div class="ma-body">
            <div class="ma-line">
              <b class="ma-date"><?= e(d($v['done_date'] ?: $v['plan_date'])) ?></b>
              <span class="badge <?= e($col) ?>"><?= e($st) ?></span>
              <?php if ((int) $v['moved'] > 0): ?><span class="badge purple" title="เลื่อนวันแล้ว">เลื่อน <?= (int) $v['moved'] ?> ครั้ง</span><?php endif; ?>
            </div>
            <div class="ma-meta small muted">ครั้งที่ <?= (int) $v['seq'] ?>/<?= $total ?><?= $v['est_date'] && $v['est_date'] !== ($v['done_date'] ?: $v['plan_date']) ? ' · ประมาณการเดิม ' . e(d($v['est_date'])) : '' ?><?= $v['done_date'] && $v['done_date'] !== $v['plan_date'] ? ' · นัดไว้ ' . e(d($v['plan_date'])) : '' ?></div>
            <?php if ($v['note']): ?><div class="ma-note small"><?= e($v['note']) ?></div><?php endif; ?>
            <?php if ($canVisit && !$v['done_date']): $vid = (int) $v['id']; ?>
              <div class="ma-acts">
                <details class="ma-move">
                  <summary class="btn sm"><?= icon('calendar') ?> ยืนยัน / เลื่อนวัน</summary>
                  <form method="post" action="<?= e(url('ma.move')) ?>" class="ma-form"><?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $vid ?>">
                    <div class="field"><label for="mv_date_<?= $vid ?>">วันนัด MA (คุยกับลูกค้าแล้ว)</label><input type="date" id="mv_date_<?= $vid ?>" name="plan_date" value="<?= e($v['plan_date']) ?>" required></div>
                    <div class="field check"><label for="mv_ok_<?= $vid ?>"><input type="checkbox" id="mv_ok_<?= $vid ?>" name="confirmed" value="1"<?= (int) $v['confirmed'] === 1 ? ' checked' : '' ?>> ยืนยันกับลูกค้าแล้ว</label><div class="hint">เลื่อนไปวันอื่นได้เมื่อยืนยันวันใหม่กับลูกค้าแล้ว</div></div>
                    <div class="field"><label for="mv_note_<?= $vid ?>">หมายเหตุ</label><input type="text" id="mv_note_<?= $vid ?>" name="note" maxlength="255" value="<?= e($v['note']) ?>" placeholder="เช่น ลูกค้าขอเลื่อนเพราะ…"></div>
                    <button class="btn primary sm" type="submit">บันทึกวันนัด</button>
                  </form>
                </details>
                <form method="post" action="<?= e(url('ma.done')) ?>" class="inline" data-confirm="บันทึกว่าเข้า MA ครั้งที่ <?= (int) $v['seq'] ?> วันนี้แล้ว?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $vid ?>"><button class="btn sm success" type="submit"><?= icon('check') ?> เข้า MA แล้ว</button></form>
              </div>
            <?php elseif ($canVisit && $v['done_date']): ?>
              <div class="ma-acts"><?= post_button('ma.undo', ['id' => $v['id']], 'ยกเลิก "เข้าแล้ว"', ['class' => 'sm link', 'confirm' => 'ยกเลิกการบันทึกว่าเข้า MA ครั้งที่ ' . $v['seq'] . '?']) ?></div>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ol>
  <?php elseif (!$canPlan): ?>
    <p class="muted mb-0">ยังไม่มีแผน MA<?= $devRow['maend'] ?? null ? ' — MA ถึง ' . e(d($devRow['maend'])) : '' ?></p>
  <?php else: ?>
    <p class="muted">ยังไม่มีแผน MA — ใส่จำนวนครั้ง ระบบจะประมาณวันเข้า MA แต่ละครั้งให้ และแจ้งเตือนผู้รับผิดชอบล่วงหน้า <?= MA_REMIND_DAYS ?> วัน</p>
  <?php endif; ?>

  <?php if ($canPlan): ?>
    <details class="ma-plan"<?= $openForm ? ' open' : '' ?>>
      <summary class="btn sm<?= $plan ? '' : ' primary' ?>"><?= icon($plan ? 'edit' : 'plus') ?> <?= $plan ? 'แก้แผน MA' : 'วางแผน MA' ?></summary>
      <form method="post" action="<?= e(url('ma.plan')) ?>" class="ma-form"><?= csrf_field() ?>
        <input type="hidden" name="dev" value="<?= e($dev) ?>">
        <div class="form-grid">
          <div class="field"><label for="ma_from">เริ่มสัญญา MA <span class="req">*</span></label><input type="date" id="ma_from" name="ma_from" value="<?= e(old('ma_from', $plan['ma_from'] ?? $defaults['from'] ?? '')) ?>" required><div class="hint">ค่าเริ่มต้น: วันต่อสัญญา MA ล่าสุด / วันส่งมอบ</div></div>
          <div class="field"><label for="ma_to">MA ถึงวันที่ <span class="req">*</span></label><input type="date" id="ma_to" name="ma_to" value="<?= e(old('ma_to', $plan['ma_to'] ?? $defaults['to'] ?? '')) ?>" required></div>
          <div class="field"><label for="ma_visits">MA ทั้งหมด (ครั้ง) <span class="req">*</span></label><input type="number" id="ma_visits" name="visits" min="1" max="<?= MA_MAX_VISITS ?>" inputmode="numeric" value="<?= e(old('visits', $plan['visits'] ?? '')) ?>" placeholder="เช่น 4" required><div class="hint">ระบบประมาณวันให้ เว้นระยะเท่า ๆ กัน</div></div>
          <?php if (is_gm()): /* 2.15: ผู้รับผิดชอบ GM เลือกคนเดียว — จากผู้ดูแลนัด MA (ตั้งค่า SURE) */ ?>
          <?= f_select('owner_id', 'ผู้รับผิดชอบหลัก (ได้แจ้งเตือน)', $people, $plan['owner_id'] ?? null, ['blank' => '— ไม่ระบุ —', 'search' => true]) ?>
          <?php $chosen = $plan['members'] ?? []; $ordered = array_intersect_key($people, $chosen) + $people; /* คนที่เลือกไว้ขึ้นก่อน */ ?>
          <div class="field full">
            <fieldset class="check-list ma-members"><legend>ผู้รับผิดชอบร่วม <span class="muted small">(เลือกได้หลายคน เช่น Sales Co)</span></legend>
              <?php foreach ($ordered as $pid => $pname): ?><label><input type="checkbox" name="members[]" value="<?= e($pid) ?>"<?= isset($chosen[$pid]) ? ' checked' : '' ?>> <?= e($pname) ?></label><?php endforeach; ?>
            </fieldset>
            <div class="hint">เลือกจากผู้ดูแลนัด MA ใน <a href="<?= e(url('settings.sure')) ?>#role-ma">ตั้งค่า SURE</a> · ได้แจ้งเตือนเหมือนผู้รับผิดชอบหลัก · ยืนยัน / เลื่อนวัน / บันทึกเข้า MA ได้</div>
          </div>
          <?php else: ?>
          <div class="field"><label>ผู้รับผิดชอบ</label><div class="static muted"><?= $plan && ($plan['owner_name'] || $plan['members']) ? e(implode(', ', array_filter(array_merge([$plan['owner_name']], array_values($plan['members']))))) : 'ยังไม่มี' ?> — GM เป็นผู้เลือก</div></div>
          <?php endif; ?>
          <?= f_input('note', 'หมายเหตุ', $plan['note'] ?? null, ['class' => 'full', 'attrs' => ['maxlength' => '255']]) ?>
        </div>
        <?php if ($plan): ?><p class="hint">แก้แผนแล้ว ครั้งที่เข้าแล้ว / ยืนยันวันกับลูกค้าแล้ว คงวันเดิม · ครั้งอื่นประมาณวันใหม่</p><?php endif; ?>
        <div class="form-actions"><button class="btn primary" type="submit"><?= $plan ? 'บันทึกแผน' : 'สร้างแผน MA' ?></button></div>
      </form>
      <?php if ($plan): ?>
        <?= post_button('ma.delete', ['dev' => $dev], 'ลบแผน MA', ['class' => 'sm danger link', 'confirm' => 'ลบแผน MA ของ ' . $dev . ' ทั้งหมด (รวมประวัติการเข้า)?']) ?>
      <?php endif; ?>
    </details>
  <?php endif; ?>
</section>
