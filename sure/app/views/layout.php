<?php
$u = current_user();
$r = (string) ($_GET['r'] ?? 'home');
$mod = explode('.', $r)[0];
$view = can_view_sure();
$mgr = is_manager();
$gm = is_gm();
// [route, ชื่อเมนู, แสดงเมื่อ, ไอคอน]
$nav = [
    '' => [
        ['home', 'หน้าแรก', true, 'home'],
    ],
    'SURE' => [
        ['search', 'ค้นหา', true, 'search'],
        ['customers', 'ลูกค้า', $view, 'users'],
        ['branches', 'สาขา', $view, 'building'],
        ['followups', 'ติดตามลูกค้า', $view, 'chat'],
        ['devices', 'เครื่อง', $view, 'device'],
        ['sales', 'การขาย', $view, 'tag'],
        ['payments', 'รับชำระเงิน', $view, 'card'],
        ['services', 'บริการ', $view, 'wrench'],
        ['ma', 'นัด MA', can_ma(), 'calendar'],
    ],
    'เครื่องมือสอง' => [
        ['catalog', 'แคตตาล็อกเครื่อง', can_view_inspect(), 'device'],
        ['demand', 'ความต้องการลูกค้า', can_view_inspect(), 'chat'],
        ['inspect', 'งาน Inspect', can_edit_inspect(), 'clipboard'],
        ['secost', 'Cost sheet (Service Engineer)', can_se_cost(), 'wrench'],
        ['cost', 'Cost sheet', can_cost(), 'calc'],
    ],
    'HR' => [
        ['hr', 'ภาพรวมของฉัน', true, 'user'],
        ['hr.tasks', 'งาน & ปฏิทิน', true, 'calendar'],
        ['hr.leave', 'การลา', $u['role'] === ROLE_EMPLOYEE || $gm, 'sun'],
        ['hr.employee', 'ข้อมูลพนักงาน', true, 'idcard'],
        ['hr.team', 'ภาพรวมทุกคน (GM)', $gm, 'team'],
    ],
    'Manager' => [
        ['dashboard', 'สรุป', $mgr, 'chart'],
        ['profit', 'กำไรรายการขาย', $mgr, 'trend'],
        ['costs', 'ต้นทุนเครื่อง', $mgr, 'coins'],
    ],
    'ระบบ' => [
        ['settings', 'รายการตัวเลือก & ค่าตั้งต้น', $view, 'sliders'],
        ['export', 'Export', $view, 'download'],
        ['users', 'บัญชีผู้ใช้', $mgr, 'usercog'],
        ['gm', 'ผู้ใช้ออนไลน์ (GM)', $gm, 'pulse'],
        ['line', 'ตั้งค่า LINE (GM)', $gm && line_feature(), 'message'],
        ['settings.sure', 'ตั้งค่า SURE (GM)', $gm, 'usercog'],
        ['cost.settings', 'ตั้งค่าเครื่องมือสอง (GM)', $gm, 'gear'],
    ],
];
// เมนูที่ตรงกับหน้าปัจจุบัน: route เต็มก่อน แล้วค่อยเทียบโมดูล
$routeOnly = preg_replace('/[^a-z_.].*$/', '', $r);
$allRoutes = [];
foreach ($nav as $items) foreach ($items as $it) $allRoutes[] = $it[0];
$active = in_array($routeOnly, $allRoutes, true) ? $routeOnly : (in_array($mod, $allRoutes, true) ? $mod : '');
$unread = unread_count();
// 2.13: หัวหน้า (page-head) ทุกหน้ามีไอคอนเดียวกับเมนู — หน้าตาเดียวกันทั้งคอมพิวเตอร์และแอป
$pageIcon = null;
foreach ($nav as $items) foreach ($items as $it) if ($it[0] === $active) $pageIcon = $it[3];
$pageIcon = ['notifications' => 'bell', 'hr.holidays' => 'flag', 'search' => 'search', 'gm' => 'pulse', 'line' => 'message'][$routeOnly] ?? $pageIcon ?? ['notifications' => 'bell', 'ma' => 'calendar', 'inspect' => 'clipboard', 'cost' => 'calc', 'secost' => 'wrench', 'hr' => 'user'][$mod] ?? null;
if ($pageIcon) $content = preg_replace('#<div class="page-head">#', '<div class="page-head has-ic"><span class="ph-ic" aria-hidden="true">' . icon($pageIcon) . '</span>', $content, 1);
?><!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($title ?? '') ? $title . ' · ' : '') ?><?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<?= pwa_head() ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
</head>
<body data-live-url="<?= e(url('live')) ?>" data-live-every="<?= (int) max(5, (int) config('live_poll_seconds', 20)) ?>" data-live-last="<?= live_last_notification() ?>"
      data-live-fp="<?= e((string) live_fingerprint($r)) ?>" data-notif-open="<?= e(url('notifications.open')) ?>"
      data-sw="sw.js"<?php if (push_supported()): ?> data-push-key="<?= e(push_public_key()) ?>" data-push-sub="<?= e(url('push.subscribe')) ?>" data-push-unsub="<?= e(url('push.unsubscribe')) ?>" data-push-test="<?= e(url('push.test')) ?>" data-push-user="<?= e(substr(hash('sha256', current_user_id() . '|' . APP_DB_ID), 0, 16)) ?>"<?php endif; ?>>
