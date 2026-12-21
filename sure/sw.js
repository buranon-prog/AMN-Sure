// AMN SURE — Service Worker: รับแจ้งเตือน (Web Push) แล้วเด้งบนเครื่อง · กดแล้วเปิดหน้าที่เกี่ยวข้อง
// ไม่เก็บหน้าเว็บไว้ในเครื่อง (ข้อมูลภายในบริษัท — โหลดจากเซิร์ฟเวอร์ทุกครั้ง)
'use strict';
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });

function safeUrl(u) {
  try {
    var url = new URL(u || './', self.registration.scope);
    return url.origin === self.location.origin ? url.href : self.registration.scope;
  } catch (e) { return self.registration.scope; }
}

self.addEventListener('push', function (event) {
  var d = {};
  try { d = event.data ? event.data.json() : {}; } catch (e) { d = { body: event.data ? event.data.text() : '' }; }
  var jobs = [self.registration.showNotification(String(d.title || 'AMN SURE'), {
    body: String(d.body || ''),
    icon: 'assets/icons/icon-192.png',
    badge: 'assets/icons/badge-96.png',
    tag: String(d.tag || 'sure'),
    renotify: true,
    lang: 'th',
    data: { url: safeUrl(d.url) }
  })];
  // ตัวเลขบนไอคอนแอป (iOS 16.4+ / Android / คอม) = แจ้งเตือนที่ยังไม่อ่าน
  if (typeof d.badge === 'number' && self.navigator && 'setAppBadge' in self.navigator) {
    jobs.push(d.badge > 0 ? self.navigator.setAppBadge(d.badge) : self.navigator.clearAppBadge());
  }
  event.waitUntil(Promise.all(jobs).catch(function () {}));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = safeUrl(event.notification.data && event.notification.data.url);
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (var i = 0; i < list.length; i++) {
      var c = list[i];
      if (c.url.indexOf(self.registration.scope) === 0 && 'focus' in c) {
        return ('navigate' in c ? c.navigate(url) : Promise.resolve(c)).then(function (w) { return (w || c).focus(); });
      }
    }
    return self.clients.openWindow(url);
  }));
});
