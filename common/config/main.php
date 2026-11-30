<?php

declare(strict_types=1);

return [
    'bootstrap' => [
        \common\bootstrap\MailerBootstrap::class,
    ],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'vendorPath' => dirname(dirname(__DIR__)) . '/vendor',
    'language' => 'th-TH',
    'timeZone' => 'Asia/Bangkok',
    'container' => [
        'singletons' => [
            // เปลี่ยนเป็น adapter ของ HIS จริง (เช่น HOSxP) เมื่อเชื่อมระบบ
            \common\services\his\HisAdapterInterface::class => \common\services\his\LocalHisAdapter::class,
            \common\services\QueueService::class => static fn() => new \common\services\QueueService(
                \Yii::$container->get(\common\services\his\HisAdapterInterface::class)
            ),
            \common\services\BoardService::class => \common\services\BoardService::class,
        ],
    ],
    'components' => [
        'cache' => [
            'class' => \yii\caching\FileCache::class,
        ],
    ],
];