<div class="toasts" aria-live="polite"></div>
<svg class="sprite" width="0" height="0" aria-hidden="true">
  <symbol id="i-home" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M5.5 9.6 12 4.4l6.5 5.2v10.9h-13z"/><path d="M3.5 10.5 12 3.5l8.5 7"/><path d="M5.5 9v11.5h13V9"/><path d="M10 20.5v-6h4v6"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="11" cy="11" r="6.5"/><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></symbol>
  <symbol id="i-users" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="9" cy="8.5" r="3.5"/><path fill="currentColor" fill-opacity=".16" stroke="none" d="M2.5 20a6.5 6.5 0 0 1 13 0z"/><circle cx="9" cy="8.5" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M15.5 5.2a3.5 3.5 0 0 1 0 6.6"/><path d="M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/></symbol>
  <symbol id="i-building" viewBox="0 0 24 24"><rect fill="currentColor" fill-opacity=".16" stroke="none" x="4.5" y="3" width="15" height="18" rx="1.5"/><rect x="4.5" y="3" width="15" height="18" rx="1.5"/><path d="M8.5 7h1.5M14 7h1.5M8.5 11h1.5M14 11h1.5M8.5 15h1.5M14 15h1.5"/><path d="M10.5 21v-3h3v3"/></symbol>
  <symbol id="i-chat" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M4 5h16v11H9.5L4 20z"/><path d="M4 5h16v11H9.5L4 20z"/><path d="M8 9.5h8M8 12.5h5"/></symbol>
  <symbol id="i-device" viewBox="0 0 24 24"><rect fill="currentColor" fill-opacity=".16" stroke="none" x="3" y="4" width="18" height="12" rx="1.5"/><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8.5 20h7M12 16v4"/><path d="M10 10h4M12 8v4"/></symbol>
  <symbol id="i-tag" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M3.5 3.5h8l9 9-8 8-9-9z"/><path d="M3.5 3.5h8l9 9-8 8-9-9z"/><circle cx="8" cy="8" r="1.4"/></symbol>
  <symbol id="i-card" viewBox="0 0 24 24"><rect fill="currentColor" fill-opacity=".16" stroke="none" x="2.5" y="5" width="19" height="14" rx="2"/><rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6.5 15h4"/></symbol>
  <symbol id="i-wrench" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M14.7 3.6a5 5 0 0 0-5.6 6.9L3.5 16.1a2 2 0 0 0 2.9 2.9l5.6-5.6a5 5 0 0 0 6.9-5.6l-3 3-2.6-.7-.7-2.6z"/><path d="M14.7 3.6a5 5 0 0 0-5.6 6.9L3.5 16.1a2 2 0 0 0 2.9 2.9l5.6-5.6a5 5 0 0 0 6.9-5.6l-3 3-2.6-.7-.7-2.6z"/></symbol>
  <symbol id="i-clipboard" viewBox="0 0 24 24"><rect fill="currentColor" fill-opacity=".16" stroke="none" x="5" y="4.5" width="14" height="16.5" rx="2"/><rect x="5" y="4.5" width="14" height="16.5" rx="2"/><path d="M9 4.5V3h6v1.5"/><path d="m9 13 2 2 4-4.5"/></symbol>
  <symbol id="i-calc" viewBox="0 0 24 24"><rect fill="currentColor" fill-opacity=".16" stroke="none" x="5" y="3" width="14" height="18" rx="2"/><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.5 7h7"/><path d="M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01M8.5 15h.01M12 15h.01M15.5 15h.01M8.5 18h.01M12 18h.01M15.5 18h.01"/></symbol>
  <symbol id="i-user" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="12" cy="8" r="4"/><path fill="currentColor" fill-opacity=".16" stroke="none" d="M4.5 20.5a7.5 7.5 0 0 1 15 0z"/><circle cx="12" cy="8" r="4"/><path d="M4.5 20.5a7.5 7.5 0 0 1 15 0"/></symbol>
  <symbol id="i-calendar" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M3.5 7a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2v3h-17z"/><rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01"/></symbol>
  <symbol id="i-sun" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="12" cy="12" r="4"/><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M2.5 12h2M19.5 12h2M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/></symbol>
  <symbol id="i-phone" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M5 4h3.5l1.8 4.3-2.3 1.4a11 11 0 0 0 6.3 6.3l1.4-2.3L20 15.5V19a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1z"/><path d="M5 4h3.5l1.8 4.3-2.3 1.4a11 11 0 0 0 6.3 6.3l1.4-2.3L20 15.5V19a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1z"/></symbol>
  <symbol id="i-edit" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M15.5 4.5l4 4L9 19H5v-4z"/><path d="M15.5 4.5l4 4L9 19H5v-4z"/><path d="M13 7l4 4"/></symbol>
  <symbol id="i-plus" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="12" cy="12" r="9"/><path d="M12 7.5v9M7.5 12h9"/></symbol>
  <symbol id="i-flag" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M6 4.5h11.5l-2.5 4 2.5 4H6z"/><path d="M6 21V4.5h11.5l-2.5 4 2.5 4H6"/></symbol>
  <symbol id="i-idcard" viewBox="0 0 24 24"><rect fill="currentColor" fill-opacity=".16" stroke="none" x="3" y="5" width="18" height="14" rx="2"/><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2.2"/><path d="M5.8 16a3.4 3.4 0 0 1 6.4 0M14.5 10h4M14.5 13.5h3"/></symbol>
  <symbol id="i-team" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="8" cy="9" r="3"/><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="16" cy="9" r="3"/><circle cx="8" cy="9" r="3"/><circle cx="16" cy="9" r="3"/><path d="M2.5 19.5a5.5 5.5 0 0 1 11 0M10.5 19.5a5.5 5.5 0 0 1 11 0"/></symbol>
  <symbol id="i-chart" viewBox="0 0 24 24"><rect fill="currentColor" fill-opacity=".16" stroke="none" x="5.5" y="11" width="3" height="7" rx="1"/><rect fill="currentColor" fill-opacity=".16" stroke="none" x="10.5" y="5.5" width="3" height="12.5" rx="1"/><rect fill="currentColor" fill-opacity=".16" stroke="none" x="15.5" y="8.5" width="3" height="9.5" rx="1"/><path d="M3.5 20.5h17"/><path d="M7 17v-5M12 17V6.5M17 17v-8"/></symbol>
  <symbol id="i-trend" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M3.5 17 9.5 11l4 4 7-7v12.5h-17z"/><path d="m3.5 17 6-6 4 4 7-7"/><path d="M15 8h5.5v5.5"/></symbol>
  <symbol id="i-coins" viewBox="0 0 24 24"><ellipse fill="currentColor" fill-opacity=".16" stroke="none" cx="9" cy="7" rx="5.5" ry="2.8"/><ellipse cx="9" cy="7" rx="5.5" ry="2.8"/><path d="M3.5 7v4.5c0 1.5 2.5 2.8 5.5 2.8s5.5-1.3 5.5-2.8V7"/><path d="M9.5 16.8c.9 1.2 3 2 5.5 2 3 0 5.5-1.3 5.5-2.8v-4.5c0-1.4-2.1-2.6-4.9-2.8"/></symbol>
  <symbol id="i-sliders" viewBox="0 0 24 24"><path d="M4 6.5h9M18 6.5h2M4 12h3M11 12h9M4 17.5h11M19 17.5h1"/><circle cx="15.5" cy="6.5" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="17.5" r="2"/></symbol>
  <symbol id="i-download" viewBox="0 0 24 24"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 20h14"/></symbol>
  <symbol id="i-usercog" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="9.5" cy="8" r="3.8"/><circle cx="9.5" cy="8" r="3.8"/><path d="M2.5 20.5a7 7 0 0 1 10.5-6"/><circle cx="17.5" cy="17" r="2.3"/><path d="M17.5 13v1.7M17.5 19.3V21M13.5 17h1.7M19.8 17h1.7"/></symbol>
  <symbol id="i-pulse" viewBox="0 0 24 24"><path d="M3 12h4l2.5-6.5 5 13L17 12h4"/></symbol>
  <symbol id="i-message" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M12 4.5c4.7 0 8.5 2.9 8.5 6.5s-3.8 6.5-8.5 6.5c-.9 0-1.7-.1-2.5-.3L5 19.5l.9-3.4C4.4 14.9 3.5 13 3.5 11c0-3.6 3.8-6.5 8.5-6.5z"/><path d="M12 4.5c4.7 0 8.5 2.9 8.5 6.5s-3.8 6.5-8.5 6.5c-.9 0-1.7-.1-2.5-.3L5 19.5l.9-3.4C4.4 14.9 3.5 13 3.5 11c0-3.6 3.8-6.5 8.5-6.5z"/></symbol>
  <symbol id="i-bell" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="8.5"/><path d="m8.5 12.2 2.4 2.4 4.6-5"/></symbol>
  <symbol id="i-upload" viewBox="0 0 24 24"><path d="M12 15.5v-11M7.5 9 12 4.5 16.5 9M5 20h14"/></symbol>
  <symbol id="i-camera" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity=".16" stroke="none" d="M4 8h3l1.8-2.5h6.4L17 8h3v11H4z"/><path d="M4 8h3l1.8-2.5h6.4L17 8h3v11H4z"/><circle cx="12" cy="13.3" r="3.3"/></symbol>
  <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></symbol>
  <symbol id="i-gear" viewBox="0 0 24 24"><circle fill="currentColor" fill-opacity=".16" stroke="none" cx="12" cy="12" r="5.5"/><circle cx="12" cy="12" r="3"/><path d="M12 2.8v2.6M12 18.6v2.6M5.5 5.5l1.9 1.9M16.6 16.6l1.9 1.9M2.8 12h2.6M18.6 12h2.6M5.5 18.5l1.9-1.9M16.6 7.4l1.9-1.9"/></symbol>
