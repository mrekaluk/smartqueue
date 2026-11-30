# SmartQueue — ระบบเรียกคิว Paperless (Yii2 Advanced + MySQL/MariaDB)

ระบบเรียกคิวโครงการนำร่อง 3 จุด ได้แก่ คลินิกตรวจโรคเด็ก, ตรวจสุขภาพเด็กดี และห้องการเงิน
รายละเอียดการออกแบบอยู่ใน [docs/executive-presentation.html](docs/executive-presentation.html)

## โครงสร้าง

| แอป | หน้าที่ |
|---|---|
| `common/` | Models, `QueueService` (กฎคิว/เขียน), `BoardService` (อ่าน), `QrToken`, `NameMasker`, HIS adapter, ธีม Liquid Glass |
| `frontend/` | จอทีวี `display/index` และหน้าผู้ปกครอง (PWA) `q/view` เป็นส่วนสาธารณะ ไม่มีล็อกอิน |
| `backend/` | หน้าจอเรียกคิวของเจ้าหน้าที่ `station/*` และใบนำทางทดสอบ `slip/*` |
| `console/` | Migration และ `seed/master`, `seed/demo` |

## เริ่มใช้งาน (dev)

```bash
composer install
php init --env=Development
php yii migrate
php yii seed/master
php yii seed/demo
```

- ค่าฐานข้อมูลอยู่ใน `common/config/main-local.php` (ค่า dev ใช้ unix socket ของ MariaDB ในนามผู้ใช้ OS โดยไม่เก็บรหัสผ่าน)
- `qrSecret` อยู่ใน `common/config/params-local.php` ต้องตั้งเป็นค่าสุ่มยาว ๆ ในเครื่องจริง
- บัญชีทดสอบ: `admin`, `nurse`, `doctor`, `cashier`, `exec` ส่วนรหัสผ่าน dev ดูได้ที่ `SeedController::DEV_PASSWORD`
- `seed/demo` สร้าง Visit ของ "วันนี้" ต้องรันใหม่ทุกวันที่ทดสอบ (เมื่อ `his.driver` = `local`)
- ทดสอบกับ HOSxP จำลอง: ตั้ง `'his.driver' => 'hosxp'` ใน `common/config/params-local.php` แล้วรัน `php yii his/mock-seed` ทุกวันที่ทดสอบ

| หน้า | URL (nginx เครื่อง dev) |
|---|---|
| เจ้าหน้าที่ | http://localhost/smartqueue/backend/web/index.php |
| ลิงก์จอทีวีทุกจุด | http://localhost/smartqueue/frontend/web/index.php |
| จอทีวีคลินิกเด็ก | `…/frontend/web/index.php?r=display/index&p=PED` (`WCC`, `FIN`) |

## เชื่อม HOSxP

SmartQueue อ่านจาก HOSxP แบบ read-only เฉพาะตาราง `ovst` และ `patient` แล้วคัดลอกชื่อ วันเกิด และ VN มาเก็บตอนเข้าคิว
ไม่เขียนกลับ HOSxP และไม่ดึงเลขบัตรประชาชนหรือข้อมูลการรักษา

1. ให้ DBA สร้าง user อ่านอย่างเดียว (จำกัด IP เครื่อง SmartQueue):
   ```sql
   CREATE USER 'smartqueue_ro'@'10.0.0.50' IDENTIFIED BY '<รหัสยาวสุ่ม>';
   GRANT SELECT ON hos.ovst TO 'smartqueue_ro'@'10.0.0.50';
   GRANT SELECT ON hos.patient TO 'smartqueue_ro'@'10.0.0.50';
   ```
   ถ้าใช้ replica/slave ของ HOSxP ได้ ให้ชี้ไปที่ replica เพื่อไม่กระทบเครื่องหลัก
2. ตั้ง component `hosxp` ใน `common/config/main-local.php` (ตัวอย่างอยู่ใน `environments/prod`) ฐานที่เป็น tis620 ให้ใช้ `charset => 'utf8'`
3. ตั้ง `'his.driver' => 'hosxp'` ใน `common/config/params-local.php` (และ `his.hnLength` ถ้า HN ไม่ใช่ 9 หลัก)
4. ตรวจ: `php yii his/check` แล้ว `php yii his/check <VN หรือ HN>` (ชื่อแสดงแบบปิดบัง)

