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
- บัญชีทดสอบ (เฉพาะ dev/test — production ไม่สร้าง): `admin`, `nurse`, `doctor`, `cashier`, `exec` รหัสผ่านดูได้ที่ `SeedController::DEV_PASSWORD`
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
2. ล็อกอินด้วยผู้ดูแลระบบ → **ตั้งค่า → เชื่อมต่อ HOSxP** กรอก/เลือก เซิร์ฟเวอร์ (IP/พอร์ต หรือ Unix socket) ฐานข้อมูล ผู้ใช้ รหัสผ่าน
   ชุดอักขระ (ฐาน tis620 ส่วนใหญ่ใช้ `utf8`) เวลารอ และความยาว HN แล้วกด **ทดสอบการเชื่อมต่อ** (ใส่ VN/HN ตัวอย่างได้)
   - ทดสอบทีละขั้น: เปิดพอร์ต/handshake → เข้าสู่ระบบ → สิทธิ์ (เตือนถ้ามีสิทธิ์เขียน) → ตาราง `ovst`/`patient` + Visit วันนี้ → ค้น VN/HN (ชื่อปิดบัง)
   - **ทดสอบแล้วบันทึก** จะไม่บันทึกถ้าไม่ผ่าน (ติ๊ก "บันทึกแม้ทดสอบไม่ผ่าน" เพื่อตั้งล่วงหน้า) · มีผลกับการลงทะเบียนครั้งถัดไปทันที
   - เก็บใน `app_setting` รหัสผ่านเข้ารหัสด้วย `params['settings.secretKey']` (ไม่ตั้ง = ใช้ `qrSecret`) ถ้าเปลี่ยนกุญแจต้องกรอกรหัสผ่านใหม่
   - ทุกการแก้ไขลง "ประวัติการแก้ไข" (ไม่เก็บรหัสผ่าน) · ปุ่ม "กลับไปใช้ค่าจากไฟล์ config" ลบค่าที่บันทึกจากหน้าเว็บ

   ทางเลือกแบบไฟล์ (ใช้เมื่อยังไม่เคยบันทึกจากหน้าเว็บ): component `hosxp` ใน `common/config/main-local.php` (ตัวอย่างใน `environments/prod`)
   + `'his.driver' => 'hosxp'` และ `his.hnLength` ใน `common/config/params-local.php`
3. ตรวจจาก command line: `php yii his/check` แล้ว `php yii his/check <VN หรือ HN>` (บอกด้วยว่าใช้ค่าจากหน้าเว็บหรือไฟล์)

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

## แจ้งเตือน Web Push + LINE OA

```text
QueueService ─▶ queue_event (outbox) ─▶ php yii notify/worker ─┬▶ Web Push (VAPID) ─▶ service worker บนมือถือ
                                                              └▶ LINE Messaging API (push) ─▶ LINE ผู้ปกครอง
```

| เรื่อง | เมื่อไร | ตัวอย่าง |
|---|---|---|
| ใกล้ถึงคิว | คิวก่อนหน้าน้อยกว่า `queue.notifyBefore` (3) | ⏳ ใกล้ถึงคิว K006 · อีก 2 คิว |
| ถึงคิว | ถูกเรียก และทุกครั้งที่เรียกซ้ำ | 🔔 ถึงคิว K006 แล้ว · เชิญที่ ห้องตรวจ 2 |
| ถูกข้าม | เรียกแล้วไม่พบ | ⚠️ กรุณาติดต่อเจ้าหน้าที่ |
| ย้ายจุด | ไปจุดถัดไปตามเส้นทาง เช่น การเงิน | ➡️ ขั้นต่อไป: ห้องการเงิน · คิว F003 |

- ข้อความมีแค่เลขคิว ห้อง และจุดบริการ ไม่มีชื่อหรือข้อมูลการรักษา แตะแล้วเปิดหน้าคิว
- worker อ่าน `queue_event` ต่อจากตำแหน่งที่บันทึกไว้ (`notify_state`) เครื่องเจ้าหน้าที่จึงไม่ต้องรอส่งแจ้งเตือน
  ถ้า worker หยุดไป เปิดใหม่ก็อ่านต่อได้ และประเมินจากสถานะปัจจุบัน จึงไม่ยิงแจ้งเตือนเก่าที่ไม่ตรงแล้ว
