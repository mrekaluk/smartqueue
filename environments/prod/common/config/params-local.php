<?php

return [
    'centrifugo.enabled' => true,
    'centrifugo.apiUrl' => 'http://centrifugo:8000',
    'centrifugo.wsUrl' => '/connection/websocket',
    'centrifugo.allowedOrigins' => ['https://queue.hospital.go.th'],
    'centrifugo.apiKey' => '',      // สุ่ม 64 hex
    'centrifugo.hmacSecret' => '',  // สุ่ม 64 hex
];