</svg>
<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
<div class="app">
  <aside class="sidebar">
    <div class="brand">
      <a href="<?= e(url('home')) ?>"><span class="logo"><?= logo_mark() ?></span><span class="wm"><?= e(APP_NAME) ?></span></a>
    </div>
    <nav>
      <?php foreach ($nav as $group => $items):
          $visible = array_filter($items, function ($it) { return $it[2]; });
          if (!$visible) continue; ?>
        <?php if ($group !== ''): ?><div class="nav-group"><?= e($group) ?></div><?php endif; ?>
        <?php foreach ($visible as $it): ?>
          <a href="<?= e(url($it[0])) ?>" class="<?= $active === $it[0] ? 'active' : '' ?>"><svg class="ic" aria-hidden="true"><use href="#i-<?= e($it[3]) ?>"></use></svg><span><?= e($it[1]) ?></span></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <a class="side-user" href="<?= e(url('hr.employee')) ?>"><?= avatar_html($u['id'], $u['name']) ?><span><b><?= e($u['name']) ?></b><small><?= e(role_name($u['role'], $u['is_gm'] === 1)) ?></small></span></a>
  </aside>
  <label for="nav-toggle" class="nav-backdrop" aria-hidden="true"></label>
  <div class="main">
    <header class="topbar">
      <label for="nav-toggle" class="hamburger" title="เมนู"><?= icon('menu') ?></label>
      <form class="topsearch" method="get" action="">
        <input type="hidden" name="r" value="search">
        <svg class="ic" aria-hidden="true"><use href="#i-search"></use></svg>
        <input type="search" name="q" value="" placeholder="<?= $view ? 'ค้นหา รหัส ชื่อ เบอร์โทร Serial' : 'ค้นหาเครื่อง / ความต้องการลูกค้า' ?>" aria-label="ค้นหา" enterkeyhint="search" autocomplete="off">
      </form>
      <a class="bell" href="<?= e(url('notifications')) ?>" title="แจ้งเตือน" aria-label="แจ้งเตือน <?= (int) $unread ?> รายการ"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22Zm7-6V11a7 7 0 0 0-5.5-6.84V3.5a1.5 1.5 0 0 0-3 0v.66A7 7 0 0 0 5 11v5l-2 2v1h18v-1l-2-2Z"/></svg><?php if ($unread): ?><span class="count"><?= $unread > 99 ? '99+' : (int) $unread ?></span><?php endif; ?></a>
      <div class="usermenu">
        <details>
          <summary><?= avatar_html($u['id'], $u['name']) ?><span class="uname"><?= e($u['name']) ?></span></summary>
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
<nav class="bottom-nav" aria-label="เมนูลัด">
  <a href="<?= e(url('home')) ?>" class="<?= $active === 'home' ? 'on' : '' ?>"><?= icon('home') ?><span>หน้าแรก</span></a>
  <a href="<?= e(url('hr.tasks')) ?>" class="<?= $active === 'hr.tasks' ? 'on' : '' ?>"><?= icon('calendar') ?><span>งาน</span></a>
  <a href="<?= e(url('search', ['mode' => 'all'])) ?>" class="bn-search<?= $mod === 'search' ? ' on' : '' ?>" data-search-open aria-label="ค้นหา"><span class="bn-fab"><?= icon('search') ?></span><span>ค้นหา</span></a>
  <a href="<?= e(url('notifications')) ?>" class="<?= $mod === 'notifications' ? 'on' : '' ?>"><?= icon('bell') ?><span>แจ้งเตือน</span><?php if ($unread): ?><b class="count"><?= $unread > 99 ? '99+' : (int) $unread ?></b><?php endif; ?></a>
  <label for="nav-toggle"><?= icon('menu') ?><span>เมนู</span></label>