- แต่ละเรื่องส่งครั้งเดียวต่อช่องทาง (`notify_log` unique `subscription_id + dedupe_key`) ส่งไม่สำเร็จไม่ส่งซ้ำ เพราะแจ้งช้าไม่มีประโยชน์
- ปลายทางใช้ไม่ได้แล้ว (Web Push 404/410, LINE userId ผิด) → เลิกส่งให้ subscription นั้น ทุก subscription หมดอายุสิ้นวัน
- เปิดแจ้งเตือนได้ตั้งแต่ได้ใบนำทาง (ระบบดึง Visit จาก HIS มาเก็บให้ถ้ายังไม่เข้าคิว)

**Web Push**
- `php yii notify/vapid` แล้วใส่ `push.vapidPublicKey` / `push.vapidPrivateKey` / `push.subject` ใน `params-local.php`
- ต้องเป็น HTTPS (ยกเว้น `localhost`) · Android Chrome ใช้ได้ทันที · iPhone/iPad (iOS 16.4+) ต้องกด "เพิ่มไปยังหน้าจอโฮม" ก่อน
  (manifest ต่อ VN ทำให้ไอคอนเปิดกลับมาที่คิวนั้น) หน้าเว็บแสดงคำแนะนำให้เอง
- รับ endpoint เฉพาะ push service ที่รู้จัก (FCM, Mozilla, Apple, Windows) กันการใช้เซิร์ฟเวอร์ยิง URL อื่น (SSRF)

**LINE OA** (LINE Notify ปิดบริการแล้ว จึงใช้ Messaging API)
1. สร้าง LINE Official Account + Messaging API channel ที่ LINE Developers
2. ใส่ `line.channelSecret`, `line.channelAccessToken` (long-lived) และ `line.basicId` (เช่น `@123abcde`) ใน `params-local.php`
3. Webhook URL: `https://<โดเมน frontend>/index.php?r=line/webhook` · เปิด "Use webhook" · ปิด "Auto-reply messages"
4. ผู้ปกครองกด "รับแจ้งเตือนทาง LINE" → LINE เปิดแชท OA พร้อมข้อความ `รับแจ้งเตือนคิว SQ-XXXXXX` → กดส่ง → ผูกกับคิววันนี้ · พิมพ์ "ยกเลิก" เพื่อหยุด

webhook ตรวจ `X-Line-Signature` ทุกครั้ง · push นับโควตาข้อความรายเดือนของแพ็กเกจ OA (ข้อความตอบกลับไม่นับ)
คิดคร่าว ๆ ผู้ใช้ LINE 1 คนต่อ Visit ได้ประมาณ 2–3 ข้อความ

**รัน worker** (production ให้ supervisor/systemd ดูแล):

```ini
[program:smartqueue-notify]
command=php /var/www/smartqueue/yii notify/worker
autorestart=true
user=www-data
```

`php yii notify/status` ดูช่องทางที่เปิด จำนวนผู้รับ และผลการส่งวันนี้

## ตั้งค่าระบบ (Admin) และสิทธิ์ (RBAC)

เมนู "ตั้งค่า" ในฝั่งเจ้าหน้าที่ (`backend`) แสดงเฉพาะหน้าที่ผู้ใช้มีสิทธิ์

| บทบาท | เรียกคิว | ใบนำทาง | ประกาศบนจอ | ดูประวัติแก้ไข | จุด/ห้อง/เส้นทาง/จอ | ผู้ใช้ | รายงาน |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| เจ้าหน้าที่ (`staff`) | ✓ | ✓ | | | | | |
| แพทย์ (`doctor`) | ✓ | | | | | | |
| หัวหน้า (`head`) | ✓ | ✓ | ✓ | ✓ | | | ✓ |
| ผู้ดูแลระบบ (`admin`) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| ผู้บริหาร (`executive`) | | | | | | | ✓ |

- role/permission กำหนดไว้ที่เดียวใน `common/rbac/Rbac.php` (Yii `DbManager`) แก้แล้วรัน `php yii rbac/sync` (ล้าง cache สิทธิ์ของหน้าเว็บให้ด้วย)
- ผู้ใช้มีได้ 1 บทบาท และ `user.role` เก็บค่าตรงกับ RBAC (ใช้แสดงผล)
- **กันล็อกตัวเองออก:** ปิด/ลดสิทธิ์บัญชีตัวเองไม่ได้ และต้องเหลือผู้ดูแลระบบที่ใช้งานได้อย่างน้อย 1 บัญชี
  กรณีฉุกเฉิน: `php yii rbac/assign <username> admin` · ดูทั้งหมด: `php yii rbac/list`
