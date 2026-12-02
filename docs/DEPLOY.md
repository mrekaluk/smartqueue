# ติดตั้ง SmartQueue บนเครื่องจริงของโรงพยาบาล

ทำตามลำดับ แต่ละขั้นมีคำสั่งตรวจผลกำกับไว้ ค่าที่ต้องแก้ให้ตรงกับโรงพยาบาลมีเครื่องหมาย ←

## 0. สิ่งที่ต้องมี

| รายการ | หมายเหตุ |
|---|---|
| Linux + nginx + PHP-FPM ≥ 8.2 | extension: `pdo_mysql` `mbstring` `intl` (ปิดบังชื่อภาษาไทย) `curl` `openssl` `gmp` หรือ `bcmath` `zip` `gd` `xml` |
| MariaDB/MySQL | ฐาน `smartqueue` แบบ utf8mb4 |
| Docker + docker compose | Redis + Centrifugo (realtime) |
| supervisor | รัน worker แจ้งเตือนค้างไว้ |
| ใบรับรอง HTTPS | จำเป็นสำหรับ Web Push / PWA / LINE webhook |
| (ไม่บังคับ) `espeak-ng` | สร้างเสียงเรียกคิวบน Linux — หรือสร้างบน Mac แล้วคัดลอกไฟล์มา |

## 1. โค้ดและค่าตั้งต้น

```bash
cd /var/www && git clone https://github.com/mrekaluk/smartqueue.git && cd smartqueue
composer install --no-dev --optimize-autoloader
php init --env=Production --overwrite=n      # สร้างไฟล์ *-local.php + cookieValidationKey
chown -R www-data: runtime */runtime */web/assets frontend/web/audio/th
```

แก้ `common/config/main-local.php`: ฐาน `db` (host/user/password) และ `hosxp` (user อ่านอย่างเดียว ดูข้อ 4)

แก้ `common/config/params-local.php` — สุ่ม secret ทุกตัวด้วย `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`

| ค่า | ใส่อะไร |
|---|---|
| `hospitalName` | ชื่อโรงพยาบาล ← |
| `publicBaseUrl` | `https://queue.hospital.go.th` ← (โดเมนของ frontend ใช้ใน QR และลิงก์แจ้งเตือน) |
| `qrSecret` | ค่าสุ่ม — **ห้ามเปลี่ยนหลังเปิดใช้** (QR ที่พิมพ์แล้วจะใช้ไม่ได้) |
| `his.driver` | `hosxp` |
| `centrifugo.apiKey`, `centrifugo.hmacSecret` | ค่าสุ่ม · `centrifugo.allowedOrigins` = โดเมน frontend และ backend |
| `push.vapidPublicKey`, `push.vapidPrivateKey` | จาก `php yii notify/vapid` · `push.subject` = `mailto:` อีเมลศูนย์คอมพิวเตอร์ |
| `line.*` | จาก LINE Developers (เว้นว่าง = ไม่แสดงปุ่ม LINE) |
| `tts.engine` | `espeak` ถ้าติดตั้ง espeak-ng, ไม่งั้น `none` |
| `privacy.retentionDays` | เก็บชื่อ/วันเกิดผู้ป่วยกี่วัน (ค่าเริ่มต้น 90) ← ตามนโยบาย PDPA ของโรงพยาบาล |

## 2. ฐานข้อมูลและผู้ดูแลระบบคนแรก

```bash
mysql -e "CREATE DATABASE smartqueue CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php yii migrate --interactive=0
php yii seed/master          # จุด/ห้อง/เส้นทาง/ประกาศ/จอ ตั้งต้น — บน production ไม่สร้างบัญชีทดสอบ
php yii user/create admin admin --fullname="ผู้ดูแลระบบ" --email=it@hospital.go.th    # ← ถามรหัสผ่าน (ไม่แสดงบนจอ)
```

- `seed/demo` และ `seed/history` ปฏิเสธการรันบน production อยู่แล้ว
- ผู้ใช้คนอื่นสร้างในหน้า "ตั้งค่า → ผู้ใช้และสิทธิ์" (รายคน ห้ามใช้บัญชีร่วม) หรือ `php yii user/create <username> <role>`
- ลืมรหัส: `php yii user/password <username>` · ไม่เหลือ admin: `php yii rbac/assign <username> admin`

## 3. Realtime (Redis + Centrifugo)

```bash
php yii realtime/config                          # เขียน docker/centrifugo/centrifugo.env (มี secret)
docker compose -f docker/docker-compose.yml up -d
php yii realtime/check                           # ✔ Centrifugo … · ✔ ส่งสัญญาณทดสอบ
```

## 4. HOSxP

ให้ DBA สร้าง user อ่านอย่างเดียว (ใช้ replica ได้ยิ่งดี):

```sql
CREATE USER 'smartqueue_ro'@'<IP เครื่อง SmartQueue>' IDENTIFIED BY '<รหัสสุ่ม>';
GRANT SELECT ON hos.ovst TO 'smartqueue_ro'@'<IP เครื่อง SmartQueue>';
GRANT SELECT ON hos.patient TO 'smartqueue_ro'@'<IP เครื่อง SmartQueue>';
```

