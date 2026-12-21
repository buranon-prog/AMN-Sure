<?php $formOpen = $showForm; ?>
<div class="page-head">
  <div><h1>ความต้องการลูกค้า</h1><div class="sub">เครื่องที่ลูกค้าอยากได้ ให้บริษัทช่วยหา</div></div>
  <div class="actions">
    <a class="btn" href="<?= e(url('catalog')) ?>"><?= icon('device') ?> แคตตาล็อก</a>
    <?php if ($canManage && !$formOpen): ?><a class="btn primary" href="<?= e(url('demand', ['new' => 1])) ?>#demandform">+ เพิ่มความต้องการ</a><?php endif; ?>
  </div>
</div>

<?php if ($formOpen): ?>
<section class="card highlight" id="demandform">
  <h2><?= $edit ? 'แก้ไขความต้องการ' : 'เพิ่มความต้องการลูกค้า' ?></h2>
  <form method="post" action="<?= e(url('demand.save')) ?>" data-confirm="<?= $edit ? 'บันทึกการแก้ไข?' : 'ยืนยันบันทึก? หลังบันทึกทุกคนจะเห็นรายการนี้' ?>"><?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <?= f_input('sales_name', 'Sales ที่รับผิดชอบ', $edit['sales_name'] ?? null, ['required' => true, 'hint' => 'Sales ของ AMN — พิมพ์ชื่อ', 'attrs' => ['maxlength' => '120']]) ?>
      <?= f_input('clinic', 'คลินิก / โรงพยาบาลที่สนใจ', $edit['clinic'] ?? null, ['required' => true, 'attrs' => ['maxlength' => '190']]) ?>
      <?= f_input('device', 'เครื่องที่สนใจ', $edit['device'] ?? null, ['required' => true, 'hint' => 'ชื่อเครื่อง / ยี่ห้อ / รุ่น', 'attrs' => ['maxlength' => '190']]) ?>
      <?= f_input('budget', 'งบประมาณ (บาท)', isset($edit['budget']) ? money($edit['budget']) : null, ['attrs' => ['inputmode' => 'decimal', 'placeholder' => 'เช่น 1,500,000']]) ?>
      <?= f_textarea('conditions', 'เงื่อนไขเพิ่มเติม', $edit['conditions'] ?? null, ['class' => 'full', 'hint' => 'เช่น ปีผลิต สภาพ อุปกรณ์ที่ต้องมี กำหนดเวลา การรับประกัน']) ?>
    </div>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? 'บันทึกการแก้ไข' : 'ยืนยันบันทึก' ?></button>
      <a class="btn" href="<?= e(url('demand')) ?>">ยกเลิก</a>
    </div>
  </form>
</section>
<?php endif; ?>

<form class="filters card" method="get" action="">
  <input type="hidden" name="r" value="demand">
  <div class="field field-search"><label for="q">ค้นหา</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="เครื่อง คลินิก Sales เงื่อนไข"></div>
  <div class="field field-submit"><button class="btn" type="submit">ค้นหา</button><?php if ($q !== ''): ?> <a class="btn link" href="<?= e(url('demand')) ?>">ล้าง</a><?php endif; ?></div>
</form>

<?php if (!$rows): ?>
  <div class="card"><div class="empty-state"><?= $q !== '' ? 'ไม่พบรายการที่ค้นหา' : 'ยังไม่มีความต้องการลูกค้า' ?></div></div>
<?php else: ?>
  <p class="muted small"><?= count($rows) ?> รายการ</p>
  <div class="demand-list">
  <?php foreach ($rows as $r): ?>
    <article class="demand-card">
      <div class="dm-head">
        <div class="dc-icon" aria-hidden="true"><?= icon('search') ?></div>
        <div class="dm-title">
          <h3><?= e($r['device']) ?></h3>
          <div class="dm-clinic"><?= icon('building') ?> <?= e($r['clinic']) ?></div>
        </div>
        <div class="dm-budget"><?php if ($r['budget'] !== null): ?><b><?= e(money($r['budget'])) ?></b><span>บาท (งบประมาณ)</span><?php else: ?><span class="badge gray">ไม่ระบุงบ</span><?php endif; ?></div>
      </div>
      <?php if ($r['conditions']): ?><div class="dm-cond"><?= nl2br(e($r['conditions'])) ?></div><?php endif; ?>
      <div class="dm-foot">
        <span>Sales <b><?= e($r['sales_name']) ?></b></span>
        <span class="muted">บันทึกโดย <?= e($r['created_name'] ?? '—') ?> <?= e(dt($r['created_at'])) ?><?= $r['updated_at'] !== $r['created_at'] && $r['updated_name'] ? ' · แก้ไขโดย ' . e($r['updated_name']) : '' ?></span>
        <a class="btn sm link" href="<?= e(url('catalog', ['q' => mb_substr($r['device'], 0, 60)])) ?>">ค้นในแคตตาล็อก</a>
        <?php if ($canManage): ?>
          <a class="btn sm" href="<?= e(url('demand', ['id' => $r['id']])) ?>#demandform">แก้</a>
          <?= post_button('demand.delete', ['id' => $r['id']], 'ลบ', ['class' => 'sm danger', 'confirm' => 'ลบความต้องการ ' . $r['device'] . ' (' . $r['clinic'] . ')?']) ?>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if (!$canManage): ?>
  <p class="muted small">เพิ่ม / แก้ / ลบได้เฉพาะผู้บันทึกที่ GM แต่งตั้ง<?= $admins ? ' (' . e(implode(', ', $admins)) . ')' : '' ?> และ GM</p>
<?php endif; ?>