- ไม่มีการลบผู้ใช้ (ปิดใช้งานแทน เพื่อเก็บประวัติว่าใครเรียกคิว) · ตั้งรหัสผ่านใหม่แล้ว "จดจำฉัน" ของเครื่องอื่นหมดอายุ

| หน้า | หมายเหตุ |
|---|---|
| จุดบริการ | อักษรนำหน้าคิวห้ามซ้ำ (เลขบนจอจะชนกัน) · ลบไม่ได้ถ้ามีประวัติคิวหรืออยู่ในเส้นทาง ให้ปิดใช้งานแทน |
| ห้องบริการ | ชื่อห้องคือคำที่เสียงเรียกอ่าน · ประเภทห้องใช้จับคู่กับขั้นในเส้นทาง · ห้องที่มีประวัติคิวลบไม่ได้ |
| เส้นทางบริการ | เพิ่ม/ลบ/เรียงขั้นตอน ตรวจว่าจุดนั้นมีห้องประเภทนั้นจริง · **แก้ขั้นตอนไม่ได้ระหว่างมีผู้ป่วยใช้เส้นทางอยู่** · เตือนถ้าสองเส้นทางเริ่มที่จุดเดียวกัน |
| ประกาศบนจอ | แสดงทุกจุดหรือจุดเดียว · บันทึกแล้วจอทีวีอัปเดตทันที |
| จอทีวี | URL สำหรับตั้งเป็นหน้าแรกของ Kiosk Browser และสถานะออนไลน์ (จอส่ง heartbeat ทุกครั้งที่ดึงข้อมูล) |
| เชื่อมต่อ HOSxP | ดูหัวข้อ "เชื่อม HOSxP" ด้านบน (สิทธิ์ `system.manage` เฉพาะผู้ดูแลระบบ) |
| ทดสอบการเชื่อมต่อ | ทดสอบทุกส่วนพร้อมกัน: ฐาน SmartQueue, HOSxP, Centrifugo (info + ส่งสัญญาณทดสอบ), จอทีวีแต่ละจอ (ออนไลน์/โหมดเสียง), ไฟล์เสียง, notify worker (ค้างหรือไม่), LINE OA (`/v2/bot/info`), กุญแจ VAPID, URL หน้าผู้ป่วย และทดสอบที่เครื่องนี้: เครื่องอ่านบาร์โค้ด (วัดความเร็ว รูปแบบ VN/HN แล้วค้นใน HOSxP) กับหน้าทดสอบเครื่องพิมพ์ 80 มม. |
| ประวัติการแก้ไข | ใคร แก้อะไร ค่าเดิม → ค่าใหม่ จาก IP ไหน (`admin_audit`) ไม่เก็บรหัสผ่าน |

แก้ชื่อห้อง ประกาศ หรือสถานะจุดแล้ว ระบบส่งสัญญาณ `config` ผ่าน Centrifugo ให้จอทีวีและหน้าจอเจ้าหน้าที่ของจุดนั้นดึงข้อมูลใหม่ทันที

## Dashboard และรายงาน

เมนู "Dashboard / รายงาน" (สิทธิ์ `report.view`: ผู้บริหาร หัวหน้า ผู้ดูแลระบบ) ผู้บริหารเข้าระบบแล้วเห็นหน้านี้ก่อน

- **Dashboard วันนี้:** ผู้ป่วยวันนี้ คิวรอ เสร็จแล้ว เวลารอ ไม่มาตามเรียก แยกทุกจุด พร้อม "รอนานสุดตอนนี้" (เกิน 30 นาทีมีป้ายเตือน)
  ห้องที่เปิด และกราฟเข้าคิวรายชั่วโมง อัปเดตทันทีผ่าน Centrifugo (ไม่มี realtime ก็อัปเดตทุก 30 วินาที)
- **รายงานย้อนหลัง:** เลือกช่วงวันที่ (ไม่เกิน 93 วัน) และจุดบริการ → สรุปรายจุด · ผู้ป่วยรายวัน · เข้าคิวเฉลี่ยต่อชั่วโมง ·
  ความหนาแน่นวัน×ชั่วโมง (ใช้วางกำลังคน) · รายห้อง
- **ส่งออก Excel:** 5 แผ่นงาน (สรุป · รายวัน · รายชั่วโมง · รายห้อง · รายการคิว) — **ไม่มีชื่อ VN หรือ HN**