```bash
php yii his/check                 # ✔ HOSxP … · Visit วันนี้ N รายการ
php yii his/check <VN จริง>       # ชื่อต้องแสดงภาษาไทยถูก (ถ้าเพี้ยน: ฐานเป็น tis620 → ตั้ง charset 'utf8')
php yii his/check <HN จริง>       # HN ไม่ใช่ 9 หลัก → ตั้ง his.hnLength
```

## 5. nginx (แยกเครือข่าย)

```bash
cp deploy/nginx/smartqueue.conf /etc/nginx/conf.d/smartqueue.conf   # แก้ทุกบรรทัดที่มี ←
nginx -t && systemctl reload nginx
```

- frontend: คนนอก (Guest Wi-Fi/อินเทอร์เน็ต) เปิดได้เฉพาะหน้าผู้ปกครองและ LINE webhook · จอทีวีและหน้าอื่นเฉพาะเครือข่ายภายใน
- backend: เฉพาะ VLAN เจ้าหน้าที่ · Centrifugo `/api` ปิดจากภายนอก
- แก้ CIDR ใน `geo $sq_internal` และ `allow` ให้ตรงกับ VLAN จริง

## 6. งานเบื้องหลัง

```bash
cp deploy/supervisor/smartqueue-notify.conf /etc/supervisor/conf.d/ && mkdir -p /var/log/smartqueue
supervisorctl reread && supervisorctl update && supervisorctl status smartqueue-notify   # RUNNING
php yii notify/status
```

cron ของ www-data (`crontab -u www-data -e`):

```cron
# PDPA: ลบข้อมูลส่วนบุคคลที่หมดความจำเป็น
15 2 * * * cd /var/www/smartqueue && php yii privacy/purge >> /var/log/smartqueue/privacy.log 2>&1
```

สำรองฐานข้อมูลทุกคืน (เก็บนอกเครื่อง) และ **ลองกู้คืนจริงอย่างน้อย 1 ครั้งก่อนเปิดใช้**:

```cron
30 2 * * * mysqldump --single-transaction smartqueue | gzip > /backup/smartqueue-$(date +\%F).sql.gz
```

หมุน log ของ Yii: `runtime/logs/*.log` และ `*/runtime/logs/*.log` ด้วย logrotate (เช่น daily, rotate 14, copytruncate)

## 7. เสียงเรียกคิวและจอทีวี

```bash
php yii tts/build     # หรือคัดลอกโฟลเดอร์ frontend/web/audio/th/ ที่สร้างบน Mac / วางไฟล์อัดเองใน custom/
php yii tts/status
```

ทีวีแต่ละเครื่อง:
1. WebView ต้องเป็น Chrome 80 ขึ้นไป (Android System WebView อัปเดตจาก Play Store) · ใช้ IP คงที่ใน VLAN ทีวี
2. ตั้ง Kiosk Browser ให้เปิด URL จาก "ตั้งค่า → จอทีวี" (มีรหัสจอสุ่ม — อย่าเผยแพร่)
3. กด OK ที่รีโมท 1 ครั้ง แล้วกดลิงก์ "ทดสอบเสียง" ในหน้าตั้งค่า → ต้องได้ยินเสียงเรียก และหน้าตั้งค่าแสดง "ไฟล์เสียงครบ"

## 8. ตรวจหลังติดตั้ง

- [ ] เข้า backend จาก VLAN เจ้าหน้าที่ได้ · จาก Guest Wi-Fi เข้าไม่ได้
- [ ] สแกน VN จริงที่จุดคัดกรอง → ได้เลขคิว ชื่อถูก
- [ ] จอทีวีขึ้นคิวทันที (ไม่ต้องรอ 3 วินาที) และพูดเรียกคิว
- [ ] สแกน QR บนใบนำทางด้วยมือถือผ่าน **Guest Wi-Fi** → เห็นคิว · เปิด URL จอทีวีจาก Guest Wi-Fi → 403
- [ ] เปิดแจ้งเตือนบนมือถือ Android และ iPhone (เพิ่มลงหน้าจอโฮม) → ได้แจ้งเตือนตอนใกล้ถึงคิว/ถูกเรียก
- [ ] LINE Developers → Webhook → Verify ผ่าน · ส่งรหัส SQ-xxxxxx แล้วได้ข้อความตอบกลับ
- [ ] Dashboard / รายงาน / ส่งออก Excel ใช้ได้ด้วยบัญชีผู้บริหาร
- [ ] `php yii privacy/purge --dry-run` ทำงาน

## 9. ก่อนเปิดใช้จริง

- ทดลองคู่กับระบบเดิม 1–2 วัน
- แผนสำรองเมื่อระบบล่ม: เรียกตามใบนำทางกระดาษ (มี VN และ Barcode อยู่แล้ว) · ถ้า HOSxP ล่ม คนที่เข้าคิวแล้วยังทำงานต่อได้ · ถ้า Centrifugo ล่ม จอกลับไปเช็กทุก 3 วินาทีเอง
- อบรม: เจ้าหน้าที่ (สแกน, F1–F5, ข้าม/พัก/ส่งต่อ) · หัวหน้า (ประกาศ, Dashboard) · ผู้ดูแลระบบ (ผู้ใช้, ห้อง, เส้นทาง, จอ)

## อัปเดตเวอร์ชัน

```bash
cd /var/www/smartqueue && git pull
composer install --no-dev --optimize-autoloader
php yii migrate --interactive=0 && php yii rbac/sync && php yii tts/build
supervisorctl restart smartqueue-notify
```