</nav>
<?php
// 2.12: แผ่นค้นหา (มือถือ / แอปบนหน้าจอโฮม) — พิมพ์แล้วค้นหาทุกอย่าง หรือแตะหมวดเพื่อเปิดรายการพร้อมคำค้น
$sheetChips = [];
if ($view) {
    foreach (['C', 'B', 'D', 'S', 'V', 'A', 'P'] as $tk) $sheetChips[] = [tdef($tk)['route'], tdef($tk)['title'], table_icon($tk)];
}
if (can_view_inspect()) {
    $sheetChips[] = ['catalog', 'แคตตาล็อก', 'device'];
    $sheetChips[] = ['demand', 'ความต้องการลูกค้า', 'chat'];
}
if (can_ma()) $sheetChips[] = ['ma', 'นัด MA', 'calendar'];
if (can_edit_inspect()) $sheetChips[] = ['inspect', 'งาน Inspect', 'clipboard'];
?>
<div class="search-sheet" id="search-sheet" hidden>
  <div class="ss-backdrop" data-search-close></div>
  <div class="ss-panel" role="dialog" aria-modal="true" aria-label="ค้นหา">
    <form class="ss-form" method="get" action="">
      <input type="hidden" name="r" value="search">
      <div class="ss-box"><?= icon('search') ?><input type="search" name="q" placeholder="<?= $view ? 'รหัส ชื่อ เบอร์โทร Serial…' : 'ชื่อเครื่อง ยี่ห้อ รุ่น…' ?>" aria-label="คำค้นหา" enterkeyhint="search" autocomplete="off" data-search-input></div>
      <button type="button" class="ss-close" data-search-close>ปิด</button>
    </form>
    <div class="ss-label">เปิดหมวด <small>(พิมพ์คำค้นก่อน = ค้นในหมวดนั้น)</small></div>
    <nav class="ss-grid">
      <?php foreach ($sheetChips as [$route, $label, $ic]): ?><a href="<?= e(url($route)) ?>" data-search-chip><span class="ss-ic"><?= icon($ic) ?></span><span><?= e($label) ?></span></a><?php endforeach; ?>
    </nav>
  </div>
</div>
<script src="<?= e(asset('app.js')) ?>"></script>
</body>
</html>
