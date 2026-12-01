<?php

declare(strict_types=1);

return [
    'id' => 'app-common-tests',
    'basePath' => dirname(__DIR__),
    'components' => [
        // ไม่ใช้ FileCache ร่วมกับฐาน dev (RBAC cache)
        'cache' => ['class' => \yii\caching\ArrayCache::class],
        'user' => [
            'class' => \yii\web\User::class,
            'identityClass' => \common\models\User::class,
        ],
    ],
];
