<?php

return [
    'container' => [
        'singletons' => [
            \yii\mail\MailerInterface::class => [
                'class' => \yii\symfonymailer\Mailer::class,
                'viewPath' => '@common/mail',
            ],
        ],
    ],
    'components' => [
        'db' => [
            'class' => \yii\db\Connection::class,
            'dsn' => 'mysql:host=localhost;dbname=yii2advanced',
            'username' => 'root',
            'password' => '',
            'charset' => 'utf8',
        ],
        'hosxp' => [
            // HOSxP (read-only): ใช้ user ที่มีแค่ SELECT บน ovst, patient — ดู README
            // ถ้าฐาน HOSxP เป็น tis620 ให้ใช้ charset 'utf8' (MySQL แปลงให้)
            'class' => \yii\db\Connection::class,
            'dsn' => 'mysql:host=HOSXP_DB_HOST;port=3306;dbname=hos',
            'username' => 'smartqueue_ro',
            'password' => '',
            'charset' => 'utf8',
            'attributes' => [\PDO::ATTR_TIMEOUT => 3],
            'on afterOpen' => static fn($e) => $e->sender->createCommand('SET SESSION TRANSACTION READ ONLY')->execute(),
        ],
        'mailer' => \yii\mail\MailerInterface::class,
    ],
];
