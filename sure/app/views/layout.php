<?php
$u = current_user();
$r = (string) ($_GET['r'] ?? 'home');
$mod = explode('.', $r)[0];
$view = can_view_sure();
$mgr = is_manager();
$gm = is_gm();
// [route, ชื่อเมนู, แสดงเมื่อ]
$nav = [
    '' => [
        ['home', 'หน้าแรก', true],
    ],
    'SURE' => [
        ['search', 'ค้นหา', $view],
        ['customers', 'ลูกค้า', $view],
        ['branches', 'สาขา', $view],
        ['followups', 'ติดตามลูกค้า', $view],
        ['devices', 'เครื่อง', $view],
        ['sales', 'การขาย', $view],
        ['payments', 'รับชำระเงิน', $view],
        ['services', 'บริการ', $view],
    ],
    'เครื่องมือสอง' => [
        ['inspect', 'งาน Inspect', can_view_inspect()],
        ['cost', 'Cost sheet', $mgr],
    ],
    'HR' => [
        ['hr', 'ภาพรวมของฉัน', true],
        ['hr.tasks', 'งาน & ปฏิทิน', true],
        ['hr.leave', 'การลา', true],
        ['hr.employee', 'ข้อมูลพนักงาน', true],
        ['hr.team', 'ภาพรวมทุกคน (GM)', $gm],
    ],
    'Manager' => [
        ['dashboard', 'สรุป', $mgr],
        ['profit', 'กำไรรายการขาย', $mgr],
        ['costs', 'ต้นทุนเครื่อง', $mgr],
    ],
    'ระบบ' => [
        ['settings', 'รายการตัวเลือก & ค่าตั้งต้น', $view],
        ['export', 'Export', $view],
        ['users', 'บัญชีผู้ใช้', $mgr],
        ['gm', 'ผู้ใช้ออนไลน์ (GM)', $gm],
        ['line', 'ตั้งค่า LINE (GM)', $gm && line_feature()],
        ['cost.settings', 'ตั้งค่าเครื่องมือสอง (GM)', $gm],
    ],
];
// เมนูที่ตรงกับหน้าปัจจุบัน: route เต็มก่อน แล้วค่อยเทียบโมดูล
$routeOnly = preg_replace('/[^a-z_.].*$/', '', $r);
$allRoutes = [];
foreach ($nav as $items) foreach ($items as $it) $allRoutes[] = $it[0];
$active = in_array($routeOnly, $allRoutes, true) ? $routeOnly : (in_array($mod, $allRoutes, true) ? $mod : '');
$unread = unread_count();
?><!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($title ?? '') ? $title . ' · ' : '') ?><?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
</head>
<body data-live-url="<?= e(url('live')) ?>" data-live-every="<?= (int) max(5, (int) config('live_poll_seconds', 20)) ?>" data-live-last="<?= live_last_notification() ?>"
      data-live-fp="<?= e((string) live_fingerprint($r)) ?>" data-notif-open="<?= e(url('notifications.open')) ?>">
<div class="toasts" aria-live="polite"></div>
<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
<div class="app">
  <aside class="sidebar">
    <div class="brand">
      <a href="<?= e(url('home')) ?>"><span class="logo">S</span><span><?= e(APP_NAME) ?><small>ลูกค้า · เครื่อง · การขาย · บริการ</small></span></a>
    </div>
    <nav>
      <?php foreach ($nav as $group => $items):
          $visible = array_filter($items, function ($it) { return $it[2]; });
          if (!$visible) continue; ?>
        <?php if ($group !== ''): ?><div class="nav-group"><?= e($group) ?></div><?php endif; ?>
        <?php foreach ($visible as $it): ?>
          <a href="<?= e(url($it[0])) ?>" class="<?= $active === $it[0] ? 'active' : '' ?>"><?= e($it[1]) ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
  </aside>
  <label for="nav-toggle" class="nav-backdrop" aria-hidden="true"></label>
  <div class="main">
    <header class="topbar">
      <label for="nav-toggle" class="hamburger" title="เมนู">☰</label>
      <?php if ($view): ?>
      <form class="topsearch" method="get" action="">
        <input type="hidden" name="r" value="search">
        <input type="search" name="code" value="" placeholder="ค้นหา: รหัสเครื่อง (SURE26001) หรือ รหัสลูกค้า (SURE001)" aria-label="ค้นหา">
      </form>
      <?php endif; ?>
      <a class="bell" href="<?= e(url('notifications')) ?>" title="แจ้งเตือน" aria-label="แจ้งเตือน <?= (int) $unread ?> รายการ"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22Zm7-6V11a7 7 0 0 0-5.5-6.84V3.5a1.5 1.5 0 0 0-3 0v.66A7 7 0 0 0 5 11v5l-2 2v1h18v-1l-2-2Z"/></svg><?php if ($unread): ?><span class="count"><?= $unread > 99 ? '99+' : (int) $unread ?></span><?php endif; ?></a>
      <div class="usermenu">
        <details>
          <summary><span class="avatar"><?= e(mb_substr($u['name'], 0, 1)) ?></span><span class="uname"><?= e($u['name']) ?></span></summary>
          <div class="menu">
            <div class="menu-head"><?= e($u['name']) ?><small><?= e(role_name($u['role'], $u['is_gm'] === 1)) ?></small></div>
            <a href="<?= e(url('hr.employee')) ?>"><?= line_feature() ? 'ข้อมูลของฉัน & LINE' : 'ข้อมูลของฉัน' ?></a>
            <a href="<?= e(url('auth.password')) ?>">เปลี่ยนรหัสผ่าน</a>
            <form method="post" action="<?= e(url('auth.logout')) ?>"><?= csrf_field() ?><button type="submit">ออกจากระบบ</button></form>
          </div>
        </details>
      </div>
    </header>
    <main class="content">
      <?php foreach (take_flashes() as $f): ?>
        <div class="flash <?= e($f['type']) ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<script src="<?= e(asset('app.js')) ?>"></script>
</body>
</html>