| พฤติกรรม | รายละเอียด |
|---|---|
| สแกน Barcode ใบนำทาง HOSxP | อ่าน VN 12 หลัก (`ovst.vn`) ได้ทันที |
| พิมพ์ HN | เติม 0 หน้าให้ครบ `his.hnLength` และเลือก Visit ล่าสุดของวันนี้ |
| Visit ไม่ใช่วันนี้ | ปฏิเสธ |
| HOSxP ล่ม/ช้าเกิน 3 วินาที | คนที่เข้าคิวไปแล้ววันนี้ใช้ข้อมูลที่เก็บไว้ต่อได้ คนใหม่ได้ข้อความ "เชื่อมต่อ HOSxP ไม่ได้" และบันทึก error ไว้ใน log |
| ป้องกันการเขียน | ใช้ user ที่มีแค่ SELECT และสั่ง `SET SESSION TRANSACTION READ ONLY` ทุกครั้งที่เชื่อมต่อ |

`his/mock-seed` สร้างฐานจำลองที่ใช้ชื่อตาราง/คอลัมน์แบบ HOSxP (`console/data/hosxp-mock-schema.sql`)
และยอมทำงานเฉพาะฐานที่ชื่อลงท้าย `_dev` หรือ `_test`

## Realtime (Centrifugo + Redis)

```text
QueueService ──commit──▶ Centrifugo HTTP API ──▶ WebSocket ──▶ ทีวี / เจ้าหน้าที่ / มือถือ ──▶ ดึง JSON เดิม
                         (engine + history = Redis)
```

- หลังทุก transaction ของคิว เซิร์ฟเวอร์ส่งสัญญาณเข้า channel `point:<CODE>` เช่น `{"p":"PED","v":15,"a":"call"}`
  สัญญาณมีแค่รหัสจุด เลข version และชื่อการกระทำ ไม่มีชื่อหรือ VN ผู้ป่วย client ได้รับแล้วดึงข้อมูลผ่าน endpoint เดิม
- ส่งหลัง commit เท่านั้น (transaction ที่ rollback จะไม่ส่ง) เปิด/ปิดห้องส่งสัญญาณ `room` ด้วย
- client เชื่อมด้วย connection JWT (HS256) ที่ระบุ channel ไว้ใน token จึง subscribe channel อื่นเองไม่ได้
  ทีวีและเจ้าหน้าที่ได้แค่จุดของตัวเอง มือถือได้ทุกจุดเพราะผู้ป่วยย้ายจุดระหว่างวัน และดึงข้อมูลแบบสุ่มหน่วง 0–1.5 วินาทีเพื่อกระจายโหลด
- **Centrifugo ล่มไม่กระทบงาน:** publish ล้มเหลวแค่บันทึก warning (เชื่อมไม่ได้ภายใน 0.5 วินาที) และ client กลับไป polling ทุก 3 วินาที
  ระหว่างเชื่อม realtime อยู่ client ยัง poll ทุก 30 วินาทีกันพลาด
- centrifuge-js 5.8.0 (MIT) เก็บไว้ใน `common/assets/liquid/js/vendor/` ทีวีจึงไม่ต้องใช้อินเทอร์เน็ต

เริ่มใช้งาน:

```bash
# 1) สุ่ม secret 2 ค่าใส่ common/config/params-local.php: centrifugo.enabled = true, centrifugo.apiKey, centrifugo.hmacSecret
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
# 2) สร้าง docker/centrifugo/centrifugo.env (มี secret, ไม่อยู่ใน git) แล้วเปิด Redis + Centrifugo
php yii realtime/config
docker compose -f docker/docker-compose.yml up -d
# 3) ตรวจ
php yii realtime/check
```

Production: ให้ nginx proxy WebSocket ที่ origin เดียวกับหน้าเว็บ แล้วตั้ง `centrifugo.wsUrl = '/connection/websocket'`,
`centrifugo.apiUrl = 'http://centrifugo:8000'` และ `centrifugo.allowedOrigins` ให้ตรงกับโดเมนจริง

