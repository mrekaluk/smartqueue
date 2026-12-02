<?php

declare(strict_types=1);

return [
    'adminEmail' => 'admin@example.com',
    'supportEmail' => 'support@example.com',
    'senderEmail' => 'noreply@example.com',
    'senderName' => 'Example.com mailer',
    'user.passwordResetTokenExpire' => 3600,
    'user.passwordMinLength' => 8,

    // ---- SmartQueue ----
    'hospitalName' => 'โรงพยาบาลตัวอย่าง',
    // URL the parent's phone opens from the QR on the guide slip (must be reachable from Guest Wi-Fi)
    'publicBaseUrl' => 'http://localhost/smartqueue/frontend/web',
    // HMAC secret for QR tokens: override in params-local.php
    'qrSecret' => 'change-me',
    'queue.notifyBefore' => 3,   // แจ้งเตือนก่อนถึงคิว N คิว
    'queue.maxCalls' => 3,       // เรียกซ้ำได้สูงสุดก่อนแนะนำให้ข้าม
    'queue.pollSeconds' => 3,    // realtime fallback: polling interval

    // HIS: 'local' (dev/demo) | 'hosxp' (ต้องตั้ง component `hosxp` ใน common/config/main-local.php)
    'his.driver' => 'local',
    'his.hnLength' => 9,         // HOSxP เติม 0 หน้า HN ให้ครบกี่หลัก

    // Realtime (Centrifugo + Redis) — ตั้ง secret จริงใน params-local.php แล้วรัน `php yii realtime/config`
    'centrifugo.enabled' => false,
    'centrifugo.apiUrl' => 'http://127.0.0.1:8000',          // เซิร์ฟเวอร์ PHP → Centrifugo HTTP API
    'centrifugo.wsUrl' => 'ws://localhost:8000/connection/websocket', // browser → Centrifugo (ขึ้นต้นด้วย / = origin เดียวกับหน้าเว็บ)
    'centrifugo.apiKey' => '',
    'centrifugo.hmacSecret' => '',
    'centrifugo.allowedOrigins' => ['http://localhost'],
    'centrifugo.timeout' => 1.0,

    // แจ้งเตือน (worker: php yii notify/worker) — ตั้งค่าจริงใน params-local.php
    'push.vapidPublicKey' => '',      // สร้างด้วย php yii notify/vapid
    'push.vapidPrivateKey' => '',
    'push.subject' => 'mailto:it@hospital.go.th',
    'line.channelSecret' => '',       // LINE Developers → Messaging API channel
    'line.channelAccessToken' => '',
    'line.basicId' => '',             // เช่น @123abcde

    // เสียงเรียกคิวภาษาไทยของจอทีวี (php yii tts/build) — say = macOS (เสียง Kanya), espeak = espeak-ng, none = ใช้ไฟล์อัดเองเท่านั้น
    'tts.engine' => 'none',
    'tts.voice' => 'Kanya',
    'tts.rate' => 165,

    // PDPA: เก็บชื่อ/วันเกิดผู้ป่วยไว้กี่วันหลัง Visit ล่าสุด (php yii privacy/purge ทุกคืน)
    'privacy.retentionDays' => 90,
];
