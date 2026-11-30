/* SmartQueue service worker: Web Push (VAPID) จากเซิร์ฟเวอร์ + เปิดหน้าคิวเมื่อแตะแจ้งเตือน */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));

self.addEventListener('push', e => {
  let d = { title: 'SmartQueue', body: 'มีการอัปเดตคิว', url: './', tag: 'sq' };
  try { d = Object.assign(d, e.data ? e.data.json() : {}); } catch (err) {}
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const focused = wins.find(w => w.focused && w.visibilityState === 'visible');
    // หน้าคิวเปิดอยู่ตรงหน้า: ให้หน้าเว็บแสดงเอง (ไม่เด้งซ้ำ)
    if (focused) { focused.postMessage({ type: 'sq-push', ...d }); return; }
    await self.registration.showNotification(d.title, {
      body: d.body, tag: d.tag, renotify: true, requireInteraction: d.title.startsWith('🔔'),
      icon: 'images/icon-512.png', badge: 'images/icon-512.png', vibrate: [300, 150, 300, 150, 600],
      data: { url: d.url },
    });
  })());
});

self.addEventListener('notificationclick', e => {
  e.notification.close();
  const url = (e.notification.data && e.notification.data.url) || './';
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const same = wins.find(w => w.url === url) || wins[0];
    if (same) { await same.focus(); if (same.url !== url && 'navigate' in same) same.navigate(url); return; }
    await self.clients.openWindow(url);
  })());
});
