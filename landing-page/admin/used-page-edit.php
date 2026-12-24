<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/used-text.php';

requireLogin();

function utMaxLength(array $field): int {
    return $field['max'] ?? (empty($field['long']) ? 120 : 500);
}

$sections = ueTextSections();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    foreach ($sections as $section) {
        foreach ($section['fields'] as $key => $field) {
            if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
                continue;
            }
            $value = trim(str_replace("\r\n", "\n", $_POST[$key]));
            $value = mb_substr($value, 0, utMaxLength($field));
            // เหมือนข้อความตั้งต้นหรือเว้นว่าง = เก็บค่าว่าง หน้าเว็บจะใช้ข้อความตั้งต้นเอง
            saveContent($key, $value === ueTextDefault($key) ? '' : $value);
        }
    }

    header('Location: used-page-edit.php?saved=1');
    exit;
}

$pageTitle = 'แก้คำในหน้ามือสอง';
require __DIR__ . '/_layout_head.php';
?>
<style>
  .ut-note{font-size:13.5px;color:var(--text-light);margin:2px 0 18px;}
  .ut-hint{font-size:13px;color:var(--text-light);margin-top:6px;}
  .ut-reset{
    margin-top:6px;padding:4px 0;border:0;background:none;font:inherit;font-size:13px;color:var(--green);
    text-decoration:underline;text-underline-offset:3px;cursor:pointer;
  }
  .form-field textarea.ut-long{min-height:76px;}
  .ut-savebar{position:sticky;bottom:0;padding:14px 0;background:var(--green-mist);border-top:1px solid var(--green-soft);}
  .ut-save{font-family:inherit;}
  .ut-intro a{color:var(--green);text-decoration:underline;text-underline-offset:3px;}
  .ut-jump{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px;list-style:none;}
  .ut-intro .ut-jump a{display:block;padding:7px 14px;border:1px solid var(--green-soft);border-radius:999px;font-size:13px;text-decoration:none;color:var(--green-dark);}
  .ut-intro .ut-jump a:hover{background:var(--green-mist);}
  .card{scroll-margin-top:20px;}
  [hidden]{display:none !important;}
</style>

<div class="topbar">
  <h1>แก้คำในหน้ามือสอง</h1>
  <nav>
    <a href="index.php">&larr; จัดการสินค้า</a>
    <a href="../used-equipment.php" target="_blank">ดูหน้าเว็บจริง &rarr;</a>
    <a href="logout.php">ออกจากระบบ</a>
  </nav>
</div>

<?php if (!empty($_GET['saved'])): ?>
  <div class="alert alert-success">บันทึกข้อความเรียบร้อยแล้ว เปิดหน้าเว็บจริงเพื่อดูผลได้เลย</div>
<?php endif; ?>

<div class="card ut-intro">
  <p style="font-size:14px;">แก้ข้อความแล้วกดปุ่มบันทึกด้านล่าง ถ้าเว้นช่องว่างไว้ หน้าเว็บจะกลับไปใช้ข้อความเดิม</p>
  <p style="font-size:14px;margin-top:8px;">ชื่อเครื่อง ยี่ห้อ สภาพ และรายละเอียดของแต่ละเครื่อง แก้ที่ <a href="index.php">จัดการสินค้า</a></p>
  <ul class="ut-jump">
    <?php $n = 0; foreach ($sections as $title => $section): $n++; ?>
      <li><a href="#part<?= $n ?>"><?= h($title) ?></a></li>
    <?php endforeach; ?>
  </ul>
</div>

<form method="post">
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">

  <?php $n = 0; foreach ($sections as $title => $section): $n++; ?>
    <div class="card" id="part<?= $n ?>">
      <h3 style="color:var(--green-dark);"><?= h($title) ?></h3>
      <p class="ut-note"><?= h($section['note']) ?></p>
      <?php foreach ($section['fields'] as $key => $field): ?>
        <?php $value = ueText($key); $default = ueTextDefault($key); ?>
        <div class="form-field">
          <label for="<?= h($key) ?>"><?= h($field['label']) ?></label>
          <?php if (!empty($field['long'])): ?>
            <textarea class="ut-long" id="<?= h($key) ?>" name="<?= h($key) ?>" maxlength="<?= utMaxLength($field) ?>" data-default="<?= h($default) ?>"><?= h($value) ?></textarea>
          <?php else: ?>
            <input type="<?= h($field['type'] ?? 'text') ?>" id="<?= h($key) ?>" name="<?= h($key) ?>" maxlength="<?= utMaxLength($field) ?>" value="<?= h($value) ?>" data-default="<?= h($default) ?>">
          <?php endif; ?>
          <?php if (!empty($field['hint'])): ?><p class="ut-hint"><?= h($field['hint']) ?></p><?php endif; ?>
          <button type="button" class="ut-reset" data-for="<?= h($key) ?>" hidden>ใช้ข้อความเดิม: <?= h($default) ?></button>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>

  <div class="ut-savebar"><button type="submit" class="btn btn-primary ut-save">บันทึกข้อความทั้งหมด</button></div>
</form>

<script>
  document.querySelectorAll('.ut-reset').forEach(function (button) {
    var input = document.getElementById(button.getAttribute('data-for'));
    function refresh() { button.hidden = input.value.trim() === input.getAttribute('data-default'); }
    input.addEventListener('input', refresh);
    button.addEventListener('click', function () {
      input.value = input.getAttribute('data-default');
      refresh();
      input.focus();
    });
    refresh();
  });
</script>

<?php require __DIR__ . '/_layout_foot.php'; ?>
