<?php /** หน้าแผน MA ของเครื่อง สำหรับผู้รับผิดชอบที่ไม่มีสิทธิ์ดูข้อมูล SURE (2.12) */ ?>
<div class="crumbs"><a href="<?= e(url('ma')) ?>">นัด MA</a> › <?= e($dev) ?></div>
<section class="rec-hero">
  <div class="rh-top">
    <span class="rh-ic"><?= icon('device') ?></span>
    <div class="rh-text">
      <div class="rh-kicker">เครื่อง <span class="ref"><?= e($dev) ?></span></div>
      <h1><?= e(trim(($devRow['brand'] ?? '') . ' ' . ($devRow['model'] ?? '')) ?: $dev) ?></h1>
      <div class="rh-sub"><?= e(implode(' · ', array_filter([$devRow['buyername'] ?? null, $devRow['serial'] ?? null]))) ?></div>
    </div>
  </div>
</section>
<?= render_to_string('ma/card', ['dev' => $dev, 'devRow' => $devRow, 'plan' => $plan, 'visits' => $visits, 'defaults' => $defaults, 'people' => $people]) ?>
