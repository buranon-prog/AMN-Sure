<div class="page-head"><div><h1>ลายเซ็นของฉัน</h1><div class="sub">ใช้เซ็นอนุมัติ Cost sheet · ระบบเก็บสำเนาลายเซ็นไว้กับเอกสารทุกครั้งที่อนุมัติ</div></div></div>
<div class="card narrow-left">
  <?php if ($sig): ?><p class="muted">ลายเซ็นปัจจุบัน</p><img class="cs-sign" src="<?= e($sig) ?>" alt="ลายเซ็นปัจจุบัน"><hr><?php endif; ?>
  <form method="post" action="<?= e(url('cost.signature')) ?>" data-signature-form><?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= (int) $back ?>">
    <input type="hidden" name="signature" value="">
    <p class="muted">วาดลายเซ็นในกรอบด้านล่าง (ใช้นิ้วบนมือถือ หรือเมาส์บนคอมพิวเตอร์)</p>
    <canvas class="sigpad" width="600" height="220" aria-label="กรอบวาดลายเซ็น"></canvas>
    <div class="form-actions"><button class="btn primary" type="submit">บันทึกลายเซ็น</button><button class="btn" type="button" data-sig-clear>ล้าง</button>
      <?php if ($back): ?><a class="btn" href="<?= e(url('cost.edit', ['id' => $back])) ?>">กลับไปที่ Cost sheet</a><?php endif; ?></div>
  </form>
</div>
