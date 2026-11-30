/* SmartQueue service worker: แสดงแจ้งเตือน + เปิดหน้าคิวเมื่อแตะแจ้งเตือน
 * (Web Push จากเซิร์ฟเวอร์ผ่าน VAPID จะเพิ่ม handler 'push' ในเฟสถัดไป) */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('notificationclick', e => {
  e.notification.close();
  e.waitUntil(self.clients.matchAll({ type: 'window' }).then(list => list.length ? list[0].focus() : self.clients.openWindow('./')));
});
self.addEventListener('push', e => {
  const d = e.data ? e.data.json() : { title: 'SmartQueue', body: 'มีการอัปเดตคิว' };
  e.waitUntil(self.registration.showNotification(d.title, { body: d.body, tag: 'sq', renotify: true }));
});
