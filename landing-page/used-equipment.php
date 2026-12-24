<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/content.php';

$stmt = getDb()->query(
    "SELECT p.id, p.name, p.brand, p.model, p.condition_text, p.status,
            (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS cover_image
     FROM products p
     WHERE p.status != 'hidden'
     ORDER BY p.created_at DESC"
);
$products = $stmt->fetchAll();

$available = [];
$sold = [];
$brands = [];
foreach ($products as $p) {
    $p['brand'] = trim($p['brand'] ?? '');
    $p['model'] = trim($p['model'] ?? '');
    $p['maker'] = trim($p['brand'] . ' ' . $p['model']);
    // ข้อความที่จะบันทึกในช่อง "สินค้าที่สนใจ" (inquiry.php จำกัด 255 ตัวอักษร)
    $p['ask'] = mb_substr(trim($p['name'] . ' ' . $p['maker']), 0, 255);
    if ($p['status'] === 'sold') {
        $sold[] = $p;
        continue;
    }
    $available[] = $p;
    if ($p['brand'] !== '') {
        $brands[mb_strtolower($p['brand'])] = $p['brand'];
    }
}
ksort($brands);
$availableCount = count($available);

// ตู้โชว์ด้านบน: เครื่องเข้าใหม่ล่าสุดที่มีรูป สูงสุด 5 เครื่อง
$showcase = array_slice(array_values(array_filter($available, function ($p) {
    return !empty($p['cover_image']);
})), 0, 5);
if (!$showcase && $available) {
    $showcase = [$available[0]];
}
$showToolbar = $availableCount >= 5;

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
function uePhoto(array $p, string $class = '', bool $lazy = true): string {
    $src = h($p['cover_image'] ?? '');
    $load = $lazy ? ' loading="lazy"' : '';
    $html = '<span class="ue-photo ' . $class . ($src === '' ? ' is-empty' : '') . '">';
    if ($src !== '') {
        $html .= '<img class="ue-photo-fill" src="' . $src . '" alt="" aria-hidden="true" decoding="async"' . $load . '>';
        $html .= '<img class="ue-photo-main" src="' . $src . '" alt="' . h($p['name']) . '" decoding="async"' . $load
               . ' onload="window.uePlain&&uePlain(this)" onerror="this.parentNode.classList.add(\'is-empty\')">';
    }
    return $html . '<img class="ue-photo-logo" src="logo.png" alt=""' . $load . '></span>';
}

function ueSoldItem(array $p): string {
    return '<li><a class="ue-sold-item" href="product.php?id=' . (int) $p['id'] . '">' . uePhoto($p)
         . '<span class="ue-sold-text"><strong>' . h($p['name']) . '</strong>'
         . ($p['maker'] !== '' ? '<span>' . h($p['maker']) . '</span>' : '')
         . '<em>' . h(statusLabel('sold')) . '</em></span></a></li>';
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

$pageTitle = 'เครื่องมือแพทย์มือสอง | AMN SURE';
$pageDescription = 'รายการเครื่องมือแพทย์มือสองคุณภาพ ผ่านการตรวจสอบมาตรฐานจาก AMN SURE';
require __DIR__ . '/includes/site-header.php';
?>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  /* ใช้เฉพาะหน้านี้ (ทุกคลาสขึ้นต้นด้วย ue-) ไม่กระทบ product.php */
  :root{--green-deep:#0E271E;--ue-ease:cubic-bezier(.16,.8,.24,1);}
  body{font-family:'IBM Plex Sans Thai','Prompt',sans-serif;}
  [hidden]{display:none !important;}
  .nav-wrap{max-width:1320px;}
  main + footer{margin-top:0;}
  main + footer .container{max-width:1320px;}
  .ue-wrap{width:100%;max-width:1320px;margin:0 auto;padding-left:32px;padding-right:32px;}
  .ue-h2{font-size:clamp(27px,2.7vw,38px);line-height:1.4;font-weight:600;color:var(--green-dark);text-wrap:balance;}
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
  .ue-btn-line{border-color:var(--green-soft);color:var(--green-dark);background:var(--white);}
  .ue-btn-line:hover{border-color:var(--green);background:var(--green-mist);}
  .ue-btn:disabled{opacity:.6;cursor:default;}
  .ue-page a:focus-visible,.ue-page button:focus-visible,.ue-page summary:focus-visible,
  .ue-dialog a:focus-visible,.ue-dialog button:focus-visible{outline:3px solid var(--green-mid);outline-offset:3px;}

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
      radial-gradient(60% 85% at 72% 42%,#2F6B52 0%,rgba(47,107,82,0) 70%),
      linear-gradient(180deg,var(--green-dark) 0%,var(--green-deep) 100%);
    color:var(--white);overflow:hidden;
  }
  .ue-stage-grid{
    display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);column-gap:clamp(36px,5vw,76px);
    grid-template-areas:"intro window" "cta window" "rail window";grid-template-rows:auto auto 1fr;
    padding-top:clamp(40px,4.6vw,68px);padding-bottom:clamp(48px,5vw,76px);
  }
  .ue-intro,.ue-cta,.ue-rail{position:relative;z-index:1;} /* อยู่เหนือเงาของตู้โชว์ */
  .ue-intro{grid-area:intro;}
  .ue-intro h1{
    margin:0 0 20px;color:var(--white);font-weight:600;font-size:clamp(32px,3.5vw,52px);line-height:1.42;
  }
  .ue-intro h1 span{display:inline-block;}
  .ue-nb{white-space:nowrap;}
  .ue-intro p{color:#D5E6DC;font-size:clamp(16px,1.25vw,18px);line-height:1.8;max-width:30em;}
  .ue-cta{grid-area:cta;display:flex;flex-wrap:wrap;gap:12px;margin-top:30px;}
  .ue-rail{grid-area:rail;align-self:end;margin-top:40px;}
  .ue-rail p{color:#D5E6DC;font-size:15px;margin-bottom:12px;}
  .ue-rail ul{display:grid;grid-template-columns:repeat(5,minmax(0,88px));gap:12px;}
  .ue-thumb{
    display:block;width:100%;padding:0;border:0;border-radius:12px;overflow:hidden;cursor:pointer;background:var(--white);
    opacity:.62;box-shadow:0 0 0 0 var(--white);transition:opacity .2s,box-shadow .2s;
  }
  .ue-thumb .ue-photo{aspect-ratio:1;}
  .ue-thumb:hover{opacity:1;}
  .ue-thumb[aria-pressed="true"]{opacity:1;box-shadow:0 0 0 3px var(--green-deep),0 0 0 6px var(--white);}

  .ue-window{
    grid-area:window;position:relative;display:grid;border-radius:22px;overflow:hidden;background:var(--white);color:var(--text);
    box-shadow:0 0 110px -10px rgba(191,220,202,.38),0 50px 70px -40px rgba(0,0,0,.6);
  }
  .ue-window::after{ /* ไฟตู้โชว์ค่อย ๆ สว่างตอนเปิดหน้า */
    content:"";position:absolute;inset:0;background:var(--green-deep);pointer-events:none;opacity:0;animation:ue-light 1.1s var(--ue-ease);
  }
  @keyframes ue-light{0%{opacity:.88;}100%{opacity:0;}}
  .ue-slide{
    grid-area:1/1;display:flex;flex-direction:column;min-width:0;opacity:0;visibility:hidden;
    transition:opacity .35s ease,visibility 0s .35s;
  }
  .ue-slide.is-active{opacity:1;visibility:visible;transition:opacity .35s ease;}
  .ue-slide .ue-photo{flex:1 1 auto;min-height:clamp(300px,min(35vw,58vh),500px);}
  .ue-slide .is-plain .ue-photo-main{padding:22px;}
  .ue-slide .ue-photo-fill{filter:blur(52px);transform:scale(1.35);}
  .ue-placard{
    display:flex;align-items:center;justify-content:space-between;gap:28px;padding:22px 28px 24px;
    background:var(--white);border-top:1px solid rgba(23,59,46,.12);
  }
  .ue-placard-text{min-width:0;}
  .ue-placard h2{
    font-size:clamp(20px,1.75vw,25px);line-height:1.5;overflow-wrap:anywhere;
    display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;
  }
  .ue-specs{display:flex;flex-wrap:wrap;gap:2px 22px;margin-top:4px;font-size:15.5px;color:var(--text);}
  .ue-placard-actions{display:flex;flex:none;align-items:center;gap:20px;}
  .ue-textlink{
    font-size:15.5px;font-weight:500;color:var(--green-dark);text-decoration:underline;text-underline-offset:5px;
    text-decoration-color:var(--green-mid);padding:10px 0;white-space:nowrap;
  }
  .ue-textlink:hover{text-decoration-color:var(--green-dark);}
  .ue-arrows{position:absolute;top:16px;right:16px;z-index:2;display:flex;gap:8px;}
  .ue-arrows button{
    width:46px;height:46px;border-radius:50%;border:1px solid rgba(23,59,46,.16);background:var(--white);color:var(--green-dark);
    display:grid;place-items:center;cursor:pointer;transition:background-color .2s,color .2s;
  }
  @media(hover:hover){.ue-arrows button:hover{background:var(--green-dark);color:var(--white);}}
  .ue-arrows svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;}
  .ue-stage.is-plain .ue-stage-grid{display:block;max-width:1320px;}
  .ue-stage.is-plain .ue-intro p{max-width:36em;}

  /* ---- รายการเครื่อง ---- */
  .ue-machines{background:var(--green-mist);padding:clamp(56px,6vw,88px) 0 clamp(64px,7vw,100px);scroll-margin-top:90px;}
  .ue-tools{display:flex;flex-wrap:wrap;align-items:flex-end;gap:20px 36px;margin-top:26px;}
  .ue-search{flex:0 1 360px;}
  .ue-search label,.ue-brands-label{display:block;font-size:15px;font-weight:500;color:var(--green-dark);margin-bottom:8px;}
  .ue-search input{
    width:100%;height:48px;padding:0 18px;border-radius:12px;border:1px solid #9DBCAB;background:var(--white);
    font:inherit;font-size:16px;color:var(--text);
  }
  .ue-search input:focus{outline:3px solid var(--green-mid);outline-offset:1px;border-color:var(--green);}
  .ue-brands{flex:1 1 420px;min-width:0;}
  .ue-brands ul{display:flex;flex-wrap:wrap;gap:8px;}
  .ue-brand{
    min-height:48px;padding:8px 18px;border-radius:999px;border:1px solid #9DBCAB;background:transparent;color:var(--green-dark);
    font:inherit;font-size:15px;font-weight:500;cursor:pointer;white-space:nowrap;transition:background-color .2s,color .2s;
  }
  .ue-brand:hover{background:var(--white);}
  .ue-brand[aria-pressed="true"]{background:var(--green-dark);border-color:var(--green-dark);color:var(--white);}

  .ue-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:28px;margin-top:34px;}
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
    grid-column:span var(--fill3,1);display:flex;flex-direction:column;justify-content:flex-end;align-items:flex-start;gap:10px;min-height:250px;padding:32px 30px;
    border-radius:16px;background:linear-gradient(165deg,#2A5E48,var(--green-dark) 55%);color:var(--white);
  }
  .ue-request h3{color:var(--white);font-size:24px;line-height:1.5;text-wrap:balance;}
  .ue-request p{color:#D5E6DC;font-size:16px;margin-bottom:10px;}
  .ue-none{margin-top:34px;padding:48px 32px;border-radius:16px;background:var(--white);}
  .ue-none h3{font-size:21px;line-height:1.55;overflow-wrap:anywhere;}
  .ue-none p{margin:6px 0 20px;color:var(--text);}
  .ue-none div{display:flex;flex-wrap:wrap;gap:12px;}

  /* ---- ขายไปแล้ว ---- */
  .ue-sold{padding:clamp(56px,6vw,84px) 0 0;}
  .ue-sold > .ue-wrap > p{color:var(--text);margin-top:6px;}
  .ue-sold-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:18px 30px;margin-top:26px;}
  .ue-sold-item{display:flex;align-items:center;gap:18px;border-radius:12px;}
  .ue-sold-item .ue-photo{flex:none;width:96px;height:96px;border-radius:12px;border:1px solid rgba(23,59,46,.12);filter:grayscale(.75);}
  .ue-sold-text{min-width:0;font-size:15px;line-height:1.6;color:var(--text);}
  .ue-sold-text strong{display:block;font-size:16.5px;font-weight:600;color:var(--green-dark);overflow-wrap:anywhere;}
  .ue-sold-item:hover strong{text-decoration:underline;text-underline-offset:4px;}
  .ue-sold-text span{display:block;}
  .ue-sold-text em{font-style:normal;font-weight:600;color:#993333;}
  .ue-sold summary{margin-top:24px;cursor:pointer;font-weight:500;color:var(--green-dark);width:fit-content;padding:8px 0;}

  /* ---- ทำไมต้องเรา + ติดต่อ ---- */
  .ue-why{padding:clamp(60px,7vw,104px) 0;}
  .ue-why-grid{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:44px clamp(36px,5vw,76px);align-items:start;}
  .ue-why-contact p{color:var(--text);margin:10px 0 24px;max-width:28em;}
  .ue-why-contact div{display:flex;flex-wrap:wrap;gap:12px;}
  .ue-why ul{display:grid;grid-template-columns:1fr 1fr;gap:0 40px;}
  .ue-why li{padding:22px 0;border-top:1px solid var(--green-soft);}
  .ue-why li strong{display:block;font-size:19px;font-weight:600;color:var(--green-dark);}
  .ue-why li span{display:block;font-size:16px;line-height:1.75;color:var(--text);margin-top:2px;}

  /* ---- หน้าต่างขอราคา ---- */
  .ue-dialog{
    width:min(900px,calc(100vw - 32px));max-height:calc(100dvh - 32px);margin:auto;padding:0;border:0;border-radius:22px;overflow:auto;
    background:var(--white);color:var(--text);box-shadow:0 60px 120px -30px rgba(0,0,0,.6);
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
  }
  @media(max-width:960px){
    .ue-stage-grid{grid-template-columns:minmax(0,1fr);grid-template-areas:"intro" "window" "rail" "cta";grid-template-rows:none;}
    .ue-window{margin-top:30px;}
    .ue-slide .ue-photo{min-height:clamp(300px,62vw,520px);}
    .ue-rail{margin-top:24px;}
    .ue-why-grid{grid-template-columns:minmax(0,1fr);}
  }
  @media(max-width:720px){
    .ue-wrap{padding-left:20px;padding-right:20px;}
    .nav-wrap{gap:14px;}
    .nav-wrap nav ul{gap:4px 16px;justify-content:flex-end;}
    .nav-wrap nav a{font-size:14px;white-space:nowrap;}
    .ue-placard{flex-direction:column;align-items:stretch;gap:16px;padding:18px 20px 20px;}
    .ue-placard-actions{justify-content:space-between;}
    .ue-placard-actions .ue-btn{flex:1;}
    .ue-intro h1{font-size:clamp(26px,8.4vw,34px);}
    .ue-cta .ue-btn{flex:1 1 100%;}
    .ue-rail ul{grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;}
    .ue-search,.ue-brands{flex:1 1 100%;}
    .ue-grid{grid-template-columns:minmax(0,1fr);gap:20px;}
    .ue-request{grid-column:auto;}
    .ue-card .ue-photo{aspect-ratio:4/3;}
    .ue-brands ul{flex-wrap:nowrap;overflow-x:auto;margin:0 -20px;padding:2px 20px 8px;scrollbar-width:thin;}
    .ue-why ul{grid-template-columns:1fr;}
    .ue-why-contact .ue-btn{flex:1 1 100%;}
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

<section class="ue-stage<?= $showcase ? '' : ' is-plain' ?>">
  <div class="ue-wrap ue-stage-grid">
    <div class="ue-intro">
      <h1><span>เครื่องมือแพทย์มือสอง</span> <span>ตรวจสอบก่อนส่งมอบ</span></h1>
      <?php if ($available): ?>
        <p>เลือกเครื่องที่เหมาะกับสถานพยาบาลของคุณ แล้วขอราคาได้ทันที <span class="ue-nb">ทีมงาน AMN SURE</span> ให้คำปรึกษาตลอดการซื้อขาย</p>
      <?php else: ?>
        <p>ขณะนี้ยังไม่มีเครื่องพร้อมขาย แจ้งรุ่นที่คุณมองหาไว้ได้ <span class="ue-nb">ทีมงาน AMN SURE</span> จะติดต่อกลับ</p>
      <?php endif; ?>
    </div>

    <div class="ue-cta">
      <?php if ($available): ?>
        <a class="ue-btn ue-btn-light" href="#machines">ดูเครื่องพร้อมขาย <?= $availableCount ?> เครื่อง</a>
      <?php else: ?>
        <a class="ue-btn ue-btn-light" href="index.php#inquiry" data-ask="" data-mode="request">แจ้งรุ่นที่ต้องการ</a>
      <?php endif; ?>
      <a class="ue-btn ue-btn-ghost" href="<?= h($phoneHref) ?>">โทร <?= h($phone) ?></a>
    </div>

    <?php if ($showcase): ?>
      <div class="ue-window" id="ueWindow">
        <?php foreach ($showcase as $i => $p): ?>
          <article class="ue-slide<?= $i === 0 ? ' is-active' : '' ?>">
            <?= uePhoto($p, '', false) ?>
            <div class="ue-placard">
              <div class="ue-placard-text">
                <h2><?= h($p['name']) ?></h2>
                <div class="ue-specs">
                  <?php if ($p['maker'] !== ''): ?><span><?= h($p['maker']) ?></span><?php endif; ?>
                  <?php if ($p['condition_text']): ?><span><?= h(ueCondition($p)) ?></span><?php endif; ?>
                </div>
              </div>
              <div class="ue-placard-actions">
                <a class="ue-textlink" href="product.php?id=<?= (int) $p['id'] ?>">ดูรายละเอียด</a>
                <a class="ue-btn ue-btn-dark" href="index.php#inquiry" data-ask="<?= h($p['ask']) ?>" data-photo="<?= h($p['cover_image'] ?? '') ?>">ขอราคา</a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if (count($showcase) > 1): ?>
          <div class="ue-arrows">
            <button type="button" data-step="-1" aria-label="เครื่องก่อนหน้า"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
            <button type="button" data-step="1" aria-label="เครื่องถัดไป"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if (count($showcase) > 1): ?>
      <div class="ue-rail">
        <p>เครื่องเข้าใหม่ กดเลือกเพื่อดูในตู้โชว์</p>
        <ul>
          <?php foreach ($showcase as $i => $p): ?>
            <li><button type="button" class="ue-thumb" data-slide="<?= $i ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>"><?= uePhoto($p, '', false) ?></button></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($available): ?>
<section class="ue-machines" id="machines">
  <div class="ue-wrap">
    <h2 class="ue-h2">เครื่องพร้อมขาย</h2>

    <?php if ($showToolbar): ?>
      <div class="ue-tools" id="ueTools" hidden>
        <div class="ue-search">
          <label for="ueSearch">ค้นหาชื่อเครื่อง ยี่ห้อ หรือรุ่น</label>
          <input type="search" id="ueSearch" autocomplete="off">
        </div>
        <?php if (count($brands) > 1): ?>
          <div class="ue-brands" role="group" aria-labelledby="ueBrandsLabel">
            <span class="ue-brands-label" id="ueBrandsLabel">ยี่ห้อ</span>
            <ul>
              <li><button type="button" class="ue-brand" data-brand="" aria-pressed="true">ทั้งหมด</button></li>
              <?php foreach ($brands as $key => $label): ?>
                <li><button type="button" class="ue-brand" data-brand="<?= h((string) $key) ?>" aria-pressed="false"><?= h($label) ?></button></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="ue-grid" id="ueGrid">
      <?php foreach ($available as $p): ?>
        <article class="ue-card" data-brand="<?= h(mb_strtolower($p['brand'])) ?>" data-search="<?= h(mb_strtolower($p['name'] . ' ' . $p['maker'])) ?>">
          <?= uePhoto($p) ?>
          <div class="ue-card-body">
            <h3><a href="product.php?id=<?= (int) $p['id'] ?>"><?= h($p['name']) ?></a></h3>
            <?php if ($p['maker'] !== ''): ?><p class="ue-card-maker"><?= h($p['maker']) ?></p><?php endif; ?>
            <?php if ($p['condition_text']): ?><p class="ue-card-cond"><?= h(ueCondition($p)) ?></p><?php endif; ?>
            <div class="ue-card-actions">
              <span class="ue-card-more" aria-hidden="true">ดูรายละเอียด</span>
              <a class="ue-btn ue-btn-dark" href="index.php#inquiry" data-ask="<?= h($p['ask']) ?>" data-photo="<?= h($p['cover_image'] ?? '') ?>" aria-label="ขอราคา <?= h($p['name']) ?>">ขอราคา</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>

      <div class="ue-request" id="ueRequest" style="--fill3:<?= 3 - $availableCount % 3 ?>;--fill2:<?= 2 - $availableCount % 2 ?>;">
        <h3>ไม่เจอเครื่องที่ต้องการ?</h3>
        <p>บอกชื่อเครื่องหรือรุ่นที่มองหา <span class="ue-nb">ทีมงานจะติดต่อกลับ</span></p>
        <a class="ue-btn ue-btn-light" href="index.php#inquiry" data-ask="" data-mode="request">แจ้งรุ่นที่ต้องการ</a>
      </div>
    </div>

    <div class="ue-none" id="ueNone" role="status" hidden>
      <h3 id="ueNoneTitle"></h3>
      <p>ลองใช้คำที่สั้นลง หรือแจ้งรุ่นที่ต้องการไว้ให้ทีมงานติดต่อกลับ</p>
      <div>
        <a class="ue-btn ue-btn-dark" id="ueNoneAsk" href="index.php#inquiry" data-ask="" data-mode="request">แจ้งรุ่นที่ต้องการ</a>
        <button type="button" class="ue-btn ue-btn-line" id="ueReset">ดูเครื่องทั้งหมด</button>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($sold): ?>
<section class="ue-sold">
  <div class="ue-wrap">
    <h2 class="ue-h2">เครื่องที่ขายไปแล้ว</h2>
    <p>สนใจรุ่นเดียวกัน แจ้งทีมงานไว้ได้</p>
    <ul class="ue-sold-list">
      <?php foreach (array_slice($sold, 0, 6) as $p) { echo ueSoldItem($p); } ?>
    </ul>
    <?php if (count($sold) > 6): ?>
      <details>
        <summary>ดูเครื่องที่ขายไปแล้วอีก <?= count($sold) - 6 ?> เครื่อง</summary>
        <ul class="ue-sold-list">
          <?php foreach (array_slice($sold, 6) as $p) { echo ueSoldItem($p); } ?>
        </ul>
      </details>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="ue-why">
  <div class="ue-wrap ue-why-grid">
    <div class="ue-why-contact">
      <h2 class="ue-h2"><?= h(ueText('why_heading', 'ทำไมต้อง SURE')) ?></h2>
      <p>มีคำถามก่อนตัดสินใจ คุยกับทีมงานได้โดยตรง</p>
      <div>
        <a class="ue-btn ue-btn-dark" href="<?= h($phoneHref) ?>">โทร <?= h($phone) ?></a>
        <a class="ue-btn ue-btn-line" href="mailto:<?= h($email) ?>"><?= h($email) ?></a>
      </div>
    </div>
    <ul>
      <li><strong><?= h(ueText('why_1_title', 'มาตรฐาน')) ?></strong><span><?= h(ueText('why_1_body', 'ตรวจสอบคุณภาพทุกชิ้นตามมาตรฐานสากล')) ?></span></li>
      <li><strong><?= h(ueText('why_2_title', 'ราคายุติธรรม')) ?></strong><span><?= h(ueText('why_2_body', 'ประเมินราคาโปร่งใส คุ้มค่าทุกการลงทุน')) ?></span></li>
      <li><strong><?= h(ueText('why_3_title', 'บริการรวดเร็ว')) ?></strong><span><?= h(ueText('why_3_body', 'ทีมงานดูแลและตอบกลับอย่างรวดเร็วทันใจ')) ?></span></li>
      <li><strong><?= h(ueText('why_4_title', 'ซื่อสัตย์โปร่งใส')) ?></strong><span><?= h(ueText('why_4_body', 'ดำเนินธุรกิจด้วยความจริงใจตรวจสอบได้')) ?></span></li>
    </ul>
  </div>
</section>

</div>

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

  /* ตู้โชว์ */
  var win = byId('ueWindow');
  var slides = win ? all('.ue-slide', win) : [];
  if (slides.length > 1) {
    var thumbs = all('.ue-thumb');
    var current = 0;
    var show = function (i) {
      current = (i + slides.length) % slides.length;
      slides.forEach(function (s, n) { s.classList.toggle('is-active', n === current); });
      thumbs.forEach(function (t, n) { t.setAttribute('aria-pressed', n === current ? 'true' : 'false'); });
    };
    thumbs.forEach(function (t, n) { t.addEventListener('click', function () { show(n); }); });
    all('[data-step]', win).forEach(function (b) {
      b.addEventListener('click', function () { show(current + Number(b.getAttribute('data-step'))); });
    });
    var startX = 0, startY = 0;
    win.addEventListener('touchstart', function (e) {
      startX = e.changedTouches[0].clientX; startY = e.changedTouches[0].clientY;
    }, { passive: true });
    win.addEventListener('touchend', function (e) {
      var dx = e.changedTouches[0].clientX - startX, dy = e.changedTouches[0].clientY - startY;
      if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.5) { show(current + (dx < 0 ? 1 : -1)); }
    }, { passive: true });
  }

  /* ค้นหาและกรองยี่ห้อ */
  var tools = byId('ueTools');
  if (tools) {
    var search = byId('ueSearch'), grid = byId('ueGrid'), none = byId('ueNone'), request = byId('ueRequest');
    var cards = all('.ue-card', grid), brandBtns = all('.ue-brand', tools), brand = '';
    var apply = function () {
      var words = search.value.toLowerCase().split(/\s+/).filter(Boolean), shown = 0;
      cards.forEach(function (c) {
        var text = c.getAttribute('data-search');
        var ok = (!brand || c.getAttribute('data-brand') === brand) && words.every(function (w) { return text.indexOf(w) !== -1; });
        c.hidden = !ok;
        if (ok) { shown++; }
      });
      grid.hidden = shown === 0;
      request.style.setProperty('--fill3', 3 - shown % 3);
      request.style.setProperty('--fill2', 2 - shown % 2);
      none.hidden = shown !== 0;
      if (shown === 0) {
        byId('ueNoneTitle').textContent = 'ไม่พบเครื่องที่ตรงกับ “' + search.value.trim() + '”';
        byId('ueNoneAsk').setAttribute('data-ask', search.value.trim());
      }
    };
    var setBrand = function (value) {
      brand = value;
      brandBtns.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-brand') === value ? 'true' : 'false'); });
      apply();
    };
    brandBtns.forEach(function (b) { b.addEventListener('click', function () { setBrand(b.getAttribute('data-brand')); }); });
    search.addEventListener('input', apply);
    byId('ueReset').addEventListener('click', function () { search.value = ''; setBrand(''); search.focus(); });
    tools.hidden = false;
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
    document.documentElement.style.overflow = 'hidden';
    dialog.showModal();
    (isRequest && !productInput.value ? productInput : nameInput).focus();
  }

  document.addEventListener('click', function (e) {
    var link = e.target.closest ? e.target.closest('[data-ask]') : null;
    if (link && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); openDialog(link); }
  });
  byId('ueClose').addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('mousedown', function (e) { if (e.target === dialog) { dialog.close(); } });
  dialog.addEventListener('close', function () { document.documentElement.style.overflow = ''; });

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
