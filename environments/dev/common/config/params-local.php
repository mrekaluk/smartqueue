<?php

return [
    'qrSecret' => 'dev-secret-change-me',
    // 'his.driver' => 'hosxp',   // ใช้ฐานจำลอง hosxp_dev (php yii his/mock-seed)
    // Realtime: สุ่ม secret แล้วรัน php yii realtime/config && docker compose -f docker/docker-compose.yml up -d
    // 'centrifugo.enabled' => true,
    // 'centrifugo.apiKey' => '',
    // 'centrifugo.hmacSecret' => '',
];