| ตัวชี้วัด | นิยาม |
|---|---|
| เวลารอ | ถูกเรียก **ครั้งแรก** − เข้าคิว (คิวที่ถูกข้ามแล้วกลับมาไม่นับช่วงหลังถูกข้าม) |
| เวลาบริการ | เสร็จสิ้น − ถูกเรียก (เฉพาะคิวที่เสร็จสิ้น) |
| ไม่มาตามเรียก | คิวที่จบวันในสถานะข้าม |
| ผู้ป่วย | นับครั้งเดียวต่อ VN (1 คนมีได้หลายคิว เช่น คัดกรอง → ห้องตรวจ → การเงิน) |

ใช้ **มัธยฐาน** เป็นค่าหลักคู่กับ P90 (9 ใน 10 คิวไม่เกินค่านี้) เพราะคิวที่ค้างนานผิดปกติไม่ทำให้ค่าเพี้ยน
เวลารอโดยประมาณบนหน้าผู้ปกครองก็ใช้มัธยฐานเวลาบริการ 10 คิวล่าสุดด้วยเหตุผลเดียวกัน

กราฟวาดเป็น SVG ในเครื่อง (`backend/web/js/sqchart.js`) ไม่พึ่ง CDN · ทุกกราฟมีตารางให้ดูแทนได้

ข้อมูลจำลองสำหรับเดโม (dev เท่านั้น ปฏิเสธบน production): `php yii seed/history 21` สร้างคิวย้อนหลังวันจันทร์–ศุกร์
โดยคนมาเยอะช่วง 8–10 โมง ต่อคิวตามจำนวนห้องจริง และมีคนไม่มาตามเรียกบ้าง (รันซ้ำได้)

## จอทีวี (Android TV)

**ตั้งค่าทีวี:** เปิด Kiosk Browser ตั้ง URL จากหน้า "ตั้งค่า → จอทีวี" (มี `device=` เป็นรหัสสุ่มของจอ ใช้รายงานสถานะ — อย่าเผยแพร่) แล้วกด OK ที่รีโมท 1 ครั้งเพื่อเปิดเสียง
จอกันหน้าจอดับ (Wake Lock) รีโหลดตัวเองทุก 6 ชั่วโมง และเชื่อมต่อใหม่เองเมื่อเน็ตหลุด

**ฟอนต์:** Prompt และ Sarabun (SIL OFL) เก็บไว้ในโปรเจกต์ (`common/assets/liquid/fonts/`, ภาษาไทย + ละติน 4 น้ำหนัก 217 KB)
ไม่โหลดจาก Google Fonts ทีวีในเครือข่ายที่ไม่มีอินเทอร์เน็ตจึงแสดงตัวอักษรเหมือนเดิม

**ไอคอน:** Font Awesome Free 6.7.2 เก็บไว้ในโปรเจกต์ (`common/assets/fontawesome/`, css + woff2 388 KB · ไอคอน CC BY 4.0, ฟอนต์ OFL, โค้ด MIT)
ใน view ใช้ `common\helpers\Icon::i('bell')` · `$icon` ของหน้าตั้งค่าเป็นชื่อไอคอน เช่น `'tv'` · ข้อความใน LINE/Web Push และคำสั่ง `php yii` ยังใช้อีโมจิ เพราะแสดง Font Awesome ไม่ได้

**เสียงเรียกคิว:** Android TV หลายรุ่นไม่มีเสียงพูดภาษาไทย จึงใช้ไฟล์เสียงจากเซิร์ฟเวอร์ต่อเป็นประโยค
"ขอเชิญหมายเลข · เค · ศูนย์ · หนึ่ง · สอง · ที่ · ห้องตรวจ 2" (ตัดช่วงเงียบให้ต่อกันลื่น)

```bash
php yii tts/build    # สร้าง/อัปเดตไฟล์เสียง (ตัวอักษร A–Z, ตัวเลข, ชื่อทุกห้อง) + manifest
php yii tts/status   # ดูว่ามีไฟล์ครบหรือไม่
```

| แหล่งเสียง (`tts.engine`) | หมายเหตุ |
|---|---|
| `say` | macOS เสียง Kanya (`afconvert` → m4a) — เครื่อง dev นี้ใช้ค่านี้ |
| `espeak` | espeak-ng บน Linux (`-v th`) คุณภาพเสียงต่ำกว่า |
| `none` | ใช้เฉพาะไฟล์ที่อัดเอง |
| ไฟล์อัดเอง | วางที่ `frontend/web/audio/th/custom/<key>.(m4a\|mp3\|wav\|ogg)` เช่น `intro`, `at`, `digit-5`, `letter-K`, `room-PED-EX1` — ใช้ก่อน TTS เสมอ |

