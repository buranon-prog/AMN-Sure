<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/content.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = getDb()->prepare(
    "SELECT id, name, brand, model, condition_text, description, status
     FROM products WHERE id = ? AND status != 'hidden'"
);
$stmt->execute([$id]);
$product = $stmt->fetch();

$images = [];
$others = [];
if ($product) {
    $imgStmt = getDb()->prepare('SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
    $imgStmt->execute([$id]);
    $images = array_column($imgStmt->fetchAll(), 'image_path');

    // เครื่องอื่นที่พร้อมขาย ยี่ห้อเดียวกันขึ้นก่อน
    $otherStmt = getDb()->prepare(
        "SELECT p.id, p.name, p.brand, p.model, p.condition_text,
                (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS cover_image
         FROM products p
         WHERE p.status = 'available' AND p.id != ?
         ORDER BY CASE WHEN p.brand <> '' AND p.brand = ? THEN 0 ELSE 1 END, p.created_at DESC
         LIMIT 3"
    );
    $otherStmt->execute([$id, (string) $product['brand']]);
    $others = $otherStmt->fetchAll();
}

/** ข้อความจากระบบแก้ไขหน้าแรก (หลังบ้าน) ถ้าไม่มีให้ใช้ข้อความสำรอง */
function ueText(string $key, string $fallback): string {
    try {
        $value = trim(cf($key, 'th'));
    } catch (PDOException $e) {
        $value = '';
    }
    return $value !== '' ? $value : $fallback;
}

/** รูปเครื่องแบบไม่ตัดขอบ: รูปเต็มอยู่ด้านหน้า พื้นหลังเติมด้วยรูปเดียวกันแบบเบลอ */
function uePhoto(string $path, string $alt, bool $lazy = true): string {
    $src = h($path);
    $load = $lazy ? ' loading="lazy"' : '';
    $html = '<span class="ue-photo' . ($src === '' ? ' is-empty' : '') . '">';
    if ($src !== '') {
        $html .= '<img class="ue-photo-fill" src="' . $src . '" alt="" aria-hidden="true" decoding="async"' . $load . '>';
        $html .= '<img class="ue-photo-main" src="' . $src . '" alt="' . h($alt) . '" decoding="async"' . $load
               . ' onload="window.uePlain&&uePlain(this)" onerror="this.parentNode.classList.add(\'is-empty\')">';
    }
    return $html . '<img class="ue-photo-logo" src="logo.png" alt=""' . $load . '></span>';
}

function ueMaker(array $p): string {
    return trim(trim($p['brand'] ?? '') . ' ' . trim($p['model'] ?? ''));
}

/** ข้อความที่จะบันทึกในช่อง "สินค้าที่สนใจ" (inquiry.php จำกัด 255 ตัวอักษร) */
function ueAsk(array $p): string {
    return mb_substr(trim($p['name'] . ' ' . ueMaker($p)), 0, 255);
}

/** แอดมินมักพิมพ์ "สภาพดี 90%" อยู่แล้ว จึงเติมคำว่า "สภาพ:" เฉพาะเมื่อยังไม่มี */
function ueCondition(array $p): string {
    $text = trim($p['condition_text'] ?? '');
    return ($text === '' || mb_strpos($text, 'สภาพ') === 0) ? $text : 'สภาพ: ' . $text;
}

$phone = ueText('contact_phone', '081-235-4316');
$phoneHref = 'tel:' . preg_replace('/\D/', '', $phone);
$email = ueText('contact_email', 'sure@amnsure.co.th');
$hasLineQr = is_file(__DIR__ . '/line-qr.png');

if ($product) {
    $isSold = $product['status'] === 'sold';
    $cover = $images[0] ?? '';
    $imageCount = count($images);
    $description = trim($product['description'] ?? '');
    $specs = array_filter([
        'ยี่ห้อ' => trim($product['brand'] ?? ''),
        'รุ่น' => trim($product['model'] ?? ''),
        'สภาพเครื่อง' => trim($product['condition_text'] ?? ''),
    ], 'strlen');
    // site-header.php เป็นคน escape ให้แล้ว
    $pageTitle = $product['name'] . ' | AMN SURE';
    $pageDescription = mb_substr(preg_replace('/\s+/u', ' ', $description !== '' ? $description : ueAsk($product)), 0, 150);
} else {
    http_response_code(404);
    $pageTitle = 'ไม่พบสินค้า | AMN SURE';
}
require __DIR__ . '/includes/site-header.php';
?>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  /* ชุดหน้าตาเดียวกับ used-equipment.php */
  :root{--green-deep:#0E271E;--ue-ease:cubic-bezier(.16,.8,.24,1);}
  body{font-family:'IBM Plex Sans Thai','Prompt',sans-serif;}
  [hidden]{display:none !important;}
  .nav-wrap{max-width:1320px;}
  main + footer{margin-top:0;}
  main + footer .container{max-width:1320px;}
  .ue-wrap{width:100%;max-width:1320px;margin:0 auto;padding-left:32px;padding-right:32px;}
  .ue-h2{font-size:clamp(25px,2.4vw,34px);line-height:1.45;font-weight:600;color:var(--green-dark);}
  .ue-nb{white-space:nowrap;}
  .ue-btn{
    display:inline-flex;align-items:center;justify-content:center;gap:10px;min-height:48px;padding:10px 26px;
    border-radius:999px;border:1px solid transparent;font:inherit;font-size:16px;font-weight:600;line-height:1.5;
    cursor:pointer;transition:background-color .2s,border-color .2s,color .2s;
  }
  .ue-btn-dark{background:var(--green-dark);color:var(--white);}
  .ue-btn-dark:hover{background:var(--green);}
  .ue-btn-light{background:var(--white);color:var(--green-dark);}
  .ue-btn-light:hover{background:var(--green-soft);}
  .ue-btn-ghost{border-color:rgba(255,255,255,.42);color:var(--white);}
  .ue-btn-ghost:hover{background:rgba(255,255,255,.12);border-color:var(--white);}
  .ue-btn-line{border-color:#9DBCAB;color:var(--green-dark);background:transparent;}
  .ue-btn-line:hover{border-color:var(--green);background:var(--white);}
  .ue-btn:disabled{opacity:.6;cursor:default;}
  .ue-page a:focus-visible,.ue-page button:focus-visible,
  .ue-dialog a:focus-visible,.ue-dialog button:focus-visible,.ue-dialog summary:focus-visible,
  .ue-zoom button:focus-visible{outline:3px solid var(--green-mid);outline-offset:3px;}

  /* ---- รูปเครื่อง ---- */
  .ue-photo{position:relative;display:block;overflow:hidden;background:var(--white);}
  .ue-photo img{position:absolute;inset:0;width:100%;height:100%;}
  .ue-photo-fill{object-fit:cover;filter:blur(26px);transform:scale(1.25);}
  .ue-photo-main{object-fit:contain;}
  .ue-photo.is-plain .ue-photo-fill{display:none;}
  .ue-photo .ue-photo-logo{display:none;}
  .ue-photo.is-empty{background:var(--green-mist);}
  .ue-photo.is-empty .ue-photo-fill,.ue-photo.is-empty .ue-photo-main{display:none;}
  .ue-photo.is-empty .ue-photo-logo{display:block;inset:0;margin:auto;width:46%;height:auto;max-width:220px;opacity:.55;}

  /* ---- เวทีโชว์รูม ---- */
  .ue-stage{
    background:
      radial-gradient(60% 85% at 30% 45%,#2F6B52 0%,rgba(47,107,82,0) 70%),
      linear-gradient(180deg,var(--green-dark) 0%,var(--green-deep) 100%);
    color:var(--white);overflow:hidden;padding:26px 0 clamp(44px,4.6vw,68px);
  }
  .ue-back{
    display:inline-flex;align-items:center;gap:8px;min-height:44px;font-size:15.5px;font-weight:500;color:#D5E6DC;
  }
  .ue-back svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;}
  .ue-back:hover{color:var(--white);text-decoration:underline;text-underline-offset:5px;}
  .ue-stage-grid{
    display:grid;grid-template-columns:minmax(0,7fr) minmax(0,5fr);gap:0 clamp(36px,5vw,72px);align-items:start;margin-top:12px;
  }
  .ue-window{
    position:relative;display:grid;border-radius:22px;overflow:hidden;background:var(--white);
    height:clamp(320px,min(44vw,62vh),620px);
    box-shadow:0 0 110px -10px rgba(191,220,202,.38),0 50px 70px -40px rgba(0,0,0,.6);
  }
  .ue-window::after{ /* ไฟตู้โชว์ค่อย ๆ สว่างตอนเปิดหน้า */
    content:"";position:absolute;inset:0;background:var(--green-deep);pointer-events:none;opacity:0;animation:ue-light 1.1s var(--ue-ease);
  }
  @keyframes ue-light{0%{opacity:.88;}100%{opacity:0;}}
  .ue-slide{grid-area:1/1;display:grid;min-width:0;min-height:0;opacity:0;visibility:hidden;transition:opacity .35s ease,visibility 0s .35s;}
  .ue-slide.is-active{opacity:1;visibility:visible;transition:opacity .35s ease;}
  .ue-slide .is-plain .ue-photo-main{padding:22px;}
  .ue-slide .ue-photo-fill{filter:blur(52px);transform:scale(1.35);}
  .ue-round{
    width:46px;height:46px;border-radius:50%;border:1px solid rgba(23,59,46,.16);background:var(--white);color:var(--green-dark);
    display:grid;place-items:center;cursor:pointer;transition:background-color .2s,color .2s;
  }
  @media(hover:hover){.ue-round:hover{background:var(--green-dark);color:var(--white);}}
  .ue-round svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;}
  .ue-window-tools{position:absolute;top:16px;right:16px;z-index:2;display:flex;gap:8px;}
  .ue-count{
    position:absolute;left:16px;bottom:16px;z-index:2;padding:4px 14px;border-radius:999px;background:var(--green-dark);color:var(--white);
    font-size:14.5px;font-weight:500;font-variant-numeric:tabular-nums;
  }
  .ue-thumbs{display:grid;grid-template-columns:repeat(8,minmax(0,1fr));gap:12px;margin-top:18px;}
  .ue-thumb{
    display:block;border-radius:12px;overflow:hidden;background:var(--white);opacity:.62;transition:opacity .2s,box-shadow .2s;
  }
  .ue-thumb .ue-photo{aspect-ratio:1;}
  .ue-thumb:hover{opacity:1;}
  .ue-thumb[aria-current="true"]{opacity:1;box-shadow:0 0 0 3px var(--green-deep),0 0 0 6px var(--white);}

  .ue-info,.ue-thumbs{position:relative;z-index:1;} /* อยู่เหนือเงาของตู้โชว์ */
  .ue-info h1{margin:0;color:var(--white);font-weight:600;font-size:clamp(27px,2.9vw,42px);line-height:1.42;overflow-wrap:anywhere;}
  .ue-status{
    display:inline-block;margin-bottom:12px;padding:3px 14px;border-radius:999px;background:#F6DCDC;color:#7E2323;font-size:15px;font-weight:600;
  }
  .ue-specs{margin-top:24px;border-bottom:1px solid rgba(255,255,255,.2);}
  .ue-specs div{display:grid;grid-template-columns:116px minmax(0,1fr);gap:16px;padding:13px 0;border-top:1px solid rgba(255,255,255,.2);}
  .ue-specs dt{color:#BFDCCA;font-size:15.5px;}
  .ue-specs dd{font-size:17px;font-weight:500;overflow-wrap:anywhere;}
  .ue-info-note{color:#D5E6DC;margin-top:22px;font-size:16.5px;}
  .ue-cta{display:flex;flex-wrap:wrap;gap:12px;margin-top:28px;}
  .ue-cta .ue-btn{min-height:54px;font-size:17px;}
  .ue-cta .ue-btn-light{flex:1 1 180px;}
  .ue-cta .ue-btn-ghost{flex:1 1 200px;}
  .ue-mail{
    display:inline-block;margin-top:14px;padding:8px 0;font-size:15.5px;color:#D5E6DC;text-decoration:underline;text-underline-offset:5px;
    text-decoration-color:rgba(191,220,202,.6);
  }
  .ue-mail:hover{color:var(--white);}
  .ue-stage.is-plain{padding:clamp(56px,7vw,100px) 0;min-height:calc(100vh - 220px);}
  .ue-stage.is-plain p{color:#D5E6DC;font-size:17px;margin-top:12px;}

  /* ---- รายละเอียด + ทำไมต้องเรา ---- */
  .ue-about{padding:clamp(52px,6vw,88px) 0;}
  .ue-about-grid{display:grid;grid-template-columns:minmax(0,7fr) minmax(0,5fr);gap:48px clamp(36px,5vw,72px);align-items:start;}
  .ue-desc{white-space:pre-line;margin-top:14px;max-width:44em;font-size:17px;line-height:1.9;color:var(--text);overflow-wrap:anywhere;}
  .ue-why ul{margin-top:18px;}
  .ue-why li{padding:15px 0;border-top:1px solid var(--green-soft);}
  .ue-why li strong{display:block;font-size:17.5px;font-weight:600;color:var(--green-dark);}
  .ue-why li span{display:block;font-size:15.5px;line-height:1.7;color:var(--text);}
  .ue-about-grid.no-desc{grid-template-columns:minmax(0,1fr);}
  .ue-about-grid.no-desc ul{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0 32px;}

  /* ---- เครื่องอื่น ---- */
  .ue-others{background:var(--green-mist);padding:clamp(52px,5.6vw,80px) 0 clamp(60px,6.4vw,92px);}
  .ue-others-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px 24px;}
  .ue-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:28px;margin-top:28px;}
  .ue-card{
    position:relative;display:flex;flex-direction:column;background:var(--white);border-radius:16px;overflow:hidden;
    border:1px solid rgba(23,59,46,.1);transition:border-color .25s,box-shadow .25s;
  }
  .ue-card:hover{border-color:var(--green-mid);box-shadow:0 26px 44px -30px rgba(23,59,46,.55);}
  .ue-card .ue-photo{aspect-ratio:6/5;}
  .ue-card .ue-photo-main{transition:transform .5s var(--ue-ease);}
  .ue-card .is-plain .ue-photo-main{padding:14px;}
  .ue-card:hover .ue-photo-main{transform:scale(1.04);}
  .ue-card-body{display:flex;flex-direction:column;flex:1;padding:20px 22px 22px;border-top:1px solid rgba(23,59,46,.08);}
  .ue-card h3{font-size:19px;line-height:1.55;overflow-wrap:anywhere;}
  .ue-card h3 a::after{content:"";position:absolute;inset:0;}
  .ue-card h3 a:focus-visible{outline:none;}
  .ue-card h3 a:focus-visible::after{outline:3px solid var(--green-mid);outline-offset:-3px;border-radius:16px;}
  .ue-card-maker{font-size:15.5px;color:var(--text);margin-top:2px;}
  .ue-card-cond{font-size:15px;color:#2F6349;margin-top:2px;}
  .ue-card-actions{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-top:auto;padding-top:20px;}
  .ue-card-actions .ue-btn{position:relative;z-index:1;}
  .ue-card-more{font-size:15px;font-weight:500;color:var(--green-dark);}
  .ue-card:hover .ue-card-more{text-decoration:underline;text-underline-offset:5px;}
  .ue-request{
    grid-column:span var(--fill3,1);display:flex;flex-direction:column;justify-content:flex-end;align-items:flex-start;gap:10px;
    min-height:250px;padding:32px 30px;border-radius:16px;background:linear-gradient(165deg,#2A5E48,var(--green-dark) 55%);color:var(--white);
  }
  .ue-request h3{color:var(--white);font-size:24px;line-height:1.5;}
  .ue-request p{color:#D5E6DC;font-size:16px;margin-bottom:10px;}
  @media(min-width:1081px){.ue-request.is-full3{display:none;}}

  /* ---- ดูรูปเต็มจอ ---- */
  .ue-zoom{
    width:100vw;height:100vh;height:100dvh;max-width:none;max-height:none;margin:0;padding:0;border:0;background:var(--green-deep);color:var(--white);
  }
  .ue-zoom img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;padding:76px 16px 84px;}
  .ue-zoom-top{position:absolute;top:16px;right:16px;z-index:2;}
  .ue-zoom-bottom{position:absolute;left:0;right:0;bottom:20px;z-index:2;display:flex;align-items:center;justify-content:center;gap:18px;}
  .ue-zoom-bottom span{min-width:4.5em;text-align:center;font-size:16px;font-variant-numeric:tabular-nums;}

  /* ---- หน้าต่างขอราคา ---- */
  .ue-dialog{
    width:min(900px,calc(100vw - 32px));max-height:calc(100vh - 32px);max-height:calc(100dvh - 32px);margin:auto;padding:0;border:0;
    border-radius:22px;overflow:auto;background:var(--white);color:var(--text);box-shadow:0 60px 120px -30px rgba(0,0,0,.6);
  }
  .ue-dialog::backdrop{background:rgba(10,30,23,.72);}
  .ue-dialog[open]{animation:ue-open .28s var(--ue-ease);}
  @keyframes ue-open{from{opacity:0;transform:translateY(14px);}to{opacity:1;transform:none;}}
  .ue-dialog-grid{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);}
  .ue-dialog-grid.no-photo{grid-template-columns:1fr;}
  .ue-dialog-photo{position:relative;background:var(--green-mist);min-height:100%;}
  .ue-dialog-photo img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;padding:20px;}
  .ue-dialog-main{position:relative;padding:34px 36px 32px;}
  .ue-dialog h2{font-size:25px;line-height:1.5;padding-right:52px;}
  .ue-dialog h2:focus{outline:none;}
  .ue-dialog-main > p{color:var(--text);font-size:15.5px;margin:2px 0 20px;}
  .ue-close{
    position:absolute;top:26px;right:26px;width:44px;height:44px;border-radius:50%;border:0;background:var(--green-mist);
    color:var(--green-dark);display:grid;place-items:center;cursor:pointer;z-index:2;
  }
  .ue-close:hover{background:var(--green-soft);}
  .ue-close svg{width:18px;height:18px;stroke:currentColor;stroke-width:2.2;stroke-linecap:round;fill:none;}
  .ue-field{margin-bottom:16px;}
  .ue-field label{display:block;font-size:15px;font-weight:500;color:var(--green-dark);margin-bottom:6px;}
  .ue-field input{
    width:100%;height:48px;padding:0 16px;border:1px solid #9DBCAB;border-radius:12px;font:inherit;font-size:16px;color:var(--text);background:var(--white);
  }
  .ue-field input:focus{outline:3px solid var(--green-mid);outline-offset:1px;border-color:var(--green);}
  .ue-field input[aria-invalid="true"]{border-color:#A83232;}
  .ue-field-error{display:block;font-size:14.5px;color:#A83232;margin-top:5px;}
  .ue-hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;}
  .ue-dialog form .ue-btn{width:100%;margin-top:6px;}
  .ue-form-error{color:#A83232;font-size:15px;margin-top:12px;}
  .ue-direct{margin-top:20px;padding-top:18px;border-top:1px solid var(--green-soft);font-size:15.5px;}
  .ue-direct a{font-weight:600;color:var(--green-dark);text-decoration:underline;text-underline-offset:4px;text-decoration-color:var(--green-mid);}
  .ue-direct summary{cursor:pointer;margin-top:8px;font-weight:500;color:var(--green-dark);}
  .ue-direct img{width:170px;height:auto;margin-top:12px;}

  @media(max-width:1080px){
    .ue-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:24px;}
    .ue-request{grid-column:span var(--fill2,1);}
    .ue-about-grid.no-desc ul{grid-template-columns:1fr 1fr;}
  }
  @media(max-width:960px){
    .ue-stage-grid,.ue-about-grid{grid-template-columns:minmax(0,1fr);}
    .ue-window{height:clamp(300px,68vw,560px);}
    .ue-info{margin-top:32px;}
  }
  @media(max-width:720px){
    .ue-wrap{padding-left:20px;padding-right:20px;}
    .nav-wrap{gap:14px;}
    .nav-wrap nav ul{gap:4px 16px;justify-content:flex-end;}
    .nav-wrap nav a{font-size:14px;white-space:nowrap;}
    .ue-stage{padding-top:12px;}
    .ue-stage-grid{margin-top:6px;}
    .ue-window{height:clamp(280px,88vw,460px);}
    .ue-thumbs{display:flex;overflow-x:auto;gap:10px;margin:8px -20px 0;padding:8px 20px 10px;scrollbar-width:thin;}
    .ue-thumb{flex:none;width:64px;}
    .ue-info{margin-top:22px;}
    .ue-specs div{grid-template-columns:100px minmax(0,1fr);}
    .ue-about-grid.no-desc ul{grid-template-columns:1fr;}
    .ue-grid{grid-template-columns:minmax(0,1fr);gap:20px;}
    .ue-request{grid-column:auto;}
    .ue-card .ue-photo{aspect-ratio:4/3;}
    .ue-dialog-grid{grid-template-columns:1fr;}
    .ue-dialog-photo{min-height:0;height:170px;}
    .ue-dialog-photo img{padding:12px;}
    .ue-dialog-main{padding:24px 20px 24px;}
    .ue-close{top:18px;right:16px;}
  }
  @media(prefers-reduced-motion:reduce){
    html{scroll-behavior:auto;}
    .ue-window::after,.ue-dialog[open]{animation:none;}
    .ue-slide,.ue-card,.ue-card .ue-photo-main{transition:none;}
    .ue-card:hover .ue-photo-main{transform:none;}
  }
</style>

<script>
  /* รูปที่พื้นหลังเป็นสีเดียว (เช่น ฉากขาว) ให้พื้นหลังของกรอบเป็นสีเดียวกับรูป จะได้กลืนเป็นผืนเดียว */
  function uePlain(img) {
    try {
      var n = 16, c = document.createElement('canvas'), x = c.getContext('2d');
      c.width = c.height = n;
      x.fillStyle = '#fff'; x.fillRect(0, 0, n, n); x.drawImage(img, 0, 0, n, n);
      var d = x.getImageData(0, 0, n, n).data, edge = [], sum = [0, 0, 0], i, k;
      for (i = 0; i < n * n; i++) {
        if (i < n || i >= n * (n - 1) || i % n === 0 || i % n === n - 1) {
          edge.push(i * 4);
          for (k = 0; k < 3; k++) { sum[k] += d[i * 4 + k]; }
        }
      }
      var mean = sum.map(function (v) { return Math.round(v / edge.length); });
      var plain = edge.every(function (p) {
        return Math.abs(d[p] - mean[0]) + Math.abs(d[p + 1] - mean[1]) + Math.abs(d[p + 2] - mean[2]) < 18;
      });
      if (plain) {
        img.parentNode.style.backgroundColor = 'rgb(' + mean.join(',') + ')';
        img.parentNode.classList.add('is-plain');
      }
    } catch (e) {}
  }
</script>

<div class="ue-page">

<?php if (!$product): ?>
<section class="ue-stage is-plain">
  <div class="ue-wrap ue-info">
    <h1>ไม่พบรายการสินค้านี้</h1>
    <p>สินค้าอาจถูกลบหรือขายไปแล้ว ดูเครื่องอื่นที่พร้อมขาย หรือโทรถามทีมงานได้</p>
    <div class="ue-cta">
      <a class="ue-btn ue-btn-light" style="flex:0 1 auto;" href="used-equipment.php">ดูเครื่องทั้งหมด</a>
      <a class="ue-btn ue-btn-ghost" style="flex:0 1 auto;" href="<?= h($phoneHref) ?>">โทร <?= h($phone) ?></a>
    </div>
  </div>
</section>
</div>
<?php require __DIR__ . '/includes/site-footer.php'; exit; endif; ?>

<section class="ue-stage">
  <div class="ue-wrap">
    <a class="ue-back" href="used-equipment.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>กลับไปดูเครื่องทั้งหมด</a>

    <div class="ue-stage-grid">
      <div class="ue-gallery">
        <div class="ue-window" id="ueWindow">
          <?php if (!$images): ?>
            <div class="ue-slide is-active"><?= uePhoto('', '', false) ?></div>
          <?php endif; ?>
          <?php foreach ($images as $i => $path): ?>
            <div class="ue-slide<?= $i === 0 ? ' is-active' : '' ?>" data-src="<?= h($path) ?>">
              <?= uePhoto($path, $product['name'] . ($imageCount > 1 ? ' รูปที่ ' . ($i + 1) : ''), false) ?>
            </div>
          <?php endforeach; ?>
          <?php if ($images): ?>
            <div class="ue-window-tools" id="ueTools" hidden>
              <?php if ($imageCount > 1): ?>
                <button type="button" class="ue-round" data-step="-1" aria-label="รูปก่อนหน้า"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
                <button type="button" class="ue-round" data-step="1" aria-label="รูปถัดไป"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
              <?php endif; ?>
              <button type="button" class="ue-round" id="ueZoomOpen" aria-label="ดูรูปเต็มจอ" title="ดูรูปเต็มจอ"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7"/></svg></button>
            </div>
          <?php endif; ?>
          <?php if ($imageCount > 1): ?>
            <span class="ue-count" data-count>1 / <?= $imageCount ?></span>
          <?php endif; ?>
        </div>

        <?php if ($imageCount > 1): ?>
          <div class="ue-thumbs">
            <?php foreach ($images as $i => $path): ?>
              <a class="ue-thumb" href="<?= h($path) ?>" data-slide="<?= $i ?>" aria-label="ดูรูปที่ <?= $i + 1 ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>><?= uePhoto($path, '', false) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="ue-info">
        <?php if ($isSold): ?><span class="ue-status"><?= h(statusLabel('sold')) ?></span><?php endif; ?>
        <h1><?= h($product['name']) ?></h1>

        <?php if ($specs): ?>
          <dl class="ue-specs">
            <?php foreach ($specs as $label => $value): ?>
              <div><dt><?= h($label) ?></dt><dd><?= h($value) ?></dd></div>
            <?php endforeach; ?>
          </dl>
        <?php endif; ?>

        <?php if ($isSold): ?>
          <p class="ue-info-note">เครื่องนี้ขายไปแล้ว สนใจรุ่นเดียวกัน แจ้งทีมงานไว้ได้</p>
        <?php endif; ?>

        <div class="ue-cta">
          <?php if ($isSold): ?>
            <a class="ue-btn ue-btn-light" href="index.php#inquiry" data-ask="<?= h(ueAsk($product)) ?>" data-mode="request">แจ้งรุ่นที่ต้องการ</a>
          <?php else: ?>
            <a class="ue-btn ue-btn-light" href="index.php#inquiry" data-ask="<?= h(ueAsk($product)) ?>" data-photo="<?= h($cover) ?>">ขอราคา</a>
          <?php endif; ?>
          <a class="ue-btn ue-btn-ghost" href="<?= h($phoneHref) ?>">โทร <?= h($phone) ?></a>
        </div>
        <a class="ue-mail" href="mailto:<?= h($email) ?>?subject=<?= rawurlencode('สอบถามสินค้า: ' . $product['name']) ?>">ส่งอีเมลสอบถาม</a>
      </div>
    </div>
  </div>
</section>

<section class="ue-about">
  <div class="ue-wrap ue-about-grid<?= $description === '' ? ' no-desc' : '' ?>">
    <?php if ($description !== ''): ?>
      <div>
        <h2 class="ue-h2">รายละเอียดเครื่อง</h2>
        <p class="ue-desc"><?= h($description) ?></p>
      </div>
    <?php endif; ?>
    <div class="ue-why">
      <h2 class="ue-h2"><?= h(ueText('why_heading', 'ทำไมต้อง SURE')) ?></h2>
      <ul>
        <li><strong><?= h(ueText('why_1_title', 'มาตรฐาน')) ?></strong><span><?= h(ueText('why_1_body', 'ตรวจสอบคุณภาพทุกชิ้นตามมาตรฐานสากล')) ?></span></li>
        <li><strong><?= h(ueText('why_2_title', 'ราคายุติธรรม')) ?></strong><span><?= h(ueText('why_2_body', 'ประเมินราคาโปร่งใส คุ้มค่าทุกการลงทุน')) ?></span></li>
        <li><strong><?= h(ueText('why_3_title', 'บริการรวดเร็ว')) ?></strong><span><?= h(ueText('why_3_body', 'ทีมงานดูแลและตอบกลับอย่างรวดเร็วทันใจ')) ?></span></li>
        <li><strong><?= h(ueText('why_4_title', 'ซื่อสัตย์โปร่งใส')) ?></strong><span><?= h(ueText('why_4_body', 'ดำเนินธุรกิจด้วยความจริงใจตรวจสอบได้')) ?></span></li>
      </ul>
    </div>
  </div>
</section>

<?php if ($others): $n = count($others); ?>
<section class="ue-others">
  <div class="ue-wrap">
    <div class="ue-others-head">
      <h2 class="ue-h2">เครื่องอื่นที่พร้อมขาย</h2>
      <a class="ue-btn ue-btn-line" href="used-equipment.php">ดูเครื่องทั้งหมด</a>
    </div>
    <div class="ue-grid">
      <?php foreach ($others as $p): ?>
        <article class="ue-card">
          <?= uePhoto($p['cover_image'] ?? '', $p['name']) ?>
          <div class="ue-card-body">
            <h3><a href="product.php?id=<?= (int) $p['id'] ?>"><?= h($p['name']) ?></a></h3>
            <?php if (ueMaker($p) !== ''): ?><p class="ue-card-maker"><?= h(ueMaker($p)) ?></p><?php endif; ?>
            <?php if (ueCondition($p) !== ''): ?><p class="ue-card-cond"><?= h(ueCondition($p)) ?></p><?php endif; ?>
            <div class="ue-card-actions">
              <span class="ue-card-more" aria-hidden="true">ดูรายละเอียด</span>
              <a class="ue-btn ue-btn-dark" href="index.php#inquiry" data-ask="<?= h(ueAsk($p)) ?>" data-photo="<?= h($p['cover_image'] ?? '') ?>" aria-label="ขอราคา <?= h($p['name']) ?>">ขอราคา</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
      <div class="ue-request<?= $n % 3 === 0 ? ' is-full3' : '' ?>" style="--fill3:<?= 3 - $n % 3 ?>;--fill2:<?= 2 - $n % 2 ?>;">
        <h3>ไม่เจอเครื่องที่ต้องการ?</h3>
        <p>บอกชื่อเครื่องหรือรุ่นที่มองหา <span class="ue-nb">ทีมงานจะติดต่อกลับ</span></p>
        <a class="ue-btn ue-btn-light" href="index.php#inquiry" data-ask="" data-mode="request">แจ้งรุ่นที่ต้องการ</a>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

</div>

<?php if ($images): ?>
<dialog class="ue-zoom" id="ueZoom" aria-label="รูปเต็มจอ">
  <img id="ueZoomImg" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="">
  <div class="ue-zoom-top">
    <button type="button" class="ue-round" id="ueZoomClose" aria-label="ปิดรูปเต็มจอ"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button>
  </div>
  <?php if ($imageCount > 1): ?>
    <div class="ue-zoom-bottom">
      <button type="button" class="ue-round" data-step="-1" aria-label="รูปก่อนหน้า"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
      <span data-count>1 / <?= $imageCount ?></span>
      <button type="button" class="ue-round" data-step="1" aria-label="รูปถัดไป"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
    </div>
  <?php endif; ?>
</dialog>
<?php endif; ?>

<dialog class="ue-dialog" id="ueDialog" aria-labelledby="ueDialogTitle">
  <div class="ue-dialog-grid" id="ueDialogGrid">
    <div class="ue-dialog-photo" id="ueDialogPhoto"><img src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt=""></div>
    <div class="ue-dialog-main">
      <button type="button" class="ue-close" id="ueClose" aria-label="ปิดหน้าต่าง"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button>
      <h2 id="ueDialogTitle" tabindex="-1">ขอราคา</h2>
      <p id="ueDialogLead">ฝากชื่อและเบอร์โทรไว้ ทีมงานจะติดต่อกลับโดยเร็วที่สุด</p>

      <form id="ueForm" novalidate>
        <div class="ue-field">
          <label for="ueProduct" id="ueProductLabel">เครื่องที่สนใจ</label>
          <input type="text" id="ueProduct" name="product" maxlength="255" autocomplete="off">
        </div>
        <div class="ue-field">
          <label for="ueName">ชื่อ-นามสกุล</label>
          <input type="text" id="ueName" name="name" maxlength="150" autocomplete="name" required aria-describedby="ueNameError">
          <span class="ue-field-error" id="ueNameError" hidden>กรอกชื่อ เพื่อให้ทีมงานติดต่อได้ถูกคน</span>
        </div>
        <div class="ue-field">
          <label for="uePhone">เบอร์โทรศัพท์</label>
          <input type="tel" id="uePhone" name="phone" maxlength="30" autocomplete="tel" required aria-describedby="uePhoneError">
          <span class="ue-field-error" id="uePhoneError" hidden>กรอกเบอร์โทรศัพท์ เช่น 081-234-5678</span>
        </div>
        <div class="ue-field">
          <label for="ueClinic">ชื่อคลินิกหรือสถานพยาบาล (ไม่บังคับ)</label>
          <input type="text" id="ueClinic" name="clinic_name" maxlength="150" autocomplete="organization">
        </div>
        <div class="ue-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <button type="submit" class="ue-btn ue-btn-dark" id="ueSubmit">ส่งคำขอราคา</button>
        <p class="ue-form-error" id="ueFormError" role="alert" hidden></p>
      </form>

      <div class="ue-direct">
        ติดต่อทันที โทร <a href="<?= h($phoneHref) ?>"><?= h($phone) ?></a>
        <?php if ($hasLineQr): ?>
          <details>
            <summary>แสดง QR Code เพิ่มเพื่อน LINE</summary>
            <img src="line-qr.png" alt="QR Code สำหรับเพิ่มเพื่อน LINE ของ AMN Sure" loading="lazy">
          </details>
        <?php endif; ?>
      </div>
    </div>
  </div>
</dialog>

<script>
(function () {
  function all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function byId(id) { return document.getElementById(id); }
  function lockScroll(on) { document.documentElement.style.overflow = on ? 'hidden' : ''; }

  /* รูปเครื่อง: เลือกจากรูปเล็ก ลูกศร ปัด และดูเต็มจอ */
  var win = byId('ueWindow'), slides = all('.ue-slide[data-src]', win), zoom = byId('ueZoom');
  if (slides.length) {
    var thumbs = all('.ue-thumb'), counts = all('[data-count]'), zoomImg = byId('ueZoomImg'), current = 0;
    var show = function (i) {
      current = (i + slides.length) % slides.length;
      slides.forEach(function (s, n) { s.classList.toggle('is-active', n === current); });
      thumbs.forEach(function (t, n) {
        if (n === current) { t.setAttribute('aria-current', 'true'); } else { t.removeAttribute('aria-current'); }
      });
      counts.forEach(function (c) { c.textContent = (current + 1) + ' / ' + slides.length; });
      if (zoom.open) { setZoom(); }
    };
    var setZoom = function () {
      zoomImg.src = slides[current].getAttribute('data-src');
      zoomImg.alt = slides[current].querySelector('.ue-photo-main').alt;
    };
    var swipe = function (el) {
      var x = 0, y = 0;
      el.addEventListener('touchstart', function (e) {
        x = e.touches.length === 1 ? e.touches[0].clientX : null; y = e.touches[0].clientY;
      }, { passive: true });
      el.addEventListener('touchend', function (e) {
        if (x === null || slides.length < 2) { return; }
        var dx = e.changedTouches[0].clientX - x, dy = e.changedTouches[0].clientY - y;
        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.5) { show(current + (dx < 0 ? 1 : -1)); }
      }, { passive: true });
    };
    thumbs.forEach(function (t, n) { t.addEventListener('click', function (e) { e.preventDefault(); show(n); }); });
    all('[data-step]').forEach(function (b) {
      b.addEventListener('click', function () { show(current + Number(b.getAttribute('data-step'))); });
    });
    swipe(win);
    byId('ueTools').hidden = false;

    if (zoom.showModal) {
      byId('ueZoomOpen').addEventListener('click', function () { setZoom(); lockScroll(true); zoom.showModal(); });
      byId('ueZoomClose').addEventListener('click', function () { zoom.close(); });
      zoom.addEventListener('close', function () { lockScroll(false); });
      zoom.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowLeft') { show(current - 1); }
        if (e.key === 'ArrowRight') { show(current + 1); }
      });
      swipe(zoom);
    } else {
      byId('ueZoomOpen').hidden = true;
      zoom.hidden = true;
    }
  }

  /* หน้าต่างขอราคา (ส่งเข้า inquiry.php ตัวเดียวกับฟอร์มหน้าแรก) */
  var dialog = byId('ueDialog');
  if (!dialog.showModal || !window.fetch) { dialog.remove(); return; } // เบราว์เซอร์เก่า: ปุ่มจะพาไปฟอร์มหน้าแรกแทน

  var form = byId('ueForm'), submit = byId('ueSubmit'), formError = byId('ueFormError');
  var nameInput = byId('ueName'), phoneInput = byId('uePhone'), productInput = byId('ueProduct');
  var title = byId('ueDialogTitle'), lead = byId('ueDialogLead'), photo = byId('ueDialogPhoto');
  var defaultLead = lead.textContent, isRequest = false;

  function setPhoto(src) {
    photo.hidden = !src;
    byId('ueDialogGrid').classList.toggle('no-photo', !src);
    photo.style.backgroundColor = '';
    if (src) { photo.querySelector('img').src = src; }
  }
  photo.querySelector('img').addEventListener('load', function () { uePlain(this); });
  photo.querySelector('img').addEventListener('error', function () { setPhoto(''); });

  function check(input, valid) {
    byId(input.id + 'Error').hidden = valid;
    input.setAttribute('aria-invalid', valid ? 'false' : 'true');
    return valid;
  }
  function nameOk() { return nameInput.value.trim() !== ''; }
  function phoneOk() { return phoneInput.value.replace(/\D/g, '').length >= 9; }
  [[nameInput, nameOk], [phoneInput, phoneOk]].forEach(function (pair) {
    pair[0].addEventListener('blur', function () { if (pair[0].value.trim() !== '') { check(pair[0], pair[1]()); } });
    pair[0].addEventListener('input', function () { if (pair[1]()) { check(pair[0], true); } });
  });

  function openDialog(link) {
    isRequest = link.getAttribute('data-mode') === 'request';
    title.textContent = isRequest ? 'แจ้งรุ่นที่ต้องการ' : 'ขอราคา';
    lead.textContent = defaultLead;
    byId('ueProductLabel').textContent = isRequest ? 'เครื่องหรือรุ่นที่มองหา' : 'เครื่องที่สนใจ';
    submit.textContent = isRequest ? 'ส่งรุ่นที่ต้องการ' : 'ส่งคำขอราคา';
    productInput.value = link.getAttribute('data-ask') || '';
    setPhoto(link.getAttribute('data-photo') || '');
    form.hidden = false;
    formError.hidden = true;
    check(nameInput, true); check(phoneInput, true);
    lockScroll(true);
    dialog.showModal();
    (isRequest && !productInput.value ? productInput : nameInput).focus();
  }

  document.addEventListener('click', function (e) {
    var link = e.target.closest ? e.target.closest('[data-ask]') : null;
    if (link && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); openDialog(link); }
  });
  byId('ueClose').addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('mousedown', function (e) { if (e.target === dialog) { dialog.close(); } });
  dialog.addEventListener('close', function () { lockScroll(false); });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var okName = check(nameInput, nameOk()), okPhone = check(phoneInput, phoneOk());
    if (!okName || !okPhone) { (okName ? phoneInput : nameInput).focus(); return; }

    var label = submit.textContent;
    submit.disabled = true;
    submit.textContent = 'กำลังส่ง';
    formError.hidden = true;
    fetch('inquiry.php', { method: 'POST', body: new FormData(form) })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (!data.success) { throw new Error(data.message || ''); }
        title.textContent = isRequest ? 'ส่งรุ่นที่ต้องการแล้ว' : 'ส่งคำขอราคาแล้ว';
        lead.textContent = 'ทีมงานจะติดต่อกลับที่เบอร์ ' + phoneInput.value.trim() + ' โดยเร็วที่สุด';
        form.hidden = true;
        title.focus();
      })
      .catch(function (err) {
        var known = err && err.message && /[\u0E00-\u0E7F]/.test(err.message);
        formError.textContent = known ? err.message : 'ส่งข้อมูลไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วกดส่งอีกครั้ง หรือโทรหาทีมงานตามเบอร์ด้านล่าง';
        formError.hidden = false;
      })
      .then(function () { submit.disabled = false; submit.textContent = label; });
  });
})();
</script>

<?php require __DIR__ . '/includes/site-footer.php'; ?>
