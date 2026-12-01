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
            // params['his.driver']: 'local' = ข้อมูลตัวอย่างในฐาน SmartQueue, 'hosxp' = อ่านจาก component `hosxp`
            \common\services\his\HisAdapterInterface::class => static function () {
                $local = new \common\services\his\LocalHisAdapter();
                $p = \Yii::$app->params;
                return ($p['his.driver'] ?? 'local') === 'hosxp'
                    ? new \common\services\his\HosxpAdapter(\Yii::$app->get('hosxp'), $local, (int)($p['his.hnLength'] ?? 9))
                    : $local;
            },
            \common\services\Realtime::class => static fn() => \common\services\Realtime::fromParams(\Yii::$app->params),
            \common\services\QueueService::class => static fn() => new \common\services\QueueService(
                \Yii::$container->get(\common\services\his\HisAdapterInterface::class),
                null,
                \Yii::$container->get(\common\services\Realtime::class),
            ),
            \common\services\BoardService::class => \common\services\BoardService::class,
            \common\services\VoiceClips::class => static fn() => \common\services\VoiceClips::fromParams(\Yii::$app->params),
            // null เมื่อยังไม่ได้ตั้งค่า LINE OA
            \common\services\notify\LineClient::class => static function () {
                $p = \Yii::$app->params;
                return ($p['line.channelSecret'] ?? '') !== '' && ($p['line.channelAccessToken'] ?? '') !== ''
                    ? new \common\services\notify\LineClient($p['line.channelAccessToken'], $p['line.channelSecret'], (string)($p['line.basicId'] ?? ''))
                    : null;
            },
            \common\services\notify\Notifier::class => static function () {
                $p = \Yii::$app->params;
                $senders = [];
                if (($p['push.vapidPublicKey'] ?? '') !== '' && ($p['push.vapidPrivateKey'] ?? '') !== '') {
                    $senders['webpush'] = new \common\services\notify\WebPushSender($p['push.vapidPublicKey'], $p['push.vapidPrivateKey'], $p['push.subject']);
                }
                if ($line = \Yii::$container->get(\common\services\notify\LineClient::class)) {
                    $senders['line'] = new \common\services\notify\LineSender($line);
                }
                return new \common\services\notify\Notifier(\Yii::$container->get(\common\services\BoardService::class), $senders);
            },
        ],
    ],
    'components' => [
        'cache' => [
            'class' => \yii\caching\FileCache::class,
        ],
        'authManager' => [
            'class' => \yii\rbac\DbManager::class,
            'cache' => 'cache',
        ],
    ],
];