- เปลี่ยนชื่อห้องในหน้าตั้งค่าแล้ว ถ้าเซิร์ฟเวอร์มี TTS และเคยรัน `tts/build` แล้ว ระบบสร้างไฟล์เสียงชื่อใหม่ให้ทันที ถ้าไม่มี หน้า "จอทีวี" จะบอกว่าห้องไหนยังไม่มีเสียง
- เซิร์ฟเวอร์ Linux ที่ไม่มี TTS: สร้างบน Mac แล้วคัดลอกโฟลเดอร์ `frontend/web/audio/th/` ไป หรืออัดเสียงเจ้าหน้าที่เอง
  (ไฟล์ที่สร้างจาก TTS ไม่เก็บใน git — สร้างใหม่ได้เสมอ และเสียงสังเคราะห์ของ Apple ใช้ตามเงื่อนไขของ macOS)
- ลำดับสำรองบนจอ: ไฟล์เสียงครบ → ไฟล์เลขคิว + ชื่อห้องด้วยเสียงเครื่อง → เสียงพูดของเครื่อง → ดิ๊งด่องอย่างเดียว (จอยังแสดงเลขคิวเต็มจอเสมอ)

**ตรวจทีวีจริงจากระยะไกล:** หน้า "ตั้งค่า → จอทีวี" แสดงโหมดเสียงที่จอแต่ละเครื่องใช้อยู่ (ชี้เพื่อดูรุ่นเบราว์เซอร์/ขนาดจอ)
และมีลิงก์ "ทดสอบเสียง" (`&test=1`): กด OK แล้วจอจะพูด "ทดสอบเสียงเรียกคิว" และเรียกคิวตัวอย่างพร้อมป๊อปอัป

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

## ติดตั้งบนเครื่องจริง

ทำตาม [docs/DEPLOY.md](docs/DEPLOY.md) ตั้งแต่ต้นจนจบ (ค่าตั้งต้น ผู้ดูแลคนแรก HOSxP realtime nginx แยกเครือข่าย worker cron สำรองข้อมูล ทีวี และรายการตรวจ)

- `deploy/nginx/smartqueue.conf` — คนนอกเครือข่ายภายในเปิดได้เฉพาะหน้าผู้ปกครองและ LINE webhook, backend เฉพาะ VLAN เจ้าหน้าที่
- `deploy/supervisor/smartqueue-notify.conf` — worker แจ้งเตือน
- `php yii user/create <username> <role>` — สร้างผู้ใช้ (production ไม่มีบัญชีทดสอบ)
- `php yii privacy/purge` — PDPA: ลบชื่อ/วันเกิดของผู้ป่วยที่ไม่ได้มาเกิน `privacy.retentionDays` วัน (HN แทนด้วยรหัสแฝง รายงานย้อนหลังยังนับได้) และลบช่องทางแจ้งเตือนที่หมดอายุ — ตั้ง cron ทุกคืน

## งานเฟสถัดไป

1. **เชื่อม HIS จริง:** ✅ `HosxpAdapter` ทำแล้ว ที่เหลือคือทดสอบกับฐาน HOSxP ของโรงพยาบาล และเพิ่ม QR ลงฟอร์มใบนำทางของ HOSxP (ตอนนี้สแกน Barcode VN เดิมได้อยู่แล้ว)
2. **Realtime:** ✅ Centrifugo + Redis ทำแล้ว (polling 3 วินาทียังเป็นทางสำรอง)
3. **แจ้งเตือน:** ✅ Web Push + LINE OA ทำแล้ว ที่เหลือคือสร้าง LINE OA จริงของโรงพยาบาล และทดสอบบนมือถือจริงผ่าน HTTPS
4. **Admin:** ✅ CRUD จุด/ห้อง/เส้นทาง/ประกาศ/จอ ผู้ใช้ และ RBAC (DbManager) พร้อม audit trail
5. **Dashboard และรายงาน:** ✅ Dashboard วันนี้ (realtime) รายงานย้อนหลัง และส่งออก Excel (FR-12)
6. **ทีวี:** ✅ ฟอนต์ในเครื่อง ไฟล์เสียงเรียกคิว Wake Lock และรายงานสถานะเสียง — ที่เหลือคือทดสอบกับ Android TV จริงของโรงพยาบาล (ดูผลได้ที่หน้า "จอทีวี")
