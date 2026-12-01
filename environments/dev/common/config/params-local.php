<?php

return [
    'qrSecret' => 'dev-secret-change-me',
    // 'his.driver' => 'hosxp',   // ใช้ฐานจำลอง hosxp_dev (php yii his/mock-seed)
    // Realtime: สุ่ม secret แล้วรัน php yii realtime/config && docker compose -f docker/docker-compose.yml up -d
    // 'centrifugo.enabled' => true,
    // 'centrifugo.apiKey' => '',
    // 'centrifugo.hmacSecret' => '',
    // แจ้งเตือน Web Push: php yii notify/vapid แล้วใส่ push.vapidPublicKey / push.vapidPrivateKey
    // เสียงเรียกคิว: บน Mac ใช้ 'say' ได้เลย (php yii tts/build)
    // 'tts.engine' => 'say',
];
