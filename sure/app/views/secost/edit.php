<?php
/** @var array $i @var array $items @var bool $edit — หน้านี้ไม่มีราคาเลย (Service Engineer ไม่เห็นราคา) */
$id = (int) $i['id'];
$dev = trim(($i['brand'] ?? '') . ' ' . ($i['model'] ?? ''));
$ro = $edit ? '' : ' readonly tabindex="-1" class="ro"';
?>
<div class="crumbs"><a href="<?= e(url('secost')) ?>">Cost sheet (Service Engineer)</a> › <?= e($i['code']) ?></div>
<div class="page-head">
  <div><h1>รายการสำหรับ Cost sheet</h1>
    <div class="sub"><span class="ref"><?= e($i['code']) ?></span> <?= insp_status_badge($i['status']) ?> <?= e($i['clinic']) ?></div></div>
  <div class="actions">
    <?php if (can_edit_inspect()): ?><a class="btn" href="<?= e(url('inspect.view', ['id' => $id])) ?>">ข้อมูลงาน Inspect</a><?php endif; ?>
    <?php if ($i['drive_link']): ?><a class="btn" href="<?= e($i['drive_link']) ?>" target="_blank" rel="noopener noreferrer">ลิงก์ Inspect หน้างาน ↗</a><?php endif; ?>
    <?php if (can_cost() && !$edit): ?><a class="btn primary" href="<?= e(url('cost.edit', ['id' => $id])) ?>">เปิด Cost sheet (ใส่ราคา)</a><?php endif; ?>
  </div>
</div>

<section class="card">
  <dl class="kv se-kv">
    <dt>เครื่อง</dt><dd><?= e($i['device_name'] ?: '—') ?><?= $dev !== '' ? ' · ' . e($dev) : '' ?></dd>
    <dt>Serial / AMN</dt><dd><?= e($i['serial'] ?: '—') ?><?= $i['amn_no'] ? ' · AMN ' . e($i['amn_no']) : '' ?></dd>
    <dt>ผลตรวจหน้างาน</dt><dd><?= $i['onsite_condition'] ? nl2br(e($i['onsite_condition'])) : '<span class="muted">—</span>' ?></dd>
    <dt>ประวัติการซ่อม</dt><dd><?= $i['onsite_history'] ? nl2br(e($i['onsite_history'])) : '<span class="muted">—</span>' ?></dd>
  </dl>
</section>

<?php if ($edit): ?>
  <div class="flash info">กรอกรายการอุปกรณ์ / อะไหล่ / งานปรับสภาพ และข้อมูลเบื้องต้น <b>ไม่ต้องใส่ราคา</b> — กด <b>บันทึก (ยังไม่ส่ง)</b> เพื่อกรอกต่อทีหลัง · เสร็จแล้วกด <b>บันทึกและส่งให้ Manager</b> (ส่งแล้วแก้ไม่ได้)</div>
<?php else: ?>
  <div class="flash success"><b>ส่งรายการแล้ว</b> <?= e(dt($i['se_submitted_at'])) ?><?= $seByName ? ' โดย ' . e($seByName) : '' ?> — Manager ใส่ราคาและทำ Cost sheet ต่อ · หน้านี้ดูได้อย่างเดียว</div>
<?php endif; ?>

<form method="post" action="<?= e(url('secost.save')) ?>" class="costsheet se-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <?php foreach (cost_sections() as $sec => $def): $lines = $items[$sec]; $count = count($lines) + ($edit ? 1 : 0); ?>
  <section class="card">
    <div class="card-head"><h2><?= e(preg_replace('/^\d+\)\s*/', '', $def['title'])) ?></h2><?php if ($edit): ?><button type="button" class="btn sm" data-add-row="se_<?= e($sec) ?>">+ เพิ่มแถว</button><?php endif; ?></div>
    <?php if ($edit): ?><p class="hint">แถวที่ไม่มีชื่อรายการจะไม่ถูกบันทึก</p><?php endif; ?>
    <?php if (!$edit && !$lines): ?><p class="muted pad">ไม่มีรายการ</p><?php else: ?>
    <div class="table-wrap"><table class="table cs items">
      <thead><tr><th>ลำดับ</th><th><?= e($def['name']) ?></th><th><?= e($def['spec']) ?></th><?php if ($def['qty']): ?><th class="num">จำนวน</th><?php endif; ?><?php if ($def['contractor']): ?><th>ผู้รับผิดชอบ/ผู้รับจ้าง</th><?php endif; ?><th><?= e($def['flag']) ?></th></tr></thead>
      <tbody id="se_<?= e($sec) ?>">
      <?php for ($n = 0; $n < $count; $n++): $it = $lines[$n] ?? null; $p = 'items[' . $sec . '][' . $n . ']'; ?>
        <tr data-row>
          <td class="num seq"><?= $n + 1 ?></td>
          <td data-label="<?= e($def['name']) ?>" class="se-name"><input type="text" name="<?= e($p) ?>[name]" value="<?= e($it['name'] ?? '') ?>" maxlength="255"<?= $ro ?>></td>
          <td data-label="<?= e($def['spec']) ?>" class="se-spec"><input type="text" name="<?= e($p) ?>[spec]" value="<?= e($it['spec'] ?? '') ?>" maxlength="255"<?= $ro ?>></td>
          <?php if ($def['qty']): ?><td class="num" data-label="จำนวน"><input type="text" inputmode="decimal" class="qty<?= $edit ? '' : ' ro' ?>" name="<?= e($p) ?>[qty]" value="<?= e(isset($it['qty']) && $it['qty'] !== null ? rtrim(rtrim($it['qty'], '0'), '.') : '') ?>"<?= $edit ? '' : ' readonly tabindex="-1"' ?>></td><?php endif; ?>
          <?php if ($def['contractor']): ?><td data-label="ผู้รับผิดชอบ/ผู้รับจ้าง"><input type="text" name="<?= e($p) ?>[contractor]" value="<?= e($it['contractor'] ?? '') ?>" maxlength="190"<?= $ro ?>></td><?php endif; ?>
          <td data-label="<?= e($def['flag']) ?>"><div class="radio-row tight"><?php foreach ($def['flags'] as $fl): ?><label><input type="radio" name="<?= e($p) ?>[flag]" value="<?= e($fl) ?>"<?= ($it['flag'] ?? null) === $fl ? ' checked' : '' ?><?= $edit ? '' : ' disabled' ?>> <?= e($fl) ?></label><?php endforeach; ?></div></td>
        </tr>
      <?php endfor; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>

  <section class="card">
    <h2>ข้อมูลเบื้องต้น</h2>
    <?php if ($edit): ?>
      <?= f_textarea('se_note', 'ข้อมูลเบื้องต้นสำหรับ Manager', $i['se_note'] ?? null, ['hint' => 'เช่น อาการที่พบ ระยะเวลาซ่อมโดยประมาณ แหล่งอะไหล่ ข้อควรระวัง', 'rows' => 4]) ?>
    <?php else: ?>
      <div><?= s($i['se_note'] ?? null) !== null ? nl2br(e($i['se_note'])) : '<span class="muted">—</span>' ?></div>
    <?php endif; ?>
  </section>

  <?php if ($edit): ?>
  <div class="form-actions sticky-actions">
    <button class="btn" type="submit">บันทึก (ยังไม่ส่ง)</button>
    <button class="btn primary" type="submit" name="submit" value="1" data-confirm-click="ส่งรายการให้ Manager ใส่ราคา? ส่งแล้วแก้ไม่ได้">บันทึกและส่งให้ Manager</button>
  </div>
  <?php endif; ?>
</form>
