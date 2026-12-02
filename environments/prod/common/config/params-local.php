<?php

return [
    // กุญแจเข้ารหัสรหัสผ่าน HOSxP ที่บันทึกจากหน้าเว็บ (สุ่ม 64 hex · ห้ามเปลี่ยนภายหลัง ไม่งั้นต้องกรอกรหัสใหม่)
    'settings.secretKey' => '',
    'centrifugo.enabled' => true,
    'centrifugo.apiUrl' => 'http://centrifugo:8000',
    'centrifugo.wsUrl' => '/connection/websocket',
    'centrifugo.allowedOrigins' => ['https://queue.hospital.go.th'],
    'centrifugo.apiKey' => '',      // สุ่ม 64 hex
    'centrifugo.hmacSecret' => '',  // สุ่ม 64 hex
    // แจ้งเตือน: php yii notify/vapid
    'push.vapidPublicKey' => '',
    'push.vapidPrivateKey' => '',
    'push.subject' => 'mailto:it@hospital.go.th',
    // LINE OA (Messaging API) — ว่างไว้ = ไม่แสดงปุ่ม LINE
    'line.channelSecret' => '',
    'line.channelAccessToken' => '',
    'line.basicId' => '',
];