```nginx
location /connection/websocket {
    proxy_pass http://centrifugo:8000;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
    proxy_read_timeout 3600s;
}
location /api { deny all; }   # HTTP API ใช้จากเซิร์ฟเวอร์ PHP ภายในเท่านั้น
```

## ทดสอบ

```bash
php yii_test migrate --interactive=0
mysql -e 'CREATE DATABASE IF NOT EXISTS hosxp_test'   # ฐานจำลองสำหรับ HosxpAdapterTest
vendor/bin/codecept run Unit -c common
vendor/bin/codecept run Functional -c frontend
vendor/bin/codecept run -c backend
```

## กฎสำคัญที่ทำแล้ว (มี unit test)

- ออกเลขคิวแบบ atomic ด้วย `INSERT … ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no+1)` ซึ่งรีเซ็ตเองทุกวัน
- สแกน VN เดิมที่จุดเดิมจะได้คิวเดิม เข้าคิวได้ด้วย VN, HN หรือ QR (URL ที่มี token)
- ลำดับคิว: priority ก่อน แล้วตามเวลาเข้าคิว เด็กอายุ < 1 ปีได้ priority อัตโนมัติ
- ห้องใดว่างก็กด "เรียกถัดไป" ได้ (คิวกลาง) หรือส่งต่อระบุห้องได้
- เรียกซ้ำได้ ≤ 3 ครั้ง ข้ามแล้วกลับมาจะแทรกเป็นลำดับถัดไป พัก/Lab แล้วกลับเข้าห้องเดิม
- กดเสร็จสิ้นแล้วสร้างคิวขั้นถัดไปตาม `route_step` ภายในจุดเดิมใช้เลขเดิม ไปการเงินได้เลข F อัตโนมัติ และข้ามการเงินได้เมื่อไม่มีค่าใช้จ่าย
- ทุกการกระทำบันทึก `queue_event` ไว้เป็น audit trail และใช้เป็น version สำหรับ realtime
- QR token เป็น HMAC-SHA256 ผูก VN และหมดอายุสิ้นวัน จอสาธารณะปิดบังชื่อ (PDPA)

## Production: nginx (ตัวอย่าง)

```nginx
server {
    listen 443 ssl;
    server_name queue.hospital.go.th;
    root /var/www/smartqueue/frontend/web;   # backend ใช้ server แยก หรือจำกัดเฉพาะ VLAN เจ้าหน้าที่
    index index.php;
    location / { try_files $uri $uri/ /index.php$is_args$args; }
    location ~ \.php$ { include fastcgi_params; fastcgi_pass php-fpm:9000;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; }
}
```

เปิดสู่ Guest Wi-Fi/อินเทอร์เน็ตเฉพาะ frontend (`q/*`) และตั้ง `publicBaseUrl` ให้ตรงกับโดเมนนี้

## งานเฟสถัดไป

1. **เชื่อม HIS จริง:** ✅ `HosxpAdapter` ทำแล้ว ที่เหลือคือทดสอบกับฐาน HOSxP ของโรงพยาบาล และเพิ่ม QR ลงฟอร์มใบนำทางของ HOSxP (ตอนนี้สแกน Barcode VN เดิมได้อยู่แล้ว)
2. **Realtime:** ✅ Centrifugo + Redis ทำแล้ว (polling 3 วินาทียังเป็นทางสำรอง)
3. **แจ้งเตือน:** Web Push จากเซิร์ฟเวอร์ (VAPID, `minishlink/web-push`) และ LINE OA ตอนนี้แจ้งเตือนได้เมื่อหน้าเว็บเปิดอยู่เท่านั้น
4. **Admin:** CRUD จุด/ห้อง/เส้นทาง/ประกาศ และ RBAC (DbManager) แทน `user.role`
5. **Dashboard และรายงาน:** เวลารอ/เวลาบริการ รายจุด รายชั่วโมง ส่งออก Excel (FR-12)
6. **ทีวี:** self-host ฟอนต์ (กรณีไม่มีอินเทอร์เน็ต) ทดสอบเสียงไทยบน Android TV จริง หรือใช้ไฟล์เสียง TTS ที่ cache จากเซิร์ฟเวอร์
